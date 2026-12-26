<?php
defined( 'ABSPATH' ) || exit;

/**
 * Feld „Wichtigster Bildbereich“ beim Bild: in der Mediathek, in jedem Auswahlfenster und auf der Seite „Medien bearbeiten“.
 * Gespeichert wird im selben Meta-Feld wie aus der Seitenleiste „Teilen“ (EKG_Social_Images::FOCUS_META).
 */
final class EKG_Social_Fokusfeld {

	public static function init(): void {
		// Rang 20: nach den Copyright-Feldern von EKG Kern.
		add_filter( 'attachment_fields_to_edit', array( __CLASS__, 'feld' ), 20, 2 );
		add_filter( 'attachment_fields_to_save', array( __CLASS__, 'speichern' ), 10, 2 );
		add_filter( 'wp_prepare_attachment_for_js', array( __CLASS__, 'fuer_js' ), 10, 2 );
		add_action( 'wp_enqueue_media', array( __CLASS__, 'enqueue' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue_einzelseite' ) );
	}

	public static function feld( array $felder, WP_Post $bild ): array {
		$url = wp_attachment_is_image( $bild ) ? wp_get_attachment_image_url( $bild->ID, 'large' ) : false;
		if ( ! $url ) {
			return $felder;
		}
		$meta = wp_get_attachment_metadata( $bild->ID );
		$w    = (int) ( $meta['width'] ?? 0 );
		$h    = (int) ( $meta['height'] ?? 0 );
		if ( $w <= 0 || $h <= 0 ) {
			return $felder;
		}
		$fokus = EKG_Social_Images::focus( $bild->ID );
		$x     = (int) round( $fokus['x'] * 100 );
		$y     = (int) round( $fokus['y'] * 100 );
		$name  = "attachments[{$bild->ID}]";
		$id    = "attachments-{$bild->ID}";

		$vorschau = '';
		foreach ( EKG_Social_Images::formats() as $f ) {
			$vorschau .= sprintf(
				'<span class="ekg-fokus-format"><span class="ekg-fokus-ausschnitt" data-verhaeltnis="%s" style="aspect-ratio:%d/%d;background-image:url(&quot;%s&quot;);background-position:%s"></span>%s</span>',
				esc_attr( (string) round( $f[0] / $f[1], 5 ) ),
				$f[0],
				$f[1],
				esc_url( $url ),
				esc_attr( self::position( $w, $h, $f[0] / $f[1], $fokus['x'], $fokus['y'] ) ),
				esc_html( $f[2] )
			);
		}
		$zahl = static fn( string $achse, string $text, int $wert ): string => sprintf(
			'<label for="%1$s-ekg_fokus_%2$s">%3$s <input type="number" min="0" max="100" step="1" id="%1$s-ekg_fokus_%2$s" name="%4$s[ekg_fokus_%2$s]" value="%5$d" data-achse="%2$s"> %%</label>',
			esc_attr( $id ),
			$achse,
			$text,
			esc_attr( $name ),
			$wert
		);

		$felder['ekg_fokus_x'] = array(
			'label' => 'Wichtigster Bildbereich',
			'input' => 'html',
			'html'  => sprintf( '<div class="ekg-fokus" data-breite="%d" data-hoehe="%d">', $w, $h )
				. '<p class="ekg-fokus-hilfe">Auf den Bildteil klicken, der in jedem Format sichtbar bleiben soll. Gilt beim Teilen, für die Link-Vorschau und für zugeschnittene Bilder auf der Website.</p>'
				. sprintf( '<div class="ekg-fokus-bild"><img src="%s" alt="" draggable="false"><span class="ekg-fokus-punkt" style="left:%d%%;top:%d%%"></span></div>', esc_url( $url ), $x, $y )
				. '<div class="ekg-fokus-zahlen">' . $zahl( 'x', 'Von links', $x ) . $zahl( 'y', 'Von oben', $y ) . '</div>'
				// Stand beim Öffnen: Wer nur das Copyright ändert, überschreibt keinen inzwischen neu gesetzten Punkt.
				. sprintf( '<input type="hidden" class="ekg-fokus-alt" name="%s[ekg_fokus_alt]" value="%d,%d">', esc_attr( $name ), $x, $y )
				. '<div class="ekg-fokus-vorschau" aria-hidden="true">' . $vorschau . '</div></div>',
		);
		return $felder;
	}

	/** background-position für den Ausschnitt, den crop_rect() liefert. fokusfeld.js rechnet genauso. */
	private static function position( int $w, int $h, float $ratio, float $fx, float $fy ): string {
		[ $x, $y, $cw, $ch ] = EKG_Social_Images::crop_rect( $w, $h, $ratio, $fx, $fy );
		return round( $w > $cw ? $x / ( $w - $cw ) * 100 : 0, 2 ) . '% ' . round( $h > $ch ? $y / ( $h - $ch ) * 100 : 0, 2 ) . '%';
	}

	public static function speichern( array $post, array $eingabe ): array {
		$x = $eingabe['ekg_fokus_x'] ?? '';
		$y = $eingabe['ekg_fokus_y'] ?? '';
		if ( ! is_numeric( $x ) || ! is_numeric( $y ) || "$x,$y" === ( $eingabe['ekg_fokus_alt'] ?? '' ) || ! wp_attachment_is_image( (int) $post['ID'] ) ) {
			return $post;
		}
		$anteil = static fn( $wert ): float => round( max( 0, min( 100, (float) $wert ) ) / 100, 4 );
		update_post_meta( (int) $post['ID'], EKG_Social_Images::FOCUS_META, array( 'x' => $anteil( $x ), 'y' => $anteil( $y ) ) );
		return $post;
	}

	/** Damit die Seitenleiste „Teilen“ mitbekommt, wenn der Punkt im Auswahlfenster geändert wurde. */
	public static function fuer_js( array $antwort, WP_Post $bild ): array {
		if ( 'image' === ( $antwort['type'] ?? '' ) ) {
			$antwort['ekgFokus'] = EKG_Social_Images::focus( $bild->ID );
		}
		return $antwort;
	}

	public static function enqueue(): void {
		if ( ! is_admin() || ! current_user_can( 'upload_files' ) ) {
			return;
		}
		wp_enqueue_script( 'ekg-social-fokusfeld', EKG_SOCIAL_URL . 'assets/fokusfeld.js', array(), EKG_SOCIAL_VERSION, true );
		wp_enqueue_style( 'ekg-social-fokusfeld', EKG_SOCIAL_URL . 'assets/fokusfeld.css', array(), EKG_SOCIAL_VERSION );
	}

	/** „Medien bearbeiten“ lädt das Auswahlfenster nicht. */
	public static function enqueue_einzelseite(): void {
		$screen = get_current_screen();
		if ( $screen && 'attachment' === $screen->id ) {
			self::enqueue();
		}
	}
}
