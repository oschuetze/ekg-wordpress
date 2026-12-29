<?php
defined( 'ABSPATH' ) || exit;

/**
 * Datenmodell und REST-Schnittstelle für das Teilen.
 *
 * Post-Meta „ekg_social“ (JSON, im Editor bearbeitbar):
 * {
 *   "bild_id": 0,                       // 0 = Beitragsbild
 *   "bilder": { "facebook": 0, "instagram": 0, "google": 0 },  // eigenes Bild je Kanal, z. B. aus Canva
 *   "facebook":  { "aktiv": true, "text": "" },
 *   "instagram": { "aktiv": true, "text": "", "format": "ig_hoch",
 *                  "overlay": true, "bild_titel": "", "bild_zeile": "", "bild_ort": "", "stil": "aubergine" },
 *   "google":    { "aktiv": true, "text": "", "typ": "STANDARD", "event_titel": "",
 *                  "beginn": "", "ende": "", "button": "LEARN_MORE" }
 * }
 * Post-Meta „ekg_social_protokoll“ (nur serverseitig geschrieben): Liste der Sendungen.
 */
final class EKG_Social_Share {

	const META     = 'ekg_social';
	const LOG_META = 'ekg_social_protokoll';
	const KANAELE  = array( 'facebook', 'instagram', 'google' );
	const BUTTONS  = array( 'LEARN_MORE', 'SIGN_UP', 'BOOK', 'CALL', 'KEINER' );

	public static function init(): void {
		add_action( 'init', array( __CLASS__, 'register_meta' ), 20 );
		add_action( 'rest_api_init', array( __CLASS__, 'routes' ) );
	}

	public static function register_meta(): void {
		foreach ( ekg_social_post_types() as $type ) {
			register_post_meta(
				$type,
				self::META,
				array(
					'type'          => 'string',
					'single'        => true,
					'show_in_rest'  => true,
					'default'       => '',
					'auth_callback' => static fn( $allowed, $key, $post_id ) => current_user_can( 'edit_post', $post_id ),
				)
			);
		}
	}

	public static function routes(): void {
		register_rest_route(
			'ekg-social/v1',
			'/teilen/(?P<id>\d+)',
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'rest_share' ),
				'permission_callback' => array( __CLASS__, 'can_share' ),
				'args'                => array(
					'kanaele' => array(
						'type'     => 'array',
						'items'    => array( 'type' => 'string', 'enum' => self::KANAELE ),
						'required' => true,
					),
					'daten'   => array( 'type' => 'object', 'required' => true ),
				),
			)
		);
		register_rest_route(
			'ekg-social/v1',
			'/instagram-bild/(?P<id>\d+)',
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'rest_instagram_preview' ),
				'permission_callback' => static fn( WP_REST_Request $r ) => current_user_can( 'edit_post', (int) $r['id'] ),
				'args'                => array( 'daten' => array( 'type' => 'object', 'required' => true ) ),
			)
		);
		register_rest_route(
			'ekg-social/v1',
			'/protokoll/(?P<id>\d+)',
			array(
				'methods'             => 'GET',
				'callback'            => static fn( WP_REST_Request $r ) => rest_ensure_response( self::log( (int) $r['id'] ) ),
				'permission_callback' => static fn( WP_REST_Request $r ) => current_user_can( 'edit_post', (int) $r['id'] ),
			)
		);
	}

	public static function can_share( WP_REST_Request $r ): bool {
		$post = get_post( (int) $r['id'] );
		return $post && ! ekg_social_arbeitskopie( $post->ID )
			&& in_array( $post->post_type, ekg_social_post_types(), true )
			&& current_user_can( 'edit_post', $post->ID )
			&& current_user_can( 'publish_posts' );
	}

	public static function log( int $post_id ): array {
		$log = json_decode( (string) get_post_meta( $post_id, self::LOG_META, true ), true );
		return is_array( $log ) ? $log : array();
	}

	/** Säubert die vom Editor geschickten Daten. */
	public static function sanitize( array $in ): array {
		$fb = (array) ( $in['facebook'] ?? array() );
		$ig = (array) ( $in['instagram'] ?? array() );
		$g  = (array) ( $in['google'] ?? array() );
		return array(
			'bild_id'   => absint( $in['bild_id'] ?? 0 ),
			// Eigenes Bild pro Kanal (z. B. aus Canva). 0 = gemeinsames Bild mit Fokuspunkt-Zuschnitt.
			'bilder'    => array_map( 'absint', array_intersect_key( array_merge( array( 'facebook' => 0, 'instagram' => 0, 'google' => 0 ), (array) ( $in['bilder'] ?? array() ) ), array_flip( self::KANAELE ) ) ),
			'facebook'  => array(
				'aktiv' => ! empty( $fb['aktiv'] ),
				'text'  => sanitize_textarea_field( (string) ( $fb['text'] ?? '' ) ),
			),
			'instagram' => array(
				'aktiv'  => ! empty( $ig['aktiv'] ),
				'text'   => mb_substr( sanitize_textarea_field( (string) ( $ig['text'] ?? '' ) ), 0, 2200 ),
				'format' => 'ig_quadrat' === ( $ig['format'] ?? '' ) ? 'ig_quadrat' : 'ig_hoch',
				// Text im Bild (Standard: an)
				'overlay'    => isset( $ig['overlay'] ) ? ! empty( $ig['overlay'] ) : true,
				'bild_titel' => mb_substr( sanitize_text_field( (string) ( $ig['bild_titel'] ?? '' ) ), 0, 120 ),
				'bild_zeile' => mb_substr( sanitize_text_field( (string) ( $ig['bild_zeile'] ?? '' ) ), 0, 80 ),
				'bild_ort'   => mb_substr( sanitize_text_field( (string) ( $ig['bild_ort'] ?? '' ) ), 0, 80 ),
				'stil'       => in_array( $ig['stil'] ?? '', array_keys( EKG_Social_Instagram_Bild::STILE ), true ) ? $ig['stil'] : 'aubergine',
			),
			'google'    => array(
				'aktiv'       => ! empty( $g['aktiv'] ),
				'text'        => mb_substr( sanitize_textarea_field( (string) ( $g['text'] ?? '' ) ), 0, 1500 ),
				'typ'         => 'EVENT' === ( $g['typ'] ?? '' ) ? 'EVENT' : 'STANDARD',
				'event_titel' => mb_substr( sanitize_text_field( (string) ( $g['event_titel'] ?? '' ) ), 0, 58 ),
				'beginn'      => self::clean_datetime( (string) ( $g['beginn'] ?? '' ) ),
				'ende'        => self::clean_datetime( (string) ( $g['ende'] ?? '' ) ),
				'button'      => in_array( $g['button'] ?? '', self::BUTTONS, true ) ? $g['button'] : 'LEARN_MORE',
			),
		);
	}

	/** Vorschau des Instagram-Bildes für die Seitenleiste (genau das Bild, das gesendet würde). */
	public static function rest_instagram_preview( WP_REST_Request $r ) {
		$post = get_post( (int) $r['id'] );
		$bild = EKG_Social_Instagram_Bild::erzeugen( $post, self::sanitize( (array) $r['daten'] ) );
		if ( is_wp_error( $bild ) ) {
			return new WP_Error( $bild->get_error_code(), $bild->get_error_message(), array( 'status' => 400 ) );
		}
		return rest_ensure_response(
			array(
				'url'    => $bild['url'],
				'breite' => $bild['breite'],
				'hoehe'  => $bild['hoehe'],
			)
		);
	}

	private static function clean_datetime( string $v ): string {
		return preg_match( '/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}$/', $v ) ? $v : '';
	}

	public static function rest_share( WP_REST_Request $r ) {
		$post = get_post( (int) $r['id'] );
		if ( 'publish' !== $post->post_status ) {
			return new WP_Error( 'ekg_social_status', 'Bitte zuerst veröffentlichen oder freigeben.', array( 'status' => 400 ) );
		}
		// Die Angaben selbst speichert der Editor. Hier nicht überschreiben: Leere Felder sollen dem Beitrag weiter folgen.
		$daten      = self::sanitize( (array) $r['daten'] );
		$kanaele    = array_values( array_intersect( self::KANAELE, (array) $r['kanaele'] ) );
		$ergebnisse = self::senden( $post, $kanaele, $daten, wp_get_current_user()->display_name );
		if ( is_wp_error( $ergebnisse ) ) {
			return $ergebnisse;
		}
		if ( $ergebnisse ) {
			EKG_Social_Planung::merken( $post->ID, $ergebnisse, $daten );
		}
		return rest_ensure_response(
			array(
				'ergebnisse' => $ergebnisse,
				'protokoll'  => self::log( $post->ID ),
			)
		);
	}

	/**
	 * Sendet an die Kanäle und schreibt das Protokoll, für „Jetzt teilen“ und für geplante Beiträge.
	 *
	 * @return array|WP_Error Ergebnis je Kanal
	 */
	public static function senden( WP_Post $post, array $kanaele, array $daten, string $wer ) {
		$lock = 'ekg_social_lock_' . $post->ID;
		if ( get_transient( $lock ) ) {
			return new WP_Error( 'ekg_social_busy', 'Dieser Beitrag wird gerade schon geteilt.', array( 'status' => 409 ) );
		}
		set_transient( $lock, 1, 2 * MINUTE_IN_SECONDS );

		$ergebnisse = array();
		foreach ( $kanaele as $kanal ) {
			$ergebnisse[ $kanal ] = self::share_one( $post, $kanal, $daten );
		}

		// Protokoll fortschreiben (die letzten 30 Einträge).
		$log = self::log( $post->ID );
		foreach ( $ergebnisse as $kanal => $e ) {
			$log[] = array(
				'kanal'  => $kanal,
				'zeit'   => current_time( 'c' ),
				'ok'     => $e['ok'],
				'test'   => $e['test'],
				'url'    => $e['url'] ?? '',
				'fehler' => $e['fehler'] ?? '',
				'nutzer' => $wer,
			);
		}
		update_post_meta( $post->ID, self::LOG_META, wp_slash( wp_json_encode( array_slice( $log, -30 ) ) ) );
		delete_transient( $lock );
		return $ergebnisse;
	}

	private static function share_one( WP_Post $post, string $kanal, array $daten ): array {
		$status = EKG_Social_Settings::status();
		$test   = $status['testmodus'];
		$d      = $daten[ $kanal ];
		$link   = EKG_Social_Vorschlag::link( $post );

		if ( ! $test && ! $status[ $kanal ]['bereit'] ) {
			return array( 'ok' => false, 'test' => false, 'fehler' => 'Kanal ist nicht verbunden (Einstellungen → Social Media).' );
		}
		if ( '' === trim( $d['text'] ) ) {
			return array( 'ok' => false, 'test' => $test, 'fehler' => 'Der Text ist leer.' );
		}

		// Bild
		$bild_id = $daten['bilder'][ $kanal ] ?: ( $daten['bild_id'] ?: (int) get_post_thumbnail_id( $post ) );
		$format  = array(
			'facebook'  => 'facebook',
			'instagram' => $d['format'] ?? 'ig_hoch',
			'google'    => 'google',
		)[ $kanal ];
		$bild = null;
		if ( 'instagram' === $kanal ) {
			$bild = EKG_Social_Instagram_Bild::erzeugen( $post, $daten );
			if ( is_wp_error( $bild ) ) {
				return array( 'ok' => false, 'test' => $test, 'fehler' => 'Bild: ' . $bild->get_error_message() );
			}
			$bild_id = EKG_Social_Instagram_Bild::hintergrund_id( $post, $daten );
		} elseif ( $bild_id ) {
			$bild = EKG_Social_Images::crop( $bild_id, $format );
			if ( is_wp_error( $bild ) ) {
				return array( 'ok' => false, 'test' => $test, 'fehler' => 'Bild: ' . $bild->get_error_message() );
			}
		}
		if ( 'instagram' === $kanal && ! $bild ) {
			return array( 'ok' => false, 'test' => $test, 'fehler' => 'Instagram braucht ein Bild.' );
		}
		if ( 'google' === $kanal && 'EVENT' === $d['typ'] && ( '' === $d['beginn'] || '' === $d['event_titel'] ) ) {
			return array( 'ok' => false, 'test' => $test, 'fehler' => 'Für eine Google-Veranstaltung fehlen Titel oder Beginn.' );
		}
		$alt = $bild_id ? (string) get_post_meta( $bild_id, '_wp_attachment_image_alt', true ) : '';

		// Was gesendet wird (für Testmodus und Fehlersuche)
		$payload = match ( $kanal ) {
			'facebook'  => array( 'message' => $d['text'], 'link' => $bild || ! $link ? null : $link, 'bild' => $bild['url'] ?? null ),
			'instagram' => array( 'caption' => $d['text'], 'image_url' => $bild['url'], 'alt_text' => $alt ),
			'google'    => EKG_Social_Google::build_post( $d + array( 'link' => $link ), $bild['url'] ?? null ),
		};

		if ( $test ) {
			return array(
				'ok'      => true,
				'test'    => true,
				'bild'    => $bild ? array_intersect_key( $bild, array_flip( array( 'url', 'breite', 'hoehe' ) ) ) : null,
				'payload' => $payload,
			);
		}

		$res = match ( $kanal ) {
			'facebook'  => EKG_Social_Meta::post_facebook( $d['text'], $link, $bild['url'] ?? null ),
			'instagram' => EKG_Social_Meta::post_instagram( $d['text'], $bild['url'], $alt ),
			'google'    => EKG_Social_Google::post( $payload ),
		};
		if ( is_wp_error( $res ) ) {
			return array( 'ok' => false, 'test' => false, 'fehler' => $res->get_error_message() );
		}
		if ( 'instagram' === $kanal ) {
			EKG_Social_Linkseite::gesendet( $post->ID, $bild['path'], $bild_id );
		}
		return array( 'ok' => true, 'test' => false, 'url' => $res['url'], 'id' => $res['id'] );
	}
}
