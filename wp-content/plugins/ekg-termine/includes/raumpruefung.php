<?php
/**
 * Raumprüfung im Editor: Ist der Raum zu den Zeiten schon durch einen anderen Termin der Website belegt?
 * Das Plugin „EKG ChurchTools“ ergänzt über den Filter „ekg_raumpruefung“ die Buchungen aus ChurchTools.
 */
defined( 'ABSPATH' ) || exit;

function ekg_raum_konflikte( int $eigene_id, array $raum_slugs, array $einzeltermine ): array {
	if ( ! $raum_slugs || ! $einzeltermine ) {
		return array();
	}
	$letzter   = end( $einzeltermine );
	$andere    = ekg_termine_liste( array(
		'raum' => $raum_slugs, 'ausser' => array_filter( array( $eigene_id, function_exists( 'ekg_aenderung_original' ) ? ekg_aenderung_original( $eigene_id ) : 0 ) ), 'mit_ausgeblendeten' => true, 'anzahl' => 2000,
		'von' => $einzeltermine[0]['beginn'], 'bis' => $letzter['ende'] ?: $letzter['beginn'],
	) );
	$bis       = static fn( array $t ): string => $t['ende'] ?: date_create_immutable( $t['beginn'], new DateTimeZone( 'UTC' ) )->modify( '+1 hour' )->format( 'Y-m-d\TH:i' );
	$konflikte = array();
	foreach ( $einzeltermine as $t ) {
		foreach ( $andere as $a ) {
			if ( $a['beginn'] < $bis( $t ) && $bis( $a ) > $t['beginn'] && ! get_post_meta( $a['id'], 'ekg_abgesagt', true ) ) {
				$konflikte[] = array(
					'text' => ekg_datum_text( $t['beginn'], 'D, j. M Y' ) . ': „' . html_entity_decode( get_the_title( $a['id'] ), ENT_QUOTES, 'UTF-8' ) . '“, ' . ekg_uhr( substr( $a['beginn'], 11 ) ) . ( $a['ende'] ? ' bis ' . ekg_uhr( substr( $a['ende'], 11 ) ) : '' ) . ' Uhr',
					'url'  => current_user_can( 'edit_post', $a['id'] ) ? get_edit_post_link( $a['id'], 'raw' ) : get_permalink( $a['id'] ),
				);
			}
		}
	}
	return array_slice( $konflikte, 0, 30 );
}

add_action( 'rest_api_init', static function (): void {
	$text = array( 'type' => 'string', 'default' => '' );
	register_rest_route( 'ekg/v1', '/raumpruefung', array(
		'methods'             => 'POST',
		'permission_callback' => static fn(): bool => current_user_can( 'edit_posts' ),
		'args'                => array(
			'post'    => array( 'type' => 'integer', 'default' => 0 ),
			'raeume'  => array( 'type' => 'array', 'items' => array( 'type' => 'integer' ), 'default' => array(), 'maxItems' => 20 ),
			'beginn'  => $text, 'ende' => $text, 'serie' => $text, 'ausfall' => $text, 'zusatz' => $text,
		),
		'callback'            => static function ( WP_REST_Request $r ): array {
			$alle    = ekg_serie_berechnen( $r['beginn'], $r['ende'], $r['serie'], $r['ausfall'], $r['zusatz'], ekg_termine_horizont() );
			$kommend = array_values( array_filter( $alle, static fn( $t ) => substr( $t['ende'] ?: $t['beginn'], 0, 10 ) >= ekg_heute() ) );
			$raeume  = array_filter( array_map( static fn( $id ) => get_term( $id, 'raum' ), $r['raeume'] ), static fn( $t ) => $t instanceof WP_Term );
			$antwort = array(
				'anzahl'    => count( $kommend ),
				'serie'     => $r['serie'] ? ekg_serie_text( $r['serie'], $r['beginn'] ?: ekg_heute() ) : '',
				'naechste'  => array_map( static fn( $t ) => ekg_datum_text( $t['beginn'], 'D, j. M Y' ), array_slice( $kommend, 0, 5 ) ),
				'konflikte' => ekg_raum_konflikte( $r['post'], wp_list_pluck( $raeume, 'slug' ), $kommend ),
				'quellen'   => array(),
			);
			return apply_filters( 'ekg_raumpruefung', $antwort, array_values( $raeume ), $kommend, (int) $r['post'] );
		},
	) );
} );
