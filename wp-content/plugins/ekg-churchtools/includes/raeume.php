<?php
/** Räume: Liste aus ChurchTools übernehmen und im Editor die Belegung prüfen. Gebucht wird nur in ChurchTools. */
defined( 'ABSPATH' ) || exit;

/**
 * Nummern der Ressourcenarten, die als Räume gelten. ChurchTools verwaltet auch Geräte wie Beamer als Ressourcen.
 * Ohne eigene Auswahl zählen die Arten, die „Raum“ oder „Räume“ heißen. Leer heißt: nicht unterscheidbar, dann gelten alle.
 *
 * @param array<int,string> $arten
 * @return int[]
 */
function ekg_ct_raumarten( array $arten ): array {
	$gewaehlt = array_intersect( ekg_ct_nummern( EKG_CT_Api::optionen()['raumarten'] ), array_keys( $arten ) );
	return array_values( $gewaehlt ?: array_keys( preg_grep( '/r(au|äu)m|room/iu', $arten ) ) );
}

/** @return array<int,string>|WP_Error Ressourcenarten mit Namen */
function ekg_ct_ressourcenarten() {
	$liste = EKG_CT_Api::liste( '/api/resourcetypes' );
	return is_wp_error( $liste ) ? $liste : array_filter( array_map( 'sanitize_text_field', array_column( array_filter( $liste, 'is_array' ), 'name', 'id' ) ) );
}

/** Entfernt einen früher übernommenen Eintrag, der kein Raum ist. Was an einem Termin hängt im Kalenderfilter steht oder als Raum für neue Gottesdienste eingestellt ist, bleibt. */
function ekg_ct_geraet_entfernen( ?WP_Term $t ): bool {
	return $t && EKG_CT_Api::optionen()['raum'] !== $t->slug && ! get_term_meta( $t->term_id, 'ekg_im_filter', true ) && ! get_objects_in_term( $t->term_id, 'raum' ) && true === wp_delete_term( $t->term_id, 'raum' );
}

function ekg_ct_raeume_abgleichen() {
	$liste = EKG_CT_Api::liste( '/api/resources' );
	if ( is_wp_error( $liste ) ) {
		return $liste;
	}
	$arten     = ekg_ct_ressourcenarten();
	$raumarten = is_wp_error( $arten ) ? array() : ekg_ct_raumarten( $arten );
	$begriffe = get_terms( array( 'taxonomy' => 'raum', 'hide_empty' => false ) );
	$nach_ct  = array();
	$nach_name = array();
	foreach ( $begriffe as $t ) {
		$ct = (int) get_term_meta( $t->term_id, 'ekg_ct_raum', true );
		if ( $ct ) {
			$nach_ct[ $ct ] = $t;
		}
		$nach_name[ mb_strtolower( $t->name ) ] = $t;
	}
	$zahl = array( 'neu' => 0, 'verbunden' => 0, 'geraete' => 0, 'entfernt' => 0 );
	foreach ( $liste as $r ) {
		$ct   = (int) ( $r['id'] ?? 0 );
		$name = sanitize_text_field( $r['name'] ?? '' );
		if ( ! $ct || '' === $name ) {
			continue;
		}
		if ( $raumarten && isset( $r['resourceTypeId'] ) && ! in_array( (int) $r['resourceTypeId'], $raumarten, true ) ) {
			++$zahl['geraete'];
			$zahl['entfernt'] += (int) ekg_ct_geraet_entfernen( $nach_ct[ $ct ] ?? null );
			continue;
		}
		$t = $nach_ct[ $ct ] ?? $nach_name[ mb_strtolower( $name ) ] ?? null;
		if ( ! $t ) {
			$neu = wp_insert_term( $name, 'raum' );
			if ( is_wp_error( $neu ) ) {
				continue;
			}
			// Neue Räume erscheinen erst im öffentlichen Kalenderfilter, wenn jemand sie dafür auswählt.
			update_term_meta( $neu['term_id'], 'ekg_im_filter', 0 );
			update_term_meta( $neu['term_id'], 'ekg_ct_raum', $ct );
			++$zahl['neu'];
			continue;
		}
		if ( $t->name !== $name ) {
			wp_update_term( $t->term_id, 'raum', array( 'name' => $name ) );
		}
		update_term_meta( $t->term_id, 'ekg_ct_raum', $ct );
		++$zahl['verbunden'];
	}
	return $zahl;
}
add_action( 'ekg_ct_abgleich', static function (): void {
	if ( EKG_CT_Api::optionen()['aktiv'] ) {
		ekg_ct_raeume_abgleichen();
	}
}, 20 );

/** Neuere ChurchTools-Versionen verschachteln Buchungen in „base“ und „calculated“, ältere nicht. */
function ekg_ct_buchung_lesen( array $b ): array {
	$basis = $b['base'] ?? $b;
	$zeit  = $b['calculated'] ?? $basis;
	return array(
		'id'     => (int) ( $basis['id'] ?? 0 ),
		'raum'   => (string) ( $basis['resource']['name'] ?? '' ),
		'status' => (int) ( $basis['statusId'] ?? 2 ),
		'ganz'   => ! empty( $basis['allDay'] ) || ! empty( $basis['isAllDay'] ),
		'beginn' => (string) ( $zeit['startDate'] ?? '' ),
		'ende'   => (string) ( $zeit['endDate'] ?? '' ),
	);
}

add_filter( 'ekg_raumpruefung', static function ( array $antwort, array $raeume, array $termine, int $post_id ): array {
	if ( ! $raeume || ! $termine || get_post_meta( $post_id, 'ekg_ct_id', true ) ) {
		return $antwort;
	}
	$link = array( 'link' => EKG_CT_Api::link( '/?q=churchresource' ), 'linktext' => 'Raumbuchung in ChurchTools öffnen' );
	$ids  = array_filter( array_map( static fn( $t ) => (int) get_term_meta( $t->term_id, 'ekg_ct_raum', true ), $raeume ) );
	if ( ! $ids || ! EKG_CT_Api::bereit() ) {
		$antwort['quellen'][] = array( 'status' => 'info', 'titel' => EKG_CT_Api::bereit() ? 'Dieser Raum ist nicht mit ChurchTools verbunden.' : 'ChurchTools ist noch nicht eingerichtet.', 'konflikte' => array() ) + ( EKG_CT_Api::bereit() ? $link : array() );
		return $antwort;
	}
	$letzter = end( $termine );
	$grenze  = wp_date( 'Y-m-d', strtotime( '+12 months' ) );
	$bis     = min( substr( $letzter['ende'] ?: $letzter['beginn'], 0, 10 ), $grenze );
	$b       = EKG_CT_Api::get( '/api/bookings', array( 'resource_ids' => array_values( $ids ), 'from' => substr( $termine[0]['beginn'], 0, 10 ), 'to' => $bis ), 10 );
	if ( is_wp_error( $b ) || ! isset( $b['data'] ) ) {
		$antwort['quellen'][] = array( 'status' => 'warning', 'titel' => ( is_wp_error( $b ) ? $b->get_error_message() : 'Unerwartete Antwort von ChurchTools.' ) . ' Der Termin lässt sich trotzdem speichern.', 'konflikte' => array() ) + $link;
		return $antwort;
	}
	$eigene    = array_map( 'intval', explode( ',', (string) get_post_meta( $post_id, 'ekg_ct_buchungen', true ) ) );
	$konflikte = array();
	foreach ( $b['data'] as $roh ) {
		$x = ekg_ct_buchung_lesen( $roh );
		if ( ! in_array( $x['status'], array( 1, 2 ), true ) || in_array( $x['id'], $eigene, true ) ) {
			continue;   // abgelehnt, gelöscht oder die eigene Buchung
		}
		$von  = $x['ganz'] ? substr( $x['beginn'], 0, 10 ) . 'T00:00' : EKG_CT_Api::ortszeit( $x['beginn'] );
		$nach = $x['ganz'] ? substr( $x['ende'], 0, 10 ) . 'T23:59' : EKG_CT_Api::ortszeit( $x['ende'] );
		foreach ( $termine as $t ) {
			$t_ende = $t['ende'] ?: date_create_immutable( $t['beginn'], new DateTimeZone( 'UTC' ) )->modify( '+1 hour' )->format( 'Y-m-d\TH:i' );
			if ( $von < $t_ende && $nach > $t['beginn'] ) {
				$konflikte[] = array(
					'text'    => ekg_datum_text( $t['beginn'], 'D, j. M Y' ) . ': ' . ( $x['ganz'] ? 'ganztägig' : ekg_uhr( substr( $von, 11 ) ) . ' bis ' . ekg_uhr( substr( $nach, 11 ) ) . ' Uhr' ) . ( $x['raum'] && count( $ids ) > 1 ? ', ' . $x['raum'] : '' ) . ( 1 === $x['status'] ? ' (angefragt)' : '' ),
					'buchung' => $x['id'],
				);
			}
		}
	}
	$erster = $termine[0];
	$antwort['quellen'][] = $konflikte
		? array( 'status' => 'warning', 'titel' => 'In ChurchTools schon belegt:', 'konflikte' => array_slice( $konflikte, 0, 30 ) ) + $link
		: array(
			'status'    => 'success',
			'titel'     => 'Raum ist in ChurchTools frei.',
			'konflikte' => array(),
			'angaben'   => 'Zum Eintragen: ' . implode( ', ', wp_list_pluck( $raeume, 'name' ) ) . ', ' . ekg_datum_text( $erster['beginn'], 'j. n. Y' ) . ', ' . ekg_uhr( substr( $erster['beginn'], 11 ) ) . ( $erster['ende'] ? ' bis ' . ekg_uhr( substr( $erster['ende'], 11 ) ) : '' ) . ' Uhr' . ( count( $termine ) > 1 ? ' und weitere Termine der Serie' : '' ) . '. Die Anzeige gilt für den Moment der Abfrage.',
		) + $link;
	return $antwort;
}, 10, 4 );
