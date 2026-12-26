<?php
defined( 'ABSPATH' ) || exit;

/**
 * Facebook-Seite und Instagram-Profi-Konto über die Meta Graph API.
 *
 * Ablauf beim Verbinden: Facebook-Anmeldung → kurzlebiges Nutzer-Token → langlebiges Nutzer-Token
 * → Seiten-Token (läuft nicht ab, solange Passwort und Rechte gleich bleiben) → verknüpftes Instagram-Konto.
 */
final class EKG_Social_Meta {

	const OPTION = 'ekg_social_meta';
	const SCOPES = array(
		'pages_show_list',
		'pages_read_engagement',
		'pages_manage_posts',
		'instagram_basic',
		'instagram_content_publish',
		'business_management',
	);

	public static function connection(): array {
		return (array) get_option( self::OPTION, array() );
	}

	private static function graph( string $path ): string {
		return 'https://graph.facebook.com/' . EKG_Social_Settings::get( 'meta_version' ) . '/' . ltrim( $path, '/' );
	}

	private static function page_token(): string {
		return EKG_Social_Crypt::decrypt( (string) ( self::connection()['page_token'] ?? '' ) );
	}

	/* ---------- Verbinden ---------- */

	public static function connect(): void {
		EKG_Social_Settings::check( 'ekg_social_meta_connect' );
		$url = add_query_arg(
			array(
				'client_id'     => EKG_Social_Settings::get( 'meta_app_id' ),
				'redirect_uri'  => rawurlencode( EKG_Social_Settings::callback_url( 'ekg_social_meta_cb' ) ),
				'state'         => EKG_Social_Settings::make_state( 'meta' ),
				'scope'         => implode( ',', self::SCOPES ),
				'response_type' => 'code',
			),
			'https://www.facebook.com/' . EKG_Social_Settings::get( 'meta_version' ) . '/dialog/oauth'
		);
		wp_redirect( $url ); // Externe Adresse, daher nicht wp_safe_redirect.
		exit;
	}

	public static function callback(): void {
		EKG_Social_Settings::verify_state( 'meta' );
		if ( isset( $_GET['error'] ) ) {
			EKG_Social_Settings::redirect( 'Facebook-Anmeldung abgebrochen.', 'error' );
		}
		$code = sanitize_text_field( wp_unslash( $_GET['code'] ?? '' ) );

		$app_id = EKG_Social_Settings::get( 'meta_app_id' );
		$secret = EKG_Social_Settings::get( 'meta_app_secret' );

		$short = EKG_Social_Http::get(
			self::graph( 'oauth/access_token' ),
			array(
				'client_id'     => $app_id,
				'client_secret' => $secret,
				'redirect_uri'  => EKG_Social_Settings::callback_url( 'ekg_social_meta_cb' ),
				'code'          => $code,
			)
		);
		if ( is_wp_error( $short ) ) {
			EKG_Social_Settings::redirect( 'Facebook: ' . $short->get_error_message(), 'error' );
		}

		$long = EKG_Social_Http::get(
			self::graph( 'oauth/access_token' ),
			array(
				'grant_type'        => 'fb_exchange_token',
				'client_id'         => $app_id,
				'client_secret'     => $secret,
				'fb_exchange_token' => $short['access_token'],
			)
		);
		if ( is_wp_error( $long ) ) {
			EKG_Social_Settings::redirect( 'Facebook: ' . $long->get_error_message(), 'error' );
		}

		$pages = EKG_Social_Http::get(
			self::graph( 'me/accounts' ),
			array(
				'fields'       => 'id,name,access_token,instagram_business_account{id,username}',
				'access_token' => $long['access_token'],
				'limit'        => '100',
			)
		);
		if ( is_wp_error( $pages ) ) {
			EKG_Social_Settings::redirect( 'Facebook: ' . $pages->get_error_message(), 'error' );
		}
		if ( empty( $pages['data'] ) ) {
			EKG_Social_Settings::redirect( 'Es wurde keine Facebook-Seite freigegeben. Beim Verbinden die Seite der Gemeinde anhaken.', 'error' );
		}

		$list = array();
		foreach ( $pages['data'] as $p ) {
			$list[] = array(
				'id'          => (string) $p['id'],
				'name'        => (string) $p['name'],
				'token'       => EKG_Social_Crypt::encrypt( (string) $p['access_token'] ),
				'ig_id'       => (string) ( $p['instagram_business_account']['id'] ?? '' ),
				'ig_username' => (string) ( $p['instagram_business_account']['username'] ?? '' ),
			);
		}
		update_option( self::OPTION, array( 'pages' => $list ), false );

		if ( 1 === count( $list ) ) {
			self::use_page( $list[0] );
			EKG_Social_Settings::redirect( 'Verbunden mit „' . $list[0]['name'] . '“.' );
		}
		EKG_Social_Settings::redirect( 'Bitte die Facebook-Seite der Gemeinde wählen.' );
	}

	public static function select(): void {
		EKG_Social_Settings::check( 'ekg_social_meta_select' );
		$id = sanitize_text_field( wp_unslash( $_POST['page_id'] ?? '' ) );
		foreach ( self::connection()['pages'] ?? array() as $page ) {
			if ( $page['id'] === $id ) {
				self::use_page( $page );
				EKG_Social_Settings::redirect( 'Verbunden mit „' . $page['name'] . '“.' );
			}
		}
		EKG_Social_Settings::redirect( 'Seite nicht gefunden.', 'error' );
	}

	private static function use_page( array $page ): void {
		update_option(
			self::OPTION,
			array(
				'page_id'     => $page['id'],
				'page_name'   => $page['name'],
				'page_token'  => $page['token'],
				'ig_id'       => $page['ig_id'],
				'ig_username' => $page['ig_username'],
				'verbunden'   => time(),
			),
			false
		);
	}

	public static function disconnect(): void {
		EKG_Social_Settings::check( 'ekg_social_meta_disconnect' );
		delete_option( self::OPTION );
		EKG_Social_Settings::redirect( 'Facebook und Instagram getrennt.' );
	}

	/* ---------- Veröffentlichen ---------- */

	/**
	 * Facebook: mit Bild als Foto-Beitrag (Link steht im Text), ohne Bild als Link-Beitrag.
	 *
	 * @return array|WP_Error ['id' => …, 'url' => …]
	 */
	public static function post_facebook( string $text, string $link, ?string $image_url ) {
		$conn = self::connection();
		if ( $image_url ) {
			$res = EKG_Social_Http::post_form(
				self::graph( $conn['page_id'] . '/photos' ),
				array(
					'url'          => $image_url,
					'message'      => $text,
					'published'    => 'true',
					'access_token' => self::page_token(),
				)
			);
			$id = is_wp_error( $res ) ? null : ( $res['post_id'] ?? $res['id'] ?? '' );
		} else {
			$res = EKG_Social_Http::post_form(
				self::graph( $conn['page_id'] . '/feed' ),
				array_filter( array(
					'message'      => $text,
					'link'         => $link,
					'access_token' => self::page_token(),
				) )
			);
			$id = is_wp_error( $res ) ? null : ( $res['id'] ?? '' );
		}
		if ( is_wp_error( $res ) ) {
			return $res;
		}
		return array(
			'id'  => $id,
			'url' => 'https://www.facebook.com/' . $id,
		);
	}

	/**
	 * Instagram: Container anlegen, warten bis Meta das Bild geladen hat, veröffentlichen.
	 * Das Bild muss öffentlich erreichbar und ein JPEG sein.
	 *
	 * @return array|WP_Error
	 */
	public static function post_instagram( string $caption, string $image_url, string $alt = '' ) {
		$conn  = self::connection();
		$token = self::page_token();
		$args  = array(
			'image_url'    => $image_url,
			'caption'      => $caption,
			'access_token' => $token,
		);
		if ( '' !== $alt ) {
			$args['alt_text'] = $alt;
		}
		$container = EKG_Social_Http::post_form( self::graph( $conn['ig_id'] . '/media' ), $args );
		if ( is_wp_error( $container ) ) {
			return $container;
		}

		// Meta lädt das Bild asynchron. Kurz warten (höchstens ca. 20 s).
		for ( $i = 0; $i < 10; $i++ ) {
			$status = EKG_Social_Http::get( self::graph( $container['id'] ), array( 'fields' => 'status_code', 'access_token' => $token ) );
			if ( is_wp_error( $status ) ) {
				return $status;
			}
			if ( 'FINISHED' === ( $status['status_code'] ?? '' ) ) {
				break;
			}
			if ( in_array( $status['status_code'] ?? '', array( 'ERROR', 'EXPIRED' ), true ) ) {
				return new WP_Error( 'ekg_social_ig', 'Instagram konnte das Bild nicht verarbeiten. Ist die Website öffentlich erreichbar?' );
			}
			sleep( 2 );
		}

		$published = EKG_Social_Http::post_form(
			self::graph( $conn['ig_id'] . '/media_publish' ),
			array(
				'creation_id'  => $container['id'],
				'access_token' => $token,
			)
		);
		if ( is_wp_error( $published ) ) {
			return $published;
		}
		$info = EKG_Social_Http::get( self::graph( $published['id'] ), array( 'fields' => 'permalink', 'access_token' => $token ) );
		return array(
			'id'  => $published['id'],
			'url' => is_wp_error( $info ) ? '' : ( $info['permalink'] ?? '' ),
		);
	}
}
