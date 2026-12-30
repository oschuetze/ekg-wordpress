<?php
/** Kirchenjahr: Berechnung, Seite, Streifen, Kasten beim Gottesdienst, eigene Angaben. Nach demo.php: wp eval-file tests/kirchenjahr.php (Webserver muss laufen). Räumt hinter sich auf. */
$n = $f = 0;
$ok = static function ( bool $gut, string $was, $ist = null ) use ( &$n, &$f ): void { ++$n; if ( ! $gut ) { ++$f; echo 'FEHLER ', $was, null === $ist ? '' : ' | ist: ' . wp_json_encode( $ist, JSON_UNESCAPED_UNICODE ), "\n"; } };
wp_set_current_user( 1 );
$vorher = get_option( 'ekg_kirchenjahr' ); $weg = array();
$block = static fn( string $name, int $id = 0 ): string => ( new WP_Block( array( 'blockName' => 'ekg/' . $name, 'attrs' => array(), 'innerBlocks' => array(), 'innerHTML' => '', 'innerContent' => array() ), $id ? array( 'postId' => $id, 'postType' => get_post_type( $id ) ) : array() ) )->render();
$tage = static fn( int $j ): array => array_column( ekg_kirchenjahr( $j ), 'datum', 'k' );

/* Ostern, verglichen mit bekannten Daten */
foreach ( array( 2000 => '04-23', 2008 => '03-23', 2011 => '04-24', 2019 => '04-21', 2024 => '03-31', 2025 => '04-20', 2026 => '04-05', 2027 => '03-28', 2038 => '04-25', 2049 => '04-18', 2076 => '04-19' ) as $jahr => $soll ) { $ok( $jahr . '-' . $soll === ekg_kj_datum( ekg_kj_ostern( $jahr ) ), 'Ostern ' . $jahr, ekg_kj_datum( ekg_kj_ostern( $jahr ) ) ); }

/* Kirchenjahr 2026/27 */
$t = $tage( 2026 );
foreach ( array( 'a1' => '2026-11-29', 'a4' => '2026-12-20', 'cs1' => '2026-12-27', 'cs2' => '2027-01-03', 'e1' => '2027-01-10', 'el' => '2027-01-31', 'v1' => '2027-02-07', 'p0' => '2027-02-10', 'p6' => '2027-03-21', 'kf' => '2027-03-26', 'hf' => '2027-05-06', 'pf' => '2027-05-16', 't0' => '2027-05-23', 'ed' => '2027-10-03', 'rf' => '2027-10-31', 'bb' => '2027-11-17', 'z1' => '2027-11-21' ) as $k => $soll ) { $ok( $soll === ( $t[ $k ] ?? '' ), '2026/27: ' . $k, $t[ $k ] ?? null ); }
$ok( ! isset( $t['v2'], $t['t19'] ) && '19. Sonntag nach Trinitatis' === array_column( ekg_kirchenjahr( 2026 ), 'zusatz', 'k' )['ed'], 'Erntedank ersetzt den gezählten Sonntag' );

/* Jedes Jahr: kein Sonntag fehlt, keiner doppelt, nur die Reihenfolge des Jahres */
$folge = array_flip( array_keys( ekg_kj_zeiten() ) );
for ( $j = 2015; $j < 2100; $j++ ) {
	$liste = ekg_kirchenjahr( $j ); $so = array(); $z = -1; $gut = true;
	foreach ( $liste as $e ) { if ( '7' === gmdate( 'N', strtotime( $e['datum'] . ' UTC' ) ) ) { $so[] = $e['datum']; } $gut = $gut && $folge[ $e['zeit'] ] >= $z; $z = $folge[ $e['zeit'] ]; }
	$soll = array(); for ( $nr = ekg_kj_advent( $j ); $nr < ekg_kj_advent( $j + 1 ); $nr += 7 ) { $soll[] = ekg_kj_datum( $nr ); }
	$ok( $gut && array_values( array_unique( $so ) ) === $soll && count( $so ) - count( $soll ) === count( $so ) - count( array_unique( $so ) ), "$j: Sonntage vollständig" );
	$ok( count( array_unique( array_column( $liste, 'k' ) ) ) === count( $liste ), "$j: jeder Tag nur einmal" );
}
$ok( array( 2025, 2026 ) === array( ekg_kj_jahr( '2026-11-28' ), ekg_kj_jahr( '2026-11-29' ) ), 'Wechsel am 1. Advent' );
$ok( 'c0' === ekg_kj_tag( '2023-12-24' )['k'], '4. Advent und Heiligabend an einem Tag: Heiligabend', ekg_kj_tag( '2023-12-24' ) );
$ok( null === ekg_kj_tag( '2027-01-13' ), 'gewöhnlicher Werktag hat keinen Namen' );
$ok( ! array_diff( array_values( ekg_kj_zuordnung() ), array_keys( ekg_kj_zeiten() ) ), 'jeder Tag gehört zu einem Abschnitt' );
foreach ( array( 2026, 2023, 2037 ) as $j ) { foreach ( ekg_kirchenjahr( $j ) as $e ) { $ok( ekg_kj_zuordnung()[ $e['k'] ] === $e['zeit'], 'Verwaltung und Jahr ordnen gleich zu: ' . $e['k'] ); } }

/* Website */
$seite = get_page_by_path( 'gemeindeleben/feste/kirchenjahr' ); $ok( $seite && ekg_kj_seite() === $seite->ID, 'Seite angelegt und gefunden' );
$hol = static fn( string $url ): string => html_entity_decode( (string) wp_remote_retrieve_body( wp_remote_get( $url, array( 'timeout' => 30 ) ) ), ENT_QUOTES | ENT_HTML5, 'UTF-8' );
$offen = static function ( string $h ): string { return preg_match( '/data-datum="([\d-]+)">/', $h, $m ) ? $m[1] : ''; };
$url = get_permalink( $seite ); $j = ekg_kj_jahr( ekg_heute() ); $liste = ekg_kirchenjahr( $j );
$h = $hol( $url ); $ok( $offen( $h ) === $liste[ ekg_kj_stelle( $liste, ekg_heute() ) ]['datum'], 'offen ist der heutige Tag', $offen( $h ) );
$ok( substr_count( $h, 'data-kj-tag=' ) === count( $liste ) && str_contains( $h, '>Heute, ' ) && str_contains( $h, 'Bei uns:' ), 'alle Tage und „Bei uns“' );
$ok( $offen( $hol( add_query_arg( 'kj', $liste[5]['datum'], $url ) ) ) === $liste[5]['datum'], 'Tag über die Adresse, auch ohne JavaScript' );
$h = $hol( add_query_arg( 'kj', ekg_kj_datum( ekg_kj_advent( $j + 1 ) ), $url ) ); $ok( str_contains( $h, '>' . ( $j + 1 ) . '/' ) && ! str_contains( $h, '>Heute, ' ) && ! str_contains( $h, 'data-kj-jetzt' ), 'nächstes Kirchenjahr ohne „Heute“' );
foreach ( array( '1999-05-05', '2999-05-05', 'x"><b>', '2027-02-31' ) as $q ) { $h = $hol( add_query_arg( 'kj', rawurlencode( $q ), $url ) ); $ok( str_contains( $h, '>Heute, ' ) && ! str_contains( $h, 'x"><b>' ), 'unsinnige Angabe zeigt das laufende Jahr: ' . $q ); }
$ok( str_contains( $hol( home_url( '/' ) ), 'Jetzt im Kirchenjahr' ), 'Streifen auf der Startseite' );

/* Streifen mit gestelltem Datum */
$heute = ''; $stellen = static function () use ( &$heute ) { return $heute; }; add_filter( 'ekg_heute', $stellen );
$heute = '2027-11-21'; $h = $block( 'kirchenjahr-jetzt' ); $ok( str_contains( $h, 'Heute ist <strong>' . ekg_kj_texte()['z1'][0] ), 'am Tag selbst', $h );
$heute = '2027-11-25'; $h = $block( 'kirchenjahr-jetzt' ); $ok( str_contains( $h, ekg_kj_texte()['a1'][0] ) && str_contains( $h, '28. November' ), 'nach dem letzten Sonntag kommt der neue 1. Advent', $h );
$heute = '2027-03-01';

/* Gottesdienst und anderer Termin am selben Tag */
$neu = static function ( string $titel, string $art ) use ( &$weg ): int { $id = wp_insert_post( array( 'post_type' => 'veranstaltung', 'post_status' => 'publish', 'post_title' => $titel, 'meta_input' => array( 'ekg_beginn' => '2027-03-26T10:00', 'ekg_ende' => '2027-03-26T11:00' ) ) ); $weg[] = $id; wp_set_object_terms( $id, $art, 'terminart' ); wp_set_object_terms( $id, 'kirchengemeinde', 'bereich' ); return $id; };
$gd = $neu( 'Gottesdienst mit Abendmahl', 'gottesdienst' ); $konzert = $neu( 'Konzert', 'konzert' ); $name = $neu( 'Karfreitag in der Kirche', 'gottesdienst' );
$h = $block( 'kirchenjahr-tag', $gd ); $ok( str_contains( $h, 'Karfreitag' ) && str_contains( $h, 'kj-schwarz' ) && str_contains( $h, 'kj=2027-03-26' ), 'Kasten beim Gottesdienst', $h );
$ok( '' === $block( 'kirchenjahr-tag', $konzert ) && '' === $block( 'kirchenjahr-tag', $seite->ID ), 'kein Kasten bei Konzert und Seite' );
$ok( str_contains( ekg_kirchenjahr_zeile( (array) ekg_termin_einzeln( $gd ) ), 'Karfreitag' ) && '' === ekg_kirchenjahr_zeile( (array) ekg_termin_einzeln( $name ) ), 'Zeile auf der Startseite, nicht doppelt zum Titel' );
$h = $block( 'kirchenjahr' ); $ok( (bool) preg_match( '/data-datum="2027-03-26".*?So feiern wir:.*?Gottesdienst mit Abendmahl.*?<\/ul>/s', $h ) && ! str_contains( $h, 'Konzert</a>' ), 'Gottesdienste aus dem Kalender auf der Seite' );
remove_filter( 'ekg_heute', $stellen );

/* Eigene Angaben (in einem neuen Aufruf, weil das Jahr je Aufruf nur einmal berechnet wird) */
$ok( str_contains( ekg_kj_angabe( 'bei_ende' ), 'Kerzen' ), 'Startwerte aus dem Gemeinde-Plugin' );
update_option( 'ekg_kirchenjahr', array( 'karfreitag' => 'violett', 'bei_ende' => '', 'tag_kf' => 'EIGENER <b>Text</b>' ) );
$h = (string) wp_remote_retrieve_body( wp_remote_get( $url ) ); $ok( str_contains( $h, 'EIGENER &lt;b&gt;Text' ) && ! str_contains( $h, 'kj-schwarz' ) && ! str_contains( $h, 'Bei uns:' ), 'eigener Text, Violett, „Bei uns“ leer' );
ekg_abschnitt_startwerte( 'ekg_kirchenjahr', 'kirchenjahr', ekg_kj_startfelder() ); $ok( '' === ekg_kj_angabe( 'bei_ende' ), 'geleerter Satz kommt nicht zurück' );

update_option( 'ekg_kirchenjahr', $vorher ); foreach ( $weg as $id ) { wp_delete_post( $id, true ); }
echo $f ? "$f von $n Prüfungen FEHLGESCHLAGEN\n" : "Alle $n Prüfungen bestanden.\n"; exit( $f ? 1 : 0 );
