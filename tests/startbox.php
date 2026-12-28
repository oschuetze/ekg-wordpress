<?php
/** Startseiten-Box: Zeitraum, Knopf, Gottesdienste aus dem Kalender, Kopieren, Platz, Rechte. Nach demo.php: wp eval-file tests/startbox.php (Webserver muss laufen). Räumt hinter sich auf. */
$n = $f = 0;
$ok = static function ( bool $gut, string $was, $ist = null ) use ( &$n, &$f ): void { ++$n; if ( ! $gut ) { ++$f; echo 'FEHLER ', $was, null === $ist ? '' : ' | ist: ' . wp_json_encode( $ist, JSON_UNESCAPED_UNICODE ), "\n"; } };
wp_set_current_user( 1 );
$weg = array(); $platz_vorher = get_option( 'ekg_startbox_platz' );
delete_option( 'ekg_startbox_platz' );
$tag = static fn( int $t ): string => wp_date( 'Y-m-d', time() + $t * DAY_IN_SECONDS );
$rest = static function ( array $daten, int $id = 0 ) use ( &$weg ): WP_REST_Response {
	$a = new WP_REST_Request( 'POST', '/wp/v2/ekg_startbox' . ( $id ? '/' . $id : '' ) ); $a->set_body_params( $daten ); $r = rest_do_request( $a );
	if ( ! $id && 201 === $r->get_status() ) { $weg[] = $r->get_data()['id']; }
	return $r;
};
$box = static fn( string $titel, array $meta, string $status = 'publish' ): WP_REST_Response => $rest( array( 'title' => $titel, 'content' => "<!-- wp:paragraph -->\n<p>Text zu $titel</p>\n<!-- /wp:paragraph -->", 'status' => $status, 'meta' => $meta ) );
$start = static fn( string $mehr = '' ): string => html_entity_decode( (string) wp_remote_retrieve_body( wp_remote_get( home_url( '/' . $mehr ), array( 'timeout' => 30 ) ) ), ENT_QUOTES | ENT_HTML5, 'UTF-8' );

/* Prüfungen beim Veröffentlichen */
foreach ( array(
	'ohne Ende'          => array( array(), 400 ),
	'Ende vor Beginn'    => array( array( 'ekg_box_von' => $tag( 3 ), 'ekg_box_bis' => $tag( 1 ) ), 400 ),
	'Knopf ohne Ziel'    => array( array( 'ekg_box_bis' => $tag( 3 ), 'ekg_box_knopf' => 'Los' ), 400 ),
	'halber Zeitraum'    => array( array( 'ekg_box_bis' => $tag( 3 ), 'ekg_box_gd_von' => $tag( 1 ) ), 400 ),
) as $was => [ $meta, $soll ] ) { $r = $box( 'FALSCH', $meta ); $ok( $soll === $r->get_status(), $was, $r->get_data() ); }
$ok( 201 === $box( 'ENTWURF', array(), 'draft' )->get_status(), 'Entwurf darf unvollständig sein' );

/* Zeitraum */
$ids = array();
foreach ( array( 'HEUTE' => array( $tag( 0 ), $tag( 0 ) ), 'OFFEN' => array( '', $tag( 5 ) ), 'KOMMT' => array( $tag( 1 ), $tag( 5 ) ), 'VORBEI' => array( $tag( -5 ), $tag( -1 ) ) ) as $name => [ $von, $bis ] ) {
	$r = $box( 'BOX ' . $name, array( 'ekg_box_von' => $von, 'ekg_box_bis' => $bis, 'ekg_box_knopf' => 'Zur Anmeldung', 'ekg_box_ziel' => 'https://example.org/' . $name ) ); $ids[ $name ] = $r->get_data()['id'] ?? 0; $ok( 201 === $r->get_status(), "anlegen $name", $r->get_data() );
}
$h = $start();
$ok( str_contains( $h, 'BOX HEUTE' ) && str_contains( $h, 'BOX OFFEN' ) && ! str_contains( $h, 'BOX KOMMT' ) && ! str_contains( $h, 'BOX VORBEI' ) && ! str_contains( $h, 'ENTWURF' ), 'nur die Boxen von heute' );
$ok( strpos( $h, 'BOX HEUTE' ) < strpos( $h, 'BOX OFFEN' ), 'was zuerst abläuft, steht vorn' );
$ok( str_contains( $h, 'href="https://example.org/HEUTE">Zur Anmeldung</a>' ) && str_contains( $h, 'Text zu BOX HEUTE' ), 'Text und Knopf' );
$ok( array( 'auf der Startseite', 'kommt noch', 'abgelaufen' ) === array_map( 'ekg_startbox_stand', array( $ids['HEUTE'], $ids['KOMMT'], $ids['VORBEI'] ) ), 'Stand in der Liste' );

/* Platz */
$lage = static fn( string $h ): bool => strpos( $h, 'class="startbox"' ) < strpos( $h, 'class="fenster' . ( str_contains( $h, 'class="fenster karten' ) ? ' karten' : '"' ) );
$ok( $lage( $h ), 'voreingestellt ganz oben' );
update_option( 'ekg_startbox_platz', 'unten' ); $h = $start(); $ok( str_contains( $h, 'BOX HEUTE' ) && ! $lage( $h ), 'unter dem Fenster' );
update_option( 'ekg_startbox_platz', 'Unsinn' ); $ok( 'oben' === ekg_startbox_platz(), 'ungültiger Platz' ); delete_option( 'ekg_startbox_platz' );

/* Vorab ansehen: nur für Berechtigte */
$ok( ! str_contains( $start( '?startbox=' . $ids['KOMMT'] ), 'BOX KOMMT' ), 'Gäste sehen keine künftige Box' );
$_GET['startbox'] = (string) $ids['KOMMT']; $ok( array( $ids['KOMMT'] ) === wp_list_pluck( ekg_startboxen(), 'ID' ), 'Berechtigte sehen sie' ); unset( $_GET['startbox'] );
wp_set_current_user( 0 ); $ok( 401 === rest_do_request( new WP_REST_Request( 'GET', '/wp/v2/ekg_startbox' ) )->get_status(), 'Schnittstelle nur für Mitarbeitende' ); wp_set_current_user( 1 );

/* Gottesdienste */
$gd = static function ( string $titel, string $beginn, string $art = 'gottesdienst', string $bereich = 'kirchengemeinde' ) use ( &$weg ): int {
	$id = wp_insert_post( array( 'post_type' => 'veranstaltung', 'post_title' => $titel, 'post_status' => 'publish' ) ); $weg[] = $id;
	update_post_meta( $id, 'ekg_beginn', $beginn ); wp_set_object_terms( $id, $art, 'terminart' ); wp_set_object_terms( $id, $bereich, 'bereich' ); return $id;
};
$gd( 'GD Vorabend', '2031-12-24T00:00' ); $gd( 'GD Familie', '2031-12-24T15:30' ); $gd( 'GD Mitternacht', '2031-12-25T00:00' ); $aus = $gd( 'GD Fest', '2031-12-25T10:00' ); $gd( 'GD Lieder', '2031-12-26T10:00' ); $gd( 'GD Spät', '2031-12-27T00:00' ); $gd( 'GD Danach', '2031-12-27T10:00' );
$gd( 'GD Kita', '2031-12-24T10:00', 'gottesdienst', 'hirtenweg' ); $gd( 'GD Konzert', '2031-12-25T18:00', 'konzert' );
$kurz = static fn(): array => array_map( static fn( array $e ): array => array_map( static fn( array $x ): string => str_replace( "\u{a0}", ' ', $x['uhr'] ) . ' ' . get_the_title( $x['termin']['id'] ), $e ), ekg_startbox_gottesdienste( '2031-12-24', '2031-12-26' ) );
$soll = array( '2031-12-24' => array( '15.30 Uhr GD Familie', '24.00 Uhr GD Mitternacht' ), '2031-12-25' => array( '10.00 Uhr GD Fest' ), '2031-12-26' => array( '10.00 Uhr GD Lieder', '24.00 Uhr GD Spät' ) );
$ok( $soll === $kurz(), 'Gottesdienste nach Tagen, Mitternacht beim Abend davor', $kurz() );
update_post_meta( $aus, 'ekg_abgesagt', '1' ); $ok( array( 'fällt aus GD Fest' ) === $kurz()['2031-12-25'], 'Absage', $kurz() ); delete_post_meta( $aus, 'ekg_abgesagt' );
$spaeter = static fn(): string => '2031-12-25'; add_filter( 'ekg_heute', $spaeter ); $ok( array( '2031-12-25', '2031-12-26' ) === array_keys( $kurz() ), 'vergangene Tage fallen weg', $kurz() ); remove_filter( 'ekg_heute', $spaeter );
add_filter( 'ekg_heute', $spaeter ); $x = get_post( $ids['KOMMT'] ); $alt = array( get_post_meta( $x->ID, 'ekg_box_gd_von', true ), get_post_meta( $x->ID, 'ekg_box_gd_bis', true ) );
update_post_meta( $x->ID, 'ekg_box_gd_von', '2031-12-24' ); update_post_meta( $x->ID, 'ekg_box_gd_bis', '2031-12-26' );
$tage = static fn(): int => substr_count( ekg_startbox_html( $x ), '<h3>' ); $normal = $tage(); $_GET['startbox'] = (string) $x->ID; $ok( 2 === $normal && 3 === $tage(), 'nur die Vorschau zeigt auch vergangene Tage', array( $normal, $tage() ) );
unset( $_GET['startbox'] ); update_post_meta( $x->ID, 'ekg_box_gd_von', $alt[0] ); update_post_meta( $x->ID, 'ekg_box_gd_bis', $alt[1] ); remove_filter( 'ekg_heute', $spaeter );
$rest( array( 'meta' => array( 'ekg_box_gd_von' => '2031-12-24', 'ekg_box_gd_bis' => '2031-12-26' ) ), $ids['HEUTE'] );
$h = ekg_startbox_html( get_post( $ids['HEUTE'] ) ); $ok( str_contains( $h, '<h3>Mittwoch, 24. Dezember</h3>' ) && str_contains( $h, get_permalink( $aus ) ), 'Box mit Gottesdiensten', $h );

/* Kopieren */
$k = ekg_kopieren( $ids['HEUTE'] ); $weg[] = $k;
$ok( 'draft' === get_post_status( $k ) && str_contains( get_post( $k )->post_content, 'Text zu BOX HEUTE' ) && 'Zur Anmeldung' === get_post_meta( $k, 'ekg_box_knopf', true ), 'Text und Knopf kommen mit' );
$ok( '' === implode( '', array_map( static fn( $m ) => get_post_meta( $k, $m, true ), array( 'ekg_box_von', 'ekg_box_bis', 'ekg_box_ziel', 'ekg_box_gd_von', 'ekg_box_gd_bis' ) ) ), 'Tage und Ziel sind leer' );
$ok( $tag( 0 ) === get_post_meta( $ids['HEUTE'], 'ekg_box_bis', true ), 'das Original bleibt' );

/* Rechte */
$person = static function ( string $rolle, array $bereiche ): int { $u = wp_insert_user( array( 'user_login' => 'sb' . wp_generate_password( 8, false ), 'user_pass' => wp_generate_password(), 'user_email' => wp_generate_password( 8, false ) . '@example.org', 'role' => $rolle ) ); update_user_meta( $u, 'ekg_bereiche', $bereiche ); return $u; };
$kita = $person( 'ekg_freigabe', array( 'hirtenweg' ) ); $frei = $person( 'ekg_freigabe', array( 'kirchengemeinde' ) ); $red = $person( 'ekg_redaktion', array( 'kirchengemeinde' ) );
$ok( ! user_can( $kita, 'edit_post', $ids['HEUTE'] ) && user_can( $frei, 'edit_post', $ids['HEUTE'] ) && ! user_can( $red, 'edit_post', $ids['HEUTE'] ), 'bearbeiten' );
wp_set_current_user( $kita ); $ok( 403 === $box( 'KITA', array( 'ekg_box_bis' => $tag( 1 ) ) )->get_status(), 'Kita legt keine Box an' );
wp_set_current_user( $red ); $ok( ekg_darf_mit_freigabe_aendern( $ids['HEUTE'] ), 'Redaktion ändert mit Freigabe' );
$c = ekg_aenderung_anlegen( $ids['HEUTE'] ); $weg[] = $c; $r = $rest( array( 'title' => 'BOX NEU', 'status' => 'pending' ), $c ); $ok( 200 === $r->get_status(), 'einreichen', $r->get_data() );
wp_set_current_user( $frei ); $ok( in_array( $c, array_column( ekg_freigaben(), 'id' ), true ), 'steht unter „Zur Freigabe“' );
$rest( array( 'status' => 'publish' ), $c ); $ok( 'BOX NEU' === get_the_title( $ids['HEUTE'] ) && $tag( 0 ) === get_post_meta( $ids['HEUTE'], 'ekg_box_bis', true ), 'freigegeben' );
wp_set_current_user( 1 );

require_once ABSPATH . 'wp-admin/includes/user.php';
foreach ( $weg as $id ) { wp_delete_post( $id, true ); } foreach ( array( $kita, $frei, $red ) as $u ) { wp_delete_user( $u ); }
false === $platz_vorher ? delete_option( 'ekg_startbox_platz' ) : update_option( 'ekg_startbox_platz', $platz_vorher );
echo $f ? "$f von $n Prüfungen gescheitert\n" : "alle $n Prüfungen bestanden\n";
