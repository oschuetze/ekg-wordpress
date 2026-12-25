<?php
/**
 * Versand in Paketen.
 *
 * Beim Start wird der Inhalt eingefroren und je Abonnement eine Zeile in die Warteschlange gelegt. Jede Zeile wird vor dem Senden
 * auf „unterwegs“ gesetzt. Bricht der Server mittendrin ab, geht dieselbe Mail deshalb nicht ein zweites Mal hinaus.
 * Fehlgeschlagene Mails werden dreimal versucht. Weiter geht es durch die offene Verwaltungsseite, durch Besuche oder durch den Cronjob.
 */
defined( 'ABSPATH' ) || exit;

const EKG_NL_VERSUCHE   = 3;
const EKG_NL_PRO_STUNDE = 40;   // Voreinstellung. Manche Anbieter erlauben neuen Postfächern nur 50 Mails je Stunde.

function ekg_nl_pro_stunde(): int {
	return max( 1, (int) get_option( 'ekg_newsletter_pro_stunde', EKG_NL_PRO_STUNDE ) );
}

/** Was fehlt noch, bevor die Ausgabe verschickt werden kann? @return string[] */
function ekg_nl_fehlt( int $ausgabe ): array {
	$post  = get_post( $ausgabe );
	$liste = ekg_nl_liste_von( $ausgabe );
	$l     = ekg_nl_listen()[ $liste ] ?? null;
	$fehlt = array();
	if ( ! $post || 'private' !== $post->post_status || ! $l || ! ekg_nl_ist_aktiv( $l ) ) {
		return array( 'Die Liste ist ausgeschaltet. Einschalten kann sie die Administration unter Newsletter > Listen.' );
	}
	if ( '' === ekg_nl_betreff( $post ) ) {
		$fehlt[] = 'Der Betreff fehlt.';
	}
	if ( '' === trim( wp_strip_all_tags( ekg_nl_bloecke_html( $post->post_content ), true ) ) && ! str_contains( $post->post_content, '<img' ) ) {
		$fehlt[] = 'Die Ausgabe hat noch keinen Inhalt.';
	}
	if ( $ohne = ekg_bilder_ohne_copyright( ekg_bilder_in( $post->post_content ) ) ) {
		$fehlt[] = ekg_copyright_fehler( $ohne );
	}
	if ( ! ekg_nl_anzahl( $liste ) ) {
		$fehlt[] = 'Die Liste hat noch keine bestätigten Abonnenten.';
	}
	return $fehlt;
}

/** Führt etwas aus, während kein anderer Aufruf den Stand dieser Ausgabe ändert. null, wenn die Sperre nicht zu bekommen war. */
function ekg_nl_gesperrt( int $ausgabe, callable $tun ) {
	global $wpdb;
	$name = 'ekg_nl_' . substr( md5( DB_NAME . ekg_nl_tabelle() ), 0, 12 ) . '_' . $ausgabe;
	if ( '1' !== (string) $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s, 10)', $name ) ) ) {
		return null;
	}
	try {
		wp_cache_delete( $ausgabe, 'post_meta' );
		return $tun();
	} finally {
		$wpdb->query( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', $name ) );
	}
}

function ekg_nl_stand_setzen( int $ausgabe, array $neu ): void {
	update_post_meta( $ausgabe, EKG_NL_VERSAND, wp_slash( array_merge( ekg_nl_stand( $ausgabe ), $neu ) ) );
}

/** Startet den Versand. @return string[] Hinderungsgründe, leer bei Erfolg */
function ekg_nl_starten( int $ausgabe ): array {
	return ekg_nl_gesperrt( $ausgabe, static function () use ( $ausgabe ): array {
		global $wpdb;
		if ( in_array( ekg_nl_stand( $ausgabe )['stand'], array( 'laeuft', 'fertig' ), true ) ) {
			return array( 'Diese Ausgabe ist schon verschickt oder gerade unterwegs.' );
		}
		if ( $fehlt = ekg_nl_fehlt( $ausgabe ) ) {
			return $fehlt;
		}
		$post = get_post( $ausgabe );
		$wpdb->query( $wpdb->prepare( 'INSERT IGNORE INTO ' . ekg_nl_tabelle( 'post' ) . ' (ausgabe, abo) SELECT %d, id FROM ' . ekg_nl_tabelle() . ' WHERE liste = %s AND aktiv = 1', $ausgabe, ekg_nl_liste_von( $ausgabe ) ) );   // phpcs:ignore
		ekg_nl_stand_setzen( $ausgabe, array( 'stand' => 'laeuft', 'zeit' => time(), 'problem' => '', 'betreff' => ekg_nl_betreff( $post ), 'html' => ekg_nl_inhalt( $post->post_content ) ) );
		return array();
	} ) ?? array( 'Gerade läuft ein anderer Vorgang zu dieser Ausgabe. Bitte versuchen Sie es noch einmal.' );
}

/** Merkt den Versand für später vor. @return string[] Hinderungsgründe */
function ekg_nl_planen( int $ausgabe, int $zeit ): array {
	return ekg_nl_gesperrt( $ausgabe, static function () use ( $ausgabe, $zeit ): array {
		if ( in_array( ekg_nl_stand( $ausgabe )['stand'], array( 'laeuft', 'fertig' ), true ) ) {
			return array( 'Diese Ausgabe ist schon verschickt oder gerade unterwegs.' );
		}
		if ( $fehlt = ekg_nl_fehlt( $ausgabe ) ) {
			return $fehlt;
		}
		ekg_nl_stand_setzen( $ausgabe, array( 'stand' => 'geplant', 'zeit' => $zeit, 'problem' => '' ) );
		ekg_nl_wecken( $ausgabe, $zeit );
		return array();
	} ) ?? array( 'Gerade läuft ein anderer Vorgang zu dieser Ausgabe. Bitte versuchen Sie es noch einmal.' );
}

function ekg_nl_planung_aufheben( int $ausgabe ): void {
	ekg_nl_gesperrt( $ausgabe, static function () use ( $ausgabe ): void {
		if ( 'geplant' === ekg_nl_stand( $ausgabe )['stand'] ) {
			ekg_nl_stand_setzen( $ausgabe, array( 'stand' => '', 'zeit' => 0 ) );
			wp_clear_scheduled_hook( 'ekg_newsletter_weiter', array( $ausgabe ) );
		}
	} );
}

function ekg_nl_wecken( int $ausgabe, int $zeit ): void {
	wp_clear_scheduled_hook( 'ekg_newsletter_weiter', array( $ausgabe ) );
	wp_schedule_single_event( $zeit, 'ekg_newsletter_weiter', array( $ausgabe ) );
}

/** Zahlen zum laufenden Versand. */
function ekg_nl_zahlen( int $ausgabe ): array {
	global $wpdb;
	$z = array( 'offen' => 0, 'unterwegs' => 0, 'gesendet' => 0, 'fehler' => 0 );
	foreach ( $wpdb->get_results( $wpdb->prepare( 'SELECT stand, COUNT(*) n FROM ' . ekg_nl_tabelle( 'post' ) . ' WHERE ausgabe = %d GROUP BY stand', $ausgabe ) ) as $r ) {   // phpcs:ignore
		$z[ $r->stand ] = (int) $r->n;
	}
	return $z;
}

/** Eine Mail an ein Abonnement, mit Abbestellen-Knopf für Mailprogramme (RFC 8058). */
function ekg_nl_zustellen( object $abo, array $stand ): bool {
	$link = ekg_nl_link( 'abmelden', $abo->d['token'] );
	return ekg_nl_senden( $abo->liste, $abo->d['mail'], $stand['betreff'], ekg_nl_mail_html( $stand['html'], $stand['betreff'], $abo->liste, $abo->d['token'] ), array(
		'Content-Type: text/html; charset=UTF-8',
		'List-Unsubscribe: <' . $link . '>',
		'List-Unsubscribe-Post: List-Unsubscribe=One-Click',
	) );
}

/** Verschickt höchstens $sekunden lang und plant den Rest. */
function ekg_nl_paket( int $ausgabe, int $sekunden ): void {
	global $wpdb;
	wp_cache_delete( $ausgabe, 'post_meta' );
	$stand = ekg_nl_stand( $ausgabe );
	if ( 'laeuft' !== $stand['stand'] || 'private' !== get_post_status( $ausgabe ) ) {
		return;
	}
	ignore_user_abort( true );
	$t          = ekg_nl_tabelle( 'post' );
	$beginn     = microtime( true );
	$pannen     = 0;
	$fruehstens = 0;
	// Wer hier hängt, wurde beim Senden unterbrochen. Ob die Mail ankam, weiß niemand, deshalb kein zweiter Versuch von selbst.
	$wpdb->query( $wpdb->prepare( "UPDATE $t SET stand = 'fehler' WHERE ausgabe = %d AND stand = 'unterwegs' AND zeit < %d", $ausgabe, time() - 600 ) );   // phpcs:ignore
	while ( microtime( true ) - $beginn < $sekunden && $pannen < 3 ) {
		$fenster = $wpdb->get_row( $wpdb->prepare( "SELECT COUNT(*) n, MIN(zeit) erste FROM $t WHERE zeit > %d", time() - HOUR_IN_SECONDS ) );   // phpcs:ignore
		if ( (int) $fenster->n >= ekg_nl_pro_stunde() ) {
			$fruehstens = (int) $fenster->erste + HOUR_IN_SECONDS + 5;
			break;
		}
		$nr = (int) $wpdb->get_var( $wpdb->prepare( "SELECT abo FROM $t WHERE ausgabe = %d AND stand = 'offen' AND ab <= %d ORDER BY abo LIMIT 1", $ausgabe, time() ) );   // phpcs:ignore
		if ( ! $nr ) {
			break;
		}
		if ( ! $wpdb->query( $wpdb->prepare( "UPDATE $t SET stand = 'unterwegs', zeit = %d, versuche = versuche + 1 WHERE ausgabe = %d AND abo = %d AND stand = 'offen'", time(), $ausgabe, $nr ) ) ) {   // phpcs:ignore
			continue;   // ein gleichzeitiger Aufruf war schneller
		}
		$abo = ekg_nl_abo( $nr );
		if ( ! $abo ) {
			$wpdb->delete( $t, array( 'ausgabe' => $ausgabe, 'abo' => $nr ) );   // inzwischen abgemeldet
			continue;
		}
		$ok     = $abo->lesbar && ekg_nl_zustellen( $abo, $stand );
		$pannen = $ok ? 0 : $pannen + 1;
		$wpdb->query( $wpdb->prepare( "UPDATE $t SET stand = %s, ab = %d WHERE ausgabe = %d AND abo = %d AND stand = 'unterwegs'", $ok ? 'gesendet' : 'offen', $ok ? 0 : time() + 900, $ausgabe, $nr ) );   // phpcs:ignore
		if ( ! $ok ) {
			$wpdb->query( $wpdb->prepare( "UPDATE $t SET stand = 'fehler' WHERE ausgabe = %d AND abo = %d AND stand = 'offen' AND versuche >= %d", $ausgabe, $nr, EKG_NL_VERSUCHE ) );   // phpcs:ignore
		}
	}
	if ( $pannen >= 3 ) {
		$fruehstens = time() + 900;   // Der Mailserver antwortet wohl nicht. Später weiter, statt alle Versuche zu verbrauchen.
	}
	$z = ekg_nl_zahlen( $ausgabe );
	if ( $z['offen'] || $z['unterwegs'] ) {
		$ab = (int) $wpdb->get_var( $wpdb->prepare( "SELECT MIN(ab) FROM $t WHERE ausgabe = %d AND stand = 'offen'", $ausgabe ) );   // phpcs:ignore
		ekg_nl_wecken( $ausgabe, max( time() + 60, $ab, $fruehstens ) );
		return;
	}
	ekg_nl_gesperrt( $ausgabe, static function () use ( $ausgabe ): void {
		$z = ekg_nl_zahlen( $ausgabe );
		if ( 'laeuft' === ekg_nl_stand( $ausgabe )['stand'] && ! $z['offen'] && ! $z['unterwegs'] ) {
			ekg_nl_stand_setzen( $ausgabe, array( 'stand' => 'fertig', 'ende' => time(), 'gesendet' => $z['gesendet'], 'fehler' => $z['fehler'] ) );
			wp_clear_scheduled_hook( 'ekg_newsletter_weiter', array( $ausgabe ) );
		}
	} );
}

/** Gescheiterte noch einmal versuchen. */
function ekg_nl_fehler_wiederholen( int $ausgabe ): void {
	ekg_nl_gesperrt( $ausgabe, static function () use ( $ausgabe ): void {
		if ( 'fertig' === ekg_nl_stand( $ausgabe )['stand'] && $GLOBALS['wpdb']->update( ekg_nl_tabelle( 'post' ), array( 'stand' => 'offen', 'versuche' => 0, 'ab' => 0 ), array( 'ausgabe' => $ausgabe, 'stand' => 'fehler' ) ) ) {
			ekg_nl_stand_setzen( $ausgabe, array( 'stand' => 'laeuft' ) );
		}
	} );
}

/** Aus der Aufgabenliste: Geplantes starten, Angefangenes fortsetzen. */
function ekg_nl_weiter( int $ausgabe ): void {
	$s = ekg_nl_stand( $ausgabe );
	if ( 'geplant' === $s['stand'] && $s['zeit'] <= time() ) {
		$fehlt = ekg_nl_starten( $ausgabe );
		if ( $fehlt && 'geplant' === ekg_nl_stand( $ausgabe )['stand'] ) {
			ekg_nl_stand_setzen( $ausgabe, array( 'stand' => '', 'zeit' => 0, 'problem' => 'Der geplante Versand am ' . ekg_nl_zeit( $s['zeit'] ) . ' ging nicht: ' . implode( ' ', $fehlt ) ) );
			return;
		}
	}
	ekg_nl_paket( $ausgabe, 30 );   // bei IONOS darf ein Aufruf 60 Sekunden dauern
}
add_action( 'ekg_newsletter_weiter', 'ekg_nl_weiter' );

add_action( 'init', static function (): void {
	if ( ! wp_next_scheduled( 'ekg_newsletter_taeglich' ) ) {
		wp_schedule_event( time() + 300, 'twicedaily', 'ekg_newsletter_taeglich' );
	}
} );

/** Räumt auf und weckt Ausgaben, deren Aufgabe verloren ging. */
add_action( 'ekg_newsletter_taeglich', static function (): void {
	global $wpdb;
	ekg_nl_aufraeumen();
	foreach ( get_posts( array( 'post_type' => 'ekg_ausgabe', 'post_status' => 'private', 'numberposts' => -1, 'fields' => 'ids', 'meta_key' => EKG_NL_VERSAND ) ) as $id ) {
		$s = ekg_nl_stand( $id );
		if ( in_array( $s['stand'], array( 'geplant', 'laeuft' ), true ) && ! wp_next_scheduled( 'ekg_newsletter_weiter', array( $id ) ) ) {
			ekg_nl_wecken( $id, max( time(), 'geplant' === $s['stand'] ? $s['zeit'] : 0 ) );
		}
		if ( 'fertig' === $s['stand'] && $s['ende'] < time() - DAY_IN_SECONDS ) {
			// Wer was bekommen hat, muss nicht gespeichert bleiben. Die Zahlen stehen an der Ausgabe, gescheiterte bleiben 30 Tage sichtbar.
			$wpdb->query( $wpdb->prepare( 'DELETE FROM ' . ekg_nl_tabelle( 'post' ) . " WHERE ausgabe = %d AND ( stand = 'gesendet' OR zeit < %d )", $id, time() - 30 * DAY_IN_SECONDS ) );   // phpcs:ignore
		}
	}
} );
