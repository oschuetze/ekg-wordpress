<?php
/**
 * Kommentare und Pingbacks sind überall abgeschaltet: bei allen Inhaltsarten, auch bei Medien und später hinzukommenden.
 *
 * Es greift beim Abfragen, in der Datenbank ändert sich nichts. Die internen „Notizen“ im Editor sind technisch auch Kommentare,
 * aber nur für angemeldete Mitarbeitende sichtbar. Sie funktionieren weiter.
 */
defined( 'ABSPATH' ) || exit;

add_filter( 'comments_open', '__return_false', 100 );
add_filter( 'pings_open', '__return_false', 100 );

/** Damit verschwinden auch die Spalte in den Listen und der Abschnitt „Diskussion“ im Editor. */
add_action( 'init', static function (): void {
	foreach ( get_post_types() as $typ ) {
		remove_post_type_support( $typ, 'comments' );
		remove_post_type_support( $typ, 'trackbacks' );
	}
}, 100 );

/** Ohne Anmeldung gibt es die Schnittstelle nicht. Angemeldete brauchen sie für die Notizen. */
add_filter( 'rest_endpoints', static function ( array $wege ): array {
	return is_user_logged_in() ? $wege : array_filter( $wege, static fn( string $weg ): bool => ! str_starts_with( $weg, '/wp/v2/comments' ), ARRAY_FILTER_USE_KEY );
} );
add_filter( 'xmlrpc_methods', static fn( array $m ): array => array_diff_key( $m, array_flip( array( 'pingback.ping', 'pingback.extensions.getPingbacks', 'wp.newComment' ) ) ) );

/** Kommentar-Feeds: kein Verweis im Seitenkopf, und wer die Adresse aufruft, landet auf der Seite selbst. */
add_filter( 'feed_links_show_comments_feed', '__return_false' );
add_filter( 'feed_links_extra_show_post_comments_feed', '__return_false' );
add_action( 'template_redirect', static function (): void {
	if ( is_comment_feed() ) {
		wp_safe_redirect( is_singular() ? get_permalink( get_queried_object_id() ) : home_url( '/' ), 301 );
		exit;
	}
}, 1 );

/* Verwaltung: kein Menüpunkt, kein Symbol in der oberen Leiste, keine Seite. */
add_action( 'admin_menu', static function (): void {
	remove_menu_page( 'edit-comments.php' );
	remove_submenu_page( 'options-general.php', 'options-discussion.php' );
}, 999 );
add_action( 'admin_bar_menu', static fn( WP_Admin_Bar $leiste ) => $leiste->remove_node( 'comments' ), 999 );
add_action( 'load-edit-comments.php', static function (): void {
	wp_safe_redirect( admin_url() );
	exit;
} );
