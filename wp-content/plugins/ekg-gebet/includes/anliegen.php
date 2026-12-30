<?php
/**
 * Anliegen. Text, Name und Kontakt liegen verschlüsselt in einer eigenen Tabelle, der geheime Link nur als Prüfsumme.
 * Stand: wartet > sichtbar oder abgelehnt, bei „nur für die Seelsorge“ wartet > gelesen. Nach der Frist („bis“) wird die Zeile gelöscht.
 */
defined( 'ABSPATH' ) || exit;

const EKG_GE_LAENGE         = 600;    // Zeichen, wenn die Gemeinde mitbetet
const EKG_GE_LAENGE_PRIVAT  = 3000;
const EKG_GE_LAENGE_DANK    = 300;

function ekg_ge_tabelle( string $name = 'anliegen' ): string {
	return $GLOBALS['wpdb']->prefix . 'ekg_gebet_' . $name;
}

add_action( 'init', static function (): void {
	if ( EKG_GEBET_VERSION === get_option( 'ekg_gebet_db' ) ) {
		return;
	}
	require_once ABSPATH . 'wp-admin/includes/upgrade.php';
	$satz = $GLOBALS['wpdb']->get_charset_collate();
	dbDelta( 'CREATE TABLE ' . ekg_ge_tabelle() . " (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  art varchar(10) NOT NULL,
  stand varchar(10) NOT NULL DEFAULT 'wartet',
  dank varchar(10) NOT NULL DEFAULT '',
  daten mediumtext NOT NULL,
  schluessel char(64) NOT NULL,
  gebete int(10) unsigned NOT NULL DEFAULT 0,
  gemeldet int(10) unsigned NOT NULL DEFAULT 0,
  mail_am int(10) unsigned NOT NULL DEFAULT 0,
  eingang int(10) unsigned NOT NULL DEFAULT 0,
  online int(10) unsigned NOT NULL DEFAULT 0,
  bis int(10) unsigned NOT NULL DEFAULT 0,
  PRIMARY KEY  (id),
  UNIQUE KEY schluessel (schluessel),
  KEY stand (stand,online)
) $satz" );
	dbDelta( 'CREATE TABLE ' . ekg_ge_tabelle( 'abos' ) . " (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  weg varchar(10) NOT NULL,
  takt varchar(12) NOT NULL,
  aktiv tinyint(1) NOT NULL DEFAULT 0,
  daten text NOT NULL,
  schluessel char(64) NOT NULL,
  doppelt char(64) NOT NULL,
  mail_am int(10) unsigned NOT NULL DEFAULT 0,
  eingang int(10) unsigned NOT NULL DEFAULT 0,
  gesehen int(10) unsigned NOT NULL DEFAULT 0,
  gesendet int(10) unsigned NOT NULL DEFAULT 0,
  fehler tinyint(3) unsigned NOT NULL DEFAULT 0,
  PRIMARY KEY  (id),
  UNIQUE KEY schluessel (schluessel),
  UNIQUE KEY doppelt (doppelt),
  KEY aktiv (aktiv,gesendet)
) $satz" );
	update_option( 'ekg_gebet_db', EKG_GEBET_VERSION );
} );

function ekg_ge_token(): string {
	return bin2hex( random_bytes( 20 ) );
}

function ekg_ge_einpacken( array $d ): string {
	return EKG_Krypt::verschluesseln( (string) wp_json_encode( $d, JSON_UNESCAPED_UNICODE ) );
}

/** Zahlen als Zahlen, dazu „d“ mit den entschlüsselten Angaben. „lesbar“ ist falsch, wenn sich die Salts geändert haben. */
function ekg_ge_auspacken( ?object $z ): ?object {
	if ( ! $z ) {
		return null;
	}
	foreach ( array( 'id', 'gebete', 'gemeldet', 'mail_am', 'eingang', 'online', 'bis' ) as $k ) {
		$z->$k = (int) $z->$k;
	}
	$d         = json_decode( EKG_Krypt::entschluesseln( $z->daten ), true );
	$z->lesbar = is_array( $d );
	$z->d      = ( $z->lesbar ? $d : array() ) + array( 'text' => '', 'name' => '', 'kontakt' => '', 'dank' => '', 'mail' => '', 'mail_ok' => false, 'token' => '' );
	return $z;
}

function ekg_ge_anliegen( int $id ): ?object {
	global $wpdb;
	return ekg_ge_auspacken( $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . ekg_ge_tabelle() . ' WHERE id = %d AND bis > %d', $id, time() ) ) );   // phpcs:ignore
}

function ekg_ge_anliegen_nach_token( string $token ): ?object {
	global $wpdb;
	return ekg_ge_auspacken( $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . ekg_ge_tabelle() . ' WHERE schluessel = %s AND bis > %d', hash( 'sha256', $token ), time() ) ) );   // phpcs:ignore
}

/** Was auf der Website steht, neueste zuerst. @return object[] */
function ekg_ge_sichtbare(): array {
	global $wpdb;
	$zeilen = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM ' . ekg_ge_tabelle() . " WHERE stand = 'sichtbar' AND bis > %d ORDER BY online DESC, id DESC", time() ) );   // phpcs:ignore
	return array_values( array_filter( array_map( 'ekg_ge_auspacken', $zeilen ), static fn( object $a ): bool => $a->lesbar ) );
}

/** Was zu lesen ist: neue Anliegen und Nachrichten der Absender, das Älteste zuerst. @return object[] */
function ekg_ge_wartende( bool $gemeinde, bool $pfarrer ): array {
	global $wpdb;
	$arten = array_merge( $gemeinde ? array( "( art = 'gemeinde' AND ( stand = 'wartet' OR ( stand = 'sichtbar' AND dank = 'wartet' ) ) )" ) : array(), $pfarrer ? array( "( art = 'pfarrer' AND stand = 'wartet' )" ) : array() );
	return $arten ? array_map( 'ekg_ge_auspacken', $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM ' . ekg_ge_tabelle() . ' WHERE bis > %d AND ( ' . implode( ' OR ', $arten ) . ' ) ORDER BY id', time() ) ) ) : array();   // phpcs:ignore
}

/** Speichert ein neues Anliegen und sagt den Zuständigen Bescheid. @return string Schlüssel des geheimen Links, leer bei einem Fehler */
function ekg_ge_anlegen( string $art, string $text, string $name = '', string $kontakt = '' ): string {
	global $wpdb;
	$token = ekg_ge_token();
	$ok    = $wpdb->insert( ekg_ge_tabelle(), array(
		'art'        => $art,
		'daten'      => ekg_ge_einpacken( array( 'text' => $text, 'name' => $name, 'kontakt' => 'pfarrer' === $art ? $kontakt : '' ) ),
		'schluessel' => hash( 'sha256', $token ),
		'eingang'    => time(),
		'bis'        => time() + (int) ekg_ge_o( 'wochen' ) * WEEK_IN_SECONDS,   // Die Zusage beim Abschicken gilt, auch wenn die Frist später geändert wird.
	) );
	if ( ! $ok ) {
		return '';
	}
	ekg_ge_mail_zustaendige( $art, 'Ein neues Gebetsanliegen wartet' );
	return $token;
}

/** Ändert Spalten und Angaben eines Anliegens. */
function ekg_ge_aendern( object $a, array $spalten, array $daten = array() ): void {
	if ( $daten ) {
		$a->d             = $daten + $a->d;
		$spalten['daten'] = ekg_ge_einpacken( $a->d );
	}
	$GLOBALS['wpdb']->update( ekg_ge_tabelle(), $spalten, array( 'id' => $a->id ) );
	foreach ( $spalten as $k => $w ) {
		$a->$k = $w;
	}
}

/** Die ursprüngliche Fassung wird dabei überschrieben, sie wird nicht mehr gebraucht. */
function ekg_ge_veroeffentlichen( object $a, string $text ): void {
	ekg_ge_aendern( $a, array( 'stand' => 'sichtbar', 'online' => $a->online ?: time() ), array( 'text' => $text ) );
	ekg_ge_wecken();
}

function ekg_ge_loeschen( int $id ): void {
	$GLOBALS['wpdb']->delete( ekg_ge_tabelle(), array( 'id' => $id ) );
}

/** Zählt ein Gebet dazu oder zieht es wieder ab. In einem Schritt, damit bei gleichzeitigen Aufrufen keins verloren geht. */
function ekg_ge_zaehlen( int $id, int $wie ): bool {
	global $wpdb;
	return (bool) $wpdb->query( $wpdb->prepare( 'UPDATE ' . ekg_ge_tabelle() . ' SET gebete = ' . ( $wie > 0 ? 'gebete + 1' : 'IF( gebete > 0, gebete - 1, 0 )' ) . " WHERE id = %d AND stand = 'sichtbar' AND bis > %d", $id, time() ) );   // phpcs:ignore
}

/* ---------- Welches Gerät hat wofür gebetet? ---------- */

const EKG_GE_COOKIE = 'ekg_gebetet';

function ekg_ge_marke( int $id ): string {
	return $id . '.' . substr( hash_hmac( 'sha256', 'gebetet|' . $id, wp_salt( 'nonce' ) ), 0, 16 );
}

/** Nummern der Anliegen, für die auf diesem Gerät gebetet wurde. Es steht nur im Cookie des Geräts, nicht in der Datenbank. @return int[] */
function ekg_ge_gebetet(): array {
	$ids = array();
	foreach ( explode( '_', is_string( $_COOKIE[ EKG_GE_COOKIE ] ?? null ) ? substr( $_COOKIE[ EKG_GE_COOKIE ], 0, 4000 ) : '' ) as $marke ) {
		$id = (int) $marke;
		if ( $id && hash_equals( ekg_ge_marke( $id ), $marke ) ) {
			$ids[] = $id;
		}
	}
	return array_values( array_unique( $ids ) );
}

function ekg_ge_gebetet_merken( array $ids ): void {
	$ids  = array_slice( array_values( array_intersect( $ids, array_column( ekg_ge_sichtbare(), 'id' ) ) ), -120 );   // Gelöschte fallen heraus, der Cookie bleibt klein.
	$wert = implode( '_', array_map( 'ekg_ge_marke', $ids ) );
	setcookie( EKG_GE_COOKIE, $wert, array( 'expires' => $ids ? time() + 12 * WEEK_IN_SECONDS : 1, 'path' => COOKIEPATH ?: '/', 'secure' => is_ssl(), 'httponly' => true, 'samesite' => 'Lax' ) );
	$_COOKIE[ EKG_GE_COOKIE ] = $wert;
}

/* ---------- Auskunft und Löschung über „Personenbezogene Daten“ ---------- */

/** Anliegen, bei denen diese Mailadresse steht. Die Angaben sind verschlüsselt, deshalb werden alle durchgesehen. @return object[] */
function ekg_ge_anliegen_der_adresse( string $mail ): array {
	$alle = array_map( 'ekg_ge_auspacken', $GLOBALS['wpdb']->get_results( 'SELECT * FROM ' . ekg_ge_tabelle() ) );   // phpcs:ignore
	return array_values( array_filter( $alle, static fn( object $a ): bool => '' !== $mail && ( 0 === strcasecmp( $a->d['mail'], $mail ) || false !== stripos( $a->d['kontakt'], $mail ) ) ) );
}

add_filter( 'wp_privacy_personal_data_exporters', static fn( array $e ): array => $e + array( 'ekg-gebet' => array( 'exporter_friendly_name' => 'Gebetsanliegen', 'callback' => static function ( string $mail ): array {
	$daten = array();
	foreach ( ekg_ge_anliegen_der_adresse( $mail ) as $a ) {
		$daten[] = array( 'group_id' => 'ekg-gebet', 'group_label' => 'Gebetsanliegen', 'item_id' => 'anliegen-' . $a->id, 'data' => array(
			array( 'name' => 'Geschickt am', 'value' => ekg_zeitpunkt( $a->eingang ) ),
			array( 'name' => 'Anliegen', 'value' => $a->d['text'] ),
			array( 'name' => 'Name', 'value' => $a->d['name'] ),
			array( 'name' => 'Kontakt', 'value' => $a->d['kontakt'] ?: $a->d['mail'] ),
			array( 'name' => 'Wird gelöscht am', 'value' => ekg_zeitpunkt( $a->bis ) ),
		) );
	}
	$abo = ekg_ge_abo_nach_mail( $mail );
	if ( $abo ) {
		$daten[] = array( 'group_id' => 'ekg-gebet', 'group_label' => 'Gebetsanliegen', 'item_id' => 'abo-' . $abo->id, 'data' => array(
			array( 'name' => 'Nachricht bei neuen Anliegen', 'value' => EKG_GE_TAKTE[ $abo->takt ][0] . ( $abo->aktiv ? '' : ' (noch nicht bestätigt)' ) ),
			array( 'name' => 'Angemeldet am', 'value' => ekg_zeitpunkt( (int) $abo->eingang ) ),
		) );
	}
	return array( 'data' => $daten, 'done' => true );
} ) ) );
add_filter( 'wp_privacy_personal_data_erasers', static fn( array $e ): array => $e + array( 'ekg-gebet' => array( 'eraser_friendly_name' => 'Gebetsanliegen', 'callback' => static function ( string $mail ): array {
	$liste = ekg_ge_anliegen_der_adresse( $mail );
	array_map( static fn( object $a ) => ekg_ge_loeschen( $a->id ), $liste );
	$abo = ekg_ge_abo_nach_mail( $mail );
	if ( $abo ) {
		ekg_ge_abo_loeschen( $abo->id );
	}
	return array( 'items_removed' => $liste || $abo, 'items_retained' => false, 'messages' => array(), 'done' => true );
} ) ) );
