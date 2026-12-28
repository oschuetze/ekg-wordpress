<?php
// Nachgestelltes Canva für canva.php und canva.js: beantwortet alle Aufrufe an api.canva.com, ohne ins Netz zu gehen.
// Die Rückkehr bekommt mit ekg_mock_canva_jwt() ein gültig signiertes Token. Nie auf der echten Website laden.
defined( 'ABSPATH' ) || exit;

function ekg_mock_canva_b64( string $s ): string {
	return rtrim( strtr( base64_encode( $s ), '+/', '-_' ), '=' );
}

function ekg_mock_canva_schluessel() {
	$pem = get_option( 'ekg_mock_canva_pem' );
	if ( ! $pem ) {
		openssl_pkey_export( openssl_pkey_new( array( 'private_key_bits' => 2048 ) ), $pem );
		update_option( 'ekg_mock_canva_pem', $pem );
		delete_transient( 'ekg_social_canva_jwks' );
	}
	return openssl_pkey_get_private( $pem );
}

function ekg_mock_canva_jwt( string $design, string $kennung ): string {
	$teile = ekg_mock_canva_b64( '{"alg":"RS256","kid":"test"}' ) . '.' . ekg_mock_canva_b64( wp_json_encode( array( 'aud' => 'test-app', 'exp' => time() + 600, 'design_id' => $design, 'correlation_state' => $kennung ) ) );
	openssl_sign( $teile, $signatur, ekg_mock_canva_schluessel(), OPENSSL_ALGO_SHA256 );
	return $teile . '.' . ekg_mock_canva_b64( $signatur );
}

add_filter( 'pre_http_request', static function ( $antwort, array $a, string $url ) {
	if ( ! str_starts_with( $url, 'https://api.canva.com/rest/v1' ) && ! str_starts_with( $url, 'https://export.canva.example.org/' ) ) {
		return $antwort;
	}
	$pfad = (string) wp_parse_url( $url, PHP_URL_PATH );
	$body = is_string( $a['body'] ?? null ) ? json_decode( $a['body'], true ) : null;
	$log  = (array) get_option( 'ekg_mock_canva_log', array() );
	$log[] = array( $a['method'], $pfad, $body );
	update_option( 'ekg_mock_canva_log', $log, false );
	$json = static fn( array $d ): array => array( 'headers' => array(), 'body' => wp_json_encode( $d ), 'response' => array( 'code' => 200, 'message' => 'OK' ), 'cookies' => array(), 'filename' => null );
	if ( str_starts_with( $url, 'https://export.' ) ) {   // download_url() erwartet die Datei am angegebenen Ort
		[ , $breite, $hoehe ] = explode( '/', trim( $pfad, '/' ) );
		$bild = imagecreatetruecolor( (int) $breite, (int) $hoehe );
		imagefill( $bild, 0, 0, imagecolorallocate( $bild, 120, 40, 110 ) );
		imagefilledellipse( $bild, (int) ( $breite / 2 ), (int) ( $hoehe / 2 ), (int) ( $breite / 2 ), (int) ( $hoehe / 2 ), imagecolorallocate( $bild, 250, 210, 120 ) );
		imagejpeg( $bild, $a['filename'] );
		return array( 'filename' => $a['filename'] ) + $json( array() );
	}
	if ( str_ends_with( $pfad, '/connect/keys' ) ) {
		$rsa = openssl_pkey_get_details( ekg_mock_canva_schluessel() )['rsa'];
		return $json( array( 'keys' => array( array( 'kid' => 'test', 'kty' => 'RSA', 'n' => ekg_mock_canva_b64( $rsa['n'] ), 'e' => ekg_mock_canva_b64( $rsa['e'] ) ) ) ) );
	}
	if ( str_ends_with( $pfad, '/oauth/token' ) ) {
		return $json( array( 'access_token' => 'zugang', 'refresh_token' => 'neu', 'expires_in' => 14400 ) );
	}
	if ( str_ends_with( $pfad, '/asset-uploads' ) ) {
		return $json( array( 'job' => array( 'id' => 'u1', 'status' => 'success', 'asset' => array( 'id' => 'asset1' ) ) ) );
	}
	if ( str_ends_with( $pfad, '/designs' ) ) {
		$id = 'D' . wp_generate_password( 8, false );
		update_option( 'ekg_mock_canva_' . $id, array( $body['design_type']['width'], $body['design_type']['height'] ), false );
		return $json( array( 'design' => array( 'id' => $id, 'urls' => array( 'edit_url' => 'https://www.canva.com/api/design/' . $id . '/edit' ) ) ) );
	}
	if ( str_ends_with( $pfad, '/exports' ) ) {
		[ $b, $h ] = get_option( 'ekg_mock_canva_' . $body['design_id'] );
		return $json( array( 'job' => array( 'id' => 'e1', 'status' => 'success', 'urls' => array( "https://export.canva.example.org/bild/$b/$h" ) ) ) );
	}
	return $antwort;
}, 10, 3 );

function ekg_mock_canva_aufraeumen(): void {
	$GLOBALS['wpdb']->query( "DELETE FROM {$GLOBALS['wpdb']->options} WHERE option_name LIKE 'ekg\\_mock\\_canva\\_%'" );
	delete_transient( 'ekg_social_canva_jwks' );
	wp_cache_flush();
}
