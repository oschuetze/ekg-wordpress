<?php
/**
 * Abgleich der Gottesdienste, nur in eine Richtung: ChurchTools -> Website.
 * Titel, Beginn und Ende gehören ChurchTools. Alles andere darf die Redaktion ändern, und Änderungen bleiben erhalten.
 */
defined( 'ABSPATH' ) || exit;

const EKG_CT_LAUFZEIT = 40;   // Sekunden. IONOS bricht einen Cronjob nach 60 Sekunden ab.

add_action( 'init', static function (): void {
	foreach ( array( 'ekg_ct_id', 'ekg_ct_buchungen' ) as $feld ) {
		register_post_meta( 'veranstaltung', $feld, array(
			'type' => 'string', 'single' => true, 'default' => '', 'show_in_rest' => true, 'sanitize_callback' => 'sanitize_text_field',
			'auth_callback' => static fn( $e, $k, $id ) => current_user_can( 'edit_post', $id ),
		) );
	}
	if ( ! wp_next_scheduled( 'ekg_ct_abgleich' ) ) {
		wp_schedule_event( time() + 60, 'hourly', 'ekg_ct_abgleich' );
	}
}, 11 );
add_action( 'ekg_ct_abgleich', static function (): void {
	if ( EKG_CT_Api::optionen()['aktiv'] ) {
		ekg_ct_abgleichen();
	}
} );

/** Läuft gerade der Abgleich? Nur er darf gesperrte Felder schreiben. */
function ekg_ct_im_abgleich( ?bool $neu = null ): bool {
	static $an = false;
	if ( null !== $neu ) {
		$an = $neu;
	}
	return $an;
}

add_filter( 'update_post_metadata', static function ( $ergebnis, int $id, string $feld, $wert ) {
	if ( ekg_ct_im_abgleich() || ! in_array( $feld, array( 'ekg_ct_id', 'ekg_beginn', 'ekg_ende' ), true ) ) {
		return $ergebnis;
	}
	$ct = (string) get_post_meta( $id, 'ekg_ct_id', true );
	if ( 'ekg_ct_id' === $feld ) {
		return (string) $wert === $ct;   // von Hand nie änderbar
	}
	return '' === $ct ? $ergebnis : (string) $wert === (string) get_post_meta( $id, $feld, true );
}, 10, 4 );
add_filter( 'add_post_metadata', static fn( $ergebnis, $id, $feld ) => 'ekg_ct_id' === $feld && ! ekg_ct_im_abgleich() ? false : $ergebnis, 10, 3 );

/** Die Arbeitskopie eines Gottesdienstes (EKG Kern, Änderung mit Freigabe) gilt ebenso als „aus ChurchTools“. Gespeichert ist die Nummer nur am Original, sonst träfe der Abgleich die Kopie. */
add_filter( 'get_post_metadata', static function ( $ergebnis, int $id, string $feld, bool $einzeln ) {
	$original = 'ekg_ct_id' === $feld && function_exists( 'ekg_aenderung_original' ) ? ekg_aenderung_original( $id ) : 0;
	return $original ? array( (string) get_post_meta( $original, 'ekg_ct_id', true ) ) : $ergebnis;
}, 10, 4 );

add_filter( 'wp_insert_post_data', static function ( array $daten, array $roh ): array {
	$id = (int) ( $roh['ID'] ?? 0 );
	if ( $id && 'veranstaltung' === $daten['post_type'] && ! ekg_ct_im_abgleich() && get_post_meta( $id, 'ekg_ct_id', true ) ) {
		$daten['post_title'] = wp_slash( get_post( $id )->post_title );
	}
	return $daten;
}, 10, 2 );

/** Name aus dem zugesagten Predigtdienst. Aus anderen Diensten kommt nie ein Name auf die Website, siehe ekg_ct_angebote(). */
function ekg_ct_prediger( array $ereignis ): string {
	$dienste = array_filter( array_map( 'intval', explode( ',', EKG_CT_Api::optionen()['dienste'] ) ) );
	$namen   = array();
	foreach ( (array) ( $ereignis['eventServices'] ?? array() ) as $d ) {
		if ( in_array( (int) ( $d['serviceId'] ?? 0 ), $dienste, true ) && ! empty( $d['agreed'] ) && ! empty( $d['name'] ) ) {
			$namen[] = sanitize_text_field( $d['name'] );
		}
	}
	return implode( ' und ', array_unique( $namen ) );
}

/** Übernimmt einen Wert nur, solange die Redaktion ihn nicht selbst geändert hat. */
function ekg_ct_feld_setzen( int $id, string $feld, $neu, array &$zuletzt ): bool {
	$neu     = is_bool( $neu ) ? ( $neu ? '1' : '' ) : (string) $neu;
	$aktuell = (string) get_post_meta( $id, $feld, true );
	$vorher  = $zuletzt[ $feld ] ?? '';
	$geaendert = false;
	if ( $aktuell === $vorher && $aktuell !== $neu ) {
		update_post_meta( $id, $feld, wp_slash( $neu ) );
		$geaendert = true;
	}
	$zuletzt[ $feld ] = $neu;
	return $geaendert;
}

/** Namen aller sichtbaren Dienste, Nummer => Name. Antwortet ChurchTools nicht, gelten die zuletzt geladenen. null = unbekannt. */
function ekg_ct_dienstnamen(): ?array {
	$liste = EKG_CT_Api::liste( '/api/services' );
	if ( ! is_wp_error( $liste ) && $liste ) {
		return array_map( 'strval', array_column( array_filter( $liste, 'is_array' ), 'name', 'id' ) );
	}
	return ekg_ct_auswahl_dienste() ?: null;
}

/** @param array{kinderkirche:int[]|null, kirchencafe:int[]|null} $ausloeser siehe ekg_ct_ausloeser() */
function ekg_ct_termin_uebernehmen( array $e, int $id, array $ausloeser = array( 'kinderkirche' => null, 'kirchencafe' => null ) ): string {
	$titel  = sanitize_text_field( $e['name'] ?? '' ) ?: 'Gottesdienst';
	$beginn = EKG_CT_Api::ortszeit( $e['startDate'] ?? '' );
	$ende   = EKG_CT_Api::ortszeit( $e['endDate'] ?? '' );
	$art    = 'unveraendert';
	if ( ! $id ) {
		$id = wp_insert_post( wp_slash( array( 'post_type' => 'veranstaltung', 'post_status' => 'publish', 'post_title' => $titel, 'post_name' => sanitize_title( $titel . '-' . substr( $beginn, 0, 10 ) ) ) ), true );
		if ( is_wp_error( $id ) ) {
			return 'fehler';
		}
		update_post_meta( $id, 'ekg_ct_id', (string) $e['id'] );
		wp_set_object_terms( $id, 'gottesdienst', 'terminart' );
		$raum = EKG_CT_Api::optionen()['raum'];
		if ( $raum && term_exists( $raum, 'raum' ) ) {
			wp_set_object_terms( $id, $raum, 'raum' );
		}
		wp_set_object_terms( $id, EKG_HAUPTBEREICH, 'bereich' );
		wp_set_object_terms( $id, ekg_ct_formen( $titel ), 'gottesdiensttyp' );
		$art = 'neu';
	}
	$post = get_post( $id );
	if ( 'trash' === $post->post_status ) {
		return 'unveraendert';   // bewusst gelöscht, nicht wieder anlegen
	}
	$zurueck = 'draft' === $post->post_status && get_post_meta( $id, '_ekg_ct_entfernt', true );
	if ( $post->post_title !== $titel || $zurueck ) {
		wp_update_post( wp_slash( array( 'ID' => $id, 'post_title' => $titel ) + ( $zurueck ? array( 'post_status' => 'publish' ) : array() ) ) );
		delete_post_meta( $id, '_ekg_ct_entfernt' );
		$art = 'neu' === $art ? $art : 'geaendert';
	}
	foreach ( array( 'ekg_beginn' => $beginn, 'ekg_ende' => $ende > $beginn ? $ende : '' ) as $feld => $wert ) {
		if ( (string) get_post_meta( $id, $feld, true ) !== $wert ) {
			update_post_meta( $id, $feld, $wert );
			$art = 'neu' === $art ? $art : 'geaendert';
		}
	}
	$zuletzt = (array) ( get_post_meta( $id, '_ekg_ct_zuletzt', true ) ?: array() );
	$vorher  = $zuletzt;
	$felder  = ekg_ct_notiz_lesen( trim( ( $e['note'] ?? '' ) . "\n" . ( $e['description'] ?? '' ) ), $titel )
		+ array( 'ekg_prediger' => ekg_ct_prediger( $e ), 'ekg_abgesagt' => ! empty( $e['isCanceled'] ) )
		+ ekg_ct_angebote( $e, $titel, $ausloeser );
	foreach ( $felder as $feld => $wert ) {
		if ( ekg_ct_feld_setzen( $id, $feld, $wert, $zuletzt ) ) {
			$art = 'neu' === $art ? $art : 'geaendert';
		}
	}
	if ( $zuletzt !== $vorher ) {
		update_post_meta( $id, '_ekg_ct_zuletzt', wp_slash( $zuletzt ) );
	}
	return $art;
}

/** @return array|WP_Error Zusammenfassung des Laufs. */
function ekg_ct_abgleichen() {
	if ( get_transient( 'ekg_ct_laeuft' ) ) {
		return new WP_Error( 'ekg_ct_laeuft', 'Ein Abgleich läuft bereits. Bitte in einer Minute noch einmal versuchen.' );
	}
	set_transient( 'ekg_ct_laeuft', 1, 2 * MINUTE_IN_SECONDS );
	ekg_ct_im_abgleich( true );
	try {
		$ergebnis = ekg_ct_abgleich_lauf();
	} finally {
		ekg_ct_im_abgleich( false );
		delete_transient( 'ekg_ct_laeuft' );
	}
	$stand = array( 'zeit' => time(), 'fehler' => is_wp_error( $ergebnis ) ? $ergebnis->get_error_message() : '' ) + ( is_array( $ergebnis ) ? $ergebnis : array() );
	$alt   = (array) get_option( 'ekg_ct_stand', array() );
	$stand['erfolg'] = is_wp_error( $ergebnis ) ? ( $alt['erfolg'] ?? 0 ) : time();
	update_option( 'ekg_ct_stand', $stand, false );
	return $ergebnis;
}

function ekg_ct_abgleich_lauf() {
	global $wpdb;
	$anfang = microtime( true );
	$o      = EKG_CT_Api::optionen();
	if ( ! (int) $o['kalender'] ) {
		return new WP_Error( 'ekg_ct_kalender', 'Die Nummer des Gottesdienst-Kalenders fehlt in den Einstellungen.' );
	}
	$von    = ekg_heute();
	$bis    = wp_date( 'Y-m-d', strtotime( '+' . max( 1, min( 24, (int) $o['monate'] ) ) . ' months' ) );
	$liste  = EKG_CT_Api::liste( '/api/events', array( 'from' => $von, 'to' => $bis, 'include' => 'eventServices' ) );
	if ( is_wp_error( $liste ) ) {
		return $liste;   // Der letzte Stand bleibt stehen.
	}
	$ereignisse = array_filter( $liste, static fn( $e ) => ! empty( $e['id'] ) && ! empty( $e['startDate'] ) && (int) ( $e['calendar']['domainIdentifier'] ?? 0 ) === (int) $o['kalender'] );

	$bekannt = array();
	foreach ( $wpdb->get_results( "SELECT m.post_id, m.meta_value FROM $wpdb->postmeta m JOIN $wpdb->posts p ON p.ID = m.post_id WHERE m.meta_key = 'ekg_ct_id' AND m.meta_value <> '' AND p.post_type = 'veranstaltung'" ) as $z ) {
		$bekannt[ $z->meta_value ] = (int) $z->post_id;
	}
	$zahl     = array( 'neu' => 0, 'geaendert' => 0, 'unveraendert' => 0, 'fehler' => 0, 'entfernt' => 0, 'offen' => 0, 'gesamt' => count( $ereignisse ), 'hinweis' => '' );
	$gesehen  = array();
	$namen    = isset( $o['dienste_kinderkirche'], $o['dienste_kirchencafe'] ) ? null : ekg_ct_dienstnamen();   // nur nötig, solange die Auswahl fehlt
	$ausloeser = array( 'kinderkirche' => ekg_ct_ausloeser( 'kinderkirche', $namen ), 'kirchencafe' => ekg_ct_ausloeser( 'kirchencafe', $namen ) );
	foreach ( $ereignisse as $e ) {
		$gesehen[ (string) $e['id'] ] = true;
		if ( microtime( true ) - $anfang > EKG_CT_LAUFZEIT ) {
			++$zahl['offen'];
			continue;   // den Rest holt der nächste Lauf
		}
		// Liefert die Liste keine Dienste mit, wird der Gottesdienst einzeln gelesen.
		if ( ! array_key_exists( 'eventServices', $e ) || null === $e['eventServices'] ) {
			$einzeln = EKG_CT_Api::get( '/api/events/' . (int) $e['id'] );
			if ( is_wp_error( $einzeln ) || empty( $einzeln['data'] ) ) {
				++$zahl['fehler'];   // lieber beim nächsten Mal als mit leerem Prediger
				continue;
			}
			$e = $einzeln['data'] + $e;
		}
		++$zahl[ ekg_ct_termin_uebernehmen( $e, $bekannt[ (string) $e['id'] ] ?? 0, $ausloeser ) ];
	}

	// Verschwundene künftige Gottesdienste herausnehmen, aber nicht bei einer auffällig leeren Antwort.
	$kuenftig = array();
	foreach ( array_diff_key( $bekannt, $gesehen ) as $id ) {
		$beginn = substr( (string) get_post_meta( $id, 'ekg_beginn', true ), 0, 10 );
		if ( 'publish' === get_post_status( $id ) && $beginn > $von && $beginn <= $bis ) {
			$kuenftig[] = $id;
		}
	}
	$bestand = count( array_filter( $bekannt, static fn( $id ) => 'publish' === get_post_status( $id ) && substr( (string) get_post_meta( $id, 'ekg_beginn', true ), 0, 10 ) > $von ) );
	if ( $kuenftig && ( ! $ereignisse || ( count( $kuenftig ) > 3 && count( $kuenftig ) > $bestand / 2 ) ) ) {
		$zahl['hinweis'] = count( $kuenftig ) . ' von ' . $bestand . ' Gottesdiensten fehlen plötzlich in ChurchTools. Zur Sicherheit wurde keiner entfernt. Bitte dort nachsehen.';
		ekg_ct_melden( 'ChurchTools: viele Gottesdienste fehlen', $zahl['hinweis'], 'viele' );
	} elseif ( $kuenftig ) {
		$zeilen = array();
		foreach ( $kuenftig as $id ) {
			update_post_meta( $id, '_ekg_ct_entfernt', 1 );
			wp_update_post( array( 'ID' => $id, 'post_status' => 'draft' ) );
			$zeilen[] = ekg_datum_text( (string) get_post_meta( $id, 'ekg_beginn', true ), 'D, j. F Y' ) . ': ' . get_the_title( $id ) . "\n" . admin_url( 'post.php?action=edit&post=' . $id );
			++$zahl['entfernt'];
		}
		ekg_ct_melden( 'Gottesdienst von der Website genommen', "Diese Gottesdienste stehen nicht mehr in ChurchTools. Sie sind auf der Website jetzt Entwürfe:\n\n" . implode( "\n\n", $zeilen ) );
	}
	return $zahl;
}

function ekg_ct_melden( string $betreff, string $text, string $einmal = '' ): void {
	if ( $einmal && get_transient( 'ekg_ct_gemeldet_' . $einmal ) ) {
		return;
	}
	if ( $einmal ) {
		set_transient( 'ekg_ct_gemeldet_' . $einmal, 1, DAY_IN_SECONDS );
	}
	$an = wp_list_pluck( ekg_freigebende( array( EKG_HAUPTBEREICH ) ), 'user_email' ) ?: array( get_option( 'admin_email' ) );
	foreach ( $an as $adresse ) {
		wp_mail( $adresse, $betreff, $text );
	}
}
