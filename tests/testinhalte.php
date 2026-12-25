<?php
/** Prüft ekg-testinhalte: ergänzen, nichts doppelt, vollständig entfernen. wp eval-file tests/testinhalte.php, nur im Test-WordPress. Entfernt vorhandene Testinhalte. Ohne EKG Newsletter entfallen dessen Prüfungen. */
$f = 0; $ok = static function ( $g, string $w, $i = '' ) use ( &$f ): void { if ( ! $g ) { ++$f; } echo $g ? 'ok     ' : 'FEHLER ', $w, $g ? '' : ' ' . wp_json_encode( $i, JSON_UNESCAPED_UNICODE ), "\n"; };
global $wpdb; wp_set_current_user( get_users( array( 'role' => 'administrator', 'number' => 1 ) )[0]->ID );
$nl = function_exists( 'ekg_nl_listen' );
$zahl = static fn(): array => array( (int) $wpdb->get_var( "SELECT COUNT(*) FROM $wpdb->posts WHERE post_type NOT IN ('revision')" ), (int) $wpdb->get_var( "SELECT COUNT(*) FROM $wpdb->terms" ), (array) get_option( 'ekg_newsletter_listen', array() ) );
$eins = static fn( string $typ, string $titel ): int => (int) ( array_values( array_filter( ekg_test_ids(), static fn( int $id ): bool => $typ === get_post_type( $id ) && 'Test: ' . $titel === get_the_title( $id ) ) )[0] ?? 0 );
$privat = static fn( string $t ): string => preg_replace( '/^Privat: /', '', $t ); add_filter( 'the_title', $privat, 99 );
ekg_test_entfernen( true ); $leer = $zahl();

/* Stand wie nach Version 1.2.0: Testinhalte da, Zusätze nicht */
ekg_test_anlegen(); $o = get_option( EKG_TEST_OPTION ); $weg = array_filter( array( $eins( 'veranstaltung', 'Termin mit Anmeldung' ), $eins( 'ekg_ausgabe', 'Newsletter mit Bild und Knopf' ), $eins( 'page', 'Newsletter bestellen' ) ) );
foreach ( $weg as $id ) { wp_delete_post( $id, true ); } ekg_test_liste_entfernen(); unset( $o['zusatz'], $o['liste'] ); update_option( EKG_TEST_OPTION, $o, false );
$vorher = ekg_test_ids(); $abdruck = array_map( 'ekg_test_abdruck', $vorher );
$n = ekg_test_ergaenzen(); $ok( ( $nl ? 3 : 1 ) === $n, 'ergänzt nur die neuen Beispiele, Fotos nicht doppelt', $n );
$ok( $abdruck === array_map( 'ekg_test_abdruck', $vorher ) && ! array_filter( ekg_test_ids(), 'ekg_test_geaendert' ), 'vorhandene bleiben unverändert, nichts gilt als bearbeitet' );
$ok( 0 === ekg_test_ergaenzen() && ( $nl ? 0 : 1 ) === count( ekg_test_offen() ), 'zweites Ergänzen legt nichts an' );

/* Anmeldung */
$t = $eins( 'veranstaltung', 'Termin mit Anmeldung' ); $k = ekg_anm_konfig( $t );
$ok( $k && $k['aktiv'] && 3 === $k['plaetze'] && 2 === count( $k['felder'] ) && 'publish' === get_post_status( $t ), 'Termin mit offener Anmeldung', $k );
$wpdb->insert( ekg_anm_tabelle(), array( 'termin' => $t, 'status' => 'angemeldet', 'eingang' => current_time( 'mysql' ), 'daten' => 'x', 'schluessel' => str_repeat( 'a', 64 ), 'doppelt' => '' ) );
update_post_meta( $t, '_ekg_anmeldung', array( 'plaetze' => 4 ) + $k ); $ok( ekg_test_geaendert( $t ), 'geänderte Anmeldung gilt als bearbeitet' );

/* Newsletter */
if ( $nl ) {
	$a = $eins( 'ekg_ausgabe', 'Newsletter mit Bild und Knopf' ); $liste = ekg_nl_liste_von( $a ); $s = $eins( 'page', 'Newsletter bestellen' );
	$ok( isset( ekg_nl_offene_listen()[ $liste ] ) && ekg_nl_darf( $liste ) && array( 'Die Liste hat noch keine bestätigten Abonnenten.' ) === ekg_nl_fehlt( $a ), 'Ausgabe ist versandbereit bis auf Abonnenten', ekg_nl_fehlt( $a ) );
	$ok( str_contains( get_post( $s )->post_content, '"liste":"' . $liste . '"' ) && 'publish' === get_post_status( $s ), 'Seite zum Bestellen' );
	$andere = array_diff_key( ekg_nl_offene_listen(), array( $liste => 1 ) );
	$ok( (bool) $andere === isset( ekg_bausteine()['newsletter'] ), 'Testliste legt die echte Seite „Newsletter“ nicht an' );
	ekg_nl_uebernehmen( $liste, array( 'probe@example.org' ), 'Test' ); $ok( ! ekg_nl_fehlt( $a ), 'mit Adresse bereit', ekg_nl_fehlt( $a ) );
	$eigene = ekg_nl_ausgabe_anlegen( $liste );
}

/* Entfernen */
$e = ekg_test_entfernen(); $ok( $e['geblieben'] >= 1 && get_post( $t ) && ekg_anm_vorhanden( $t ), 'bearbeiteter Termin bleibt samt Anmeldungen', $e );
if ( $nl ) { $ok( isset( ekg_nl_listen()[ $liste ] ) && 1 === ekg_nl_anzahl( $liste ), 'Liste mit eigener Ausgabe bleibt' ); wp_delete_post( $eigene, true ); }
ekg_test_entfernen( true );
$ok( ! ekg_anm_vorhanden( $t ) && ( ! $nl || 0 === ekg_nl_anzahl( $liste ) ), 'Probeanmeldungen und Adressen sind gelöscht' );
$ok( $leer === $zahl() && ! get_option( EKG_TEST_OPTION ), 'alles wieder wie vorher', array( $leer, $zahl() ) );
echo $f ? "\n$f FEHLER\n" : "\nAlles in Ordnung.\n"; exit( $f ? 1 : 0 );
