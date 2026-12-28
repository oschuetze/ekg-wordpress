<?php
// Canva für Beitragsbilder und Bilder im Text, Rechte der Redaktion. Aufruf: wp eval-file tests/canva.php   (nur im Test-WordPress, Canva ist nachgestellt)
require_once __DIR__ . '/mock-canva.php';
require_once ABSPATH . 'wp-admin/includes/image.php'; require_once ABSPATH . 'wp-admin/includes/file.php'; require_once ABSPATH . 'wp-admin/includes/media.php';
$f  = 0;
$ok = static function ( $c, string $w, $i = '' ) use ( &$f ): void { echo ( $c ? 'ok ' : 'FEHLER ' ) . $w . ( $c ? '' : ' ' . print_r( $i, true ) ) . "\n"; $f += $c ? 0 : 1; };
$vorher = get_option( 'ekg_social_settings' );
$weg    = array();
$person = static fn( string $name, string $rolle ): int => (int) ( username_exists( $name ) ?: wp_insert_user( array( 'user_login' => $name, 'user_pass' => wp_generate_password(), 'user_email' => "$name@example.org", 'role' => $rolle ) ) );
$rest   = static function ( string $art, string $pfad, array $daten = array() ) { $r = new WP_REST_Request( $art, '/ekg-social/v1' . $pfad ); foreach ( $daten as $k => $v ) { $r->set_param( $k, $v ); } return rest_do_request( $r ); };
$bild   = static function ( int $b, int $h, array $meta ) use ( &$weg ): int {
	$g = imagecreatetruecolor( $b, $h ); $t = wp_tempnam( 'canva.png' ); imagepng( $g, $t );
	$weg[] = $id = media_handle_sideload( array( 'name' => 'canva-start.png', 'tmp_name' => $t ), 0, 'Test: Startbild' );
	foreach ( $meta as $k => $w ) { update_post_meta( $id, $k, $w ); }
	return $id;
};
$log = static function () { $l = (array) get_option( 'ekg_mock_canva_log', array() ); delete_option( 'ekg_mock_canva_log' ); return $l; };
ekg_mock_canva_aufraeumen();
$team = $person( 'canva_redaktion', 'ekg_redaktion' ); $zwei = $person( 'canva_zwei', 'ekg_redaktion' ); $abo = $person( 'canva_abo', 'subscriber' );
wp_set_current_user( 1 );
update_option( 'ekg_social_settings', array( 'testmodus' => true, 'canva_client_id' => 'test-app', 'canva_client_secret' => EKG_Social_Crypt::encrypt( 'geheim' ) ) + (array) $vorher );
$ok( EKG_Social_Canva::configured(), 'eingerichtet' );
$verbinden = static fn( int $p ) => update_user_meta( $p, EKG_Social_Canva::USER_META, EKG_Social_Crypt::encrypt( wp_json_encode( array( 'access' => 'x', 'refresh' => 'y', 'bis' => time() + 3600 ) ) ) );

// Rechte
wp_set_current_user( $abo );  $ok( ! EKG_Social_Canva::darf(), 'ohne Redaktionsrechte kein Canva' );
wp_set_current_user( $team ); $ok( EKG_Social_Canva::darf() && ! current_user_can( 'publish_posts' ), 'Redaktion darf Canva verbinden, aber nicht veröffentlichen' );
$ohne  = $bild( 900, 600, array() );
$foto  = $bild( 900, 600, array( 'ekg_copyright' => 'Foto: Beispiel', 'ekg_copyright_url' => 'https://example.org/foto', '_wp_attachment_image_alt' => 'Kirche im Schnee', 'ekg_fokus' => array( 'x' => 0.2, 'y' => 0.7 ) ) );
$weg[] = $p = wp_insert_post( array( 'post_title' => 'Test: Canva', 'post_status' => 'draft', 'post_author' => $team ) );
wp_set_object_terms( $p, 'kirchengemeinde', 'bereich' );
$weg[] = $online = wp_insert_post( array( 'post_title' => 'Test: online', 'post_status' => 'publish', 'post_author' => 1 ) );
wp_set_object_terms( $online, 'kirchengemeinde', 'bereich' );
$ok( 400 <= $rest( 'POST', "/canva-bild/$p/gestalten", array( 'ziel' => 'text' ) )->get_status(), 'nicht verbunden: kein Design' );
$verbinden( $team ); $verbinden( $zwei );
$ok( 403 === $rest( 'POST', "/canva-bild/$online/gestalten", array( 'ziel' => 'text' ) )->get_status(), 'Veröffentlichtes ändert die Redaktion nur als Arbeitskopie' );
$ok( 403 === $rest( 'POST', "/teilen/$p", array( 'kanaele' => array( 'facebook' ), 'daten' => array() ) )->get_status(), 'Teilen bleibt gesperrt' );
$ok( 200 === $rest( 'POST', "/canva/$p/gestalten", array( 'kanal' => 'facebook' ) )->get_status(), 'Redaktion gestaltet ein Kanalbild' );
wp_set_current_user( $abo ); $ok( 403 === $rest( 'GET', "/canva-bild/$p" )->get_status(), 'Abonnent: kein Zugriff' );
wp_set_current_user( $team ); $log();

// Ohne Startbild
$r = $rest( 'POST', "/canva-bild/$p/gestalten", array( 'ziel' => 'beitragsbild', 'format' => 'hoch' ) )->get_data(); $l = $log();
$ok( 1 === count( $l ) && array( 'type' => 'custom', 'width' => 1414, 'height' => 2000 ) === $l[0][2]['design_type'] && ! isset( $l[0][2]['asset_id'] ), 'leeres Design im gewählten Format', $l );
parse_str( (string) wp_parse_url( $r['edit_url'], PHP_URL_QUERY ), $q );
$ok( strlen( $q['correlation_state'] ) <= 50 && "w$team." . $r['schluessel'] === $q['correlation_state'], 'Kennung für die Rückkehr', $q );
$u = $rest( 'POST', "/canva-bild/$p/uebernehmen", array( 'schluessel' => $r['schluessel'] ) )->get_data(); $weg[] = $a = $u['bild_id'];
$m = static fn( int $id, string $k ) => get_post_meta( $id, $k, true );
$ok( 'Canva' === $m( $a, 'ekg_copyright' ) && 'https://www.canva.com' === $m( $a, 'ekg_copyright_url' ) && $m( $a, 'ekg_nicht_beschneiden' ) && ! $u['copyright_fehlt'], 'Copyright „Canva“ mit Link, nicht beschneiden' );
$ok( 1414 === wp_get_attachment_metadata( $a )['width'] && $p === wp_get_post_parent_id( $a ) && $team === (int) get_post( $a )->post_author, 'Bild gehört zum Inhalt und zur Person' );

// Zweiter Stand: neues Bild, das alte bleibt, geänderte Angaben gelten weiter
update_post_meta( $a, '_wp_attachment_image_alt', 'Plakat' ); update_post_meta( $a, 'ekg_nicht_beschneiden', '' ); $log();
$r2 = $rest( 'POST', "/canva-bild/$p/gestalten", array( 'ziel' => 'beitragsbild', 'bild_id' => $a, 'schluessel' => $r['schluessel'] ) )->get_data();
$ok( $r2['schluessel'] === $r['schluessel'] && ! $log(), 'weiterbearbeiten öffnet dasselbe Design' );
$u2 = $rest( 'POST', "/canva-bild/$p/uebernehmen", array( 'schluessel' => $r['schluessel'] ) )->get_data(); $weg[] = $b = $u2['bild_id'];
$ok( $b !== $a && wp_attachment_is_image( $a ) && $a === $u2['vorher'], 'voriges Bild bleibt in der Mediathek' );
$ok( 'Plakat' === $u2['alt'] && 'Canva' === $m( $b, 'ekg_copyright' ) && ! $m( $b, 'ekg_nicht_beschneiden' ), 'Angaben vom vorigen Stand' );

// Mit Startbild
$log(); $r = $rest( 'POST', "/canva-bild/$p/gestalten", array( 'ziel' => 'text', 'bild_id' => $foto ) )->get_data(); $l = $log();
$ok( str_ends_with( $l[0][1], '/asset-uploads' ) && 1600 === $l[1][2]['design_type']['width'] && 1067 === $l[1][2]['design_type']['height'] && 'asset1' === $l[1][2]['asset_id'], 'Startbild mit seinem Seitenverhältnis', $l );
$u = $rest( 'POST', "/canva-bild/$p/uebernehmen", array( 'schluessel' => $r['schluessel'] ) )->get_data(); $weg[] = $c = $u['bild_id'];
$ok( 'Foto: Beispiel, gestaltet mit Canva' === $m( $c, 'ekg_copyright' ) && 'https://example.org/foto' === $m( $c, 'ekg_copyright_url' ) && 'Kirche im Schnee' === $u['alt'] && 0.2 === (float) $m( $c, 'ekg_fokus' )['x'], 'Nachweis des Fotos bleibt', get_post_meta( $c ) );
$log(); $n = $rest( 'POST', "/canva-bild/$p/gestalten", array( 'ziel' => 'text', 'bild_id' => $c, 'schluessel' => $r['schluessel'], 'neu' => true ) )->get_data(); $l = $log();
$ok( $n['schluessel'] !== $r['schluessel'] && str_ends_with( $l[0][1], '/asset-uploads' ), 'neues Design beginnt wieder mit dem Foto' );
$r = $rest( 'POST', "/canva-bild/$p/gestalten", array( 'ziel' => 'text', 'bild_id' => $ohne ) )->get_data();
$u = $rest( 'POST', "/canva-bild/$p/uebernehmen", array( 'schluessel' => $r['schluessel'] ) )->get_data(); $weg[] = $u['bild_id'];
$ok( $u['copyright_fehlt'] && '' === $m( $u['bild_id'], 'ekg_copyright' ), 'Startbild ohne Copyright: Angabe bleibt Pflicht' );
$ok( array( 2000, 500 ) === EKG_Social_Canva_Bild::groesse( 8000, 2000 ) && array( 1600, 40 ) === EKG_Social_Canva_Bild::groesse( 1000, 1 ) && array( 1800, 1200 ) === EKG_Social_Canva_Bild::groesse( 1800, 1200 ), 'Größen' );

// Andere Personen
wp_set_current_user( $zwei );
$ok( array() === $rest( 'GET', "/canva-bild/$p" )->get_data()['designs'] && 404 === $rest( 'POST', "/canva-bild/$p/uebernehmen", array( 'schluessel' => $r['schluessel'] ) )->get_status(), 'fremde Designs sind nicht erreichbar' );
wp_set_current_user( $team );
$ok( 404 === $rest( 'POST', "/canva-bild/$p/uebernehmen", array( 'schluessel' => 'gibtsnicht' ) )->get_status(), 'unbekanntes Design' );
$d = json_decode( get_user_meta( $team, EKG_Social_Canva_Bild::USER_META, true ), true ); foreach ( $d as &$e ) { $e['ablauf'] = 1; } unset( $e );
update_user_meta( $team, EKG_Social_Canva_Bild::USER_META, wp_slash( wp_json_encode( $d ) ) );
$ok( array() === $rest( 'GET', "/canva-bild/$p" )->get_data()['designs'], 'abgelaufene Designs fallen weg' );

wp_set_current_user( 1 );
foreach ( get_attached_media( 'image', $p ) as $x ) { $weg[] = $x->ID; }
foreach ( array_unique( $weg ) as $id ) { 'attachment' === get_post_type( $id ) ? wp_delete_attachment( $id, true ) : wp_delete_post( $id, true ); }
require_once ABSPATH . 'wp-admin/includes/user.php'; foreach ( array( $team, $zwei, $abo ) as $id ) { wp_delete_user( $id ); }
false === $vorher ? delete_option( 'ekg_social_settings' ) : update_option( 'ekg_social_settings', $vorher );
ekg_mock_canva_aufraeumen();
echo $f ? "$f Fehler\n" : "alles in Ordnung\n"; exit( $f ? 1 : 0 );
