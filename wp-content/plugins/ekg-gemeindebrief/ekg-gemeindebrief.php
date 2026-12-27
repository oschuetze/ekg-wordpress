<?php
/**
 * Plugin Name:       EKG Gemeindebrief
 * Description:       Ausgaben des Gemeindebriefs mit Archiv. Titelbild und Einleitungstext entstehen beim Bearbeiten aus dem PDF, ohne Zusatzprogramme auf dem Server.
 * Version:           1.2.1
 * Requires at least: 7.0
 * Requires Plugins:  ekg-kern
 * Requires PHP:      8.1
 * Author:            Ev. Kirchengemeinde Neuhausen a.d.F.
 * License:           GPL-2.0-or-later
 * Update URI:        https://github.com/oschuetze/ekg-wordpress
 *
 * Enthält PDF.js von Mozilla (Apache 2.0), siehe assets/pdfjs.
 */

defined( 'ABSPATH' ) || exit;

const EKG_GEMEINDEBRIEF_VERSION = '1.2.1';

/** Lädt das Plugin erst, wenn alles Nötige da ist. Mit einem zu alten EKG Kern bliebe sonst die ganze Website stehen. */
$ekg_laden = static function (): void {
	if ( ! defined( 'EKG_KERN_VERSION' ) || version_compare( EKG_KERN_VERSION, '0.10.0', '<' ) ) {
		add_action( 'admin_notices', static function (): void {
			echo '<div class="notice notice-error"><p><strong>EKG Gemeindebrief</strong> ist noch nicht in Betrieb. Bitte zuerst EKG Kern ab Version 0.10.0 installieren und aktivieren.</p></div>';
		} );
		return;
	}
	require_once __DIR__ . '/includes/daten.php';
	require_once __DIR__ . '/includes/anzeige.php';
	require_once __DIR__ . '/includes/titelbilder.php';
};
did_action( 'plugins_loaded' ) ? $ekg_laden() : add_action( 'plugins_loaded', $ekg_laden );

register_deactivation_hook( __FILE__, static function (): void {
	delete_option( 'ekg_gemeindebrief_version' );
	delete_option( 'rewrite_rules' );
} );
