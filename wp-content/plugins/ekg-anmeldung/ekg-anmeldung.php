<?php
/**
 * Plugin Name:       EKG Anmeldungen
 * Description:       Anmeldung zu Terminen auf der Website: Plätze, Warteliste, Kosten per Überweisung, eigene Felder und Mails, wiederverwendbare Vorlagen. Angaben liegen verschlüsselt in der eigenen Datenbank und werden nach dem Termin gelöscht.
 * Version:           1.3.0
 * Requires at least: 7.0
 * Requires Plugins:  ekg-kern, ekg-termine
 * Requires PHP:      8.1
 * Author:            Ev. Kirchengemeinde Neuhausen a.d.F.
 * License:           GPL-2.0-or-later
 * Update URI:        https://github.com/oschuetze/ekg-wordpress
 */

defined( 'ABSPATH' ) || exit;

const EKG_ANMELDUNG_VERSION = '1.3.0';

/** Lädt das Plugin erst, wenn alles Nötige da ist. Mit einem zu alten EKG Kern bliebe sonst die ganze Website stehen. */
$ekg_laden = static function (): void {
	if ( ! defined( 'EKG_KERN_VERSION' ) || version_compare( EKG_KERN_VERSION, '0.10.0', '<' ) || ! defined( 'EKG_TERMINE_VERSION' ) ) {
		add_action( 'admin_notices', static function (): void {
			echo '<div class="notice notice-error"><p><strong>EKG Anmeldungen</strong> ist noch nicht in Betrieb. Bitte zuerst EKG Kern ab Version 0.10.0 und EKG Termine installieren und aktivieren.</p></div>';
		} );
		return;
	}
	require_once __DIR__ . '/includes/konfiguration.php';
	require_once __DIR__ . '/includes/daten.php';
	require_once __DIR__ . '/includes/mails.php';
	require_once __DIR__ . '/includes/formular.php';
	require_once __DIR__ . '/includes/aufgaben.php';
	require_once __DIR__ . '/includes/datenschutz.php';
	if ( is_admin() ) {
		require_once __DIR__ . '/includes/verwaltung.php';
		require_once __DIR__ . '/includes/einrichten.php';
		require_once __DIR__ . '/includes/dashboard.php';
	}
};
did_action( 'plugins_loaded' ) ? $ekg_laden() : add_action( 'plugins_loaded', $ekg_laden );

register_deactivation_hook( __FILE__, static function (): void {
	wp_clear_scheduled_hook( 'ekg_anmeldung_taeglich' );
	wp_unschedule_hook( 'ekg_anmeldung_post' );
} );
