<?php
// Ausgaben und PDF-Dateien bleiben beim Löschen des Plugins erhalten, sie sind Inhalte der Gemeinde.
defined( 'WP_UNINSTALL_PLUGIN' ) || exit;
delete_option( 'rewrite_rules' );
delete_option( 'ekg_gemeindebrief_version' );
delete_option( 'ekg_gemeindebrief' );
delete_option( 'ekg_gemeindebrief_hefte' );
