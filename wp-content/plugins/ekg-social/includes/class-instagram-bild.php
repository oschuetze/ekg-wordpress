<?php
defined( 'ABSPATH' ) || exit;

/**
 * Instagram-Bild mit Text im Bild, im Stil „Kirchenfenster“ (Variante E3):
 * oben der Hintergrund, unten eine farbige Scheibe mit Titel, Datum und Ort, getrennt durch „Blei“.
 *
 * Hintergrund, in dieser Reihenfolge:
 * 1. eigenes Bild für Instagram (aus der Mediathek oder aus Canva),
 * 2. das Bild des Beitrags (Beitragsbild bzw. in der Seitenleiste gewähltes Bild),
 * 3. der Standard-Hintergrund aus den Einstellungen,
 * 4. sonst ein erzeugtes Fenstermuster.
 */
final class EKG_Social_Instagram_Bild {

	const STILE = array(
		// Fläche, Text, Akzent (Datum), Scheibe oben rechts, Scheibe unten rechts
		'aubergine' => array( '#591855', '#ffffff', '#ebbeac', '#8d197c', '#ebbeac' ),
		'magenta'   => array( '#8d197c', '#ffffff', '#f6dfd4', '#591855', '#ebbeac' ),
		'hell'      => array( '#f6dfd4', '#1b1219', '#8d197c', '#591855', '#8d197c' ),
	);
	const BLEI = '#190616';
	const ROT  = '#a4201e';

	public static function verfuegbar(): bool {
		return function_exists( 'imagettftext' ) && function_exists( 'imagecreatefromjpeg' );
	}

	/** Welches Bild dient als Hintergrund? */
	public static function hintergrund_id( WP_Post $post, array $daten ): int {
		return (int) ( $daten['bilder']['instagram'] ?? 0 )
			?: (int) ( $daten['bild_id'] ?? 0 )
			?: (int) get_post_thumbnail_id( $post )
			?: (int) EKG_Social_Settings::get( 'ig_hintergrund' );
	}

	private static function font( string $schnitt ): string {
		return EKG_SOCIAL_DIR . 'assets/fonts/Sarabun-' . $schnitt . '.ttf';
	}

	private static function farbe( $img, string $hex, int $alpha = 0 ) {
		$hex = ltrim( $hex, '#' );
		return imagecolorallocatealpha( $img, hexdec( substr( $hex, 0, 2 ) ), hexdec( substr( $hex, 2, 2 ) ), hexdec( substr( $hex, 4, 2 ) ), $alpha );
	}

	private static function breite( float $size, string $font, string $text ): int {
		$b = imagettfbbox( $size, 0, $font, $text );
		return (int) abs( $b[2] - $b[0] );
	}

	/** Bricht Text auf die Breite um. */
	public static function umbrechen( string $text, float $size, string $font, int $max ): array {
		$zeilen = array();
		foreach ( preg_split( '/\R/', trim( $text ) ) as $absatz ) {
			$zeile = '';
			foreach ( preg_split( '/\s+/', trim( $absatz ) ) as $wort ) {
				$test = '' === $zeile ? $wort : $zeile . ' ' . $wort;
				if ( '' !== $zeile && self::breite( $size, $font, $test ) > $max ) {
					$zeilen[] = $zeile;
					$zeile    = $wort;
				} else {
					$zeile = $test;
				}
			}
			if ( '' !== $zeile ) {
				$zeilen[] = $zeile;
			}
		}
		return $zeilen;
	}

	/**
	 * Erzeugt das Bild (oder nimmt es aus dem Zwischenspeicher).
	 *
	 * @param array $ig Instagram-Daten aus EKG_Social_Share::sanitize() (format, overlay, bild_titel, bild_zeile, bild_ort, stil)
	 * @return array|WP_Error ['url', 'path', 'breite', 'hoehe']
	 */
	public static function erzeugen( WP_Post $post, array $daten ) {
		$ig      = $daten['instagram'];
		$format  = 'ig_quadrat' === $ig['format'] ? 'ig_quadrat' : 'ig_hoch';
		$bg_id   = self::hintergrund_id( $post, $daten );
		$overlay = ! empty( $ig['overlay'] );

		// Ohne Text im Bild genügt der normale Zuschnitt.
		if ( ! $overlay ) {
			return $bg_id ? EKG_Social_Images::crop( $bg_id, $format ) : new WP_Error( 'ekg_social_image', 'Instagram braucht ein Bild.' );
		}
		if ( ! self::verfuegbar() ) {
			return new WP_Error( 'ekg_social_image', 'Der Server kann keinen Text ins Bild setzen (PHP-Erweiterung GD mit FreeType fehlt).' );
		}

		[ $w, $h ] = EKG_Social_Images::formats()[ $format ];
		$stil      = isset( self::STILE[ $ig['stil'] ?? '' ] ) ? $ig['stil'] : 'aubergine';
		$absender  = (string) EKG_Social_Settings::get( 'absender' );

		$bg = null;
		if ( $bg_id ) {
			$bg = EKG_Social_Images::crop( $bg_id, $format );
			if ( is_wp_error( $bg ) ) {
				return $bg;
			}
		}

		$up   = wp_upload_dir();
		$dir  = $up['basedir'] . '/ekg-social';
		$hash = substr( md5( wp_json_encode( array( $format, $stil, $ig['bild_titel'], $ig['bild_zeile'], $ig['bild_ort'], $absender, $bg['path'] ?? '', EKG_SOCIAL_VERSION, filemtime( __FILE__ ) ) ) ), 0, 10 );
		$name = sprintf( 'ig-%d-%s.jpg', $post->ID, $hash );
		$path = "$dir/$name";
		$url  = $up['baseurl'] . "/ekg-social/$name";
		if ( file_exists( $path ) ) {
			return array( 'url' => $url, 'path' => $path, 'breite' => $w, 'hoehe' => $h );
		}
		wp_mkdir_p( $dir );

		$img = imagecreatetruecolor( $w, $h );
		imagealphablending( $img, true );

		// Hintergrund
		if ( $bg ) {
			$src = imagecreatefromjpeg( $bg['path'] );
			imagecopyresampled( $img, $src, 0, 0, 0, 0, $w, $h, imagesx( $src ), imagesy( $src ) );
			imagedestroy( $src );
		} else {
			self::fenstermuster( $img, $w, $h );
		}

		// Texte messen, um die Höhe der Scheibe zu bestimmen
		$c       = self::STILE[ $stil ];
		$rand    = 64;
		$spalte  = 150;           // rechte Scheibenspalte
		$blei    = 8;
		$text_w  = $w - $spalte - $blei - 2 * $rand;
		$f_bold  = self::font( 'Bold' );
		$f_semi  = self::font( 'SemiBold' );
		$f_reg   = self::font( 'Regular' );

		$titel_size = 'ig_quadrat' === $format ? 64 : 72;
		// Lange Einzelwörter („Konfirmandengruppe“) dürfen nicht in die Seitenscheiben ragen.
		$laengstes = 0;
		foreach ( preg_split( '/\s+/', trim( $ig['bild_titel'] ) ) as $wort ) {
			$laengstes = max( $laengstes, self::breite( 1000, $f_bold, $wort ) / 1000 );
		}
		if ( $laengstes > 0 ) {
			$titel_size = (int) max( 36, min( $titel_size, floor( $text_w / $laengstes ) ) );
		}
		$titel      = self::umbrechen( $ig['bild_titel'], $titel_size, $f_bold, $text_w );
		while ( count( $titel ) > 3 && $titel_size > 44 ) {
			$titel_size -= 4;
			$titel       = self::umbrechen( $ig['bild_titel'], $titel_size, $f_bold, $text_w );
		}
		$titel     = array_slice( $titel, 0, 4 );
		// Datumszeile möglichst einzeilig: Schrift bis 28 px verkleinern, erst dann umbrechen.
		$zeile_size = 36;
		while ( $zeile_size > 28 && self::breite( $zeile_size, $f_semi, $ig['bild_zeile'] ) > $text_w - 46 ) {
			$zeile_size -= 2;
		}
		$zeile     = self::umbrechen( $ig['bild_zeile'], $zeile_size, $f_semi, $text_w - 46 );
		$ort       = self::umbrechen( $ig['bild_ort'], 34, $f_reg, $text_w );
		$titel_lh  = (int) round( $titel_size * 1.15 );
		// Der Name der Gemeinde darf nicht in die Seitenscheiben ragen: erst verkleinern, dann umbrechen.
		$abs_size = 26;
		while ( $abs_size > 22 && self::breite( $abs_size, $f_reg, $absender ) > $text_w ) {
			--$abs_size;
		}
		$abs_zeilen = self::umbrechen( $absender, $abs_size, $f_reg, $text_w );
		$abs_lh     = 36;

		$hoehe = $rand                                         // oben
			+ ( $zeile ? count( $zeile ) * 48 + 18 : 0 )
			+ count( $titel ) * $titel_lh
			+ ( $ort ? 18 + count( $ort ) * 46 : 0 )
			+ ( $abs_zeilen ? 70 + ( count( $abs_zeilen ) - 1 ) * $abs_lh : 0 )
			+ $rand - 10;                                       // unten
		$hoehe = max( $hoehe, (int) round( $h * 0.3 ) );
		$top   = $h - $hoehe;

		// Blei und Scheiben
		imagefilledrectangle( $img, 0, $top - $blei, $w, $top - 1, self::farbe( $img, self::BLEI ) );
		imagefilledrectangle( $img, 0, $top, $w - $spalte - $blei - 1, $h, self::farbe( $img, $c[0] ) );
		$x_blei = $w - $spalte - $blei;
		imagefilledrectangle( $img, $x_blei, $top, $x_blei + $blei - 1, $h, self::farbe( $img, self::BLEI ) );
		$mitte = $top + (int) round( $hoehe * 0.55 );
		imagefilledrectangle( $img, $x_blei + $blei, $top, $w, $mitte - 1, self::farbe( $img, $c[3] ) );
		imagefilledrectangle( $img, $x_blei + $blei, $mitte, $w, $mitte + $blei - 1, self::farbe( $img, self::BLEI ) );
		imagefilledrectangle( $img, $x_blei + $blei, $mitte + $blei, $w, $h, self::farbe( $img, $c[4] ) );

		// Texte
		$y = $top + $rand;
		if ( $zeile ) {
			imagefilledrectangle( $img, $rand, $y + 4, $rand + 25, $y + 29, self::farbe( $img, self::ROT ) );
			foreach ( $zeile as $z ) {
				imagettftext( $img, $zeile_size, 0, $rand + 46, $y + 32, self::farbe( $img, $c[2] ), $f_semi, $z );
				$y += 48;
			}
			$y += 18;
		}
		foreach ( $titel as $t ) {
			imagettftext( $img, $titel_size, 0, $rand - 3, $y + (int) round( $titel_size * 0.95 ), self::farbe( $img, $c[1] ), $f_bold, $t );
			$y += $titel_lh;
		}
		if ( $ort ) {
			$y += 18;
			foreach ( $ort as $o ) {
				imagettftext( $img, 34, 0, $rand, $y + 34, self::farbe( $img, $c[1] ), $f_reg, $o );
				$y += 46;
			}
		}
		$y = $h - $rand + 10 - ( count( $abs_zeilen ) - 1 ) * $abs_lh;
		foreach ( $abs_zeilen as $a ) {
			imagettftext( $img, $abs_size, 0, $rand, $y, self::farbe( $img, $c[1], 40 ), $f_reg, $a );
			$y += $abs_lh;
		}

		imageinterlace( $img, true );
		imagejpeg( $img, $path, 88 );
		imagedestroy( $img );

		foreach ( glob( sprintf( '%s/ig-%d-*.jpg', $dir, $post->ID ) ) ?: array() as $alt ) {
			if ( $alt !== $path && filemtime( $alt ) < time() - HOUR_IN_SECONDS ) {
				wp_delete_file( $alt ); // alte Vorschauen nach einer Stunde aufräumen
			}
		}
		return array( 'url' => $url, 'path' => $path, 'breite' => $w, 'hoehe' => $h );
	}

	/** Ersatz-Hintergrund ohne Foto: Fenster aus gedeckten Scheiben mit Blei. */
	private static function fenstermuster( $img, int $w, int $h ): void {
		imagefilledrectangle( $img, 0, 0, $w, $h, self::farbe( $img, self::BLEI ) );
		$farben = array( '#3f0f3c', '#591855', '#2b0a28', '#4d4350', '#591855', '#3f0f3c', '#8d197c', '#2b0a28', '#4d4350' );
		$n      = 4;
		$s      = (int) floor( ( $w - ( $n + 1 ) * 8 ) / $n );
		$i      = 0;
		for ( $y = 8; $y < $h; $y += $s + 8 ) {
			for ( $x = 8; $x < $w; $x += $s + 8 ) {
				$f = $farben[ ( $i * 5 + intdiv( $i, $n ) ) % count( $farben ) ];
				imagefilledrectangle( $img, $x, $y, $x + $s - 1, $y + $s - 1, self::farbe( $img, $f ) );
				++$i;
			}
		}
	}
}
