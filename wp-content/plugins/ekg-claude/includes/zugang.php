<?php
/**
 * Verbindungen zwischen einem WordPress-Konto und Claude.
 *
 * Eine Verbindung gehört genau einer Person und öffnet nur die Schnittstelle dieses Plugins, nicht die Verwaltung und nicht die übrige
 * REST-Schnittstelle. Gespeichert sind nur Prüfsummen der Schlüssel, je Verbindung in einem Feld „_ekg_claude_KENNUNG“ am Benutzerkonto.
 * Ein Schlüssel hat die Form BENUTZER.KENNUNG.GEHEIMNIS.
 */
defined( 'ABSPATH' ) || exit;

const EKG_CLAUDE_FELD      = '_ekg_claude_';
const EKG_CLAUDE_ZUGRIFF   = HOUR_IN_SECONDS;
const EKG_CLAUDE_ERNEUERN  = 90 * DAY_IN_SECONDS;

add_filter( 'ekg_abschnitte', static fn( array $a ): array => $a + array( 'claude' => array(
	'name'       => 'Mit Claude schreiben',
	'text'       => 'Das eigene Konto mit dem KI-Assistenten Claude verbinden und dort Inhalte verfassen. Sie landen immer unter „Zur Freigabe“.',
	'vorgabe'    => array( 'ekg_freigabe' ),
	'je_bereich' => true,
	'seite'      => 'ekg-claude',
) ) );

function ekg_claude_darf( int $person ): bool {
	return user_can( $person, ekg_abschnitt_recht( 'claude' ) ) && user_can( $person, 'edit_posts' );
}

/** Ändert sich das Passwort, gelten alle Verbindungen der Person nicht mehr. */
function ekg_claude_passwortstand( int $person ): string {
	return wp_hash( 'ekg_claude|' . ( get_userdata( $person )->user_pass ?? '' ) );
}

/** Schreibt neue Schlüssel in die Verbindung und liefert sie im Klartext, das einzige Mal. */
function ekg_claude_schluessel_ausgeben( int $person, string $kennung, array $verbindung ): array {
	$zugriff    = bin2hex( random_bytes( 32 ) );
	$erneuern   = bin2hex( random_bytes( 32 ) );
	$verbindung = array(
		'zugriff'      => hash( 'sha256', $zugriff ),
		'zugriff_bis'  => time() + EKG_CLAUDE_ZUGRIFF,
		'erneuern'     => hash( 'sha256', $erneuern ),
		'erneuern_bis' => time() + EKG_CLAUDE_ERNEUERN,
		'vorher'       => $verbindung['erneuern'] ?? '',
		'zuletzt'      => time(),
	) + $verbindung;
	update_user_meta( $person, EKG_CLAUDE_FELD . $kennung, $verbindung );
	return array(
		'access_token'  => "$person.$kennung.$zugriff",
		'token_type'    => 'Bearer',
		'expires_in'    => EKG_CLAUDE_ZUGRIFF,
		'refresh_token' => "$person.$kennung.$erneuern",
	);
}

function ekg_claude_verbindung_anlegen( int $person ): array {
	return ekg_claude_schluessel_ausgeben( $person, bin2hex( random_bytes( 8 ) ), array( 'seit' => time(), 'passwort' => ekg_claude_passwortstand( $person ) ) );
}

/** Zerlegt einen Schlüssel und holt die Verbindung dazu, wenn sie noch gilt. @return array{0:int,1:string,2:string,3:array}|null */
function ekg_claude_verbindung_zu( string $schluessel ): ?array {
	if ( ! preg_match( '/^(\d{1,20})\.([0-9a-f]{16})\.([0-9a-f]{64})$/', $schluessel, $t ) ) {
		return null;
	}
	$person     = (int) $t[1];
	$verbindung = get_user_meta( $person, EKG_CLAUDE_FELD . $t[2], true );
	if ( ! is_array( $verbindung ) || ! hash_equals( (string) $verbindung['passwort'], ekg_claude_passwortstand( $person ) ) || ! ekg_claude_darf( $person ) ) {
		return null;
	}
	return array( $person, $t[2], hash( 'sha256', $t[3] ), $verbindung );
}

/** Nummer der Person zu einem gültigen Zugriffsschlüssel, sonst 0. */
function ekg_claude_person( string $schluessel ): int {
	$v = ekg_claude_verbindung_zu( $schluessel );
	return $v && hash_equals( $v[3]['zugriff'], $v[2] ) && time() < $v[3]['zugriff_bis'] ? $v[0] : 0;
}

/**
 * Tauscht einen Erneuerungsschlüssel gegen neue Schlüssel. Jeder gilt einmal.
 * Der letzte davor gilt noch zwei Minuten, falls die Antwort unterwegs verloren ging. Taucht er später wieder auf, hat ihn vielleicht
 * jemand abgefangen, dann endet die Verbindung.
 */
function ekg_claude_erneuern( string $schluessel ): ?array {
	$v = ekg_claude_verbindung_zu( $schluessel );
	if ( ! $v || time() >= $v[3]['erneuern_bis'] ) {
		return null;
	}
	[ $person, $kennung, $summe, $verbindung ] = $v;
	$wiederholt = '' !== $verbindung['vorher'] && hash_equals( $verbindung['vorher'], $summe );
	if ( ! hash_equals( $verbindung['erneuern'], $summe ) && ! ( $wiederholt && time() - $verbindung['zuletzt'] < 2 * MINUTE_IN_SECONDS ) ) {
		if ( $wiederholt ) {
			ekg_claude_trennen( $person, $kennung );
		}
		return null;
	}
	return ekg_claude_schluessel_ausgeben( $person, $kennung, $verbindung );
}

function ekg_claude_trennen( int $person, string $kennung ): void {
	delete_user_meta( $person, EKG_CLAUDE_FELD . $kennung );
}

/** Verbindungen einer Person, die noch benutzbar sind. Abgelaufene räumt der Aufruf weg. @return array<string, array> */
function ekg_claude_verbindungen( int $person ): array {
	$liste = array();
	foreach ( get_user_meta( $person ) ?: array() as $feld => $werte ) {
		if ( ! str_starts_with( $feld, EKG_CLAUDE_FELD ) ) {
			continue;
		}
		$kennung = substr( $feld, strlen( EKG_CLAUDE_FELD ) );
		$v       = maybe_unserialize( $werte[0] );
		if ( ! is_array( $v ) || time() >= $v['erneuern_bis'] || ! hash_equals( $v['passwort'], ekg_claude_passwortstand( $person ) ) ) {
			ekg_claude_trennen( $person, $kennung );
			continue;
		}
		$liste[ $kennung ] = $v;
	}
	return $liste;
}
