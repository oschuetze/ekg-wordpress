<?php
/** Gemeinde > Claude: Anleitung, Prüfung der Verbindung zum Server, eigene Verbindungen. */
defined( 'ABSPATH' ) || exit;

add_action( 'admin_menu', static function (): void {
	add_submenu_page( 'ekg', 'Claude', 'Claude', ekg_abschnitt_recht( 'claude' ), 'ekg-claude', 'ekg_claude_seite_verwaltung' );
}, 13 );

add_filter( 'ekg_abkuerzungen', static function ( array $gruppen ): array {
	if ( ekg_darf_abschnitt( 'claude' ) ) {
		$gruppen['Verwalten']['Mit Claude schreiben'] = admin_url( 'admin.php?page=ekg-claude' );
	}
	return $gruppen;
} );

add_filter( 'ekg_hinweistexte', static fn( array $t ): array => $t + array(
	'claude_getrennt'       => 'Getrennt. Claude hat über diese Verbindung keinen Zugriff mehr.',
	'claude_server'         => 'Eingerichtet. Der Server gibt die Anmeldung von Claude jetzt weiter.',
	'claude_server_schreiben' => 'WordPress darf die Datei .htaccess nicht ändern. Bitte beim Anbieter des Webservers fragen, wie die Kopfzeile „Authorization“ bei PHP ankommt.',
	'claude_server_fehler'  => 'Das hat nicht geholfen, die Datei .htaccess ist wieder wie vorher. Bitte beim Anbieter des Webservers fragen, wie die Kopfzeile „Authorization“ bei PHP ankommt.',
) );

/**
 * Ruft die eigene Schnittstelle von außen auf.
 *
 * @return string ok, kopfzeile (der Server verschluckt die Anmeldung), adressen (Beschreibung nicht erreichbar) oder ein Fehlertext
 */
function ekg_claude_server_pruefen(): string {
	$antwort = wp_remote_post( ekg_claude_adresse(), array( 'timeout' => 8, 'redirection' => 0, 'headers' => array( 'Authorization' => 'Bearer pruefung', 'Content-Type' => 'application/json' ), 'body' => '{}' ) );
	if ( is_wp_error( $antwort ) ) {
		return 'Die Website erreicht sich selbst nicht: ' . $antwort->get_error_message();
	}
	$code = (int) wp_remote_retrieve_response_code( $antwort );
	if ( 401 !== $code ) {
		return 'Die Schnittstelle antwortet mit Fehler ' . $code . '. Vielleicht sperrt ein Sicherheits-Plugin die REST-Schnittstelle.';
	}
	if ( ! str_contains( (string) wp_remote_retrieve_header( $antwort, 'www-authenticate' ), 'invalid_token' ) ) {
		return 'kopfzeile';
	}
	$daten = json_decode( wp_remote_retrieve_body( wp_remote_get( home_url( '/.well-known/oauth-authorization-server' ), array( 'timeout' => 8, 'redirection' => 0 ) ) ), true );
	return home_url() === ( $daten['issuer'] ?? '' ) ? 'ok' : 'adressen';
}

function ekg_claude_server_hinweis(): string {
	$stand = ekg_claude_server_pruefen();
	if ( 'ok' === $stand ) {
		return '<div class="notice notice-success inline"><p>Die Website ist bereit für Claude.</p></div>';
	}
	$knopf = '';
	if ( 'kopfzeile' === $stand ) {
		$text = 'Der Webserver gibt die Anmeldung von Claude nicht an WordPress weiter. So kann sich Claude nicht verbinden.';
		if ( current_user_can( 'manage_options' ) && ! is_multisite() ) {
			$knopf = '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="ekg_claude_server">' . wp_nonce_field( 'ekg_claude_server', '_wpnonce', true, false ) . '<p>Meist hilft ein Eintrag in der Datei .htaccess. Der Knopf ergänzt ihn, prüft noch einmal und nimmt ihn zurück, wenn er nichts bewirkt.</p><p><button class="button">Eintrag ergänzen</button></p></form>';
		} else {
			$text .= ' Bitte der Administration Bescheid geben.';
		}
	} else {
		$text = 'adressen' === $stand ? 'Die Adresse ' . home_url( '/.well-known/oauth-authorization-server' ) . ' ist nicht erreichbar. Claude braucht sie zum Anmelden.' : $stand;
	}
	return '<div class="notice notice-error inline"><p>' . esc_html( $text ) . '</p>' . $knopf . '</div>';
}

function ekg_claude_seite_verwaltung(): void {
	echo '<div class="wrap" style="max-width:56rem"><h1>Mit Claude schreiben</h1>';
	ekg_admin_hinweis();
	echo '<p>Claude ist ein KI-Assistent. Verbunden mit der Website hilft er Ihnen im Gespräch, Nachrichten, Termine, Seiten und Startseiten-Boxen zu verfassen und zu überarbeiten. Auch die Einleitung eines Gemeindebriefs kann er verbessern. Er kennt dabei die ganze veröffentlichte Website. Was er einreicht, wartet unter <a href="' . esc_url( ekg_freigabe_url() ) . '">Zur Freigabe</a>, auch wenn Sie selbst veröffentlichen dürfen.</p>';
	echo ekg_claude_server_hinweis(); // phpcs:ignore WordPress.Security.EscapeOutput

	echo '<h2>Einmal verbinden</h2><ol><li>In <a href="https://claude.ai/customize/connectors" target="_blank" rel="noopener">Claude unter „Anpassen“ &gt; „Konnektoren“</a> anmelden und einen eigenen Konnektor hinzufügen. Das geht auch mit einem kostenlosen Konto, dort ist ein eigener Konnektor möglich.</li>'
		. '<li>Als Name zum Beispiel „Website“ eintragen und als Adresse:<br><input type="text" readonly class="large-text code" id="ekg-claude-adresse" aria-label="Adresse für Claude" value="' . esc_attr( ekg_claude_adresse() ) . '" onfocus="this.select()"></li>'
		. '<li>Alles andere so lassen, hinzufügen und auf „Verbinden“ klicken. Die Website fragt dann, ob Claude in Ihrem Namen lesen und vorschlagen darf.</li></ol>';

	echo '<h2>Danach</h2><p>In einem neuen Gespräch einfach schreiben, was Sie brauchen, zum Beispiel:</p><ul style="list-style:disc;padding-left:1.5em"><li>„Schreibe eine Nachricht über unser Gemeindefest. Schau vorher, was dazu schon auf der Website steht.“</li><li>„Überarbeite die Seite Taufe, kürzer und freundlicher. Welche anderen Seiten passen danach nicht mehr dazu?“</li><li>„Welche Seiten sind noch leer? Mach mir für eine davon einen Vorschlag.“</li><li>„Bei welchen Bildern fehlt das Copyright?“</li><li>„Lege den Ausflug als Termin an, verknüpfe ihn mit der Anmeldevorlage für Ausflüge und bereite eine Push-Nachricht vor.“</li></ul>'
		. '<p>Claude zeigt den Text und reicht ihn auf Ihren Wunsch ein, auf Wunsch samt Angaben wie Kategorie, Bereich, „Sichtbar bis“ oder Wiederholung eines Termins. Er kann auch Angaben an Bildern ändern, etwa Copyright und Alternativtext, Vorlagen für Anmeldungen entwerfen und mit Terminen verknüpfen und Push-Nachrichten und Social-Media-Texte vorbereiten. Freischalten, senden und teilen müssen Sie selbst. Neue Bilder laden Sie im Editor hoch. Bitte jeden Text vor der Freigabe lesen, Claude kann sich irren.</p>';

	echo '<h2>Datenschutz</h2><p>Was Sie Claude schreiben und was Claude auf der Website liest, wird an den Anbieter Anthropic übertragen. Lesen kann Claude Veröffentlichtes und Ihre eigenen Entwürfe, dazu Angaben zu den Bildern und bei Anmeldungen die Anzahl. Er sieht nicht, wer sich angemeldet hat, und keine Newsletter-Adressen, Kontakte, Konten oder Inhalte mit Passwort. Bitte im Gespräch keine vertraulichen Angaben über Personen machen und in Claude unter Einstellungen &gt; Datenschutz abschalten, dass Gespräche zum Training verwendet werden.</p>';

	$alle     = current_user_can( 'manage_options' );
	$personen = $alle ? get_users( array( 'fields' => 'ID', 'capability' => 'edit_posts' ) ) : array( get_current_user_id() );
	echo '<h2>Verbindungen</h2>';
	$zeilen = '';
	foreach ( $personen as $person ) {
		foreach ( ekg_claude_verbindungen( (int) $person ) as $kennung => $v ) {
			$zeilen .= '<tr><td>' . esc_html( get_userdata( (int) $person )->display_name ) . '</td><td>' . esc_html( ekg_zeitpunkt( (int) $v['seit'] ) ) . '</td><td>' . esc_html( ekg_zeitpunkt( (int) $v['zuletzt'] ) ) . '</td><td><form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="ekg_claude_trennen"><input type="hidden" name="person" value="' . (int) $person . '"><input type="hidden" name="kennung" value="' . esc_attr( $kennung ) . '">' . wp_nonce_field( 'ekg_claude_trennen', '_wpnonce', true, false ) . '<button class="button">Trennen</button></form></td></tr>';
		}
	}
	echo $zeilen ? '<table class="widefat striped"><thead><tr><th scope="col">Person</th><th scope="col">Verbunden seit</th><th scope="col">Zuletzt angemeldet</th><th scope="col"><span class="screen-reader-text">Trennen</span></th></tr></thead><tbody>' . $zeilen . '</tbody></table><p class="description">Ein neues Passwort trennt alle Verbindungen der Person. Nach 90 Tagen ohne Nutzung enden sie von selbst.</p>' : '<p>Zurzeit ist nichts verbunden.</p>'; // phpcs:ignore WordPress.Security.EscapeOutput
	echo '</div>';
}

add_action( 'admin_post_ekg_claude_trennen', static function (): void {
	check_admin_referer( 'ekg_claude_trennen' );
	$person  = (int) ( $_POST['person'] ?? 0 );
	$kennung = is_string( $_POST['kennung'] ?? null ) ? $_POST['kennung'] : '';
	if ( ! preg_match( '/^[0-9a-f]{16}$/', $kennung ) || ( get_current_user_id() !== $person && ! current_user_can( 'manage_options' ) ) ) {
		wp_die( 'Keine Berechtigung.' );
	}
	ekg_claude_trennen( $person, $kennung );
	ekg_zurueck( 'ekg-claude', 'claude_getrennt' );
} );

/** Ergänzt .htaccess und stellt sie wieder her, wenn der Eintrag nichts bewirkt oder die Website danach nicht mehr antwortet. */
add_action( 'admin_post_ekg_claude_server', static function (): void {
	check_admin_referer( 'ekg_claude_server' );
	if ( ! current_user_can( 'manage_options' ) || is_multisite() ) {
		wp_die( 'Keine Berechtigung.' );
	}
	require_once ABSPATH . 'wp-admin/includes/misc.php';
	$datei  = get_home_path() . '.htaccess';
	$vorher = is_readable( $datei ) ? file_get_contents( $datei ) : null;
	$gut    = null;
	if ( is_string( $vorher ) && insert_with_markers( $datei, 'EKG Claude', array( '<IfModule mod_setenvif.c>', 'SetEnvIf Authorization "(.*)" HTTP_AUTHORIZATION=$1', '</IfModule>' ) ) ) {
		$gut = 'ok' === ekg_claude_server_pruefen() && 200 === (int) wp_remote_retrieve_response_code( wp_remote_get( home_url( '/' ), array( 'timeout' => 15 ) ) );
		if ( ! $gut ) {
			file_put_contents( $datei, $vorher, LOCK_EX );
		}
	}
	ekg_zurueck( 'ekg-claude', null === $gut ? 'claude_server_schreiben' : ( $gut ? 'claude_server' : 'claude_server_fehler' ) );
} );
