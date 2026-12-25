<?php
/**
 * Plugin Name:       EKG Testinhalte
 * Description:       Legt auf Knopfdruck Beispielinhalte an (Nachrichten, Termine, Personen, Bilder, Anmeldung, Newsletter) und entfernt sie wieder vollständig. Nur für den Aufbau der Website. Vor dem Start entfernen und das Plugin löschen.
 * Version:           1.3.0
 * Requires at least: 7.0
 * Requires Plugins:  ekg-kern
 * Requires PHP:      8.1
 * Author:            Ev. Kirchengemeinde Neuhausen a.d.F.
 * License:           GPL-2.0-or-later
 * Update URI:        https://github.com/oschuetze/ekg-wordpress
 */

defined( 'ABSPATH' ) || exit;

require_once __DIR__ . '/includes/entfernen.php';
require_once __DIR__ . '/includes/inhalte.php';

/** Solange Testinhalte online sind, sollen Suchmaschinen sie nicht aufnehmen. */
add_filter( 'wp_robots', static function ( array $robots ): array {
	return is_singular() && get_post_meta( get_queried_object_id(), EKG_TEST_MARKE, true ) ? wp_robots_no_robots( $robots ) : $robots;
} );

/** Solange nur die Testliste offen ist, soll EKG Newsletter die Seite „Newsletter“ und den Menüpunkt noch nicht anlegen. Sie blieben sonst nach dem Entfernen leer zurück. */
add_filter( 'ekg_bausteine', static function ( array $b ): array {
	$liste = ( (array) get_option( EKG_TEST_OPTION, array() ) )['liste'] ?? '';
	if ( $liste && function_exists( 'ekg_nl_offene_listen' ) && ! array_diff_key( ekg_nl_offene_listen(), array( $liste => 1 ) ) ) {
		unset( $b['newsletter'] );
	}
	return $b;
}, 20 );

add_action( 'admin_menu', static function (): void {
	if ( defined( 'EKG_KERN_VERSION' ) ) {
		add_submenu_page( 'ekg', 'Testinhalte', 'Testinhalte', 'manage_options', 'ekg-testinhalte', 'ekg_test_seite' );
	}
}, 12 );

function ekg_test_seite(): void {
	$ids       = ekg_test_ids();
	$geaendert = array_filter( $ids, 'ekg_test_geaendert' );
	$bericht   = get_transient( 'ekg_test_bericht_' . get_current_user_id() );
	echo '<div class="wrap"><h1>Testinhalte</h1>';
	if ( is_array( $bericht ) ) {
		delete_transient( 'ekg_test_bericht_' . get_current_user_id() );
		printf( '<div class="notice notice-%s"><p>%s</p></div>', esc_attr( $bericht[0] ), esc_html( $bericht[1] ) );
	}
	echo '<p>Beispiele zum Ansehen und Ausprobieren: Nachrichten, Termine, Personen und Bilder für die Kirchengemeinde und jeden weiteren Bereich, dazu ein Termin mit Anmeldung und ein Newsletter. Alle Titel beginnen mit „Test:“, alle Personen sind erfunden.</p>';
	echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="ekg_test">';
	wp_nonce_field( 'ekg_test' );
	$offen  = ekg_test_offen();
	$bereit = array_filter( $offen, static fn( array $z ): bool => $z[2] );
	foreach ( array_diff_key( $offen, $bereit ) as $z ) {
		echo '<p>' . esc_html( 'Das Beispiel „' . $z[0] . '“ kommt dazu, sobald das Plugin ' . $z[1] . ' aktiv ist.' ) . '</p>';
	}
	if ( ! $ids ) {
		submit_button( 'Testinhalte anlegen', 'primary', 'anlegen' );
		echo '</form></div>';
		return;
	}
	if ( $bereit ) {
		echo '<h2>Neue Beispiele</h2><p>' . esc_html( 'Noch nicht dabei: ' . implode( ', ', array_column( $bereit, 0 ) ) . '. Die vorhandenen Testinhalte bleiben beim Ergänzen unverändert.' ) . '</p>';
		submit_button( 'Neue Beispiele ergänzen', 'primary', 'ergaenzen' );
		echo '<h2>Entfernen</h2>';
	}
	echo '<p>Beim Entfernen verschwindet nur, was dieses Plugin angelegt hat. Eigene Inhalte, Kopien von Testinhalten und Gottesdienste aus ChurchTools bleiben. Probeanmeldungen zum Testtermin und Adressen auf der Testliste des Newsletters werden mit gelöscht. Das Entfernen lässt sich nicht rückgängig machen.</p>';
	if ( $geaendert ) {
		printf( '<p><label><input type="checkbox" name="auch_geaenderte" value="1"> auch Testinhalte entfernen, die danach bearbeitet wurden (%d)</label></p>', count( $geaendert ) );
	}
	submit_button( 'Alle Testinhalte entfernen', $bereit ? 'secondary' : 'primary', 'entfernen' );
	echo '</form><h2>Angelegt</h2><table class="widefat striped" style="max-width:900px"><thead><tr><th>Titel</th><th>Art</th><th>Bereich</th><th>Stand</th><th></th></tr></thead><tbody>';
	foreach ( $ids as $id ) {
		$bereich = wp_get_post_terms( $id, 'bereich', array( 'fields' => 'names' ) );
		$typ     = get_post_type_object( get_post_type( $id ) );   // null, wenn das Plugin dazu inzwischen aus ist
		$ansehen = 'ekg_ausgabe' === get_post_type( $id ) ? ( $typ ? array( admin_url( 'admin.php?page=ekg-newsletter&ausgabe=' . $id ), 'Vorschau und Versand' ) : null ) : ( 'publish' === get_post_status( $id ) && is_post_type_viewable( $typ ) ? array( get_permalink( $id ), 'Ansehen' ) : null );
		printf(
			'<tr><td><a href="%s">%s</a></td><td>%s</td><td>%s</td><td>%s</td><td>%s</td></tr>',
			esc_url( (string) get_edit_post_link( $id, 'raw' ) ), esc_html( get_the_title( $id ) ), esc_html( $typ->labels->singular_name ?? '' ),
			esc_html( is_array( $bereich ) ? implode( ', ', $bereich ) : '' ), esc_html( in_array( $id, $geaendert, true ) ? 'bearbeitet' : ( get_post_status_object( get_post_status( $id ) )->label ?? '' ) ),
			$ansehen ? '<a href="' . esc_url( $ansehen[0] ) . '">' . esc_html( $ansehen[1] ) . '</a>' : ''
		);
	}
	echo '</tbody></table></div>';
}

add_action( 'admin_post_ekg_test', static function (): void {
	check_admin_referer( 'ekg_test' );
	if ( ! current_user_can( 'manage_options' ) || ! defined( 'EKG_KERN_VERSION' ) ) {
		wp_die( 'Keine Berechtigung.' );
	}
	require_once ABSPATH . 'wp-admin/includes/class-wp-upgrader.php';
	if ( ! WP_Upgrader::create_lock( 'ekg_test', 2 * MINUTE_IN_SECONDS ) ) {
		$bericht = array( 'warning', 'Ein anderer Aufruf ist gerade dabei. Bitte kurz warten und die Seite neu laden.' );
	} else {
		if ( isset( $_POST['entfernen'] ) ) {
			$e       = ekg_test_entfernen( ! empty( $_POST['auch_geaenderte'] ) );
			$bericht = array( $e['geblieben'] ? 'warning' : 'success', $e['entfernt'] . ' Testinhalte entfernt.' . ( $e['geblieben'] ? ' ' . $e['geblieben'] . ' sind geblieben, weil sie bearbeitet wurden oder ein Bild noch in einem anderen Inhalt steht.' : '' ) );
		} elseif ( isset( $_POST['ergaenzen'] ) && ekg_test_ids() ) {
			$n       = ekg_test_ergaenzen();
			$bericht = $n ? array( 'success', $n . ' neue Testinhalte ergänzt.' ) : array( 'warning', 'Es gibt nichts zu ergänzen.' );
		} elseif ( isset( $_POST['anlegen'] ) && ! ekg_test_ids() ) {
			$n       = ekg_test_anlegen();
			$bericht = array( 'success', $n . ' Testinhalte angelegt. Sie stehen jetzt auf der Website.' );
		} else {
			$bericht = array( 'warning', 'Es gibt schon Testinhalte.' );
		}
		WP_Upgrader::release_lock( 'ekg_test' );
	}
	set_transient( 'ekg_test_bericht_' . get_current_user_id(), $bericht, 5 * MINUTE_IN_SECONDS );
	wp_safe_redirect( admin_url( 'admin.php?page=ekg-testinhalte' ) );
	exit;
} );
