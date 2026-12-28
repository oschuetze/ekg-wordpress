<?php
defined( 'WP_UNINSTALL_PLUGIN' ) || exit;
foreach ( get_posts( array( 'post_type' => 'ekg_video', 'post_status' => 'any', 'numberposts' => -1, 'fields' => 'ids' ) ) as $id ) {
	wp_delete_post( $id, true );
}
foreach ( glob( wp_upload_dir()['basedir'] . '/ekg-videos/*.jpg' ) ?: array() as $bild ) {
	wp_delete_file( $bild );
}
delete_option( 'ekg_youtube' );
delete_option( 'ekg_youtube_stand' );
foreach ( glob( wp_upload_dir()['basedir'] . '/ekg-predigt/*.jpg' ) ?: array() as $bild ) {
	wp_delete_file( $bild );
}
foreach ( array( 'ekg_predigt', 'ekg_predigt_sperre', 'ekg_youtube_google' ) as $option ) {
	delete_option( $option );
}
delete_transient( 'ekg_youtube_google' );
