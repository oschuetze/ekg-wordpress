<?php
defined( 'ABSPATH' ) || exit;

/** Lesender Zugriff auf ChurchTools. Es gibt bewusst nur GET. */
final class EKG_CT_Api {

	public static function optionen(): array {
		return wp_parse_args( (array) get_option( 'ekg_churchtools', array() ), array(
			'url'      => '',
			'token'    => '',        // verschlüsselt
			'kalender' => 0,
			'dienste'  => '',        // Nummern der Predigtdienste
			'dienste_orgel'        => null,   // Nummern der auslösenden Dienste; null = noch nicht ausgewählt, am Namen erkennen
			'dienste_musikteam'    => null,
			'dienste_musik'        => null,
			'dienste_kinderkirche' => null,
			'dienste_kirchencafe'  => null,
			'raum'     => '',        // Raum für neue Gottesdienste
			'raumarten' => '',       // Ressourcenarten, die Räume sind; leer = am Namen erkennen
			'monate'   => 12,
			'aktiv'    => false,
		) );
	}

	public static function bereit(): bool {
		$o = self::optionen();
		return $o['url'] && '' !== EKG_Krypt::entschluesseln( $o['token'] );
	}

	public static function link( string $pfad = '' ): string {
		return untrailingslashit( self::optionen()['url'] ) . $pfad;
	}

	/** @return array|WP_Error Vollständige Antwort als Feld. */
	public static function get( string $pfad, array $parameter = array(), int $wartezeit = 15 ) {
		if ( ! self::bereit() ) {
			return new WP_Error( 'ekg_ct_token', 'ChurchTools ist noch nicht eingerichtet, der Zugang fehlt.' );
		}
		$teile = array();
		foreach ( $parameter as $name => $wert ) {
			foreach ( (array) $wert as $w ) {
				$teile[] = rawurlencode( $name ) . ( is_array( $wert ) ? '[]' : '' ) . '=' . rawurlencode( (string) $w );
			}
		}
		$antwort = wp_remote_get( self::link( $pfad ) . ( $teile ? '?' . implode( '&', $teile ) : '' ), array(
			'timeout'     => $wartezeit,
			'redirection' => 0,   // der Token soll nie an eine andere Adresse gehen
			'headers'     => array( 'Accept' => 'application/json', 'Authorization' => 'Login ' . EKG_Krypt::entschluesseln( self::optionen()['token'] ) ),
		) );
		if ( is_wp_error( $antwort ) ) {
			return new WP_Error( 'ekg_ct_netz', 'ChurchTools ist nicht erreichbar.' );
		}
		$code  = (int) wp_remote_retrieve_response_code( $antwort );
		$daten = json_decode( wp_remote_retrieve_body( $antwort ), true );
		if ( 401 === $code || 403 === $code ) {
			return new WP_Error( 'ekg_ct_recht', 401 === $code ? 'ChurchTools lehnt den Token ab.' : 'Dem API-Benutzer fehlt ein Recht für ' . $pfad . '.', array( 'status' => $code ) );
		}
		if ( 200 !== $code || ! is_array( $daten ) ) {
			return new WP_Error( 'ekg_ct_antwort', 'Unerwartete Antwort von ChurchTools (HTTP ' . $code . ').' );
		}
		return $daten;
	}

	/** Liest alle Seiten einer Liste. Fehlt eine Seite, gilt die ganze Liste als fehlgeschlagen. */
	public static function liste( string $pfad, array $parameter = array() ) {
		$alle = array();
		for ( $seite = 1; $seite <= 50; $seite++ ) {
			$a = self::get( $pfad, $parameter + ( $seite > 1 ? array( 'page' => $seite ) : array() ) );
			if ( is_wp_error( $a ) ) {
				return $a;
			}
			if ( ! isset( $a['data'] ) || ! is_array( $a['data'] ) ) {
				return new WP_Error( 'ekg_ct_antwort', 'Unerwartete Antwort von ChurchTools.' );
			}
			$alle = array_merge( $alle, $a['data'] );
			if ( $seite >= (int) ( $a['meta']['pagination']['lastPage'] ?? 1 ) ) {
				return $alle;
			}
		}
		return new WP_Error( 'ekg_ct_antwort', 'ChurchTools liefert zu viele Einträge.' );
	}

	/** ISO-Zeit (UTC) in Ortszeit, wie die Termine sie speichern. */
	public static function ortszeit( ?string $iso ): string {
		$d = $iso ? date_create_immutable( $iso, new DateTimeZone( 'UTC' ) ) : false;
		return $d ? $d->setTimezone( wp_timezone() )->format( 'Y-m-d\TH:i' ) : '';
	}
}
