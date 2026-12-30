<?php
/**
 * PNG-Bilder sparsam ausliefern: Zu jeder Größe eines PNG aus der Mediathek entsteht im Hintergrund eine WebP-Fassung, die Website zeigt dann diese.
 *
 * Original und Größen bleiben unverändert, die Fassungen liegen in uploads/ekg-webp. Getauscht wird nur im <img> auf der Website.
 * Verwaltung, Mails, Feeds, Vorschaubilder beim Teilen und Social Media bekommen weiter das PNG, denn nicht jedes Mailprogramm und nicht jeder Kanal kann WebP.
 */
defined( 'ABSPATH' ) || exit;

const EKG_WEBP_META    = 'ekg_webp';
const EKG_WEBP_HAKEN   = 'ekg_webp_weiter';
const EKG_WEBP_FLAECHE = 9000000;   // Größere Bilder brauchen zu viel Arbeitsspeicher

function ekg_webp_ordner(): array {
	$up = wp_upload_dir( null, false );
	return array( $up['basedir'] . '/ekg-webp', $up['baseurl'] . '/ekg-webp' );
}

/** Legt zu allen Größen eines PNG die WebP-Fassung an. Was dabei nicht kleiner wird, bleibt PNG. Liefert [PNG-Name => WebP-Name]. */
function ekg_webp_anlegen( int $bild ): array {
	$quelle = (string) get_attached_file( $bild );
	$stand  = (string) get_post_meta( $bild, '_wp_attached_file', true );
	// Vor der Arbeit merken: Bricht der Server bei einem Bild ab, ist beim nächsten Lauf das nächste an der Reihe.
	update_post_meta( $bild, EKG_WEBP_META, array( 'quelle' => $stand, 'dateien' => array() ) );
	ekg_webp_aufraeumen( $bild );
	if ( ! is_file( $quelle ) || ekg_webp_bewegt( $quelle ) ) {
		return array();
	}
	[ $ordner ] = ekg_webp_ordner();
	wp_mkdir_p( $ordner );
	$namen   = array_column( (array) ( wp_get_attachment_metadata( $bild )['sizes'] ?? array() ), 'file' );
	$dateien = array();
	foreach ( array_unique( array_merge( array( wp_basename( $quelle ) ), $namen ) ) as $name ) {
		$pfad  = dirname( $quelle ) . '/' . $name;
		$masse = str_ends_with( strtolower( $name ), '.png' ) && is_file( $pfad ) ? wp_getimagesize( $pfad ) : false;
		if ( ! $masse || $masse[0] * $masse[1] > EKG_WEBP_FLAECHE ) {
			continue;
		}
		$editor = wp_get_image_editor( $pfad );
		// Der Zuschnitt auf die ganze Fläche macht aus Bildern mit Farbtabelle Vollfarbe, sonst scheitert WebP.
		if ( is_wp_error( $editor ) || is_wp_error( $editor->crop( 0, 0, $masse[0], $masse[1] ) ) ) {
			continue;
		}
		$ziel = "$bild-" . substr( md5( $name . filemtime( $pfad ) . filesize( $pfad ) ), 0, 8 ) . "-{$masse[0]}.webp";
		$neu  = $editor->save( "$ordner/$ziel", 'image/webp' );
		unset( $editor );
		if ( is_wp_error( $neu ) || ! is_file( "$ordner/$ziel" ) || ! filesize( "$ordner/$ziel" ) || filesize( "$ordner/$ziel" ) >= filesize( $pfad ) ) {
			wp_delete_file( "$ordner/$ziel" );
			continue;
		}
		$dateien[ $name ] = $ziel;
	}
	update_post_meta( $bild, EKG_WEBP_META, array( 'quelle' => $stand, 'dateien' => $dateien ) );
	return $dateien;
}

/** Bewegte PNG (APNG) würden als WebP stillstehen. */
function ekg_webp_bewegt( string $pfad ): bool {
	return str_contains( (string) file_get_contents( $pfad, false, null, 0, 65536 ), 'acTL' );
}

function ekg_webp_aufraeumen( int $bild ): void {
	array_map( 'wp_delete_file', glob( ekg_webp_ordner()[0] . "/$bild-*.webp" ) ?: array() );
}
add_action( 'delete_attachment', static fn( $id ) => ekg_webp_aufraeumen( (int) $id ) );

/* ---------- Im Hintergrund ---------- */

function ekg_webp_einplanen( int $in = 30 ): void {
	if ( ! wp_next_scheduled( EKG_WEBP_HAKEN ) && wp_image_editor_supports( array( 'mime_type' => 'image/webp' ) ) ) {
		wp_schedule_single_event( time() + $in, EKG_WEBP_HAKEN );
	}
}

/** Nach dem Hochladen, Bearbeiten oder Neuberechnen passen die alten Fassungen nicht mehr. */
add_filter( 'wp_update_attachment_metadata', static function ( $daten, $id ) {
	if ( 'image/png' === get_post_mime_type( (int) $id ) ) {
		delete_post_meta( (int) $id, EKG_WEBP_META );
		ekg_webp_einplanen();
	}
	return $daten;
}, 10, 2 );

/** Vorhandene PNG-Bilder: einmal nach dem Update anstoßen. */
add_action( 'admin_init', static function (): void {
	if ( ! get_option( 'ekg_webp_begonnen' ) && ! wp_doing_ajax() ) {
		update_option( 'ekg_webp_begonnen', 1 );
		ekg_webp_einplanen( 0 );
	}
} );

/** Arbeitet höchstens etwa 20 Sekunden und plant dann den Rest ein. */
add_action( EKG_WEBP_HAKEN, static function (): void {
	$ende = time() + 20;
	do {
		$bilder = get_posts( array(
			'post_type'      => 'attachment',
			'post_status'    => 'any',
			'post_mime_type' => 'image/png',
			'posts_per_page' => 1,
			'fields'         => 'ids',
			'meta_query'     => array( array( 'key' => EKG_WEBP_META, 'compare' => 'NOT EXISTS' ) ),
		) );
		if ( ! $bilder ) {
			return;
		}
		ekg_webp_anlegen( (int) $bilder[0] );
	} while ( time() < $ende );
	ekg_webp_einplanen( 10 );
} );

/* ---------- Ausgabe ---------- */

/** Tauscht in „src“ oder „srcset“ die Adressen, zu denen es eine WebP-Fassung gibt. */
function ekg_webp_tauschen( string $adressen, int $bild ): string {
	$w = 'image/png' === get_post_mime_type( $bild ) ? get_post_meta( $bild, EKG_WEBP_META, true ) : null;
	if ( ! is_array( $w ) || empty( $w['dateien'] ) || get_post_meta( $bild, '_wp_attached_file', true ) !== ( $w['quelle'] ?? '' ) ) {
		return $adressen;
	}
	$alt   = trailingslashit( dirname( (string) wp_get_attachment_url( $bild ) ) );
	$paare = array();
	foreach ( $w['dateien'] as $png => $webp ) {
		$paare[ $alt . $png ] = ekg_webp_ordner()[1] . '/' . $webp;
	}
	return strtr( $adressen, $paare );
}

function ekg_webp_zeigen(): bool {
	return ! is_admin() && ! wp_doing_cron() && ! is_feed() && ! wp_is_serving_rest_request();
}

add_filter( 'wp_get_attachment_image_attributes', static function ( array $attribute, WP_Post $bild ): array {
	if ( ekg_webp_zeigen() ) {
		foreach ( array_intersect( array( 'src', 'srcset' ), array_keys( $attribute ) ) as $a ) {
			$attribute[ $a ] = ekg_webp_tauschen( (string) $attribute[ $a ], $bild->ID );
		}
	}
	return $attribute;
}, 20, 2 );

/** Bilder im Text von Seiten, Nachrichten und Terminen. */
add_filter( 'wp_content_img_tag', static function ( string $html, string $ort, int $bild ): string {
	$img = new WP_HTML_Tag_Processor( $html );
	if ( ! $bild || ! ekg_webp_zeigen() || ! $img->next_tag( 'img' ) ) {
		return $html;
	}
	foreach ( array( 'src', 'srcset' ) as $a ) {
		if ( is_string( $img->get_attribute( $a ) ) ) {
			$img->set_attribute( $a, ekg_webp_tauschen( $img->get_attribute( $a ), $bild ) );
		}
	}
	return $img->get_updated_html();
}, 20, 3 );
