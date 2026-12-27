<?php
defined( 'ABSPATH' ) || exit;

/**
 * Bildzuschnitt pro Kanal aus einem Fokuspunkt („wo das Wichtige im Bild ist“).
 * Kein KI-Dienst: Der Ausschnitt wird so gelegt, dass der Fokuspunkt möglichst mittig liegt,
 * ohne über den Bildrand hinauszugehen. Die Seitenleiste rechnet die Vorschau genauso.
 */
final class EKG_Social_Images {

	const FOCUS_META = 'ekg_fokus';

	/** Formate: Name => [Breite, Höhe, Beschriftung] */
	public static function formats(): array {
		return apply_filters(
			'ekg_social_formats',
			array(
				'facebook'   => array( 1200, 630, 'Facebook 1,91 : 1' ),
				'ig_hoch'    => array( 1080, 1350, 'Instagram Hochformat 4 : 5' ),
				'ig_quadrat' => array( 1080, 1080, 'Instagram Quadrat 1 : 1' ),
				'google'     => array( 1200, 900, 'Google 4 : 3' ),
			)
		);
	}

	public static function init(): void {
		add_action( 'init', array( __CLASS__, 'register_meta' ) );
		add_action( 'delete_attachment', array( __CLASS__, 'delete_crops' ) );
		add_filter( 'ekg_bild_felder', array( __CLASS__, 'verwendung' ) );
		add_filter( 'ekg_bild_einstellungen', array( __CLASS__, 'verwendung_einstellung' ) );
	}

	/** Mediathek, „Verwendet in“: Bilder aus der Seitenleiste „Teilen“ und aus Canva. */
	public static function verwendung( array $felder ): array {
		$lesen = static fn( $wert ): array => (array) json_decode( (string) $wert, true );
		return $felder + array(
			EKG_Social_Share::META      => array(
				'Social Media',
				static function ( $wert ) use ( $lesen ): array {
					$daten = $lesen( $wert );
					return array_merge( array( $daten['bild_id'] ?? 0 ), array_values( (array) ( $daten['bilder'] ?? array() ) ) );
				},
			),
			EKG_Social_Canva::POST_META => array( 'Canva', static fn( $wert ): array => array_column( $lesen( $wert ), 'bild_id' ) ),
		);
	}

	public static function verwendung_einstellung( array $liste ): array {
		$liste[] = array(
			'id'   => (int) EKG_Social_Settings::get( 'ig_hintergrund' ),
			'name' => 'Hintergrund für Instagram-Bilder',
			'url'  => admin_url( 'options-general.php?page=' . EKG_Social_Settings::PAGE ),
		);
		return $liste;
	}

	public static function register_meta(): void {
		// Ohne diese Unterstützung liefert die REST-Schnittstelle für Medien keine Meta-Felder.
		add_post_type_support( 'attachment', 'custom-fields' );
		register_post_meta(
			'attachment',
			self::FOCUS_META,
			array(
				'type'          => 'object',
				'single'        => true,
				'default'       => array( 'x' => 0.5, 'y' => 0.5 ),
				'auth_callback' => static fn( $allowed, $key, $post_id ) => current_user_can( 'edit_post', $post_id ),
				'show_in_rest'  => array(
					'schema' => array(
						'type'                 => 'object',
						'additionalProperties' => false,
						'properties'           => array(
							'x' => array( 'type' => 'number', 'minimum' => 0, 'maximum' => 1 ),
							'y' => array( 'type' => 'number', 'minimum' => 0, 'maximum' => 1 ),
						),
					),
				),
			)
		);
	}

	public static function focus( int $attachment_id ): array {
		$f = get_post_meta( $attachment_id, self::FOCUS_META, true );
		return array(
			'x' => isset( $f['x'] ) ? max( 0.0, min( 1.0, (float) $f['x'] ) ) : 0.5,
			'y' => isset( $f['y'] ) ? max( 0.0, min( 1.0, (float) $f['y'] ) ) : 0.5,
		);
	}

	/**
	 * Größter Ausschnitt mit Seitenverhältnis $ratio (Breite/Höhe), Fokuspunkt möglichst mittig.
	 *
	 * @return int[] [x, y, Breite, Höhe] in Pixeln des Originals
	 */
	public static function crop_rect( int $w, int $h, float $ratio, float $fx, float $fy ): array {
		if ( $w / $h > $ratio ) {
			$cw = (int) round( $h * $ratio );
			$ch = $h;
		} else {
			$cw = $w;
			$ch = (int) round( $w / $ratio );
		}
		$x = (int) round( max( 0, min( $w - $cw, $fx * $w - $cw / 2 ) ) );
		$y = (int) round( max( 0, min( $h - $ch, $fy * $h - $ch / 2 ) ) );
		return array( $x, $y, $cw, $ch );
	}

	private static function dir(): array {
		$up = wp_upload_dir();
		return array( $up['basedir'] . '/ekg-social', $up['baseurl'] . '/ekg-social' );
	}

	/**
	 * Erzeugt (oder findet) das zugeschnittene JPEG für ein Format.
	 *
	 * @return array|WP_Error ['url' => …, 'path' => …, 'breite' => …, 'hoehe' => …]
	 */
	public static function crop( int $attachment_id, string $format ) {
		$formats = self::formats();
		if ( ! isset( $formats[ $format ] ) || ! wp_attachment_is_image( $attachment_id ) ) {
			return new WP_Error( 'ekg_social_image', 'Kein gültiges Bild.' );
		}
		[ $tw, $th ] = $formats[ $format ];
		$file        = get_attached_file( $attachment_id );
		if ( ! $file || ! file_exists( $file ) ) {
			return new WP_Error( 'ekg_social_image', 'Bilddatei fehlt.' );
		}
		$focus = self::focus( $attachment_id );

		[ $dir, $url ] = self::dir();
		$hash          = substr( md5( $file . filemtime( $file ) . $focus['x'] . '|' . $focus['y'] . $tw . 'x' . $th ), 0, 8 );
		$name          = sprintf( '%d-%s-%s.jpg', $attachment_id, $format, $hash );

		if ( ! file_exists( "$dir/$name" ) ) {
			wp_mkdir_p( $dir );
			$editor = wp_get_image_editor( $file );
			if ( is_wp_error( $editor ) ) {
				return $editor;
			}
			$size             = $editor->get_size();
			[ $x, $y, $cw, $ch ] = self::crop_rect( $size['width'], $size['height'], $tw / $th, $focus['x'], $focus['y'] );
			// Nicht vergrößern: kleine Originale behalten ihre Auflösung.
			$scale = min( 1, $tw / $cw );
			$dw    = (int) round( $cw * $scale );
			$dh    = (int) round( $ch * $scale );

			$cropped = $editor->crop( $x, $y, $cw, $ch, $dw, $dh );
			if ( is_wp_error( $cropped ) ) {
				return $cropped;
			}
			$editor->set_quality( 86 );
			// Instagram nimmt nur JPEG an, daher immer JPEG.
			$saved = $editor->save( "$dir/$name", 'image/jpeg' );
			if ( is_wp_error( $saved ) ) {
				return $saved;
			}
			// Ältere Zuschnitte desselben Bildes und Formats aufräumen.
			foreach ( glob( sprintf( '%s/%d-%s-*.jpg', $dir, $attachment_id, $format ) ) ?: array() as $old ) {
				if ( basename( $old ) !== $name ) {
					wp_delete_file( $old );
				}
			}
		}

		$info = wp_getimagesize( "$dir/$name" );
		return array(
			'url'    => "$url/$name",
			'path'   => "$dir/$name",
			'breite' => (int) ( $info[0] ?? 0 ),
			'hoehe'  => (int) ( $info[1] ?? 0 ),
		);
	}

	public static function delete_crops( int $attachment_id ): void {
		[ $dir ] = self::dir();
		foreach ( glob( sprintf( '%s/%d-*.jpg', $dir, $attachment_id ) ) ?: array() as $file ) {
			wp_delete_file( $file );
		}
	}
}
