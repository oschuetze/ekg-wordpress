<?php
/** Das Kirchenjahr berechnen und die eigenen Angaben der Gemeinde dazunehmen. */
defined( 'ABSPATH' ) || exit;

/** Farbe => [Name, Bedeutung, zwei Glastöne für das Fenster] */
function ekg_kj_farben(): array {
	return array(
		'weiss'   => array( 'Weiß', 'Licht und Freude. Für die Christusfeste.', '#fffaf0', '#eee3d2' ),
		'violett' => array( 'Violett', 'Nachdenken und Vorbereiten. Für Advent und Passionszeit.', '#8a4bb0', '#743a99' ),
		'gruen'   => array( 'Grün', 'Wachsen und Hoffnung. Für die Zeit ohne große Feste.', '#36915d', '#2a7a4c' ),
		'rot'     => array( 'Rot', 'Feuer und Heiliger Geist. Für Pfingsten und Reformation.', '#d63a33', '#bd2c28' ),
		'schwarz' => array( 'Schwarz', 'Trauer. Nur für Karfreitag und Karsamstag.', '#161116', '#161116' ),
	);
}

/** Felder, für die das Gemeinde-Plugin Startwerte liefern darf: Farbe an Karfreitag und je Abschnitt ein Satz „Bei uns“. */
function ekg_kj_startfelder(): array {
	return array( 'karfreitag', ...array_map( static fn( string $z ): string => 'bei_' . $z, array_keys( ekg_kj_zeiten() ) ) );
}
add_filter( 'ekg_gemeinde_abschnitte', static fn( array $a ): array => array( 'kirchenjahr' => ekg_kj_startfelder() ) + $a );
add_action( 'init', static fn() => ekg_abschnitt_startwerte( 'ekg_kirchenjahr', 'kirchenjahr', ekg_kj_startfelder() ), 12 );

/** Eigene Angaben: karfreitag (schwarz oder violett), bei_ABSCHNITT und tag_SCHLÜSSEL (geänderte Erklärung). */
function ekg_kj_angabe( string $feld ): string {
	$d = (array) get_option( 'ekg_kirchenjahr', array() );
	return is_string( $d[ $feld ] ?? null ) ? $d[ $feld ] : '';
}

/* Gerechnet wird in ganzen Tagen seit 1970, damit weder Uhrzeit noch Zeitzone stören. */
function ekg_kj_nr( int $jahr, int $monat, int $tag ): int {
	return intdiv( gmmktime( 0, 0, 0, $monat, $tag, $jahr ), DAY_IN_SECONDS );
}
function ekg_kj_datum( int $nr ): string {
	return gmdate( 'Y-m-d', $nr * DAY_IN_SECONDS );
}
/** Der Tag selbst, wenn er ein Sonntag ist, sonst der nächste Sonntag. */
function ekg_kj_sonntag_ab( int $nr ): int {
	return $nr + ( 7 - (int) gmdate( 'w', $nr * DAY_IN_SECONDS ) ) % 7;
}

/** Ostersonntag nach der Gaußschen Osterformel. */
function ekg_kj_ostern( int $jahr ): int {
	$a = $jahr % 19;
	$b = intdiv( $jahr, 100 );
	$c = $jahr % 100;
	$h = ( 19 * $a + $b - intdiv( $b, 4 ) - intdiv( $b - intdiv( $b + 8, 25 ) + 1, 3 ) + 15 ) % 30;
	$l = ( 32 + 2 * ( $b % 4 ) + 2 * intdiv( $c, 4 ) - $h - $c % 4 ) % 7;
	$x = $h + $l - 7 * intdiv( $a + 11 * $h + 22 * $l, 451 ) + 114;
	return ekg_kj_nr( $jahr, intdiv( $x, 31 ), $x % 31 + 1 );
}

function ekg_kj_advent( int $jahr ): int {
	return ekg_kj_sonntag_ab( ekg_kj_nr( $jahr, 11, 27 ) );
}

/** Jahr, in dessen Advent das Kirchenjahr dieses Tages begonnen hat. */
function ekg_kj_jahr( string $datum ): int {
	$jahr = (int) substr( $datum, 0, 4 );
	return $datum >= ekg_kj_datum( ekg_kj_advent( $jahr ) ) ? $jahr : $jahr - 1;
}

/**
 * Alle Sonn- und Festtage des Kirchenjahrs, das im Advent des Jahres $j beginnt, nach Datum sortiert.
 *
 * @return array<int, array{k:string, datum:string, zeit:string, zusatz:string, name:string, farbe:string, text:string, spruch:string, stelle:string, fest:bool}>
 */
function ekg_kirchenjahr( int $j ): array {
	static $fertig = array();
	if ( isset( $fertig[ $j ] ) ) {
		return $fertig[ $j ];
	}
	$liste  = array();
	$neu    = static function ( string $k, int $nr, string $zeit, string $zusatz = '' ) use ( &$liste ): void {
		$liste[] = array( 'k' => $k, 'nr' => $nr, 'zeit' => $zeit, 'zusatz' => $zusatz );
	};
	$jahr   = $j + 1;
	$ostern = ekg_kj_ostern( $jahr );
	$ende   = ekg_kj_advent( $jahr );

	for ( $i = 0; $i < 4; $i++ ) {
		$neu( 'a' . ( $i + 1 ), ekg_kj_advent( $j ) + 7 * $i, 'advent' );
	}
	for ( $i = 0; $i < 3; $i++ ) {
		$neu( 'c' . $i, ekg_kj_nr( $j, 12, 24 + $i ), 'weihnachten' );
	}
	$s = ekg_kj_sonntag_ab( ekg_kj_nr( $j, 12, 27 ) );
	if ( $s <= ekg_kj_nr( $j, 12, 31 ) ) {
		$neu( 'cs1', $s, 'weihnachten' );
	}
	$neu( 'si', ekg_kj_nr( $j, 12, 31 ), 'weihnachten' );
	$neu( 'nj', ekg_kj_nr( $jahr, 1, 1 ), 'weihnachten' );
	$epiphanias = ekg_kj_nr( $jahr, 1, 6 );
	$s          = ekg_kj_sonntag_ab( ekg_kj_nr( $jahr, 1, 2 ) );
	if ( $s < $epiphanias ) {
		$neu( 'cs2', $s, 'weihnachten' );
	}

	// Der letzte Sonntag nach Epiphanias liegt in der Woche bis Lichtmess (2. Februar) und nie auf Estomihi oder danach.
	$neu( 'e0', $epiphanias, 'epiphanias' );
	$erster  = ekg_kj_sonntag_ab( $epiphanias + 1 );
	$letzter = $erster;
	while ( $letzter + 7 <= ekg_kj_nr( $jahr, 2, 2 ) && $letzter + 7 < $ostern - 49 ) {
		$letzter += 7;
	}
	for ( $i = 1, $s = $erster; $s < $letzter; $s += 7, $i++ ) {
		$neu( 'e' . $i, $s, 'epiphanias' );
	}
	$neu( 'el', $letzter, 'epiphanias' );
	for ( $i = 5; $i > 0; $i-- ) {
		if ( $ostern - 42 - 7 * $i > $letzter ) {
			$neu( 'v' . $i, $ostern - 42 - 7 * $i, 'vorpassion' );
		}
	}

	$neu( 'p0', $ostern - 46, 'passion' );
	for ( $i = 1; $i < 7; $i++ ) {
		$neu( 'p' . $i, $ostern - 49 + 7 * $i, 'passion' );
	}
	$neu( 'gd', $ostern - 3, 'passion' );
	$neu( 'kf', $ostern - 2, 'passion' );
	$neu( 'ks', $ostern - 1, 'passion' );
	$neu( 'o0', $ostern, 'ostern' );
	$neu( 'o1', $ostern + 1, 'ostern' );
	for ( $i = 2; $i < 8; $i++ ) {
		$neu( 'o' . $i, $ostern + 7 * ( $i - 1 ), 'ostern' );
	}
	$neu( 'hf', $ostern + 39, 'ostern' );
	$neu( 'pf', $ostern + 49, 'pfingsten' );
	$neu( 'pm', $ostern + 50, 'pfingsten' );

	// Erntedank am ersten Sonntag im Oktober und ein Reformationsfest am Sonntag ersetzen den gezählten Sonntag.
	$neu( 't0', $ostern + 56, 'trinitatis' );
	$feste = array( ekg_kj_sonntag_ab( ekg_kj_nr( $jahr, 10, 1 ) ) => 'ed', ekg_kj_nr( $jahr, 10, 31 ) => 'rf' );
	for ( $i = 1, $s = $ostern + 63; $s < $ende - 21; $s += 7, $i++ ) {
		$neu( $feste[ $s ] ?? 't' . $i, $s, 'trinitatis', isset( $feste[ $s ] ) ? $i . '. Sonntag nach Trinitatis' : '' );
		unset( $feste[ $s ] );
	}
	foreach ( $feste as $nr => $k ) {
		$neu( $k, $nr, 'trinitatis' );
	}
	$neu( 'z3', $ende - 21, 'ende' );
	$neu( 'z2', $ende - 14, 'ende' );
	$neu( 'bb', $ende - 11, 'ende' );
	$neu( 'z1', $ende - 7, 'ende' );

	usort( $liste, static fn( array $x, array $y ): int => $x['nr'] <=> $y['nr'] );
	$texte = ekg_kj_texte();
	return $fertig[ $j ] = array_map( static function ( array $e ) use ( $texte ): array {
		[ $name, $farbe, $text, $spruch, $stelle, $fest ] = $texte[ $e['k'] ];
		if ( 'schwarz' === $farbe && 'violett' === ekg_kj_angabe( 'karfreitag' ) ) {
			$farbe = 'violett';
		}
		return array( 'k' => $e['k'], 'datum' => ekg_kj_datum( $e['nr'] ), 'zeit' => $e['zeit'], 'zusatz' => $e['zusatz'], 'name' => $name, 'farbe' => $farbe, 'text' => ekg_kj_angabe( 'tag_' . $e['k'] ) ?: $text, 'spruch' => $spruch, 'stelle' => $stelle, 'fest' => $fest );
	}, $liste );
}

/** Stelle in der Liste, die an diesem Tag gilt: der letzte Sonn- oder Festtag bis heute. */
function ekg_kj_stelle( array $jahr, string $datum ): int {
	$i = 0;
	foreach ( $jahr as $nr => $e ) {
		if ( $e['datum'] <= $datum ) {
			$i = $nr;
		}
	}
	return $i;
}

/** Der Sonn- oder Festtag genau an diesem Datum. Fallen zwei zusammen, etwa 4. Advent und Heiligabend, gilt das Fest. */
function ekg_kj_tag( string $datum ): ?array {
	$tage = array_filter( ekg_kirchenjahr( ekg_kj_jahr( $datum ) ), static fn( array $e ): bool => $e['datum'] === $datum );
	usort( $tage, static fn( array $x, array $y ): int => $y['fest'] <=> $x['fest'] );
	return $tage[0] ?? null;
}

/** Nur bei Gottesdiensten, nicht bei anderen Terminen am selben Tag. */
function ekg_kj_tag_zum_termin( array $t ): ?array {
	return $t && has_term( 'gottesdienst', 'terminart', $t['id'] ) ? ekg_kj_tag( substr( $t['beginn'], 0, 10 ) ) : null;
}

/** Nummer der veröffentlichten Seite mit dem Block „Kirchenjahr“, auch wenn sie verschoben oder umbenannt wurde. 0 = keine. */
function ekg_kj_seite(): int {
	global $wpdb;
	$id = get_transient( 'ekg_kj_seite' );
	if ( false === $id ) {
		$id = (int) $wpdb->get_var( "SELECT ID FROM $wpdb->posts WHERE post_type = 'page' AND post_status = 'publish' AND post_password = '' AND post_content LIKE '%<!-- wp:ekg/kirchenjahr /-->%' ORDER BY ID LIMIT 1" );
		set_transient( 'ekg_kj_seite', $id, DAY_IN_SECONDS );
	}
	return (int) $id;
}
foreach ( array( 'save_post_page', 'deleted_post' ) as $ekg_haken ) {
	add_action( $ekg_haken, static fn() => delete_transient( 'ekg_kj_seite' ) );
}

add_filter( 'ekg_bausteine', static function ( array $b ): array {
	$b['kirchenjahr'] = array( 'seite' => array(
		'pfad'   => 'gemeindeleben/feste/kirchenjahr',
		'titel'  => 'Kirchenjahr',
		'text'   => 'Von Advent bis Ewigkeitssonntag: was wir wann feiern und was es bedeutet.',
		'inhalt' => '<!-- wp:ekg/kirchenjahr /-->',
	) );
	return $b;
} );
