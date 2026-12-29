<?php
// Social Media: Vorrat, Planung, Wiederholen. Aufruf: wp eval-file tests/social.php   (nur im Test-WordPress, leert die Liste der Sendungen)
global $wpdb;
$f  = 0;
$ok = static function ( $c, string $w, $i = '' ) use ( &$f ): void { echo ( $c ? 'ok ' : 'FEHLER ' ) . $w . ( $c ? '' : ' ' . print_r( $i, true ) ) . "\n"; $f += $c ? 0 : 1; };
$P  = 'EKG_Social_Planung';
$t  = EKG_Social_Planung::tabelle();
$wpdb->query( "DELETE FROM $t" );
$optionen = array( 'ekg_social_settings' => get_option( 'ekg_social_settings' ), 'ekg_social_meta' => get_option( 'ekg_social_meta' ) );
$weg = array();
$mails = array();
add_filter( 'pre_wp_mail', static function ( $x, $m ) use ( &$mails ) { $mails[] = $m; return true; }, 10, 2 );
$person = static function ( string $name, string $rolle ) use ( &$weg ): int {
	$id = username_exists( $name ) ?: wp_insert_user( array( 'user_login' => $name, 'user_pass' => wp_generate_password(), 'user_email' => "$name@example.org", 'role' => $rolle ) );
	return $id;
};
$chef = $person( 'sm_freigabe', 'ekg_freigabe' );
$team = $person( 'sm_redaktion', 'ekg_redaktion' );
$kita = $person( 'sm_kita', 'ekg_freigabe' );
update_user_meta( $kita, 'ekg_bereiche', array( 'kita-hirtenweg' ) );
$neu  = static function ( array $a, array $meta = array() ) use ( &$weg ): int {
	$id = wp_insert_post( wp_slash( $a + array( 'post_status' => 'publish', 'post_type' => EKG_Social_Beitrag::TYP, 'post_title' => 'Kopf hoch!' ) ) );
	foreach ( $meta as $k => $v ) { update_post_meta( $id, $k, wp_slash( $v ) ); }
	return $weg[] = $id;
};
$rest = static function ( string $art, string $pfad, array $daten = array() ) { $r = new WP_REST_Request( $art, $pfad ); foreach ( $daten as $k => $v ) { $r->set_param( $k, $v ); } return rest_do_request( $r ); };
$in   = static fn( string $wann ): string => wp_date( 'Y-m-d\TH:i', strtotime( $wann ) );
$faellig = static fn( int $id, int $vor = 60 ) => $wpdb->update( $t, array( 'zeit' => time() - $vor ), array( 'id' => $id ) );
update_option( 'ekg_social_settings', array( 'testmodus' => true, 'hashtags' => '#test', 'ig_linkhinweis' => 'Link in der Bio.', 'absender' => 'Test' ) );
delete_option( 'ekg_social_meta' );
wp_set_current_user( $chef );

// Rechte
$b = $neu( array( 'post_content' => "<!-- wp:paragraph -->\n<p>Erster <strong>Satz</strong> &amp; mehr.<br>Neue Zeile.</p>\n<!-- /wp:paragraph -->\n\n<!-- wp:paragraph -->\n<p>Zweiter Absatz.</p>\n<!-- /wp:paragraph -->" ), array( 'ekg_social_link' => 'https://example.org/predigt' ) );
$pfad = '/ekg-social/v1/planung/' . $b;
wp_set_current_user( 0 );
$ok( 401 === $rest( 'GET', '/wp/v2/ekg_social_beitrag' )->get_status() && 401 === $rest( 'GET', '/wp/v2/ekg_social_beitrag/' . $b )->get_status(), 'Vorbereitetes ist nicht öffentlich' );
$ok( ! is_post_type_viewable( EKG_Social_Beitrag::TYP ), 'keine Seite auf der Website' );
wp_set_current_user( $team );
$ok( current_user_can( 'ekg_social_vorbereiten' ) && 403 === $rest( 'POST', $pfad, array( 'kanaele' => array( 'facebook' ), 'zeit' => $in( '+1 day' ) ) )->get_status(), 'Redaktion bereitet vor, plant aber nicht' );
wp_set_current_user( $kita );
$ok( ! current_user_can( 'ekg_social_vorbereiten' ) && ! current_user_can( 'edit_post', $b ), 'Kita bearbeitet die Beiträge der Gemeinde nicht' );
wp_set_current_user( $team );
$e = $neu( array( 'post_status' => 'draft', 'post_title' => 'Entwurf vom Team' ) );
wp_update_post( array( 'ID' => $e, 'post_status' => 'pending' ) );
$ok( $mails && str_contains( implode( ' ', array_column( $mails, 'to' ) ), 'sm_freigabe@' ), 'Mail zur Freigabe', $mails );
wp_set_current_user( $chef );
$mails = array();
wp_update_post( array( 'ID' => $e, 'post_status' => 'publish' ) );
$ok( 1 === count( $mails ) && str_starts_with( $mails[0]['subject'], 'Freigegeben' ), 'Mail nach der Freigabe', $mails );

// Vorschläge
$v = EKG_Social_Vorschlag::effektiv( get_post( $b ) );
$ok( "Erster Satz & mehr.\nNeue Zeile.\n\nZweiter Absatz.\n\nMehr dazu: https://example.org/predigt" === $v['facebook']['text'], 'Text mit Absätzen und Link', $v['facebook']['text'] );
$ok( str_ends_with( $v['instagram']['text'], "Link in der Bio.\n\n#test" ) && 'Kopf hoch!' === $v['instagram']['bild_titel'] && 'STANDARD' === $v['google']['typ'], 'Instagram und Google', $v );

// Planen
$r = $rest( 'POST', $pfad, array( 'kanaele' => array( 'facebook', 'instagram' ), 'zeit' => $in( '+1 day' ) ) );
$ok( 200 === $r->get_status() && 1 === count( $r->get_data() ), 'eingeplant', $r->get_data() );
$nr = $r->get_data()[0]['id'];
$ok( wp_next_scheduled( EKG_Social_Planung::HAKEN, array( $nr ) ) === EKG_Social_Planung::eine( $nr )->zeit, 'Aufgabe steht zur richtigen Zeit' );
$ok( 409 === $rest( 'POST', $pfad, array( 'kanaele' => array( 'facebook' ), 'zeit' => $in( '+1 day' ) ) )->get_status(), 'nicht doppelt zur selben Zeit' );
$ok( 400 === $rest( 'POST', $pfad, array( 'kanaele' => array( 'facebook' ), 'zeit' => $in( '-1 hour' ) ) )->get_status() && 400 === $rest( 'POST', $pfad, array( 'kanaele' => array( 'facebook' ), 'zeit' => '2027-02-31T10:00' ) )->get_status(), 'Vergangenheit und falsches Datum abgelehnt' );
$sommer = new DateTimeImmutable( ( (int) wp_date( 'Y' ) + 1 ) . '-07-01T17:00', wp_timezone() );
$ok( EKG_Social_Planung::zeit_lesen( $sommer->format( 'Y-m-d\TH:i' ) ) === $sommer->getTimestamp(), 'Sommerzeit' );
EKG_Social_Planung::abarbeiten();
$ok( 'geplant' === EKG_Social_Planung::eine( $nr )->stand, 'vor der Zeit geschieht nichts' );
$ok( true === EKG_Social_Planung::verschieben( $nr, $in( '+3 days' ) ) && wp_next_scheduled( EKG_Social_Planung::HAKEN, array( $nr ) ) === EKG_Social_Planung::eine( $nr )->zeit, 'verschoben' );

// Senden im Testmodus, ohne angemeldete Person, mit dem Text von jetzt
wp_update_post( array( 'ID' => $b, 'post_content' => '<!-- wp:paragraph --><p>Verbessert.</p><!-- /wp:paragraph -->' ) );
$faellig( $nr );
wp_set_current_user( 0 );
EKG_Social_Planung::abarbeiten();
$p = EKG_Social_Planung::eine( $nr );
$ok( 'fertig' === $p->stand && $p->ergebnis['facebook']['test'] && str_starts_with( $p->ergebnis['facebook']['text'], 'Verbessert.' ), 'gesendet mit dem aktuellen Text', $p );
$ok( 2 === count( EKG_Social_Share::log( $b ) ) && str_contains( EKG_Social_Share::log( $b )[0]['nutzer'], '(geplant)' ), 'Protokoll am Beitrag' );
wp_set_current_user( $chef );
$ok( is_wp_error( EKG_Social_Planung::verschieben( $nr, $in( '+5 days' ) ) ) && is_wp_error( EKG_Social_Planung::loeschen( $nr ) ), 'Gesendetes lässt sich nicht verschieben oder löschen' );

// Echt senden, Meta nachgebaut
update_option( 'ekg_social_settings', array( 'testmodus' => false, 'hashtags' => '#test', 'absender' => 'Test' ) );
update_option( 'ekg_social_meta', array( 'page_id' => '1', 'page_name' => 'Seite', 'page_token' => EKG_Social_Crypt::encrypt( 'x' ), 'ig_id' => '2', 'ig_username' => 'test' ) );
$anfragen = array();
$kaputt   = false;
$mock     = static function ( $x, $a, $url ) use ( &$anfragen, &$kaputt ) {
	$anfragen[] = array( $url, $a['body'] ?? array() );
	$k = match ( true ) {
		$kaputt && str_contains( $url, '/2/media' )  => array( 'error' => array( 'message' => 'Absicht', 'code' => 1 ) ),
		str_contains( $url, 'media_publish' )        => array( 'id' => '99' ),
		str_contains( $url, '/2/media' )             => array( 'id' => '98' ),
		str_contains( $url, '/98' )                  => array( 'status_code' => 'FINISHED' ),
		str_contains( $url, '/99' )                  => array( 'permalink' => 'https://www.instagram.com/p/x/' ),
		default                                      => array( 'id' => '1_5' ),
	};
	return array( 'response' => array( 'code' => isset( $k['error'] ) ? 400 : 200, 'message' => '' ), 'headers' => array(), 'cookies' => array(), 'body' => wp_json_encode( $k ) );
};
add_filter( 'pre_http_request', $mock, 10, 3 );
$post_anzahl = static function ( string $teil ) use ( &$anfragen ): int { return count( array_filter( $anfragen, static fn( $q ) => str_contains( $q[0], $teil ) ) ); };
$nr = EKG_Social_Planung::planen( get_post( $b ), array( 'facebook', 'instagram', 'google' ), $in( '+1 day' ) );
$ok( array( 'facebook', 'instagram' ) === EKG_Social_Planung::eine( $nr )->kanaele, 'nicht verbundene Kanäle fallen weg' );
$faellig( $nr );
EKG_Social_Planung::abarbeiten();
EKG_Social_Planung::abarbeiten();
$p = EKG_Social_Planung::eine( $nr );
$ok( 'fertig' === $p->stand && 'https://www.instagram.com/p/x/' === $p->ergebnis['instagram']['url'], 'noch einmal gesendet, mit Link', $p );
$ok( 1 === $post_anzahl( 'media_publish' ) && 1 === $post_anzahl( '/1/feed' ), 'jeder Kanal genau einmal', $anfragen );

// Fehler auf einem Kanal
$kaputt = true; $mails = array();
$nr = EKG_Social_Planung::planen( get_post( $b ), array( 'facebook', 'instagram' ), $in( '+1 day' ) );
$faellig( $nr ); EKG_Social_Planung::abarbeiten();
$p = EKG_Social_Planung::eine( $nr );
$ok( 'fehler' === $p->stand && $p->ergebnis['facebook']['ok'] && ! $p->ergebnis['instagram']['ok'] && str_contains( $p->grund, 'Instagram' ) && ! str_contains( $p->grund, 'Facebook' ), 'Fehler je Kanal festgehalten', $p );
$ok( 1 === count( $mails ) && 'sm_freigabe@example.org' === $mails[0]['to'], 'Mail an die planende Person', $mails );
$kaputt = false; $anfragen = array();

// Wann nicht gesendet wird
$pruefe = static function ( int $id, int $vor = 60 ) use ( $in, $faellig ): object {
	$nr = EKG_Social_Planung::planen( get_post( $id ), array( 'facebook' ), $in( '+1 day' ) );
	$faellig( $nr, $vor ); EKG_Social_Planung::abarbeiten();
	return EKG_Social_Planung::eine( $nr );
};
$entwurf = $neu( array( 'post_status' => 'draft' ) );
$p = $pruefe( $entwurf );
$ok( 'geplant' === $p->stand, 'nicht freigegeben: wartet' );
wp_update_post( array( 'ID' => $entwurf, 'post_status' => 'publish' ) ); EKG_Social_Planung::abarbeiten();
$ok( 'fertig' === EKG_Social_Planung::eine( $p->id )->stand, 'nach der Freigabe geht er hinaus' );
$entwurf = $neu( array( 'post_status' => 'draft' ) );
$ok( 'gestoppt' === $pruefe( $entwurf, 13 * HOUR_IN_SECONDS )->stand, 'nie freigegeben: nach zwölf Stunden Schluss' );
$ok( 'gestoppt' === $pruefe( $b, 13 * HOUR_IN_SECONDS )->stand, 'viel zu spät: nicht mehr senden' );
$termin = static fn( string $von, array $m = array() ) => $neu( array( 'post_type' => 'veranstaltung', 'post_title' => 'Konzert' ), $m + array( 'ekg_beginn' => $in( $von ), 'ekg_ort' => 'Kirche' ) );
$ok( 'gestoppt' === $pruefe( $termin( '+5 days', array( 'ekg_abgesagt' => '1' ) ) )->stand, 'abgesagter Termin' );
$ok( 'gestoppt' === $pruefe( $termin( '-1 hour' ), 2 * HOUR_IN_SECONDS )->stand, 'Termin inzwischen vorbei' );
$ok( 'fertig' === $pruefe( $termin( '-3 days' ) )->stand, 'Rückblick auf einen alten Termin geht' );
$papier = $neu( array() );
$nr = EKG_Social_Planung::planen( get_post( $papier ), array( 'facebook' ), $in( '+1 day' ) );
wp_trash_post( $papier ); $faellig( $nr ); EKG_Social_Planung::abarbeiten();
$ok( 'gestoppt' === EKG_Social_Planung::eine( $nr )->stand, 'Beitrag im Papierkorb' );

// Beitrag und Teilen zur selben Zeit
$n = $neu( array( 'post_type' => 'post', 'post_status' => 'future', 'post_title' => 'Morgen', 'post_date' => wp_date( 'Y-m-d H:i:s', time() + 3600 ) ) );
$nr = EKG_Social_Planung::planen( get_post( $n ), array( 'facebook' ), $in( '+2 hours' ) );
$wpdb->update( $wpdb->posts, array( 'post_date' => wp_date( 'Y-m-d H:i:s', time() - 60 ), 'post_date_gmt' => gmdate( 'Y-m-d H:i:s', time() - 60 ) ), array( 'ID' => $n ) ); clean_post_cache( $n );
$faellig( $nr ); $anfragen = array(); EKG_Social_Planung::abarbeiten();
$ok( 'publish' === get_post_status( $n ) && 'fertig' === EKG_Social_Planung::eine( $nr )->stand && str_contains( print_r( $anfragen, true ), '/morgen' ), 'erst veröffentlicht, dann geteilt', $anfragen );

// Serie: nächster Einzeltermin statt des ersten
$s = $termin( '-20 days', array( 'ekg_serie' => 'FREQ=WEEKLY' ) );
ekg_termin_neu_berechnen( $s );
$ok( EKG_Social_Vorschlag::termin( get_post( $s ) )['beginn'] > $in( 'now' ), 'Serie nennt den nächsten Termin', EKG_Social_Vorschlag::termin( get_post( $s ) ) );

// Unterbrochen
$nr = EKG_Social_Planung::planen( get_post( $b ), array( 'facebook' ), $in( '+1 day' ) );
$wpdb->update( $t, array( 'stand' => 'laeuft', 'ergebnis' => wp_json_encode( array( 'seit' => time() - 3600 ) ) ), array( 'id' => $nr ) );
$anfragen = array(); EKG_Social_Planung::abarbeiten();
$ok( 'fehler' === EKG_Social_Planung::eine( $nr )->stand && ! $anfragen, 'Unterbrochenes wird nicht wiederholt' );

// Sofort teilen: leere Felder bleiben leer, Eintrag in der Übersicht
$vorher = EKG_Social_Planung::anzahl( array( 'fertig' ) );
$r = $rest( 'POST', '/ekg-social/v1/teilen/' . $b, array( 'kanaele' => array( 'facebook' ), 'daten' => EKG_Social_Vorschlag::effektiv( get_post( $b ) ) ) );
$ok( 200 === $r->get_status() && $r->get_data()['ergebnisse']['facebook']['ok'] && EKG_Social_Planung::anzahl( array( 'fertig' ) ) === $vorher + 1 && '' === get_post_meta( $b, 'ekg_social', true ), 'sofort geteilt', $r->get_data() );

// Freigabe fehlt: Dringendes zuerst, Entwürfe von Nachrichten nur, wenn sie eingeplant sind
$offen = array();
foreach ( array( array( EKG_Social_Beitrag::TYP, 'draft' ), array( EKG_Social_Beitrag::TYP, 'pending' ), array( 'post', 'draft' ), array( 'post', 'pending' ), array( EKG_Social_Beitrag::TYP, 'publish' ) ) as [ $typ, $stand ] ) { $offen[] = $neu( array( 'post_type' => $typ, 'post_status' => $stand ) ); }
EKG_Social_Planung::planen( get_post( $offen[2] ), array( 'facebook' ), $in( '+2 days' ) );
EKG_Social_Planung::planen( get_post( $offen[4] ), array( 'facebook' ), $in( '+2 days' ) );
$ist = array_values( array_intersect( array_map( static fn( $e ) => $e['post']->ID, EKG_Social_Planung::ohne_freigabe() ), $offen ) );
$ok( array( $offen[2], $offen[1], $offen[0] ) === $ist, 'Freigabe fehlt', array( $offen, $ist ) );

// Gemeinsame Liste „Zur Freigabe“ von EKG Kern
EKG_Social_Planung::planen( get_post( $offen[1] ), array( 'facebook' ), $in( '+3 days' ) );
$liste = static fn( int $wer ): array => ( static function () use ( $wer, $offen ): array { wp_set_current_user( $wer ); return EKG_Social_Beitrag::freigaben( array( array( 'id' => $offen[3], 'original' => 0 ), array( 'id' => $offen[3], 'original' => $offen[4], 'hinweis' => 'Änderung' ) ) ); } )();
$l = $liste( $chef ); $neu_dabei = array_values( array_filter( $l, static fn( $e ) => in_array( $e['id'], array( $offen[0], $offen[1], $offen[4] ), true ) ) );
$ok( 1 === count( $neu_dabei ) && $offen[1] === $neu_dabei[0]['id'] && str_contains( $neu_dabei[0]['hinweis'], 'geplant' ) && abs( time() - $neu_dabei[0]['seit'] ) < 600, 'Eingereichtes steht in der gemeinsamen Liste', $l );
$ok( empty( $l[0]['hinweis'] ) && str_starts_with( $l[1]['hinweis'], 'Änderung, für Social Media geplant' ), 'Zeitpunkt bei anderen Inhalten, bei Änderungen vom Original', $l );
$ok( ! in_array( $offen[1], array_column( $liste( $kita ), 'id' ), true ) && in_array( $offen[1], array_column( $liste( $team ), 'id' ), true ), 'die Redaktion sieht Eingereichtes, eine Kita nicht' );
wp_set_current_user( $chef );

// Fokuspunkt in der Mediathek
$foto = (int) ( get_posts( array( 'post_type' => 'attachment', 'post_mime_type' => 'image', 'post_status' => 'inherit', 'numberposts' => 1, 'fields' => 'ids' ) )[0] ?? 0 );
$fokus_vorher = metadata_exists( 'post', $foto, 'ekg_fokus' ) ? get_post_meta( $foto, 'ekg_fokus', true ) : null;
delete_post_meta( $foto, 'ekg_fokus' );
$fokus = static function ( array $werte ) use ( $foto ) { apply_filters( 'attachment_fields_to_save', array( 'ID' => $foto ), $werte ); return metadata_exists( 'post', $foto, 'ekg_fokus' ) ? implode( '|', EKG_Social_Images::focus( $foto ) ) : 'leer'; };
$html  = apply_filters( 'attachment_fields_to_edit', array(), get_post( $foto ) )['ekg_fokus_x']['html'] ?? '';
$ok( str_contains( $html, '[ekg_fokus_alt]" value="50,50"' ) && 4 === substr_count( $html, 'ekg-fokus-ausschnitt' ), 'Mediathek zeigt Fokuspunkt und vier Ausschnitte', $html );
$ok( 'leer' === $fokus( array( 'ekg_copyright_url' => '' ) ) && 'leer' === $fokus( array( 'ekg_fokus_x' => '50', 'ekg_fokus_y' => '50', 'ekg_fokus_alt' => '50,50' ) ), 'Andere Felder speichern lässt den Fokuspunkt in Ruhe' );
$ok( '0.2|0.75' === $fokus( array( 'ekg_fokus_x' => '20', 'ekg_fokus_y' => '75', 'ekg_fokus_alt' => '50,50' ) ), 'Fokuspunkt gespeichert', EKG_Social_Images::focus( $foto ) );
$ok( '0.2|0.75' === $fokus( array( 'ekg_fokus_x' => 'abc', 'ekg_fokus_y' => '', 'ekg_fokus_alt' => '' ) ) && '1|0' === $fokus( array( 'ekg_fokus_x' => '140', 'ekg_fokus_y' => '-3', 'ekg_fokus_alt' => '' ) ), 'Ungültiges verworfen, Werte begrenzt' );
null === $fokus_vorher ? delete_post_meta( $foto, 'ekg_fokus' ) : update_post_meta( $foto, 'ekg_fokus', $fokus_vorher );

// Seite für den Link im Instagram-Profil
$dateien  = static fn( int $id ): array => glob( wp_upload_dir()['basedir'] . "/ekg-social/insta-$id-*.jpg" ) ?: array();
$ids      = static fn(): array => wp_list_pluck( EKG_Social_Linkseite::beitraege( 24 ), 'ID' );
$teilen   = static fn( int $id, array $kanaele = array( 'instagram' ) ) => $rest( 'POST', '/ekg-social/v1/teilen/' . $id, array( 'kanaele' => $kanaele, 'daten' => EKG_Social_Vorschlag::effektiv( get_post( $id ) ) ) );
$testmodus = static fn( bool $an ) => update_option( 'ekg_social_settings', array( 'testmodus' => $an, 'hashtags' => '#test', 'absender' => 'Test' ) );
$wpdb->query( "DELETE FROM $t" );
$ok( 'publish' === get_post_status( get_page_by_path( 'instagram' ) ) && str_ends_with( untrailingslashit( EKG_Social_Linkseite::adresse() ), '/instagram' ), 'Seite „Instagram“ ist angelegt' );
$ok( ! $ids() && str_contains( do_blocks( '<!-- wp:ekg/instagram-links /-->' ), 'Alle Termine' ), 'noch nichts geteilt: Hinweis und Links' );
$probe = array(
	'nachricht' => $neu( array( 'post_type' => 'post', 'post_title' => 'Neue & alte Lieder' ) ),
	'termin'    => $termin( '+5 days' ),
	'mit'       => $neu( array( 'post_title' => 'Aus der Predigt' ), array( 'ekg_social_link' => 'https://example.org/predigt' ) ),
	'ohne'      => $neu( array( 'post_title' => 'Ohne Link' ) ),
	'passwort'  => $neu( array( 'post_type' => 'post', 'post_password' => 'geheim' ) ),
	'facebook'  => $neu( array( 'post_type' => 'post' ) ),
	'test'      => $neu( array( 'post_type' => 'post' ) ),
);
set_post_thumbnail( $probe['nachricht'], $foto );
$testmodus( true ); $teilen( $probe['test'] ); $testmodus( false );
$teilen( $probe['facebook'], array( 'facebook' ) );
foreach ( array( 'nachricht', 'termin', 'mit', 'ohne', 'passwort' ) as $k ) { $teilen( $probe[ $k ] ); }
$ok( array( $probe['mit'], $probe['termin'], $probe['nachricht'] ) === $ids(), 'nur wirklich auf Instagram Geteiltes mit öffentlichem Ziel, Neuestes zuerst', array( $probe, $ids() ) );
$html = do_blocks( '<!-- wp:ekg/instagram-links /-->' );
$ok( str_contains( $html, 'href="' . get_permalink( $probe['nachricht'] ) . '">Neue &amp; alte Lieder<' ) && str_contains( $html, 'href="https://example.org/predigt"' ) && 3 === substr_count( $html, '<img ' ), 'Links und Bilder', $html );
$ok( str_contains( $html, 'bildnachweis' ) && 540 === ( getimagesize( $dateien( $probe['nachricht'] )[0] )[0] ?? 0 ), 'Bildnachweis, kleine Kopie des gesendeten Bildes' );
$alt = $dateien( $probe['nachricht'] );
wp_update_post( array( 'ID' => $probe['nachricht'], 'post_title' => 'Anderer Titel' ) ); do_blocks( '<!-- wp:ekg/instagram-links /-->' );
$ok( $alt === $dateien( $probe['nachricht'] ), 'Bild bleibt das von Instagram' );
$teilen( $probe['nachricht'] );
$ok( 1 === count( $dateien( $probe['nachricht'] ) ) && $alt !== $dateien( $probe['nachricht'] ) && $probe['nachricht'] === $ids()[0] && 3 === count( $ids() ), 'noch einmal geteilt: steht oben, nur einmal, mit neuem Bild' );
$kaputt = true; $teilen( $probe['facebook'], array( 'facebook', 'instagram' ) ); $kaputt = false;
$ok( ! in_array( $probe['facebook'], $ids(), true ), 'auf Instagram gescheitert: nicht auf der Seite' );
EKG_Social_Linkseite::ausblenden( $probe['nachricht'], true );
$ok( ! in_array( $probe['nachricht'], $ids(), true ) && ! $dateien( $probe['nachricht'] ), 'ausgeblendet, Kopie gelöscht' );
$testmodus( true ); $teilen( $probe['nachricht'] ); $testmodus( false );
$ok( ! in_array( $probe['nachricht'], $ids(), true ), 'der Testmodus blendet nichts wieder ein' );
EKG_Social_Linkseite::ausblenden( $probe['nachricht'], false ); do_blocks( '<!-- wp:ekg/instagram-links /-->' );
$ok( in_array( $probe['nachricht'], $ids(), true ) && 1 === count( $dateien( $probe['nachricht'] ) ), 'wieder eingeblendet, fehlendes Bild neu erzeugt' );
$kopie = wp_insert_attachment( array( 'post_title' => 'Foto', 'post_mime_type' => 'image/jpeg' ), get_attached_file( $foto ) );
rename( $dateien( $probe['nachricht'] )[0], wp_upload_dir()['basedir'] . "/ekg-social/insta-{$probe['nachricht']}-$kopie-x.jpg" );
do_action( 'delete_attachment', $kopie, get_post( $kopie ) );
$ok( ! $dateien( $probe['nachricht'] ) && $dateien( $probe['termin'] ), 'gelöschtes Foto verschwindet, andere Bilder bleiben' );
$wpdb->delete( $wpdb->posts, array( 'ID' => $kopie ) ); clean_post_cache( $kopie );
wp_update_post( array( 'ID' => $probe['termin'], 'post_status' => 'draft' ) );
$ok( ! in_array( $probe['termin'], $ids(), true ), 'zurückgezogene Inhalte verschwinden' );
wp_delete_post( $probe['termin'], true );
$ok( ! $dateien( $probe['termin'] ), 'mit dem Beitrag verschwindet das Bild' );

// Endgültig gelöscht
$nr = EKG_Social_Planung::planen( get_post( $b ), array( 'facebook' ), $in( '+1 day' ) );
wp_delete_post( $b, true );
$ok( null === EKG_Social_Planung::eine( $nr ) && ! wp_next_scheduled( EKG_Social_Planung::HAKEN, array( $nr ) ), 'mit dem Beitrag verschwindet die Planung' );

remove_filter( 'pre_http_request', $mock );
foreach ( $weg as $id ) { wp_delete_post( $id, true ); }
foreach ( array( $chef, $team, $kita ) as $u ) { require_once ABSPATH . 'wp-admin/includes/user.php'; wp_delete_user( $u ); }
$wpdb->query( "DELETE FROM $t" );
foreach ( $optionen as $k => $w ) { false === $w ? delete_option( $k ) : update_option( $k, $w ); }
echo $f ? "$f Fehler\n" : "alles in Ordnung\n";
exit( $f ? 1 : 0 );
