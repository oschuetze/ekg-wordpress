<?php
// Die Adressen der Geräte dürfen das Plugin nicht überleben.
defined( 'WP_UNINSTALL_PLUGIN' ) || exit;
global $wpdb;
$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}ekg_push_abos, {$wpdb->prefix}ekg_push_nachrichten" );   // phpcs:ignore
delete_option( 'ekg_push_schluessel' );
delete_option( 'ekg_push_db' );
delete_option( 'ekg_push_startname' );
delete_post_meta_by_key( 'ekg_push' );
