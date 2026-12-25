<?php
/**
 * Plugin Name:       EKG Termine
 * Description:       Termine mit Serien, Räumen, Kalender, Kalender-Abo und Gottesdienstangaben. Gibt schema.org-Event-Daten aus, damit Termine in der Google-Suche als Veranstaltung erscheinen können.
 * Version:           0.7.3
 * Requires at least: 7.0
 * Requires Plugins:  ekg-kern
 * Requires PHP:      8.1
 * Author:            Ev. Kirchengemeinde Neuhausen a.d.F.
 * License:           GPL-2.0-or-later
 * Update URI:        https://github.com/oschuetze/ekg-wordpress
 * Text Domain:       ekg-termine
 */

defined( 'ABSPATH' ) || exit;

// Ohne „EKG Kern“ fehlen Bereiche und Blockhilfen. Dann bleibt das Plugin still, statt einen Fehler auszulösen.
if ( ! defined( 'EKG_KERN_VERSION' ) && ! is_readable( WP_PLUGIN_DIR . '/ekg-kern/ekg-kern.php' ) ) {
	return;
}

require_once __DIR__ . '/includes/serien.php';
require_once __DIR__ . '/includes/daten.php';
require_once __DIR__ . '/includes/taxonomien.php';
require_once __DIR__ . '/includes/anzeige.php';
require_once __DIR__ . '/includes/ical.php';
require_once __DIR__ . '/includes/raumpruefung.php';

const EKG_TERMINE_VERSION = '0.7.3';

/** Felder: Name => [Typ, Standard] */
function ekg_termine_felder(): array {
	return array(
		'ekg_beginn'   => array( 'string', '' ),   // 2026-12-24T16:30 (Ortszeit)
		'ekg_ende'     => array( 'string', '' ),
		'ekg_ort'      => array( 'string', '' ),   // z. B. „Kirche“ oder „Gemeindehaus“
		'ekg_strasse'  => array( 'string', '' ),
		'ekg_plz'      => array( 'string', '' ),
		'ekg_stadt'    => array( 'string', '' ),
		'ekg_eintritt' => array( 'string', '' ),   // leer = keine Angabe, „frei“ = kostenlos, sonst Betrag in Euro
		'ekg_abgesagt' => array( 'boolean', false ),
		'ekg_ganztags' => array( 'boolean', false ),
		'ekg_besonders' => array( 'boolean', false ),      // steht auf der Startseite, bis die Veranstaltung vorbei ist
		'ekg_ausgeblendet' => array( 'boolean', false ),   // nicht in Listen, Kalender und Abo
		'ekg_serie'           => array( 'string', '' ),    // iCal-Regel, z. B. FREQ=WEEKLY;BYDAY=MO,WE;UNTIL=20271231
		'ekg_serie_ausfall'   => array( 'string', '' ),    // ausfallende Tage, mit Komma getrennt: 2027-01-06,2027-02-17
		'ekg_serie_zusatz'    => array( 'string', '' ),    // zusätzliche Tage, gleiches Format
		'ekg_bibelstelle'     => array( 'string', '' ),
		'ekg_prediger'        => array( 'string', '' ),
		'ekg_prediger_zeigen' => array( 'boolean', true ),
		'ekg_abendmahl'       => array( 'boolean', false ),
		'ekg_taufe'           => array( 'boolean', false ),
	);
}

function ekg_termine_register(): void {
	register_post_type(
		'veranstaltung',
		array(
			'labels'       => array(
				'name'          => 'Termine',
				'singular_name' => 'Termin',
				'add_new'       => 'Neuer Termin',
				'add_new_item'  => 'Neuen Termin anlegen',
				'edit_item'     => 'Termin bearbeiten',
				'all_items'     => 'Alle Termine',
				'search_items'  => 'Termine durchsuchen',
				'not_found'     => 'Keine Termine gefunden',
			),
			'public'       => true,
			'has_archive'  => 'termine',
			'rewrite'      => array( 'slug' => 'termine', 'with_front' => false ),
			'menu_icon'    => 'dashicons-calendar-alt',
			'show_in_rest' => true,
			'supports'     => array( 'title', 'editor', 'excerpt', 'thumbnail', 'custom-fields', 'revisions' ),
		)
	);

	ekg_termine_taxonomien();

	foreach ( ekg_termine_felder() as $key => [ $type, $default ] ) {
		register_post_meta(
			'veranstaltung',
			$key,
			array(
				'type'              => $type,
				'single'            => true,
				'default'           => $default,
				'show_in_rest'      => true,
				'sanitize_callback' => match ( true ) {
					'boolean' === $type  => 'rest_sanitize_boolean',
					'ekg_serie' === $key => 'ekg_serie_saeubern',
					default              => 'sanitize_text_field',
				},
				'auth_callback'     => static fn( $allowed, $meta_key, $post_id ) => current_user_can( 'edit_post', $post_id ),
			)
		);
	}
}
add_action( 'init', 'ekg_termine_register', 9 );

register_activation_hook( __FILE__, static function () {
	ekg_termine_tabelle_anlegen();
	ekg_termine_register();
	ekg_terminarten_umstellen();
	ekg_termine_alle_neu_berechnen();
	flush_rewrite_rules();
} );

add_action( 'enqueue_block_editor_assets', static function () {
	$screen = get_current_screen();
	if ( ! $screen || 'veranstaltung' !== $screen->post_type ) {
		return;
	}
	wp_enqueue_script(
		'ekg-termine-editor',
		plugin_dir_url( __FILE__ ) . 'assets/editor.js',
		array( 'wp-plugins', 'wp-editor', 'wp-edit-post', 'wp-element', 'wp-components', 'wp-data', 'wp-api-fetch' ),
		EKG_TERMINE_VERSION,
		true
	);
} );

/** Wandelt den gespeicherten Ortszeit-Wert in ISO 8601 mit Zeitzone, z. B. 2026-12-24T16:30:00+01:00. */
function ekg_termine_iso( string $value ): string {
	if ( ! preg_match( '/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}$/', $value ) ) {
		return '';
	}
	return date_create_immutable( $value, wp_timezone() )->format( 'c' );
}

/**
 * schema.org/Event als JSON-LD. Wird nur ausgegeben, wenn Beginn und Ort mit Adresse vorhanden sind,
 * denn ohne diese Angaben wertet Google den Termin nicht als Veranstaltung.
 */
function ekg_termine_schema( WP_Post $post ): ?array {
	$m = static fn( string $key ) => get_post_meta( $post->ID, $key, true );

	// Bei Serien zählt der angezeigte, sonst der nächste Einzeltermin.
	$anzeige = ekg_termin_einzeln( $post->ID );
	$start   = ekg_termine_iso( $anzeige['beginn'] ?? (string) $m( 'ekg_beginn' ) );
	if ( '' === $start || '' === $m( 'ekg_ort' ) || '' === $m( 'ekg_stadt' ) ) {
		return null;
	}

	$data = array(
		'@context'            => 'https://schema.org',
		'@type'               => 'Event',
		'name'                => wp_strip_all_tags( get_the_title( $post ) ),
		'startDate'           => $start,
		'eventStatus'         => $m( 'ekg_abgesagt' ) ? 'https://schema.org/EventCancelled' : 'https://schema.org/EventScheduled',
		'eventAttendanceMode' => 'https://schema.org/OfflineEventAttendanceMode',
		'location'            => array(
			'@type'   => 'Place',
			'name'    => $m( 'ekg_ort' ),
			'address' => array_filter(
				array(
					'@type'           => 'PostalAddress',
					'streetAddress'   => $m( 'ekg_strasse' ),
					'postalCode'      => $m( 'ekg_plz' ),
					'addressLocality' => $m( 'ekg_stadt' ),
					'addressCountry'  => 'DE',
				)
			),
		),
		'organizer'           => array(
			'@type' => 'Organization',
			'name'  => get_bloginfo( 'name' ),
			'url'   => home_url( '/' ),
		),
		'url'                 => get_permalink( $post ),
	);

	$end = ekg_termine_iso( $anzeige['ende'] ?? (string) $m( 'ekg_ende' ) );
	if ( $end ) {
		$data['endDate'] = $end;
	}

	$beschreibung = has_excerpt( $post ) ? get_the_excerpt( $post ) : wp_trim_words( wp_strip_all_tags( strip_shortcodes( $post->post_content ) ), 40, ' …' );
	if ( $beschreibung ) {
		$data['description'] = $beschreibung;
	}

	$bild_id = get_post_thumbnail_id( $post );
	if ( $bild_id ) {
		// Google empfiehlt mehrere Seitenverhältnisse. Gibt es Zuschnitte aus „EKG Social“, nehmen wir sie mit.
		$bilder = array( wp_get_attachment_image_url( $bild_id, 'full' ) );
		if ( class_exists( 'EKG_Social_Images' ) ) {
			foreach ( array( 'ig_quadrat', 'google', 'facebook' ) as $format ) {
				$c = EKG_Social_Images::crop( $bild_id, $format );
				if ( ! is_wp_error( $c ) ) {
					$bilder[] = $c['url'];
				}
			}
		}
		$data['image'] = array_values( array_filter( $bilder ) );
	}

	$eintritt = trim( (string) $m( 'ekg_eintritt' ) );
	if ( '' !== $eintritt ) {
		$frei           = in_array( mb_strtolower( $eintritt ), array( 'frei', 'kostenlos', '0', 'eintritt frei' ), true );
		$data['offers'] = array(
			'@type'         => 'Offer',
			'price'         => $frei ? '0' : str_replace( ',', '.', preg_replace( '/[^\d,\.]/', '', $eintritt ) ),
			'priceCurrency' => 'EUR',
			'availability'  => 'https://schema.org/InStock',
			'url'           => get_permalink( $post ),
		);
	}

	return apply_filters( 'ekg_termine_schema', $data, $post );
}

add_action( 'wp_head', static function () {
	if ( ! is_singular( 'veranstaltung' ) ) {
		return;
	}
	$data = ekg_termine_schema( get_queried_object() );
	if ( $data ) {
		echo "\n<script type=\"application/ld+json\">" . wp_json_encode( $data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG ) . "</script>\n";
	}
} );
