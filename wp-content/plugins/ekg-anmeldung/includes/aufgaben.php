<?php
/** Aufgaben im Hintergrund: Nachrichten in kleinen Paketen, Erinnerungen, Löschen nach Ablauf. */
defined( 'ABSPATH' ) || exit;

const EKG_ANM_PAKET = 10;   // Mails je Aufruf, damit kein Aufruf zu lange dauert
const EKG_ANM_POST  = '_ekg_anm_post';

/** Merkt eine Nachricht an mehrere vor. false, wenn noch eine andere unterwegs ist. */
function ekg_anm_post_vormerken( int $termin, string $betreff, string $text, array $ids ): bool {
	return ekg_anm_gesperrt( $termin, static function () use ( $termin, $betreff, $text, $ids ): bool {
		$laufend = get_post_meta( $termin, EKG_ANM_POST, true );
		if ( ! empty( $laufend['offen'] ) ) {
			return false;
		}
		update_post_meta( $termin, EKG_ANM_POST, wp_slash( array( 'betreff' => $betreff, 'text' => $text, 'offen' => array_values( $ids ), 'gesendet' => 0, 'fehler' => 0 ) ) );
		return true;
	} ) ?? false;
}

/** Verschickt das nächste Paket und plant das folgende. */
function ekg_anm_post_weiter( int $termin ): void {
	$paket = ekg_anm_gesperrt( $termin, static function () use ( $termin ): array {
		wp_cache_delete( $termin, 'post_meta' );
		$post = get_post_meta( $termin, EKG_ANM_POST, true );
		if ( empty( $post['offen'] ) ) {
			return array();
		}
		$ids           = array_splice( $post['offen'], 0, EKG_ANM_PAKET );
		update_post_meta( $termin, EKG_ANM_POST, wp_slash( $post ) );
		return array( $post, $ids );
	} );
	if ( ! $paket ) {
		return;
	}
	[ $post, $ids ] = $paket;
	if ( $post['offen'] && ! wp_next_scheduled( 'ekg_anmeldung_post', array( $termin ) ) ) {
		wp_schedule_single_event( time() + 60, 'ekg_anmeldung_post', array( $termin ) );
	}
	$gut = 0;
	foreach ( $ids as $id ) {
		$gut += (int) ekg_anm_mail( $id, 'nachricht', $post['betreff'], $post['text'] );
	}
	ekg_anm_gesperrt( $termin, static function () use ( $termin, $gut, $ids ): void {
		wp_cache_delete( $termin, 'post_meta' );
		$post             = (array) get_post_meta( $termin, EKG_ANM_POST, true );
		$post['gesendet'] = ( $post['gesendet'] ?? 0 ) + $gut;
		$post['fehler']   = ( $post['fehler'] ?? 0 ) + count( $ids ) - $gut;
		update_post_meta( $termin, EKG_ANM_POST, wp_slash( $post ) );
	} );
}
add_action( 'ekg_anmeldung_post', 'ekg_anm_post_weiter' );

add_action( 'init', static function (): void {
	if ( ! wp_next_scheduled( 'ekg_anmeldung_taeglich' ) ) {
		wp_schedule_event( time() + 300, 'twicedaily', 'ekg_anmeldung_taeglich' );
	}
} );

function ekg_anm_termine_mit_anmeldungen(): array {
	return array_map( 'intval', $GLOBALS['wpdb']->get_col( 'SELECT DISTINCT termin FROM ' . ekg_anm_tabelle() ) );   // phpcs:ignore
}

/** Erinnert rechtzeitig vor dem ersten Termin. Je Aufruf ein Paket, der Rest folgt kurz darauf. */
function ekg_anm_erinnern(): void {
	global $wpdb;
	$rest = EKG_ANM_PAKET;
	foreach ( ekg_anm_termine_mit_anmeldungen() as $termin ) {
		$k = ekg_anm_konfig( $termin );
		$b = $k ? ekg_anm_zeitraum( $termin )['beginn'] : '';
		if ( ! $b || ! $k['erinnern_tage'] || 'publish' !== get_post_status( $termin ) || get_post_meta( $termin, 'ekg_abgesagt', true ) || ekg_anm_jetzt() >= $b || substr( ekg_anm_jetzt(), 0, 10 ) < wp_date( 'Y-m-d', strtotime( substr( $b, 0, 10 ) . ' 12:00 UTC' ) - $k['erinnern_tage'] * DAY_IN_SECONDS ) ) {
			continue;
		}
		// Wer sich erst nach dem Erinnerungstag anmeldet, hat gerade eine Bestätigung bekommen. Eine Erinnerung kommt frühestens zwei Tage später.
		$ids = $wpdb->get_col( $wpdb->prepare( 'SELECT id FROM ' . ekg_anm_tabelle() . " WHERE termin = %d AND status = 'angemeldet' AND erinnert = 0 AND eingang < %s ORDER BY id LIMIT %d", $termin, wp_date( 'Y-m-d H:i:s', time() - 2 * DAY_IN_SECONDS ), $rest ) );   // phpcs:ignore
		foreach ( $ids as $id ) {
			if ( $wpdb->update( ekg_anm_tabelle(), array( 'erinnert' => 1 ), array( 'id' => $id, 'erinnert' => 0 ) ) ) {
				ekg_anm_mail( (int) $id, 'erinnerung' );
			}
		}
		$rest -= count( $ids );
		if ( $rest < 1 ) {
			wp_schedule_single_event( time() + 60, 'ekg_anmeldung_erinnern' );
			return;
		}
	}
}
add_action( 'ekg_anmeldung_erinnern', 'ekg_anm_erinnern' );

/**
 * Löscht abgelaufene Anmeldungen. Es bleiben nur Zahlen beim Termin.
 * Warteliste, Stornierte und Abgemeldete gehen mit dem Ende des Termins, Angemeldete nach der eingestellten Frist.
 * Bei Reihen ohne Ende gilt ein Jahr nach Eingang.
 */
function ekg_anm_aufraeumen(): void {
	global $wpdb;
	$t = ekg_anm_tabelle();
	foreach ( ekg_anm_termine_mit_anmeldungen() as $termin ) {
		if ( 'veranstaltung' !== get_post_type( $termin ) ) {
			$wpdb->delete( $t, array( 'termin' => $termin ) );
			continue;
		}
		$ende = ekg_anm_zeitraum( $termin )['ende'];
		if ( ! $ende ) {
			$wpdb->query( $wpdb->prepare( "DELETE FROM $t WHERE termin = %d AND eingang < %s", $termin, wp_date( 'Y-m-d H:i:s', time() - YEAR_IN_SECONDS ) ) );   // phpcs:ignore
			continue;
		}
		if ( ekg_anm_jetzt() <= $ende ) {
			continue;
		}
		$s = ekg_anm_stand( $termin );
		if ( ! get_post_meta( $termin, '_ekg_anm_statistik', true ) ) {
			update_post_meta( $termin, '_ekg_anm_statistik', array( 'personen' => $s['angemeldet'], 'warteliste' => $s['warteliste'], 'anmeldungen' => $s['anmeldungen']['angemeldet'] ?? 0 ) );
		}
		$wpdb->query( $wpdb->prepare( "DELETE FROM $t WHERE termin = %d AND status <> 'angemeldet'", $termin ) );   // phpcs:ignore
		$wochen = ekg_anm_konfig( $termin )['loeschen_wochen'] ?? 4;
		$frist  = ( new DateTimeImmutable( $ende, wp_timezone() ) )->modify( '+' . $wochen . ' weeks' )->format( 'Y-m-d\TH:i' );
		if ( ekg_anm_jetzt() > $frist ) {
			$wpdb->delete( $t, array( 'termin' => $termin ) );
			delete_post_meta( $termin, EKG_ANM_POST );
		}
	}
}

add_action( 'ekg_anmeldung_taeglich', static function (): void {
	ekg_anm_aufraeumen();
	ekg_anm_erinnern();
} );
