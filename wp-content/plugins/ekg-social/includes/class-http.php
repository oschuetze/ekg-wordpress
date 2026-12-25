<?php
defined( 'ABSPATH' ) || exit;

/**
 * Kleine Hülle um wp_remote_request mit verständlichen Fehlermeldungen.
 */
final class EKG_Social_Http {

	/**
	 * @return array|WP_Error Dekodierte JSON-Antwort.
	 */
	public static function request( string $method, string $url, array $args = array() ) {
		$defaults = array(
			'method'  => $method,
			'timeout' => 30,
			'headers' => array( 'Accept' => 'application/json' ),
		);
		$args     = array_replace_recursive( $defaults, $args );
		$response = wp_remote_request( $url, $args );

		if ( is_wp_error( $response ) ) {
			return new WP_Error( 'ekg_social_http', 'Keine Verbindung: ' . $response->get_error_message() );
		}

		$code = (int) wp_remote_retrieve_response_code( $response );
		$body = json_decode( wp_remote_retrieve_body( $response ), true );

		if ( $code < 200 || $code >= 300 ) {
			$message = $body['error']['message']           // Meta und Google
				?? $body['error_description']              // OAuth
				?? ( is_string( $body['error'] ?? null ) ? $body['error'] : null )
				?? 'HTTP ' . $code;
			return new WP_Error( 'ekg_social_api', $message, array( 'status' => $code, 'body' => $body ) );
		}

		return is_array( $body ) ? $body : array();
	}

	public static function get( string $url, array $query = array(), array $headers = array() ) {
		return self::request( 'GET', add_query_arg( array_map( 'rawurlencode', $query ), $url ), array( 'headers' => $headers ) );
	}

	public static function post_form( string $url, array $fields, array $headers = array() ) {
		return self::request( 'POST', $url, array( 'body' => $fields, 'headers' => $headers ) );
	}

	public static function post_json( string $url, array $data, array $headers = array() ) {
		return self::request(
			'POST',
			$url,
			array(
				'body'    => wp_json_encode( $data ),
				'headers' => array_merge( array( 'Content-Type' => 'application/json' ), $headers ),
			)
		);
	}
}
