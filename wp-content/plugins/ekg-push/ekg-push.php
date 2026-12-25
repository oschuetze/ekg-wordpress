<?php
/**
 * Plugin Name:       EKG Push
 * Description:       Benachrichtigungen aufs Handy und auf den Rechner. Bei jeder Veröffentlichung lässt sich eine Push-Nachricht mit Text und Bild mitschicken. Besucherinnen und Besucher wählen, von welchen Bereichen sie hören möchten. Kein fremder Anbieter, kein Konto nötig.
 * Version:           1.0.0
 * Requires at least: 7.0
 * Requires Plugins:  ekg-kern
 * Requires PHP:      8.1
 * Author:            Ev. Kirchengemeinde Neuhausen a.d.F.
 * License:           GPL-2.0-or-later
 * Update URI:        https://github.com/oschuetze/ekg-wordpress
 */

defined( 'ABSPATH' ) || exit;

const EKG_PUSH_VERSION = '1.0.0';

/** Lädt das Plugin erst, wenn alles Nötige da ist. Mit einem zu alten EKG Kern bliebe sonst die ganze Website stehen. */
$ekg_laden = static function (): void {
	if ( ! defined( 'EKG_KERN_VERSION' ) || version_compare( EKG_KERN_VERSION, '0.10.0', '<' ) || ! extension_loaded( 'openssl' ) ) {
		add_action( 'admin_notices', static function (): void {
			echo '<div class="notice notice-error"><p><strong>EKG Push</strong> ist noch nicht in Betrieb. Nötig sind EKG Kern ab Version 0.10.0 und die PHP-Erweiterung OpenSSL.</p></div>';
		} );
		return;
	}
	require_once __DIR__ . '/includes/webpush.php';
	require_once __DIR__ . '/includes/daten.php';
	require_once __DIR__ . '/includes/versand.php';
	require_once __DIR__ . '/includes/rest.php';
	require_once __DIR__ . '/includes/anzeige.php';
	require_once __DIR__ . '/includes/verwaltung.php';
};
did_action( 'plugins_loaded' ) ? $ekg_laden() : add_action( 'plugins_loaded', $ekg_laden );

register_deactivation_hook( __FILE__, static fn() => wp_unschedule_hook( 'ekg_push_weiter' ) );
