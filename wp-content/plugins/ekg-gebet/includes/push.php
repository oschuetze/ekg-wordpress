<?php
/**
 * Push bei neuen Anliegen. Verschlüsselung und Zustellung kommen aus EKG Push, ohne dieses Plugin gibt es nur Mails.
 * Ein Browser hat je Website nur eine Push-Adresse. Beide Plugins speichern sie getrennt, und keins schaltet dem anderen etwas ab.
 */
defined( 'ABSPATH' ) || exit;

function ekg_ge_push_da(): bool {
	return function_exists( 'ekg_push_dienst_url' ) && '' !== ekg_push_schluessel()['geheim'];
}

/** Angaben für gebet.js. */
function ekg_ge_push_huelle(): string {
	return ekg_ge_push_da() ? '<div data-push data-rest="' . esc_url( rest_url( 'ekg-gebet/v1/geraet' ) ) . '" data-schluessel="' . esc_attr( ekg_push_schluessel()['oeffentlich'] ) . '" data-dienst="' . esc_url( ekg_push_dienst_url() ) . '" hidden></div>' : '';
}

add_action( 'rest_api_init', static function (): void {
	$adresse = array( 'type' => 'string', 'required' => true, 'maxLength' => 2000 );
	$weg     = static fn( string $weg, callable $tun, array $args = array() ) => register_rest_route( 'ekg-gebet/v1', $weg, array( 'methods' => 'POST', 'callback' => $tun, 'permission_callback' => '__return_true', 'args' => array( 'adresse' => $adresse ) + $args ) );
	$weg( '/geraet', 'ekg_ge_rest_geraet', array(
		'p256dh' => array( 'type' => 'string', 'required' => true, 'pattern' => '^[A-Za-z0-9_-]{87}=?$' ),
		'auth'   => array( 'type' => 'string', 'required' => true, 'pattern' => '^[A-Za-z0-9_-]{22}(==)?$' ),
		'takt'   => array( 'type' => 'string', 'required' => true, 'enum' => array_keys( EKG_GE_TAKTE ) ),
	) );
	$weg( '/geraet/stand', static function ( WP_REST_Request $r ): array {
		$abo = ekg_ge_abo_nach_geraet( $r['adresse'] );
		return array( 'an' => (bool) $abo, 'takt' => $abo ? $abo->takt : '' );
	} );
	$weg( '/geraet/aus', static function ( WP_REST_Request $r ): array {
		$abo = ekg_ge_abo_nach_geraet( $r['adresse'] );
		if ( $abo ) {
			ekg_ge_abo_loeschen( $abo->id );
		}
		return array( 'an' => false, 'behalten' => ekg_ge_push_da() && ekg_push_abo( $r['adresse'] ) );   // EKG Push benutzt dieselbe Adresse noch
	} );
} );

function ekg_ge_rest_geraet( WP_REST_Request $r ) {
	$fehler = static fn( string $text, int $status = 400 ) => new WP_Error( 'ekg_gebet', $text, array( 'status' => $status ) );
	if ( ! ekg_ge_offen() || ! ekg_ge_push_da() ) {
		return $fehler( 'Push-Nachrichten sind zurzeit nicht möglich.' );
	}
	if ( ! ekg_push_dienst_erlaubt( $r['adresse'] ) ) {
		return $fehler( 'Der Benachrichtigungsdienst dieses Browsers wird nicht unterstützt. Bitte einen anderen Browser versuchen.' );
	}
	if ( ekg_kontakt_grenze_erreicht( 'push', EKG_PUSH_PRO_STUNDE ) ) {
		return $fehler( 'Gerade melden sich über diesen Internetanschluss sehr viele an. Bitte in einer Stunde noch einmal versuchen.', 429 );
	}
	if ( ! ekg_ge_abo_nach_geraet( $r['adresse'] ) ) {
		// Die Begrüßung zeigt, dass es klappt, und hält erfundene Adressen fern.
		$code = ekg_push_senden( array( (object) array( 'adresse' => $r['adresse'], 'p256dh' => $r['p256dh'], 'auth' => $r['auth'] ) ), array( 'titel' => 'Füreinander beten', 'text' => 'Ab jetzt melden wir uns hier bei neuen Gebetsanliegen.', 'bild' => '', 'url' => ekg_ge_seite(), 'icon' => (string) get_site_icon_url( 192 ), 'marke' => 'ekg-gebet' ), 1 )[0];
		if ( $code < 200 || $code >= 300 ) {
			return $fehler( 'Der Benachrichtigungsdienst des Browsers hat nicht geantwortet (Fehler ' . $code . '). Bitte später noch einmal versuchen.', 502 );
		}
	}
	ekg_ge_geraet_speichern( $r['adresse'], $r['p256dh'], $r['auth'], $r['takt'] );
	return array( 'an' => true, 'takt' => $r['takt'] );
}

/** Wer die Push-Nachrichten der Website ausschaltet, behält die bei neuen Anliegen. */
add_filter( 'ekg_push_geraet_gebraucht', static fn( bool $ja, string $adresse ): bool => $ja || (bool) ekg_ge_abo_nach_geraet( $adresse ), 10, 2 );

/** Der Browser hat dem Gerät eine neue Adresse gegeben. */
add_filter( 'ekg_push_adresse_gewechselt', static function ( bool $ja, string $bisher, array $neu ): bool {
	$abo = ekg_ge_abo_nach_geraet( $bisher );
	if ( ! $abo ) {
		return $ja;
	}
	if ( $bisher !== $neu['adresse'] && ekg_ge_abo_nach_geraet( $neu['adresse'] ) ) {
		ekg_ge_abo_loeschen( $abo->id );
	} else {
		$GLOBALS['wpdb']->update( ekg_ge_tabelle( 'abos' ), array( 'daten' => ekg_ge_einpacken( $neu ), 'doppelt' => ekg_ge_doppelt( 'push', $neu['adresse'] ) ), array( 'id' => $abo->id ) );
	}
	return true;
}, 10, 3 );
