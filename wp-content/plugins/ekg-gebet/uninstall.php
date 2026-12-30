<?php
// Anliegen und Adressen dürfen das Plugin nicht überleben.
defined( 'WP_UNINSTALL_PLUGIN' ) || exit;
global $wpdb;
foreach ( array( 'ekg_gebet_anliegen', 'ekg_gebet_abos' ) as $t ) {
	$wpdb->query( 'DROP TABLE IF EXISTS ' . $wpdb->prefix . $t );   // phpcs:ignore
}
foreach ( array( 'ekg_gebet', 'ekg_gebet_db', 'ekg_gebet_stunde', 'ekg_gebet_erinnert' ) as $o ) {
	delete_option( $o );
}
