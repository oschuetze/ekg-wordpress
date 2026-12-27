<?php
/**
 * Stellenanzeigen: Nachrichten der Kategorie „Stellenangebot“. „Sichtbar bis“ gilt für alle Nachrichten und beendet auch sie.
 */
defined( 'ABSPATH' ) || exit;

/**
 * Kategorie und Seite entstehen beziehungsweise werden genau einmal gemerkt, mit ihrer Nummer. So dürfen beide umbenannt und verschoben werden.
 * Wer die Kategorie löscht, bekommt sie nicht wieder.
 */
add_action( 'init', static function (): void {
	if ( false !== get_option( 'ekg_stellen' ) ) {
		return;
	}
	$da  = get_term_by( 'slug', 'stellenangebot', 'category' );
	$neu = $da ? array( 'term_id' => $da->term_id ) : wp_insert_term( 'Stellenangebot', 'category', array( 'slug' => 'stellenangebot' ) );
	if ( ! is_wp_error( $neu ) ) {
		add_option( 'ekg_stellen', array( 'kategorie' => (int) $neu['term_id'], 'seite' => (int) ( get_page_by_path( 'ueber-uns/stellenangebote' )->ID ?? 0 ) ) );
	}
}, 20 );

/** Offene Stellen der Kirchengemeinde (oder dort zusätzlich gezeigte). Die neueste steht vorn. */
function ekg_offene_stellen(): array {
	$kategorie = (int) ( ( (array) get_option( 'ekg_stellen' ) )['kategorie'] ?? 0 );
	return $kategorie ? ekg_posts_im_bereich( EKG_HAUPTBEREICH, array( 'numberposts' => 20, 'has_password' => false, 'category__in' => array( $kategorie ) ) ) : array();
}

/** Die Seite „Stellenangebote“. Entstand sie erst nach der Kategorie, hilft ihre Adresse. */
function ekg_stellen_seite(): ?WP_Post {
	$id    = (int) ( ( (array) get_option( 'ekg_stellen' ) )['seite'] ?? 0 );
	$seite = $id ? get_post( $id ) : get_page_by_path( 'ueber-uns/stellenangebote' );
	return $seite && 'publish' === $seite->post_status ? $seite : null;
}

function ekg_ist_stellen_seite( int $id ): bool {
	return $id && ( ekg_stellen_seite()->ID ?? 0 ) === $id;
}

/** Ist „Sichtbar bis“ vorbei? Der Tag selbst zählt noch. */
function ekg_abgelaufen( int $id ): bool {
	$bis = (string) get_post_meta( $id, 'ekg_sichtbar_bis', true );
	return '' !== $bis && $bis < ekg_heute();
}

add_filter( 'display_post_states', static function ( array $zusatz, WP_Post $post ): array {
	return ekg_abgelaufen( $post->ID ) ? $zusatz + array( 'ekg_abgelaufen' => 'nicht mehr sichtbar' ) : $zusatz;
}, 10, 2 );

add_action( 'init', static function (): void {
	ekg_block( 'abgelaufen', 'Hinweis bei abgelaufener Nachricht', 'Erscheint über einer Nachricht, deren „Sichtbar bis“ vorbei ist.', 'backup', array(),
		static function ( array $a, string $inhalt, $block ): string {
			return ekg_abgelaufen( ekg_block_inhalt( $block ) ) ? '<p ' . get_block_wrapper_attributes( array( 'class' => 'hinweis abgelaufen' ) ) . '><strong>Diese Nachricht ist nicht mehr aktuell.</strong></p>' : '';
		}, 'vorlage'
	);
} );
