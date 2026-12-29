<?php
/**
 * Untertitel eines Videos: über die YouTube Data API (nur mit Google-Anmeldung eines Kontos, das den Kanal verwaltet) oder als Datei von Hand.
 * Gespeichert wird der Text mit Zeitmarken im Feld „ekg_transkript“. Er ist intern und erscheint nur für Angemeldete.
 */
defined( 'ABSPATH' ) || exit;

const EKG_GOOGLE_SCOPE = 'https://www.googleapis.com/auth/youtube.force-ssl';   // Untertitel gibt YouTube nur mit diesem Recht heraus

/* ---------- Text aus einer Untertiteldatei ---------- */

function ekg_zeitmarke( int $s ): string {
	return $s >= 3600 ? sprintf( '%d:%02d:%02d', intdiv( $s, 3600 ), intdiv( $s, 60 ) % 60, $s % 60 ) : sprintf( '%02d:%02d', intdiv( $s, 60 ), $s % 60 );
}

/** Aus SRT oder WebVTT wird Text, etwa alle 45 Sekunden beginnt ein Absatz mit Zeitmarke. Leer, wenn es keine Untertitel sind. */
function ekg_untertitel_text( string $datei ): string {
	$datei   = preg_replace( '/^\xEF\xBB\xBF/', '', $datei );
	$datei   = mb_check_encoding( $datei, 'UTF-8' ) ? $datei : mb_convert_encoding( $datei, 'UTF-8', 'Windows-1252' );
	$absatz  = array();
	$zeit    = null;
	$beginn  = -1000;
	$zuletzt = '';
	foreach ( preg_split( '/\R/u', $datei ) as $zeile ) {
		$zeile = trim( $zeile );
		if ( preg_match( '/^(?:(\d+):)?(\d{1,2}):(\d{2})[.,]\d{1,3}\s*-->/', $zeile, $t ) ) {
			$zeit = (int) $t[1] * 3600 + (int) $t[2] * 60 + (int) $t[3];
			continue;
		}
		if ( null === $zeit || '' === $zeile ) {
			continue;
		}
		$zeile = trim( preg_replace( array( '/\[[^\]]{1,40}\]/u', '/\s+/u' ), array( '', ' ' ), html_entity_decode( wp_strip_all_tags( $zeile ), ENT_QUOTES | ENT_HTML5, 'UTF-8' ) ) );   // „[Musik]“
		if ( '' === $zeile || preg_match( '/^\d+$/', $zeile ) || $zeile === $zuletzt ) {
			continue;   // laufende Nummern und doppelte Zeilen
		}
		$zuletzt = $zeile;
		if ( $zeit - $beginn >= 45 ) {
			$absatz[] = '[' . ekg_zeitmarke( $zeit ) . ']';
			$beginn   = $zeit;
		}
		$absatz[ array_key_last( $absatz ) ] .= ' ' . $zeile;
	}
	return implode( "\n", $absatz );
}

/* ---------- Anmeldung bei Google ---------- */

function ekg_google_optionen(): array {
	return (array) get_option( 'ekg_youtube_google', array() ) + array( 'id' => '', 'geheim' => '', 'token' => '', 'seit' => 0, 'fehler' => '' );
}

/**
 * Client-ID und Clientschlüssel im Klartext. Eigene Angaben gehen vor, sonst gelten die von EKG Social Media (Google-Unternehmensprofil).
 *
 * @return array{id:string,geheim:string,geteilt:bool}
 */
function ekg_google_client(): array {
	$o     = ekg_google_optionen();
	$eigen = array( 'id' => $o['id'], 'geheim' => EKG_Krypt::entschluesseln( $o['geheim'] ), 'geteilt' => false );
	if ( ( $eigen['id'] && $eigen['geheim'] ) || ! class_exists( 'EKG_Social_Settings' ) ) {
		return $eigen;
	}
	$social = array( 'id' => trim( (string) EKG_Social_Settings::get( 'google_client_id' ) ), 'geheim' => (string) EKG_Social_Settings::get( 'google_client_secret' ), 'geteilt' => true );
	return $social['id'] && $social['geheim'] ? $social : $eigen;
}

function ekg_google_verbunden(): bool {
	return '' !== ekg_google_optionen()['token'];
}

function ekg_google_rueckadresse(): string {
	return admin_url( 'admin-post.php?action=ekg_youtube_google_cb' );
}

/** @return array|WP_Error */
function ekg_google_token_anfrage( array $felder ) {
	$c = ekg_google_client();
	$a = wp_safe_remote_post( 'https://oauth2.googleapis.com/token', array(
		'timeout' => 15,
		'body'    => $felder + array( 'client_id' => $c['id'], 'client_secret' => $c['geheim'] ),
	) );
	if ( is_wp_error( $a ) ) {
		return new WP_Error( 'ekg_google_netz', 'Google ist nicht erreichbar.' );
	}
	$d = json_decode( wp_remote_retrieve_body( $a ), true );
	if ( empty( $d['access_token'] ) ) {
		$art = (string) ( $d['error'] ?? wp_remote_retrieve_response_code( $a ) );
		return new WP_Error( 'invalid_grant' === $art ? 'ekg_google_abgelaufen' : 'ekg_google_antwort', 'invalid_grant' === $art
			? 'Die Anmeldung bei Google ist abgelaufen. Bitte neu verbinden. Passiert das jede Woche, steht die Google-App noch auf „Testing“ statt „In production“.'
			: 'Google lehnt die Anmeldung ab (' . sanitize_text_field( $art ) . ').' );
	}
	return $d;
}

/** Zugriffstoken, gilt eine Stunde. @return string|WP_Error */
function ekg_google_zugriff() {
	$da = EKG_Krypt::entschluesseln( (string) get_transient( 'ekg_youtube_google' ) );
	if ( $da ) {
		return $da;
	}
	$o = ekg_google_optionen();
	$d = ekg_google_token_anfrage( array( 'grant_type' => 'refresh_token', 'refresh_token' => EKG_Krypt::entschluesseln( $o['token'] ) ) );
	if ( is_wp_error( $d ) ) {
		update_option( 'ekg_youtube_google', array( 'fehler' => $d->get_error_message() ) + $o, false );
		return $d;
	}
	if ( $o['fehler'] ) {
		update_option( 'ekg_youtube_google', array( 'fehler' => '' ) + $o, false );
	}
	set_transient( 'ekg_youtube_google', EKG_Krypt::verschluesseln( $d['access_token'] ), max( 60, (int) ( $d['expires_in'] ?? 3600 ) - 120 ) );
	return $d['access_token'];
}

add_action( 'admin_post_ekg_youtube_google', static function (): void {
	check_admin_referer( 'ekg_youtube_google' );
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( 'Keine Berechtigung.' );
	}
	$p = wp_unslash( $_POST );
	$o = ekg_google_optionen();
	if ( isset( $p['trennen'] ) ) {
		delete_transient( 'ekg_youtube_google' );
		update_option( 'ekg_youtube_google', array( 'token' => '', 'seit' => 0, 'fehler' => '' ) + $o, false );
		ekg_zurueck( 'ekg-youtube', 'gespeichert', '#predigt' );
	}
	$o['id'] = trim( sanitize_text_field( $p['id'] ?? '' ) );
	$geheim  = trim( sanitize_text_field( $p['geheim'] ?? '' ) );
	if ( ! $o['id'] ) {
		$o['geheim'] = '';   // leeres Feld: wieder die Angaben von Social Media
	} elseif ( $geheim ) {
		$o['geheim'] = EKG_Krypt::verschluesseln( $geheim );
	}
	update_option( 'ekg_youtube_google', $o, false );
	$c = ekg_google_client();
	if ( ! $c['id'] || ! $c['geheim'] ) {
		ekg_zurueck( 'ekg-youtube', 'gespeichert', '#predigt' );
	}
	$state = bin2hex( random_bytes( 16 ) );
	set_transient( 'ekg_youtube_google_' . get_current_user_id(), $state, 15 * MINUTE_IN_SECONDS );
	wp_redirect( 'https://accounts.google.com/o/oauth2/v2/auth?' . http_build_query( array(   // phpcs:ignore WordPress.Security.SafeRedirect -- feste Adresse
		'client_id'     => $c['id'],
		'redirect_uri'  => ekg_google_rueckadresse(),
		'response_type' => 'code',
		'scope'         => EKG_GOOGLE_SCOPE,
		'access_type'   => 'offline',   // liefert ein dauerhaftes Token
		'prompt'        => 'consent select_account',
		'state'         => $state,
	) ) );
	exit;
} );

add_action( 'admin_post_ekg_youtube_google_cb', static function (): void {
	$name  = 'ekg_youtube_google_' . get_current_user_id();
	$state = (string) get_transient( $name );
	delete_transient( $name );
	if ( ! current_user_can( 'manage_options' ) || ! $state || ! hash_equals( $state, sanitize_text_field( wp_unslash( $_GET['state'] ?? '' ) ) ) ) {
		wp_die( 'Diese Anmeldung gilt nicht mehr. Bitte unter Gemeinde > YouTube neu beginnen.' );
	}
	$d = empty( $_GET['code'] ) ? new WP_Error( 'x', 'Die Anmeldung bei Google wurde abgebrochen.' )
		: ekg_google_token_anfrage( array( 'grant_type' => 'authorization_code', 'code' => sanitize_text_field( wp_unslash( $_GET['code'] ) ), 'redirect_uri' => ekg_google_rueckadresse() ) );
	if ( ! is_wp_error( $d ) && ( empty( $d['refresh_token'] ) || ! str_contains( (string) ( $d['scope'] ?? EKG_GOOGLE_SCOPE ), EKG_GOOGLE_SCOPE ) ) ) {
		$d = new WP_Error( 'x', 'Google hat keinen dauerhaften Zugang zu den Untertiteln gegeben. Bitte neu verbinden und dabei alle Haken setzen.' );
	}
	$o = ekg_google_optionen();
	if ( is_wp_error( $d ) ) {
		update_option( 'ekg_youtube_google', array( 'fehler' => $d->get_error_message() ) + $o, false );
		ekg_zurueck( 'ekg-youtube', 'yt_google_fehler', '#predigt' );
	}
	update_option( 'ekg_youtube_google', array( 'token' => EKG_Krypt::verschluesseln( $d['refresh_token'] ), 'seit' => time(), 'fehler' => '' ) + $o, false );
	set_transient( 'ekg_youtube_google', EKG_Krypt::verschluesseln( $d['access_token'] ), max( 60, (int) ( $d['expires_in'] ?? 3600 ) - 120 ) );
	foreach ( ekg_predigt_videos( array( 'untertitel' ) ) as $id ) {
		ekg_predigt_setzen( $id, array( 'versuche' => 0, 'naechster' => 0, 'fehler' => '', 'halt' => false ) );
	}
	ekg_predigt_anstossen();
	ekg_zurueck( 'ekg-youtube', 'yt_google_ok', '#predigt' );
} );

/* ---------- Abruf ---------- */

/** Beste Spur: von Hand geprüftes Deutsch, sonst automatisches Deutsch. @return string Nummer der Spur, leer wenn keine passt */
function ekg_untertitel_spur( array $spuren ): string {
	$beste = array( 0, '' );
	foreach ( $spuren as $s ) {
		$i = (array) ( $s['snippet'] ?? array() );
		if ( ! str_starts_with( strtolower( (string) ( $i['language'] ?? '' ) ), 'de' ) || ! empty( $i['isDraft'] ) || 'failed' === ( $i['status'] ?? '' ) ) {
			continue;
		}
		$wert = 'asr' === strtolower( (string) ( $i['trackKind'] ?? '' ) ) ? 1 : 2;
		if ( $wert > $beste[0] ) {
			$beste = array( $wert, (string) ( $s['id'] ?? '' ) );
		}
	}
	return $beste[1];
}

/** Holt die Untertitel bei YouTube. Kosten: 250 von 10.000 Einheiten am Tag. Leer, wenn YouTube noch keine hat. @return string|WP_Error */
function ekg_untertitel_holen( string $yt ) {
	$zugriff = ekg_google_zugriff();
	if ( is_wp_error( $zugriff ) ) {
		return $zugriff;
	}
	$laden = static function ( string $weg ) use ( $zugriff ) {
		$a = wp_safe_remote_get( 'https://www.googleapis.com/youtube/v3/captions' . $weg, array( 'timeout' => 15, 'headers' => array( 'Authorization' => 'Bearer ' . $zugriff ) ) );
		if ( is_wp_error( $a ) ) {
			return new WP_Error( 'ekg_youtube_netz', 'YouTube ist nicht erreichbar.' );
		}
		$code = (int) wp_remote_retrieve_response_code( $a );
		$text = wp_remote_retrieve_body( $a );
		if ( 200 === $code ) {
			return $text;
		}
		if ( 401 === $code ) {
			delete_transient( 'ekg_youtube_google' );
		}
		$grund = (string) ( json_decode( $text, true )['error']['message'] ?? '' );
		return new WP_Error( 'ekg_youtube_' . $code, 'YouTube gibt die Untertitel nicht heraus (Fehler ' . $code . ( $grund ? ': ' . mb_substr( wp_strip_all_tags( $grund ), 0, 200 ) : '' ) . ').' . ( 403 === $code ? ' Verwaltet das verbundene Google-Konto den Kanal?' : '' ) );
	};
	$liste = $laden( '?' . http_build_query( array( 'part' => 'snippet', 'videoId' => $yt ) ) );
	if ( is_wp_error( $liste ) ) {
		return $liste;
	}
	$spur = ekg_untertitel_spur( (array) ( json_decode( $liste, true )['items'] ?? array() ) );
	if ( ! $spur ) {
		return '';
	}
	$datei = $laden( '/' . rawurlencode( $spur ) . '?tfmt=srt' );
	return is_wp_error( $datei ) ? $datei : ekg_untertitel_text( $datei );
}

/* ---------- Anzeige nur für Angemeldete ---------- */

/** Ohne „nopriv“: Wer nicht angemeldet ist, bekommt nichts. Der Text steht deshalb auch nie im Quelltext der Seite. */
add_action( 'wp_ajax_ekg_transkript', static function (): void {
	$id   = absint( $_GET['video'] ?? 0 );
	$text = 'ekg_video' === get_post_type( $id ) ? (string) get_post_meta( $id, 'ekg_transkript', true ) : '';
	nocache_headers();
	header( 'Content-Type: text/html; charset=utf-8' );
	header( 'X-Robots-Tag: noindex' );
	echo $text ? '<p class="klein">Automatisch erzeugter Text, nicht geprüft. Nur für Angemeldete, bitte nicht weitergeben.</p>' . ekg_transkript_html( $text ) : '<p>Zu diesem Video gibt es kein Transkript.</p>'; // phpcs:ignore WordPress.Security.EscapeOutput
	exit;
} );

function ekg_transkript_html( string $text ): string {
	return '<p>' . preg_replace( '~\[([\d:]+)\]~', '<span class="zeit">$1</span>', implode( '</p><p>', array_map( 'esc_html', explode( "\n", $text ) ) ) ) . '</p>';
}
