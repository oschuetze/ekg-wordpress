<?php
/**
 * Plugin Name:       EKG Newsletter
 * Description:       Newsletter mit festen Zuständigen je Liste: Anmeldung mit Bestätigung per Mail, Ausgaben im normalen Editor, Testmail, Versand in Paketen, Abmeldelink in jeder Mail. Keine Auswertung von Öffnungen oder Klicks.
 * Version:           1.1.0
 * Requires at least: 7.0
 * Requires Plugins:  ekg-kern
 * Requires PHP:      8.1
 * Author:            Ev. Kirchengemeinde Neuhausen a.d.F.
 * License:           GPL-2.0-or-later
 * Update URI:        https://github.com/oschuetze/ekg-wordpress
 */

defined( 'ABSPATH' ) || exit;

const EKG_NEWSLETTER_VERSION = '1.1.0';

/** Lädt das Plugin erst, wenn alles Nötige da ist. Mit einem zu alten EKG Kern bliebe sonst die ganze Website stehen. */
$ekg_laden = static function (): void {
	if ( ! defined( 'EKG_KERN_VERSION' ) || version_compare( EKG_KERN_VERSION, '0.10.0', '<' ) ) {
		add_action( 'admin_notices', static function (): void {
			echo '<div class="notice notice-error"><p><strong>EKG Newsletter</strong> ist noch nicht in Betrieb. Bitte zuerst EKG Kern ab Version 0.10.0 installieren und aktivieren.</p></div>';
		} );
		return;
	}
	require_once __DIR__ . '/includes/listen.php';
	require_once __DIR__ . '/includes/abos.php';
	require_once __DIR__ . '/includes/ausgaben.php';
	require_once __DIR__ . '/includes/uebernehmen.php';
	require_once __DIR__ . '/includes/mail.php';
	require_once __DIR__ . '/includes/versand.php';
	require_once __DIR__ . '/includes/formular.php';
	if ( is_admin() ) {
		require_once __DIR__ . '/includes/verwaltung.php';
	}
};
did_action( 'plugins_loaded' ) ? $ekg_laden() : add_action( 'plugins_loaded', $ekg_laden );

register_deactivation_hook( __FILE__, static function (): void {
	wp_clear_scheduled_hook( 'ekg_newsletter_taeglich' );
	wp_unschedule_hook( 'ekg_newsletter_weiter' );
} );
