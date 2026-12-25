<?php
/** Kalender-Abo und einzelne Termine im iCal-Format. Serien werden als Einzeltermine ausgegeben. */
defined( 'ABSPATH' ) || exit;

add_action( 'init', static function (): void {
	add_rewrite_rule( '^termine\.ics$', 'index.php?ekg_ical=alle', 'top' );
}, 9 );
add_filter( 'query_vars', static fn( array $v ): array => array_merge( $v, array( 'ekg_ical' ) ) );
add_filter( 'redirect_canonical', static fn( $ziel ) => get_query_var( 'ekg_ical' ) ? false : $ziel );

function ekg_ical_text( string $t ): string {
	$t = html_entity_decode( wp_strip_all_tags( $t ), ENT_QUOTES | ENT_HTML5, 'UTF-8' );
	return str_replace( array( '\\', ';', ',', "\r\n", "\n" ), array( '\\\\', '\;', '\,', '\n', '\n' ), $t );
}

/** Bricht Zeilen nach höchstens 75 Bytes um, ohne Umlaute zu zerschneiden. */
function ekg_ical_zeile( string $z ): string {
	$aus = '';
	while ( strlen( $z ) > 73 ) {
		$teil = mb_strcut( $z, 0, 73, 'UTF-8' );
		$aus .= $teil . "\r\n ";
		$z    = substr( $z, strlen( $teil ) );
	}
	return $aus . $z . "\r\n";
}

function ekg_ical( array $termine, string $name = '' ): string {
	$zeilen = array( 'BEGIN:VCALENDAR', 'VERSION:2.0', 'PRODID:-//EKG Termine//DE', 'CALSCALE:GREGORIAN', 'METHOD:PUBLISH', 'X-WR-CALNAME:' . ekg_ical_text( $name ?: get_bloginfo( 'name' ) ), 'REFRESH-INTERVAL;VALUE=DURATION:PT6H', 'X-PUBLISHED-TTL:PT6H' );
	$host   = wp_parse_url( home_url(), PHP_URL_HOST );
	$utc    = static fn( string $w ): string => date_create_immutable( $w, wp_timezone() )->setTimezone( new DateTimeZone( 'UTC' ) )->format( 'Ymd\THis\Z' );
	foreach ( $termine as $t ) {
		$ganz     = get_post_meta( $t['id'], 'ekg_ganztags', true );
		$zeilen[] = 'BEGIN:VEVENT';
		$zeilen[] = 'UID:' . $t['id'] . '-' . str_replace( array( '-', ':' ), '', $t['beginn'] ) . '@' . $host;
		$zeilen[] = 'DTSTAMP:' . get_post_modified_time( 'Ymd\THis\Z', true, $t['id'] );
		if ( $ganz ) {
			$zeilen[] = 'DTSTART;VALUE=DATE:' . str_replace( '-', '', substr( $t['beginn'], 0, 10 ) );
			$zeilen[] = 'DTEND;VALUE=DATE:' . date_create_immutable( substr( $t['ende'] ?: $t['beginn'], 0, 10 ) )->modify( '+1 day' )->format( 'Ymd' );
		} else {
			$zeilen[] = 'DTSTART:' . $utc( $t['beginn'] );
			if ( $t['ende'] ) {
				$zeilen[] = 'DTEND:' . $utc( $t['ende'] );
			}
		}
		$zeilen[] = 'SUMMARY:' . ekg_ical_text( get_the_title( $t['id'] ) );
		$ort      = implode( ', ', array_filter( array( ekg_termin_ort( $t['id'] ), get_post_meta( $t['id'], 'ekg_strasse', true ), trim( get_post_meta( $t['id'], 'ekg_plz', true ) . ' ' . get_post_meta( $t['id'], 'ekg_stadt', true ) ) ) ) );
		if ( $ort ) {
			$zeilen[] = 'LOCATION:' . ekg_ical_text( $ort );
		}
		if ( has_excerpt( $t['id'] ) ) {
			$zeilen[] = 'DESCRIPTION:' . ekg_ical_text( get_the_excerpt( $t['id'] ) );
		}
		$zeilen[] = 'URL:' . ekg_termin_url( $t );
		if ( get_post_meta( $t['id'], 'ekg_abgesagt', true ) ) {
			$zeilen[] = 'STATUS:CANCELLED';
		}
		$zeilen[] = 'END:VEVENT';
	}
	$zeilen[] = 'END:VCALENDAR';
	return implode( '', array_map( 'ekg_ical_zeile', $zeilen ) );
}

add_action( 'template_redirect', static function (): void {
	$was = (string) get_query_var( 'ekg_ical' );
	if ( '' === $was ) {
		return;
	}
	$name = '';
	if ( 'alle' === $was ) {
		$f       = ekg_kalender_filter();
		$bereich = is_string( $_GET['bereich'] ?? null ) ? sanitize_title( wp_unslash( $_GET['bereich'] ) ) : '';
		$bereich = $bereich && term_exists( $bereich, 'bereich' ) ? $bereich : EKG_HAUPTBEREICH;
		$name    = EKG_HAUPTBEREICH === $bereich ? '' : ekg_bereich_daten( $bereich )['name'];
		$termine = ekg_termine_liste( array_filter( array( 'art' => $f['art'], 'bereich' => $bereich ) ) + array( 'von' => wp_date( 'Y-m-d', strtotime( '-30 days' ) ), 'bis' => wp_date( 'Y-m-d', strtotime( '+13 months' ) ), 'anzahl' => 1500 ) );
	} else {
		$id      = (int) $was;
		$t       = 'publish' === get_post_status( $id ) && 'veranstaltung' === get_post_type( $id ) ? ekg_termin_einzeln( $id ) : null;
		$termine = $t ? array( $t ) : array();
		if ( ! $t ) {
			status_header( 404 );
		}
	}
	header( 'Content-Type: text/calendar; charset=utf-8' );
	header( 'Content-Disposition: ' . ( 'alle' === $was ? 'inline' : 'attachment' ) . '; filename="termine.ics"' );
	echo ekg_ical( $termine, $name ); // phpcs:ignore WordPress.Security.EscapeOutput
	exit;
}, 1 );
