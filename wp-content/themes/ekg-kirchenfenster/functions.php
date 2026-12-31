<?php
defined( 'ABSPATH' ) || exit;

define( 'EKG_THEME_VERSION', wp_get_theme()->get( 'Version' ) );

add_action( 'after_setup_theme', static function (): void {
	add_theme_support( 'menus' );
	add_theme_support( 'editor-styles' );
	add_theme_support( 'post-thumbnails' );
	add_post_type_support( 'page', 'excerpt' );
	add_editor_style( 'assets/theme.css' );
} );

add_action( 'wp_enqueue_scripts', static function (): void {
	wp_enqueue_style( 'ekg-theme', get_theme_file_uri( 'assets/theme.css' ), array(), EKG_THEME_VERSION );
	wp_enqueue_script( 'ekg-theme', get_theme_file_uri( 'assets/theme.js' ), array(), EKG_THEME_VERSION, array( 'in_footer' => true, 'strategy' => 'defer' ) );
} );

/** Ohne „EKG Kern“ fehlen Bereiche und Blöcke. Dann steht ein Hinweis in der Verwaltung statt eines Absturzes. */
if ( ! function_exists( 'ekg_profil' ) || ! function_exists( 'ekg_termine_liste' ) ) {
	add_action( 'admin_notices', static function (): void {
		echo '<div class="notice notice-error"><p><strong>EKG Kirchenfenster:</strong> Bitte die Plugins „EKG Kern“ (ab Version 0.8.0) und „EKG Termine“ installieren und aktivieren.</p></div>';
	} );
	return;
}

/** Ein Menü für die Kirchengemeinde und eines je weiterem Bereich. */
add_action( 'init', static function (): void {
	register_nav_menus( array( EKG_HAUPTBEREICH => 'Hauptmenü Kirchengemeinde' ) + array_map( static fn( string $name ): string => 'Menü ' . $name, ekg_weitere_bereiche() ) );
} );

require_once __DIR__ . '/inc/kopf.php';
require_once __DIR__ . '/inc/startseite.php';
require_once __DIR__ . '/inc/listen.php';
require_once __DIR__ . '/inc/anmeldeseite.php';
require_once __DIR__ . '/inc/passwort.php';

/** In Überschriften darf die Zeile nach einem Schrägstrich umbrechen, sonst reißt „Jugendreferent/Jugendreferentin“ auf dem Handy mitten im Wort. */
add_filter( 'render_block', static function ( string $html, array $block ): string {
	if ( ! str_starts_with( (string) $block['blockName'], 'ekg/' ) && 'core/heading' !== $block['blockName'] ) {
		return $html;
	}
	return preg_replace_callback( '~<h([1-4])\b.*?</h\1>~su', static fn( array $m ): string => preg_replace( '~(?<=\pL)/(?=\pL)(?![^<]*>)~u', '/<wbr>', $m[0] ), $html ) ?? $html;
}, 10, 2 );

/**
 * Bilder einer Galerie gehen beim Antippen groß auf und lassen sich dort durchblättern oder wischen. Das kann WordPress selbst, hier wird es nur eingeschaltet.
 * Bilder mit eigenem Link und Bilder, bei denen „Beim Klicken vergrößern“ im Editor eingestellt wurde, behalten ihr Verhalten. Mails und Feeds bleiben unberührt.
 */
add_filter( 'render_block_data', static function ( array $block ): array {
	if ( 'core/gallery' !== $block['blockName'] || ! is_singular() || is_feed() ) {
		return $block;
	}
	foreach ( $block['innerBlocks'] as $i => $bild ) {
		if ( 'core/image' === $bild['blockName'] && ! isset( $bild['attrs']['lightbox'] ) ) {
			$block['innerBlocks'][ $i ]['attrs']['lightbox'] = array( 'enabled' => true );
		}
	}
	return $block;
} );

/** Die Großansicht zeigt von sich aus keine Bildunterschrift. Hier kommen Unterschrift und Copyright dazu, als reiner Text. Die Kennung des Bildes vergibt WordPress mit Priorität 15. */
add_filter( 'render_block_core/image', static function ( string $html ): string {
	$bild = new WP_HTML_Tag_Processor( $html );
	if ( $bild->next_tag( array( 'class_name' => 'wp-lightbox-container' ) ) && is_string( $bild->get_attribute( 'data-wp-key' ) ) ) {
		$text = preg_match( '~<figcaption\b[^>]*>(.*?)</figcaption>~s', $html, $m ) ? trim( html_entity_decode( wp_strip_all_tags( $m[1] ), ENT_QUOTES | ENT_HTML5, 'UTF-8' ) ) : '';
		wp_interactivity_state( 'core/image', array( 'metadata' => array( $bild->get_attribute( 'data-wp-key' ) => array( 'ekgUnterschrift' => $text ) ) ) );
	}
	return $html;
}, 20 );
add_action( 'wp_footer', static function (): void {
	if ( ! has_action( 'wp_footer', 'block_core_image_print_lightbox_overlay' ) ) {
		return;
	}
	remove_action( 'wp_footer', 'block_core_image_print_lightbox_overlay' );
	ob_start();
	block_core_image_print_lightbox_overlay();
	echo preg_replace( '~(?=<div class="scrim")~', '<p class="galerie-unterschrift" data-wp-text="state.selectedImage.ekgUnterschrift"></p>', (string) ob_get_clean(), 1 );
}, 5 );

/** Keine Verbindung zu fremden Servern: Emojis und Avatare kämen sonst von wordpress.org. */
add_action( 'init', static function (): void {
	remove_action( 'wp_head', 'print_emoji_detection_script', 7 );
	remove_action( 'wp_print_styles', 'print_emoji_styles' );
	remove_action( 'wp_enqueue_scripts', 'wp_enqueue_emoji_styles' );
	add_filter( 'emoji_svg_url', '__return_false' );
} );
add_filter( 'option_show_avatars', '__return_zero' );
/** Blockvorlagen von wordpress.org gehören nicht zum Design. */
add_filter( 'should_load_remote_block_patterns', '__return_false' );
add_action( 'after_setup_theme', static fn() => remove_theme_support( 'core-block-patterns' ) );
