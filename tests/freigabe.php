<?php
/** Freigabe geänderter Inhalte, im Test-WordPress nach demo.php: wp eval-file tests/freigabe.php. Räumt hinter sich auf. */
require_once ABSPATH . 'wp-admin/includes/post.php';
$n = $f = 0;
$ok = static function ( bool $gut, string $was, $ist = null ) use ( &$n, &$f ): void {
	++$n; if ( ! $gut ) { ++$f; echo 'FEHLER ', $was, null === $ist ? '' : ' | ist: ' . wp_json_encode( $ist, JSON_UNESCAPED_UNICODE ), "\n"; }
};
$mails = array();
add_filter( 'pre_wp_mail', static function ( $x, array $m ) use ( &$mails ) { $mails[] = array( 'an' => implode( ',', (array) $m['to'] ), 'betreff' => $m['subject'], 'text' => $m['message'] ); return true; }, 10, 2 );
$konten = array();
foreach ( array( 'red_kg' => array( 'ekg_redaktion', 'kirchengemeinde' ), 'red_kita' => array( 'ekg_redaktion', 'hirtenweg' ), 'frei_kg' => array( 'ekg_freigabe', 'kirchengemeinde' ), 'frei_kita' => array( 'ekg_freigabe', 'hirtenweg' ) ) as $name => [ $rolle, $ber ] ) {
	$id = username_exists( $name ) ?: wp_insert_user( array( 'user_login' => $name, 'user_pass' => 'test-' . $name, 'user_email' => $name . '@example.org', 'role' => $rolle ) );
	get_userdata( $id )->set_role( $rolle ); update_user_meta( $id, 'ekg_bereiche', array( $ber ) ); $konten[ $name ] = $id;
}
$als  = static function ( string $wer ) use ( $konten ): void { wp_set_current_user( $konten[ $wer ] ?? 1 ); };
$rest = static function ( string $wer, string $weg, array $w ) use ( $als ) { $als( $wer ); $r = new WP_REST_Request( 'POST', $weg ); $r->set_body_params( $w ); $a = rest_do_request( $r ); return array( $a->get_status(), $a->get_data() ); };
$absatz = static fn( string $t ): string => '<!-- wp:paragraph --><p>' . $t . '</p><!-- /wp:paragraph -->';
$alle = array();
$neu  = static function ( array $p, string $bereich, array $meta = array() ) use ( &$alle ): int {
	wp_set_current_user( 1 ); $id = wp_insert_post( wp_slash( $p + array( 'post_status' => 'publish' ) ) ); $alle[] = $id;
	wp_set_object_terms( $id, $bereich, 'bereich' ); foreach ( $meta as $k => $w ) { foreach ( (array) $w as $x ) { add_post_meta( $id, $k, $x ); } }
	return $id;
};
$kg = get_term_by( 'slug', 'kirchengemeinde', 'bereich' )->term_id; $kita = get_term_by( 'slug', 'hirtenweg', 'bereich' )->term_id;

/* Rechte und Kopie */
$rahmen = $absatz( 'Alt mit \\ und "Zeichen"' ) . '<!-- wp:html --><iframe src="https://example.org/"></iframe><!-- /wp:html -->';
$seite  = $neu( array( 'post_type' => 'page', 'post_title' => 'Prüfseite & mehr', 'post_content' => $rahmen, 'post_name' => 'pruefseite' ), 'kirchengemeinde', array( 'ekg_social' => 'geheim' ) );
$als( 'red_kg' );    $ok( ekg_darf_mit_freigabe_aendern( $seite ) && ! current_user_can( 'edit_post', $seite ), 'Redaktion ändert Veröffentlichtes nur mit Freigabe' );
$als( 'red_kita' );  $ok( ! ekg_darf_mit_freigabe_aendern( $seite ), 'fremder Bereich bleibt gesperrt' );
$als( 'frei_kg' );   $ok( ! ekg_darf_mit_freigabe_aendern( $seite ), 'wer freigibt, braucht keine Kopie' );
wp_set_current_user( 0 ); $ok( ! ekg_darf_mit_freigabe_aendern( $seite ), 'ohne Anmeldung nichts' );
$als( 'red_kg' );
$k = ekg_aenderung_anlegen( $seite );
$ok( 'draft' === get_post_status( $k ) && $seite === ekg_aenderung_original( $k ) && get_post( $k )->post_content === $rahmen, 'Kopie ist ein Entwurf mit genau demselben Text', get_post( $k )->post_content );
$ok( array() === ekg_aenderung_unterschiede( $k ), 'frische Kopie ändert nichts', ekg_aenderung_unterschiede( $k ) );
$ok( '' === get_post_meta( $k, 'ekg_social', true ), 'Social Media kommt nicht mit' );
$ok( current_user_can( 'edit_post', $k ) && current_user_can( 'delete_post', $k ), 'Redaktion bearbeitet und verwirft die Kopie' );
$k2 = ekg_aenderung_anlegen( $seite ); $ok( $k2 !== $k && ! get_post( $k ), 'unveränderte Kopie wird erneuert' ); $k = $k2;
$ok( false !== has_filter( 'content_save_pre', 'wp_filter_post_kses' ), 'HTML-Filter sind wieder an' );

/* Einreichen */
$mails = array(); [ $s ] = $rest( 'red_kg', '/wp/v2/pages/' . $k, array( 'content' => $absatz( 'Neuer Text' ), 'status' => 'pending' ) );
$ok( 200 === $s && in_array( 'frei_kg@example.org', array_column( $mails, 'an' ), true ) && ! in_array( 'frei_kita@example.org', array_column( $mails, 'an' ), true ), 'Einreichen meldet der zuständigen Freigabe', array( $s, array_column( $mails, 'an' ) ) );
$ok( str_contains( $mails[0]['text'] ?? '', 'aenderung=' . $k ) && str_contains( $mails[0]['text'], 'bisherige Fassung online' ) && str_contains( $mails[0]['betreff'], 'Prüfseite & mehr' ), 'Mail führt zur Prüfseite', $mails[0] ?? null );
$ok( $rahmen === get_post( $seite )->post_content && 'publish' === get_post_status( $seite ), 'alte Fassung bleibt online' );
$ok( $k === ekg_aenderung_anlegen( $seite ), 'es gibt nur eine offene Änderung je Inhalt' );
$als( 'frei_kg' ); $e = array_values( array_filter( ekg_freigaben(), static fn( $x ) => $x['id'] === $k ) )[0] ?? null;
$ok( $e && $seite === $e['original'] && 'kirchengemeinde' === $e['bereich'] && $konten['red_kg'] === $e['autor'] && abs( time() - $e['seit'] ) < 60, 'steht in der Liste', $e );
$als( 'frei_kita' ); $ok( ! in_array( $k, array_column( ekg_freigaben(), 'id' ), true ), 'nicht in der Liste der Kita' );
ob_start(); $als( 'frei_kg' ); ekg_seite_aenderung( $k ); $html = ob_get_clean();
$ok( str_contains( $html, 'Neuer</ins>' ) || str_contains( $html, 'Neuer Text' ) && str_contains( $html, 'value="freigeben"' ), 'Prüfseite zeigt den Unterschied' );
ob_start(); $als( 'red_kg' ); ekg_seite_aenderung( $k ); $html = ob_get_clean(); $ok( ! str_contains( $html, 'value="freigeben"' ), 'Redaktion sieht keinen Freigabeknopf' );

/* Freigeben */
[ $s ] = $rest( 'red_kg', '/wp/v2/pages/' . $k, array( 'status' => 'publish' ) ); $ok( 403 === $s, 'Redaktion gibt nicht frei', $s );
[ $s ] = $rest( 'frei_kita', '/wp/v2/pages/' . $k, array( 'status' => 'publish' ) ); $ok( 403 === $s, 'fremde Freigabe gesperrt', $s );
[ $s ] = $rest( 'frei_kg', '/wp/v2/pages/' . $k, array( 'status' => 'publish', 'date' => '2031-01-01T10:00:00' ) ); $ok( 400 === $s && 'pending' === get_post_status( $k ), 'planen geht nicht', $s );
[ $s ] = $rest( 'frei_kg', '/wp/v2/pages/' . $k, array( 'slug' => 'andere-adresse' ) ); $ok( 400 === $s, 'Adresse lässt sich nicht mitändern', $s );
[ $s ] = $rest( 'frei_kg', '/wp/v2/pages/' . $k, array( 'status' => 'private' ) ); $ok( 400 === $s, 'privat geht nicht', $s );
$als( 'red_kg' ); wp_update_post( array( 'ID' => $k, 'post_status' => 'publish' ) ); $ok( 'pending' === get_post_status( $k ) && $rahmen === get_post( $seite )->post_content, 'auch am Editor vorbei nicht' );
wp_set_current_user( 1 ); wp_update_post( array( 'ID' => $seite, 'post_excerpt' => 'Inzwischen ergänzt' ) );   // jemand ändert das Original
$mails = array(); [ $s, $d ] = $rest( 'frei_kg', '/wp/v2/pages/' . $k, array( 'status' => 'publish', 'title' => 'Prüfseite, neuer Titel' ) );
$o = get_post( $seite );
$ok( 200 === $s && true === ( $d['ekg_uebernommen'] ?? null ), 'Freigabe meldet dem Editor den Erfolg', array( $s, $d['ekg_uebernommen'] ?? null ) );
$ok( $absatz( 'Neuer Text' ) === $o->post_content && 'Prüfseite, neuer Titel' === $o->post_title && 'pruefseite' === $o->post_name && 1 === (int) $o->post_author, 'Original hat neuen Text, aber dieselbe Adresse und Urheberin', array( $o->post_title, $o->post_name ) );
$ok( 'Inzwischen ergänzt' === $o->post_excerpt, 'zwischenzeitliche Änderung am Original bleibt' );
$ok( 'geheim' === get_post_meta( $seite, 'ekg_social', true ), 'Stand von Social Media bleibt' );
$ok( ! get_post( $k ) && 0 === ekg_aenderung_original( $k ), 'Kopie ist weg' );
$ok( array( 'red_kg@example.org' ) === array_column( $mails, 'an' ) && str_contains( $mails[0]['text'], get_permalink( $seite ) ), 'Rückmeldung an die Redaktion', $mails );
$ok( (bool) array_filter( wp_get_post_revisions( $seite ), static fn( $r ) => $r->post_content === $absatz( 'Neuer Text' ) ), 'Fassung steht in den Revisionen' );

/* Termin: Felder, Zuordnungen, Kalender */
if ( post_type_exists( 'veranstaltung' ) ) {
	$t = $neu( array( 'post_type' => 'veranstaltung', 'post_title' => 'Prüftermin' ), 'kirchengemeinde', array( 'ekg_beginn' => '2027-03-01T10:00', 'ekg_seite' => array( $seite ), '_ekg_anmeldung' => 'bleibt' ) );
	$als( 'red_kg' ); $k = ekg_aenderung_anlegen( $t );
	[ $s ] = $rest( 'red_kg', '/wp/v2/veranstaltung/' . $k, array( 'status' => 'pending', 'meta' => array( 'ekg_beginn' => '2027-03-02T11:30', 'ekg_abgesagt' => true, 'ekg_auch_in' => array( 'hirtenweg', 'horber-wald' ), 'ekg_seite' => array() ) ) );
	$u = ekg_aenderung_unterschiede( $k );
	$ok( 200 === $s && array( 'meta:ekg_abgesagt', 'meta:ekg_auch_in', 'meta:ekg_beginn', 'meta:ekg_seite' ) === array_keys( $u ), 'nur geänderte Felder', array( $s, array_keys( $u ) ) );
	$ok( array( 'Beginn', 'Dienstag, 2. März 2027, 11.30 Uhr' ) === ekg_angabe_lesbar( 'meta:ekg_beginn', $u['meta:ekg_beginn']['neu'] ), 'Datum ist lesbar', ekg_angabe_lesbar( 'meta:ekg_beginn', $u['meta:ekg_beginn']['neu'] ) );
	$ok( '2027-03-01T10:00' === ekg_termine_liste( array( 'id' => $t ) )[0]['beginn'] && ! ekg_termine_liste( array( 'id' => $k ) ), 'Kalender zeigt noch den alten Beginn und die Kopie nicht' );
	$raum = get_terms( array( 'taxonomy' => 'raum', 'hide_empty' => false ) )[0]; wp_set_object_terms( $t, $raum->term_id, 'raum' );
	$ok( ! array_filter( ekg_raum_konflikte( $k, array( $raum->slug ), array( array( 'beginn' => '2027-03-01T10:00', 'ende' => '' ) ) ), static fn( $x ) => str_contains( $x['text'], 'Prüftermin' ) ), 'Raumprüfung meldet nicht das eigene Original' );
	[ $s ] = $rest( 'frei_kg', '/wp/v2/veranstaltung/' . $k, array( 'status' => 'publish' ) );
	$auch = get_post_meta( $t, 'ekg_auch_in' ); sort( $auch );
	$ok( 200 === $s && '2027-03-02T11:30' === ekg_termine_liste( array( 'id' => $t ) )[0]['beginn'] && array( 'hirtenweg', 'horber-wald' ) === $auch && ! get_post_meta( $t, 'ekg_seite' ) && get_post_meta( $t, 'ekg_abgesagt', true ), 'Felder sind übernommen', array( $s, $auch ) );
	$ok( 'bleibt' === get_post_meta( $t, '_ekg_anmeldung', true ) && has_term( $raum->term_id, 'raum', $t ), 'Anmeldung und inzwischen gewählter Raum bleiben' );
	if ( function_exists( 'ekg_ct_im_abgleich' ) ) {
		ekg_ct_im_abgleich( true ); $g = $neu( array( 'post_type' => 'veranstaltung', 'post_title' => 'Prüfgottesdienst' ), 'kirchengemeinde', array( 'ekg_ct_id' => '987654', 'ekg_beginn' => '2027-03-07T10:00' ) ); ekg_ct_im_abgleich( false );
		$als( 'red_kg' ); $k = ekg_aenderung_anlegen( $g );
		$rest( 'red_kg', '/wp/v2/veranstaltung/' . $k, array( 'title' => 'Anders', 'meta' => array( 'ekg_beginn' => '2027-03-07T11:00', 'ekg_bibelstelle' => 'Psalm 23' ) ) );
		$zahl = (int) $GLOBALS['wpdb']->get_var( "SELECT COUNT(*) FROM {$GLOBALS['wpdb']->postmeta} WHERE meta_key = 'ekg_ct_id' AND meta_value = '987654'" );
		$ok( '987654' === get_post_meta( $k, 'ekg_ct_id', true ) && 1 === $zahl && array( 'meta:ekg_bibelstelle' ) === array_keys( ekg_aenderung_unterschiede( $k ) ), 'Gottesdienst: gesperrte Angaben bleiben, der Abgleich sieht die Kopie nicht', array( $zahl, array_keys( ekg_aenderung_unterschiede( $k ) ) ) );
		wp_delete_post( $k, true );
	}
}

/* Beide Seiten geändert, Bereichswechsel, Aufräumen, Papierkorb */
$p = $neu( array( 'post_title' => 'Prüfnachricht', 'post_content' => $absatz( 'eins' ), 'post_date' => '2026-01-05 10:00:00' ), 'kirchengemeinde' );
update_user_meta( $konten['red_kg'], 'ekg_bereiche', array( 'kirchengemeinde', 'hirtenweg' ) );
$als( 'red_kg' ); $k = ekg_aenderung_anlegen( $p );
[ $s ] = $rest( 'red_kg', '/wp/v2/posts/' . $k, array( 'content' => $absatz( 'zwei' ), 'bereich' => array( $kita ), 'status' => 'pending' ) );
wp_set_current_user( 1 ); wp_update_post( array( 'ID' => $p, 'post_content' => $absatz( 'drei' ) ) );
$u = ekg_aenderung_unterschiede( $k ); $ok( 200 === $s && $u['post:post_content']['doppelt'] && ! $u['tax:bereich']['doppelt'], 'doppelt Geändertes ist gekennzeichnet', array( $s, $u ) );
$als( 'frei_kg' ); $ok( current_user_can( 'edit_post', $k ) && in_array( $k, array_column( ekg_freigaben(), 'id' ), true ), 'beim Bereichswechsel gibt der bisherige Bereich frei' );
$als( 'frei_kita' ); $ok( ! current_user_can( 'edit_post', $k ), 'nicht der neue' );
[ $s ] = $rest( 'frei_kg', '/wp/v2/posts/' . $k, array( 'status' => 'publish' ) );
$ok( 200 === $s && array( 'hirtenweg' ) === ekg_bereiche_des_inhalts( $p ) && '2026-01-05 10:00:00' === get_post( $p )->post_date && $absatz( 'zwei' ) === get_post( $p )->post_content, 'Bereich gewechselt, Datum gleich', $s );
$als( 'red_kg' ); $k = ekg_aenderung_anlegen( $p ); $GLOBALS['wpdb']->update( $GLOBALS['wpdb']->posts, array( 'post_modified' => '2026-01-01 10:00:00' ), array( 'ID' => $k ) ); clean_post_cache( $k );
do_action( 'ekg_herzschlag' ); $ok( ! get_post( $k ), 'unveränderte alte Kopie wird aufgeräumt' );
$k = ekg_aenderung_anlegen( $p ); wp_trash_post( $k ); $ok( null === ekg_offene_aenderung( $p ), 'verworfen heißt: nichts mehr offen' ); wp_delete_post( $k, true );
$k = ekg_aenderung_anlegen( $p ); wp_delete_post( $p, true );
[ $s ] = $rest( 'admin', '/wp/v2/posts/' . $k, array( 'status' => 'publish' ) ); $ok( 200 === $s && 'publish' === get_post_status( $k ), 'ohne Original ist die Kopie ein gewöhnlicher Beitrag', $s ); wp_delete_post( $k, true );

/* Liste: neue Inhalte und Einträge anderer Plugins */
$als( 'red_kg' ); [ $s, $d ] = $rest( 'red_kg', '/wp/v2/posts', array( 'title' => 'Ganz neu', 'status' => 'pending', 'bereich' => array( $kg ) ) ); $alle[] = $d['id'] ?? 0;
$fremd = static fn( array $l ): array => array_merge( $l, array( array( 'id' => 1, 'titel' => '<b>Fremd</b>', 'art' => 'Social-Media-Beitrag', 'seit' => 5, 'link' => 'https://example.org/', 'hinweis' => 'geplant' ), array( 'titel' => 'ohne Link' ) ) );
add_filter( 'ekg_freigaben', $fremd ); $als( 'frei_kg' ); $l = ekg_freigaben(); ob_start(); ekg_seite_freigabe(); $html = ob_get_clean();
$ok( '<b>Fremd</b>' === $l[0]['titel'] && in_array( $d['id'], array_column( $l, 'id' ), true ) && ! in_array( 'ohne Link', array_column( $l, 'titel' ), true ), 'andere Plugins ergänzen die Liste, das Älteste zuerst', $l );
$ok( str_contains( $html, '&lt;b&gt;Fremd' ) && str_contains( $html, 'geplant' ), 'Ausgabe ist maskiert' );
$ok( 1 === count( preg_grep( '/^Zur Freigabe: ' . count( $l ) . ' Einträge$/', array_keys( ekg_abkuerzungen()['Offen'] ) ) ), 'eine gemeinsame Zahl in den Abkürzungen', array_keys( ekg_abkuerzungen()['Offen'] ?? array() ) );
remove_filter( 'ekg_freigaben', $fremd );

/* Liste je Bereich */
$beide = $neu( array( 'post_title' => 'Für beide', 'post_status' => 'pending' ), 'kirchengemeinde' ); wp_set_object_terms( $beide, array( $kg, $kita ), 'bereich' );
$nurk  = $neu( array( 'post_title' => 'Nur für die Kita', 'post_status' => 'pending' ), 'hirtenweg' );
$ids   = static fn( string $b ): array => array_intersect( array( $d['id'], $beide, $nurk ), array_column( ekg_freigaben( $b ), 'id' ) );
$html  = static function ( string $b ): string { $_GET['bereich'] = $b; ob_start(); ekg_seite_freigabe(); unset( $_GET['bereich'] ); return ob_get_clean(); };
$als( 'admin' );
$ok( array( $d['id'], $beide ) === array_values( $ids( 'kirchengemeinde' ) ) && array( $beide, $nurk ) === array_values( $ids( 'hirtenweg' ) ) && 3 === count( $ids( '' ) ), 'Liste je Bereich, Gemeinsames steht in beiden', array( $ids( 'kirchengemeinde' ), $ids( 'hirtenweg' ) ) );
$h = $html( 'hirtenweg' ); $ok( str_contains( $h, 'ekg-bereich-zeile' ) && str_contains( $h, 'Nur für die Kita' ) && ! str_contains( $h, 'Ganz neu' ), 'Seite zeigt nur den gewählten Bereich' );
$h = $html( 'gibt-es-nicht' ); $ok( str_contains( $h, 'Nur für die Kita' ) && str_contains( $h, 'Ganz neu' ), 'unbekannter Bereich zeigt alles' );
$h = $html( 'horber-wald' ); $ok( str_contains( $h, 'wartet zurzeit nichts' ) && str_contains( $h, 'ekg-bereich-zeile' ), 'leerer Bereich führt zurück zu allen' );
$als( 'frei_kita' ); $h = $html( 'kirchengemeinde' ); $ok( str_contains( $h, 'Nur für die Kita' ) && ! str_contains( $h, 'Ganz neu' ) && ! str_contains( $h, 'ekg-bereich-zeile' ), 'mit nur einem Bereich keine Auswahl, Fremdes bleibt verborgen' );

wp_set_current_user( 1 ); foreach ( array_filter( $alle ) as $id ) { wp_delete_post( $id, true ); }
echo $f ? "$f von $n Prüfungen fehlgeschlagen\n" : "alle $n Prüfungen bestanden\n";
