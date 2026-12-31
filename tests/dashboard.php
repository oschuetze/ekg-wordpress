<?php
/** Eigene Kästen auf dem Dashboard: wer sieht welchen, und was steht darin. Nach demo.php: wp eval-file tests/dashboard.php. Räumt hinter sich auf. */
foreach ( array( 'dashboard', 'template', 'screen', 'class-wp-screen', 'update', 'plugin' ) as $d ) { require_once ABSPATH . "wp-admin/includes/$d.php"; }
foreach ( array( 'verwaltung', 'einrichten', 'dashboard' ) as $d ) { require_once WP_PLUGIN_DIR . "/ekg-anmeldung/includes/$d.php"; }
$n = $f = 0;
$ok = static function ( bool $gut, string $was, $ist = null ) use ( &$n, &$f ): void { ++$n; if ( ! $gut ) { ++$f; echo 'FEHLER ', $was, null === $ist ? '' : ' | ist: ' . wp_json_encode( $ist, JSON_UNESCAPED_UNICODE ), "\n"; } };
add_filter( 'pre_wp_mail', '__return_true' );
$konten = array();
foreach ( array( 'dash_red' => array( 'ekg_redaktion', 'kirchengemeinde' ), 'dash_frei' => array( 'ekg_freigabe', 'kirchengemeinde' ), 'dash_kita' => array( 'ekg_freigabe', 'hirtenweg' ) ) as $name => [ $rolle, $ber ] ) {
	$konten[ $name ] = username_exists( $name ) ?: wp_insert_user( array( 'user_login' => $name, 'user_pass' => 'test-' . $name, 'user_email' => $name . '@example.org', 'role' => $rolle ) );
	update_user_meta( $konten[ $name ], 'ekg_bereiche', array( $ber ) );
}
$als     = static function ( string $wer ) use ( $konten ): void { wp_set_current_user( $konten[ $wer ] ?? 1 ); };
$kaesten = static function (): array {
	set_current_screen( 'dashboard' ); $GLOBALS['wp_meta_boxes'] = array(); $GLOBALS['wp_dashboard_control_callbacks'] = array();
	add_action( 'welcome_panel', 'wp_welcome_panel' ); wp_dashboard_setup(); $ids = array();
	foreach ( $GLOBALS['wp_meta_boxes']['dashboard'] ?? array() as $spalte ) { foreach ( $spalte as $stufe ) { $ids = array_merge( $ids, array_keys( array_filter( $stufe ) ) ); } }
	return $ids;
};
$inhalt = static function ( string $id ): string { ob_start(); ( ekg_dashboard_kaesten()[ $id ]['inhalt'] ?? '__return_null' )(); return html_entity_decode( ob_get_clean(), ENT_QUOTES | ENT_HTML5, 'UTF-8' ); };
$weg = array();
$neu = static function ( array $p, string $bereich, array $meta = array() ) use ( &$weg ): int {
	wp_set_current_user( 1 ); $id = wp_insert_post( wp_slash( $p + array( 'post_status' => 'publish', 'post_type' => 'veranstaltung' ) ) ); $weg[] = $id;
	wp_set_object_terms( $id, $bereich, 'bereich' ); foreach ( $meta as $k => $w ) { update_post_meta( $id, $k, $w ); }
	return $id;
};
$tag = static fn( int $t, string $uhr = '10:00' ): string => wp_date( 'Y-m-d', time() + $t * DAY_IN_SECONDS ) . 'T' . $uhr;

/* Wer sieht was? */
$alle = array( 'ekg_schnellzugriff', 'ekg_freigabe', 'ekg_termine', 'ekg_anmeldungen', 'ekg_social', 'ekg_aktualisierungen' );
$als( 'admin' );     $k = $kaesten(); $ok( ! array_diff( $alle, $k ), 'Administration sieht alle sechs', $k );
$ok( ! array_intersect( array( 'dashboard_quick_press', 'dashboard_primary' ), $k ) && ! has_action( 'welcome_panel', 'wp_welcome_panel' ), 'Kästen von WordPress sind weg', $k );
$ok( in_array( 'dashboard_right_now', $k, true ) && in_array( 'dashboard_activity', $k, true ), 'Auf einen Blick und Aktivität bleiben', $k );
foreach ( array( 'dash_red', 'dash_frei' ) as $wer ) { $als( $wer ); $k = $kaesten(); $ok( ! array_diff( array_slice( $alle, 0, 5 ), $k ) && ! in_array( 'ekg_aktualisierungen', $k, true ), "$wer: alles außer Aktualisierungen", $k ); }
$als( 'dash_kita' ); $k = $kaesten(); $ok( ! array_diff( array_slice( $alle, 0, 4 ), $k ) && ! array_intersect( array_slice( $alle, 4 ), $k ), 'Kita: kein Social Media, keine Aktualisierungen', $k );
wp_set_current_user( 0 ); $ok( ! ekg_dashboard_kaesten(), 'ohne Anmeldung kein Kasten' );
$als( 'admin' ); $behalten = static fn(): array => array(); add_filter( 'ekg_dashboard_entfernen', $behalten ); $ok( in_array( 'dashboard_quick_press', $kaesten(), true ), 'über den Filter bleiben sie' ); remove_filter( 'ekg_dashboard_entfernen', $behalten );

/* Schnellzugriff */
$als( 'dash_red' );  $ok( array( 'Neue Nachricht', 'Neuer Termin', 'Neuer Gemeindebrief', 'Neuer Social-Media-Beitrag' ) === array_keys( ekg_schnellzugriff() ), 'vier Knöpfe', ekg_schnellzugriff() );
$als( 'dash_kita' ); $ok( array( 'Neue Nachricht', 'Neuer Termin' ) === array_keys( ekg_schnellzugriff() ), 'Kita legt weder Gemeindebrief noch Social-Media-Beitrag an', ekg_schnellzugriff() );

/* Jahreslosung: roter Knopf ab Dezember, wenn die des kommenden Jahres fehlt */
$heute = '2030-11-30'; $uhr = static function () use ( &$heute ): string { return $heute; }; add_filter( 'ekg_heute', $uhr );
$losung = static function ( int $jahr, string $status ) use ( &$weg ): int { $id = wp_insert_post( array( 'post_type' => 'jahreslosung', 'post_status' => $status, 'post_title' => "DASH $jahr" ) ); update_post_meta( $id, 'ekg_jahr', $jahr ); $weg[] = $id; return $id; };
$losung( 2030, 'publish' );
$als( 'dash_red' ); $ok( ! ekg_jahreslosung_knopf(), 'im November noch kein Knopf', ekg_jahreslosung_knopf() );
$heute = '2030-12-01'; $ok( array( 'Neue Jahreslosung 2031' ) === array_keys( ekg_jahreslosung_knopf() ) && str_contains( $inhalt( 'schnellzugriff' ), 'ekg-knopf-rot' ), 'ab 1. Dezember roter Knopf', $inhalt( 'schnellzugriff' ) );
$heute = '2031-01-01'; $ok( array( 'Neue Jahreslosung 2031' ) === array_keys( ekg_jahreslosung_knopf() ), 'nach dem Jahreswechsel bleibt er', ekg_jahreslosung_knopf() );
$als( 'dash_kita' ); $ok( ! ekg_jahreslosung_knopf(), 'Kita sieht ihn nicht' );
$heute = '2030-12-01'; $als( 'dash_red' ); $entwurf = $losung( 2031, 'draft' ); $ok( ! ekg_jahreslosung_knopf(), 'ein Entwurf genügt' );
wp_trash_post( $entwurf ); $ok( (bool) ekg_jahreslosung_knopf(), 'im Papierkorb zählt er nicht' );

$heute = '2030-06-01'; $ok( 2030 === (int) get_post_meta( ekg_jahreslosung_aktuell()->ID ?? 0, 'ekg_jahr', true ), 'im laufenden Jahr steht die Losung auf der Startseite' );
$heute = '2031-01-01'; $ok( null === ekg_jahreslosung_aktuell() && ! str_contains( do_blocks( '<!-- wp:ekg/jahreslosung /-->' ), 'DASH' ), 'fehlt die neue, erscheint nicht die alte', do_blocks( '<!-- wp:ekg/jahreslosung /-->' ) );
$heute = '2030-12-01';

/* Jahreslosung: Mail an die Administration am 30. Dezember */
$post = array(); $geht = true; $fang = static function ( $x, array $m ) use ( &$post, &$geht ): bool { $post[] = $m; return $geht; }; add_filter( 'pre_wp_mail', $fang, 20, 2 );
$merker = get_option( 'ekg_jahreslosung_erinnert' ); delete_option( 'ekg_jahreslosung_erinnert' );
$erinnern = static function ( string $tag ) use ( &$heute, &$post ): array { $heute = $tag; $post = array(); do_action( 'ekg_herzschlag' ); return array_values( array_filter( $post, static fn( array $m ): bool => str_contains( $m['subject'], 'Jahreslosung' ) ) ); };
$ok( ! $erinnern( '2030-12-29' ), 'am 29. noch keine Mail' );
$geht = false; $erinnern( '2030-12-30' ); $geht = true;
$m = $erinnern( '2030-12-30' ); $ok( count( ekg_admin_mails() ) === count( $m ) && 'Erinnerung: Jahreslosung 2031 fehlt' === $m[0]['subject'] && str_contains( $m[0]['message'], 'jahr=2031' ), 'am 30. an alle Administratoren, nach gescheitertem Versand erneut', $m );
$ok( ! $erinnern( '2030-12-31' ), 'nur einmal' );
delete_option( 'ekg_jahreslosung_erinnert' ); $offen = $losung( 2031, 'pending' );
$m = $erinnern( '2030-12-31' ); $ok( 'Erinnerung: Jahreslosung 2031 freigeben' === ( $m[0]['subject'] ?? '' ) && str_contains( html_entity_decode( $m[0]['message'], ENT_QUOTES | ENT_HTML5, 'UTF-8' ), 'post=' . $offen . '&action=edit' ), 'nicht freigegeben: Mail mit Link zum Eintrag', $m );
delete_option( 'ekg_jahreslosung_erinnert' ); wp_update_post( array( 'ID' => $offen, 'post_status' => 'publish' ) ); $ok( ! $erinnern( '2030-12-30' ), 'freigegeben: keine Mail' );
remove_filter( 'pre_wp_mail', $fang, 20 ); false === $merker ? delete_option( 'ekg_jahreslosung_erinnert' ) : update_option( 'ekg_jahreslosung_erinnert', $merker, false );
remove_filter( 'ekg_heute', $uhr );
$ok( array( 'cb', 'title', 'ekg_jahr', 'date' ) === array_keys( apply_filters( 'manage_jahreslosung_posts_columns', array( 'cb' => '', 'title' => 'Titel', 'date' => 'Datum' ) ) ), 'Spalte „Jahr“ rechts vom Titel' );

/* Zur Freigabe */
$neu( array( 'post_type' => 'post', 'post_status' => 'pending', 'post_title' => 'DASH <b>Eingereicht</b> & mehr', 'post_content' => 'x' ), 'kirchengemeinde' );
$als( 'dash_frei' ); $ok( str_contains( $inhalt( 'freigabe' ), 'post.php?action=edit&post=' . end( $weg ) ), 'Eingereichtes mit Link', $inhalt( 'freigabe' ) );
$als( 'dash_kita' ); $ok( ! str_contains( $inhalt( 'freigabe' ), 'Eingereicht</' ) && ! str_contains( $inhalt( 'freigabe' ), 'DASH' ), 'fremder Bereich nicht' );

/* Nächste Termine */
$bild = wp_insert_attachment( array( 'post_title' => 'DASH-Bild', 'post_mime_type' => 'image/jpeg', 'post_status' => 'inherit' ), '2026/12/dash.jpg' ); $weg[] = $bild;
$leer  = $neu( array( 'post_title' => 'DASH leer', 'post_content' => '<!-- wp:paragraph --><p>&nbsp;</p><!-- /wp:paragraph -->' ), 'kirchengemeinde', array( 'ekg_beginn' => $tag( 1 ), '_thumbnail_id' => $bild ) );
$voll  = $neu( array( 'post_title' => 'DASH fertig', 'post_content' => '<p>Herzliche Einladung.</p>' ), 'hirtenweg', array( 'ekg_beginn' => $tag( 2 ) ) );
$ab    = $neu( array( 'post_title' => 'DASH abgesagt' ), 'kirchengemeinde', array( 'ekg_beginn' => $tag( 3 ), 'ekg_abgesagt' => '1' ) );
$spaet = $neu( array( 'post_title' => 'DASH später' ), 'kirchengemeinde', array( 'ekg_beginn' => $tag( 20 ) ) );
$serie = $neu( array( 'post_title' => 'DASH Serie', 'post_content' => 'Text' ), 'kirchengemeinde', array( 'ekg_beginn' => $tag( 1 ), 'ekg_serie' => 'FREQ=DAILY' ) );
$ok( array( 'Es gibt noch keinen Text.', 'Bei einem Bild fehlt das Copyright.' ) === ekg_termin_luecken( $leer ), 'leerer Absatz und Bild ohne Copyright fallen auf', ekg_termin_luecken( $leer ) );
update_post_meta( $bild, 'ekg_copyright', 'Foto: Test' ); $ok( 1 === count( ekg_termin_luecken( $leer ) ), 'mit Copyright bleibt nur der Text' );
wp_set_object_terms( $leer, 'gottesdienst', 'terminart' ); $ok( ! ekg_termin_luecken( $leer ), 'Gottesdienst braucht keinen eigenen Text', ekg_termin_luecken( $leer ) );
delete_post_meta( $bild, 'ekg_copyright' ); $ok( array( 'Bei einem Bild fehlt das Copyright.' ) === ekg_termin_luecken( $leer ), 'fehlendes Copyright fällt auch beim Gottesdienst auf', ekg_termin_luecken( $leer ) );
$ok( ! ekg_termin_luecken( $voll ) && ! ekg_termin_luecken( $ab ), 'fertige und abgesagte Termine ohne Hinweis' );
$als( 'dash_frei' ); $ids = array_column( ekg_dashboard_termine(), 'id' );
$ok( in_array( $leer, $ids, true ) && in_array( $ab, $ids, true ) && ! in_array( $spaet, $ids, true ) && ! in_array( $voll, $ids, true ), 'eigener Bereich, 14 Tage', $ids );
$ok( count( $ids ) === count( array_unique( $ids ) ), 'jede Serie nur einmal', $ids );
$als( 'dash_kita' ); $ids = array_column( ekg_dashboard_termine(), 'id' ); $ok( in_array( $voll, $ids, true ) && ! in_array( $leer, $ids, true ), 'Kita sieht ihre eigenen', $ids );
$als( 'dash_red' ); $ok( ! str_contains( $inhalt( 'termine' ), 'post.php?action=edit&post=' . $leer . '"' ), 'Redaktion bekommt keinen Link, den sie nicht öffnen darf' );

/* Anmeldungen */
$konfig = static fn( array $k ): array => array_merge( ekg_anm_vorgabe(), array( 'aktiv' => true ), $k );
$t1 = $neu( array( 'post_title' => 'DASH Freizeit' ), 'kirchengemeinde', array( 'ekg_beginn' => $tag( 30 ), EKG_ANM_META => $konfig( array( 'plaetze' => 2, 'personen' => array( $konten['dash_red'] ), 'ende' => $tag( 10, '18:00' ) ) ) ) );
$t2 = $neu( array( 'post_title' => 'DASH Ausflug' ), 'kirchengemeinde', array( 'ekg_beginn' => $tag( 5 ), EKG_ANM_META => $konfig( array( 'personen' => array( $konten['dash_red'] ) ) ) ) );
$t3 = $neu( array( 'post_title' => 'DASH vorbei' ), 'kirchengemeinde', array( 'ekg_beginn' => $tag( 30 ), EKG_ANM_META => $konfig( array( 'personen' => array( $konten['dash_red'] ), 'ende' => $tag( -1 ) ) ) ) );
foreach ( array( 'Anna', 'Bernd', 'Clara' ) as $wer ) { ekg_anm_eintragen( $t1, ekg_anm_konfig( $t1 ), array( 'name' => "$wer Geheim", 'mail' => strtolower( $wer ) . '@example.org', 'felder' => array(), 'personen' => array( array( 'name' => "$wer Geheim", 'felder' => array() ) ) ) ); }
$als( 'dash_red' ); $h = $inhalt( 'anmeldungen' ); $ids = array_column( ekg_anm_laufende(), 'id' );
$ok( array( $t2, $t1 ) === $ids, 'laufende, nächster Schluss zuerst, geschlossene nicht', $ids );
$ok( str_contains( $h, '2 von 2 Plätzen belegt, 1 auf der Warteliste' ) && str_contains( $h, '18.00' ) && str_contains( $h, '0 angemeldet, Plätze unbegrenzt' ), 'Plätze, Warteliste, Schluss', $h );
$ok( ! str_contains( $h, 'Geheim' ) && ! str_contains( $h, 'example.org' ), 'keine Namen und Adressen' );
$als( 'dash_frei' ); $ok( ! ekg_anm_laufende() && ! str_contains( $inhalt( 'anmeldungen' ), 'DASH' ), 'nicht eingetragen: keine Zahlen, auch nicht im selben Bereich' );
$als( 'admin' ); $ok( ! array_diff( array( $t1, $t2 ), array_column( ekg_anm_laufende(), 'id' ) ), 'Administration sieht sie' );

/* Geplante Beiträge */
$b = $neu( array( 'post_type' => EKG_Social_Beitrag::TYP, 'post_title' => 'DASH Post', 'post_status' => 'draft' ), 'kirchengemeinde' );
global $wpdb; $wpdb->insert( EKG_Social_Planung::tabelle(), array( 'post_id' => $b, 'zeit' => time() + 60, 'stand' => 'geplant', 'kanaele' => 'facebook,google', 'ergebnis' => '[]', 'grund' => '' ) );
$h = $inhalt( 'social' ); $ok( str_contains( $h, 'DASH Post' ) && str_contains( $h, 'Facebook, Google-Profil' ) && str_contains( $h, 'Noch nicht freigegeben' ), 'Geplantes mit Kanälen und Hinweis', $h );

/* Aktualisierungen, ohne Abruf */
$falsch = static fn() => (object) array( 'last_checked' => time(), 'checked' => array(), 'response' => array( 'ekg-kern/ekg-kern.php' => (object) array( 'slug' => 'ekg-kern', 'new_version' => '99.0', 'plugin' => 'ekg-kern/ekg-kern.php' ) ) );
add_filter( 'pre_site_transient_update_plugins', $falsch ); $h = $inhalt( 'aktualisierungen' );
$ok( str_contains( $h, 'EKG Kern' ) && str_contains( $h, '→ 99.0' ) && str_contains( $h, 'plugin=ekg-kern' ), 'Update mit Version und „Was ist neu?“', $h );
remove_filter( 'pre_site_transient_update_plugins', $falsch );

/* Zwei-Faktor-Anmeldung. Ohne das Plugin „Two Factor“ steht eine kleine Attrappe für dessen Abfrage. */
$als( 'admin' );
if ( ! class_exists( 'Two_Factor_Core' ) ) {
	$ok( ! isset( ekg_dashboard_kaesten()['zwei_faktor'] ), 'ohne Two Factor kein Kasten' );
	class Two_Factor_Core { public static function is_user_using_two_factor( $person = null ) { return (bool) apply_filters( 'two_factor_is_required_for_user', false, $person ); } }
}
$konten['dash_adm'] = wp_insert_user( array( 'user_login' => 'dash_adm', 'user_pass' => 'test-dash_adm', 'user_email' => 'dash_adm@example.org', 'display_name' => 'DASH <i>Kim</i>', 'role' => 'administrator' ) );
wp_update_user( array( 'ID' => $konten['dash_red'], 'display_name' => 'DASH Redaktion' ) );
$mit     = array( $konten['dash_frei'] );
$faktor  = static function ( $an, $person ) use ( &$mit ): bool { return in_array( $person->ID, $mit, true ); };
$hinweis = static function (): string { set_current_screen( 'dashboard' ); ob_start(); do_action( 'admin_notices' ); return html_entity_decode( ob_get_clean(), ENT_QUOTES | ENT_HTML5, 'UTF-8' ); };
add_filter( 'two_factor_is_required_for_user', $faktor, 10, 2 );
$h = $inhalt( 'zwei_faktor' ); $r = ekg_zwei_faktor_stand()['rollen'];
$ok( str_contains( $h, 'Kim' ) && ! str_contains( $h, '<i>' ) && str_contains( $h, 'Nicht eingeschaltet' ), 'Administratoren mit Namen und Stand', $h );
$ok( ! str_contains( $h, 'DASH Redaktion' ) && 1 === $r['ekg_freigabe']['an'] && 2 <= $r['ekg_freigabe']['alle'] && 0 === $r['ekg_redaktion']['an'], 'andere Rollen nur als Zahl', $r );
$h = $hinweis(); $ok( str_contains( $h, 'Ihr eigenes Konto' ) && str_contains( $h, '#two-factor-options' ) && str_contains( $h, 'Außerdem fehlt sie bei: ' ), 'Hinweis für sich und andere', $h );
$mit = array( 1 ); $h = $hinweis(); $ok( ! str_contains( $h, 'Ihr eigenes Konto' ) && str_contains( $h, 'Noch nicht eingeschaltet bei: ' ), 'Hinweis nur für andere', $h );
$mit = get_users( array( 'role' => 'administrator', 'fields' => 'ID' ) ); $mit = array_map( 'intval', $mit );
$ok( ! str_contains( $hinweis(), 'Zwei-Faktor' ) && isset( ekg_dashboard_kaesten()['zwei_faktor'] ), 'alle Administratoren geschützt: kein Hinweis, Kasten bleibt' );
$mit = array();
foreach ( array( 'dash_red', 'dash_frei' ) as $wer ) { $als( $wer ); $ok( ! isset( ekg_dashboard_kaesten()['zwei_faktor'] ) && ! str_contains( $hinweis(), 'Zwei-Faktor' ), "$wer sieht weder Kasten noch Hinweis" ); }
remove_filter( 'two_factor_is_required_for_user', $faktor );

$wpdb->delete( EKG_Social_Planung::tabelle(), array( 'post_id' => $b ) ); $wpdb->query( $wpdb->prepare( 'DELETE FROM ' . ekg_anm_tabelle() . ' WHERE termin = %d', $t1 ) );
foreach ( $weg as $id ) { wp_delete_post( $id, true ); }
require_once ABSPATH . 'wp-admin/includes/user.php'; foreach ( $konten as $id ) { wp_delete_user( $id ); }
echo $f ? "$f von $n Prüfungen gescheitert\n" : "alle $n Prüfungen bestanden\n";
