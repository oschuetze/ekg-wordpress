<?php
defined( 'ABSPATH' ) || exit;

/** Feld => [Beschriftung, Hilfe] */
function ekg_spenden_felder(): array {
	return array(
		'twingle' => array( 'Adresse des Twingle-Formulars', 'Beginnt mit https://spenden.twingle.de/ und endet auf /widget. Sie steht bei Twingle im Einbettungscode. Leer = kein Online-Formular.' ),
		'inhaber' => array( 'Kontoinhaber', '' ),
		'bank'    => array( 'Bank', '' ),
		'iban'    => array( 'IBAN', 'Wird beim Speichern geprüft.' ),
		'bic'     => array( 'BIC', '' ),
		'bar'     => array( 'Hinweis zur Barzahlung', 'z. B. wo und wann. Leer = kein Hinweis.' ),
	);
}

add_filter( 'ekg_gemeinde_abschnitte', static fn( array $a ): array => array( 'spenden' => array_keys( ekg_spenden_felder() ) ) + $a );
add_action( 'init', static fn() => ekg_abschnitt_startwerte( 'ekg_spenden', 'spenden', array_keys( ekg_spenden_felder() ) ), 12 );

function ekg_spenden_daten(): array {
	$d = array_map( 'strval', (array) get_option( 'ekg_spenden', array() ) ) + array_fill_keys( array_keys( ekg_spenden_felder() ), '' );
	$d['twingle'] = ekg_twingle_adresse( $d['twingle'] );
	$d['iban']    = ekg_iban( $d['iban'] );
	return $d;
}

/** Nur Adressen von Twingle, damit nie ein fremdes Formular in der Spendenseite steht. */
function ekg_twingle_adresse( string $url ): string {
	$url = trim( $url );
	return preg_match( '~^https://spenden\.twingle\.de/[A-Za-z0-9/_.\-]+$~', $url ) ? $url : '';
}

/** Prüft eine IBAN (Prüfsumme nach ISO 13616) und liefert sie in Viererblöcken, leer bei Fehlern. */
function ekg_iban( string $iban ): string {
	$iban = strtoupper( preg_replace( '/\s+/', '', $iban ) );
	if ( ! preg_match( '/^[A-Z]{2}\d{2}[A-Z0-9]{11,30}$/', $iban ) || ( str_starts_with( $iban, 'DE' ) && 22 !== strlen( $iban ) ) ) {
		return '';
	}
	$rest = 0;
	foreach ( str_split( substr( $iban, 4 ) . substr( $iban, 0, 4 ) ) as $z ) {
		$rest = (int) ( ( $rest . ( ctype_digit( $z ) ? $z : ord( $z ) - 55 ) ) ) % 97;
	}
	return 1 === $rest ? trim( chunk_split( $iban, 4, ' ' ) ) : '';
}

/** Bankverbindung als Text, auch für andere Plugins wie die Anmeldungen. */
function ekg_spenden_konto_text(): string {
	$d = ekg_spenden_daten();
	return $d['iban'] ? implode( "\n", array_filter( array( $d['inhaber'], $d['bank'], 'IBAN ' . $d['iban'], $d['bic'] ? 'BIC ' . $d['bic'] : '' ) ) ) : '';
}

/** Zweck eines Spendenprojekts: steht im Block „Spendenknopf“ auf der Seite des Projekts. */
function ekg_spenden_zweck( int $seite ): string {
	$zweck  = '';
	$suchen = static function ( array $bloecke ) use ( &$suchen, &$zweck ): void {
		foreach ( $bloecke as $b ) {
			if ( 'ekg/spendenknopf' === $b['blockName'] && '' === $zweck ) {
				$zweck = trim( (string) ( $b['attrs']['zweck'] ?? '' ) );
			}
			$suchen( $b['innerBlocks'] );
		}
	};
	$post = get_post( $seite );
	if ( $post && 'publish' === $post->post_status && ! $post->post_password ) {
		$suchen( parse_blocks( $post->post_content ) );
	}
	return $zweck;
}

add_filter( 'ekg_bausteine', static function ( array $b ): array {
	$b['spenden'] = array( 'seite' => array(
		'pfad'   => 'spenden',
		'titel'  => 'Spenden',
		'text'   => 'So können Sie die Arbeit der Kirchengemeinde unterstützen.',
		'inhalt' => '<!-- wp:heading --><h2 class="wp-block-heading">Online spenden</h2><!-- /wp:heading --><!-- wp:ekg/spendenformular /--><!-- wp:heading --><h2 class="wp-block-heading">Überweisen</h2><!-- /wp:heading --><!-- wp:ekg/bankverbindung /-->',
	) );
	return $b;
} );
