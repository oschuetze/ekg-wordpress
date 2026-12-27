<?php
/**
 * Vorschau-Link: Wer einen Entwurf bearbeiten darf, gibt ihn per Link auch Personen ohne Konto zu lesen.
 *
 * Der Link enthält einen geheimen Schlüssel, gilt nur für diesen einen Inhalt und läuft ab. Nach dem Veröffentlichen führt er zur
 * öffentlichen Seite. Gespeichert ist er in _ekg_vorschau, wird also weder kopiert noch in ein Original übernommen.
 */
defined( 'ABSPATH' ) || exit;

const EKG_VORSCHAU_TAGE = 14;

/** Kann es zu diesem Inhalt einen Vorschau-Link geben? Privates und Veröffentlichtes gehört nicht dazu. */
function ekg_vorschau_moeglich( ?WP_Post $post ): bool {
	return $post && 'attachment' !== $post->post_type && is_post_type_viewable( $post->post_type ) && in_array( $post->post_status, array( 'draft', 'pending', 'future' ), true );
}

/** Der gültige Link zu einem Inhalt. @return array{url: string, bis: string}|null */
function ekg_vorschau_link( int $id ): ?array {
	$v = get_post_meta( $id, '_ekg_vorschau', true );
	if ( empty( $v['schluessel'] ) || (int) $v['bis'] < time() || ! ekg_vorschau_moeglich( get_post( $id ) ) ) {
		return null;
	}
	return array(
		// Seiten kennt WordPress in der Adresse nur unter page_id.
		'url' => add_query_arg( ( 'page' === get_post_type( $id ) ? array( 'page_id' => $id ) : array( 'p' => $id, 'post_type' => get_post_type( $id ) ) ) + array( 'ekg_vorschau' => $v['schluessel'] ), home_url( '/' ) ),
		'bis' => wp_date( 'j. F Y, H.i', (int) $v['bis'] ) . ' Uhr',
	);
}

/** Legt einen Link an. Gibt es schon einen gültigen, bleibt die Adresse gleich und nur die Frist beginnt neu. */
function ekg_vorschau_anlegen( int $id ): ?array {
	if ( ! ekg_vorschau_moeglich( get_post( $id ) ) ) {
		return null;
	}
	$v = ekg_vorschau_link( $id ) ? get_post_meta( $id, '_ekg_vorschau', true ) : array( 'schluessel' => wp_generate_password( 32, false ) );
	update_post_meta( $id, '_ekg_vorschau', array( 'bis' => time() + EKG_VORSCHAU_TAGE * DAY_IN_SECONDS ) + $v );
	return ekg_vorschau_link( $id );
}

/** Mit dem Veröffentlichen oder Löschen endet der Link. Ein später zurückgezogener Inhalt soll nicht über einen alten Link lesbar sein. */
add_action( 'transition_post_status', static function ( string $neu, string $alt, WP_Post $post ): void {
	if ( ! in_array( $neu, array( 'draft', 'pending', 'future' ), true ) ) {
		delete_post_meta( $post->ID, '_ekg_vorschau' );
	}
}, 10, 3 );

add_action( 'rest_api_init', static function (): void {
	$darf = static fn( WP_REST_Request $a ): bool => current_user_can( 'edit_post', (int) $a['id'] );
	register_rest_route( 'ekg/v1', '/vorschau/(?P<id>\d+)', array(
		array(
			'methods'             => 'POST',
			'permission_callback' => $darf,
			'callback'            => static fn( WP_REST_Request $a ) => ekg_vorschau_anlegen( (int) $a['id'] ) ?? new WP_Error( 'ekg_vorschau', 'Einen Vorschau-Link gibt es nur für gespeicherte Entwürfe.', array( 'status' => 400 ) ),
		),
		array(
			'methods'             => 'DELETE',
			'permission_callback' => $darf,
			'callback'            => static function ( WP_REST_Request $a ): array {
				delete_post_meta( (int) $a['id'], '_ekg_vorschau' );
				return array( 'url' => '', 'bis' => '' );
			},
		),
	) );
} );

/* ---------- Aufruf ohne Anmeldung ---------- */

/** Nummer aus der Adresse, noch ungeprüft. */
function ekg_vorschau_nummer(): int {
	$nummer = $_GET['page_id'] ?? $_GET['p'] ?? '';
	return is_string( $nummer ) && ctype_digit( $nummer ) ? (int) $nummer : 0;
}

/** Nummer des Inhalts, dessen Vorschau gerade berechtigt aufgerufen wird, sonst 0. */
function ekg_vorschau_aufruf(): int {
	static $id = null;
	if ( null === $id ) {
		$id         = 0;
		$schluessel = $_GET['ekg_vorschau'] ?? '';
		$nummer     = ekg_vorschau_nummer();
		if ( is_string( $schluessel ) && $nummer && ekg_vorschau_link( $nummer ) ) {
			$id = hash_equals( get_post_meta( $nummer, '_ekg_vorschau', true )['schluessel'], $schluessel ) ? $nummer : 0;
		}
	}
	return $id;
}

/** WordPress zeigt Entwürfe nur Angemeldeten. Für diesen einen Aufruf gilt der Inhalt als veröffentlicht, in der Datenbank ändert sich nichts. */
add_filter( 'posts_results', static function ( array $posts, WP_Query $q ): array {
	if ( isset( $_GET['ekg_vorschau'] ) && $q->is_main_query() && $q->is_singular() && ! $q->is_feed() && ! $q->is_embed() && 1 === count( $posts ) && ekg_vorschau_aufruf() === (int) $posts[0]->ID ) {
		$posts[0]->post_status    = 'publish';
		$posts[0]->comment_status = 'closed';
		$posts[0]->ping_status    = 'closed';
	}
	return $posts;
}, 10, 2 );

add_action( 'template_redirect', static function (): void {
	if ( ! isset( $_GET['ekg_vorschau'] ) ) {
		return;
	}
	nocache_headers();
	header( 'X-Robots-Tag: noindex, nofollow, noarchive' );
	header( 'Referrer-Policy: same-origin' );   // Der Schlüssel in der Adresse soll nicht bei verlinkten Seiten landen.
	if ( ekg_vorschau_aufruf() && is_singular() && ! is_feed() && ! is_embed() ) {
		remove_action( 'template_redirect', 'redirect_canonical' );
		return;
	}
	$id = ekg_vorschau_nummer();
	if ( $id && 'publish' === get_post_status( $id ) && is_post_type_viewable( (string) get_post_type( $id ) ) ) {
		wp_safe_redirect( (string) get_permalink( $id ) );
		exit;
	}
	wp_die( 'Dieser Vorschau-Link gilt nicht mehr. Bitte die Person, die ihn geschickt hat, um einen neuen.', 'Vorschau nicht verfügbar', array( 'response' => 404, 'link_url' => home_url( '/' ), 'link_text' => 'Zur Startseite' ) );
}, 1 );

add_filter( 'wp_robots', static fn( array $r ): array => ekg_vorschau_aufruf() ? array( 'noindex' => true, 'nofollow' => true ) : $r, 99 );

add_action( 'wp_body_open', static function (): void {
	if ( ekg_vorschau_aufruf() ) {
		echo '<p class="vorschau-hinweis" role="note" style="margin:0;max-width:none;padding:.6rem 1rem;background:#1d2327;color:#fff;text-align:center;font-size:1rem"><strong>Vorschau.</strong> Dieser Inhalt ist noch nicht veröffentlicht. Bitte den Link nicht weitergeben.</p>';
	}
} );
