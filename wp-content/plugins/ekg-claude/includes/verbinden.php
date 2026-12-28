<?php
/**
 * Anmeldung von Claude an der Website (OAuth 2.1 mit PKCE), wie Claude sie für eigene Konnektoren verlangt:
 * https://claude.com/docs/connectors/building/authentication
 *
 * Es gibt genau eine Gegenstelle: Der Code geht nur an die festen Rückadressen von Claude. Deshalb braucht die Website keine Liste
 * angemeldeter Programme, die Registrierung antwortet jedem gleich und speichert nichts.
 */
defined( 'ABSPATH' ) || exit;

const EKG_CLAUDE_RUECKADRESSEN = array( 'https://claude.ai/api/mcp/auth_callback', 'https://claude.com/api/mcp/auth_callback' );

/** Die Adresse, die in Claude eingetragen wird. */
function ekg_claude_adresse(): string {
	return rest_url( 'ekg-claude/v1/mcp' );
}

function ekg_claude_beschreibung_dienst(): array {
	return array(
		'resource'                 => ekg_claude_adresse(),
		'authorization_servers'    => array( home_url() ),
		'bearer_methods_supported' => array( 'header' ),
		'resource_name'            => html_entity_decode( get_bloginfo( 'name' ), ENT_QUOTES, 'UTF-8' ),
	);
}

function ekg_claude_beschreibung_anmeldung(): array {
	return array(
		'issuer'                                => home_url(),
		'authorization_endpoint'                => home_url( '/claude-verbinden' ),
		'token_endpoint'                        => rest_url( 'ekg-claude/v1/schluessel' ),
		'registration_endpoint'                 => rest_url( 'ekg-claude/v1/registrieren' ),
		'response_types_supported'              => array( 'code' ),
		'grant_types_supported'                 => array( 'authorization_code', 'refresh_token' ),
		'code_challenge_methods_supported'      => array( 'S256' ),
		'token_endpoint_auth_methods_supported' => array( 'none' ),
		'client_id_metadata_document_supported' => true,
		'authorization_response_iss_parameter_supported' => true,
	);
}

/** Claude meldet sich mit dem Namen aus der Registrierung oder mit der Adresse seiner eigenen Beschreibung. */
function ekg_claude_programm_gueltig( string $programm ): bool {
	return 'claude' === $programm || (bool) preg_match( '~^https://claude\.(ai|com)/[\w./-]+$~', $programm );
}

function ekg_claude_dienst_gueltig( string $dienst ): bool {
	return '' === $dienst || untrailingslashit( strtolower( $dienst ) ) === untrailingslashit( strtolower( ekg_claude_adresse() ) );
}

/* ---------- Feste Adressen: Beschreibungen und die Seite zum Verbinden ---------- */

add_action( 'init', static function (): void {
	$pfad   = (string) wp_parse_url( (string) ( $_SERVER['REQUEST_URI'] ?? '' ), PHP_URL_PATH );
	$wurzel = untrailingslashit( (string) wp_parse_url( home_url(), PHP_URL_PATH ) );
	if ( str_starts_with( $pfad, '/.well-known/oauth-protected-resource' ) ) {
		$daten = ekg_claude_beschreibung_dienst();
	} elseif ( str_starts_with( $pfad, '/.well-known/oauth-authorization-server' ) ) {
		$daten = ekg_claude_beschreibung_anmeldung();
	} elseif ( untrailingslashit( $pfad ) === $wurzel . '/claude-verbinden' ) {
		ekg_claude_seite_verbinden();
		exit;
	} else {
		return;
	}
	header( 'Access-Control-Allow-Origin: *' );
	header( 'Cache-Control: max-age=300' );
	wp_send_json( $daten );
}, 99 );

/** Schlichte Seite ohne Theme, damit neben der Zustimmung nichts anderes steht. */
function ekg_claude_seite( string $titel, string $inhalt, int $status = 200 ): void {
	status_header( $status );
	nocache_headers();
	header( 'Content-Type: text/html; charset=utf-8' );
	header( 'X-Frame-Options: DENY' );
	header( "Content-Security-Policy: default-src 'none'; style-src 'unsafe-inline'; frame-ancestors 'none'; base-uri 'none'" );
	header( 'Referrer-Policy: same-origin' );
	echo '<!doctype html><html lang="de"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="robots" content="noindex"><title>' . esc_html( $titel ) . '</title><style>'
		. 'body{font:17px/1.55 system-ui,sans-serif;background:#f3f1f5;color:#241c2b;margin:0;padding:1.5rem}main{max-width:36rem;margin:4vh auto;background:#fff;padding:1.75rem 2rem 2rem;border-radius:10px;box-shadow:0 1px 4px #0002}h1{font-size:1.5rem;line-height:1.25;margin:0 0 .75rem}h2{font-size:1.05rem;margin:1.4rem 0 .3rem}ul{margin:.3rem 0;padding-left:1.2rem}.klein{font-size:.92rem;color:#54495e}'
		. 'button{font:inherit;font-weight:600;padding:.7rem 1.2rem;border-radius:6px;border:2px solid #5b2a7a;cursor:pointer;margin:0 .6rem .6rem 0;background:#fff;color:#5b2a7a}button.ja{background:#5b2a7a;color:#fff}button:focus-visible,a:focus-visible{outline:3px solid #b36a00;outline-offset:2px}a{color:#5b2a7a}form{margin-top:1.5rem}</style></head><body><main><h1>'
		. esc_html( $titel ) . '</h1>' . $inhalt . '</main></body></html>'; // phpcs:ignore WordPress.Security.EscapeOutput
}

function ekg_claude_seite_verbinden(): void {
	$feld      = static fn( string $k ): string => is_string( $_GET[ $k ] ?? null ) ? wp_unslash( $_GET[ $k ] ) : '';
	$rueck     = $feld( 'redirect_uri' );
	$pruefwert = $feld( 'code_challenge' );
	// Solange die Rückadresse nicht stimmt, wird niemand weitergeleitet.
	if ( ! in_array( $rueck, EKG_CLAUDE_RUECKADRESSEN, true ) || ! ekg_claude_programm_gueltig( $feld( 'client_id' ) ) ) {
		ekg_claude_seite( 'Diese Anfrage kommt nicht von Claude', '<p>Zum Verbinden bitte in Claude unter „Anpassen“ und „Konnektoren“ beginnen. Die Anleitung steht in der Verwaltung unter Gemeinde &gt; Claude.</p>', 400 );
		return;
	}
	$zurueck = static function ( array $angaben ) use ( $rueck, $feld ): void {
		nocache_headers();
		wp_redirect( $rueck . '?' . http_build_query( array_filter( $angaben + array( 'state' => $feld( 'state' ), 'iss' => home_url() ), 'strlen' ) ), 302, 'EKG Claude' ); // phpcs:ignore WordPress.Security.SafeRedirect -- feste Adressen, oben geprüft
	};
	if ( 'code' !== $feld( 'response_type' ) || 'S256' !== $feld( 'code_challenge_method' ) || ! preg_match( '/^[A-Za-z0-9_-]{43}$/', $pruefwert ) ) {
		$zurueck( array( 'error' => 'invalid_request' ) );
		return;
	}
	if ( ! ekg_claude_dienst_gueltig( $feld( 'resource' ) ) ) {
		$zurueck( array( 'error' => 'invalid_target' ) );
		return;
	}
	$hier = home_url( '/claude-verbinden' ) . '?' . http_build_query( array_map( $feld, array_combine( $k = array( 'response_type', 'client_id', 'redirect_uri', 'code_challenge', 'code_challenge_method', 'state', 'resource' ), $k ) ) );
	if ( ! is_user_logged_in() ) {
		nocache_headers();
		wp_safe_redirect( wp_login_url( $hier ) );
		return;
	}
	$ich  = wp_get_current_user();
	$name = esc_html( $ich->display_name );
	if ( ! ekg_claude_darf( $ich->ID ) ) {
		ekg_claude_seite( 'Für dieses Konto nicht freigeschaltet', '<p>Sie sind angemeldet als <strong>' . $name . '</strong>. Dieses Konto darf Claude nicht verbinden. Das kann die Administration unter Gemeinde &gt; Rollen &amp; Rechte ändern.</p><p><a href="' . esc_url( wp_logout_url( $hier ) ) . '">Mit einem anderen Konto anmelden</a></p>', 403 );
		return;
	}
	if ( 'POST' === ( $_SERVER['REQUEST_METHOD'] ?? '' ) ) {
		if ( ! wp_verify_nonce( $_POST['_wpnonce'] ?? '', 'ekg_claude_verbinden' ) ) {
			ekg_claude_seite( 'Bitte noch einmal beginnen', '<p>Die Seite war zu lange offen. Bitte in Claude noch einmal auf „Verbinden“ klicken.</p>', 403 );
			return;
		}
		if ( 'ja' !== ( $_POST['antwort'] ?? '' ) ) {
			$zurueck( array( 'error' => 'access_denied' ) );
			return;
		}
		$code = bin2hex( random_bytes( 32 ) );
		set_transient( 'ekg_claude_code_' . hash( 'sha256', $code ), array( 'person' => $ich->ID, 'programm' => $feld( 'client_id' ), 'rueck' => $rueck, 'pruefwert' => $pruefwert ), 5 * MINUTE_IN_SECONDS );
		$zurueck( array( 'code' => $code ) );
		return;
	}
	ekg_claude_seite(
		'Claude mit der Website verbinden?',
		'<p>Sie sind angemeldet als <strong>' . $name . '</strong> bei „' . esc_html( get_bloginfo( 'name' ) ) . '“. Nach dem Verbinden geht es zurück zu <strong>' . esc_html( (string) wp_parse_url( $rueck, PHP_URL_HOST ) ) . '</strong>.</p>'
		. '<h2>Claude darf dann in Ihrem Namen</h2><ul><li>veröffentlichte Seiten, Nachrichten, Termine und Gemeindebriefe lesen, dazu Ihre eigenen Entwürfe,</li><li>Änderungen und neue Inhalte vorschlagen. Sie warten unter „Zur Freigabe“.</li></ul>'
		. '<h2>Claude darf nicht</h2><ul><li>etwas veröffentlichen, freigeben oder löschen,</li><li>Anmeldungen, Newsletter-Adressen, Kontakte, Benutzerkonten, Einstellungen oder passwortgeschützte Inhalte sehen.</li></ul>'
		. '<p class="klein">Was Claude liest, wird an den Anbieter Anthropic übertragen. Trennen können Sie die Verbindung jederzeit unter Gemeinde &gt; Claude.</p>'
		. '<form method="post" action="' . esc_url( $hier ) . '">' . wp_nonce_field( 'ekg_claude_verbinden', '_wpnonce', false, false ) . '<button class="ja" name="antwort" value="ja">Verbinden</button><button name="antwort" value="nein">Abbrechen</button></form>'
	);
}

/* ---------- Registrierung und Schlüssel ---------- */

function ekg_claude_oauth_fehler( string $fehler, string $text, int $status = 400 ): WP_REST_Response {
	return new WP_REST_Response( array( 'error' => $fehler, 'error_description' => $text ), $status, array( 'Cache-Control' => 'no-store' ) );
}

function ekg_claude_registrieren( WP_REST_Request $r ): WP_REST_Response {
	$adressen = $r->get_json_params()['redirect_uris'] ?? null;
	if ( ! is_array( $adressen ) || ! $adressen || array_filter( $adressen, static fn( $a ): bool => ! in_array( $a, EKG_CLAUDE_RUECKADRESSEN, true ) ) ) {
		return ekg_claude_oauth_fehler( 'invalid_redirect_uri', 'Only the hosted Claude apps can connect to this website.' );
	}
	return new WP_REST_Response( array(
		'client_id'                  => 'claude',
		'client_name'                => 'Claude',
		'redirect_uris'              => array_values( $adressen ),
		'grant_types'                => array( 'authorization_code', 'refresh_token' ),
		'response_types'             => array( 'code' ),
		'token_endpoint_auth_method' => 'none',
	), 201, array( 'Cache-Control' => 'no-store' ) );
}

function ekg_claude_schluessel( WP_REST_Request $r ): WP_REST_Response {
	$p    = $r->get_body_params();
	$feld = static fn( string $k ): string => is_string( $p[ $k ] ?? null ) ? $p[ $k ] : '';
	if ( ! ekg_claude_programm_gueltig( $feld( 'client_id' ) ) ) {
		return ekg_claude_oauth_fehler( 'invalid_client', 'Unknown client.', 401 );
	}
	if ( ! ekg_claude_dienst_gueltig( $feld( 'resource' ) ) ) {
		return ekg_claude_oauth_fehler( 'invalid_target', 'Unknown resource.' );
	}
	$neu = null;
	if ( 'authorization_code' === $feld( 'grant_type' ) ) {
		$ablage = 'ekg_claude_code_' . hash( 'sha256', $feld( 'code' ) );
		$c      = get_transient( $ablage );
		// Nur wer den Code löscht, darf ihn einlösen. So gilt er auch bei zwei gleichzeitigen Aufrufen einmal.
		if ( is_array( $c ) && delete_transient( $ablage ) && $c['programm'] === $feld( 'client_id' ) && $c['rueck'] === $feld( 'redirect_uri' )
			&& hash_equals( $c['pruefwert'], rtrim( strtr( base64_encode( hash( 'sha256', $feld( 'code_verifier' ), true ) ), '+/', '-_' ), '=' ) ) && ekg_claude_darf( $c['person'] ) ) {
			$neu = ekg_claude_verbindung_anlegen( $c['person'] );
		}
	} elseif ( 'refresh_token' === $feld( 'grant_type' ) ) {
		$neu = ekg_claude_erneuern( $feld( 'refresh_token' ) );
	} else {
		return ekg_claude_oauth_fehler( 'unsupported_grant_type', 'Use authorization_code or refresh_token.' );
	}
	return $neu ? new WP_REST_Response( $neu, 200, array( 'Cache-Control' => 'no-store' ) ) : ekg_claude_oauth_fehler( 'invalid_grant', 'The code or token is invalid, expired or already used.' );
}

add_action( 'rest_api_init', static function (): void {
	register_rest_route( 'ekg-claude/v1', '/registrieren', array( 'methods' => 'POST', 'permission_callback' => '__return_true', 'callback' => 'ekg_claude_registrieren', 'show_in_index' => false ) );
	register_rest_route( 'ekg-claude/v1', '/schluessel', array( 'methods' => 'POST', 'permission_callback' => '__return_true', 'callback' => 'ekg_claude_schluessel', 'show_in_index' => false ) );
	register_rest_route( 'ekg-claude/v1', '/dienst', array( 'methods' => 'GET', 'permission_callback' => '__return_true', 'callback' => 'ekg_claude_beschreibung_dienst', 'show_in_index' => false ) );
} );
