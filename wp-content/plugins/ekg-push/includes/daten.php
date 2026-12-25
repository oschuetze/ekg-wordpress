<?php
/**
 * Zwei Tabellen: angemeldete Geräte und verschickte Nachrichten.
 * Zu einem Gerät stehen dort nur die Adresse beim Push-Dienst, zwei Schlüssel, die gewählten Bereiche und das Datum, kein Name und keine IP-Adresse.
 */
defined( 'ABSPATH' ) || exit;

function ekg_push_tabelle( string $art ): string {
	return $GLOBALS['wpdb']->prefix . 'ekg_push_' . $art;
}

add_action( 'init', static function (): void {
	if ( EKG_PUSH_VERSION === get_option( 'ekg_push_db' ) ) {
		return;
	}
	require_once ABSPATH . 'wp-admin/includes/upgrade.php';
	$zeichen = $GLOBALS['wpdb']->get_charset_collate();
	dbDelta( 'CREATE TABLE ' . ekg_push_tabelle( 'abos' ) . " (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  kennung char(64) NOT NULL,
  adresse text NOT NULL,
  p256dh varchar(100) NOT NULL,
  auth varchar(40) NOT NULL,
  bereiche text NOT NULL,
  seit datetime NOT NULL,
  PRIMARY KEY  (id),
  UNIQUE KEY kennung (kennung)
) $zeichen" );
	dbDelta( 'CREATE TABLE ' . ekg_push_tabelle( 'nachrichten' ) . " (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  inhalt bigint(20) unsigned NOT NULL,
  autor bigint(20) unsigned NOT NULL,
  zeit datetime NOT NULL,
  titel text NOT NULL,
  text text NOT NULL,
  bild text NOT NULL,
  bereiche text NOT NULL,
  letzte bigint(20) unsigned NOT NULL DEFAULT 0,
  bis bigint(20) unsigned NOT NULL DEFAULT 0,
  gesendet int(10) unsigned NOT NULL DEFAULT 0,
  weg int(10) unsigned NOT NULL DEFAULT 0,
  fehler int(10) unsigned NOT NULL DEFAULT 0,
  fertig tinyint(1) NOT NULL DEFAULT 0,
  PRIMARY KEY  (id),
  KEY inhalt (inhalt)
) $zeichen" );
	update_option( 'ekg_push_db', EKG_PUSH_VERSION );
} );

/** Bereiche stehen als „,kirchengemeinde,kita-sonnenschein,“ in einem Feld, damit LIKE sie eindeutig findet. */
function ekg_push_liste( array $slugs ): string {
	return $slugs ? ',' . implode( ',', $slugs ) . ',' : '';
}

/** @return string[] nur Bereiche, die es gibt */
function ekg_push_bereiche( $wahl ): array {
	$alle = array_merge( array( EKG_HAUPTBEREICH ), array_keys( ekg_weitere_bereiche() ) );
	return array_values( array_intersect( $alle, array_map( 'strval', array_filter( (array) $wahl, 'is_scalar' ) ) ) );
}

/** SQL-Bedingung „Gerät möchte von mindestens einem dieser Bereiche hören“. */
function ekg_push_wo( array $bereiche ): string {
	global $wpdb;
	return $bereiche ? '(' . implode( ' OR ', array_map( static fn( string $b ): string => $wpdb->prepare( 'bereiche LIKE %s', '%' . $wpdb->esc_like( ",$b," ) . '%' ), $bereiche ) ) . ')' : '0';
}

function ekg_push_anzahl( ?array $bereiche = null ): int {
	return (int) $GLOBALS['wpdb']->get_var( 'SELECT COUNT(*) FROM ' . ekg_push_tabelle( 'abos' ) . ( null === $bereiche ? '' : ' WHERE ' . ekg_push_wo( $bereiche ) ) );   // phpcs:ignore
}

function ekg_push_kennung( string $adresse ): string {
	return hash( 'sha256', $adresse );
}

function ekg_push_abo( string $adresse ): ?object {
	global $wpdb;
	return $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . ekg_push_tabelle( 'abos' ) . ' WHERE kennung = %s', ekg_push_kennung( $adresse ) ) );   // phpcs:ignore
}

/** Neues Gerät oder geänderte Auswahl. Die Nummer eines bekannten Geräts bleibt, damit es mitten im Versand nichts doppelt bekommt. */
function ekg_push_abo_speichern( string $adresse, string $p256dh, string $auth, array $bereiche ): void {
	global $wpdb;
	$wpdb->query( $wpdb->prepare(   // phpcs:ignore
		'INSERT INTO ' . ekg_push_tabelle( 'abos' ) . ' (kennung, adresse, p256dh, auth, bereiche, seit) VALUES (%s, %s, %s, %s, %s, %s) ON DUPLICATE KEY UPDATE p256dh = VALUES(p256dh), auth = VALUES(auth), bereiche = VALUES(bereiche)',
		ekg_push_kennung( $adresse ), $adresse, $p256dh, $auth, ekg_push_liste( $bereiche ), current_time( 'mysql' )
	) );
}

function ekg_push_abo_loeschen( string $adresse ): void {
	$GLOBALS['wpdb']->delete( ekg_push_tabelle( 'abos' ), array( 'kennung' => ekg_push_kennung( $adresse ) ) );
}

/** Nachrichten zu einem Inhalt oder die letzten überhaupt, neueste zuerst. */
function ekg_push_nachrichten( int $inhalt = 0, int $anzahl = 5 ): array {
	global $wpdb;
	return $wpdb->get_results( 'SELECT * FROM ' . ekg_push_tabelle( 'nachrichten' ) . ( $inhalt ? $wpdb->prepare( ' WHERE inhalt = %d', $inhalt ) : '' ) . $wpdb->prepare( ' ORDER BY id DESC LIMIT %d', $anzahl ) );   // phpcs:ignore
}
