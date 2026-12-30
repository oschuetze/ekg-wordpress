<?php
defined( 'WP_UNINSTALL_PLUGIN' ) || exit;
delete_option( 'ekg_kirchenjahr' );
delete_transient( 'ekg_kj_seite' );
