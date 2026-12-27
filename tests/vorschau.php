<?php
/** Vorschau-Link, Blöcke für Texte und Anwendungspasswörter im Test-WordPress: wp eval-file tests/vorschau.php. Räumt hinter sich auf. */
$n = $f = 0;
$ok = static function ( bool $gut, string $was, $ist = null ) use ( &$n, &$f ): void {
	++$n; if ( ! $gut ) { ++$f; echo 'FEHLER ', $was, null === $ist ? '' : ' | ist: ' . wp_json_encode( $ist, JSON_UNESCAPED_UNICODE ), "\n"; }
};

/* Vorschau-Link */
$neu = static fn( string $typ, string $status, array $mehr = array() ): int => wp_insert_post( $mehr + array( 'post_type' => $typ, 'post_status' => $status, 'post_title' => 'Vorschauprobe', 'post_content' => 'Geheimtext', 'post_author' => 1 ) );
$e   = $neu( 'post', 'draft' );
$ok( null === ekg_vorschau_link( $e ), 'ohne Zutun kein Link' );
$l = ekg_vorschau_anlegen( $e );
$ok( $l && str_contains( $l['url'], 'ekg_vorschau=' ) && 32 === strlen( get_post_meta( $e, '_ekg_vorschau', true )['schluessel'] ), 'Link angelegt', $l );
$ok( ekg_vorschau_anlegen( $e )['url'] === $l['url'], 'Verlängern behält die Adresse' );
$m = get_post_meta( $e, '_ekg_vorschau', true );
update_post_meta( $e, '_ekg_vorschau', array( 'bis' => time() - 1 ) + $m );
$ok( null === ekg_vorschau_link( $e ), 'abgelaufener Link gilt nicht' );
$ok( ekg_vorschau_anlegen( $e )['url'] !== $l['url'], 'nach dem Ablauf gibt es eine neue Adresse' );
wp_publish_post( $e );
$ok( ! metadata_exists( 'post', $e, '_ekg_vorschau' ) && null === ekg_vorschau_anlegen( $e ), 'Veröffentlichen beendet den Link' );
$p = $neu( 'page', 'private' ); $ok( null === ekg_vorschau_anlegen( $p ), 'Privates bekommt keinen Link' );
$konto = wp_insert_user( array( 'user_login' => 'vorschau_probe', 'user_pass' => wp_generate_password(), 'user_email' => 'vorschau@example.org', 'role' => 'ekg_redaktion' ) );
update_user_meta( $konto, 'ekg_bereiche', array( 'hirtenweg' ) );
$fremd = $neu( 'page', 'draft' ); wp_set_object_terms( $fremd, 'kirchengemeinde', 'bereich' );
foreach ( array( 0 => 401, $konto => 403, 1 => 200 ) as $wer => $soll ) {
	wp_set_current_user( $wer ); $st = rest_do_request( new WP_REST_Request( 'POST', '/ekg/v1/vorschau/' . $fremd ) )->get_status();
	$ok( $soll === $st, "Link anlegen als Konto $wer", $st );
}
$ok( 200 === rest_do_request( new WP_REST_Request( 'DELETE', '/ekg/v1/vorschau/' . $fremd ) )->get_status() && null === ekg_vorschau_link( $fremd ), 'Link widerrufen' );

/* Anwendungspasswörter: aus, solange niemand welche hat */
add_filter( 'wp_is_application_passwords_available', '__return_true' );
$ok( ! wp_is_application_passwords_available_for_user( $konto ), 'ohne vorhandene Passwörter ausgeblendet' );
WP_Application_Passwords::create_new_application_password( $konto, array( 'name' => 'Probe' ) );
$ok( wp_is_application_passwords_available_for_user( $konto ), 'vorhandene bleiben sichtbar und lassen sich widerrufen' );

/* Zahlen */
foreach ( array( '1.234,5' => 1234.5, '1234.5' => 1234.5, '1.480' => 1480.0, '12,5 %' => 12.5, '−3' => -3.0, '40.000 €' => 40000.0, '0.25' => .25, 'Taufen' => null, '' => null ) as $t => $soll ) {
	$ok( $soll === ekg_diagramm_zahl( (string) $t ), "Zahl „{$t}“", ekg_diagramm_zahl( (string) $t ) );
}
$d = ekg_diagramm_daten( ";2025;2026\nTaufen; 3; 4\n\nTrauungen; 5" );
$ok( array( '2025', '2026' ) === $d['reihen'] && array( 'Trauungen', array( 5.0, null ) ) === $d['zeilen'][1], 'Reihen mit Jahreszahlen, fehlender Wert', $d );
$d = ekg_diagramm_daten( "Jahr\tMitglieder\n2020\t4210" );
$ok( array( 'Mitglieder' ) === $d['reihen'] && array( array( '2020', array( 4210.0 ) ) ) === $d['zeilen'], 'aus Excel eingefügt', $d );
$ok( array() === ekg_diagramm_daten( "nur Text\nohne Werte" )['zeilen'], 'Text ohne Werte ergibt kein Diagramm' );
$ok( "12,50\u{a0}€" === ekg_diagramm_wert( 12.5, '€' ) && "1.200\u{a0}€" === ekg_diagramm_wert( 1200.0, '€' ), 'Beträge', array( ekg_diagramm_wert( 12.5, '€' ), ekg_diagramm_wert( 1200.0, '€' ) ) );

/* Ausgabe */
$dia = static fn( array $a ): string => do_blocks( '<!-- wp:ekg/diagramm ' . serialize_block_attributes( $a ?: array( 'titel' => 'Leer' ) ) . ' /-->' );
$h = $dia( array( 'art' => 'fortschritt', 'daten' => "Dach; 12.500; 40.000\nVoll; 900; 100\nAnteil; 60", 'einheit' => '€' ) );
$ok( str_contains( $h, 'width:31.25%' ) && str_contains( $h, 'width:100%' ) && ! wp_script_is( 'ekg-diagramm' ), 'Fortschrittsbalken brauchen keine Bibliothek', $h );
$h = $dia( array( 'titel' => '<b>x</b>"', 'daten' => '<img src=x onerror=alert(1)>; 3' ) );
$ok( ! str_contains( $h, '<img' ) && ! str_contains( $h, '<b>' ) && wp_script_is( 'ekg-diagramm' ), 'Eingaben sind maskiert, Bibliothek angefordert', $h );
$ok( '' === $dia( array() ), 'leeres Diagramm bleibt unsichtbar' );
$ok( '' === trim( do_blocks( '<!-- wp:ekg/infobox --><!-- wp:paragraph --><p></p><!-- /wp:paragraph --><!-- /wp:ekg/infobox -->' ) ), 'leere Infobox bleibt unsichtbar' );
foreach ( array( 'post', 'page', 'veranstaltung' ) as $typ ) {
	$ok( ! array_diff( array( 'ekg/infobox', 'ekg/zeitleiste', 'ekg/zeitleiste-eintrag', 'ekg/diagramm', 'core/audio' ), ekg_bloecke_erlaubt( $typ, false ) ), "Blöcke bei $typ einfügbar" );
}

foreach ( array( $e, $p, $fremd ) as $id ) { wp_delete_post( $id, true ); }
require_once ABSPATH . 'wp-admin/includes/user.php'; wp_delete_user( $konto );
echo $f ? "$f von $n Prüfungen fehlgeschlagen\n" : "Alle $n Prüfungen bestanden\n";
