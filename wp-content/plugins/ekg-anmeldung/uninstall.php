<?php
// Personenbezogene Daten dürfen das Plugin nicht überleben.
defined( 'WP_UNINSTALL_PLUGIN' ) || exit;
global $wpdb;
$wpdb->query( 'DROP TABLE IF EXISTS ' . $wpdb->prefix . 'ekg_anmeldungen' );   // phpcs:ignore
foreach ( array( 'ekg_anmeldung_vorlagen', 'ekg_anmeldung_absender', 'ekg_anmeldung_db' ) as $o ) {
	delete_option( $o );
}
foreach ( array( '_ekg_anmeldung', '_ekg_anm_post', '_ekg_anm_statistik' ) as $m ) {
	delete_post_meta_by_key( $m );
}
