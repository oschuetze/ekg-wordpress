<?php
/** Auskunft und Löschung über Werkzeuge > Personenbezogene Daten. Gesucht wird nach der Mailadresse der anmeldenden Person. */
defined( 'ABSPATH' ) || exit;

/**
 * Alle Anmeldungen einer Mailadresse. Die Adressen liegen verschlüsselt, deshalb wird jede Zeile einzeln geöffnet.
 *
 * @return array{0:object[],1:int} Anmeldungen und Anzahl der nicht lesbaren Zeilen
 */
function ekg_anm_der_adresse( string $mail ): array {
	global $wpdb;
	$treffer  = array();
	$unlesbar = 0;
	$ab       = 0;
	while ( $zeilen = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM ' . ekg_anm_tabelle() . ' WHERE id > %d ORDER BY id LIMIT 200', $ab ) ) ) {   // phpcs:ignore
		foreach ( $zeilen as $z ) {
			$z  = ekg_anm_auspacken( $z );
			$ab = $z->id;
			if ( ! $z->lesbar ) {
				++$unlesbar;
			} elseif ( 0 === strcasecmp( trim( $z->d['mail'] ), trim( $mail ) ) ) {
				$treffer[] = $z;
			}
		}
	}
	return array( $treffer, $unlesbar );
}

/** Alles, was zu einer Anmeldung gespeichert ist, als Liste aus Name und Wert. Namen aus dem Team bleiben draußen. */
function ekg_anm_auskunft( object $z ): array {
	$k   = ekg_anm_konfig( $z->termin ) ?? ekg_anm_vorgabe();
	$aus = array(
		array( 'name' => 'Termin', 'value' => esc_html( trim( ekg_anm_titel( $z->termin ) . ', ' . ekg_anm_zeittext( $z->termin ), ', ' ) ) ),
		array( 'name' => 'Name', 'value' => esc_html( $z->d['name'] ) ),
		array( 'name' => 'E-Mail', 'value' => esc_html( $z->d['mail'] ) ),
		array( 'name' => 'Eingegangen am', 'value' => esc_html( ekg_datum_text( $z->eingang, 'j. F Y' ) . ', ' . ekg_uhr( substr( $z->eingang, 11, 5 ) ) . "\u{a0}Uhr" ) ),
		array( 'name' => 'Status', 'value' => ekg_anm_statusnamen()[ $z->status ] ?? $z->status ),
	);
	$antworten = static function ( string $je, array $werte, string $vor = '' ) use ( $k, &$aus ): void {
		foreach ( ekg_anm_felder( $k, $je, true ) as $f ) {
			$w = (string) ( $werte[ $f['key'] ] ?? '' );
			if ( '' !== $w ) {
				$aus[] = array( 'name' => esc_html( $vor . $f['name'] ), 'value' => nl2br( esc_html( ekg_anm_wert_text( $f, $w ) ) ) );
			}
		}
	};
	$antworten( 'anmeldung', $z->d['felder'] );
	foreach ( $z->d['personen'] as $p ) {
		$aus[] = array( 'name' => 'Angemeldete Person', 'value' => esc_html( $p['name'] ) );
		$antworten( 'person', $p['felder'], $p['name'] . ': ' );
	}
	if ( $z->betrag ) {
		$aus[] = array( 'name' => 'Betrag', 'value' => esc_html( ekg_anm_euro( $z->betrag ) . ( $z->bezahlt ? ', bezahlt' : ', offen' ) ) );
	}
	if ( $z->d['notiz'] ) {
		$aus[] = array( 'name' => 'Notiz des Teams', 'value' => nl2br( esc_html( $z->d['notiz'] ) ) );
	}
	$verlauf = array();
	foreach ( $z->d['verlauf'] as [ $wann, $was ] ) {
		$was       = preg_replace( '/^(Platz gegeben|auf die Warteliste gesetzt|storniert|als offen markiert|als bezahlt markiert|Gesundheitsangaben gelöscht) von .*$/su', '$1', $was );
		$verlauf[] = esc_html( ekg_datum_text( $wann, 'j. F Y' ) . ', ' . ekg_uhr( substr( $wann, 11, 5 ) ) . "\u{a0}Uhr: " . $was );
	}
	if ( $verlauf ) {
		$aus[] = array( 'name' => 'Verlauf', 'value' => implode( '<br>', $verlauf ) );
	}
	return $aus;
}

/** Löscht alle Anmeldungen einer Adresse. Frei gewordene Plätze gehen an die Warteliste, das Team bekommt Bescheid. */
function ekg_anm_adresse_loeschen( string $mail ): array {
	global $wpdb;
	[ $liste, $unlesbar ] = ekg_anm_der_adresse( $mail );
	$geloescht  = 0;
	$fehler     = 0;
	$betroffen  = array();
	$meldungen  = array();
	foreach ( $liste as $z ) {
		if ( ! $wpdb->delete( ekg_anm_tabelle(), array( 'id' => $z->id ) ) ) {
			++$fehler;
			continue;
		}
		++$geloescht;
		$letzter = ekg_anm_zeitraum( $z->termin )['letzter'];
		if ( in_array( $z->status, array( 'angemeldet', 'warteliste' ), true ) && ( ! $letzter || ekg_anm_jetzt() < $letzter ) ) {
			$betroffen[ $z->termin ] = true;
		}
	}
	foreach ( array_keys( $betroffen ) as $termin ) {
		ekg_anm_plaetze_neu_verteilen( $termin );
		ekg_anm_mail_team( $termin, 'Anmeldung gelöscht' );
		$meldungen[] = 'Die Anmeldung zu „' . esc_html( ekg_anm_titel( $termin ) ) . '“ ist gelöscht. Der Termin steht noch bevor, die Person ist dort nicht mehr angemeldet.';
	}
	if ( $fehler ) {
		$meldungen[] = 'Nicht alle Anmeldungen ließen sich löschen. Bitte versuchen Sie es noch einmal.';
	}
	if ( $unlesbar ) {
		$meldungen[] = 'Anmeldungen, die sich nicht entschlüsseln lassen: ' . $unlesbar . '. Ob diese Adresse dabei ist, lässt sich nicht feststellen.';
	}
	return array( 'items_removed' => $geloescht > 0, 'items_retained' => $fehler > 0, 'messages' => $meldungen, 'done' => true );
}

add_filter( 'wp_privacy_personal_data_exporters', static fn( array $e ): array => $e + array( 'ekg-anmeldung' => array( 'exporter_friendly_name' => 'Anmeldungen zu Terminen', 'callback' => static fn( string $mail ): array => array(
	'data' => array_map( static fn( object $z ): array => array( 'group_id' => 'ekg-anmeldung', 'group_label' => 'Anmeldungen zu Terminen', 'item_id' => 'anmeldung-' . $z->id, 'data' => ekg_anm_auskunft( $z ) ), ekg_anm_der_adresse( $mail )[0] ),
	'done' => true,
) ) ) );
add_filter( 'wp_privacy_personal_data_erasers', static fn( array $e ): array => $e + array( 'ekg-anmeldung' => array( 'eraser_friendly_name' => 'Anmeldungen zu Terminen', 'callback' => static fn( string $mail ): array => ekg_anm_adresse_loeschen( $mail ) ) ) );
