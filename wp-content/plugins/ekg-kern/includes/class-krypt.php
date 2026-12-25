<?php
defined( 'ABSPATH' ) || exit;

/**
 * Verschlüsselt Zugangsdaten (Postfach-Passwort, ChurchTools-Token), bevor sie in der Datenbank landen.
 * Der Schlüssel entsteht aus den Salts in wp-config.php. Ein Datenbank-Backup allein verrät damit nichts.
 * Ändern sich die Salts, müssen die Zugangsdaten neu eingetragen werden.
 */
final class EKG_Krypt {

	private static function schluessel(): string {
		return sodium_crypto_generichash( wp_salt( 'auth' ) . 'ekg-kern', '', SODIUM_CRYPTO_SECRETBOX_KEYBYTES );
	}

	public static function verschluesseln( string $klartext ): string {
		if ( '' === $klartext ) {
			return '';
		}
		$nonce = random_bytes( SODIUM_CRYPTO_SECRETBOX_NONCEBYTES );
		return 'v1:' . base64_encode( $nonce . sodium_crypto_secretbox( $klartext, $nonce, self::schluessel() ) );
	}

	public static function entschluesseln( string $wert ): string {
		$roh = str_starts_with( $wert, 'v1:' ) ? base64_decode( substr( $wert, 3 ), true ) : false;
		if ( false === $roh || strlen( $roh ) <= SODIUM_CRYPTO_SECRETBOX_NONCEBYTES ) {
			return '';
		}
		$klartext = sodium_crypto_secretbox_open(
			substr( $roh, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES ),
			substr( $roh, 0, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES ),
			self::schluessel()
		);
		return false === $klartext ? '' : $klartext;
	}
}
