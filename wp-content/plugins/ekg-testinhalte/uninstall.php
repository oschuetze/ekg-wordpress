<?php
// Beim Löschen des Plugins verschwinden auch die Testinhalte. Bearbeitete bleiben, denn daraus kann ein echter Inhalt geworden sein.
defined( 'WP_UNINSTALL_PLUGIN' ) || exit;
require_once __DIR__ . '/includes/entfernen.php';
ekg_test_entfernen();
foreach ( ekg_test_ids() as $id ) {
	delete_post_meta( $id, EKG_TEST_MARKE );
	delete_post_meta( $id, EKG_TEST_MARKE . '_abdruck' );
}
delete_option( EKG_TEST_OPTION );
