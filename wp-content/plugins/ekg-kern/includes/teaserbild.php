<?php
/**
 * Teaser-Ausschnitt: ein frei gewählter Teil eines Bildes für Kacheln und Listen, zum Beispiel nur das Foto aus einem Plakat.
 * Auf der eigenen Seite der Nachricht oder des Termins bleibt das ganze Bild stehen.
 *
 * Wer einen Teaser ausgibt, schickt das Bild durch den Filter „ekg_teaserbild“ und die Maße durch „ekg_teaser_masse“.
 * Der Ausschnitt liegt als eigene Datei in uploads/ekg-teaser, das Original wird nie verändert.
 */
defined( 'ABSPATH' ) || exit;

const EKG_TEASER_META = 'ekg_teaser';

function ekg_teaser_ordner(): array {
	$up = wp_upload_dir( null, false );
	return array( $up['basedir'] . '/ekg-teaser', $up['baseurl'] . '/ekg-teaser' );
}

/**
 * Der gespeicherte Ausschnitt: x, y, b, h in Prozent und „dateien“ als [Name, Breite, Höhe], die größte zuerst. Ohne gültigen Ausschnitt null.
 * Wurde das Bild inzwischen in WordPress bearbeitet, passen die Prozente nicht mehr. Dann gilt wieder das ganze Bild, bis jemand neu wählt.
 */
function ekg_teaser( int $bild ): ?array {
	$t = get_post_meta( $bild, EKG_TEASER_META, true );
	if ( ! is_array( $t ) || empty( $t['dateien'] ) || get_post_meta( $bild, '_wp_attached_file', true ) !== ( $t['quelle'] ?? '' ) ) {
		return null;
	}
	return is_file( ekg_teaser_ordner()[0] . '/' . $t['dateien'][0][0] ) ? $t : null;
}

/** „x,y,Breite,Höhe“ in Prozent, auf das Bild begrenzt. Ungültiges ergibt null. */
function ekg_teaser_pruefen( string $wert ): ?array {
	$z = explode( ',', $wert );
	if ( 4 !== count( $z ) || count( array_filter( $z, 'is_numeric' ) ) !== 4 ) {
		return null;
	}
	[ $x, $y, $b, $h ] = array_map( 'floatval', $z );
	$x = max( 0, min( 95, $x ) );
	$y = max( 0, min( 95, $y ) );
	return array( 'x' => round( $x, 2 ), 'y' => round( $y, 2 ), 'b' => round( max( 5, min( 100 - $x, $b ) ), 2 ), 'h' => round( max( 5, min( 100 - $y, $h ) ), 2 ) );
}

function ekg_teaser_text( ?array $t ): string {
	return $t ? implode( ',', array( $t['x'], $t['y'], $t['b'], $t['h'] ) ) : '';
}

/** Schneidet das Bild zu und merkt sich den Ausschnitt. Misslingt das, bleibt der bisherige bestehen. */
function ekg_teaser_speichern( int $bild, array $t ): bool {
	$quelle = get_attached_file( $bild );
	if ( ! $quelle || ! is_file( $quelle ) ) {
		return false;
	}
	[ $ordner ] = ekg_teaser_ordner();
	wp_mkdir_p( $ordner );
	$kennung = substr( md5( $quelle . filemtime( $quelle ) . ekg_teaser_text( $t ) ), 0, 8 );
	$dateien = array();
	foreach ( array( 1440, 600 ) as $max ) {
		$editor = wp_get_image_editor( $quelle );
		if ( is_wp_error( $editor ) ) {
			return false;
		}
		[ 'width' => $w, 'height' => $h ] = $editor->get_size();
		$x  = (int) round( $w * $t['x'] / 100 );
		$y  = (int) round( $h * $t['y'] / 100 );
		$cw = max( 1, min( $w - $x, (int) round( $w * $t['b'] / 100 ) ) );
		$ch = max( 1, min( $h - $y, (int) round( $h * $t['h'] / 100 ) ) );
		if ( $dateien && $dateien[0][1] <= $max ) {
			break;   // die große Fassung ist schon klein genug
		}
		$mass = min( 1, $max / $cw );   // nie vergrößern
		if ( is_wp_error( $editor->crop( $x, $y, $cw, $ch, max( 1, (int) round( $cw * $mass ) ), max( 1, (int) round( $ch * $mass ) ) ) ) ) {
			return false;
		}
		// PNG-Plakate werden als WebP viel kleiner, durchsichtige Stellen bleiben erhalten.
		$typ = (string) get_post_mime_type( $bild );
		$typ = 'image/png' === $typ && wp_image_editor_supports( array( 'mime_type' => 'image/webp' ) ) ? 'image/webp' : $typ;
		$neu = $editor->save( "$ordner/$bild-$kennung-$max", $typ );
		if ( is_wp_error( $neu ) ) {
			return false;
		}
		$dateien[] = array( $neu['file'], (int) $neu['width'], (int) $neu['height'] );
	}
	update_post_meta( $bild, EKG_TEASER_META, $t + array( 'quelle' => (string) get_post_meta( $bild, '_wp_attached_file', true ), 'dateien' => $dateien ) );
	ekg_teaser_aufraeumen( $bild, array_column( $dateien, 0 ) );
	return true;
}

/** Löscht die Zuschnitte eines Bildes bis auf die genannten. */
function ekg_teaser_aufraeumen( int $bild, array $behalten = array() ): void {
	foreach ( glob( ekg_teaser_ordner()[0] . "/$bild-*" ) ?: array() as $datei ) {
		if ( ! in_array( basename( $datei ), $behalten, true ) ) {
			wp_delete_file( $datei );
		}
	}
}
add_action( 'delete_attachment', static fn( $id ) => ekg_teaser_aufraeumen( (int) $id ) );

/* ---------- Ausgabe ---------- */

/** Tauscht im fertigen <img> die Datei aus. Der Ausschnitt wird behandelt wie ein Foto, auch wenn am Bild „Nicht beschneiden“ steht. */
add_filter( 'ekg_teaserbild', static function ( string $html, int $bild ): string {
	$t   = $html ? ekg_teaser( $bild ) : null;
	$img = new WP_HTML_Tag_Processor( $html );
	if ( ! $t || ! $img->next_tag( 'img' ) ) {
		return $html;
	}
	$url = ekg_teaser_ordner()[1] . '/';
	$img->set_attribute( 'src', $url . $t['dateien'][0][0] );
	$img->set_attribute( 'width', (string) $t['dateien'][0][1] );
	$img->set_attribute( 'height', (string) $t['dateien'][0][2] );
	$img->set_attribute( 'srcset', implode( ', ', array_map( static fn( array $d ): string => $url . $d[0] . ' ' . $d[1] . 'w', $t['dateien'] ) ) );
	$img->add_class( 'ausschnitt' );   // das Theme stellt den Text daneben oder darunter, statt ihn auf das Bild zu legen
	$img->remove_class( 'nicht-beschneiden' );
	$img->remove_class( 'hochkant' );
	$img->remove_attribute( 'style' );   // der Fokuspunkt gehört zum ganzen Bild
	return $img->get_updated_html();
}, 10, 2 );

/** Breite und Höhe, nach denen sich die Anordnung einer Kachel richtet. */
add_filter( 'ekg_teaser_masse', static function ( $masse, int $bild ): array {
	$t = ekg_teaser( $bild );
	return $t ? array( 'width' => $t['dateien'][0][1], 'height' => $t['dateien'][0][2] ) : (array) $masse;
}, 10, 2 );

/* ---------- Mediathek ---------- */

/** Feld nach dem Haken „Nicht beschneiden“ (Rang 15), vor dem Bildbereich (Rang 20). */
add_filter( 'attachment_fields_to_edit', static function ( array $felder, WP_Post $bild ): array {
	$url   = wp_attachment_is_image( $bild ) ? wp_get_attachment_image_url( $bild->ID, 'large' ) : false;
	$masse = $url ? wp_get_attachment_metadata( $bild->ID ) : array();
	if ( ! $url || empty( $masse['width'] ) || empty( $masse['height'] ) ) {
		return $felder;
	}
	$t    = ekg_teaser( $bild->ID );
	$wert = ekg_teaser_text( $t );
	$felder['ekg_teaser'] = array(
		'label' => 'Ausschnitt für Teaser',
		'input' => 'html',
		'html'  => sprintf( '<div class="ekg-teaser" data-bild="%s" data-breite="%d" data-hoehe="%d">', esc_url( $url ), $masse['width'], $masse['height'] )
			. sprintf( '<input type="hidden" class="ekg-teaser-wert" name="attachments[%d][ekg_teaser]" value="%s">', $bild->ID, esc_attr( $wert ) )
			// Stand beim Öffnen: Wer nur das Copyright ändert, überschreibt keinen inzwischen neu gewählten Ausschnitt.
			. sprintf( '<input type="hidden" class="ekg-teaser-alt" name="attachments[%d][ekg_teaser_alt]" value="%s">', $bild->ID, esc_attr( $wert ) )
			. '<span class="ekg-teaser-vorschau" aria-hidden="true"' . ( $t ? '' : ' hidden' ) . '></span>'
			. '<p class="ekg-teaser-hilfe">Zeigt in Kacheln und Listen nur einen Teil des Bildes, zum Beispiel das Foto aus einem Plakat. Auf der eigenen Seite bleibt das ganze Bild.</p>'
			. '<button type="button" class="button ekg-teaser-waehlen">' . ( $t ? 'Ausschnitt ändern' : 'Ausschnitt wählen' ) . '</button> '
			. '<button type="button" class="button-link button-link-delete ekg-teaser-weg"' . ( $t ? '' : ' hidden' ) . '>Ausschnitt entfernen</button></div>',
	);
	return $felder;
}, 16, 2 );

add_filter( 'attachment_fields_to_save', static function ( array $post, array $eingabe ): array {
	$id   = (int) $post['ID'];
	$wert = $eingabe['ekg_teaser'] ?? null;
	if ( ! is_string( $wert ) || $wert === ( $eingabe['ekg_teaser_alt'] ?? null ) || ! wp_attachment_is_image( $id ) ) {
		return $post;
	}
	$neu = ekg_teaser_pruefen( $wert );
	if ( '' === $wert ) {
		delete_post_meta( $id, EKG_TEASER_META );
		ekg_teaser_aufraeumen( $id );
	} elseif ( $neu && ekg_teaser_text( ekg_teaser( $id ) ) !== ekg_teaser_text( $neu ) ) {
		ekg_teaser_speichern( $id, $neu );
	}
	return $post;
}, 10, 2 );

function ekg_teaser_skripte(): void {
	if ( is_admin() && current_user_can( 'upload_files' ) ) {
		wp_enqueue_script( 'ekg-teaserbild', EKG_KERN_URL . 'assets/teaserbild.js', array(), EKG_KERN_VERSION, true );
		wp_enqueue_style( 'ekg-teaserbild', EKG_KERN_URL . 'assets/teaserbild.css', array(), EKG_KERN_VERSION );
	}
}
add_action( 'wp_enqueue_media', 'ekg_teaser_skripte' );
/** „Medien bearbeiten“ lädt das Auswahlfenster nicht. */
add_action( 'admin_enqueue_scripts', static function (): void {
	if ( 'attachment' === ( get_current_screen()->id ?? '' ) ) {
		ekg_teaser_skripte();
	}
} );
