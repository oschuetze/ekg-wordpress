<?php
/**
 * Holt die Videos des Kanals. Zwei Wege mit demselben Ergebnis:
 * - ohne Schlüssel über den öffentlichen Feed des Kanals (nur die 15 neuesten Videos),
 * - mit API-Schlüssel über die YouTube Data API (alle Videos).
 * Jedes Video ist ein Eintrag vom Typ „ekg_video“. Das Vorschaubild liegt im Ordner uploads/ekg-videos.
 */
defined( 'ABSPATH' ) || exit;

add_action( 'init', static function (): void {
	register_post_type( 'ekg_video', array(
		'labels'          => array( 'name' => 'Videos', 'singular_name' => 'Video' ),
		'public'          => false,
		'show_in_rest'    => false,
		'supports'        => array( 'title' ),
		'capability_type' => 'post',
	) );
	ekg_abschnitt_startwerte( 'ekg_youtube', 'youtube', array( 'kanal' ) );
	if ( ! wp_next_scheduled( 'ekg_youtube_abruf' ) ) {
		wp_schedule_event( time(), 'hourly', 'ekg_youtube_abruf' );
	}
}, 12 );
add_filter( 'ekg_gemeinde_abschnitte', static fn( array $a ): array => array( 'youtube' => array( 'kanal' ) ) + $a );
add_action( 'ekg_youtube_abruf', static fn() => ekg_youtube_abrufen() );

function ekg_youtube_optionen(): array {
	return (array) get_option( 'ekg_youtube', array() ) + array( 'kanal' => '', 'schluessel' => '', 'livestream' => '' );
}

/** @return array|string|WP_Error JSON als Array, sonst der Text der Antwort */
function ekg_youtube_laden( string $url, bool $json = true ) {
	$a = wp_safe_remote_get( $url, array( 'timeout' => 15, 'headers' => array( 'Referer' => home_url( '/' ) ) ) );
	if ( is_wp_error( $a ) ) {
		return new WP_Error( 'ekg_youtube_netz', 'YouTube ist nicht erreichbar (' . $a->get_error_message() . ').' );
	}
	$code = (int) wp_remote_retrieve_response_code( $a );
	$text = wp_remote_retrieve_body( $a );
	$d    = $json ? json_decode( $text, true ) : null;
	if ( 200 !== $code ) {
		$grund = is_array( $d ) ? (string) ( $d['error']['message'] ?? '' ) : '';
		return new WP_Error( 'ekg_youtube_' . $code, 'YouTube antwortet mit Fehler ' . $code . ( $grund ? ': ' . wp_strip_all_tags( $grund ) : '.' ), array( 'status' => $code ) );
	}
	if ( ! $json ) {
		return $text;
	}
	return is_array( $d ) ? $d : new WP_Error( 'ekg_youtube_antwort', 'YouTube hat unverständlich geantwortet.' );
}

function ekg_youtube_api( string $weg, array $frage, string $schluessel ) {
	return ekg_youtube_laden( 'https://www.googleapis.com/youtube/v3/' . $weg . '?' . http_build_query( $frage + array( 'key' => $schluessel ) ) );
}

/** Neueste Videos aus dem öffentlichen Feed. @return array<string, array{titel:string, zeit:int}>|WP_Error */
function ekg_youtube_feed( string $kanal ) {
	$xml = ekg_youtube_laden( 'https://www.youtube.com/feeds/videos.xml?channel_id=' . rawurlencode( $kanal ), false );
	if ( is_wp_error( $xml ) ) {
		return $xml;
	}
	$vorher = libxml_use_internal_errors( true );
	$feed   = str_contains( $xml, '<!DOCTYPE' ) ? false : simplexml_load_string( $xml, 'SimpleXMLElement', LIBXML_NONET );
	libxml_clear_errors();
	libxml_use_internal_errors( $vorher );
	if ( ! $feed ) {
		return new WP_Error( 'ekg_youtube_antwort', 'YouTube hat unverständlich geantwortet.' );
	}
	$liste = array();
	foreach ( $feed->entry as $e ) {
		$id = (string) $e->children( 'http://www.youtube.com/xml/schemas/2015' )->videoId;
		if ( ekg_youtube_id( $id ) ) {
			$liste[ $id ] = array( 'titel' => (string) $e->title, 'zeit' => (int) strtotime( (string) $e->published ) );
		}
	}
	return $liste;
}

/** Alle öffentlichen Videos über die Data API. Eine Seite mit 50 Videos kostet zwei von 10.000 Einheiten am Tag. */
function ekg_youtube_alle( string $kanal, string $schluessel, bool $nur_neue ) {
	$liste = array();
	$seite = '';
	do {
		$d = ekg_youtube_api( 'playlistItems', array_filter( array( 'part' => 'contentDetails', 'playlistId' => 'UU' . substr( $kanal, 2 ), 'maxResults' => 50, 'pageToken' => $seite ) ), $schluessel );
		if ( is_wp_error( $d ) ) {
			return $d;
		}
		$ids = array_filter( array_map( static fn( $i ) => ekg_youtube_id( (string) ( $i['contentDetails']['videoId'] ?? '' ) ), (array) ( $d['items'] ?? array() ) ) );
		if ( $ids ) {
			$v = ekg_youtube_api( 'videos', array( 'part' => 'snippet,status', 'maxResults' => 50, 'id' => implode( ',', $ids ) ), $schluessel );
			if ( is_wp_error( $v ) ) {
				return $v;
			}
			foreach ( (array) ( $v['items'] ?? array() ) as $i ) {
				// Angekündigte und laufende Livestreams kommen erst als fertiges Video in die Liste.
				if ( 'public' === ( $i['status']['privacyStatus'] ?? '' ) && 'none' === ( $i['snippet']['liveBroadcastContent'] ?? 'none' ) ) {
					$liste[ (string) $i['id'] ] = array( 'titel' => (string) $i['snippet']['title'], 'zeit' => (int) strtotime( (string) $i['snippet']['publishedAt'] ) );
				}
			}
		}
		$seite = (string) ( $d['nextPageToken'] ?? '' );
	} while ( $seite && ! $nur_neue );
	return $liste;
}

/** Prüft eine Video-ID, leer bei ungültigen Zeichen. */
function ekg_youtube_id( string $id ): string {
	return preg_match( '/^[A-Za-z0-9_-]{11}$/', $id ) ? $id : '';
}

/** Video-ID aus einer Adresse oder der ID selbst. */
function ekg_youtube_id_aus( string $adresse ): string {
	$adresse = trim( $adresse );
	return ekg_youtube_id( $adresse ) ?: ( preg_match( '~(?:youtu\.be/|[?&]v=|/(?:embed|live|shorts)/)([A-Za-z0-9_-]{11})(?![A-Za-z0-9_-])~', $adresse, $t ) ? $t[1] : '' );
}

function ekg_video_finden( string $yt ): int {
	$t = get_posts( array( 'post_type' => 'ekg_video', 'post_status' => 'any', 'numberposts' => 1, 'fields' => 'ids', 'meta_key' => 'ekg_yt_id', 'meta_value' => $yt ) );
	return (int) ( $t[0] ?? 0 );
}

/** Legt ein Video an oder frischt es auf. Von Hand gesetzte Zuordnungen bleiben. */
function ekg_video_speichern( string $yt, array $v ): int {
	$id    = ekg_video_finden( $yt );
	$titel = sanitize_text_field( html_entity_decode( $v['titel'], ENT_QUOTES | ENT_HTML5, 'UTF-8' ) );
	if ( ! $id ) {
		$id = (int) wp_insert_post( wp_slash( array(
			'post_type'     => 'ekg_video',
			'post_status'   => 'publish',
			'post_title'    => $titel,
			'post_date'     => wp_date( 'Y-m-d H:i:s', $v['zeit'] ),
			'post_date_gmt' => gmdate( 'Y-m-d H:i:s', $v['zeit'] ),
			'meta_input'    => array( 'ekg_yt_id' => $yt ),
		) ) );
		ekg_video_zuordnen( $id );
	} elseif ( get_post_field( 'post_title', $id, 'raw' ) !== $titel ) {
		wp_update_post( wp_slash( array( 'ID' => $id, 'post_title' => $titel ) ) );
		ekg_video_zuordnen( $id );
	}
	update_post_meta( $id, 'ekg_yt_stand', time() );
	ekg_video_bild_holen( $yt );
	return $id;
}

function ekg_video_bildpfad( string $yt ): string {
	return wp_upload_dir()['basedir'] . '/ekg-videos/' . $yt . '.jpg';
}

function ekg_video_bild_url( string $yt ): string {
	$pfad = ekg_video_bildpfad( $yt );
	return is_file( $pfad ) ? wp_upload_dir()['baseurl'] . '/ekg-videos/' . $yt . '.jpg?v=' . filemtime( $pfad ) : '';
}

/** Vorschaubild auf den eigenen Server legen, nach spätestens 25 Tagen neu. */
function ekg_video_bild_holen( string $yt ): void {
	$pfad = ekg_video_bildpfad( $yt );
	if ( is_file( $pfad ) && filemtime( $pfad ) > time() - 25 * DAY_IN_SECONDS ) {
		return;
	}
	foreach ( array( 'maxresdefault', 'hqdefault' ) as $groesse ) {
		$a    = wp_safe_remote_get( 'https://i.ytimg.com/vi/' . $yt . '/' . $groesse . '.jpg', array( 'timeout' => 10, 'limit_response_size' => 3 * MB_IN_BYTES ) );
		$bild = 200 === (int) wp_remote_retrieve_response_code( $a ) ? wp_remote_retrieve_body( $a ) : '';
		if ( str_starts_with( $bild, "\xFF\xD8\xFF" ) && wp_mkdir_p( dirname( $pfad ) ) ) {
			file_put_contents( $pfad, $bild );
			return;
		}
	}
}

function ekg_video_loeschen( int $id ): void {
	$pfad = ekg_video_bildpfad( (string) get_post_meta( $id, 'ekg_yt_id', true ) );
	if ( is_file( $pfad ) ) {
		wp_delete_file( $pfad );
	}
	wp_delete_post( $id, true );
}

/**
 * Regelmäßiger Abruf. Einmal am Tag werden mit Schlüssel alle Videos verglichen, sonst nur die neuesten.
 *
 * @return int|WP_Error Anzahl neuer Videos
 */
function ekg_youtube_abrufen( bool $alles = false ) {
	$o     = ekg_youtube_optionen();
	$kanal = $o['kanal'];
	if ( ! preg_match( '/^UC[A-Za-z0-9_-]{22}$/', $kanal ) ) {
		return new WP_Error( 'ekg_youtube_kanal', 'Es ist noch kein Kanal eingetragen.' );
	}
	$stand      = (array) get_option( 'ekg_youtube_stand', array() );
	$schluessel = EKG_Krypt::entschluesseln( (string) $o['schluessel'] );
	$alles      = $schluessel && ( $alles || ( $stand['voll'] ?? 0 ) < time() - DAY_IN_SECONDS );
	$liste      = $schluessel ? ekg_youtube_alle( $kanal, $schluessel, ! $alles ) : ekg_youtube_feed( $kanal );
	if ( is_wp_error( $liste ) ) {
		update_option( 'ekg_youtube_stand', array( 'fehler' => $liste->get_error_message() ) + $stand, false );
		return $liste;
	}
	$ende = time() + 40;   // Ein Aufruf darf beim Webhoster höchstens 60 Sekunden dauern. Den Rest erledigt der nächste.
	$neu  = 0;
	$fertig = true;
	foreach ( $liste as $yt => $v ) {
		if ( time() > $ende ) {
			$fertig = false;
			break;
		}
		$neu += ekg_video_finden( $yt ) ? 0 : 1;
		ekg_video_speichern( $yt, $v );
	}
	if ( $alles && $fertig && $liste ) {
		// Die vollständige Liste ist da: Was fehlt, ist bei YouTube gelöscht oder nicht mehr öffentlich.
		foreach ( get_posts( array( 'post_type' => 'ekg_video', 'post_status' => 'any', 'numberposts' => -1, 'fields' => 'ids' ) ) as $id ) {
			if ( ! isset( $liste[ (string) get_post_meta( $id, 'ekg_yt_id', true ) ] ) ) {
				ekg_video_loeschen( $id );
			}
		}
		$stand['voll'] = time();
	} elseif ( ! $schluessel ) {
		ekg_youtube_alte_pruefen( $ende );
	}
	update_option( 'ekg_youtube_stand', array( 'zeit' => time(), 'fehler' => '' ) + $stand, false );
	return $neu;
}

/** Ohne Schlüssel: Ältere Videos fallen aus dem Feed. Einzeln nachfragen, ob es sie noch gibt, spätestens alle 20 Tage. */
function ekg_youtube_alte_pruefen( int $ende ): void {
	$faellig = get_posts( array( 'post_type' => 'ekg_video', 'post_status' => 'any', 'numberposts' => 20, 'fields' => 'ids', 'orderby' => 'meta_value_num', 'order' => 'ASC', 'meta_key' => 'ekg_yt_stand', 'meta_query' => array( array( 'key' => 'ekg_yt_stand', 'value' => time() - 20 * DAY_IN_SECONDS, 'compare' => '<', 'type' => 'NUMERIC' ) ) ) );
	foreach ( $faellig as $id ) {
		if ( time() > $ende ) {
			return;
		}
		$yt = (string) get_post_meta( $id, 'ekg_yt_id', true );
		$d  = ekg_youtube_laden( 'https://www.youtube.com/oembed?format=json&url=' . rawurlencode( 'https://www.youtube.com/watch?v=' . $yt ) );
		if ( is_wp_error( $d ) ) {
			if ( in_array( $d->get_error_data()['status'] ?? 0, array( 401, 403, 404 ), true ) ) {
				ekg_video_loeschen( $id );
				continue;
			}
			return;   // Störung bei YouTube: nichts löschen, später noch einmal
		}
		if ( ! empty( $d['title'] ) ) {
			ekg_video_speichern( $yt, array( 'titel' => (string) $d['title'], 'zeit' => (int) get_post_time( 'U', true, $id ) ) );
		}
	}
}
