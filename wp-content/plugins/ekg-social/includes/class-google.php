<?php
defined( 'ABSPATH' ) || exit;

/**
 * Beiträge im Google-Unternehmensprofil (früher „Google My Business“): Neuigkeit oder Veranstaltung.
 *
 * Voraussetzungen siehe Konzept, Abschnitt 5: Cloud-Projekt, OAuth-Client, Zugang zur
 * Business Profile API beantragt (ohne Freigabe ist das Kontingent 0).
 */
final class EKG_Social_Google {

	const OPTION = 'ekg_social_google';
	const SCOPE  = 'https://www.googleapis.com/auth/business.manage';

	public static function connection(): array {
		return (array) get_option( self::OPTION, array() );
	}

	/* ---------- Verbinden ---------- */

	public static function connect(): void {
		EKG_Social_Settings::check( 'ekg_social_google_connect' );
		$url = add_query_arg(
			array(
				'client_id'     => rawurlencode( EKG_Social_Settings::get( 'google_client_id' ) ),
				'redirect_uri'  => rawurlencode( EKG_Social_Settings::callback_url( 'ekg_social_google_cb' ) ),
				'response_type' => 'code',
				'scope'         => rawurlencode( self::SCOPE ),
				'access_type'   => 'offline', // liefert ein Refresh-Token
				'prompt'        => 'consent',
				'state'         => EKG_Social_Settings::make_state( 'google' ),
			),
			'https://accounts.google.com/o/oauth2/v2/auth'
		);
		wp_redirect( $url );
		exit;
	}

	public static function callback(): void {
		EKG_Social_Settings::verify_state( 'google' );
		if ( isset( $_GET['error'] ) ) {
			EKG_Social_Settings::redirect( 'Google-Anmeldung abgebrochen.', 'error' );
		}
		$token = EKG_Social_Http::post_form(
			'https://oauth2.googleapis.com/token',
			array(
				'code'          => sanitize_text_field( wp_unslash( $_GET['code'] ?? '' ) ),
				'client_id'     => EKG_Social_Settings::get( 'google_client_id' ),
				'client_secret' => EKG_Social_Settings::get( 'google_client_secret' ),
				'redirect_uri'  => EKG_Social_Settings::callback_url( 'ekg_social_google_cb' ),
				'grant_type'    => 'authorization_code',
			)
		);
		if ( is_wp_error( $token ) ) {
			EKG_Social_Settings::redirect( 'Google: ' . $token->get_error_message(), 'error' );
		}
		if ( empty( $token['refresh_token'] ) ) {
			EKG_Social_Settings::redirect( 'Google hat kein dauerhaftes Token geliefert. Unter myaccount.google.com/permissions den Zugriff entfernen und neu verbinden.', 'error' );
		}
		set_transient( 'ekg_social_google_access', EKG_Social_Crypt::encrypt( $token['access_token'] ), (int) $token['expires_in'] - 60 );

		$locations = self::find_locations( $token['access_token'] );
		if ( is_wp_error( $locations ) ) {
			EKG_Social_Settings::redirect( 'Google: ' . $locations->get_error_message(), 'error' );
		}
		if ( ! $locations ) {
			EKG_Social_Settings::redirect( 'Mit diesem Google-Konto wird kein Unternehmensprofil verwaltet.', 'error' );
		}

		update_option(
			self::OPTION,
			array(
				'refresh_token' => EKG_Social_Crypt::encrypt( $token['refresh_token'] ),
				'locations'     => $locations,
			),
			false
		);
		if ( 1 === count( $locations ) ) {
			self::use_location( $locations[0] );
			EKG_Social_Settings::redirect( 'Verbunden mit „' . $locations[0]['title'] . '“.' );
		}
		EKG_Social_Settings::redirect( 'Bitte den Standort der Gemeinde wählen.' );
	}

	/**
	 * Sucht alle Standorte aller Konten. Ergebnis: [ ['name' => 'accounts/1/locations/2', 'title' => …], … ]
	 *
	 * @return array|WP_Error
	 */
	private static function find_locations( string $access ) {
		$auth     = array( 'Authorization' => 'Bearer ' . $access );
		$accounts = EKG_Social_Http::get( 'https://mybusinessaccountmanagement.googleapis.com/v1/accounts', array(), $auth );
		if ( is_wp_error( $accounts ) ) {
			return $accounts;
		}
		$result = array();
		foreach ( $accounts['accounts'] ?? array() as $account ) {
			$locs = EKG_Social_Http::get(
				'https://mybusinessbusinessinformation.googleapis.com/v1/' . $account['name'] . '/locations',
				array(
					'readMask' => 'name,title,storefrontAddress',
					'pageSize' => '100',
				),
				$auth
			);
			if ( is_wp_error( $locs ) ) {
				return $locs;
			}
			foreach ( $locs['locations'] ?? array() as $loc ) {
				$city     = $loc['storefrontAddress']['locality'] ?? '';
				$result[] = array(
					// localPosts (API v4) braucht den Pfad accounts/…/locations/…
					'name'  => $account['name'] . '/' . $loc['name'],
					'title' => trim( $loc['title'] . ( $city ? ', ' . $city : '' ) ),
				);
			}
		}
		return $result;
	}

	public static function select(): void {
		EKG_Social_Settings::check( 'ekg_social_google_select' );
		$name = sanitize_text_field( wp_unslash( $_POST['location'] ?? '' ) );
		foreach ( self::connection()['locations'] ?? array() as $loc ) {
			if ( $loc['name'] === $name ) {
				self::use_location( $loc );
				EKG_Social_Settings::redirect( 'Verbunden mit „' . $loc['title'] . '“.' );
			}
		}
		EKG_Social_Settings::redirect( 'Standort nicht gefunden.', 'error' );
	}

	private static function use_location( array $loc ): void {
		$conn                   = self::connection();
		$conn['location']       = $loc['name'];
		$conn['location_title'] = $loc['title'];
		$conn['verbunden']      = time();
		update_option( self::OPTION, $conn, false );
	}

	public static function disconnect(): void {
		EKG_Social_Settings::check( 'ekg_social_google_disconnect' );
		delete_option( self::OPTION );
		delete_transient( 'ekg_social_google_access' );
		EKG_Social_Settings::redirect( 'Google-Unternehmensprofil getrennt.' );
	}

	/** Zugriffstoken (1 h gültig) aus dem Refresh-Token holen und zwischenspeichern. */
	private static function access_token() {
		$cached = get_transient( 'ekg_social_google_access' );
		if ( $cached ) {
			return EKG_Social_Crypt::decrypt( $cached );
		}
		$res = EKG_Social_Http::post_form(
			'https://oauth2.googleapis.com/token',
			array(
				'client_id'     => EKG_Social_Settings::get( 'google_client_id' ),
				'client_secret' => EKG_Social_Settings::get( 'google_client_secret' ),
				'refresh_token' => EKG_Social_Crypt::decrypt( (string) ( self::connection()['refresh_token'] ?? '' ) ),
				'grant_type'    => 'refresh_token',
			)
		);
		if ( is_wp_error( $res ) ) {
			return new WP_Error( 'ekg_social_google_auth', 'Google-Verbindung abgelaufen, bitte in den Einstellungen neu verbinden (' . $res->get_error_message() . ').' );
		}
		set_transient( 'ekg_social_google_access', EKG_Social_Crypt::encrypt( $res['access_token'] ), (int) $res['expires_in'] - 60 );
		return $res['access_token'];
	}

	/* ---------- Veröffentlichen ---------- */

	/**
	 * Baut den LocalPost. Öffentlich, damit der Testmodus ihn anzeigen kann.
	 *
	 * @param array $data ['text', 'typ' => STANDARD|EVENT, 'event_titel', 'beginn', 'ende', 'button', 'link']
	 */
	public static function build_post( array $data, ?string $image_url ): array {
		$post = array(
			'languageCode' => 'de',
			'summary'      => mb_substr( $data['text'], 0, 1500 ),
			'topicType'    => 'EVENT' === $data['typ'] ? 'EVENT' : 'STANDARD',
		);
		if ( 'EVENT' === $post['topicType'] ) {
			$start         = self::split_datetime( $data['beginn'] );
			$end           = self::split_datetime( $data['ende'] ?: $data['beginn'] );
			$post['event'] = array(
				'title'    => mb_substr( $data['event_titel'], 0, 58 ),
				'schedule' => array(
					'startDate' => $start['date'],
					'startTime' => $start['time'],
					'endDate'   => $end['date'],
					'endTime'   => $end['time'],
				),
			);
		}
		if ( ! empty( $data['button'] ) && 'KEINER' !== $data['button'] && ! empty( $data['link'] ) ) {
			$post['callToAction'] = array(
				'actionType' => $data['button'],
				'url'        => $data['link'],
			);
		}
		if ( $image_url ) {
			$post['media'] = array(
				array(
					'mediaFormat' => 'PHOTO',
					'sourceUrl'   => $image_url,
				),
			);
		}
		return $post;
	}

	/** '2026-12-24T16:30' → Google-Datum und -Uhrzeit (Ortszeit des Standorts). */
	private static function split_datetime( string $value ): array {
		$dt = date_create_immutable( $value ?: 'now', wp_timezone() );
		return array(
			'date' => array(
				'year'  => (int) $dt->format( 'Y' ),
				'month' => (int) $dt->format( 'n' ),
				'day'   => (int) $dt->format( 'j' ),
			),
			'time' => array(
				'hours'   => (int) $dt->format( 'G' ),
				'minutes' => (int) $dt->format( 'i' ),
			),
		);
	}

	/** @return array|WP_Error */
	public static function post( array $local_post ) {
		$access = self::access_token();
		if ( is_wp_error( $access ) ) {
			return $access;
		}
		$res = EKG_Social_Http::post_json(
			'https://mybusiness.googleapis.com/v4/' . self::connection()['location'] . '/localPosts',
			$local_post,
			array( 'Authorization' => 'Bearer ' . $access )
		);
		if ( is_wp_error( $res ) ) {
			return $res;
		}
		return array(
			'id'  => $res['name'] ?? '',
			'url' => $res['searchUrl'] ?? '',
		);
	}
}
