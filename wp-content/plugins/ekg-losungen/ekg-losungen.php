<?php
/**
 * Plugin Name:       EKG Losungen
 * Description:       Zeigt jeden Tag Losung und Lehrtext der Herrnhuter Brüdergemeine. Der ganze Jahrgang liegt auf dem eigenen Server, ein täglicher Abruf ist nicht nötig.
 * Version:           1.0.4
 * Requires at least: 7.0
 * Requires Plugins:  ekg-kern
 * Requires PHP:      8.1
 * Author:            Ev. Kirchengemeinde Neuhausen a.d.F.
 * License:           GPL-2.0-or-later
 * Update URI:        https://github.com/oschuetze/ekg-wordpress
 *
 * Die Lizenz gilt für das Programm, nicht für die Losungen. Deren Nutzungsbedingungen: https://www.losungen.de/digital/nutzungsbedingungen
 */

defined( 'ABSPATH' ) || exit;

const EKG_LOSUNGEN_VERSION = '1.0.4';

/** Lädt das Plugin erst, wenn alles Nötige da ist. Mit einem zu alten EKG Kern bliebe sonst die ganze Website stehen. */
$ekg_laden = static function (): void {
	if ( ! defined( 'EKG_KERN_VERSION' ) || version_compare( EKG_KERN_VERSION, '0.10.0', '<' ) ) {
		add_action( 'admin_notices', static function (): void {
			echo '<div class="notice notice-error"><p><strong>EKG Losungen</strong> ist noch nicht in Betrieb. Bitte zuerst EKG Kern ab Version 0.10.0 installieren und aktivieren.</p></div>';
		} );
		return;
	}
	require_once __DIR__ . '/includes/daten.php';
	require_once __DIR__ . '/includes/anzeige.php';
	require_once __DIR__ . '/includes/verwaltung.php';
};
did_action( 'plugins_loaded' ) ? $ekg_laden() : add_action( 'plugins_loaded', $ekg_laden );

register_deactivation_hook( __FILE__, static fn() => wp_clear_scheduled_hook( 'ekg_losungen_taeglich' ) );
