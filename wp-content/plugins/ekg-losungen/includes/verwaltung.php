<?php
/** Gemeinde > Losungen: Stand der Jahrgänge, Abruf und Hochladen. */
defined( 'ABSPATH' ) || exit;

add_action( 'admin_menu', static function (): void {
	add_submenu_page( 'ekg', 'Losungen', 'Losungen', function_exists( 'ekg_abschnitt_recht' ) ? ekg_abschnitt_recht( 'losungen' ) : 'manage_options', 'ekg-losungen', 'ekg_losungen_seite' );
}, 11 );

/** Wer darf hier hinein? Festgelegt unter Gemeinde > Rollen & Rechte. Vor EKG Kern 0.20.0 nur Administratoren. */
function ekg_losungen_darf(): bool {
	return current_user_can( function_exists( 'ekg_abschnitt_recht' ) ? ekg_abschnitt_recht( 'losungen' ) : 'manage_options' );
}

add_filter( 'ekg_abschnitte', static fn( array $a ): array => $a + array( 'losungen' => array( 'name' => 'Losungen', 'text' => 'Den neuen Jahrgang holen oder hochladen.', 'seite' => 'ekg-losungen' ) ) );

function ekg_losungen_seite(): void {
	echo '<div class="wrap"><h1>Die Losungen</h1>';
	$meldung = get_transient( 'ekg_losungen_meldung_' . get_current_user_id() );
	if ( is_array( $meldung ) ) {
		delete_transient( 'ekg_losungen_meldung_' . get_current_user_id() );
		printf( '<div class="notice notice-%s"><p>%s</p></div>', $meldung[0] ? 'success' : 'error', esc_html( $meldung[1] ) );
	}
	if ( ! ekg_losungen_darf() ) {
		echo '<p>Die Losungen pflegt die Kirchengemeinde.</p></div>';
		return;
	}
	echo '<p>Die Website wählt jeden Tag den Text nach deutschem Datum. Einmal im Jahr braucht sie den neuen Jahrgang. Ab November holt sie ihn selbst von losungen.de. Klappt das nicht, kommt eine Mail und die Datei lässt sich hier hochladen.</p>';
	echo '<table class="widefat striped" style="max-width:640px"><thead><tr><th>Jahrgang</th><th>Stand</th></tr></thead><tbody>';
	foreach ( ekg_losungen_jahre() as $jahr ) {
		$n = count( ekg_losungen_jahrgang( $jahr ) );
		printf( '<tr><td><strong>%d</strong></td><td>%s</td></tr>', $jahr, $n ? 'vollständig, ' . (int) $n . ' Tage' : ( in_array( $jahr, ekg_losungen_fehlend(), true ) ? '<strong style="color:#b32d2e">fehlt</strong>' : 'nicht vorhanden' ) );
	}
	echo '</tbody></table>';
	foreach ( (array) get_option( 'ekg_losungen_fehler', array() ) as $jahr => $text ) {
		if ( ! ekg_losungen_jahrgang( (int) $jahr ) ) {
			echo '<p><em>Letzter Versuch: ' . esc_html( $text ) . '</em></p>';
		}
	}
	$ziel = esc_url( admin_url( 'admin-post.php' ) );
	echo '<h2>Von losungen.de holen</h2><form method="post" action="' . $ziel . '"><input type="hidden" name="action" value="ekg_losungen"><input type="hidden" name="tun" value="holen">';
	wp_nonce_field( 'ekg_losungen' );
	submit_button( 'Fehlende Jahrgänge jetzt holen', 'secondary', 'submit', false, ekg_losungen_fehlend() ? array() : array( 'disabled' => 'disabled' ) );
	echo '</form><h2>Datei hochladen</h2><p>Auf <a href="https://www.losungen.de/download" target="_blank" rel="noopener">losungen.de/download</a> das Format „XML“ herunterladen und die ZIP-Datei hier unverändert auswählen.</p><form method="post" enctype="multipart/form-data" action="' . $ziel . '"><input type="hidden" name="action" value="ekg_losungen"><input type="hidden" name="tun" value="hochladen">';
	wp_nonce_field( 'ekg_losungen' );
	echo '<p><label for="ekg-losungen-datei">ZIP- oder XML-Datei</label><br><input type="file" id="ekg-losungen-datei" name="datei" accept=".zip,.xml" required></p>';
	submit_button( 'Hochladen und prüfen', 'primary', 'submit', false );
	echo '</form>';
	if ( current_user_can( 'manage_options' ) ) {
		echo '<h2>Erinnerung</h2><form method="post" action="' . $ziel . '"><input type="hidden" name="action" value="ekg_losungen"><input type="hidden" name="tun" value="mail">';
		wp_nonce_field( 'ekg_losungen' );
		printf( '<p><label for="ekg-losungen-mail">Mailadresse, falls ein Jahrgang fehlt</label><br><input type="email" class="regular-text" id="ekg-losungen-mail" name="mail" value="%s" placeholder="%s"></p>', esc_attr( (string) get_option( 'ekg_losungen_mail', '' ) ), esc_attr( (string) get_option( 'admin_email' ) ) );
		submit_button( 'Speichern', 'secondary', 'submit', false );
		echo '</form>';
	}
	echo '<h2>Nutzungsbedingungen</h2><p>Die Losungen gehören der Evangelischen Brüder-Unität. Die Nutzung auf einer nicht kommerziellen Website ist kostenlos, wenn ihr die <a href="https://www.losungen.de/digital/nutzungsbedingungen" target="_blank" rel="noopener">Bedingungen</a> einhaltet. Name, Copyright und Links gibt der Block vor. <strong>Einmal nach dem Start bitte den Link zur Website an info@losungen.de schicken.</strong></p></div>';
}

add_action( 'admin_post_ekg_losungen', static function (): void {
	check_admin_referer( 'ekg_losungen' );
	if ( ! ekg_losungen_darf() ) {
		wp_die( 'Keine Berechtigung.' );
	}
	$tun    = sanitize_key( $_POST['tun'] ?? '' );
	$gut    = true;
	$text   = 'Gespeichert.';
	if ( 'mail' === $tun && current_user_can( 'manage_options' ) ) {
		update_option( 'ekg_losungen_mail', sanitize_email( wp_unslash( $_POST['mail'] ?? '' ) ), false );
	} elseif ( 'holen' === $tun ) {
		$teile = array();
		foreach ( ekg_losungen_fehlend() as $jahr ) {
			$e       = ekg_losungen_holen( $jahr );
			$gut     = $gut && ! is_wp_error( $e );
			$teile[] = is_wp_error( $e ) ? $e->get_error_message() . ' Bitte die Datei von Hand hochladen.' : 'Jahrgang ' . $e . ' ist da.';
		}
		$text = implode( ' ', $teile ) ?: 'Es fehlt kein Jahrgang.';
	} elseif ( 'hochladen' === $tun ) {
		$datei = $_FILES['datei'] ?? array();
		$pfad  = is_string( $datei['tmp_name'] ?? null ) && UPLOAD_ERR_OK === ( $datei['error'] ?? 1 ) && is_uploaded_file( $datei['tmp_name'] ) ? $datei['tmp_name'] : '';
		$e     = $pfad ? ekg_losungen_uebernehmen( $pfad ) : new WP_Error( 'ekg_losungen_datei', 'Die Datei kam nicht an. Bitte noch einmal auswählen.' );
		$gut   = ! is_wp_error( $e );
		$text  = $gut ? 'Jahrgang ' . $e . ' ist vollständig und gespeichert.' : $e->get_error_message();
	}
	set_transient( 'ekg_losungen_meldung_' . get_current_user_id(), array( $gut, $text ), 60 );
	wp_safe_redirect( admin_url( 'admin.php?page=ekg-losungen' ) );
	exit;
} );

add_action( 'admin_notices', static function (): void {
	if ( ekg_losungen_darf() && in_array( (int) substr( ekg_heute(), 0, 4 ), ekg_losungen_fehlend(), true ) ) {
		echo '<div class="notice notice-warning"><p><strong>Die Losungen für dieses Jahr fehlen.</strong> Auf der Startseite steht deshalb keine Tageslosung. <a href="' . esc_url( admin_url( 'admin.php?page=ekg-losungen' ) ) . '">Jetzt holen oder hochladen</a></p></div>';
	}
} );

add_filter( 'ekg_abkuerzungen', static function ( array $a ): array {
	if ( ekg_losungen_darf() ) {
		$a['Verwalten'] = array( 'Losungen' => admin_url( 'admin.php?page=ekg-losungen' ) ) + ( $a['Verwalten'] ?? array() );
	}
	return $a;
} );
