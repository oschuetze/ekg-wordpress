<?php
/**
 * Abonnements. Gespeichert sind Adresse, Zeitpunkt von Anmeldung und Bestätigung und die Herkunft, alles verschlüsselt.
 * Wer sich abmeldet, wird sofort gelöscht. Unbestätigte Anmeldungen verschwinden nach sieben Tagen.
 */
defined( 'ABSPATH' ) || exit;

const EKG_NL_FRIST_TAGE = 7;     // so lange gilt der Link zum Bestätigen
const EKG_NL_ABSTAND    = 600;   // Sekunden bis zur nächsten Mail an dieselbe Adresse, wenn jemand das Formular mehrfach abschickt

function ekg_nl_tabelle( string $name = 'abos' ): string {
	return $GLOBALS['wpdb']->prefix . 'ekg_newsletter_' . $name;
}

add_action( 'init', static function (): void {
	if ( EKG_NEWSLETTER_VERSION === get_option( 'ekg_newsletter_db' ) ) {
		return;
	}
	require_once ABSPATH . 'wp-admin/includes/upgrade.php';
	$satz = $GLOBALS['wpdb']->get_charset_collate();
	dbDelta( 'CREATE TABLE ' . ekg_nl_tabelle() . " (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  liste varchar(60) NOT NULL,
  aktiv tinyint(1) NOT NULL DEFAULT 0,
  daten text NOT NULL,
  schluessel char(64) NOT NULL,
  doppelt char(64) NOT NULL,
  mail_am int(10) unsigned NOT NULL DEFAULT 0,
  eingang int(10) unsigned NOT NULL DEFAULT 0,
  PRIMARY KEY  (id),
  UNIQUE KEY schluessel (schluessel),
  UNIQUE KEY doppelt (doppelt),
  KEY liste (liste,aktiv)
) $satz" );
	dbDelta( 'CREATE TABLE ' . ekg_nl_tabelle( 'post' ) . " (
  ausgabe bigint(20) unsigned NOT NULL,
  abo bigint(20) unsigned NOT NULL,
  stand varchar(10) NOT NULL DEFAULT 'offen',
  versuche tinyint(3) unsigned NOT NULL DEFAULT 0,
  ab int(10) unsigned NOT NULL DEFAULT 0,
  zeit int(10) unsigned NOT NULL DEFAULT 0,
  PRIMARY KEY  (ausgabe,abo),
  KEY zeit (zeit)
) $satz" );
	update_option( 'ekg_newsletter_db', EKG_NEWSLETTER_VERSION );
} );

/** Prüfsumme, an der sich eine Adresse je Liste wiederfinden lässt, ohne sie lesbar zu speichern. */
function ekg_nl_pruefsumme( string $liste, string $mail ): string {
	return hash_hmac( 'sha256', $liste . '|' . strtolower( $mail ), wp_salt( 'auth' ) );
}

function ekg_nl_auspacken( ?object $z ): ?object {
	if ( ! $z ) {
		return null;
	}
	$d         = json_decode( EKG_Krypt::entschluesseln( $z->daten ), true );
	$z->id     = (int) $z->id;
	$z->aktiv  = (bool) $z->aktiv;
	$z->lesbar = is_array( $d );
	$z->d      = ( $z->lesbar ? $d : array() ) + array( 'mail' => '', 'token' => '', 'bestaetigt' => 0, 'herkunft' => '' );
	return $z;
}

function ekg_nl_abo( int $id ): ?object {
	global $wpdb;
	return ekg_nl_auspacken( $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . ekg_nl_tabelle() . ' WHERE id = %d', $id ) ) );   // phpcs:ignore
}

function ekg_nl_abo_nach_mail( string $liste, string $mail ): ?object {
	global $wpdb;
	return ekg_nl_auspacken( $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . ekg_nl_tabelle() . ' WHERE doppelt = %s', ekg_nl_pruefsumme( $liste, $mail ) ) ) );   // phpcs:ignore
}

function ekg_nl_abo_nach_token( string $token ): ?object {
	global $wpdb;
	return preg_match( '/^[a-f0-9]{40}$/', $token ) ? ekg_nl_auspacken( $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . ekg_nl_tabelle() . ' WHERE schluessel = %s', hash( 'sha256', $token ) ) ) ) : null;   // phpcs:ignore
}

/** @return object[] nach Eingang */
function ekg_nl_abos( string $liste, ?bool $aktiv = null ): array {
	global $wpdb;
	$alle = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM ' . ekg_nl_tabelle() . ' WHERE liste = %s ORDER BY id', $liste ) );   // phpcs:ignore
	return array_values( array_filter( array_map( 'ekg_nl_auspacken', $alle ), static fn( object $z ): bool => null === $aktiv || $z->aktiv === $aktiv ) );
}

function ekg_nl_anzahl( string $liste, bool $aktiv = true ): int {
	global $wpdb;
	return (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM ' . ekg_nl_tabelle() . ' WHERE liste = %s AND aktiv = %d', $liste, (int) $aktiv ) );   // phpcs:ignore
}

/** Legt ein Abonnement an. null, wenn die Adresse gleichzeitig schon eingetragen wurde. */
function ekg_nl_eintragen( string $liste, string $mail, bool $aktiv, string $herkunft ): ?object {
	global $wpdb;
	$token = bin2hex( random_bytes( 20 ) );
	$alt   = $wpdb->suppress_errors();   // Den doppelten Eintrag verhindert die Datenbank, das ist kein Fehler fürs Protokoll.
	$gut   = $wpdb->insert( ekg_nl_tabelle(), array(
		'liste'      => $liste,
		'aktiv'      => (int) $aktiv,
		'daten'      => EKG_Krypt::verschluesseln( (string) wp_json_encode( array( 'mail' => $mail, 'token' => $token, 'bestaetigt' => 0, 'herkunft' => $herkunft ) ) ),
		'schluessel' => hash( 'sha256', $token ),
		'doppelt'    => ekg_nl_pruefsumme( $liste, $mail ),
		'eingang'    => time(),
	) );
	$wpdb->suppress_errors( $alt );
	return $gut ? ekg_nl_abo( (int) $wpdb->insert_id ) : null;
}

/** Löscht ein Abonnement samt offener Zustellung. */
function ekg_nl_loeschen( int $id ): void {
	global $wpdb;
	$wpdb->delete( ekg_nl_tabelle(), array( 'id' => $id ) );
	$wpdb->delete( ekg_nl_tabelle( 'post' ), array( 'abo' => $id ) );
}

/**
 * Anmeldung über das Formular. Die Antwort verrät nicht, ob die Adresse schon eingetragen ist: Das steht nur in der Mail.
 *
 * @return bool false, wenn eine Mail nötig war und nicht hinausging
 */
function ekg_nl_anmelden( string $liste, string $mail ): bool {
	global $wpdb;
	$abo = ekg_nl_abo_nach_mail( $liste, $mail ) ?? ekg_nl_eintragen( $liste, $mail, false, 'Formular' ) ?? ekg_nl_abo_nach_mail( $liste, $mail );
	if ( ! $abo ) {
		return false;
	}
	// Der bedingte Schreibzugriff sorgt dafür, dass auch bei gleichzeitigen Aufrufen nur einer die Mail verschickt.
	$jetzt = time();
	if ( ! $wpdb->query( $wpdb->prepare( 'UPDATE ' . ekg_nl_tabelle() . ' SET mail_am = %d, eingang = IF(aktiv, eingang, %d) WHERE id = %d AND mail_am <= %d', $jetzt, $jetzt, $abo->id, $jetzt - EKG_NL_ABSTAND ) ) ) {   // phpcs:ignore
		return true;
	}
	$gut = $abo->aktiv ? ekg_nl_mail_schon_da( $abo ) : ekg_nl_mail_bestaetigen( $abo );
	if ( ! $gut ) {
		$wpdb->update( ekg_nl_tabelle(), array( 'mail_am' => 0 ), array( 'id' => $abo->id ) );
	}
	return $gut;
}

function ekg_nl_bestaetigen( object $abo, string $herkunft = '' ): void {
	$d               = $abo->d;
	$d['bestaetigt'] = time();
	$d['herkunft']   = $herkunft ?: $d['herkunft'];
	$GLOBALS['wpdb']->update( ekg_nl_tabelle(), array( 'aktiv' => 1, 'mail_am' => 0, 'daten' => EKG_Krypt::verschluesseln( (string) wp_json_encode( $d ) ) ), array( 'id' => $abo->id ) );
}

/** Alle E-Mail-Adressen aus einem eingefügten Text, zum Beispiel aus einer CSV-Datei. @return string[] */
function ekg_nl_adressen_aus( string $text ): array {
	$gefunden = array();
	foreach ( preg_split( '/[\s,;<>"\']+/', $text ) as $wort ) {
		if ( is_email( $wort ) ) {
			$gefunden[ strtolower( $wort ) ] = $wort;
		}
	}
	return array_values( $gefunden );
}

/** Übernimmt Personen, die dem Empfang schon zugestimmt haben. @return array{0:int,1:int} neu, schon vorhanden */
function ekg_nl_uebernehmen( string $liste, array $adressen, string $herkunft ): array {
	$neu = $alt = 0;
	foreach ( $adressen as $mail ) {
		$da = ekg_nl_abo_nach_mail( $liste, $mail );
		if ( $da && ! $da->aktiv ) {
			ekg_nl_bestaetigen( $da, $herkunft );
			++$neu;
		} elseif ( ! $da && ekg_nl_eintragen( $liste, $mail, true, $herkunft ) ) {
			++$neu;
		} else {
			++$alt;
		}
	}
	return array( $neu, $alt );
}

function ekg_nl_aufraeumen(): void {
	global $wpdb;
	$wpdb->query( $wpdb->prepare( 'DELETE FROM ' . ekg_nl_tabelle() . ' WHERE aktiv = 0 AND eingang < %d', time() - EKG_NL_FRIST_TAGE * DAY_IN_SECONDS ) );   // phpcs:ignore
}

/* ---------- Auskunft und Löschung über Werkzeuge > Personenbezogene Daten ---------- */

/** Abonnements einer Adresse in allen Listen: Name der Liste => Eintrag. */
function ekg_nl_abos_der_adresse( string $mail ): array {
	$aus = array();
	foreach ( ekg_nl_listen() as $slug => $l ) {
		if ( $abo = ekg_nl_abo_nach_mail( (string) $slug, $mail ) ) {
			$aus[ $l['name'] ] = $abo;
		}
	}
	return $aus;
}

add_filter( 'wp_privacy_personal_data_exporters', static fn( array $e ): array => $e + array( 'ekg-newsletter' => array( 'exporter_friendly_name' => 'Newsletter', 'callback' => static function ( string $mail ): array {
	$daten = array();
	foreach ( ekg_nl_abos_der_adresse( $mail ) as $name => $abo ) {
		$daten[] = array( 'group_id' => 'ekg-newsletter', 'group_label' => 'Newsletter', 'item_id' => 'abo-' . $abo->id, 'data' => array(
			array( 'name' => 'Newsletter', 'value' => $name ),
			array( 'name' => 'Angemeldet am', 'value' => ekg_nl_zeit( (int) $abo->eingang ) ),
			array( 'name' => 'Bestätigt am', 'value' => $abo->d['bestaetigt'] ? ekg_nl_zeit( (int) $abo->d['bestaetigt'] ) : ( $abo->aktiv ? 'übernommen' : 'noch nicht' ) ),
			array( 'name' => 'Herkunft', 'value' => $abo->d['herkunft'] ),
		) );
	}
	return array( 'data' => $daten, 'done' => true );
} ) ) );
add_filter( 'wp_privacy_personal_data_erasers', static fn( array $e ): array => $e + array( 'ekg-newsletter' => array( 'eraser_friendly_name' => 'Newsletter', 'callback' => static function ( string $mail ): array {
	$abos = ekg_nl_abos_der_adresse( $mail );
	foreach ( $abos as $abo ) {
		ekg_nl_loeschen( $abo->id );
	}
	return array( 'items_removed' => (bool) $abos, 'items_retained' => false, 'messages' => array(), 'done' => true );
} ) ) );

function ekg_nl_zeit( int $zeit ): string {
	return $zeit ? wp_date( 'j. F Y, G.i', $zeit ) . "\u{a0}Uhr" : '';
}
