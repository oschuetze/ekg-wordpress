<?php
/**
 * Zentraler KI-Zugang für alle Plugins, zurzeit Cloudflare Workers AI. Ein anderer Anbieter müsste nur hier ausgetauscht werden.
 *
 * Aufrufe dauern bis zu einer Minute. Deshalb nur im Hintergrund (WP-Cron) benutzen, nie beim Aufruf einer Seite.
 * Ausnahme: Hilfen im Editor, bei denen jemand auf einen Knopf drückt und auf die Antwort wartet (ki-wordpress.php).
 */
defined( 'ABSPATH' ) || exit;

const EKG_KI_TEXT   = '@cf/google/gemma-4-26b-a4b-it';                 // schreibt das beste Deutsch
const EKG_KI_ORDNEN = '@cf/mistralai/mistral-small-3.1-24b-instruct';   // findet Gliederungen zuverlässiger
const EKG_KI_BILD   = '@cf/black-forest-labs/flux-2-klein-4b';

function ekg_ki_optionen(): array {
	return (array) get_option( 'ekg_ki', array() ) + array( 'konto' => '', 'token' => '', 'warnen' => true, 'schwelle' => 80 );
}

/** Ist ein Zugang eingetragen? Ob er stimmt, zeigt erst der Test. */
function ekg_ki_bereit(): bool {
	$o = ekg_ki_optionen();
	return $o['konto'] && EKG_Krypt::entschluesseln( (string) $o['token'] );
}

/**
 * Fehlerarten: ekg_ki_zugang (Konto oder Token falsch), ekg_ki_kontingent (für heute verbraucht), ekg_ki_netz, ekg_ki_antwort.
 *
 * @return array|WP_Error Inhalt von „result“
 */
function ekg_ki_senden( string $modell, string $inhalt, string $art, int $zeit = 45 ) {
	$o     = ekg_ki_optionen();
	$token = EKG_Krypt::entschluesseln( (string) $o['token'] );
	if ( ! $o['konto'] || ! $token ) {
		return new WP_Error( 'ekg_ki_zugang', 'Es ist noch kein KI-Zugang eingetragen (Gemeinde > KI-Zugang).' );
	}
	$a = wp_remote_post( 'https://api.cloudflare.com/client/v4/accounts/' . rawurlencode( $o['konto'] ) . '/ai/run/' . $modell, array(
		'timeout'     => $zeit,
		'redirection' => 0,
		'headers'     => array( 'Authorization' => 'Bearer ' . $token, 'Content-Type' => $art ),
		'body'        => $inhalt,
	) );
	if ( is_wp_error( $a ) ) {
		return new WP_Error( 'ekg_ki_netz', 'Die KI hat nicht rechtzeitig geantwortet oder ist nicht erreichbar (' . $a->get_error_message() . ').' );
	}
	$code = (int) wp_remote_retrieve_response_code( $a );
	$d    = json_decode( wp_remote_retrieve_body( $a ), true );
	if ( 200 === $code && isset( $d['result'] ) && is_array( $d['result'] ) ) {
		return $d['result'];
	}
	$grund  = mb_substr( wp_strip_all_tags( (string) ( $d['errors'][0]['message'] ?? '' ) ), 0, 200 );
	$zusatz = $grund ? ' Meldung: ' . $grund : '';
	if ( 4006 === (int) ( $d['errors'][0]['code'] ?? 0 ) || str_contains( $grund, 'daily free allocation' ) ) {
		ekg_ki_leer_merken();
		return new WP_Error( 'ekg_ki_kontingent', 'Das kostenlose Tageskontingent der KI ist für heute verbraucht. Ab 1 oder 2 Uhr nachts geht es weiter.' );
	}
	if ( in_array( $code, array( 401, 403 ), true ) ) {
		return new WP_Error( 'ekg_ki_zugang', 'Cloudflare lehnt den Zugang ab. Bitte Konto-ID und Token unter Gemeinde > KI-Zugang prüfen.' . $zusatz );
	}
	return new WP_Error( 'ekg_ki_antwort', 'Die KI antwortet mit Fehler ' . $code . '.' . $zusatz );
}

/** @return string|WP_Error */
function ekg_ki_text( string $vorgabe, string $text, string $modell = EKG_KI_TEXT, float $freiheit = 0.3, int $zeit = 45 ) {
	$anfrage = array(
		'messages'    => array( array( 'role' => 'system', 'content' => $vorgabe ), array( 'role' => 'user', 'content' => $text ) ),
		'max_tokens'  => 3000,
		'temperature' => $freiheit,
	);
	if ( str_contains( $modell, 'gemma' ) ) {
		$anfrage['chat_template_kwargs'] = array( 'enable_thinking' => false );   // sonst dauert es Minuten statt Sekunden
	}
	$r = ekg_ki_senden( $modell, (string) wp_json_encode( $anfrage, JSON_INVALID_UTF8_SUBSTITUTE ), 'application/json', $zeit );
	if ( is_wp_error( $r ) ) {
		return $r;
	}
	ekg_ki_text_zaehlen( $modell, $r, $vorgabe . $text );
	$t = $r['response'] ?? $r['choices'][0]['message']['content'] ?? '';
	$t = is_array( $t ) ? (string) wp_json_encode( $t ) : trim( (string) $t );
	return '' !== $t ? $t : new WP_Error( 'ekg_ki_antwort', 'Die KI hat eine leere Antwort geschickt.' );
}

/** Wie ekg_ki_text(), die Vorgabe muss JSON verlangen. @return array|WP_Error */
function ekg_ki_json( string $vorgabe, string $text, string $modell = EKG_KI_TEXT, float $freiheit = 0.3 ) {
	$t = ekg_ki_text( $vorgabe, $text, $modell, $freiheit );
	if ( is_wp_error( $t ) ) {
		return $t;
	}
	$d = preg_match( '/\{.*\}/s', $t, $m ) ? json_decode( $m[0], true ) : null;   // oft steht ```json davor
	return is_array( $d ) ? $d : new WP_Error( 'ekg_ki_antwort', 'Die KI hat unverständlich geantwortet.' );
}

/** @return string|WP_Error Bilddaten (JPEG oder PNG) */
function ekg_ki_bild( string $beschreibung, int $breite, int $hoehe ) {
	$grenze = 'ekg' . wp_generate_password( 24, false );
	$teile  = '';
	foreach ( array( 'prompt' => $beschreibung, 'width' => $breite, 'height' => $hoehe ) as $name => $wert ) {
		$teile .= '--' . $grenze . "\r\nContent-Disposition: form-data; name=\"" . $name . "\"\r\n\r\n" . $wert . "\r\n";
	}
	$r = ekg_ki_senden( EKG_KI_BILD, $teile . '--' . $grenze . "--\r\n", 'multipart/form-data; boundary=' . $grenze );
	if ( is_wp_error( $r ) ) {
		return $r;
	}
	ekg_ki_zaehlen( EKG_KI_PREIS_BILD * ceil( $breite * $hoehe / 1048576 ) );
	$bild = base64_decode( (string) ( $r['image'] ?? '' ), true );
	return $bild && ( str_starts_with( $bild, "\xFF\xD8\xFF" ) || str_starts_with( $bild, "\x89PNG" ) ) ? $bild : new WP_Error( 'ekg_ki_antwort', 'Die KI hat kein Bild geliefert.' );
}

/* ---------- Gemeinde > KI-Zugang, nur für Administratoren ---------- */

add_action( 'admin_menu', static function (): void {
	add_submenu_page( 'ekg', 'KI-Zugang', 'KI-Zugang', 'manage_options', 'ekg-ki', 'ekg_seite_ki' );
}, 18 );

add_filter( 'ekg_hinweistexte', static fn( array $t ): array => $t + array(
	'ki_ok'     => 'Gespeichert. Der KI-Zugang funktioniert.',
	'ki_fehler' => 'Gespeichert, aber der KI-Zugang funktioniert noch nicht. Der Grund steht unten.',
) );

function ekg_seite_ki(): void {
	$o = ekg_ki_optionen();
	echo '<div class="wrap"><h1>KI-Zugang</h1>';
	ekg_admin_hinweis();
	$grund = get_transient( 'ekg_ki_test' );
	if ( $grund ) {
		echo '<div class="notice notice-error inline"><p>' . esc_html( $grund ) . '</p></div>';
	}
	echo '<p style="max-width:46rem">Mit diesem Zugang lässt die Website Texte zusammenfassen und Bilder erzeugen, zurzeit für die Zusammenfassungen der Predigten (Gemeinde &gt; YouTube) und für Social Media (Texte je Kanal und Wochenvorschlag). Ist das WordPress-Plugin „AI“ eingeschaltet, schlägt sie damit auch im Editor Titel, Auszug und Zusammenfassung vor (Einstellungen &gt; AI). Benutzt wird „Workers AI“ von Cloudflare. Das kostenlose Tageskontingent reicht für mehrere Predigten am Tag. Ist es verbraucht, macht die Website am nächsten Tag weiter. Kosten entstehen nur, wenn Sie bei Cloudflare selbst einen kostenpflichtigen Tarif wählen.</p>';
	ekg_ki_verbrauch_anzeigen();
	echo '<h2>Zugang und Warnung</h2><ol style="max-width:46rem"><li>Bei <a href="https://dash.cloudflare.com/" target="_blank" rel="noopener">dash.cloudflare.com</a> anmelden und links <strong>Workers AI</strong> öffnen.</li><li><strong>Use REST API</strong> wählen, dort ein Token für Workers AI anlegen. Damit die Website auch den genauen Verbrauch lesen kann, beim Token zusätzlich <strong>Account</strong>, <strong>Account Analytics</strong>, <strong>Read</strong> wählen.</li><li>Konto-ID („Account ID“) und Token hier eintragen.</li></ol>';
	echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="ekg_ki">';
	wp_nonce_field( 'ekg_ki' );
	echo '<table class="form-table"><tr><th><label for="ki-konto">Konto-ID</label></th><td><input type="text" class="regular-text" id="ki-konto" name="konto" value="' . esc_attr( $o['konto'] ) . '" autocomplete="off"><p class="description">32 Zeichen aus Ziffern und den Buchstaben a bis f.</p></td></tr>';
	echo '<tr><th><label for="ki-token">Token</label></th><td><input type="password" class="regular-text" id="ki-token" name="token" value="" autocomplete="new-password" placeholder="' . ( $o['token'] ? 'gespeichert, zum Ändern neu eintragen' : '' ) . '"><p class="description">Wird verschlüsselt gespeichert und hier nie angezeigt.</p>' . ( $o['token'] ? '<label><input type="checkbox" name="token_weg" value="1"> Token löschen</label>' : '' ) . '</td></tr>';
	echo '<tr><th>Warnung</th><td><label><input type="checkbox" name="warnen" value="1"' . checked( $o['warnen'], true, false ) . '> Mail an alle Administratoren, wenn das Tageskontingent knapp wird</label><p><label for="ki-schwelle">Ab</label> <input type="number" class="small-text" id="ki-schwelle" name="schwelle" min="10" max="95" value="' . (int) $o['schwelle'] . '"> % Verbrauch</p><p class="description">Höchstens eine Mail am Tag, dazu eine, wenn nichts mehr übrig ist.</p></td></tr></table>';
	submit_button( 'Speichern und testen' );
	echo '</form></div>';
}

add_action( 'admin_post_ekg_ki', static function (): void {
	check_admin_referer( 'ekg_ki' );
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( 'Keine Berechtigung.' );
	}
	$p     = wp_unslash( $_POST );
	$o     = ekg_ki_optionen();
	$token = trim( sanitize_text_field( $p['token'] ?? '' ) );
	$konto = strtolower( trim( sanitize_text_field( $p['konto'] ?? '' ) ) );
	$vorher        = $o['konto'];
	$o['warnen']   = ! empty( $p['warnen'] );
	$o['schwelle'] = min( 95, max( 10, absint( $p['schwelle'] ?? 80 ) ) );
	$o['konto'] = preg_match( '/^[a-f0-9]{32}$/', $konto ) ? $konto : '';
	if ( $token ) {
		$o['token'] = EKG_Krypt::verschluesseln( $token );
	} elseif ( ! empty( $p['token_weg'] ) ) {
		$o['token'] = '';
	}
	update_option( 'ekg_ki', $o, false );
	delete_transient( 'ekg_ki_test' );
	if ( $vorher !== $o['konto'] ) {
		delete_option( 'ekg_ki_verbrauch' );   // gehört zum alten Konto
	} else {
		update_option( 'ekg_ki_verbrauch', array( 'cf_versuch' => 0 ) + ekg_ki_verbrauch(), false );   // gleich neu abrufen
	}
	if ( $konto && ! $o['konto'] ) {
		set_transient( 'ekg_ki_test', 'Die Konto-ID hat nicht 32 Zeichen aus Ziffern und den Buchstaben a bis f.', MINUTE_IN_SECONDS );
		ekg_zurueck( 'ekg-ki', 'ki_fehler' );
	}
	if ( ! ekg_ki_bereit() ) {
		ekg_zurueck( 'ekg-ki' );
	}
	$test = ekg_ki_text( 'Antworte nur mit dem Wort: Ja', 'Bist du da?', EKG_KI_ORDNEN, 0, 25 );
	if ( is_wp_error( $test ) ) {
		set_transient( 'ekg_ki_test', $test->get_error_message(), MINUTE_IN_SECONDS );
		ekg_zurueck( 'ekg-ki', 'ki_fehler' );
	}
	ekg_zurueck( 'ekg-ki', 'ki_ok' );
} );
