<?php
/**
 * Web Push ohne fremde Bibliothek: Verschlüsselung (RFC 8291, aes128gcm), Ausweis der Website (VAPID, RFC 8292) und Versand (RFC 8030).
 * Der Push-Dienst des Browsers kann den Inhalt nicht lesen, nur das Gerät selbst.
 */
defined( 'ABSPATH' ) || exit;

const EKG_PUSH_GUELTIG = 2 * DAY_IN_SECONDS;   // So lange versucht der Push-Dienst, ein ausgeschaltetes Gerät zu erreichen.

function ekg_push_b64( string $roh ): string {
	return rtrim( strtr( base64_encode( $roh ), '+/', '-_' ), '=' );
}

function ekg_push_unb64( string $text ): string {
	return (string) base64_decode( strtr( rtrim( $text, '=' ), '-_', '+/' ), true );
}

/** Öffentlicher Schlüssel (65 Byte) in der Form, die OpenSSL lesen kann. false, wenn der Punkt nicht auf der Kurve liegt. */
function ekg_push_oeffentlich( string $punkt ) {
	if ( 65 !== strlen( $punkt ) || "\x04" !== $punkt[0] ) {
		return false;
	}
	$der = hex2bin( '3059301306072a8648ce3d020106082a8648ce3d030107034200' ) . $punkt;
	return openssl_pkey_get_public( "-----BEGIN PUBLIC KEY-----\n" . chunk_split( base64_encode( $der ), 64, "\n" ) . "-----END PUBLIC KEY-----\n" );
}

/** @return array{0: OpenSSLAsymmetricKey, 1: string}|null Schlüssel und sein öffentlicher Teil (65 Byte) */
function ekg_push_schluesselpaar(): ?array {
	$paar = openssl_pkey_new( array( 'private_key_type' => OPENSSL_KEYTYPE_EC, 'curve_name' => 'prime256v1' ) );
	return $paar ? array( $paar, ekg_push_punkt( $paar ) ) : null;
}

function ekg_push_punkt( OpenSSLAsymmetricKey $schluessel ): string {
	$ec = openssl_pkey_get_details( $schluessel )['ec'];
	return "\x04" . str_pad( $ec['x'], 32, "\0", STR_PAD_LEFT ) . str_pad( $ec['y'], 32, "\0", STR_PAD_LEFT );
}

/** Verschlüsselt eine Nachricht für ein Gerät. $paar und $salz gibt nur der Test vor. '' bei ungültigen Angaben des Geräts. */
function ekg_push_verschluesseln( string $text, string $p256dh, string $auth, ?array $paar = null, string $salz = '' ): string {
	$punkt  = ekg_push_unb64( $p256dh );
	$geraet = ekg_push_oeffentlich( $punkt );
	$auth   = ekg_push_unb64( $auth );
	$paar ??= ekg_push_schluesselpaar();
	if ( ! $geraet || 16 !== strlen( $auth ) || ! $paar || strlen( $text ) > 3990 ) {
		return '';
	}
	$gemeinsam = openssl_pkey_derive( $geraet, $paar[0], 32 );
	if ( false === $gemeinsam ) {
		return '';
	}
	$salz  = $salz ?: random_bytes( 16 );
	$ikm   = hash_hkdf( 'sha256', $gemeinsam, 32, "WebPush: info\0" . $punkt . $paar[1], $auth );
	$cek   = hash_hkdf( 'sha256', $ikm, 16, "Content-Encoding: aes128gcm\0", $salz );
	$nonce = hash_hkdf( 'sha256', $ikm, 12, "Content-Encoding: nonce\0", $salz );
	$siegel = '';
	$inhalt = openssl_encrypt( $text . "\x02", 'aes-128-gcm', $cek, OPENSSL_RAW_DATA, $nonce, $siegel );
	return false === $inhalt ? '' : $salz . pack( 'N', 4096 ) . chr( 65 ) . $paar[1] . $inhalt . $siegel;
}

/**
 * Schlüssel der Website. Entsteht beim ersten Gebrauch, der geheime Teil liegt verschlüsselt in der Datenbank.
 * Geräte sind an ihn gebunden: Ein neuer Schlüssel bedeutet, dass sich alle neu anmelden müssen.
 *
 * @return array{oeffentlich: string, geheim: string} „geheim“ ist leer, wenn sich der Schlüssel nicht mehr lesen lässt (neue Salts in wp-config.php).
 */
function ekg_push_schluessel(): array {
	$s = get_option( 'ekg_push_schluessel' );
	if ( ! is_array( $s ) ) {
		$paar = ekg_push_schluesselpaar();
		$pem  = '';
		if ( ! $paar || ! openssl_pkey_export( $paar[0], $pem ) ) {
			return array( 'oeffentlich' => '', 'geheim' => '' );
		}
		add_option( 'ekg_push_schluessel', array( 'oeffentlich' => ekg_push_b64( $paar[1] ), 'geheim' => EKG_Krypt::verschluesseln( $pem ) ), '', false );
		$s = get_option( 'ekg_push_schluessel' );   // Bei zwei gleichzeitigen Aufrufen gilt der erste.
	}
	return array( 'oeffentlich' => (string) $s['oeffentlich'], 'geheim' => EKG_Krypt::entschluesseln( (string) $s['geheim'] ) );
}

/** Kopfzeile „Authorization“: weist die Website beim Push-Dienst aus. Gilt zwölf Stunden, je Dienst eine. */
function ekg_push_ausweis( string $adresse, array $schluessel ): string {
	$teile = wp_parse_url( $adresse );
	$ziel  = $teile['scheme'] . '://' . $teile['host'] . ( isset( $teile['port'] ) ? ':' . $teile['port'] : '' );
	$text  = ekg_push_b64( '{"typ":"JWT","alg":"ES256"}' ) . '.' . ekg_push_b64( (string) wp_json_encode( array( 'aud' => $ziel, 'exp' => time() + 12 * HOUR_IN_SECONDS, 'sub' => home_url( '/', 'https' ) ), JSON_UNESCAPED_SLASHES ) );
	$der   = '';
	if ( ! openssl_sign( $text, $der, $schluessel['geheim'], OPENSSL_ALGO_SHA256 ) ) {
		return '';
	}
	// OpenSSL liefert zwei Zahlen in DER-Form, verlangt sind zweimal genau 32 Byte.
	$laenge_r = ord( $der[3] );
	$r        = substr( $der, 4, $laenge_r );
	$s        = substr( $der, 6 + $laenge_r );
	$fest     = static fn( string $z ): string => str_pad( ltrim( $z, "\0" ), 32, "\0", STR_PAD_LEFT );
	return 'vapid t=' . $text . '.' . ekg_push_b64( $fest( $r ) . $fest( $s ) ) . ', k=' . $schluessel['oeffentlich'];
}

/** Die Push-Dienste der Browser. Nur an sie schickt die Website etwas, denn die Adresse kommt vom Gerät. Ein Punkt vorn erlaubt Unteradressen. */
function ekg_push_dienst_erlaubt( string $adresse ): bool {
	$t = wp_parse_url( $adresse );
	if ( apply_filters( 'ekg_push_adresse_erlaubt', false, $adresse ) ) {
		return true;
	}
	if ( 'https' !== ( $t['scheme'] ?? '' ) || empty( $t['host'] ) || isset( $t['port'] ) || isset( $t['user'] ) ) {
		return false;
	}
	$dienste = (array) apply_filters( 'ekg_push_dienste', array( 'fcm.googleapis.com', 'jmt17.google.com', '.push.services.mozilla.com', '.push.apple.com', '.notify.windows.com' ) );
	foreach ( $dienste as $d ) {
		if ( strtolower( $t['host'] ) === $d || ( '.' === $d[0] && str_ends_with( strtolower( $t['host'] ), $d ) ) ) {
			return true;
		}
	}
	return false;
}

/**
 * Schickt dieselbe Nachricht gleichzeitig an mehrere Geräte. Vorübergehende Fehler bekommen einen zweiten Versuch.
 *
 * @param object[] $abos mit adresse, p256dh und auth
 * @return int[] Antwort je Eintrag: 2xx angekommen, 404/410 abgemeldet, 0 nicht erreichbar, 400 ungültig
 */
function ekg_push_senden( array $abos, array $nachricht, int $versuche = 2 ): array {
	$schluessel = ekg_push_schluessel();
	$text       = (string) wp_json_encode( $nachricht, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES );
	$ausweise   = array();
	$anfragen   = array();
	$codes      = array_fill_keys( array_keys( $abos ), 400 );
	foreach ( $abos as $i => $a ) {
		$inhalt = ekg_push_dienst_erlaubt( $a->adresse ) ? ekg_push_verschluesseln( $text, $a->p256dh, $a->auth ) : '';
		if ( '' === $inhalt ) {
			continue;
		}
		$dienst         = wp_parse_url( $a->adresse, PHP_URL_HOST );
		$anfragen[ $i ] = array(
			'url'     => $a->adresse,
			'type'    => 'POST',
			'data'    => $inhalt,
			'headers' => array(
				'Authorization'    => $ausweise[ $dienst ] ??= ekg_push_ausweis( $a->adresse, $schluessel ),
				'Content-Type'     => 'application/octet-stream',
				'Content-Encoding' => 'aes128gcm',
				'TTL'              => (string) EKG_PUSH_GUELTIG,
				'Urgency'          => 'high',
			),
		);
	}
	while ( $anfragen && $versuche-- > 0 ) {
		$antworten = \WpOrg\Requests\Requests::request_multiple( $anfragen, array(
			'timeout'          => 10,
			'connect_timeout'  => 5,
			'follow_redirects' => false,
			'verify'           => ABSPATH . WPINC . '/certificates/ca-bundle.crt',
			'useragent'        => 'EKG-Push/' . EKG_PUSH_VERSION,
		) );
		foreach ( $antworten as $i => $r ) {
			$codes[ $i ] = $r instanceof \WpOrg\Requests\Response ? (int) $r->status_code : 0;
			if ( $codes[ $i ] && 429 !== $codes[ $i ] && $codes[ $i ] < 500 ) {
				unset( $anfragen[ $i ] );
			}
		}
	}
	return $codes;
}
