<?php
/**
 * Tabelle der Anmeldungen und die Regeln für Plätze und Warteliste.
 *
 * - Es zählt allein die Reihenfolge des Eingangs (Spalte id).
 * - Eine Anmeldung wird nie aufgeteilt. War noch mindestens ein Platz frei, gilt sie ganz, auch wenn damit überbucht wird.
 * - Solange jemand wartet, kommen neue Anmeldungen ans Ende der Warteliste.
 * - Vom Team auf die Warteliste gesetzte Anmeldungen rücken nicht von selbst nach.
 */
defined( 'ABSPATH' ) || exit;

function ekg_anm_tabelle(): string {
	return $GLOBALS['wpdb']->prefix . 'ekg_anmeldungen';
}

function ekg_anm_tabelle_anlegen(): void {
	require_once ABSPATH . 'wp-admin/includes/upgrade.php';
	dbDelta( 'CREATE TABLE ' . ekg_anm_tabelle() . " (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  termin bigint(20) unsigned NOT NULL,
  status varchar(12) NOT NULL,
  anzahl smallint(5) unsigned NOT NULL DEFAULT 1,
  eingang datetime NOT NULL,
  daten longtext NOT NULL,
  schluessel char(64) NOT NULL,
  doppelt char(64) NOT NULL,
  betrag int(10) unsigned NOT NULL DEFAULT 0,
  bezahlt tinyint(1) NOT NULL DEFAULT 0,
  erinnert tinyint(1) NOT NULL DEFAULT 0,
  von_hand tinyint(1) NOT NULL DEFAULT 0,
  PRIMARY KEY  (id),
  UNIQUE KEY schluessel (schluessel),
  KEY termin (termin,status)
) " . $GLOBALS['wpdb']->get_charset_collate() );
	update_option( 'ekg_anmeldung_db', EKG_ANMELDUNG_VERSION );
}
add_action( 'init', static function (): void {
	if ( EKG_ANMELDUNG_VERSION !== get_option( 'ekg_anmeldung_db' ) ) {
		ekg_anm_tabelle_anlegen();
	}
} );

function ekg_anm_statusnamen(): array {
	return array( 'angemeldet' => 'Angemeldet', 'warteliste' => 'Warteliste', 'storniert' => 'Storniert', 'abgemeldet' => 'Abgemeldet' );
}

/** Führt etwas aus, während kein anderer Aufruf an den Plätzen dieses Termins rechnet. null, wenn die Sperre nicht zu bekommen war. */
function ekg_anm_gesperrt( int $termin, callable $tun ) {
	global $wpdb;
	$name = 'ekg_' . substr( md5( DB_NAME . ekg_anm_tabelle() ), 0, 12 ) . '_' . $termin;
	if ( '1' !== (string) $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s, 10)', $name ) ) ) {
		return null;
	}
	try {
		return $tun();
	} finally {
		$wpdb->query( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', $name ) );
	}
}

function ekg_anm_vorhanden( int $termin ): bool {
	global $wpdb;
	return (bool) $wpdb->get_var( $wpdb->prepare( 'SELECT 1 FROM ' . ekg_anm_tabelle() . ' WHERE termin = %d LIMIT 1', $termin ) );   // phpcs:ignore
}

/** Anmeldungen und Personen je Status, dazu wie viele Personen ohne Eingriff des Teams warten. */
function ekg_anm_stand( int $termin ): array {
	global $wpdb;
	$stand = array( 'angemeldet' => 0, 'warteliste' => 0, 'wartend' => 0, 'anmeldungen' => array() );
	foreach ( $wpdb->get_results( $wpdb->prepare( 'SELECT status, von_hand, COUNT(*) n, SUM(anzahl) p FROM ' . ekg_anm_tabelle() . ' WHERE termin = %d GROUP BY status, von_hand', $termin ) ) as $z ) {   // phpcs:ignore
		$stand['anmeldungen'][ $z->status ] = ( $stand['anmeldungen'][ $z->status ] ?? 0 ) + (int) $z->n;
		if ( isset( $stand[ $z->status ] ) ) {
			$stand[ $z->status ] += (int) $z->p;
		}
		if ( 'warteliste' === $z->status && ! $z->von_hand ) {
			$stand['wartend'] += (int) $z->p;
		}
	}
	return $stand;
}

function ekg_anm_auspacken( object $z ): object {
	$z->id       = (int) $z->id;
	$z->termin   = (int) $z->termin;
	$z->anzahl   = (int) $z->anzahl;
	$z->betrag   = (int) $z->betrag;
	$d           = json_decode( EKG_Krypt::entschluesseln( $z->daten ), true );
	$z->lesbar   = is_array( $d );
	$z->d        = ( $z->lesbar ? $d : array() ) + array( 'name' => 'nicht lesbar', 'mail' => '', 'felder' => array(), 'personen' => array(), 'token' => '', 'notiz' => '', 'verlauf' => array() );
	return $z;
}

function ekg_anm_lesen( int $id ): ?object {
	global $wpdb;
	$z = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . ekg_anm_tabelle() . ' WHERE id = %d', $id ) );   // phpcs:ignore
	return $z ? ekg_anm_auspacken( $z ) : null;
}

function ekg_anm_nach_token( string $token ): ?object {
	global $wpdb;
	$z = preg_match( '/^[a-f0-9]{40}$/', $token ) ? $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . ekg_anm_tabelle() . ' WHERE schluessel = %s', hash( 'sha256', $token ) ) ) : null;   // phpcs:ignore
	return $z ? ekg_anm_auspacken( $z ) : null;
}

function ekg_anm_liste( int $termin, array $status = array() ): array {
	global $wpdb;
	$z = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM ' . ekg_anm_tabelle() . ' WHERE termin = %d ORDER BY id', $termin ) );   // phpcs:ignore
	return array_map( 'ekg_anm_auspacken', array_values( array_filter( $z, static fn( $x ): bool => ! $status || in_array( $x->status, $status, true ) ) ) );
}

/** Ändert Spalten und, falls angegeben, Teile der verschlüsselten Angaben. Mit $verlauf entsteht ein Eintrag „wann, was“. */
function ekg_anm_aendern( int $id, array $spalten, array $angaben = array(), string $verlauf = '' ): void {
	global $wpdb;
	$z = ekg_anm_lesen( $id );
	if ( ! $z ) {
		return;
	}
	if ( $z->lesbar && ( $angaben || $verlauf ) ) {
		$d = array_merge( $z->d, $angaben );
		if ( $verlauf ) {
			$d['verlauf'][] = array( wp_date( 'Y-m-d H:i' ), $verlauf );
		}
		$spalten['daten'] = EKG_Krypt::verschluesseln( (string) wp_json_encode( $d ) );
	}
	if ( $spalten ) {
		$wpdb->update( ekg_anm_tabelle(), $spalten, array( 'id' => $id ) );
	}
}

/** Widerruf der Einwilligung: löscht die Gesundheitsangaben, die Anmeldung selbst bleibt. */
function ekg_anm_gesundheit_loeschen( int $id, string $verlauf ): bool {
	$z = ekg_anm_lesen( $id );
	if ( ! $z || ! $z->lesbar ) {
		return false;
	}
	// Auch Fragen, die erst nach der Anmeldung anders eingestellt wurden.
	$weg = array_flip( array_merge( $z->d['gesundheit']['felder'] ?? array(), ekg_anm_gesundheit_beantwortet( ekg_anm_konfig( $z->termin ) ?? ekg_anm_vorgabe(), $z->d ) ) );
	if ( ! $weg ) {
		return false;
	}
	$personen = array_map( static fn( array $p ): array => array( 'felder' => array_diff_key( $p['felder'], $weg ) ) + $p, $z->d['personen'] );
	ekg_anm_aendern( $id, array(), array( 'felder' => array_diff_key( $z->d['felder'], $weg ), 'personen' => $personen, 'gesundheit' => array() ), $verlauf );
	return true;
}

/** Erster und letzter Zeitpunkt des Termins. Bei Reihen ohne Ende ist „ende“ leer. */
function ekg_anm_zeitraum( int $termin ): array {
	$beginn = (string) get_post_meta( $termin, 'ekg_beginn', true );
	$serie  = (string) get_post_meta( $termin, 'ekg_serie', true );
	if ( $serie && ! preg_match( '/(UNTIL|COUNT)=/', $serie ) ) {
		return array( 'beginn' => $beginn, 'letzter' => '', 'ende' => '' );
	}
	$alle    = ekg_termine_liste( array( 'id' => $termin, 'von' => '1970-01-01', 'anzahl' => 2000, 'mit_ausgeblendeten' => true ) );
	$letzter = $alle ? end( $alle ) : array( 'beginn' => $beginn, 'ende' => (string) get_post_meta( $termin, 'ekg_ende', true ) );
	$ende    = $letzter['ende'] ?: ( $letzter['beginn'] ? substr( $letzter['beginn'], 0, 10 ) . 'T23:59' : '' );
	return array( 'beginn' => $alle[0]['beginn'] ?? $beginn, 'letzter' => $letzter['beginn'], 'ende' => $ende );
}

/** Ab wann keine Anmeldung mehr geht: das eingestellte Ende, sonst der letzte Beginn des Termins. */
function ekg_anm_schluss( int $termin, array $k ): string {
	return $k['ende'] ?: ekg_anm_zeitraum( $termin )['letzter'];
}

/** Lage der Anmeldung: aus | abgesagt | noch_nicht | vorbei | offen | warteliste | voll */
function ekg_anm_lage( int $termin, array $k, ?array $stand = null ): string {
	$jetzt = ekg_anm_jetzt();
	if ( get_post_meta( $termin, 'ekg_abgesagt', true ) ) {
		return 'abgesagt';
	}
	$schluss = ekg_anm_schluss( $termin, $k );
	if ( $schluss && $jetzt >= $schluss ) {
		return 'vorbei';
	}
	if ( ! $k['aktiv'] ) {
		return 'aus';
	}
	if ( $k['beginn'] && $jetzt < $k['beginn'] ) {
		return 'noch_nicht';
	}
	$stand ??= ekg_anm_stand( $termin );
	if ( ! $k['plaetze'] || ( ! $stand['wartend'] && $stand['angemeldet'] < $k['plaetze'] ) ) {
		return 'offen';
	}
	return 'unbegrenzt' === $k['warteliste'] || ( 'begrenzt' === $k['warteliste'] && $stand['warteliste'] < $k['warteliste_max'] ) ? 'warteliste' : 'voll';
}

/**
 * Trägt eine Anmeldung ein.
 *
 * @param array $d name, mail, felder, personen
 * @return array{0:string,1:int} Lage (offen = angenommen, warteliste, voll, doppelt, belegt = Sperre nicht bekommen, sonst wie ekg_anm_lage) und Nummer
 */
function ekg_anm_eintragen( int $termin, array $k, array $d ): array {
	global $wpdb;
	$namen   = array_map( static fn( array $p ): string => mb_strtolower( $p['name'] ), $d['personen'] );
	sort( $namen );
	$doppelt = hash_hmac( 'sha256', wp_json_encode( array( $termin, strtolower( $d['mail'] ), $namen ) ), wp_salt( 'auth' ) );
	return ekg_anm_gesperrt( $termin, static function () use ( $termin, $k, $d, $doppelt, $wpdb ): array {
		$lage = ekg_anm_lage( $termin, $k );
		if ( ! in_array( $lage, array( 'offen', 'warteliste' ), true ) ) {
			return array( $lage, 0 );
		}
		if ( $wpdb->get_var( $wpdb->prepare( 'SELECT 1 FROM ' . ekg_anm_tabelle() . " WHERE termin = %d AND doppelt = %s AND status IN ('angemeldet','warteliste') LIMIT 1", $termin, $doppelt ) ) ) {   // phpcs:ignore
			return array( 'doppelt', 0 );
		}
		if ( empty( $d['gesundheit']['felder'] ) ) {
			unset( $d['gesundheit'] );   // angekreuzt, aber nichts eingetragen
		}
		$verlauf = array( array( wp_date( 'Y-m-d H:i' ), 'offen' === $lage ? 'angemeldet' : 'auf die Warteliste gesetzt' ) );
		if ( isset( $d['gesundheit'] ) ) {
			$verlauf[] = array( wp_date( 'Y-m-d H:i' ), 'in das Speichern der Gesundheitsangaben eingewilligt: ' . $d['gesundheit']['text'] );
		}
		$token   = bin2hex( random_bytes( 20 ) );
		$anzahl  = max( 1, count( $d['personen'] ) );
		$geklappt = $wpdb->insert( ekg_anm_tabelle(), array(
			'termin'     => $termin,
			'status'     => 'offen' === $lage ? 'angemeldet' : 'warteliste',
			'anzahl'     => $anzahl,
			'eingang'    => wp_date( 'Y-m-d H:i:s' ),
			'daten'      => EKG_Krypt::verschluesseln( (string) wp_json_encode( $d + array( 'token' => $token, 'notiz' => '', 'verlauf' => $verlauf ) ) ),
			'schluessel' => hash( 'sha256', $token ),
			'doppelt'    => $doppelt,
			'betrag'     => ekg_anm_betrag( $k, $anzahl ),
		) );
		return $geklappt ? array( $lage, (int) $wpdb->insert_id ) : array( 'belegt', 0 );
	} ) ?? array( 'belegt', 0 );
}

/** Lässt Wartende der Reihe nach nachrücken. Nur innerhalb der Sperre aufrufen. Gibt die Nummern der Nachgerückten zurück. */
function ekg_anm_nachruecken( int $termin ): array {
	global $wpdb;
	$k        = ekg_anm_konfig( $termin );
	$zeitraum = ekg_anm_zeitraum( $termin );
	if ( ! $k || 'auto' !== $k['nachruecken'] || get_post_meta( $termin, 'ekg_abgesagt', true ) || ( $zeitraum['letzter'] && ekg_anm_jetzt() >= $zeitraum['letzter'] ) ) {
		return array();
	}
	$frei = $k['plaetze'] ? $k['plaetze'] - ekg_anm_stand( $termin )['angemeldet'] : PHP_INT_MAX;
	$ids  = array();
	foreach ( $wpdb->get_results( $wpdb->prepare( 'SELECT id, anzahl FROM ' . ekg_anm_tabelle() . " WHERE termin = %d AND status = 'warteliste' AND von_hand = 0 ORDER BY id", $termin ) ) as $z ) {   // phpcs:ignore
		if ( $frei < 1 ) {
			break;
		}
		ekg_anm_aendern( (int) $z->id, array( 'status' => 'angemeldet' ), array(), 'nachgerückt' );
		$frei -= (int) $z->anzahl;
		$ids[] = (int) $z->id;
	}
	return $ids;
}

/**
 * Setzt den Status einer Anmeldung, lässt danach andere nachrücken und verschickt die Mails.
 *
 * @param string $mail Mailart oder leer für keine Mail an diese Person. Nachrückende bekommen immer Bescheid.
 */
function ekg_anm_status_setzen( int $id, string $status, string $mail, string $verlauf ): bool {
	$z = ekg_anm_lesen( $id );
	if ( ! $z || ! isset( ekg_anm_statusnamen()[ $status ] ) ) {
		return false;
	}
	$ergebnis = ekg_anm_gesperrt( $z->termin, static function () use ( $id, $status, $verlauf, $z ): ?array {
		if ( ekg_anm_lesen( $id )?->status === $status ) {
			return null;
		}
		ekg_anm_aendern( $id, array( 'status' => $status, 'von_hand' => 'warteliste' === $status ? 1 : 0 ), array(), $verlauf );
		return ekg_anm_nachruecken( $z->termin );
	} );
	if ( null === $ergebnis ) {
		return false;
	}
	if ( $mail ) {
		ekg_anm_mail( $id, $mail );
	}
	foreach ( $ergebnis as $nr ) {
		ekg_anm_mail( $nr, 'nachgerueckt' );
	}
	return true;
}

/** Nach geänderten Einstellungen, etwa mehr Plätzen. */
function ekg_anm_plaetze_neu_verteilen( int $termin ): int {
	$ids = ekg_anm_gesperrt( $termin, static fn(): array => ekg_anm_nachruecken( $termin ) ) ?? array();
	foreach ( $ids as $nr ) {
		ekg_anm_mail( $nr, 'nachgerueckt' );
	}
	return count( $ids );
}

/** Mit dem Termin verschwinden auch seine Anmeldungen. */
add_action( 'before_delete_post', static function ( int $id ): void {
	if ( 'veranstaltung' === get_post_type( $id ) ) {
		$GLOBALS['wpdb']->delete( ekg_anm_tabelle(), array( 'termin' => $id ) );
	}
} );
