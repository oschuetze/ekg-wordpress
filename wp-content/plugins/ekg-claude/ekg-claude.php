<?php
/**
 * Plugin Name:       EKG Claude
 * Description:       Im Gespräch mit dem KI-Assistenten Claude Nachrichten, Termine, Seiten und Startseiten-Boxen verfassen und überarbeiten, dazu die Einleitung von Gemeindebriefen verbessern, Angaben an Bildern ändern und Anmeldungen, Push-Nachrichten und Social-Media-Texte vorbereiten. Claude kennt dabei Aufbau und Inhalte der Website. Jeder Vorschlag wartet unter „Zur Freigabe“, nichts geht von selbst online.
 * Version:           1.4.0
 * Requires at least: 7.0
 * Requires Plugins:  ekg-kern
 * Requires PHP:      8.1
 * Author:            Ev. Kirchengemeinde Neuhausen a.d.F.
 * License:           GPL-2.0-or-later
 * Update URI:        https://github.com/oschuetze/ekg-wordpress
 */

defined( 'ABSPATH' ) || exit;

const EKG_CLAUDE_VERSION = '1.4.0';

/** Lädt das Plugin erst, wenn alles Nötige da ist. Mit einem zu alten EKG Kern bliebe sonst die ganze Website stehen. */
$ekg_laden = static function (): void {
	if ( ! defined( 'EKG_KERN_VERSION' ) || version_compare( EKG_KERN_VERSION, '0.29.0', '<' ) ) {
		add_action( 'admin_notices', static function (): void {
			echo '<div class="notice notice-error"><p><strong>EKG Claude</strong> ist noch nicht in Betrieb. Bitte zuerst EKG Kern ab Version 0.29.0 installieren und aktivieren.</p></div>';
		} );
		return;
	}
	require_once __DIR__ . '/includes/zugang.php';
	require_once __DIR__ . '/includes/verbinden.php';
	require_once __DIR__ . '/includes/text.php';
	require_once __DIR__ . '/includes/angaben.php';
	require_once __DIR__ . '/includes/lesen.php';
	require_once __DIR__ . '/includes/schreiben.php';
	require_once __DIR__ . '/includes/vorschlaege.php';
	require_once __DIR__ . '/includes/bilder.php';
	require_once __DIR__ . '/includes/anmeldung.php';
	require_once __DIR__ . '/includes/werbung.php';
	require_once __DIR__ . '/includes/mcp.php';
	require_once __DIR__ . '/includes/verwaltung.php';
};
did_action( 'plugins_loaded' ) ? $ekg_laden() : add_action( 'plugins_loaded', $ekg_laden );
