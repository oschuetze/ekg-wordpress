<?php
/**
 * Plugin Name:       EKG YouTube
 * Description:       Zeigt neue Videos des YouTube-Kanals von selbst an und ordnet Predigten über das Datum im Titel dem passenden Gottesdienst zu. Fasst Predigten auf Wunsch mit KI zusammen, veröffentlicht erst nach Freigabe. Videos laden erst nach einem Klick.
 * Version:           1.3.2
 * Requires at least: 7.0
 * Requires Plugins:  ekg-kern, ekg-termine
 * Requires PHP:      8.1
 * Author:            Ev. Kirchengemeinde Neuhausen a.d.F.
 * License:           GPL-2.0-or-later
 * Update URI:        https://github.com/oschuetze/ekg-wordpress
 */

defined( 'ABSPATH' ) || exit;

const EKG_YOUTUBE_VERSION = '1.3.2';

/** Lädt das Plugin erst, wenn alles Nötige da ist. Mit einem zu alten EKG Kern bliebe sonst die ganze Website stehen. */
$ekg_laden = static function (): void {
	if ( ! defined( 'EKG_KERN_VERSION' ) || version_compare( EKG_KERN_VERSION, '0.10.0', '<' ) || ! defined( 'EKG_TERMINE_VERSION' ) ) {
		add_action( 'admin_notices', static function (): void {
			echo '<div class="notice notice-error"><p><strong>EKG YouTube</strong> ist noch nicht in Betrieb. Bitte zuerst EKG Kern ab Version 0.10.0 und EKG Termine installieren und aktivieren.</p></div>';
		} );
		return;
	}
	require_once __DIR__ . '/includes/abruf.php';
	require_once __DIR__ . '/includes/zuordnung.php';
	require_once __DIR__ . '/includes/anzeige.php';
	if ( function_exists( 'ekg_ki_text' ) ) {   // ab EKG Kern 0.36.0
		require_once __DIR__ . '/includes/untertitel.php';
		require_once __DIR__ . '/includes/predigt.php';
		require_once __DIR__ . '/includes/predigt-bild.php';
		require_once __DIR__ . '/includes/predigt-pruefen.php';
		require_once __DIR__ . '/includes/predigt-verwaltung.php';
	}
	require_once __DIR__ . '/includes/verwaltung.php';
};
did_action( 'plugins_loaded' ) ? $ekg_laden() : add_action( 'plugins_loaded', $ekg_laden );

register_deactivation_hook( __FILE__, static function (): void {
	wp_clear_scheduled_hook( 'ekg_youtube_abruf' );
	wp_clear_scheduled_hook( 'ekg_predigt_weiter' );
} );
