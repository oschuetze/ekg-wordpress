<?php
defined( 'ABSPATH' ) || exit;

/** Mit EKG Kern: Der Bereich, dem die Social-Media-Konten gehören. Nur dafür Zuständige bearbeiten Social-Media-Beiträge. */
function ekg_social_darf( int $person ): bool {
	return ! function_exists( 'ekg_darf_bereich' ) || ekg_darf_bereich( $person, array( EKG_HAUPTBEREICH ) );
}

/**
 * Vorrat: Beiträge, die es nur für Social Media gibt, zum Beispiel ein Satz aus der Predigt.
 * Sie erscheinen nirgends auf der Website. „Veröffentlicht“ heißt hier: freigegeben zum Teilen.
 */
final class EKG_Social_Beitrag {

	const TYP  = 'ekg_social_beitrag';
	const LINK = 'ekg_social_link';

	/** Der Wochenvorschlag verschickt eigene Mails. */
	public static bool $still = false;

	public static function init(): void {
		add_action( 'init', array( __CLASS__, 'registrieren' ), 11 );
		add_filter( 'map_meta_cap', array( __CLASS__, 'rechte' ), 10, 4 );
		add_filter( 'enter_title_here', static fn( $t, $p ) => self::TYP === $p->post_type ? 'Überschrift, steht auch im Instagram-Bild' : $t, 10, 2 );
		add_filter( 'write_your_story', static fn( $t, $p ) => self::TYP === $p->post_type ? 'Text für alle Kanäle' : $t, 10, 2 );
		add_filter( 'allowed_block_types_all', static fn( $b, $k ) => self::TYP === ( $k->post->post_type ?? '' ) ? array( 'core/paragraph', 'core/list', 'core/list-item' ) : $b, 20, 2 );
		add_action( 'wp_after_insert_post', array( __CLASS__, 'mails' ), 20, 4 );
		add_filter( 'ekg_abkuerzungen', array( __CLASS__, 'abkuerzungen' ) );
		add_filter( 'ekg_freigaben', array( __CLASS__, 'freigaben' ) );
		add_filter( 'ekg_schnellzugriff', static fn( array $k ): array => current_user_can( 'ekg_social_vorbereiten' ) ? $k + array( 'Neuer Social-Media-Beitrag' => admin_url( 'post-new.php?post_type=' . self::TYP ) ) : $k );
	}

	public static function registrieren(): void {
		register_post_type( self::TYP, array(
			'labels'                => array(
				'name'               => 'Social-Media-Beiträge',
				'singular_name'      => 'Social-Media-Beitrag',
				'menu_name'          => 'Social Media',
				'all_items'          => 'Vorbereitete Beiträge',
				'add_new'            => 'Beitrag vorbereiten',
				'add_new_item'       => 'Beitrag vorbereiten',
				'new_item'           => 'Neuer Social-Media-Beitrag',
				'edit_item'          => 'Social-Media-Beitrag bearbeiten',
				'search_items'       => 'Beiträge suchen',
				'not_found'          => 'Noch nichts vorbereitet.',
				'not_found_in_trash' => 'Der Papierkorb ist leer.',
			),
			'public'                => false,
			'show_ui'               => true,
			'show_in_menu'          => true,
			'show_in_admin_bar'     => true,
			'show_in_rest'          => true,
			'rest_controller_class' => EKG_Social_Beitrag_REST::class,
			'menu_icon'             => 'dashicons-share',
			'menu_position'         => 26,
			'map_meta_cap'          => true,
			'capabilities'          => array( 'create_posts' => 'ekg_social_vorbereiten' ),
			'supports'              => array( 'title', 'editor', 'thumbnail', 'custom-fields', 'author', 'revisions' ),
			'template'              => array( array( 'core/paragraph', array( 'placeholder' => 'Text für alle Kanäle' ) ) ),
		) );
		register_post_meta( self::TYP, self::LINK, array(
			'type'              => 'string',
			'single'            => true,
			'show_in_rest'      => true,
			'default'           => '',
			'sanitize_callback' => static fn( $v ) => esc_url_raw( trim( (string) $v ), array( 'http', 'https' ) ),
			'auth_callback'     => static fn( $e, $k, $id ) => current_user_can( 'edit_post', $id ),
		) );
		if ( function_exists( 'ekg_copyright_pruefen' ) ) {
			add_filter( 'rest_pre_insert_' . self::TYP, 'ekg_copyright_pruefen', 20, 2 );
		}
	}

	public static function rechte( array $rechte, string $recht, int $person, array $args ): array {
		if ( 'ekg_social_vorbereiten' === $recht ) {
			return ekg_social_darf( $person ) ? array( 'edit_posts' ) : array( 'do_not_allow' );
		}
		if ( in_array( $recht, array( 'edit_post', 'delete_post', 'publish_post', 'read_post' ), true ) && ! empty( $args[0] ) && self::TYP === get_post_type( $args[0] ) && ! ekg_social_darf( $person ) ) {
			return array( 'do_not_allow' );
		}
		return $rechte;
	}

	/** Einreichen und Freigeben laufen wie bei Nachrichten, die Mails nennen aber keine Webadresse. */
	public static function mails( int $id, WP_Post $post, bool $update, ?WP_Post $vorher ): void {
		$alt = $vorher ? $vorher->post_status : '';
		if ( self::$still || self::TYP !== $post->post_type || $alt === $post->post_status ) {
			return;
		}
		$wer = get_current_user_id();
		if ( 'pending' === $post->post_status ) {
			$an = function_exists( 'ekg_freigebende' ) ? wp_list_pluck( ekg_freigebende( array( EKG_HAUPTBEREICH ) ), 'user_email' ) : array();
			foreach ( $an ?: array( get_option( 'admin_email' ) ) as $adresse ) {
				wp_mail( $adresse, 'Zur Freigabe: ' . $post->post_title, sprintf(
					"%s hat einen Social-Media-Beitrag vorbereitet.\n\n%s\n\nPrüfen, freigeben und einplanen:\n%s",
					get_userdata( $wer ?: (int) $post->post_author )->display_name ?? 'Jemand aus der Redaktion', $post->post_title, self::bearbeiten( $id )
				) );
			}
		} elseif ( 'publish' === $post->post_status && 'pending' === $alt && (int) $post->post_author !== $wer && ( $autor = get_userdata( (int) $post->post_author ) ) ) {
			wp_mail( $autor->user_email, 'Freigegeben: ' . $post->post_title, "Ihr Social-Media-Beitrag ist freigegeben und kann geteilt werden.\n\n" . $post->post_title );
		}
	}

	public static function bearbeiten( int $id ): string {
		return admin_url( 'post.php?post=' . $id . '&action=edit' );
	}

	/** Gemeinsame Liste „Zur Freigabe“ in EKG Kern: Eingereichtes ergänzen, bei allem Eingeplanten den Zeitpunkt nennen. */
	public static function freigaben( array $eintraege ): array {
		$zeiten  = EKG_Social_Planung::naechste();
		$hinweis = static fn( int $id ): string => isset( $zeiten[ $id ] ) ? 'für Social Media geplant: ' . EKG_Social_Planung::zeit_text( $zeiten[ $id ] ) : '';
		foreach ( $eintraege as &$e ) {
			$h = $hinweis( (int) ( ( $e['original'] ?? 0 ) ?: ( $e['id'] ?? 0 ) ) );
			if ( $h ) {
				$e['hinweis'] = empty( $e['hinweis'] ) ? $h : $e['hinweis'] . ', ' . $h;
			}
		}
		unset( $e );
		foreach ( get_posts( array( 'post_type' => self::TYP, 'post_status' => 'pending', 'numberposts' => -1 ) ) as $post ) {
			if ( current_user_can( 'edit_post', $post->ID ) ) {
				$eintraege[] = array(
					'id'       => $post->ID,
					'titel'    => $post->post_title ?: '(ohne Titel)',
					'art'      => 'Social-Media-Beitrag',
					'bereich'  => defined( 'EKG_HAUPTBEREICH' ) ? EKG_HAUPTBEREICH : '',
					'autor'    => (int) $post->post_author,
					'seit'     => (int) get_post_timestamp( $post, 'modified' ),
					'link'     => self::bearbeiten( $post->ID ),
					'hinweis'  => $hinweis( $post->ID ),
					'original' => 0,
				);
			}
		}
		return $eintraege;
	}

	public static function abkuerzungen( array $a ): array {
		if ( ! current_user_can( 'ekg_social_vorbereiten' ) ) {
			return $a;
		}
		// Mit der gemeinsamen Liste „Zur Freigabe“ von EKG Kern sind sie dort schon mitgezählt.
		$n = function_exists( 'ekg_freigabe_url' ) ? 0 : count( get_posts( array( 'post_type' => self::TYP, 'post_status' => 'pending', 'numberposts' => 100, 'fields' => 'ids' ) ) );
		if ( $n ) {
			$a['Offen'][ 'Zur Freigabe: ' . $n . ( 1 === $n ? ' Social-Media-Beitrag' : ' Social-Media-Beiträge' ) ] = admin_url( 'edit.php?post_status=pending&post_type=' . self::TYP );
		}
		$a['Neu anlegen']['Social-Media-Beitrag'] = admin_url( 'post-new.php?post_type=' . self::TYP );
		$a['Ansehen & ändern']['Social Media']    = EKG_Social_Uebersicht::url();
		return $a;
	}
}

/** Vorbereitetes ist nicht öffentlich, auch nicht über die Schnittstelle. */
final class EKG_Social_Beitrag_REST extends WP_REST_Posts_Controller {

	private function darf() {
		return current_user_can( 'ekg_social_vorbereiten' ) ? true : new WP_Error( 'rest_forbidden', 'Keine Berechtigung.', array( 'status' => rest_authorization_required_code() ) );
	}

	public function get_items_permissions_check( $request ) {
		$ok = $this->darf();
		return true === $ok ? parent::get_items_permissions_check( $request ) : $ok;
	}

	public function get_item_permissions_check( $request ) {
		$ok = $this->darf();
		return true === $ok ? parent::get_item_permissions_check( $request ) : $ok;
	}
}
