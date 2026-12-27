<?php
/**
 * Versand: Beim Veröffentlichen wird die Nachricht vorgemerkt und gleich danach im Hintergrund in Paketen verschickt.
 * Das übernimmt der nächste Aufruf der Website oder der offene Editor, ein häufiger Cronjob ist nicht nötig.
 */
defined( 'ABSPATH' ) || exit;

const EKG_PUSH_PAKET = 50;   // Geräte, die gleichzeitig angeschrieben werden
const EKG_PUSH_DAUER = 20;   // Sekunden je Aufruf, danach macht der nächste weiter

/** Inhaltsarten, bei denen sich eine Push-Nachricht mitschicken lässt. */
function ekg_push_typen(): array {
	return (array) apply_filters( 'ekg_push_typen', array_values( array_filter( array( 'post', 'veranstaltung', 'gemeindebrief', 'page' ), 'post_type_exists' ) ) );
}

add_action( 'init', static function (): void {
	foreach ( ekg_push_typen() as $typ ) {
		register_post_meta( $typ, 'ekg_push', array(
			'type'              => 'object',
			'single'            => true,
			'default'           => array( 'an' => false, 'titel' => '', 'text' => '', 'bild' => 0 ),
			'sanitize_callback' => 'ekg_push_angaben',
			'auth_callback'     => static fn( $e, $k, $id ) => current_user_can( 'edit_post', $id ),
			'show_in_rest'      => array( 'schema' => array( 'type' => 'object', 'additionalProperties' => false, 'properties' => array(
				'an'    => array( 'type' => 'boolean' ),
				'titel' => array( 'type' => 'string' ),
				'text'  => array( 'type' => 'string' ),
				'bild'  => array( 'type' => 'integer' ),   // 0 = Beitragsbild, -1 = ohne Bild
			) ) ),
		) );
	}
}, 20 );

/** Mediathek, „Verwendet in“: eigenes Bild der Nachricht. */
add_filter( 'ekg_bild_felder', static fn( array $f ): array => $f + array( 'ekg_push' => array( 'Push-Nachricht', static fn( $wert ): array => array( ekg_push_angaben( $wert )['bild'] ) ) ) );

function ekg_push_angaben( $w ): array {
	$w = (array) $w;
	return array(
		'an'    => ! empty( $w['an'] ),
		'titel' => ekg_push_kurz( (string) ( $w['titel'] ?? '' ), 80 ),
		'text'  => ekg_push_kurz( (string) ( $w['text'] ?? '' ), 200 ),
		'bild'  => max( -1, (int) ( $w['bild'] ?? 0 ) ),
	);
}

/** Reiner Text in einer Zeile, an einer Wortgrenze gekürzt. */
function ekg_push_kurz( string $text, int $laenge ): string {
	$text = trim( (string) preg_replace( '/\s+/u', ' ', html_entity_decode( wp_strip_all_tags( $text ), ENT_QUOTES | ENT_HTML5, 'UTF-8' ) ) );
	return mb_strlen( $text ) <= $laenge ? $text : preg_replace( '/\s+\S*$/u', '', mb_substr( $text, 0, $laenge - 1 ) ) . '…';
}

/** Bereiche, deren Abonnenten die Nachricht bekommen: der eigene und die unter „Zusätzlich anzeigen in“. */
function ekg_push_empfaenger( int $id ): array {
	return ekg_push_bereiche( array_merge( array( ekg_bereich_von( $id ) ), ekg_bereiche_des_inhalts( $id ), get_post_meta( $id, 'ekg_auch_in' ) ) );
}

/** Was verschickt wird: eigene Angaben, sonst Titel, Anfang des Textes und Beitragsbild. Der Editor zeigt dieselbe Vorgabe (assets/editor.js). */
function ekg_push_nachricht( WP_Post $post ): array {
	$a     = ekg_push_angaben( get_post_meta( $post->ID, 'ekg_push', true ) );
	$titel = $a['titel'] ?: ekg_push_kurz( ( get_post_meta( $post->ID, 'ekg_abgesagt', true ) ? 'Abgesagt: ' : '' ) . $post->post_title, 80 );
	$text  = $a['text'];
	if ( '' === $text ) {
		$text   = $post->post_excerpt ?: excerpt_remove_blocks( strip_shortcodes( $post->post_content ) );
		$beginn = 'veranstaltung' === $post->post_type ? (string) get_post_meta( $post->ID, 'ekg_beginn', true ) : '';
		if ( substr( $beginn, 0, 10 ) >= ekg_heute() ) {
			$text = ekg_datum_text( $beginn, 'l, j. F' ) . ( str_contains( $beginn, 'T' ) ? ', ' . ekg_uhr( substr( $beginn, 11, 5 ) ) . ' Uhr' : '' ) . '. ' . $text;
		}
		$text = ekg_push_kurz( str_replace( '<', ' <', $text ), 200 );
	}
	$bild = $a['bild'] > 0 ? $a['bild'] : ( $a['bild'] < 0 ? 0 : (int) get_post_thumbnail_id( $post ) );
	// Ohne Copyright geht kein Bild hinaus, wie überall auf der Website.
	$bild = $bild && wp_attachment_is_image( $bild ) && ! ekg_bilder_ohne_copyright( array( $bild ) ) ? (string) wp_get_attachment_image_url( $bild, 'large' ) : '';
	return array( 'titel' => $titel, 'text' => $text, 'bild' => $bild );
}

/** Merkt die Nachricht zu einem veröffentlichten Inhalt vor. */
function ekg_push_vormerken( WP_Post $post ): bool {
	global $wpdb;
	if ( 'publish' !== $post->post_status || '' !== $post->post_password || ! in_array( $post->post_type, ekg_push_typen(), true ) ) {
		return false;
	}
	$bereiche = ekg_push_empfaenger( $post->ID );
	$ok       = $wpdb->insert( ekg_push_tabelle( 'nachrichten' ), ekg_push_nachricht( $post ) + array(
		'inhalt'   => $post->ID,
		'autor'    => get_current_user_id() ?: (int) $post->post_author,
		'zeit'     => current_time( 'mysql' ),
		'bereiche' => ekg_push_liste( $bereiche ),
		'bis'      => (int) $wpdb->get_var( 'SELECT MAX(id) FROM ' . ekg_push_tabelle( 'abos' ) ),   // phpcs:ignore
	) );
	ekg_push_planen( 0 );
	// WordPress startet seinen Cron höchstens einmal je Minute. Darauf allein ist kein Verlass, deshalb nach Möglichkeit gleich hier
	// weitermachen, sobald die Antwort an den Browser draußen ist. Sonst übernimmt der Editor (assets/editor.js).
	if ( wp_doing_cron() ) {
		add_action( 'shutdown', 'ekg_push_weiter' );   // geplante Veröffentlichung
	} elseif ( function_exists( 'fastcgi_finish_request' ) ) {
		add_action( 'shutdown', static function (): void {
			fastcgi_finish_request();
			ekg_push_weiter();
		} );
	} else {
		spawn_cron();
	}
	return (bool) $ok;
}

function ekg_push_planen( int $in ): void {
	wp_clear_scheduled_hook( 'ekg_push_weiter' );
	wp_schedule_single_event( time() + $in, 'ekg_push_weiter' );
}

/**
 * Nach dem Speichern samt Angaben im Editor, auch bei Freigabe und geplanter Veröffentlichung.
 * Von selbst geht je Inhalt nur eine Nachricht hinaus, auch wenn er zurückgezogen und neu veröffentlicht wird.
 */
add_action( 'wp_after_insert_post', static function ( int $id, WP_Post $post, bool $da, ?WP_Post $vorher ): void {
	if ( 'publish' !== $post->post_status || ( $vorher && 'publish' === $vorher->post_status ) || ! in_array( $post->post_type, ekg_push_typen(), true ) ) {
		return;
	}
	if ( ekg_push_angaben( get_post_meta( $id, 'ekg_push', true ) )['an'] && ! ekg_push_nachrichten( $id, 1 ) ) {
		ekg_push_vormerken( get_post( $id ) );
	}
}, 40, 4 );

/** Verschickt vorgemerkte Nachrichten, höchstens EKG_PUSH_DAUER Sekunden lang. Läuft nie zweimal gleichzeitig. */
function ekg_push_weiter(): void {
	global $wpdb;
	$t      = ekg_push_tabelle( 'nachrichten' );
	$naechste = static fn() => $wpdb->get_row( "SELECT * FROM $t WHERE fertig = 0 ORDER BY id LIMIT 1" );   // phpcs:ignore
	$sperre = 'ekg_push_' . substr( md5( DB_NAME . $t ), 0, 12 );
	if ( ! $naechste() || '1' !== (string) $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s, 0)', $sperre ) ) ) {
		return;
	}
	ekg_push_planen( 2 * MINUTE_IN_SECONDS );   // falls dieser Aufruf abbricht
	$ende = time() + EKG_PUSH_DAUER;
	try {
		while ( time() < $ende && $n = $naechste() ) {
			ekg_push_paket( $n );
		}
	} finally {
		$wpdb->query( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', $sperre ) );
	}
	$naechste() ? ekg_push_planen( 0 ) : wp_clear_scheduled_hook( 'ekg_push_weiter' );
}
add_action( 'ekg_push_weiter', 'ekg_push_weiter' );

function ekg_push_paket( object $n ): void {
	global $wpdb;
	$t    = ekg_push_tabelle( 'nachrichten' );
	$post = get_post( (int) $n->inhalt );
	$abos = array();
	// Wird der Inhalt während des Versands zurückgezogen, bekommt ihn niemand mehr.
	if ( $post && 'publish' === $post->post_status && ekg_push_schluessel()['geheim'] ) {
		$abos = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM ' . ekg_push_tabelle( 'abos' ) . ' WHERE id > %d AND id <= %d AND ' . ekg_push_wo( ekg_push_bereiche( explode( ',', $n->bereiche ) ) ) . ' ORDER BY id LIMIT %d', $n->letzte, $n->bis, EKG_PUSH_PAKET ) );   // phpcs:ignore
	}
	if ( ! $abos ) {
		$wpdb->update( $t, array( 'fertig' => 1 ), array( 'id' => $n->id ) );
		return;
	}
	$wpdb->update( $t, array( 'letzte' => end( $abos )->id ), array( 'id' => $n->id ) );   // zuerst merken, damit niemand etwas doppelt bekommt
	$stand = array( 'gesendet' => 0, 'weg' => 0, 'fehler' => 0 );
	foreach ( ekg_push_senden( $abos, array( 'titel' => $n->titel, 'text' => $n->text, 'bild' => $n->bild, 'url' => get_permalink( $post ), 'icon' => (string) get_site_icon_url( 192 ), 'marke' => 'ekg-' . $post->ID ) ) as $i => $code ) {
		if ( $code >= 200 && $code < 300 ) {
			++$stand['gesendet'];
		} elseif ( in_array( $code, array( 404, 410 ), true ) ) {
			++$stand['weg'];
			ekg_push_abo_loeschen( $abos[ $i ]->adresse );   // im Browser abgeschaltet
		} else {
			++$stand['fehler'];
		}
	}
	$wpdb->query( $wpdb->prepare( "UPDATE $t SET gesendet = gesendet + %d, weg = weg + %d, fehler = fehler + %d WHERE id = %d", $stand['gesendet'], $stand['weg'], $stand['fehler'], $n->id ) );   // phpcs:ignore
}
