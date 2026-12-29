<?php
defined( 'ABSPATH' ) || exit;

/**
 * Seite für den Link im Instagram-Profil („Link in der Bio“). Links in Instagram-Texten sind nicht anklickbar,
 * deshalb zeigt sie, was zuletzt auf Instagram geteilt wurde. Ein Tipp aufs Bild öffnet den Inhalt auf der Website.
 *
 * Sie entsteht aus der Liste der Sendungen. Vom gesendeten Bild bleibt eine kleine Kopie liegen
 * (insta-<Beitrag>-<Foto>-<Prüfsumme>.jpg), damit man es wiedererkennt, auch wenn der Beitrag sich später ändert.
 */
final class EKG_Social_Linkseite {

	const BLOCK  = 'instagram-links';
	const AUS    = 'ekg_social_linkseite_aus';
	const BREITE = 540;

	public static function init(): void {
		add_action( 'init', array( __CLASS__, 'block' ) );
		add_action( 'delete_attachment', array( __CLASS__, 'foto_geloescht' ) );
		add_action( 'deleted_post', array( __CLASS__, 'bild_loeschen' ) );
		add_filter( 'ekg_bausteine', static function ( array $b ): array {
			$b['instagram'] = array( 'seite' => array( 'pfad' => 'instagram', 'titel' => 'Instagram', 'text' => 'Hier geht es zu dem, was wir zuletzt auf Instagram gezeigt haben.', 'inhalt' => '<!-- wp:ekg/' . self::BLOCK . ' /-->' ) );
			return $b;
		} );
	}

	/** Adresse der Seite, auch wenn sie umbenannt oder der Block auf eine andere Seite gesetzt wurde. */
	public static function adresse(): string {
		$seiten = get_posts( array( 'post_type' => 'page', 'post_status' => 'publish', 's' => 'wp:ekg/' . self::BLOCK, 'search_columns' => array( 'post_content' ), 'numberposts' => 1 ) );
		return $seiten ? (string) get_permalink( $seiten[0] ) : '';
	}

	/* ---------- Was auf der Seite steht ---------- */

	/** Wirklich auf Instagram erschienen, nicht nur im Testmodus. */
	public static function erschienen( object $sendung ): bool {
		$e = $sendung->ergebnis['instagram'] ?? array();
		return ! empty( $e['ok'] ) && empty( $e['test'] );
	}

	/** Kann der Beitrag auf der Seite stehen? Er braucht ein Ziel, das alle öffnen können. */
	public static function geeignet( ?WP_Post $post ): bool {
		return $post && 'publish' === $post->post_status && '' === $post->post_password && '' !== EKG_Social_Vorschlag::link( $post );
	}

	/** @return WP_Post[] zuletzt Geteiltes zuerst, jeder Beitrag einmal */
	public static function beitraege( int $anzahl ): array {
		$da = array();
		for ( $ab = 0; $ab < 500; $ab += 100 ) {
			$sendungen = EKG_Social_Planung::liste( array( 'fertig', 'fehler' ), 0, 100, $ab );   // „fehler“: vielleicht nur auf einem anderen Kanal
			foreach ( $sendungen as $s ) {
				if ( isset( $da[ $s->post_id ] ) || ! self::erschienen( $s ) ) {
					continue;
				}
				$post = get_post( $s->post_id );
				if ( self::geeignet( $post ) && ! get_post_meta( $post->ID, self::AUS, true ) ) {
					$da[ $post->ID ] = $post;
					if ( count( $da ) >= $anzahl ) {
						break 2;
					}
				}
			}
			if ( count( $sendungen ) < 100 ) {
				break;
			}
		}
		return array_values( $da );
	}

	public static function ausblenden( int $post_id, bool $aus ): void {
		if ( $aus ) {
			update_post_meta( $post_id, self::AUS, '1' );
			self::bild_loeschen( $post_id );
		} else {
			delete_post_meta( $post_id, self::AUS );
		}
	}

	/* ---------- Bilder ---------- */

	private static function ordner(): array {
		$up = wp_upload_dir();
		return array( $up['basedir'] . '/ekg-social', $up['baseurl'] . '/ekg-social' );
	}

	private static function dateien( string $muster ): array {
		return glob( self::ordner()[0] . '/insta-' . $muster . '.jpg' ) ?: array();
	}

	/** Nach dem Senden: kleine Kopie ablegen, die vorige desselben Beitrags entfernen. Wer neu teilt, will den Beitrag auch auf der Seite sehen. */
	public static function gesendet( int $post_id, string $datei, int $foto ): void {
		delete_post_meta( $post_id, self::AUS );
		self::kopie( $post_id, $datei, $foto );
	}

	private static function kopie( int $post_id, string $datei, int $foto ): string {
		$ziel = sprintf( '%s/insta-%d-%d-%s.jpg', self::ordner()[0], $post_id, $foto, substr( (string) md5_file( $datei ), 0, 8 ) );
		if ( ! file_exists( $ziel ) ) {
			$bild = wp_get_image_editor( $datei );
			if ( is_wp_error( $bild ) ) {
				return '';
			}
			if ( $bild->get_size()['width'] > self::BREITE ) {
				$bild->resize( self::BREITE, null );
			}
			$bild->set_quality( 82 );
			if ( is_wp_error( $bild->save( $ziel, 'image/jpeg' ) ) ) {
				return '';
			}
		}
		foreach ( array_diff( self::dateien( $post_id . '-*' ), array( $ziel ) ) as $alt ) {
			wp_delete_file( $alt );
		}
		return $ziel;
	}

	public static function bild_loeschen( int $post_id ): void {
		array_map( 'wp_delete_file', self::dateien( $post_id . '-*' ) );
	}

	/** Ein gelöschtes Foto darf auch hier nicht weiter zu sehen sein. */
	public static function foto_geloescht( int $foto ): void {
		array_map( 'wp_delete_file', self::dateien( '*-' . $foto . '-*' ) );
	}

	/** @return array{0: string, 1: int} Pfad und Foto. Fehlt die Kopie (vor diesem Update geteilt), entsteht das Bild aus dem heutigen Stand. */
	private static function bild( WP_Post $post ): array {
		$datei = self::dateien( $post->ID . '-*' )[0] ?? '';
		if ( ! $datei ) {
			$daten = EKG_Social_Vorschlag::effektiv( $post );
			$neu   = EKG_Social_Instagram_Bild::erzeugen( $post, $daten );
			$datei = is_wp_error( $neu ) ? '' : self::kopie( $post->ID, $neu['path'], EKG_Social_Instagram_Bild::hintergrund_id( $post, $daten ) );
		}
		return array( $datei, $datei ? (int) explode( '-', basename( $datei ) )[2] : 0 );
	}

	/* ---------- Ausgabe ---------- */

	private static function eintrag( WP_Post $post ): string {
		[ $datei, $foto ] = self::bild( $post );
		$masse  = $datei ? wp_getimagesize( $datei ) : false;
		$beginn = EKG_Social_Vorschlag::termin( $post )['beginn'];
		$tag    = $beginn ? date_create_immutable( $beginn, wp_timezone() ) : false;
		$zeile  = ( $tag ? wp_date( 'j. F Y', $tag->getTimestamp() ) : '' ) . ( $tag && get_post_meta( $post->ID, 'ekg_abgesagt', true ) ? ', abgesagt' : '' );
		return '<li><div class="bild">' . ( $masse ? '<img src="' . esc_url( self::ordner()[1] . '/' . basename( $datei ) ) . '" alt="" width="' . (int) $masse[0] . '" height="' . (int) $masse[1] . '" loading="lazy">' : '' ) . '</div>'
			. '<h2><a href="' . esc_url( EKG_Social_Vorschlag::link( $post ) ) . '">' . esc_html( html_entity_decode( get_the_title( $post ), ENT_QUOTES | ENT_HTML5, 'UTF-8' ) ) . '</a></h2>'
			. ( $zeile ? '<p>' . esc_html( $zeile ) . '</p>' : '' ) . ( $foto ? ekg_bildnachweis_html( $foto ) : '' ) . '</li>';
	}

	public static function block(): void {
		if ( ! function_exists( 'ekg_block' ) ) {
			return;
		}
		wp_register_style( 'ekg-social-linkseite', EKG_SOCIAL_URL . 'assets/linkseite.css', array(), EKG_SOCIAL_VERSION );
		ekg_block( self::BLOCK, 'Zuletzt auf Instagram', 'Was zuletzt auf Instagram geteilt wurde, mit Links. Für die Seite, auf die Ihr Instagram-Profil verweist.', 'instagram',
			array( 'anzahl' => array( 'type' => 'integer', 'label' => 'Höchstens so viele Beiträge', 'default' => 24 ) ),
			static function ( array $a ): string {
				wp_enqueue_style( 'ekg-social-linkseite' );
				$liste = self::beitraege( max( 1, min( 60, (int) $a['anzahl'] ) ) );
				$html  = $liste ? '<ul class="ekg-insta">' . implode( '', array_map( array( __CLASS__, 'eintrag' ), $liste ) ) . '</ul>' : '<p>Hier erscheint bald, was wir auf Instagram zeigen. Bis dahin finden Sie alles Aktuelle hier:</p>';
				$ziele = array_filter( array(
					'Alle Nachrichten' => (int) get_option( 'page_for_posts' ) ? get_permalink( (int) get_option( 'page_for_posts' ) ) : '',
					'Alle Termine'     => post_type_exists( 'veranstaltung' ) ? get_post_type_archive_link( 'veranstaltung' ) : '',
				) );
				$mehr  = '';
				foreach ( $ziele as $name => $url ) {
					$mehr .= '<a class="btn" href="' . esc_url( $url ) . '">' . esc_html( $name ) . '</a> ';
				}
				return '<div ' . get_block_wrapper_attributes() . '>' . $html . ( $mehr ? '<p class="ekg-insta-mehr">' . trim( $mehr ) . '</p>' : '' ) . '</div>';
			}
		);
	}
}
