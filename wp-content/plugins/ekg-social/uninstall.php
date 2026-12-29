<?php
// Beim Löschen des Plugins: Zugangsdaten und Verbindungen entfernen. Protokolle an den Beiträgen bleiben.
defined( 'WP_UNINSTALL_PLUGIN' ) || exit;
delete_option( 'ekg_social_settings' );
delete_option( 'ekg_social_meta' );
delete_option( 'ekg_social_google' );
delete_transient( 'ekg_social_google_access' );
delete_metadata( 'user', 0, 'ekg_social_canva_token', '', true );
delete_metadata( 'user', 0, 'ekg_social_canva_bilder', '', true );
delete_transient( 'ekg_social_canva_jwks' );
delete_option( 'ekg_social_tabelle' );
delete_option( 'ekg_social_woche' );
delete_option( 'ekg_social_woche_lauf' );
delete_option( 'ekg_social_statistik' );
$GLOBALS['wpdb']->query( 'DROP TABLE IF EXISTS ' . $GLOBALS['wpdb']->prefix . 'ekg_social_sendungen' );   // phpcs:ignore
