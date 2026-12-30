<?php
/** Wer bei neuen Anliegen Nachricht bekommt, per Mail (erst nach Bestätigung) oder als Push auf ein Gerät. Adressen liegen verschlüsselt und werden beim Abmelden sofort gelöscht. */
defined( 'ABSPATH' ) || exit;

const EKG_GE_FRIST_TAGE = 7;     // so lange gilt der Link zum Bestätigen
const EKG_GE_ABSTAND    = 600;   // Sekunden bis zur nächsten Mail an dieselbe Adresse, wenn jemand das Formular mehrfach abschickt

/** Schlüssel => Auswahl im Formular, Satzteil „Sie bekommen Nachricht …“, Mindestabstand in Sekunden. Etwas weniger als ein Tag, damit sich der Zeitpunkt nicht jeden Tag nach hinten schiebt. */
const EKG_GE_TAKTE = array(
	'sofort'       => array( 'Sofort bei jedem neuen Anliegen', 'sofort bei jedem neuen Anliegen', 0 ),
	'taeglich'     => array( 'Höchstens einmal am Tag', 'höchstens einmal am Tag', DAY_IN_SECONDS - 2 * HOUR_IN_SECONDS ),
	'woechentlich' => array( 'Einmal in der Woche', 'einmal in der Woche', WEEK_IN_SECONDS - 2 * HOUR_IN_SECONDS ),
);

function ekg_ge_doppelt( string $weg, string $adresse ): string {
	return hash_hmac( 'sha256', $weg . '|' . ( 'mail' === $weg ? strtolower( $adresse ) : $adresse ), wp_salt( 'auth' ) );
}

function ekg_ge_abo_auspacken( ?object $z ): ?object {
	if ( ! $z ) {
		return null;
	}
	$d        = json_decode( EKG_Krypt::entschluesseln( $z->daten ), true );
	$z->id    = (int) $z->id;
	$z->aktiv = (bool) $z->aktiv;
	$z->takt  = isset( EKG_GE_TAKTE[ $z->takt ] ) ? $z->takt : 'taeglich';
	$z->d     = ( is_array( $d ) ? $d : array() ) + array( 'mail' => '', 'token' => '', 'adresse' => '', 'p256dh' => '', 'auth' => '' );
	return $z;
}

function ekg_ge_abo_holen( string $spalte, string $wert ): ?object {
	global $wpdb;
	return ekg_ge_abo_auspacken( $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . ekg_ge_tabelle( 'abos' ) . " WHERE $spalte = %s", $wert ) ) );   // phpcs:ignore
}

function ekg_ge_abo_nach_token( string $token ): ?object {
	return ekg_ge_abo_holen( 'schluessel', hash( 'sha256', $token ) );
}

function ekg_ge_abo_nach_mail( string $mail ): ?object {
	return ekg_ge_abo_holen( 'doppelt', ekg_ge_doppelt( 'mail', $mail ) );
}

function ekg_ge_abo_nach_geraet( string $adresse ): ?object {
	return ekg_ge_abo_holen( 'doppelt', ekg_ge_doppelt( 'push', $adresse ) );
}

function ekg_ge_abo_loeschen( int $id ): void {
	$GLOBALS['wpdb']->delete( ekg_ge_tabelle( 'abos' ), array( 'id' => $id ) );
}

function ekg_ge_abo_anzahl( string $weg ): int {
	global $wpdb;
	return (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM ' . ekg_ge_tabelle( 'abos' ) . ' WHERE aktiv = 1 AND weg = %s', $weg ) );   // phpcs:ignore
}

/** Zeitpunkt des neuesten Anliegens. Was schon da ist, wenn sich jemand anmeldet, wird nicht gemeldet. */
function ekg_ge_neuestes(): int {
	return (int) $GLOBALS['wpdb']->get_var( 'SELECT MAX(online) FROM ' . ekg_ge_tabelle() . " WHERE stand = 'sichtbar'" );   // phpcs:ignore
}

/**
 * Anmeldung per Mail. Die Antwort an die Person ist immer gleich, damit niemand herausfindet, wer angemeldet ist.
 * Eine bestätigte Adresse bekommt die neue Häufigkeit erst nach einer Bestätigung, sonst könnte sie jeder ändern.
 */
function ekg_ge_mail_anmelden( string $mail, string $takt ): bool {
	global $wpdb;
	$abo = ekg_ge_abo_nach_mail( $mail );
	if ( $abo && (int) $abo->mail_am > time() - EKG_GE_ABSTAND ) {
		return true;
	}
	if ( $abo && $abo->aktiv ) {
		$wpdb->update( ekg_ge_tabelle( 'abos' ), array( 'mail_am' => time() ), array( 'id' => $abo->id ) );
		return ekg_ge_mail_schon_da( $abo, $takt );
	}
	$token = ekg_ge_token();
	$satz  = array( 'weg' => 'mail', 'takt' => $takt, 'aktiv' => 0, 'daten' => ekg_ge_einpacken( array( 'mail' => $mail, 'token' => $token ) ), 'schluessel' => hash( 'sha256', $token ), 'doppelt' => ekg_ge_doppelt( 'mail', $mail ), 'mail_am' => time(), 'eingang' => time() );
	$ok    = $abo ? false !== $wpdb->update( ekg_ge_tabelle( 'abos' ), $satz, array( 'id' => $abo->id ) ) : (bool) $wpdb->insert( ekg_ge_tabelle( 'abos' ), $satz );
	$abo   = ekg_ge_abo_nach_token( $token );
	if ( ! $ok || ! $abo ) {
		return false;
	}
	if ( ! ekg_ge_mail_bestaetigen( $abo ) ) {
		ekg_ge_abo_loeschen( $abo->id );
		return false;
	}
	return true;
}

function ekg_ge_abo_bestaetigen( object $abo, string $takt = '' ): void {
	$neu = isset( EKG_GE_TAKTE[ $takt ] ) ? array( 'takt' => $takt ) : array();
	$abo->takt = $neu['takt'] ?? $abo->takt;
	$GLOBALS['wpdb']->update( ekg_ge_tabelle( 'abos' ), $neu + ( $abo->aktiv ? array() : array( 'aktiv' => 1, 'gesehen' => ekg_ge_neuestes() ) ) + array( 'fehler' => 0 ), array( 'id' => $abo->id ) );
	$abo->aktiv = true;
}

/** Gerät anmelden oder die Häufigkeit ändern. */
function ekg_ge_geraet_speichern( string $adresse, string $p256dh, string $auth, string $takt ): void {
	global $wpdb;
	$abo   = ekg_ge_abo_nach_geraet( $adresse );
	$satz  = array( 'weg' => 'push', 'takt' => $takt, 'aktiv' => 1, 'daten' => ekg_ge_einpacken( compact( 'adresse', 'p256dh', 'auth' ) ) );
	$abo ? $wpdb->update( ekg_ge_tabelle( 'abos' ), $satz, array( 'id' => $abo->id ) )
		: $wpdb->insert( ekg_ge_tabelle( 'abos' ), $satz + array( 'schluessel' => hash( 'sha256', ekg_ge_token() ), 'doppelt' => ekg_ge_doppelt( 'push', $adresse ), 'eingang' => time(), 'gesehen' => ekg_ge_neuestes() ) );
}
