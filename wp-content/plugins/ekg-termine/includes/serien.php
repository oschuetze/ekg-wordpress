<?php
/**
 * Terminserien nach dem iCal-Muster (RRULE). Gerechnet wird mit Ortszeit ohne Zeitzone,
 * damit ein Termin um 19 Uhr auch nach der Zeitumstellung um 19 Uhr bleibt.
 */
defined( 'ABSPATH' ) || exit;

const EKG_SERIE_MONATE = 24;     // so weit im Voraus werden Einzeltermine berechnet
const EKG_SERIE_MAX    = 1500;   // Schutz vor fehlerhaften Regeln

/** Zerlegt eine Regel in geprüfte Teile, null bei ungültiger Regel. */
function ekg_serie_lesen( string $regel ): ?array {
	$roh = array();
	foreach ( explode( ';', strtoupper( preg_replace( '/^RRULE:/i', '', trim( $regel ) ) ) ) as $teil ) {
		[ $name, $wert ] = array_pad( explode( '=', $teil, 2 ), 2, '' );
		$roh[ trim( $name ) ] = trim( $wert );
	}
	$freq = $roh['FREQ'] ?? '';
	if ( ! in_array( $freq, array( 'DAILY', 'WEEKLY', 'MONTHLY', 'YEARLY' ), true ) ) {
		return null;
	}
	$serie = array( 'freq' => $freq, 'interval' => max( 1, (int) ( $roh['INTERVAL'] ?? 1 ) ), 'count' => max( 0, (int) ( $roh['COUNT'] ?? 0 ) ), 'until' => '', 'byday' => array(), 'bymonthday' => array() );
	if ( preg_match( '/^(\d{4})(\d{2})(\d{2})/', $roh['UNTIL'] ?? '', $t ) && checkdate( (int) $t[2], (int) $t[3], (int) $t[1] ) ) {
		$serie['until'] = "$t[1]-$t[2]-$t[3]";
	}
	foreach ( array_filter( explode( ',', $roh['BYDAY'] ?? '' ) ) as $tag ) {
		if ( preg_match( '/^([+-]?\d)?(MO|TU|WE|TH|FR|SA|SU)$/', $tag, $t ) ) {
			$serie['byday'][] = array( (int) $t[1], $t[2] );
		}
	}
	foreach ( array_filter( explode( ',', $roh['BYMONTHDAY'] ?? '' ) ) as $tag ) {
		if ( (int) $tag && abs( (int) $tag ) <= 31 ) {
			$serie['bymonthday'][] = (int) $tag;
		}
	}
	return $serie;
}

function ekg_serie_schreiben( array $s ): string {
	$teile = array( 'FREQ=' . $s['freq'] );
	if ( $s['interval'] > 1 ) {
		$teile[] = 'INTERVAL=' . $s['interval'];
	}
	if ( $s['byday'] ) {
		$teile[] = 'BYDAY=' . implode( ',', array_map( static fn( $t ) => ( $t[0] ?: '' ) . $t[1], $s['byday'] ) );
	}
	if ( $s['bymonthday'] ) {
		$teile[] = 'BYMONTHDAY=' . implode( ',', $s['bymonthday'] );
	}
	if ( $s['until'] ) {
		$teile[] = 'UNTIL=' . str_replace( '-', '', $s['until'] );
	} elseif ( $s['count'] ) {
		$teile[] = 'COUNT=' . $s['count'];
	}
	return implode( ';', $teile );
}

/** Speichert nur gültige Regeln. */
function ekg_serie_saeubern( $regel ): string {
	$s = is_string( $regel ) ? ekg_serie_lesen( $regel ) : null;
	return $s ? ekg_serie_schreiben( $s ) : '';
}

function ekg_serie_tage( string $liste ): array {
	preg_match_all( '/\d{4}-\d{2}-\d{2}/', $liste, $t );
	return array_values( array_unique( $t[0] ) );
}

/** Tage eines Monats, die zur Regel passen. */
function ekg_serie_monatstage( DateTimeImmutable $monat, array $s, int $starttag ): array {
	$letzter = (int) $monat->format( 't' );
	$tage    = array();
	foreach ( $s['bymonthday'] as $t ) {
		$tage[] = $t > 0 ? $t : $letzter + 1 + $t;
	}
	$nummern = array( 'MO' => 1, 'TU' => 2, 'WE' => 3, 'TH' => 4, 'FR' => 5, 'SA' => 6, 'SU' => 7 );
	foreach ( $s['byday'] as [ $n, $wt ] ) {
		$erster  = 1 + ( $nummern[ $wt ] - (int) $monat->format( 'N' ) + 7 ) % 7;
		$passend = range( $erster, $letzter, 7 );
		if ( 0 === $n ) {
			array_push( $tage, ...$passend );
		} else {
			$tage[] = $n > 0 ? ( $passend[ $n - 1 ] ?? 0 ) : ( $passend[ count( $passend ) + $n ] ?? 0 );
		}
	}
	if ( ! $s['byday'] && ! $s['bymonthday'] ) {
		$tage[] = $starttag;
	}
	$tage = array_unique( array_filter( $tage, static fn( $t ) => $t >= 1 && $t <= $letzter ) );
	sort( $tage );
	return $tage;
}

/**
 * Berechnet alle Einzeltermine.
 *
 * @param string $beginn 2027-01-11T19:30
 * @param string $bis    Horizont, JJJJ-MM-TT
 * @return array<int, array{beginn:string, ende:string}>
 */
function ekg_serie_berechnen( string $beginn, string $ende, string $regel, string $ausfall, string $zusatz, string $bis ): array {
	$utc   = new DateTimeZone( 'UTC' );   // reine Ortszeit-Rechnung ohne Sprünge
	$start = date_create_immutable_from_format( '!Y-m-d\TH:i', $beginn, $utc );
	if ( ! $start ) {
		return array();
	}
	$schluss = date_create_immutable_from_format( '!Y-m-d\TH:i', $ende, $utc );
	$dauer   = $schluss && $schluss >= $start ? $schluss->getTimestamp() - $start->getTimestamp() : null;
	$s       = $regel ? ekg_serie_lesen( $regel ) : null;
	$tage    = array( $start->format( 'Y-m-d' ) );

	if ( $s ) {
		$ende_serie = $s['until'] ? min( $s['until'], $bis ) : $bis;
		$nummern    = array( 'MO' => 0, 'TU' => 1, 'WE' => 2, 'TH' => 3, 'FR' => 4, 'SA' => 5, 'SU' => 6 );
		$erster     = $tage[0];
		for ( $i = 0; $i < 4000 && count( $tage ) < EKG_SERIE_MAX; $i++ ) {
			$n = $i * $s['interval'];
			switch ( $s['freq'] ) {
				case 'DAILY':
					$anfang = $start->modify( "+$n days" );
					$neu    = array( $anfang );
					break;
				case 'WEEKLY':
					$anfang  = $start->modify( '-' . ( (int) $start->format( 'N' ) - 1 ) . ' days' )->modify( '+' . 7 * $n . ' days' );
					$abstand = $s['byday'] ? array_map( static fn( $t ) => $nummern[ $t[1] ], $s['byday'] ) : array( (int) $start->format( 'N' ) - 1 );
					sort( $abstand );
					$neu = array_map( static fn( $a ) => $anfang->modify( "+$a days" ), $abstand );
					break;
				case 'MONTHLY':
					$anfang = $start->modify( 'first day of this month' )->modify( "+$n months" );
					$neu    = array_map( static fn( $t ) => $anfang->modify( '+' . ( $t - 1 ) . ' days' ), ekg_serie_monatstage( $anfang, $s, (int) $start->format( 'j' ) ) );
					break;
				default:
					$anfang = $start->modify( 'first day of this month' )->modify( "+$n years" );
					$neu    = array_map( static fn( $t ) => $anfang->modify( '+' . ( $t - 1 ) . ' days' ), ekg_serie_monatstage( $anfang, $s, (int) $start->format( 'j' ) ) );
			}
			if ( $anfang->format( 'Y-m-d' ) > $ende_serie ) {
				break;
			}
			foreach ( $neu as $d ) {
				$tag = $d->format( 'Y-m-d' );
				if ( $tag > $erster && $tag <= $ende_serie && ( ! $s['count'] || count( $tage ) < $s['count'] ) ) {
					$tage[] = $tag;
				}
			}
			if ( $s['count'] && count( $tage ) >= $s['count'] ) {
				break;
			}
		}
	}
	$tage = array_unique( array_merge( array_diff( $tage, ekg_serie_tage( $ausfall ) ), ekg_serie_tage( $zusatz ) ) );
	sort( $tage );
	$zeit = $start->format( 'H:i' );
	return array_map( static function ( string $tag ) use ( $zeit, $dauer, $utc ): array {
		$von = date_create_immutable( $tag . 'T' . $zeit, $utc );
		return array(
			'beginn' => $von->format( 'Y-m-d\TH:i' ),
			'ende'   => null === $dauer ? '' : $von->modify( "+$dauer seconds" )->format( 'Y-m-d\TH:i' ),
		);
	}, $tage );
}

/** Beschreibt eine Regel in Worten, z. B. „jeden Montag und Mittwoch“. */
function ekg_serie_text( string $regel, string $beginn ): string {
	$s = ekg_serie_lesen( $regel );
	if ( ! $s ) {
		return '';
	}
	$namen  = array( 'MO' => 'Montag', 'TU' => 'Dienstag', 'WE' => 'Mittwoch', 'TH' => 'Donnerstag', 'FR' => 'Freitag', 'SA' => 'Samstag', 'SU' => 'Sonntag' );
	$kuerzel = array_keys( $namen );
	$reihe  = static fn( array $t ): string => count( $t ) > 1 ? implode( ', ', array_slice( $t, 0, -1 ) ) . ' und ' . end( $t ) : (string) reset( $t );
	$n      = $s['interval'];
	$starttag = $kuerzel[ (int) date_create_immutable( $beginn )->format( 'N' ) - 1 ];
	if ( 'DAILY' === $s['freq'] ) {
		$text = 1 === $n ? 'täglich' : "alle $n Tage";
	} elseif ( 'WEEKLY' === $s['freq'] ) {
		$tage = $reihe( array_map( static fn( $t ) => $namen[ $t[1] ], $s['byday'] ?: array( array( 0, $starttag ) ) ) );
		$text = 1 === $n ? "jeden $tage" : "alle $n Wochen am $tage";
	} elseif ( 'MONTHLY' === $s['freq'] ) {
		if ( $s['byday'] ) {
			$text = 'am ' . $reihe( array_map( static fn( $t ) => ( $t[0] < 0 ? 'letzten' : ( $t[0] ? $t[0] . '.' : 'jedem' ) ) . ' ' . $namen[ $t[1] ], $s['byday'] ) );
		} else {
			$text = 'am ' . $reihe( array_map( static fn( $t ) => $t < 0 ? 'letzten Tag' : "$t.", $s['bymonthday'] ?: array( (int) substr( $beginn, 8, 2 ) ) ) );
		}
		$text .= 1 === $n ? ' im Monat' : " alle $n Monate";
	} else {
		$text = 1 === $n ? 'jedes Jahr' : "alle $n Jahre";
	}
	return $text . ( $s['until'] ? ' bis ' . ekg_datum_text( $s['until'] ) : '' );
}
