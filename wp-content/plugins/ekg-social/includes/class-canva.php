<?php
defined( 'ABSPATH' ) || exit;

/**
 * Canva Connect API: Bild für einen Kanal in Canva gestalten und fertig zurückholen.
 *
 * Ablauf:
 * 1. „In Canva gestalten“: Zuschnitt (Fokuspunkt) hochladen → Design in Kanalgröße mit diesem Bild anlegen
 *    → Canva-Editor öffnet sich im neuen Tab.
 * 2. In Canva bearbeiten (Text, Vorlagen, KI-Bilder …), dann oben „Zurück zu …“ klicken.
 * 3. Canva leitet auf die Rückkehr-Adresse um; der Editor öffnet sich wieder und holt das Bild:
 *    Export als JPEG → in die Mediathek → als Bild für diesen Kanal gesetzt.
 *
 * Canva-Konten sind pro WordPress-Person verbunden, weil Canva-Bearbeitungslinks nur für die Person
 * gelten, die das Design angelegt hat.
 */
final class EKG_Social_Canva {

	const API        = 'https://api.canva.com/rest/v1';
	const USER_META  = 'ekg_social_canva_token';
	const POST_META  = 'ekg_social_canva';
	const SCOPES     = 'asset:read asset:write design:meta:read design:content:read design:content:write profile:read';
	const KANAL_KURZ = array( 'facebook' => 'f', 'instagram' => 'i', 'google' => 'g' );

	public static function init(): void {
		add_action( 'admin_post_ekg_social_canva_connect', array( __CLASS__, 'connect' ) );
		add_action( 'admin_post_ekg_social_canva_disconnect', array( __CLASS__, 'disconnect' ) );
		add_action( 'rest_api_init', array( __CLASS__, 'routes' ) );
	}

	public static function configured(): bool {
		return '' !== (string) EKG_Social_Settings::get( 'canva_client_id' ) && '' !== (string) EKG_Social_Settings::get( 'canva_client_secret' );
	}

	public static function oauth_url(): string {
		return rest_url( 'ekg-social/v1/canva/oauth' );
	}

	public static function return_url(): string {
		return rest_url( 'ekg-social/v1/canva/rueckkehr' );
	}

	public static function connected( int $user_id = 0 ): bool {
		return '' !== (string) get_user_meta( $user_id ?: get_current_user_id(), self::USER_META, true );
	}

	/** Canva braucht nur, wer Inhalte bearbeitet und Bilder hochlädt. Teilen und Einplanen prüfen ihr eigenes Recht. */
	public static function darf(): bool {
		return current_user_can( 'edit_posts' ) && current_user_can( 'upload_files' );
	}

	public static function connect_url(): string {
		// Nicht wp_nonce_url(): Das maskiert „&“ für HTML, der Editor bekommt die Adresse aber als JSON.
		return add_query_arg( array( 'action' => 'ekg_social_canva_connect', '_wpnonce' => wp_create_nonce( 'ekg_social_canva_connect' ) ), admin_url( 'admin-post.php' ) );
	}

	/* ---------- Verbinden (OAuth mit PKCE) ---------- */

	private static function b64url( string $raw ): string {
		return rtrim( strtr( base64_encode( $raw ), '+/', '-_' ), '=' );
	}

	public static function connect(): void {
		if ( ! self::darf() ) {
			wp_die( 'Keine Berechtigung.' );
		}
		check_admin_referer( 'ekg_social_canva_connect' );
		$verifier = self::b64url( random_bytes( 48 ) ); // 64 Zeichen
		$state    = wp_generate_password( 32, false );
		// Die Rückleitung kommt über die REST-Schnittstelle ohne Anmelde-Cookie. Daher merken wir uns hier,
		// wer verbinden wollte und wohin es danach zurückgeht.
		set_transient(
			'ekg_social_canva_state_' . $state,
			array(
				'user'     => get_current_user_id(),
				'verifier' => $verifier,
				'zurueck'  => wp_get_referer() ?: admin_url(),
			),
			15 * MINUTE_IN_SECONDS
		);
		$url = add_query_arg(
			array(
				'response_type'         => 'code',
				'client_id'             => rawurlencode( EKG_Social_Settings::get( 'canva_client_id' ) ),
				'redirect_uri'          => rawurlencode( self::oauth_url() ),
				'scope'                 => rawurlencode( self::SCOPES ),
				'code_challenge'        => self::b64url( hash( 'sha256', $verifier, true ) ),
				'code_challenge_method' => 'S256',
				'state'                 => $state,
			),
			'https://www.canva.com/api/oauth/authorize'
		);
		wp_redirect( $url );
		exit;
	}

	public static function rest_oauth( WP_REST_Request $r ) {
		$state = sanitize_text_field( (string) $r->get_param( 'state' ) );
		$data  = $state ? get_transient( 'ekg_social_canva_state_' . $state ) : false;
		delete_transient( 'ekg_social_canva_state_' . $state );
		if ( ! $data ) {
			return self::html_redirect( admin_url(), 'Die Canva-Anmeldung ist abgelaufen. Bitte noch einmal verbinden.' );
		}
		if ( $r->get_param( 'error' ) ) {
			return self::html_redirect( $data['zurueck'], 'Canva-Anmeldung abgebrochen.' );
		}
		$token = self::token_request(
			array(
				'grant_type'    => 'authorization_code',
				'code'          => sanitize_text_field( (string) $r->get_param( 'code' ) ),
				'code_verifier' => $data['verifier'],
				'redirect_uri'  => self::oauth_url(),
			)
		);
		if ( is_wp_error( $token ) ) {
			return self::html_redirect( $data['zurueck'], 'Canva: ' . $token->get_error_message() );
		}
		self::store_token( (int) $data['user'], $token );
		return self::html_redirect( $data['zurueck'] );
	}

	/** Weiterleitung per HTML, weil die REST-Antwort sonst als JSON angezeigt würde. */
	public static function html_redirect( string $url, string $meldung = '' ) {
		if ( $meldung ) {
			$url = add_query_arg( 'ekg_canva_meldung', rawurlencode( $meldung ), $url );
		}
		header( 'Content-Type: text/html; charset=utf-8' );
		header( 'Location: ' . wp_sanitize_redirect( $url ), true, 302 );
		echo '<!doctype html><meta charset="utf-8"><title>Weiter …</title><p><a href="' . esc_url( $url ) . '">Weiter</a></p>';
		exit;
	}

	private static function token_request( array $fields ) {
		return EKG_Social_Http::post_form(
			self::API . '/oauth/token',
			$fields,
			array( 'Authorization' => 'Basic ' . base64_encode( EKG_Social_Settings::get( 'canva_client_id' ) . ':' . EKG_Social_Settings::get( 'canva_client_secret' ) ) )
		);
	}

	private static function store_token( int $user_id, array $token ): void {
		update_user_meta(
			$user_id,
			self::USER_META,
			EKG_Social_Crypt::encrypt(
				wp_json_encode(
					array(
						'access'  => $token['access_token'],
						'refresh' => $token['refresh_token'],
						'bis'     => time() + (int) ( $token['expires_in'] ?? 3600 ) - 60,
					)
				)
			)
		);
	}

	public static function disconnect(): void {
		check_admin_referer( 'ekg_social_canva_disconnect' );
		delete_user_meta( get_current_user_id(), self::USER_META );
		wp_safe_redirect( wp_get_referer() ?: admin_url() );
		exit;
	}

	/** Gültiges Zugriffstoken; erneuert es bei Bedarf. Canva-Refresh-Tokens gelten nur einmal. */
	private static function access_token() {
		$user = get_current_user_id();
		$t    = json_decode( EKG_Social_Crypt::decrypt( (string) get_user_meta( $user, self::USER_META, true ) ), true );
		if ( ! $t ) {
			return new WP_Error( 'ekg_social_canva', 'Canva ist nicht verbunden.' );
		}
		if ( $t['bis'] > time() ) {
			return $t['access'];
		}
		$new = self::token_request(
			array(
				'grant_type'    => 'refresh_token',
				'refresh_token' => $t['refresh'],
			)
		);
		if ( is_wp_error( $new ) ) {
			delete_user_meta( $user, self::USER_META );
			return new WP_Error( 'ekg_social_canva', 'Canva-Verbindung abgelaufen, bitte neu verbinden.' );
		}
		self::store_token( $user, $new );
		return $new['access_token'];
	}

	public static function api( string $method, string $path, $body = null, array $extra_headers = array(), bool $raw = false ) {
		$access = self::access_token();
		if ( is_wp_error( $access ) ) {
			return $access;
		}
		$headers = array_merge( array( 'Authorization' => 'Bearer ' . $access ), $extra_headers );
		if ( null !== $body && ! $raw ) {
			$headers['Content-Type'] = 'application/json';
			$body                    = wp_json_encode( $body );
		}
		return EKG_Social_Http::request(
			$method,
			self::API . $path,
			array_filter(
				array(
					'headers' => $headers,
					'body'    => $body,
					'timeout' => 60,
				),
				static fn( $v ) => null !== $v
			)
		);
	}

	/** Wartet auf einen Canva-Auftrag (Upload, Export), höchstens ca. 40 s. */
	private static function poll( string $path ) {
		for ( $i = 0; $i < 20; $i++ ) {
			$res = self::api( 'GET', $path );
			if ( is_wp_error( $res ) ) {
				return $res;
			}
			$status = $res['job']['status'] ?? '';
			if ( 'success' === $status ) {
				return $res['job'];
			}
			if ( 'failed' === $status ) {
				return new WP_Error( 'ekg_social_canva', 'Canva: ' . ( $res['job']['error']['message'] ?? 'Auftrag fehlgeschlagen.' ) );
			}
			sleep( 2 );
		}
		return new WP_Error( 'ekg_social_canva', 'Canva antwortet nicht rechtzeitig. Bitte gleich noch einmal versuchen.' );
	}

	/* ---------- REST: Status, Design anlegen, Bild übernehmen, Rückkehr ---------- */

	public static function routes(): void {
		$can_edit = static fn( WP_REST_Request $r ) => current_user_can( 'edit_post', (int) $r['id'] ) && current_user_can( 'upload_files' );
		$kanal    = array(
			'type'     => 'string',
			'enum'     => array_keys( self::KANAL_KURZ ),
			'required' => true,
		);
		register_rest_route(
			'ekg-social/v1',
			'/canva/(?P<id>\d+)',
			array(
				'methods'             => 'GET',
				'callback'            => static fn( WP_REST_Request $r ) => rest_ensure_response( self::status( (int) $r['id'] ) ),
				'permission_callback' => $can_edit,
			)
		);
		register_rest_route(
			'ekg-social/v1',
			'/canva/(?P<id>\d+)/gestalten',
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'rest_design' ),
				'permission_callback' => $can_edit,
				'args'                => array(
					'kanal'   => $kanal,
					'format'  => array( 'type' => 'string' ),
					'bild_id' => array( 'type' => 'integer' ),
					'neu'     => array( 'type' => 'boolean' ),
				),
			)
		);
		register_rest_route(
			'ekg-social/v1',
			'/canva/(?P<id>\d+)/uebernehmen',
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'rest_import' ),
				'permission_callback' => $can_edit,
				'args'                => array( 'kanal' => $kanal ),
			)
		);
		// Ohne Anmelde-Cookie erreichbar (Canva leitet hierher). Sicherheit über state bzw. signiertes JWT.
		register_rest_route(
			'ekg-social/v1',
			'/canva/oauth',
			array(
				'methods'             => 'GET',
				'callback'            => array( __CLASS__, 'rest_oauth' ),
				'permission_callback' => '__return_true',
			)
		);
		register_rest_route(
			'ekg-social/v1',
			'/canva/rueckkehr',
			array(
				'methods'             => 'GET',
				'callback'            => array( __CLASS__, 'rest_return' ),
				'permission_callback' => '__return_true',
			)
		);
	}

	private static function designs( int $post_id ): array {
		$d = json_decode( (string) get_post_meta( $post_id, self::POST_META, true ), true );
		return is_array( $d ) ? $d : array();
	}

	public static function status( int $post_id ): array {
		$designs = array();
		foreach ( self::designs( $post_id ) as $kanal => $d ) {
			// Bearbeitungslinks gelten nur für die Person, die das Design angelegt hat.
			if ( (int) $d['user'] === get_current_user_id() ) {
				$designs[ $kanal ] = array(
					'edit_url'    => $d['edit_url'],
					'format'      => $d['format'],
					'angelegt'    => $d['angelegt'],
					'uebernommen' => $d['uebernommen'] ?? '',
				);
			}
		}
		return array(
			'eingerichtet' => self::configured(),
			'verbunden'    => self::connected(),
			'verbinden'    => self::configured() ? self::connect_url() : '',
			'designs'      => $designs,
		);
	}

	public static function rest_design( WP_REST_Request $r ) {
		$post_id = (int) $r['id'];
		$kanal   = (string) $r['kanal'];
		$format  = array(
			'facebook'  => 'facebook',
			'instagram' => 'ig_quadrat' === $r['format'] ? 'ig_quadrat' : 'ig_hoch',
			'google'    => 'google',
		)[ $kanal ];
		$designs = self::designs( $post_id );

		// Vorhandenes Design wieder öffnen, wenn Format und Person passen.
		$alt = $designs[ $kanal ] ?? null;
		if ( $alt && ! $r['neu'] && $alt['format'] === $format && (int) $alt['user'] === get_current_user_id() && $alt['ablauf'] > time() ) {
			return rest_ensure_response( array( 'edit_url' => self::with_state( $alt['edit_url'], $alt['state'] ) ) );
		}

		[ $breite, $hoehe ] = EKG_Social_Images::formats()[ $format ];
		$body               = array(
			'design_type' => array(
				'type'   => 'custom',
				'width'  => $breite,
				'height' => $hoehe,
			),
			'title'       => mb_substr( wp_strip_all_tags( get_the_title( $post_id ) ) . ' – ' . ucfirst( $kanal ), 0, 255 ),
		);

		// Startbild: Zuschnitt nach Fokuspunkt, als Asset nach Canva hochgeladen.
		$bild_id = (int) $r['bild_id'] ?: (int) get_post_thumbnail_id( $post_id );
		if ( $bild_id ) {
			$crop = EKG_Social_Images::crop( $bild_id, $format );
			if ( is_wp_error( $crop ) ) {
				return $crop;
			}
			$asset = self::upload_asset( $crop['path'], 'EKG ' . $post_id . ' ' . $kanal );
			if ( is_wp_error( $asset ) ) {
				return $asset;
			}
			$body['asset_id'] = $asset;
		}

		$res = self::api( 'POST', '/designs', $body );
		if ( is_wp_error( $res ) ) {
			return $res;
		}
		$state             = self::KANAL_KURZ[ $kanal ] . $post_id . '.' . wp_generate_password( 10, false ); // ≤ 50 Zeichen
		$designs[ $kanal ] = array(
			'design_id' => $res['design']['id'],
			'edit_url'  => $res['design']['urls']['edit_url'],
			'format'    => $format,
			'user'      => get_current_user_id(),
			'state'     => $state,
			'angelegt'  => current_time( 'c' ),
			'ablauf'    => time() + 29 * DAY_IN_SECONDS, // Canva-Links gelten 30 Tage
		);
		update_post_meta( $post_id, self::POST_META, wp_slash( wp_json_encode( $designs ) ) );
		return rest_ensure_response( array( 'edit_url' => self::with_state( $res['design']['urls']['edit_url'], $state ) ) );
	}

	/** Hängt die Kennung für die Rückkehr an den Bearbeitungslink. */
	public static function with_state( string $edit_url, string $state ): string {
		return add_query_arg( 'correlation_state', rawurlencode( $state ), $edit_url );
	}

	/** @return string|WP_Error Asset-ID */
	public static function upload_asset( string $path, string $name ) {
		$res = self::api(
			'POST',
			'/asset-uploads',
			file_get_contents( $path ), // phpcs:ignore WordPress.WP.AlternativeFunctions
			array(
				'Content-Type'          => 'application/octet-stream',
				'Asset-Upload-Metadata' => wp_json_encode( array( 'name_base64' => base64_encode( mb_substr( $name, 0, 50 ) ) ) ),
			),
			true
		);
		if ( is_wp_error( $res ) ) {
			return $res;
		}
		$job = 'success' === ( $res['job']['status'] ?? '' ) ? $res['job'] : self::poll( '/asset-uploads/' . $res['job']['id'] );
		return is_wp_error( $job ) ? $job : $job['asset']['id'];
	}

	/**
	 * Exportiert die erste Seite eines Designs als JPEG und legt sie in die Mediathek.
	 *
	 * @return int|WP_Error Nummer des Bildes
	 */
	public static function in_mediathek( string $design_id, int $breite, int $post_id, string $datei, string $titel ) {
		$job = self::api(
			'POST',
			'/exports',
			array(
				'design_id' => $design_id,
				'format'    => array(
					'type'    => 'jpg',
					'quality' => 90,
					'width'   => $breite,
					'pages'   => array( 1 ),
				),
			)
		);
		if ( is_wp_error( $job ) ) {
			return $job;
		}
		$job = 'success' === ( $job['job']['status'] ?? '' ) ? $job['job'] : self::poll( '/exports/' . $job['job']['id'] );
		if ( is_wp_error( $job ) ) {
			return $job;
		}

		require_once ABSPATH . 'wp-admin/includes/file.php';
		require_once ABSPATH . 'wp-admin/includes/media.php';
		require_once ABSPATH . 'wp-admin/includes/image.php';
		$tmp = download_url( $job['urls'][0], 60 );
		if ( is_wp_error( $tmp ) ) {
			return $tmp;
		}
		$att_id = media_handle_sideload(
			array(
				'name'     => sanitize_file_name( $datei ),
				'tmp_name' => $tmp,
			),
			$post_id,
			$titel
		);
		if ( is_wp_error( $att_id ) ) {
			wp_delete_file( $tmp );
			return $att_id;
		}
		update_post_meta( $att_id, 'ekg_canva_design', $design_id );
		return $att_id;
	}

	public static function rest_import( WP_REST_Request $r ) {
		$post_id = (int) $r['id'];
		$kanal   = (string) $r['kanal'];
		$designs = self::designs( $post_id );
		$d       = $designs[ $kanal ] ?? null;
		if ( ! $d ) {
			return new WP_Error( 'ekg_social_canva', 'Für diesen Kanal gibt es noch kein Canva-Design.', array( 'status' => 404 ) );
		}
		[ $breite ] = EKG_Social_Images::formats()[ $d['format'] ];
		$titel      = wp_strip_all_tags( get_the_title( $post_id ) ) . ' – ' . ucfirst( $kanal ) . ' (Canva)';
		$att_id     = self::in_mediathek( $d['design_id'], $breite, $post_id, 'canva-' . $post_id . '-' . $kanal . '.jpg', $titel );
		if ( is_wp_error( $att_id ) ) {
			return $att_id;
		}

		// Das vorherige Canva-Bild dieses Kanals aus der Mediathek entfernen, damit sie nicht vollläuft.
		if ( ! empty( $d['bild_id'] ) && get_post_meta( (int) $d['bild_id'], 'ekg_canva_design', true ) ) {
			wp_delete_attachment( (int) $d['bild_id'], true );
		}
		$designs[ $kanal ]['bild_id']     = $att_id;
		$designs[ $kanal ]['uebernommen'] = current_time( 'c' );
		update_post_meta( $post_id, self::POST_META, wp_slash( wp_json_encode( $designs ) ) );

		return rest_ensure_response(
			array(
				'bild_id' => $att_id,
				'url'     => wp_get_attachment_image_url( $att_id, 'medium_large' ),
			)
		);
	}

	/**
	 * Canva leitet nach „Zurück zu …“ hierher, mit ?correlation_jwt=…
	 * Wir prüfen die Signatur und öffnen den Beitrag im Editor; dort holt die Seitenleiste das Bild.
	 */
	public static function rest_return( WP_REST_Request $r ) {
		$claims = self::verify_jwt( (string) $r->get_param( 'correlation_jwt' ) );
		if ( is_wp_error( $claims ) ) {
			return self::html_redirect( admin_url(), 'Rückkehr aus Canva nicht erkannt: ' . $claims->get_error_message() );
		}
		$state = (string) ( $claims['correlation_state'] ?? '' );
		if ( str_starts_with( $state, 'w' ) ) {
			return EKG_Social_Canva_Bild::rueckkehr( $state, (string) ( $claims['design_id'] ?? '' ) );
		}
		if ( ! preg_match( '/^([fig])(\d+)\./', $state, $m ) ) {
			return self::html_redirect( admin_url(), 'Rückkehr aus Canva ohne Beitragsbezug.' );
		}
		$kanal   = array_search( $m[1], self::KANAL_KURZ, true );
		$post_id = (int) $m[2];
		$d       = self::designs( $post_id )[ $kanal ] ?? null;
		if ( ! $d || ! hash_equals( $d['state'], $state ) || $d['design_id'] !== ( $claims['design_id'] ?? '' ) ) {
			return self::html_redirect( admin_url(), 'Dieses Canva-Design gehört zu keinem Beitrag mehr.' );
		}
		return self::html_redirect( add_query_arg( array( 'post' => $post_id, 'action' => 'edit', 'ekg_canva' => $kanal ), admin_url( 'post.php' ) ) );
	}

	/** Prüft das RS256-JWT von Canva gegen die öffentlichen Schlüssel. */
	public static function verify_jwt( string $jwt ) {
		$parts = explode( '.', $jwt );
		if ( 3 !== count( $parts ) ) {
			return new WP_Error( 'jwt', 'ungültiges Format' );
		}
		$dec    = static fn( string $s ) => base64_decode( strtr( $s, '-_', '+/' ) . str_repeat( '=', ( 4 - strlen( $s ) % 4 ) % 4 ) );
		$header = json_decode( (string) $dec( $parts[0] ), true );
		$claims = json_decode( (string) $dec( $parts[1] ), true );
		if ( ! is_array( $header ) || ! is_array( $claims ) || 'RS256' !== ( $header['alg'] ?? '' ) ) {
			return new WP_Error( 'jwt', 'ungültiger Kopf' );
		}
		$pem = self::public_key( (string) ( $header['kid'] ?? '' ) );
		if ( is_wp_error( $pem ) ) {
			return $pem;
		}
		if ( 1 !== openssl_verify( $parts[0] . '.' . $parts[1], (string) $dec( $parts[2] ), $pem, OPENSSL_ALGO_SHA256 ) ) {
			return new WP_Error( 'jwt', 'Signatur ungültig' );
		}
		$aud = (array) ( $claims['aud'] ?? array() );
		if ( ! in_array( EKG_Social_Settings::get( 'canva_client_id' ), $aud, true ) ) {
			return new WP_Error( 'jwt', 'falsche Anwendung' );
		}
		if ( ( $claims['exp'] ?? 0 ) < time() ) {
			return new WP_Error( 'jwt', 'abgelaufen' );
		}
		return $claims;
	}

	private static function public_key( string $kid ) {
		$keys = get_transient( 'ekg_social_canva_jwks' );
		if ( ! $keys || ! self::find_key( $keys, $kid ) ) {
			$res = EKG_Social_Http::get( self::API . '/connect/keys' );
			if ( is_wp_error( $res ) ) {
				return $res;
			}
			$keys = $res['keys'] ?? array();
			set_transient( 'ekg_social_canva_jwks', $keys, DAY_IN_SECONDS );
		}
		$jwk = self::find_key( $keys, $kid );
		return $jwk ? self::jwk_to_pem( $jwk['n'], $jwk['e'] ) : new WP_Error( 'jwt', 'Schlüssel unbekannt' );
	}

	private static function find_key( array $keys, string $kid ): ?array {
		foreach ( $keys as $k ) {
			if ( ( $k['kid'] ?? '' ) === $kid && 'RSA' === ( $k['kty'] ?? '' ) ) {
				return $k;
			}
		}
		return null;
	}

	/** RSA-Schlüssel aus JWK (n, e) als PEM. */
	public static function jwk_to_pem( string $n, string $e ): string {
		$dec = static fn( string $s ) => base64_decode( strtr( $s, '-_', '+/' ) . str_repeat( '=', ( 4 - strlen( $s ) % 4 ) % 4 ) );
		$len = static function ( int $l ): string {
			if ( $l < 0x80 ) {
				return chr( $l );
			}
			$b = ltrim( pack( 'N', $l ), "\0" );
			return chr( 0x80 | strlen( $b ) ) . $b;
		};
		$int = static function ( string $x ) use ( $len ): string {
			$x = ltrim( $x, "\0" );
			if ( ord( $x[0] ) > 0x7f ) {
				$x = "\0" . $x;
			}
			return "\x02" . $len( strlen( $x ) ) . $x;
		};
		$seq  = static fn( string $x ) => "\x30" . $len( strlen( $x ) ) . $x;
		$rsa  = $seq( $int( $dec( $n ) ) . $int( $dec( $e ) ) );
		$algo = $seq( "\x06\x09\x2a\x86\x48\x86\xf7\x0d\x01\x01\x01\x05\x00" ); // rsaEncryption, NULL
		$spki = $seq( $algo . "\x03" . $len( strlen( $rsa ) + 1 ) . "\x00" . $rsa );
		return "-----BEGIN PUBLIC KEY-----\n" . chunk_split( base64_encode( $spki ), 64, "\n" ) . "-----END PUBLIC KEY-----\n";
	}
}
