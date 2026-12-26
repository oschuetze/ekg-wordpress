<?php
/** Kasten im Editor und Gemeinde > Push-Nachrichten: angemeldete Geräte und verschickte Nachrichten. */
defined( 'ABSPATH' ) || exit;

add_action( 'enqueue_block_editor_assets', static function (): void {
	if ( ! in_array( get_current_screen()->post_type ?? '', ekg_push_typen(), true ) ) {
		return;
	}
	wp_enqueue_media();
	wp_enqueue_script( 'ekg-push-editor', plugins_url( 'assets/editor.js', __DIR__ ), array( 'wp-plugins', 'wp-editor', 'wp-element', 'wp-components', 'wp-data', 'wp-core-data', 'wp-api-fetch' ), EKG_PUSH_VERSION, true );
	wp_add_inline_script( 'ekg-push-editor', 'window.ekgPush = ' . wp_json_encode( array( 'heute' => ekg_heute() ) ) . ';', 'before' );
} );

/** Wer darf die Übersicht öffnen? Festgelegt unter Gemeinde > Rollen & Rechte. Verschicken darf im Editor, wer veröffentlicht. Vor EKG Kern 0.20.0 nur Administratoren. */
function ekg_push_darf_verwalten(): bool {
	return current_user_can( function_exists( 'ekg_abschnitt_recht' ) ? ekg_abschnitt_recht( 'push' ) : 'manage_options' );
}

add_filter( 'ekg_abschnitte', static fn( array $a ): array => $a + array( 'push' => array( 'name' => 'Push-Nachrichten', 'text' => 'Übersicht der angemeldeten Geräte und der verschickten Nachrichten. Verschicken geht im Editor, dafür reicht das Recht zum Veröffentlichen.', 'seite' => 'ekg-push' ) ) );

add_action( 'admin_menu', static function (): void {
	add_submenu_page( 'ekg', 'Push-Nachrichten', 'Push-Nachrichten', function_exists( 'ekg_abschnitt_recht' ) ? ekg_abschnitt_recht( 'push' ) : 'manage_options', 'ekg-push', 'ekg_push_verwaltung' );
}, 14 );

add_filter( 'ekg_hinweistexte', static fn( array $t ): array => $t + array( 'push_neu' => 'Der neue Schlüssel ist angelegt. Alle Geräte müssen sich neu anmelden.' ) );

function ekg_push_verwaltung(): void {
	echo '<div class="wrap"><h1>Push-Nachrichten</h1>';
	ekg_admin_hinweis();
	if ( ! ekg_push_schluessel()['geheim'] ) {
		echo '<div class="notice notice-error inline"><p>Der Schlüssel für Push-Nachrichten ist nicht mehr lesbar. Das passiert, wenn sich die Sicherheitsschlüssel in <code>wp-config.php</code> geändert haben. Mit einem neuen Schlüssel geht es weiter, aber alle Geräte müssen sich neu anmelden.</p>';
		if ( current_user_can( 'manage_options' ) ) {
			echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="ekg_push_neu">';
			wp_nonce_field( 'ekg_push_neu' );
			submit_button( 'Neuen Schlüssel anlegen' );
			echo '</form>';
		}
		echo '</div>';
	}
	echo '<p>Eine Nachricht verschicken Sie im Editor: bei Nachrichten, Terminen, Gemeindebriefen und Seiten im Kasten „Push-Nachricht“. Einschalten lässt sie sich jede Person selbst auf der Seite <a href="' . esc_url( ekg_push_seite() ) . '">Push-Nachrichten</a>.</p>';
	echo '<h2>Angemeldete Geräte: ' . (int) ekg_push_anzahl() . '</h2><table class="widefat striped" style="max-width:40rem"><thead><tr><th>Bereich</th><th>Geräte</th></tr></thead><tbody>';
	foreach ( array( EKG_HAUPTBEREICH => ekg_bereich_daten( EKG_HAUPTBEREICH )['name'] ) + ekg_weitere_bereiche() as $slug => $name ) {
		echo '<tr><td>' . esc_html( $name ) . '</td><td>' . (int) ekg_push_anzahl( array( $slug ) ) . '</td></tr>';
	}
	echo '</tbody></table><p class="description">Ein Gerät kann mehrere Bereiche gewählt haben. Wer dahinter steht, weiß die Website nicht.</p>';
	if ( current_user_can( 'manage_options' ) ) {
		echo '<h2>Name auf dem Startbildschirm</h2><form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="ekg_push_name">';
		wp_nonce_field( 'ekg_push_name' );
		echo '<p><label for="push-name">Kurzer Name</label> <input type="text" id="push-name" name="startname" maxlength="30" value="' . esc_attr( (string) get_option( 'ekg_push_startname', '' ) ) . '" placeholder="z. B. EKG Musterdorf"> <button class="button">Speichern</button></p><p class="description">Wer die Website auf den Startbildschirm legt, sieht dort das Icon der Website und diesen Namen. Handys zeigen nur etwa 12 bis 15 Zeichen. Auf iPhones gibt es Push-Nachrichten nur auf diesem Weg.</p></form>';
	}
	$liste = ekg_push_nachrichten( 0, 50 );
	echo '<h2>Verschickte Nachrichten</h2>';
	if ( ! $liste ) {
		echo '<p>Noch keine.</p></div>';
		return;
	}
	echo '<table class="widefat striped"><thead><tr><th>Zeit</th><th>Nachricht</th><th>Bereiche</th><th>Von</th><th>Stand</th></tr></thead><tbody>';
	foreach ( $liste as $n ) {
		$url    = get_post( (int) $n->inhalt ) ? (string) get_permalink( (int) $n->inhalt ) : '';
		$titel  = esc_html( $n->titel );
		$namen  = array_map( static fn( string $b ): string => ekg_bereich_daten( $b )['name'], ekg_push_bereiche( explode( ',', $n->bereiche ) ) );
		$stand  = esc_html( ekg_push_stand_text( $n ) ) . ( $n->weg ? '<br><small>' . (int) $n->weg . ' inzwischen abgemeldet</small>' : '' );
		echo '<tr><td>' . esc_html( ekg_datum_text( $n->zeit, 'j.n.Y, H:i' ) ) . '</td><td><strong>' . ( $url ? '<a href="' . esc_url( $url ) . '">' . $titel . '</a>' : $titel ) . '</strong><br>' . esc_html( $n->text ) . '</td><td>' . esc_html( implode( ', ', $namen ) ) . '</td><td>' . esc_html( get_userdata( (int) $n->autor )->display_name ?? '' ) . '</td><td>' . $stand . '</td></tr>';   // phpcs:ignore
	}
	echo '</tbody></table><p class="description">„Verschickt“ heißt: Der Push-Dienst des Browsers hat die Nachricht angenommen. Ausgeschaltete Geräte bekommen sie, wenn sie innerhalb von zwei Tagen wieder online sind.</p></div>';
}

add_action( 'admin_post_ekg_push_name', static function (): void {
	check_admin_referer( 'ekg_push_name' );
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( 'Keine Berechtigung.' );
	}
	update_option( 'ekg_push_startname', mb_substr( sanitize_text_field( wp_unslash( $_POST['startname'] ?? '' ) ), 0, 30 ), false );
	ekg_zurueck( 'ekg-push' );
} );

add_action( 'admin_post_ekg_push_neu', static function (): void {
	check_admin_referer( 'ekg_push_neu' );
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( 'Keine Berechtigung.' );
	}
	if ( ! ekg_push_schluessel()['geheim'] ) {
		delete_option( 'ekg_push_schluessel' );
		ekg_push_schluessel();
		$GLOBALS['wpdb']->query( 'DELETE FROM ' . ekg_push_tabelle( 'abos' ) );   // phpcs:ignore
	}
	ekg_zurueck( 'ekg-push', 'push_neu' );
} );

add_filter( 'ekg_abkuerzungen', static function ( array $a ): array {
	if ( ekg_push_darf_verwalten() ) {
		$a['Ansehen & ändern']['Push-Nachrichten'] = admin_url( 'admin.php?page=ekg-push' );
	}
	return $a;
} );
