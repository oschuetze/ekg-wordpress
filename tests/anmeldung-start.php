<?php
/** Legt den Termin für tests/anmeldung.js an und gibt seine Nummer aus. Nur im Test-WordPress. */
foreach ( get_posts( array( 'post_type' => 'veranstaltung', 'numberposts' => -1, 'post_status' => 'any', 's' => 'Kinderbibeltag Probe' ) ) as $p ) { wp_delete_post( $p->ID, true ); }
$GLOBALS['wpdb']->query( "DELETE FROM {$GLOBALS['wpdb']->options} WHERE option_name LIKE '%transient%ekg_anm_%'" ); wp_cache_flush();
$id = wp_insert_post( array( 'post_type' => 'veranstaltung', 'post_status' => 'publish', 'post_title' => 'Kinderbibeltag Probe', 'post_content' => '<!-- wp:paragraph --><p>Ein Tag mit Geschichten, Basteln und Mittagessen.</p><!-- /wp:paragraph -->' ) );
update_post_meta( $id, 'ekg_beginn', wp_date( 'Y-m-d', time() + 40 * DAY_IN_SECONDS ) . 'T10:00' ); update_post_meta( $id, 'ekg_ende', wp_date( 'Y-m-d', time() + 40 * DAY_IN_SECONDS ) . 'T15:00' ); update_post_meta( $id, 'ekg_ort', 'Gemeindehaus' );
echo $id;
