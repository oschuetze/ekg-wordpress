<?php
// Personenbezogene Daten dürfen das Plugin nicht überleben.
defined( 'WP_UNINSTALL_PLUGIN' ) || exit;
global $wpdb;
foreach ( array( 'ekg_newsletter_abos', 'ekg_newsletter_post' ) as $t ) {
	$wpdb->query( 'DROP TABLE IF EXISTS ' . $wpdb->prefix . $t );   // phpcs:ignore
}
foreach ( $wpdb->get_col( "SELECT ID FROM $wpdb->posts WHERE post_type = 'ekg_ausgabe'" ) as $id ) {
	wp_delete_post( (int) $id, true );
}
foreach ( array( 'ekg_newsletter_listen', 'ekg_newsletter_pro_stunde', 'ekg_newsletter_db' ) as $o ) {
	delete_option( $o );
}
