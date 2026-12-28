<?php
defined( 'WP_UNINSTALL_PLUGIN' ) || exit;
global $wpdb;
$wpdb->query( $wpdb->prepare( "DELETE FROM $wpdb->usermeta WHERE meta_key LIKE %s", $wpdb->esc_like( '_ekg_claude_' ) . '%' ) );
delete_post_meta_by_key( '_ekg_claude' );
foreach ( $wpdb->get_col( "SELECT ID FROM $wpdb->posts WHERE post_type = 'ekg_vorschlag'" ) as $ekg_id ) {
	wp_delete_post( (int) $ekg_id, true );
}
