<?php
/** Ordnet Videos über das Datum im Titel einem Gottesdienst zu. */
defined( 'ABSPATH' ) || exit;

/** Datum und Uhrzeit aus einem Videotitel, z. B. „Predigt 14.05.2026 - …“ oder „Gottesdienst 6. April 2026, 10.30 Uhr“. @return array{0:string,1:string} */
function ekg_video_datum( string $titel ): array {
	$monate = array( 'januar' => 1, 'februar' => 2, 'märz' => 3, 'maerz' => 3, 'april' => 4, 'mai' => 5, 'juni' => 6, 'juli' => 7, 'august' => 8, 'september' => 9, 'oktober' => 10, 'november' => 11, 'dezember' => 12 );
	$datum  = '';
	if ( preg_match( '/(?<!\d)(\d{1,2})\.\s?(\d{1,2})\.\s?(20\d{2}|\d{2})(?!\d)/u', $titel, $t ) ) {
		$datum = array( (int) $t[1], (int) $t[2], (int) $t[3] );
	} elseif ( preg_match( '/(?<!\d)(\d{1,2})[ .](\d{1,2})[ .](20\d{2})(?!\d)/u', $titel, $t ) ) {   // „24 12 2026“
		$datum = array( (int) $t[1], (int) $t[2], (int) $t[3] );
	} elseif ( preg_match( '/(?<!\d)(\d{1,2})\.?\s*(' . implode( '|', array_keys( $monate ) ) . ')\s+(20\d{2})/iu', $titel, $t ) ) {
		$datum = array( (int) $t[1], $monate[ mb_strtolower( $t[2] ) ], (int) $t[3] );
	}
	if ( $datum ) {
		$jahr  = $datum[2] < 100 ? 2000 + $datum[2] : $datum[2];
		$datum = checkdate( $datum[1], $datum[0], $jahr ) ? sprintf( '%04d-%02d-%02d', $jahr, $datum[1], $datum[0] ) : '';
	}
	$uhr = preg_match( '/(?<!\d)([01]?\d|2[0-3])(?:[.:]([0-5]\d))?\s*Uhr/iu', $titel, $t ) ? sprintf( '%02d:%02d', $t[1], $t[2] ?? 0 ) : '';
	return array( $datum ?: '', $uhr );
}

function ekg_gottesdienste_am( string $datum ): array {
	return array_values( array_filter(
		ekg_termine_liste( array( 'von' => $datum, 'bis' => $datum, 'art' => 'gottesdienst', 'anzahl' => 20, 'mit_ausgeblendeten' => true ) ),
		static fn( $t ) => str_starts_with( $t['beginn'], $datum ) && ! get_post_meta( $t['id'], 'ekg_abgesagt', true )
	) );
}

/** Setzt die Zuordnung. art: auto, hand, vorschlag (wartet auf Bestätigung) oder leer. */
function ekg_video_verknuepfen( int $video, int $termin, string $datum, string $art ): void {
	foreach ( array( 'ekg_termin' => $termin ?: '', 'ekg_termin_datum' => $termin ? $datum : '', 'ekg_zuordnung' => $art ) as $k => $w ) {
		'' === $w ? delete_post_meta( $video, $k ) : update_post_meta( $video, $k, $w );
	}
}

/** Genau ein Gottesdienst am Tag: automatisch. Mehrere: Vorschlag, den die Redaktion bestätigt. Handarbeit bleibt immer. */
function ekg_video_zuordnen( int $video ): void {
	if ( 'hand' === get_post_meta( $video, 'ekg_zuordnung', true ) ) {
		return;
	}
	[ $datum, $uhr ] = ekg_video_datum( get_post_field( 'post_title', $video, 'raw' ) );
	$datum ? update_post_meta( $video, 'ekg_datum', $datum ) : delete_post_meta( $video, 'ekg_datum' );
	$tage = $datum ? ekg_gottesdienste_am( $datum ) : array();
	if ( ! $tage ) {
		ekg_video_verknuepfen( $video, 0, '', '' );
		return;
	}
	$passend = array_values( array_filter( $tage, static fn( $t ) => $uhr && substr( $t['beginn'], 11, 5 ) === $uhr ) );
	$wahl    = $passend[0] ?? $tage[0];
	ekg_video_verknuepfen( $video, $wahl['id'], $datum, 1 === count( $tage ) ? 'auto' : 'vorschlag' );
}

/** Der Gottesdienst kann erst nach dem Video in den Kalender kommen. Deshalb werden die letzten Wochen täglich neu verglichen. */
add_action( 'ekg_serien_verlaengern', static function (): void {
	foreach ( get_posts( array( 'post_type' => 'ekg_video', 'numberposts' => 60, 'fields' => 'ids', 'date_query' => array( array( 'after' => '60 days ago' ) ) ) ) as $id ) {
		ekg_video_zuordnen( $id );
	}
}, 20 );

/** Bestätigte Videos zu einem Einzeltermin. */
function ekg_videos_zum_termin( int $termin, string $datum ): array {
	return get_posts( array( 'post_type' => 'ekg_video', 'numberposts' => 5, 'order' => 'ASC', 'meta_query' => array(
		array( 'key' => 'ekg_termin', 'value' => $termin ),
		array( 'key' => 'ekg_termin_datum', 'value' => $datum ),
		array( 'key' => 'ekg_zuordnung', 'value' => array( 'auto', 'hand' ), 'compare' => 'IN' ),
	) ) );
}

function ekg_videos_offen(): array {
	return get_posts( array( 'post_type' => 'ekg_video', 'numberposts' => 100, 'meta_key' => 'ekg_zuordnung', 'meta_value' => 'vorschlag' ) );
}

add_action( 'before_delete_post', static function ( int $id ): void {
	if ( 'veranstaltung' === get_post_type( $id ) ) {
		foreach ( get_posts( array( 'post_type' => 'ekg_video', 'numberposts' => -1, 'fields' => 'ids', 'meta_key' => 'ekg_termin', 'meta_value' => $id ) ) as $video ) {
			ekg_video_verknuepfen( $video, 0, '', '' );
		}
	}
} );

/* Livestream je Gottesdienst */
add_action( 'init', static function (): void {
	register_post_meta( 'veranstaltung', 'ekg_livestream', array(
		'type' => 'boolean', 'single' => true, 'default' => false, 'show_in_rest' => true, 'sanitize_callback' => 'rest_sanitize_boolean',
		'auth_callback' => static fn( $e, $k, $id ) => current_user_can( 'edit_post', $id ),
	) );
}, 12 );
function ekg_livestream_url(): string {
	$o = ekg_youtube_optionen();
	return $o['livestream'] ?: ( $o['kanal'] ? 'https://www.youtube.com/channel/' . $o['kanal'] . '/live' : '' );
}
