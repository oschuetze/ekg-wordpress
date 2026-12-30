<?php
/** Blöcke: ganze Seite, Streifen „Jetzt im Kirchenjahr“ und Kasten beim Gottesdienst. */
defined( 'ABSPATH' ) || exit;

function ekg_kj_stil(): void {
	wp_enqueue_style( 'ekg-kirchenjahr' );
}

function ekg_kj_url( string $datum = '' ): string {
	$seite = ekg_kj_seite();
	return $seite ? ( $datum ? add_query_arg( 'kj', $datum, get_permalink( $seite ) ) : get_permalink( $seite ) ) : '';
}

/** Punkt im Fenster: Abstand von der Mitte und Winkel ab 12 Uhr im Uhrzeigersinn. */
function ekg_kj_punkt( float $r, float $w ): string {
	return round( $r * sin( $w ), 1 ) . ' ' . round( -$r * cos( $w ), 1 );
}

/**
 * Das runde Fenster als SVG: außen eine Scheibe je Tag, innen ein Ring aus Abschnitten. Es ist Bild und Bedienung für die Maus,
 * alles darin steht auch als Text und als Knöpfe auf der Seite. Vorleseprogramme überspringen es deshalb.
 *
 * @param int $jetzt Stelle des aktuellen Tages, -1 = anderes Jahr
 * @param int $wahl  gewählte Stelle, -1 = kleines Fenster ohne Beschriftung
 */
function ekg_kj_fenster( array $jahr, int $jetzt, int $wahl = -1 ): string {
	$gross  = $wahl >= 0;
	$breite = 2 * M_PI / count( $jahr );
	$fuge   = $gross ? 0.0085 : 0.006;
	$farben = ekg_kj_farben();
	$html   = '<circle r="294" fill="#2b0a28"/>';
	$texte  = '';
	$pfade  = '';
	$monat  = '';
	$rand   = '';
	foreach ( $jahr as $i => $e ) {
		$a   = ( $i - 0.5 ) * $breite + $fuge;
		$b   = ( $i + 0.5 ) * $breite - $fuge;
		$r   = $e['fest'] ? 272 : 252;
		$rb  = round( $r * sin( ( $b - $a ) / 2 ), 1 );
		$weg = 'M' . ekg_kj_punkt( 203, $a ) . 'L' . ekg_kj_punkt( $r, $a ) . "A$rb $rb 0 0 1 " . ekg_kj_punkt( $r, $b ) . 'L' . ekg_kj_punkt( 203, $b ) . 'A203 203 0 0 0 ' . ekg_kj_punkt( 203, $a ) . 'Z';
		$html .= '<path d="' . $weg . '" fill="' . $farben[ $e['farbe'] ][ 2 + $i % 2 ] . '"' . ( 'schwarz' === $e['farbe'] ? ' stroke="#9b8798" stroke-width="1.5"' : '' ) . ( $gross ? ' data-kj="' . $i . '"><title>' . esc_html( $e['name'] . ', ' . ekg_datum_text( $e['datum'], 'j. F' ) ) . '</title></path>' : '/>' );
		$rand  = $i === $wahl ? $weg : $rand;
		if ( $gross && substr( $e['datum'], 5, 2 ) !== $monat ) {
			$monat    = substr( $e['datum'], 5, 2 );
			[ $x, $y ] = explode( ' ', ekg_kj_punkt( 314, $i * $breite ) );
			$texte   .= $i ? '<text class="monat" x="' . $x . '" y="' . $y . '">' . esc_html( ekg_datum_text( $e['datum'], 'M' ) ) . '</text>' : '';
		}
	}
	$i = 0;
	foreach ( ekg_kj_zeiten() as $z => [ $name, $farbe ] ) {
		$n     = count( array_filter( $jahr, static fn( array $e ): bool => $e['zeit'] === $z ) );
		$a     = ( $i - 0.5 ) * $breite + 1.4 * $fuge;
		$b     = ( $i + $n - 0.5 ) * $breite - 1.4 * $fuge;
		$g     = $b - $a > M_PI ? 1 : 0;
		$html .= '<path d="M' . ekg_kj_punkt( 154, $a ) . 'L' . ekg_kj_punkt( 196, $a ) . "A196 196 0 $g 1 " . ekg_kj_punkt( 196, $b ) . 'L' . ekg_kj_punkt( 154, $b ) . "A154 154 0 $g 0 " . ekg_kj_punkt( 154, $a ) . 'Z" fill="' . $farben[ $farbe ][2] . '"' . ( $gross ? ' data-kj="' . $i . '"><title>' . esc_html( $name ) . '</title></path>' : '/>' );
		$kurz  = array( 'weihnachten' => 'Weihnachten', 'epiphanias' => 'Epiphanias', 'ende' => 'Ende' )[ $z ] ?? $name;
		if ( $gross && ( $b - $a ) * 175 > mb_strlen( $kurz ) * 8.6 + 8 ) {
			$unten  = $a + $b > M_PI && $a + $b < 3 * M_PI;   // in der unteren Hälfte läuft die Schrift andersherum, sonst stünde sie kopf
			$r      = $unten ? 181 : 169;
			$pfade .= '<path id="kj-b-' . $z . '" d="M' . ( $unten ? ekg_kj_punkt( $r, $b ) . "A$r $r 0 $g 0 " . ekg_kj_punkt( $r, $a ) : ekg_kj_punkt( $r, $a ) . "A$r $r 0 $g 1 " . ekg_kj_punkt( $r, $b ) ) . '"/>';
			$texte .= '<text class="abschnitt" fill="' . ( 'weiss' === $farbe ? '#2b0a28' : '#fff' ) . '"><textPath href="#kj-b-' . $z . '" startOffset="50%">' . esc_html( $kurz ) . '</textPath></text>';
		}
		$i += $n;
	}
	if ( $jetzt >= 0 ) {
		[ $x, $y ] = explode( ' ', ekg_kj_punkt( $jahr[ $jetzt ]['fest'] ? 289.5 : 274, $jetzt * $breite ) );
		$html     .= '<circle cx="' . $x . '" cy="' . $y . '" r="' . ( $gross ? 5.5 : 12 ) . '" fill="#ffc24a"/>';
	}
	if ( $gross ) {
		$html  .= '<path class="wahl" d="' . $rand . '"/>';
		$von    = (int) substr( $jahr[0]['datum'], 0, 4 );
		$titel  = 'Kirchenjahr ' . $von . '/' . substr( (string) ( $von + 1 ), 2 );
		$name   = $jetzt >= 0 ? array( 'vorpassion' => 'Vor der Passion', 'ende' => 'Ende des Jahres' )[ $jahr[ $jetzt ]['zeit'] ] ?? ekg_kj_zeiten()[ $jahr[ $jetzt ]['zeit'] ][0] : '';
		$texte .= $name ? '<text class="mitte" y="-34">Heute, ' . esc_html( ekg_datum_text( ekg_heute(), 'j. F' ) ) . '</text><text class="mitte gross" y="8">' . esc_html( $name ) . '</text><text class="mitte" y="44">' . $titel . '</text>'
			: '<text class="mitte" y="-14">Kirchenjahr</text><text class="mitte gross" y="24">' . $von . '/' . substr( (string) ( $von + 1 ), 2 ) . '</text>';
	}
	return '<svg class="kj-fenster" viewBox="' . ( $gross ? '-330 -330 660 660' : '-296 -296 592 592' ) . '" aria-hidden="true" focusable="false">' . ( $pfade ? '<defs>' . $pfade . '</defs>' : '' ) . $html . $texte . '</svg>';
}

function ekg_kj_spruch( array $e ): string {
	return $e['spruch'] ? '<blockquote class="kj-spruch"><p>„' . esc_html( $e['spruch'] ) . '“</p><cite>' . esc_html( $e['stelle'] ) . '</cite></blockquote>' : '';
}

function ekg_kj_farbsatz( array $e ): string {
	[ $name, $text ] = ekg_kj_farben()[ $e['farbe'] ];
	return '<p><strong>' . esc_html( $name ) . ':</strong> ' . esc_html( $text ) . '</p>';
}

/** Gottesdienste der Kirchengemeinde von heute bis zum Ende des Kirchenjahrs, nach Datum. */
function ekg_kj_gottesdienste( array $jahr ): array {
	$aus = array();
	if ( function_exists( 'ekg_termine_liste' ) ) {
		$bis = gmdate( 'Y-m-d', strtotime( end( $jahr )['datum'] . ' +6 days UTC' ) );
		foreach ( $bis >= ekg_heute() ? ekg_termine_liste( array( 'art' => 'gottesdienst', 'bereich' => EKG_HAUPTBEREICH, 'abgesagt' => 'ohne', 'bis' => $bis, 'anzahl' => 500 ) ) : array() as $t ) {
			$aus[ substr( $t['beginn'], 0, 10 ) ][] = $t;
		}
	}
	return $aus;
}

/** Die Tafel neben dem Fenster zu einem Tag. */
function ekg_kj_tafel( array $e, int $i, bool $offen, array $termine ): string {
	$gd = '';
	foreach ( $termine as $t ) {
		$ort = ekg_termin_ort( $t['id'] );
		$gd .= '<li><a href="' . esc_url( ekg_termin_url( $t ) ) . '">' . ekg_titel_html( $t['id'] ) . '</a>, ' . esc_html( ekg_termin_uhr( $t ) . ( $ort ? ', ' . $ort : '' ) ) . '</li>';
	}
	return '<div class="kj-tag" data-kj-tag="' . $i . '" data-datum="' . $e['datum'] . '"' . ( $offen ? '' : ' hidden' ) . '><div class="oben kj-' . $e['farbe'] . '"><p>' . esc_html( ekg_datum_text( $e['datum'], 'l, j. F Y' ) ) . '</p><h2 tabindex="-1">' . esc_html( $e['name'] ) . '</h2></div><div class="unten"><p>' . esc_html( $e['text'] ) . '</p>'
		. ( $e['zusatz'] ? '<p>Zugleich ' . esc_html( $e['zusatz'] ) . '.</p>' : '' ) . ekg_kj_spruch( $e ) . ekg_kj_farbsatz( $e ) . ( $gd ? '<div><strong>So feiern wir:</strong><ul class="kj-gd">' . $gd . '</ul></div>' : '' ) . '</div></div>';
}

/** Ein Abschnitt mit Zeitraum, Erklärung und der Liste seiner Tage. */
function ekg_kj_abschnitt( string $z, array $jahr, int $jetzt, string $ende ): string {
	[ $name, $farbe, $text ] = ekg_kj_zeiten()[ $z ];
	$tage   = array_filter( $jahr, static fn( array $e ): bool => $e['zeit'] === $z );
	$letzte = array_key_last( $tage );
	$bis    = 'pfingsten' === $z ? $jahr[ $letzte ]['datum'] : gmdate( 'Y-m-d', strtotime( ( $jahr[ $letzte + 1 ]['datum'] ?? $ende ) . ' -1 day UTC' ) );
	$liste  = '';
	foreach ( $tage as $i => $e ) {
		$liste .= '<li><a rel="nofollow" href="' . esc_url( add_query_arg( 'kj', $e['datum'], (string) get_permalink() ) . '#kirchenjahr' ) . '" data-kj="' . $i . '"><span class="d">' . esc_html( ekg_datum_text( $e['datum'], 'j. n.' ) ) . '</span><span>' . esc_html( $e['name'] ) . '</span></a></li>';
	}
	$bei = ekg_kj_angabe( 'bei_' . $z );
	return '<li><div class="name kj-' . $farbe . '"><h3>' . esc_html( $name ) . '</h3>' . ( $jetzt >= 0 && $jahr[ $jetzt ]['zeit'] === $z ? '<span class="jetzt">Jetzt</span>' : '' ) . '<p>' . esc_html( ekg_datum_text( $jahr[ array_key_first( $tage ) ]['datum'], 'j. F' ) . ' bis ' . ekg_datum_text( $bis, 'j. F' ) ) . '</p></div><div class="inhalt"><p>' . esc_html( $text ) . '</p>' . ( $bei ? '<p><strong>Bei uns:</strong> ' . esc_html( $bei ) . '</p>' : '' )
		. '<details><summary>' . ( 1 === count( $tage ) ? 'Ein Sonntag' : count( $tage ) . ' Sonntage und Festtage' ) . '<span class="sr-only">: ' . esc_html( $name ) . '</span></summary><ul class="tage">' . $liste . '</ul></details></div></li>';
}

function ekg_kj_seite_html(): string {
	$heute  = ekg_heute();
	$jetzig = ekg_kj_jahr( $heute );
	$wunsch = ekg_datum( $_GET['kj'] ?? '' );
	$j      = $wunsch ? ekg_kj_jahr( $wunsch ) : $jetzig;
	if ( abs( $j - $jetzig ) > 1 ) {
		$j      = $jetzig;   // nur voriges, laufendes und nächstes Kirchenjahr, sonst folgen Suchmaschinen den Links endlos
		$wunsch = '';
	}
	$jahr  = ekg_kirchenjahr( $j );
	$jetzt = $j === $jetzig ? ekg_kj_stelle( $jahr, $heute ) : -1;
	$wahl  = $wunsch ? ekg_kj_stelle( $jahr, $wunsch ) : max( 0, $jetzt );
	$gd    = ekg_kj_gottesdienste( $jahr );

	$tafeln = '';
	foreach ( $jahr as $i => $e ) {
		$tafeln .= ekg_kj_tafel( $e, $i, $i === $wahl, $gd[ $e['datum'] ] ?? array() );
	}
	$ende       = ekg_kj_datum( ekg_kj_advent( $j + 1 ) );
	$abschnitte = implode( '', array_map( static fn( string $z ): string => ekg_kj_abschnitt( $z, $jahr, $jetzt, $ende ), array_keys( ekg_kj_zeiten() ) ) );
	$farben     = '';
	foreach ( ekg_kj_farben() as $k => [ $name, $text ] ) {
		$farben .= in_array( $k, array_column( $jahr, 'farbe' ), true ) ? '<li class="kj-' . $k . '"><strong>' . esc_html( $name ) . '</strong>' . esc_html( $text ) . '</li>' : '';
	}
	$andere = '';
	foreach ( array( $j - 1, $j + 1 ) as $n ) {
		if ( abs( $n - $jetzig ) <= 1 ) {
			$text    = 'Kirchenjahr ' . $n . '/' . substr( (string) ( $n + 1 ), 2 );
			$andere .= '<a rel="nofollow" href="' . esc_url( ( $n === $jetzig ? get_permalink() : add_query_arg( 'kj', ekg_kj_datum( ekg_kj_advent( $n ) ), (string) get_permalink() ) ) . '#kirchenjahr' ) . '">' . ( $n < $j ? '← ' . $text : $text . ' →' ) . '</a>';
		}
	}
	return '<div class="kj-rund"><div>' . ekg_kj_fenster( $jahr, $jetzt, $wahl ) . '<p class="kj-jahre">' . $andere . '</p></div><div><div class="kj-tafel" aria-live="polite">' . $tafeln . '</div>'
		. '<div class="kj-blaettern"><button type="button" class="btn zweit" data-kj-weg="-1">← Davor</button>' . ( $jetzt >= 0 ? '<button type="button" class="btn zweit" data-kj-jetzt="' . $jetzt . '">Jetzt</button>' : '' ) . '<button type="button" class="btn zweit" data-kj-weg="1">Danach →</button></div></div></div>'
		. '<h2>Vom 1. Advent bis zum Ewigkeitssonntag</h2><ol class="kj-zeiten">' . $abschnitte . '</ol>'
		. '<h2>Was die Farben bedeuten</h2><ul class="kj-farben">' . $farben . '</ul>'
		. '<p class="kj-quelle">Festtage, Farben und Sprüche folgen der Ordnung der Evangelischen Landeskirche in Württemberg. Bibeltext: Lutherbibel 1912. Lesungen, Lieder und Gebete zu jedem Sonntag finden Sie auf <a href="https://kirchenjahr-evangelisch.de/" rel="noopener">kirchenjahr-evangelisch.de</a>.</p>';
}

/** Name des Sonntags für die Scheibe „Nächster Gottesdienst“ im Theme. Leer, wenn er schon im Titel steht. */
function ekg_kirchenjahr_zeile( array $t ): string {
	$e = ekg_kj_tag_zum_termin( $t );
	if ( ! $e || false !== mb_stripos( html_entity_decode( get_the_title( $t['id'] ), ENT_QUOTES, 'UTF-8' ), $e['name'] ) ) {
		return '';
	}
	ekg_kj_stil();
	return '<p class="kj-zeile"><i class="kj-' . $e['farbe'] . '" aria-hidden="true"></i>' . esc_html( $e['name'] ) . '</p>';
}

add_action( 'init', static function (): void {
	wp_register_style( 'ekg-kirchenjahr', plugins_url( 'assets/kirchenjahr.css', __DIR__ ), array(), EKG_KIRCHENJAHR_VERSION );
	wp_register_script( 'ekg-kirchenjahr', plugins_url( 'assets/kirchenjahr.js', __DIR__ ), array(), EKG_KIRCHENJAHR_VERSION, array( 'in_footer' => true, 'strategy' => 'defer' ) );

	ekg_block( 'kirchenjahr', 'Kirchenjahr', 'Das ganze Kirchenjahr als rundes Fenster mit Erklärungen zu jedem Sonntag und Festtag.', 'image-filter', array(), static function (): string {
		ekg_kj_stil();
		wp_enqueue_script( 'ekg-kirchenjahr' );
		return '<div ' . get_block_wrapper_attributes( array( 'class' => 'kirchenjahr', 'id' => 'kirchenjahr' ) ) . '>' . ekg_kj_seite_html() . '</div>';
	} );

	ekg_block( 'kirchenjahr-jetzt', 'Jetzt im Kirchenjahr', 'Schmaler Streifen: welche Zeit im Kirchenjahr gerade ist und welcher Tag als Nächstes kommt.', 'image-filter', array(), static function (): string {
		ekg_kj_stil();
		$heute  = ekg_heute();
		$j      = ekg_kj_jahr( $heute );
		$jahr   = ekg_kirchenjahr( $j );
		$jetzt  = ekg_kj_stelle( $jahr, $heute );
		$naechster = $jahr[ $jetzt + 1 ] ?? ekg_kirchenjahr( $j + 1 )[0];
		[ $name, , $text ] = ekg_kj_zeiten()[ $jahr[ $jetzt ]['zeit'] ];
		$url    = ekg_kj_url();
		return '<section ' . get_block_wrapper_attributes( array( 'class' => 'kj-streifen', 'aria-labelledby' => 'kj-jetzt' ) ) . '>' . ekg_kj_fenster( $jahr, $jetzt ) . '<div><p class="kopf">Jetzt im Kirchenjahr</p><h2 id="kj-jetzt">' . esc_html( $name ) . '</h2><p>' . esc_html( preg_replace( '/(?<=[.:]) .*$/su', '', $text ) ) . '</p>'
			. '<p>' . ( $jahr[ $jetzt ]['datum'] === $heute ? 'Heute ist <strong>' . esc_html( $jahr[ $jetzt ]['name'] ) . '</strong>.' : 'Als Nächstes: <strong>' . esc_html( $naechster['name'] ) . '</strong> am ' . esc_html( ekg_datum_text( $naechster['datum'], 'j. F' ) ) . '.' ) . '</p></div>'
			. ( $url ? '<p class="mehr"><a class="btn" href="' . esc_url( $url ) . '">Kirchenjahr ansehen</a></p>' : '' ) . '</section>';
	} );

	ekg_block( 'kirchenjahr-tag', 'Gottesdienst: Tag im Kirchenjahr', 'Kasten auf der Seite eines Gottesdienstes. An Tagen ohne eigenen Namen bleibt er unsichtbar.', 'image-filter', array(), static function ( array $a, string $i, $b ): string {
		$id = ekg_block_inhalt( $b );
		$t  = 'veranstaltung' === get_post_type( $id ) && function_exists( 'ekg_termin_einzeln' ) ? ekg_termin_einzeln( $id ) : null;
		$e  = $t ? ekg_kj_tag_zum_termin( $t ) : null;
		if ( ! $e ) {
			return '';
		}
		ekg_kj_stil();
		$url = abs( ekg_kj_jahr( $e['datum'] ) - ekg_kj_jahr( ekg_heute() ) ) <= 1 ? ekg_kj_url( $e['datum'] ) : ekg_kj_url();
		return '<section ' . get_block_wrapper_attributes( array( 'class' => 'kj-tag kj-kasten', 'aria-labelledby' => 'kj-dieser-tag' ) ) . '><div class="oben kj-' . $e['farbe'] . '"><p>Dieser Tag im Kirchenjahr</p><h2 id="kj-dieser-tag">' . esc_html( $e['name'] ) . '</h2></div><div class="unten"><p>' . esc_html( $e['text'] ) . '</p>' . ekg_kj_spruch( $e ) . ekg_kj_farbsatz( $e ) . ( $url ? '<p><a href="' . esc_url( $url ) . '">Kirchenjahr ansehen</a></p>' : '' ) . '</div></section>';
	}, 'vorlage' );
}, 11 );
