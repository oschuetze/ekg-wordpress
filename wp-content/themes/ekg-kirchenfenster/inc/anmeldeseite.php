<?php
/** Anmeldeseite im Design der Website. Ändert nur das Aussehen, der Ablauf bleibt der von WordPress. So gehen auch Plugins für einen zweiten Faktor. */
defined( 'ABSPATH' ) || exit;

add_action( 'login_enqueue_scripts', static function (): void {
	wp_enqueue_style( 'ekg-anmeldeseite', get_theme_file_uri( 'assets/anmeldeseite.css' ), array( 'login' ), EKG_THEME_VERSION );
	$logo = ekg_logo_id() ? wp_get_attachment_image_url( ekg_logo_id(), 'full' ) : '';
	if ( $logo ) {
		wp_add_inline_style( 'ekg-anmeldeseite', '.login h1 a{background-image:url("' . esc_url_raw( $logo ) . '");text-indent:-9999px}' );
	}
} );
add_action( 'login_head', 'wp_print_font_faces' );
add_filter( 'login_headerurl', static fn(): string => home_url( '/' ) );
add_filter( 'login_headertext', static fn(): string => ekg_profil( 'name' ) . ', Startseite' );
add_filter( 'login_display_language_dropdown', '__return_false' );
