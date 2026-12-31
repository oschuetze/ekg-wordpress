<?php
/**
 * Plugin Name:       EKG Kirchenjahr
 * Description:       Zeigt das evangelische Kirchenjahr als rundes Fenster mit einer farbigen Scheibe je Sonntag und Festtag, dazu einen Streifen für die Startseite und einen Kasten beim Gottesdienst. Alle Daten berechnet die Website selbst.
 * Version:           1.0.1
 * Requires at least: 7.0
 * Requires Plugins:  ekg-kern
 * Requires PHP:      8.1
 * Author:            Ev. Kirchengemeinde Neuhausen a.d.F.
 * License:           GPL-2.0-or-later
 * Update URI:        https://github.com/oschuetze/ekg-wordpress
 */

defined( 'ABSPATH' ) || exit;

const EKG_KIRCHENJAHR_VERSION = '1.0.1';

/** Lädt das Plugin erst, wenn alles Nötige da ist. Mit einem zu alten EKG Kern bliebe sonst die ganze Website stehen. */
$ekg_laden = static function (): void {
	if ( ! defined( 'EKG_KERN_VERSION' ) || version_compare( EKG_KERN_VERSION, '0.20.0', '<' ) ) {
		add_action( 'admin_notices', static function (): void {
			echo '<div class="notice notice-error"><p><strong>EKG Kirchenjahr</strong> ist noch nicht in Betrieb. Bitte zuerst EKG Kern ab Version 0.20.0 installieren und aktivieren.</p></div>';
		} );
		return;
	}
	require_once __DIR__ . '/includes/texte.php';
	require_once __DIR__ . '/includes/daten.php';
	require_once __DIR__ . '/includes/anzeige.php';
	require_once __DIR__ . '/includes/verwaltung.php';
};
did_action( 'plugins_loaded' ) ? $ekg_laden() : add_action( 'plugins_loaded', $ekg_laden );
