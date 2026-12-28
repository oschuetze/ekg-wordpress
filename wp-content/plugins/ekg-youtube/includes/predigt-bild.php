<?php
/**
 * Bilder zur Predigt für Social Media: zwei von der KI und eines mit dem Standard-Hintergrund, jeweils mit Thema und Hauptpunkten beschriftet.
 * Die Schrift setzt die Website ins Bild, weil die KI beim Schreiben Fehler macht. Ohne EKG Social Media entstehen keine Bilder.
 */
defined( 'ABSPATH' ) || exit;

const EKG_PREDIGT_BILD = array( 1088, 768 );   // Querformat für den oberen Teil, sonst verdeckt die Textfläche das Motiv

function ekg_predigt_bild_moeglich(): bool {
	return class_exists( 'EKG_Social_Instagram_Bild' ) && class_exists( 'EKG_Social_Beitrag' ) && EKG_Social_Instagram_Bild::verfuegbar();
}

function ekg_predigt_datei( string $name ): string {
	return $name ? wp_upload_dir()['basedir'] . '/ekg-predigt/' . wp_basename( $name ) : '';
}

function ekg_predigt_datei_url( string $name ): string {
	return wp_upload_dir()['baseurl'] . '/ekg-predigt/' . rawurlencode( wp_basename( $name ) );
}

/** Der Name enthält Zufall, damit niemand Bilder vor der Freigabe über ihre Adresse errät. */
function ekg_predigt_dateiname( int $video, string $art ): string {
	wp_mkdir_p( dirname( ekg_predigt_datei( 'x' ) ) );
	return $video . '-' . $art . '-' . strtolower( wp_generate_password( 16, false ) ) . '.jpg';
}

function ekg_predigt_dateien_loeschen( int $video ): void {
	foreach ( glob( ekg_predigt_datei( 'x' ) ? dirname( ekg_predigt_datei( 'x' ) ) . '/' . $video . '-*.jpg' : '' ) ?: array() as $datei ) {
		wp_delete_file( $datei );
	}
}

/** Erzeugt das nächste fehlende Bild. Klappt ein Bild dreimal nicht, geht es ohne weiter. @return array|WP_Error */
function ekg_predigt_bild_schritt( int $video, array $p ) {
	foreach ( $p['ideen'] as $i => $idee ) {
		$nr = $i + 1;
		if ( isset( $p['bilder'][ $nr ] ) ) {
			continue;
		}
		$bild = ekg_ki_bild( $idee . ' Natural photograph, soft light, no people, no text, no letters.', ...EKG_PREDIGT_BILD );
		$gd   = is_wp_error( $bild ) ? false : imagecreatefromstring( $bild );
		if ( ! $gd ) {
			if ( is_wp_error( $bild ) && ( 'ekg_ki_kontingent' === $bild->get_error_code() || $p['versuche'] < 2 ) ) {
				return $bild;
			}
			if ( ! is_wp_error( $bild ) && $p['versuche'] < 2 ) {
				return new WP_Error( 'ekg_ki_antwort', 'Das Bild der KI lässt sich nicht lesen.' );
			}
			unset( $p['ideen'][ $i ] );   // die Nummern der übrigen bleiben
			return array( 'ideen' => $p['ideen'] );
		}
		$name = ekg_predigt_dateiname( $video, 'bild' . $nr );
		if ( ! imagejpeg( $gd, ekg_predigt_datei( $name ), 90 ) ) {
			return new WP_Error( 'ekg_predigt_datei', 'Das Bild ließ sich nicht speichern.' );
		}
		return array( 'bilder' => $p['bilder'] + array( $nr => $name ) );
	}
	$karten = array();
	foreach ( array_merge( array_keys( $p['bilder'] ), array( 'standard' ) ) as $wahl ) {
		$name = ekg_predigt_karte( $video, $p, (string) $wahl );
		if ( $name ) {
			$karten[ $wahl ] = $name;
		}
	}
	return array( 'stand' => 'mail', 'karten' => $karten );
}

/** Kleine Fassung für die Mail, liegt nur bis zum Senden im temporären Ordner. */
function ekg_predigt_verkleinert( string $datei ): string {
	$bild = is_file( $datei ) ? wp_get_image_editor( $datei ) : new WP_Error();
	if ( is_wp_error( $bild ) || is_wp_error( $bild->resize( 500, 700 ) ) ) {
		return '';
	}
	$bild->set_quality( 80 );
	$ziel = $bild->save( get_temp_dir() . 'predigt-' . wp_generate_password( 12, false ) . '.jpg', 'image/jpeg' );
	return is_wp_error( $ziel ) ? '' : $ziel['path'];
}

/** Hintergrund als GD-Bild: gewähltes KI-Bild, sonst der Standard-Hintergrund aus Social Media, sonst ein Muster aus Fensterscheiben. */
function ekg_predigt_hintergrund( array $p, string $wahl, int $b, int $h ) {
	$datei = isset( $p['bilder'][ $wahl ] ) ? ekg_predigt_datei( $p['bilder'][ $wahl ] ) : (string) get_attached_file( (int) EKG_Social_Settings::get( 'ig_hintergrund' ) );
	$quelle = is_file( $datei ) ? imagecreatefromstring( (string) file_get_contents( $datei ) ) : false;
	$ziel   = imagecreatetruecolor( $b, $h );
	if ( $quelle ) {
		$qb = imagesx( $quelle );
		$qh = imagesy( $quelle );
		$f  = max( $b / $qb, $h / $qh );
		imagecopyresampled( $ziel, $quelle, 0, 0, (int) ( ( $qb - $b / $f ) / 2 ), (int) ( ( $qh - $h / $f ) / 2 ), $b, $h, (int) ( $b / $f ), (int) ( $h / $f ) );
		return $ziel;
	}
	$farbe = static fn( string $hex ): int => (int) imagecolorallocate( $ziel, ...array_map( 'hexdec', str_split( $hex, 2 ) ) );
	imagefilledrectangle( $ziel, 0, 0, $b, $h, $farbe( '190616' ) );
	$farben = array( '3f0f3c', '591855', '8d197c', '4d4350', 'ebbeac', '591855', '2b0a28', 'a4201e', '3f0f3c', '8d197c', '591855' );
	$seite  = (int) floor( ( $b - 40 ) / 4 );
	$i      = 0;
	for ( $y = 8; $y < $h; $y += $seite + 8 ) {
		for ( $x = 8; $x < $b; $x += $seite + 8 ) {
			imagefilledrectangle( $ziel, $x, $y, $x + $seite - 1, $y + $seite - 1, $farbe( $farben[ $i++ % count( $farben ) ] ) );
		}
	}
	return $ziel;
}

/** Setzt das fertige Bild (1080 × 1350) zusammen. @return string Dateiname, leer bei Fehlern */
function ekg_predigt_karte( int $video, array $p, string $wahl ): string {
	[ $b, $h ] = array( 1080, 1350 );
	$t      = ekg_predigt_titel( ekg_video_titel( $video ) );
	$datum  = (string) get_post_meta( $video, 'ekg_datum', true );
	$zeile  = $t['stelle'] ? 'Predigt zu ' . $t['stelle'] : ( $datum ? 'Predigt vom ' . ekg_datum_text( $datum ) : 'Predigt' );
	$titel  = $t['thema'] ?: ( $t['stelle'] ?: get_bloginfo( 'name' ) );
	$schrift = static fn( string $s ): string => EKG_SOCIAL_DIR . 'assets/fonts/Sarabun-' . $s . '.ttf';
	$um      = static fn( string $text, float $gr, string $s, int $max ): array => EKG_Social_Instagram_Bild::umbrechen( $text, $gr, $schrift( $s ), $max );
	$text_b  = 1080 - 158 - 64 - 40;

	// Größe so wählen, dass alles Platz hat. Die Fläche wächst mit dem Text, höchstens bis zu zwei Dritteln.
	// Etwas kleinere Punkte sind besser als ein einzelnes Wort in der zweiten Zeile.
	$einzeilig = static fn( int $gr ): bool => ! array_filter( $p['punkte'], static fn( string $x ): bool => count( $um( $x, $gr, 'SemiBold', $text_b - 52 ) ) > 1 );
	$grenze    = current( array_filter( range( 33, 27 ), $einzeilig ) ) ?: 33;
	foreach ( array( array( 48, 33 ), array( 42, 31 ), array( 36, 29 ), array( 32, 26 ), array( 28, 23 ) ) as [ $gt, $gp ] ) {
		$gp     = min( $gp, $grenze );
		$kopf   = $um( $zeile, 27, 'SemiBold', $text_b - 46 );
		$titelz = $um( $titel, $gt, 'Bold', $text_b );
		$punkte = array_map( static fn( string $x ): array => $um( $x, $gp, 'SemiBold', $text_b - 52 ), $p['punkte'] );
		$hoehe  = 42 + count( $kopf ) * 46 + 14 + count( $titelz ) * $gt * 1.55 + 26 + array_sum( array_map( static fn( array $x ): float => count( $x ) * $gp * 1.5 + 14, $punkte ) ) + 130;
		if ( $hoehe <= 900 && count( $titelz ) <= 3 ) {
			break;
		}
	}
	$hoehe = (int) min( 900, max( 560, $hoehe ) );
	$top   = $h - $hoehe;
	$bild  = imagecreatetruecolor( $b, $h );
	$farbe = static fn( string $hex ): int => (int) imagecolorallocate( $bild, ...array_map( 'hexdec', str_split( $hex, 2 ) ) );
	$hg    = ekg_predigt_hintergrund( $p, $wahl, $b, $top - 8 );
	imagefilledrectangle( $bild, 0, 0, $b, $h, $farbe( '190616' ) );
	imagecopy( $bild, $hg, 0, 0, 0, 0, $b, $top - 8 );
	$x     = $b - 158;
	$mitte = $top + (int) ( $hoehe * .53 );
	imagefilledrectangle( $bild, 0, $top, $x - 1, $h, $farbe( '591855' ) );
	imagefilledrectangle( $bild, $x + 8, $top, $b, $mitte, $farbe( '8d197c' ) );
	imagefilledrectangle( $bild, $x + 8, $mitte + 9, $b, $h, $farbe( 'ebbeac' ) );

	$y = $top + 42;
	imagefilledrectangle( $bild, 64, $y + 6, 89, $y + 31, $farbe( 'a4201e' ) );
	foreach ( $kopf as $z ) {
		imagettftext( $bild, 27, 0, 110, $y + 31, $farbe( 'ebbeac' ), $schrift( 'SemiBold' ), $z );
		$y += 46;
	}
	$y += 14;
	foreach ( $titelz as $z ) {
		imagettftext( $bild, $gt, 0, 61, (int) ( $y + $gt * 1.15 ), $farbe( 'ffffff' ), $schrift( 'Bold' ), $z );
		$y += $gt * 1.55;
	}
	$y += 26;
	foreach ( $punkte as $nr => $zeilen ) {
		imagettftext( $bild, $gp, 0, 64, (int) ( $y + $gp * 1.15 ), $farbe( 'ebbeac' ), $schrift( 'Bold' ), (string) ( $nr + 1 ) );
		foreach ( $zeilen as $z ) {
			imagettftext( $bild, $gp, 0, 116, (int) ( $y + $gp * 1.15 ), $farbe( 'ffffff' ), $schrift( 'SemiBold' ), $z );
			$y += $gp * 1.5;
		}
		$y += 14;
	}
	$unten   = $um( (string) ( EKG_Social_Settings::get( 'absender' ) ?: get_bloginfo( 'name' ) ), 19, 'Regular', $text_b );
	$unten   = array_slice( $unten, 0, 2 );
	$unten[] = isset( $p['bilder'][ $wahl ] ) ? 'Bild: KI-generiert' : '';
	$y       = $h - 40 - ( count( array_filter( $unten ) ) - 1 ) * 34;
	foreach ( array_filter( $unten ) as $z ) {
		imagettftext( $bild, 19, 0, 64, $y, $farbe( 'cdb9cc' ), $schrift( 'Regular' ), $z );
		$y += 34;
	}
	$name = ekg_predigt_dateiname( $video, 'karte' );
	return imagejpeg( $bild, ekg_predigt_datei( $name ), 90 ) ? $name : '';
}

/* ---------- Übergabe an Social Media ---------- */

/** Bild in die Mediathek legen, mit Angaben zur Herkunft. */
function ekg_predigt_mediathek( string $datei, string $name, string $titel, string $alt, array $meta ): int {
	require_once ABSPATH . 'wp-admin/includes/image.php';
	$ziel = wp_upload_bits( $name . '.jpg', null, (string) file_get_contents( $datei ) );
	if ( ! empty( $ziel['error'] ) ) {
		return 0;
	}
	$id = wp_insert_attachment( wp_slash( array( 'post_mime_type' => 'image/jpeg', 'post_title' => $titel, 'post_status' => 'inherit' ) ), $ziel['file'] );
	if ( ! $id || is_wp_error( $id ) ) {
		return 0;
	}
	foreach ( $meta + array( '_wp_attachment_image_alt' => $alt ) as $k => $w ) {
		update_post_meta( $id, $k, wp_slash( $w ) );
	}
	wp_update_attachment_metadata( $id, wp_generate_attachment_metadata( $id, $ziel['file'] ) );
	return $id;
}

/** Legt den Beitrag im Vorrat an, zum Prüfen und Einplanen. Gesendet wird nichts. @return int Nummer des Beitrags, 0 wenn keiner entstand */
function ekg_predigt_social( int $video, array $p ): int {
	if ( ! ekg_predigt_bild_moeglich() || ! in_array( $p['wahl'], array( '1', '2', 'standard' ), true ) ) {
		return 0;
	}
	$t      = ekg_predigt_titel( ekg_video_titel( $video ) );
	$titel  = $t['thema'] ?: ( $t['stelle'] ? 'Predigt zu ' . $t['stelle'] : ekg_video_titel( $video ) );
	$ki     = isset( $p['bilder'][ $p['wahl'] ] );
	$karte  = ekg_predigt_karte( $video, $p, $p['wahl'] );   // neu, denn die Punkte können geändert sein
	$motiv  = ekg_predigt_dateiname( $video, 'motiv' );
	$stand  = (int) EKG_Social_Settings::get( 'ig_hintergrund' );
	$recht  = $ki ? 'KI-generiert' : ( ( $stand ? (string) get_post_meta( $stand, 'ekg_copyright', true ) : '' ) ?: get_bloginfo( 'name' ) );
	$bild   = ekg_predigt_hintergrund( $p, $p['wahl'], 1200, 847 );
	if ( $ki ) {
		// Facebook und Google schneiden oben und unten etwas ab, deshalb steht die Kennzeichnung etwas höher.
		$schrift = EKG_SOCIAL_DIR . 'assets/fonts/Sarabun-Regular.ttf';
		$mass    = imagettfbbox( 17, 0, $schrift, 'Bild: KI-generiert' );
		imagefilledrectangle( $bild, 1140 - $mass[2] - 24, 678, 1140, 718, (int) imagecolorallocatealpha( $bild, 25, 6, 22, 35 ) );
		imagettftext( $bild, 17, 0, 1140 - $mass[2] - 12, 706, (int) imagecolorallocate( $bild, 255, 255, 255 ), $schrift, 'Bild: KI-generiert' );
	}
	imagejpeg( $bild, ekg_predigt_datei( $motiv ), 90 );
	$bild_karte = $karte ? ekg_predigt_mediathek( ekg_predigt_datei( $karte ), 'predigt-' . $video . '-instagram', $titel . ' (Instagram)', trim( $titel . '. ' . implode( ', ', $p['punkte'] ) ), array( 'ekg_copyright' => $recht, 'ekg_nicht_beschneiden' => true ) ) : 0;
	$bild_motiv = ekg_predigt_mediathek( ekg_predigt_datei( $motiv ), 'predigt-' . $video, $titel, $titel, array( 'ekg_copyright' => $recht ) );

	$termin = in_array( get_post_meta( $video, 'ekg_zuordnung', true ), array( 'auto', 'hand' ), true ) ? (int) get_post_meta( $video, 'ekg_termin', true ) : 0;
	$link   = $termin && 'publish' === get_post_status( $termin ) ? ekg_termin_url( array( 'id' => $termin, 'beginn' => (string) get_post_meta( $video, 'ekg_termin_datum', true ) ) ) : home_url( '/predigten/' );
	$text   = preg_split( '/\n+/', $p['instagram'] ?: $p['zusammenfassung'], -1, PREG_SPLIT_NO_EMPTY );
	if ( $p['punkte'] ) {
		$text[] = implode( '<br>', array_map( static fn( int $i, string $x ): string => ( $i + 1 ) . '. ' . esc_html( $x ), array_keys( $p['punkte'] ), $p['punkte'] ) );
	}
	$letzte = array_key_last( $text );
	$text   = array_map( static fn( int $i, string $x ): string => "<!-- wp:paragraph -->\n<p>" . ( $p['punkte'] && $i === $letzte ? $x : esc_html( $x ) ) . "</p>\n<!-- /wp:paragraph -->", array_keys( $text ), $text );
	$id     = wp_insert_post( wp_slash( array(
		'post_type'    => EKG_Social_Beitrag::TYP,
		'post_status'  => 'pending',
		'post_author'  => get_current_user_id(),
		'post_title'   => $titel,
		'post_content' => implode( "\n\n", $text ),
		'meta_input'   => array(
			EKG_Social_Beitrag::LINK => $link,
			EKG_Social_Share::META   => wp_json_encode( array( 'bild_id' => $bild_motiv, 'bilder' => array( 'instagram' => $bild_karte ), 'instagram' => array( 'overlay' => ! $bild_karte ) ) ),
		),
	) ) );
	return is_wp_error( $id ) ? 0 : (int) $id;
}
