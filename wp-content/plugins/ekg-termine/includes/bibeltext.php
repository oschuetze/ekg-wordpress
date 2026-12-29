<?php
/**
 * Bibeltext zur Bibelstelle eines Gottesdienstes, zum Aufklappen.
 * Ein eingefügter Text (Lutherbibel 2017) hat Vorrang. Sonst kommt die gemeinfreie Lutherbibel von 1912 aus dem Ordner luther1912.
 * Versteht die Website eine Stelle nicht, bleibt es beim Link.
 */
defined( 'ABSPATH' ) || exit;

const EKG_BIBEL_2017 = 'Lutherbibel, revidiert 2017, © 2016 Deutsche Bibelgesellschaft, Stuttgart';

/** Nummer des biblischen Buchs, 0 = unbekannt. */
function ekg_bibel_buch( string $nr, string $name ): int {
	// Muster => Nummer des ersten Buchs, bei nummerierten Büchern mit deren Anzahl.
	static $buecher = array(
		'Mose|Mos' => array( 1, 5 ), 'Josua|Jos' => 6, 'Richter|Ri' => 7, 'Ruth?' => 8, 'Samuel|Sam' => array( 9, 2 ), 'Könige?|Kön' => array( 11, 2 ), 'Chronik|Chr' => array( 13, 2 ),
		'Esra' => 15, 'Nehemia|Neh' => 16, 'Esth?er|Est' => 17, 'Hiob|Hi' => 18, 'Psalm(?:en)?|Ps' => 19, 'Sprüche|Spr' => 20, 'Prediger(?: Salomos?)?|Pred|Koh(?:elet)?' => 21, 'Hohes ?lied|Hohelied|Hld' => 22,
		'Jesaja|Jes' => 23, 'Jeremia|Jer' => 24, 'Klagelieder|Klgl' => 25, 'Hesekiel|Hes|Ezechiel|Ez' => 26, 'Daniel|Dan' => 27, 'Hosea|Hos' => 28, 'Joel' => 29, 'Amos|Am' => 30, 'Obadja|Obd' => 31, 'Jona' => 32, 'Micha|Mi' => 33,
		'Nahum|Nah' => 34, 'Habakuk|Hab' => 35, 'Zefanja|Zephanja|Zef' => 36, 'Haggai|Hag' => 37, 'Sacharja|Sach' => 38, 'Maleachi|Mal' => 39,
		'Matthäus|Matth?|Mt' => 40, 'Markus|Mk' => 41, 'Lukas|Luk|Lk' => 42, 'Johannes|Joh' => 43, 'Apostelgeschichte|Apg' => 44, 'Römer|Röm' => 45, 'Korinther|Kor' => array( 46, 2 ), 'Galater|Gal' => 48, 'Epheser|Eph' => 49,
		'Philipper|Phil' => 50, 'Kolosser|Kol' => 51, 'Thessalonicher|Thess' => array( 52, 2 ), 'Timotheus|Tim' => array( 54, 2 ), 'Titus|Tit' => 56, 'Philemon|Phlm' => 57, 'Hebräer|Hebr' => 58, 'Jakobus|Jak' => 59, 'Petrus|Petr?' => array( 60, 2 ), 'Judas|Jud' => 65, 'Offenbarung|Offb' => 66,
	);
	foreach ( $buecher as $muster => $ziel ) {
		if ( ! preg_match( '/^(?:' . $muster . ')$/iu', $name ) ) {
			continue;
		}
		if ( '' !== $nr && 43 === $ziel ) {
			return $nr <= 3 ? 61 + (int) $nr : 0;   // 1. bis 3. Johannes
		}
		if ( is_array( $ziel ) ) {
			return '' !== $nr && $nr <= $ziel[1] ? $ziel[0] + (int) $nr - 1 : 0;
		}
		return '' === $nr ? $ziel : 0;
	}
	return 0;
}

/**
 * Zerlegt „1. Könige 8,22-28“, „Johannes 3,16.18-20“, „Jesaja 52,13-53,12“, „Psalm 23“ oder mehrere Stellen mit Semikolon.
 *
 * @return array<array{0:int, 1:int, 2:int, 3:int, 4:int}> Buch, von Kapitel, Vers, bis Kapitel, Vers. Leer, wenn etwas unklar ist.
 */
function ekg_bibelstelle_lesen( string $stelle ): array {
	$aus  = array();
	$buch = 0;
	foreach ( preg_split( '/\s*;\s*/u', trim( str_replace( array( '–', '—', '‑' ), '-', $stelle ), " \t;." ) ) as $teil ) {
		if ( preg_match( '/^(?:([1-5])\s*\.?\s*)?(\p{L}[\p{L} ]*?)\.?\s*(\d.*)$/u', $teil, $t ) ) {
			$buch = ekg_bibel_buch( $t[1], $t[2] );
			$teil = $t[3];
		}
		// Halbverse wie „22b“ zeigen wir ganz, eingeklammerte Verse wie „57-62(63)“ gehören dazu.
		$teil = trim( preg_replace( array( '/\s+/u', '/(?<=\d)[a-c](?![a-z])/', '/:/', '/(?<=\d)[()]+/' ), array( '', '', ',', '.' ), $teil ), '.' );
		if ( ! $buch || ! preg_match( '/^(\d{1,3})(?:,(.+))?$/', $teil, $t ) ) {
			return array();
		}
		$kapitel = (int) $t[1];
		if ( ! isset( $t[2] ) ) {
			$aus[] = array( $buch, $kapitel, 1, $kapitel, 999 );
			continue;
		}
		foreach ( preg_split( '/[.+]/', $t[2] ) as $stueck ) {
			if ( ! preg_match( '/^(\d{1,3})(?:-(?:(\d{1,3}),)?(\d{1,3})|(f))?$/', $stueck, $v ) ) {
				return array();
			}
			$bis_kapitel = (int) ( ( $v[2] ?? '' ) ?: $kapitel );
			$bis         = isset( $v[4] ) ? (int) $v[1] + 1 : (int) ( ( $v[3] ?? '' ) ?: $v[1] );
			if ( $bis_kapitel < $kapitel || ( $bis_kapitel === $kapitel && $bis < (int) $v[1] ) ) {
				return array();
			}
			$aus[]   = array( $buch, $kapitel, (int) $v[1], $bis_kapitel, $bis );
			$kapitel = $bis_kapitel;
		}
	}
	return $aus;
}

/** Text aus der Lutherbibel 1912 als HTML, leer bei unbekannter oder sehr langer Stelle. */
function ekg_bibel_1912( string $stelle ): string {
	$teile = ekg_bibelstelle_lesen( $stelle );
	$html  = '';
	$zahl  = 0;
	$offen = count( array_unique( array_map( static fn( $t ) => $t[0] . ',' . $t[1], $teile ) ) ) > 1;   // mehrere Kapitel oder Bücher: Kapitel dazuschreiben
	foreach ( $teile as [ $buch, $k1, $v1, $k2, $v2 ] ) {
		$datei = dirname( __DIR__ ) . sprintf( '/luther1912/%02d.txt', $buch );
		$verse = array();
		$davor = $offen ? 0 : $k1;
		foreach ( is_readable( $datei ) ? file( $datei, FILE_IGNORE_NEW_LINES ) : array() as $zeile ) {
			[ $ort, $text ] = explode( ' ', $zeile, 2 );
			[ $k, $v ]      = array_map( 'intval', explode( ',', $ort ) );
			if ( array( $k, $v ) < array( $k1, $v1 ) || array( $k, $v ) > array( $k2, $v2 ) ) {
				continue;
			}
			$verse[] = '<sup>' . ( $k !== $davor ? $k . ',' : '' ) . $v . '</sup>' . esc_html( $text );
			$davor   = $k;
		}
		$zahl += count( $verse );
		if ( ! $verse || $zahl > 200 ) {
			return '';
		}
		$html .= '<p>' . implode( ' ', $verse ) . '</p>';
	}
	return $html;
}

/** Derselbe Text ohne HTML, zum Vorausfüllen eines Textfelds. Leer auch, wenn er für das Feld zu lang wäre. */
function ekg_bibel_1912_text( string $stelle ): string {
	$html = str_replace( array( '</p><p>', '</sup>' ), array( "\n\n", ' ' ), ekg_bibel_1912( $stelle ) );
	$text = trim( wp_specialchars_decode( wp_strip_all_tags( $html ), ENT_QUOTES ) );
	return mb_strlen( $text ) > 20000 ? '' : $text;
}

/** Leer, wenn der Text nur der vorausgefüllte von 1912 zu einer der Stellen ist. So entscheidet der Text selbst über die Copyright-Angabe. */
function ekg_bibeltext_eigen( string $text, string ...$stellen ): string {
	$glatt = static fn( string $t ): string => (string) preg_replace( '/\s+/u', '', $t );
	$text  = trim( $text );
	foreach ( '' === $text ? array() : array_unique( $stellen ) as $stelle ) {
		if ( $glatt( $text ) === $glatt( ekg_bibel_1912_text( $stelle ) ) ) {
			return '';
		}
	}
	return $text;
}

/** Adressen der Stelle in der Lutherbibel 2017 bei der Deutschen Bibelgesellschaft, je Kapitel oder Abschnitt eine. @return string[] */
function ekg_bibel_2017_links( string $stelle ): array {
	$kuerzel = explode( ' ', 'GEN EXO LEV NUM DEU JOS JDG RUT 1SA 2SA 1KI 2KI 1CH 2CH EZR NEH EST JOB PSA PRO ECC SNG ISA JER LAM EZK DAN HOS JOL AMO OBA JON MIC NAM HAB ZEP HAG ZEC MAL MAT MRK LUK JHN ACT ROM 1CO 2CO GAL EPH PHP COL 1TH 2TH 1TI 2TI TIT PHM HEB JAS 1PE 2PE 1JN 2JN 3JN JUD REV' );
	$teile   = array();
	foreach ( ekg_bibelstelle_lesen( $stelle ) as $t ) {
		$letzter = array_key_last( $teile );
		if ( null !== $letzter && $teile[ $letzter ][0] === $t[0] && $teile[ $letzter ][3] === $t[1] && $t[2] > $teile[ $letzter ][4] ) {
			$teile[ $letzter ][3] = $t[3];   // „3,16.18-20“ ist ein Abschnitt
			$teile[ $letzter ][4] = $t[4];
		} else {
			$teile[] = $t;
		}
	}
	return array_map( static function ( array $t ) use ( $kuerzel ): string {
		[ $buch, $k1, $v1, $k2, $v2 ] = $t;
		$b   = $kuerzel[ $buch - 1 ];
		$ort = 999 === $v2 ? "$b.$k1" : "$b.$k1.$v1" . ( array( $k1, $v1 ) === array( $k2, $v2 ) ? '' : "-$b.$k2.$v2" );
		return 'https://www.die-bibel.de/bibel/LU17/' . $ort;
	}, $teile );
}

/** Für die Eingabefelder: Text von 1912 und Links zu einer Stelle. Öffentlich, weil auch der Link aus der Predigt-Mail ohne Anmeldung gilt. */
add_action( 'rest_api_init', static function (): void {
	register_rest_route( 'ekg/v1', '/bibeltext', array(
		'methods'             => 'GET',
		'permission_callback' => '__return_true',
		'args'                => array( 'stelle' => array( 'type' => 'string', 'required' => true, 'maxLength' => 100 ) ),
		'callback'            => static fn( WP_REST_Request $r ): array => array( 'text' => ekg_bibel_1912_text( $r['stelle'] ), 'links' => ekg_bibel_2017_links( $r['stelle'] ) ),
	) );
} );

/** Aufklappbarer Bibeltext eines Gottesdienstes, leer ohne passenden Text. */
function ekg_bibeltext_html( int $id ): string {
	$stelle = trim( (string) get_post_meta( $id, 'ekg_bibelstelle', true ) );
	$eigen  = ekg_bibeltext_eigen( (string) get_post_meta( $id, 'ekg_bibeltext', true ), $stelle );
	$text   = '' !== $eigen ? wpautop( esc_html( $eigen ) ) : ( $stelle ? ekg_bibel_1912( $stelle ) : '' );
	if ( ! $text ) {
		return '';
	}
	wp_enqueue_style( 'ekg-bibeltext', plugins_url( 'assets/bibeltext.css', __DIR__ ), array(), EKG_TERMINE_VERSION );
	return '<details class="ekg-bibeltext"><summary>Bibeltext lesen' . ( $stelle ? '<span class="sr-only">: ' . esc_html( $stelle ) . '</span>' : '' ) . '</summary>' . $text
		. '<p class="quelle">' . ( '' !== $eigen ? esc_html( EKG_BIBEL_2017 ) : 'Lutherbibel 1912' ) . '</p></details>';
}
