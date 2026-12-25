<?php
defined( 'ABSPATH' ) || exit;

/**
 * Verschlüsselt Zugangsschlüssel (Tokens, App-Geheimnisse), bevor sie in der Datenbank landen.
 * Der Schlüssel wird aus den Salts in wp-config.php abgeleitet. Ein Datenbank-Backup allein
 * verrät damit keine Tokens. Ändern sich die Salts, muss man die Konten neu verbinden.
 */
final class EKG_Social_Crypt {

	private static function key(): string {
		return sodium_crypto_generichash( wp_salt( 'auth' ) . 'ekg-social', '', SODIUM_CRYPTO_SECRETBOX_KEYBYTES );
	}

	public static function encrypt( string $plain ): string {
		if ( '' === $plain ) {
			return '';
		}
		$nonce = random_bytes( SODIUM_CRYPTO_SECRETBOX_NONCEBYTES );
		return 'v1:' . base64_encode( $nonce . sodium_crypto_secretbox( $plain, $nonce, self::key() ) );
	}

	public static function decrypt( string $stored ): string {
		if ( ! str_starts_with( $stored, 'v1:' ) ) {
			return '';
		}
		$raw = base64_decode( substr( $stored, 3 ), true );
		if ( false === $raw || strlen( $raw ) <= SODIUM_CRYPTO_SECRETBOX_NONCEBYTES ) {
			return '';
		}
		$plain = sodium_crypto_secretbox_open(
			substr( $raw, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES ),
			substr( $raw, 0, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES ),
			self::key()
		);
		return false === $plain ? '' : $plain;
	}
}
