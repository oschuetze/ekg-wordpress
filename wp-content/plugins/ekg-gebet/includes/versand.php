<?php
/**
 * Mails und Push-Nachrichten. In keiner steht der Text eines Anliegens, damit auf dem Sperrbildschirm und im Postfach niemand mitliest.
 * Verschickt wird im Hintergrund, gleich nach dem Veröffentlichen und danach stündlich.
 */
defined( 'ABSPATH' ) || exit;

/** Mail im Rahmen der Website. $fuss: Text und Link unter der Anschrift. */
function ekg_ge_mail( string $an, string $betreff, string $html, string $fuss = '', array $kopf = array() ): bool {
	// In der Textfassung stehen die Adressen der Links, sonst fehlte dort auch die zum Abmelden.
	$klartext = static function ( $post ): void {
		$t = preg_replace( '~<(title|style)\b.*?</\1>~is', '', $post->Body );
		$t = preg_replace_callback( '~<a\b[^>]*href="([^"]+)"[^>]*>(.*?)</a>~is', static function ( array $t ): string {
			$text = trim( wp_strip_all_tags( $t[2] ) );
			return $text === $t[1] || str_starts_with( $t[1], 'mailto:' ) ? $text : $text . ' (' . $t[1] . ')';
		}, preg_replace( '~\s+~u', ' ', $t ) );
		$t = html_entity_decode( wp_strip_all_tags( preg_replace( array( '~<br\s*/?>~i', '~</(p|tr|h\d)>~i' ), array( "\n", "\n\n" ), $t ) ), ENT_QUOTES | ENT_HTML5, 'UTF-8' );
		$post->AltBody = trim( preg_replace( array( '/[ \t]*\n[ \t]*/', '/\n{3,}/' ), array( "\n", "\n\n" ), $t ) );
	};
	add_action( 'phpmailer_init', $klartext, 20 );
	$ok = wp_mail( $an, $betreff, ekg_mail_rahmen( $html, $betreff, $fuss ), array_merge( array( 'Content-Type: text/html; charset=UTF-8' ), $kopf ) );
	remove_action( 'phpmailer_init', $klartext, 20 );
	return (bool) $ok;
}

function ekg_ge_mail_link( string $url, string $text ): string {
	return '<p><a href="' . esc_url( $url ) . '" style="color:#8d197c;font-weight:600;">' . esc_html( $text ) . '</a></p>';
}

function ekg_ge_fuss_link( string $url, string $text ): string {
	return '<a href="' . esc_url( $url ) . '" style="color:#ffffff;">' . esc_html( $text ) . '</a>';
}

/** Bescheid an alle, die ein Anliegen dieser Art lesen dürfen. */
function ekg_ge_mail_zustaendige( string $art, string $betreff ): void {
	foreach ( ekg_ge_zustaendige( $art ) as $u ) {
		ekg_ge_mail( $u->user_email, $betreff, '<p>Guten Tag,</p><p>' . esc_html( $betreff ) . '. Auf der Website steht, dass Anliegen ' . esc_html( ekg_ge_tage_text() ) . ' gelesen werden. Der Text steht aus Rücksicht nicht in dieser Mail.</p>' . ekg_ge_mail_link( admin_url( 'admin.php?page=ekg-gebet' ), 'In WordPress lesen' ) );
	}
}

function ekg_ge_mail_bestaetigen( object $abo ): bool {
	return ekg_ge_mail( $abo->d['mail'], 'Bitte bestätigen: Nachricht bei neuen Gebetsanliegen', '<p>Guten Tag,</p><p>für diese Adresse wurden Nachrichten bei neuen Gebetsanliegen bestellt, ' . esc_html( EKG_GE_TAKTE[ $abo->takt ][1] ) . '. Bitte bestätigen Sie das über diesen Link, erst dann sind Sie angemeldet:</p>'
		. ekg_ge_mail_link( ekg_ge_link( 'bestaetigen', $abo->d['token'] ), 'Anmeldung bestätigen' ) . '<p>Der Link gilt ' . EKG_GE_FRIST_TAGE . ' Tage. Waren Sie das nicht? Dann brauchen Sie nichts zu tun, Ihre Adresse wird von selbst gelöscht.</p>' );
}

function ekg_ge_mail_schon_da( object $abo, string $takt ): bool {
	$anders = $takt !== $abo->takt;
	return ekg_ge_mail( $abo->d['mail'], 'Sie sind schon angemeldet: Gebetsanliegen', '<p>Guten Tag,</p><p>Sie bekommen schon Nachricht bei neuen Gebetsanliegen, ' . esc_html( EKG_GE_TAKTE[ $abo->takt ][1] ) . '.' . ( $anders ? ' Gerade wurde eine andere Häufigkeit gewählt: ' . esc_html( EKG_GE_TAKTE[ $takt ][1] ) . '.</p>' : ' Sie brauchen nichts weiter zu tun.</p>' )
		. ( $anders ? ekg_ge_mail_link( add_query_arg( 'takt', $takt, ekg_ge_link( 'bestaetigen', $abo->d['token'] ) ), 'Häufigkeit ändern' ) : '' ) . ekg_ge_mail_link( ekg_ge_link( 'abmelden', $abo->d['token'] ), 'Abmelden' ) );
}

/* ---------- Rückmeldung an den Absender ---------- */

/** Unterschrift für die Links in Mails an den Absender. Sie hängt an der Adresse: Wird sie gelöscht oder geändert, gelten alte Links nicht mehr. */
function ekg_ge_mail_siegel( object $a ): string {
	return substr( hash_hmac( 'sha256', 'rueckmeldung|' . $a->id . '|' . strtolower( $a->d['mail'] ), wp_salt( 'auth' ) ), 0, 40 );
}

function ekg_ge_rueckmeldung_link( object $a ): string {
	return ekg_ge_link( 'mail', $a->id . '-' . ekg_ge_mail_siegel( $a ) );
}

/** Erst bestätigen lassen: Ein Tippfehler darf den geheimen Link nicht an Fremde schicken. */
function ekg_ge_mail_rueckmeldung_bestaetigen( object $a ): bool {
	return ekg_ge_mail( $a->d['mail'], 'Bitte bestätigen: Rückmeldung per Mail', '<p>Guten Tag,</p><p>auf unserer Website wurde eine Rückmeldung an diese Adresse gewünscht. Bitte bestätigen Sie das über diesen Link:</p>' . ekg_ge_mail_link( ekg_ge_rueckmeldung_link( $a ), 'Rückmeldung bestätigen' ) . '<p>Waren Sie das nicht? Dann brauchen Sie nichts zu tun. Sie bekommen keine weitere Mail.</p>' );
}

/** Schickt Absendern, wie viele Menschen mitgebetet haben, höchstens einmal am Tag und nur, wenn jemand dazugekommen ist. */
function ekg_ge_rueckmeldungen(): void {
	global $wpdb;
	foreach ( $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM ' . ekg_ge_tabelle() . " WHERE stand = 'sichtbar' AND gebete > gemeldet AND mail_am <= %d AND bis > %d", time() - DAY_IN_SECONDS + 2 * HOUR_IN_SECONDS, time() ) ) as $z ) {   // phpcs:ignore
		$a = ekg_ge_auspacken( $z );
		if ( ! $a->d['mail_ok'] || ! is_email( $a->d['mail'] ) ) {
			continue;
		}
		if ( ekg_ge_mail_frei() < 1 ) {
			return;
		}
		$vorher = array( 'gemeldet' => $a->gemeldet, 'mail_am' => $a->mail_am );
		ekg_ge_aendern( $a, array( 'gemeldet' => $a->gebete, 'mail_am' => time() ) );
		$text = 1 === $a->gebete ? 'Ein Mensch hat für Sie gebetet' : $a->gebete . ' Menschen haben für Sie gebetet';
		ekg_ge_mail_zaehlen();
		if ( ! ekg_ge_mail( $a->d['mail'], $text, '<p>Guten Tag,</p><p>' . esc_html( $text ) . '.</p>' . ekg_ge_mail_link( ekg_ge_link( 'anliegen', $a->d['token'] ), 'Zu Ihrer Seite' ) . '<p>Bitte geben Sie diesen Link nicht weiter. Wer ihn kennt, sieht Ihre Seite.</p>', ekg_ge_fuss_link( ekg_ge_rueckmeldung_link( $a ), 'Keine Mails mehr' ) ) ) {
			ekg_ge_aendern( $a, $vorher );
			return;   // Meist nimmt der Mailserver gerade nichts an, in einer Stunde geht es weiter.
		}
	}
}

/* ---------- Nachricht bei neuen Anliegen ---------- */

/** Wie viele Mails in dieser Stunde noch hinausgehen dürfen. Mails des Newsletters zählen mit, sie gehen über denselben Anbieter. */
function ekg_ge_mail_frei(): int {
	$s   = (array) get_option( 'ekg_gebet_stunde', array() );
	$weg = ( $s['ab'] ?? 0 ) > time() - HOUR_IN_SECONDS ? (int) $s['n'] : 0;
	if ( function_exists( 'ekg_nl_tabelle' ) ) {
		$weg += (int) $GLOBALS['wpdb']->get_var( $GLOBALS['wpdb']->prepare( 'SELECT COUNT(*) FROM ' . ekg_nl_tabelle( 'post' ) . ' WHERE zeit > %d', time() - HOUR_IN_SECONDS ) );   // phpcs:ignore
	}
	return max( 0, (int) ekg_ge_o( 'pro_stunde' ) - $weg );
}

function ekg_ge_mail_zaehlen(): void {
	$s = (array) get_option( 'ekg_gebet_stunde', array() );
	$s = ( $s['ab'] ?? 0 ) > time() - HOUR_IN_SECONDS ? $s : array( 'ab' => time(), 'n' => 0 );
	++$s['n'];
	update_option( 'ekg_gebet_stunde', $s, false );
}

function ekg_ge_neu_text( int $n ): string {
	return 1 === $n ? 'Es gibt ein neues Gebetsanliegen' : 'Es gibt ' . $n . ' neue Gebetsanliegen';
}

/** Verschickt fällige Nachrichten. Läuft nie zweimal gleichzeitig und hört nach 25 Sekunden auf. */
function ekg_ge_verschicken(): void {
	global $wpdb;
	$t      = ekg_ge_tabelle( 'abos' );
	$zeiten = ekg_ge_offen() ? array_column( ekg_ge_sichtbare(), 'online' ) : array();
	$sperre = 'ekg_gebet_' . substr( md5( DB_NAME . $t ), 0, 12 );
	if ( ! $zeiten || '1' !== (string) $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s, 0)', $sperre ) ) ) {
		return;
	}
	$neuestes = max( $zeiten );
	$ende     = time() + 25;
	$faellig  = array();
	foreach ( EKG_GE_TAKTE as $takt => $w ) {
		$faellig[] = $wpdb->prepare( '( takt = %s AND gesendet <= %d )', $takt, time() - $w[2] );
	}
	try {
		$abos = array_map( 'ekg_ge_abo_auspacken', $wpdb->get_results( $wpdb->prepare( "SELECT * FROM $t WHERE aktiv = 1 AND gesehen < %d AND ( " . implode( ' OR ', $faellig ) . ' ) ORDER BY gesendet, id', $neuestes ) ) );   // phpcs:ignore
		$zahl = static fn( object $abo ): int => count( array_filter( $zeiten, static fn( int $z ): bool => $z > (int) $abo->gesehen ) );
		// Zuerst merken, dann senden: Bricht der Aufruf ab, bekommt niemand dieselbe Nachricht zweimal.
		$merken = static fn( object $abo ) => $wpdb->update( $t, array( 'gesehen' => $neuestes, 'gesendet' => time() ), array( 'id' => $abo->id ) );
		$zurueck = static function ( object $abo ) use ( $wpdb, $t ): void {   // später noch einmal, nach fünf Fehlern wird diese Nachricht übersprungen
			$wpdb->update( $t, (int) $abo->fehler < 4 ? array( 'gesehen' => $abo->gesehen, 'gesendet' => $abo->gesendet, 'fehler' => $abo->fehler + 1 ) : array( 'fehler' => 0 ), array( 'id' => $abo->id ) );
		};
		$pannen = 0;
		foreach ( array_filter( $abos, static fn( object $a ): bool => 'mail' === $a->weg && is_email( $a->d['mail'] ) ) as $abo ) {
			if ( time() > $ende || $pannen > 2 || ekg_ge_mail_frei() < 1 ) {
				break;
			}
			$merken( $abo );
			ekg_ge_mail_zaehlen();
			$n   = $zahl( $abo );
			$aus = ekg_ge_link( 'abmelden', $abo->d['token'] );
			$ok  = ekg_ge_mail( $abo->d['mail'], ekg_ge_neu_text( $n ), '<p>Guten Tag,</p><p>' . ( 1 === $n ? 'jemand bittet um Ihr Gebet. Sie finden das Anliegen' : $n . ' Menschen bitten um Ihr Gebet. Sie finden die Anliegen' ) . ' auf unserer Website:</p>' . ekg_ge_mail_link( ekg_ge_seite(), 1 === $n ? 'Zum Anliegen' : 'Zu den Anliegen' ),
				'Sie bekommen diese Mail, weil Sie Nachricht bei neuen Gebetsanliegen bestellt haben.<br>' . ekg_ge_fuss_link( $aus, 'Abmelden' ), array( 'List-Unsubscribe: <' . $aus . '>', 'List-Unsubscribe-Post: List-Unsubscribe=One-Click' ) );
			if ( ! $ok ) {
				++$pannen;
				$zurueck( $abo );
			} elseif ( $abo->fehler ) {
				$wpdb->update( $t, array( 'fehler' => 0 ), array( 'id' => $abo->id ) );
			}
		}
		$geraete = ekg_ge_push_da() ? array_filter( $abos, static fn( object $a ): bool => 'push' === $a->weg && '' !== $a->d['adresse'] ) : array();
		$nach    = array();   // Geräte mit gleich vielen neuen Anliegen bekommen denselben Text
		foreach ( $geraete as $abo ) {
			$nach[ $zahl( $abo ) ][] = $abo;
		}
		foreach ( $nach as $n => $gruppe ) {
			foreach ( array_chunk( $gruppe, 50 ) as $paket ) {
				if ( time() > $ende ) {
					break 2;
				}
				array_map( $merken, $paket );
				$codes = ekg_push_senden( array_map( static fn( object $a ): object => (object) $a->d, $paket ), array( 'titel' => 'Füreinander beten', 'text' => ekg_ge_neu_text( $n ) . '.', 'bild' => '', 'url' => ekg_ge_seite(), 'icon' => (string) get_site_icon_url( 192 ), 'marke' => 'ekg-gebet' ) );
				foreach ( $codes as $i => $code ) {
					if ( in_array( $code, array( 404, 410 ), true ) ) {
						ekg_ge_abo_loeschen( $paket[ $i ]->id );   // im Browser abgeschaltet
					} elseif ( $code < 200 || $code >= 300 ) {
						$zurueck( $paket[ $i ] );
					} elseif ( $paket[ $i ]->fehler ) {
						$wpdb->update( $t, array( 'fehler' => 0 ), array( 'id' => $paket[ $i ]->id ) );
					}
				}
			}
		}
	} finally {
		$wpdb->query( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', $sperre ) );
	}
}
add_action( 'ekg_gebet_weiter', 'ekg_ge_verschicken' );

/** Gleich nach dem Veröffentlichen verschicken, im Hintergrund. */
function ekg_ge_wecken(): void {
	wp_clear_scheduled_hook( 'ekg_gebet_weiter' );
	wp_schedule_single_event( time(), 'ekg_gebet_weiter' );
	spawn_cron();
}

/* ---------- Aufräumen und Erinnern ---------- */

add_action( 'init', static function (): void {
	if ( ! wp_next_scheduled( 'ekg_gebet_stuendlich' ) ) {
		wp_schedule_event( time() + 300, 'hourly', 'ekg_gebet_stuendlich' );
	}
} );

function ekg_ge_aufraeumen(): void {
	global $wpdb;
	$wpdb->query( $wpdb->prepare( 'DELETE FROM ' . ekg_ge_tabelle() . ' WHERE bis <= %d', time() ) );   // phpcs:ignore
	$wpdb->query( $wpdb->prepare( 'DELETE FROM ' . ekg_ge_tabelle( 'abos' ) . ' WHERE aktiv = 0 AND eingang < %d', time() - EKG_GE_FRIST_TAGE * DAY_IN_SECONDS ) );   // phpcs:ignore
}

/** Liegt etwas länger als zugesagt, kommt an Werktagen einmal am Tag eine Erinnerung. */
function ekg_ge_erinnern(): void {
	$heute = wp_date( 'Y-m-d' );
	if ( (string) get_option( 'ekg_gebet_erinnert' ) === $heute || (int) wp_date( 'G' ) < 8 || (int) wp_date( 'N' ) > 5 ) {
		return;
	}
	$grenze = time() - (int) ekg_ge_o( 'tage' ) * DAY_IN_SECONDS;
	foreach ( array( 'gemeinde', 'pfarrer' ) as $art ) {
		$alt = array_filter( ekg_ge_wartende( 'gemeinde' === $art, 'pfarrer' === $art ), static fn( object $a ): bool => 'wartet' === $a->stand && $a->eingang < $grenze );
		if ( $alt ) {
			update_option( 'ekg_gebet_erinnert', $heute, false );
			ekg_ge_mail_zustaendige( $art, 'Erinnerung: ' . ( 1 === count( $alt ) ? 'Ein Gebetsanliegen wartet' : count( $alt ) . ' Gebetsanliegen warten' ) . ' noch' );
		}
	}
}

add_action( 'ekg_gebet_stuendlich', static function (): void {
	ekg_ge_aufraeumen();
	ekg_ge_erinnern();
	ekg_ge_verschicken();
	ekg_ge_rueckmeldungen();
} );
