<?php
/** Kasten „Nächste Termine“ auf dem Dashboard, mit Hinweis auf fehlenden Text und fehlendes Copyright. Braucht EKG Kern ab 0.26.0. */
defined( 'ABSPATH' ) || exit;

const EKG_DASHBOARD_TAGE = 14;

add_filter( 'ekg_dashboard', static fn( array $k ): array => $k + array(
	'termine' => array( 'titel' => 'Nächste Termine', 'darf' => current_user_can( 'edit_posts' ), 'inhalt' => 'ekg_kasten_termine', 'spalte' => 'side' ),
) );

/** Was an einem Termin noch fehlt, in Worten. Abgesagte brauchen nichts mehr, bei Gottesdiensten ist ein eigener Text freiwillig. @return string[] */
function ekg_termin_luecken( int $id ): array {
	$post = get_post( $id );
	if ( ! $post || get_post_meta( $id, 'ekg_abgesagt', true ) ) {
		return array();
	}
	$fehlt = array();
	$text  = html_entity_decode( wp_strip_all_tags( strip_shortcodes( $post->post_excerpt . $post->post_content ) ), ENT_QUOTES | ENT_HTML5, 'UTF-8' );
	if ( ! has_term( 'gottesdienst', 'terminart', $id ) && '' === preg_replace( '/[\s\x{a0}]+/u', '', $text ) ) {
		$fehlt[] = 'Es gibt noch keinen Text.';
	}
	$bilder = ekg_bilder_ohne_copyright( ekg_bilder_in( $post->post_content, (int) get_post_thumbnail_id( $post ) ) );
	if ( $bilder ) {
		$fehlt[] = 1 === count( $bilder ) ? 'Bei einem Bild fehlt das Copyright.' : 'Bei ' . count( $bilder ) . ' Bildern fehlt das Copyright.';
	}
	return $fehlt;
}

/** Die kommenden Termine der eigenen Bereiche, jede Serie nur mit ihrem nächsten Tag. */
function ekg_dashboard_termine(): array {
	$bis = wp_date( 'Y-m-d', strtotime( ekg_heute() . ' 12:00 +' . EKG_DASHBOARD_TAGE . ' days' ) );
	return array_values( array_filter(
		ekg_termine_liste( array( 'bis' => $bis, 'einmal' => true, 'anzahl' => 300, 'mit_ausgeblendeten' => true ) ),
		static fn( array $t ): bool => (bool) ekg_darf_bereich( get_current_user_id(), ekg_bereiche_des_inhalts( $t['id'] ) )
	) );
}

function ekg_kasten_termine(): void {
	$alle    = ekg_dashboard_termine();
	$luecken = array();
	foreach ( $alle as $t ) {
		$luecken[ $t['id'] ] = ekg_termin_luecken( $t['id'] );
	}
	$liste = array();
	foreach ( array_slice( $alle, 0, 8 ) as $t ) {
		$liste[] = array(
			'titel'     => html_entity_decode( get_the_title( $t['id'] ), ENT_QUOTES, 'UTF-8' ),
			'link'      => current_user_can( 'edit_post', $t['id'] ) ? admin_url( 'post.php?action=edit&post=' . $t['id'] ) : ekg_termin_url( $t ),
			'zeilen'    => array( ekg_termin_zeit_lang( $t ), get_post_meta( $t['id'], 'ekg_abgesagt', true ) ? 'Fällt aus' : '' ),
			'warnungen' => $luecken[ $t['id'] ],
		);
	}
	$rest = array_slice( $alle, 8 );
	if ( $rest ) {
		$offen   = count( array_filter( $rest, static fn( array $t ): bool => (bool) $luecken[ $t['id'] ] ) );
		$liste[] = array( 'titel' => count( $rest ) . ( 1 === count( $rest ) ? ' weiterer Termin' : ' weitere Termine' ) . ' in den nächsten ' . EKG_DASHBOARD_TAGE . ' Tagen', 'warnungen' => array( $offen ? 'Bei ' . $offen . ' davon fehlt noch etwas.' : '' ) );
	}
	ekg_kasten_liste( $liste, 'In den nächsten ' . EKG_DASHBOARD_TAGE . ' Tagen steht nichts an.', array( 'Alle Termine' => admin_url( 'edit.php?post_type=veranstaltung' ) ) );
}
