<?php
defined( 'ABSPATH' ) || exit;

/**
 * Filter „Format“ in der Mediathek (Raster, Liste und Bildauswahl-Fenster).
 * Jedes Bild bekommt beim Hochladen das Meta-Feld „ekg_format“ nach seinem Seitenverhältnis.
 * Vorhandene Bilder werden einmalig nachgetragen.
 */
final class EKG_Social_Formatfilter {

	const META    = 'ekg_format';
	const VERSION = 1;

	public static function labels(): array {
		return array(
			'ig_hoch'    => 'Instagram Hochformat (4 : 5)',
			'ig_quadrat' => 'Quadrat (1 : 1)',
			'facebook'   => 'Facebook / Link-Vorschau (1,91 : 1)',
			'google'     => 'Google / klassisches Foto (4 : 3)',
			'quer'       => 'anderes Querformat',
			'hoch'       => 'anderes Hochformat',
		);
	}

	public static function init(): void {
		add_filter( 'wp_update_attachment_metadata', array( __CLASS__, 'on_metadata' ), 10, 2 );
		add_action( 'admin_init', array( __CLASS__, 'backfill' ) );
		add_filter( 'ajax_query_attachments_args', array( __CLASS__, 'ajax_query' ) );
		add_action( 'restrict_manage_posts', array( __CLASS__, 'list_dropdown' ) );
		add_action( 'pre_get_posts', array( __CLASS__, 'list_query' ) );
		add_action( 'wp_enqueue_media', array( __CLASS__, 'enqueue' ) );
	}

	/** Einordnung nach Seitenverhältnis (2 % Toleranz). */
	public static function classify( int $w, int $h ): string {
		if ( $w <= 0 || $h <= 0 ) {
			return '';
		}
		$r = $w / $h;
		foreach ( array( 'ig_hoch' => 0.8, 'ig_quadrat' => 1.0, 'facebook' => 1200 / 630, 'google' => 4 / 3 ) as $key => $ziel ) {
			if ( abs( $r / $ziel - 1 ) <= 0.02 ) {
				return $key;
			}
		}
		return $r > 1 ? 'quer' : 'hoch';
	}

	public static function on_metadata( $data, $attachment_id ) {
		if ( is_array( $data ) && ! empty( $data['width'] ) && ! empty( $data['height'] ) ) {
			update_post_meta( (int) $attachment_id, self::META, self::classify( (int) $data['width'], (int) $data['height'] ) );
		}
		return $data;
	}

	/** Einmalig für vorhandene Bilder nachtragen, in Portionen, damit kein Seitenaufruf zu lange dauert. */
	public static function backfill(): void {
		if ( (int) get_option( 'ekg_social_format_version' ) >= self::VERSION || ! current_user_can( 'upload_files' ) ) {
			return;
		}
		$ids = get_posts(
			array(
				'post_type'      => 'attachment',
				'post_mime_type' => 'image',
				'post_status'    => 'inherit',
				'fields'         => 'ids',
				'posts_per_page' => 500,
				'no_found_rows'  => true,
				'meta_query'     => array( array( 'key' => self::META, 'compare' => 'NOT EXISTS' ) ), // phpcs:ignore
			)
		);
		foreach ( $ids as $id ) {
			$meta = wp_get_attachment_metadata( $id );
			update_post_meta( $id, self::META, self::classify( (int) ( $meta['width'] ?? 0 ), (int) ( $meta['height'] ?? 0 ) ) );
		}
		if ( count( $ids ) < 500 ) {
			update_option( 'ekg_social_format_version', self::VERSION );
		}
	}

	private static function meta_query( string $format ): ?array {
		return isset( self::labels()[ $format ] ) ? array( 'key' => self::META, 'value' => $format ) : null;
	}

	/** Bildauswahl-Fenster und Mediathek-Raster (AJAX). WordPress lässt unbekannte Abfragefelder weg, daher direkt lesen. */
	public static function ajax_query( array $args ): array {
		$format = sanitize_key( wp_unslash( $_REQUEST['query']['ekg_format'] ?? '' ) ); // phpcs:ignore WordPress.Security.NonceVerification
		$mq     = self::meta_query( $format );
		if ( $mq ) {
			$args['meta_query']   = $args['meta_query'] ?? array(); // phpcs:ignore
			$args['meta_query'][] = $mq;
		}
		return $args;
	}

	public static function list_dropdown( string $post_type ): void {
		if ( 'attachment' !== $post_type ) {
			return;
		}
		$aktuell = sanitize_key( wp_unslash( $_GET['ekg_format'] ?? '' ) ); // phpcs:ignore WordPress.Security.NonceVerification
		echo '<label class="screen-reader-text" for="ekg-format">Nach Format filtern</label><select name="ekg_format" id="ekg-format"><option value="">Alle Formate</option>';
		foreach ( self::labels() as $key => $label ) {
			printf( '<option value="%s"%s>%s</option>', esc_attr( $key ), selected( $aktuell, $key, false ), esc_html( $label ) );
		}
		echo '</select>';
	}

	public static function list_query( WP_Query $q ): void {
		if ( ! is_admin() || ! $q->is_main_query() || 'attachment' !== $q->get( 'post_type' ) ) {
			return;
		}
		$mq = self::meta_query( sanitize_key( wp_unslash( $_GET['ekg_format'] ?? '' ) ) ); // phpcs:ignore WordPress.Security.NonceVerification
		if ( $mq ) {
			$q->set( 'meta_query', array_merge( (array) $q->get( 'meta_query' ), array( $mq ) ) );
		}
	}

	public static function enqueue(): void {
		if ( ! current_user_can( 'upload_files' ) ) {
			return;
		}
		wp_enqueue_script( 'ekg-social-formatfilter', EKG_SOCIAL_URL . 'assets/formatfilter.js', array( 'media-views' ), EKG_SOCIAL_VERSION, true );
		wp_enqueue_style( 'ekg-social-formatfilter', EKG_SOCIAL_URL . 'assets/formatfilter.css', array( 'media-views' ), EKG_SOCIAL_VERSION );
		wp_add_inline_script( 'ekg-social-formatfilter', 'window.ekgSocialFormate = ' . wp_json_encode( self::labels() ) . ';', 'before' );
	}
}
