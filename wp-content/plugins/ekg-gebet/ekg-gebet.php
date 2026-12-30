<?php
/**
 * Plugin Name:       EKG Gebetsanliegen
 * Description:       „Füreinander beten“: Anliegen ohne Namen schicken, andere beten mit, der Absender sieht über einen geheimen Link, wie viele es waren. Jedes Anliegen wird vorher gelesen und nach einigen Wochen gelöscht. Auf Wunsch Nachricht bei neuen Anliegen per Mail oder Push. Nach dem Aktivieren zunächst ausgeschaltet.
 * Version:           1.1.1
 * Requires at least: 7.0
 * Requires Plugins:  ekg-kern
 * Requires PHP:      8.1
 * Author:            Ev. Kirchengemeinde Neuhausen a.d.F.
 * License:           GPL-2.0-or-later
 * Update URI:        https://github.com/oschuetze/ekg-wordpress
 */

defined( 'ABSPATH' ) || exit;

const EKG_GEBET_VERSION = '1.1.1';

/** Lädt das Plugin erst, wenn alles Nötige da ist. Mit einem zu alten EKG Kern bliebe sonst die ganze Website stehen. */
$ekg_laden = static function (): void {
	if ( ! defined( 'EKG_KERN_VERSION' ) || version_compare( EKG_KERN_VERSION, '0.20.0', '<' ) ) {
		add_action( 'admin_notices', static function (): void {
			echo '<div class="notice notice-error"><p><strong>EKG Gebetsanliegen</strong> ist noch nicht in Betrieb. Bitte zuerst EKG Kern ab Version 0.20.0 installieren und aktivieren.</p></div>';
		} );
		return;
	}
	require_once __DIR__ . '/includes/einstellungen.php';
	require_once __DIR__ . '/includes/anliegen.php';
	require_once __DIR__ . '/includes/abos.php';
	require_once __DIR__ . '/includes/versand.php';
	require_once __DIR__ . '/includes/seite.php';
	require_once __DIR__ . '/includes/formulare.php';
	require_once __DIR__ . '/includes/geheim.php';
	require_once __DIR__ . '/includes/push.php';
	if ( is_admin() ) {
		require_once __DIR__ . '/includes/verwaltung.php';
	}
};
did_action( 'plugins_loaded' ) ? $ekg_laden() : add_action( 'plugins_loaded', $ekg_laden );

register_deactivation_hook( __FILE__, static function (): void {
	wp_clear_scheduled_hook( 'ekg_gebet_stuendlich' );
	wp_clear_scheduled_hook( 'ekg_gebet_weiter' );
} );
