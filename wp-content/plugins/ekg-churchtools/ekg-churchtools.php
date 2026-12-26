<?php
/**
 * Plugin Name:       EKG ChurchTools
 * Description:       Übernimmt Gottesdienste aus ChurchTools in die Termine der Website und prüft, ob ein Raum frei ist. Liest nur, schreibt nie nach ChurchTools.
 * Version:           0.5.0
 * Requires at least: 7.0
 * Requires PHP:      8.1
 * Requires Plugins:  ekg-kern, ekg-termine
 * Author:            Ev. Kirchengemeinde Neuhausen a.d.F.
 * License:           GPL-2.0-or-later
 * Update URI:        https://github.com/oschuetze/ekg-wordpress
 * Text Domain:       ekg-churchtools
 */

defined( 'ABSPATH' ) || exit;

add_action( 'plugins_loaded', static function (): void {
	if ( ! defined( 'EKG_KERN_VERSION' ) || ! defined( 'EKG_TERMINE_VERSION' ) ) {
		return;
	}
	require_once __DIR__ . '/includes/class-ct-api.php';
	require_once __DIR__ . '/includes/notiz.php';
	require_once __DIR__ . '/includes/abgleich.php';
	require_once __DIR__ . '/includes/raeume.php';
	require_once __DIR__ . '/includes/einstellungen.php';
} );

register_deactivation_hook( __FILE__, static fn() => wp_clear_scheduled_hook( 'ekg_ct_abgleich' ) );
