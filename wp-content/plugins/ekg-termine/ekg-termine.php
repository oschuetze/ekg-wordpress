<?php
/**
 * Plugin Name:       EKG Termine
 * Description:       Termine mit Serien, Räumen, Kalender, Kalender-Abo und Gottesdienstangaben. Gibt schema.org-Event-Daten aus, damit Termine in der Google-Suche als Veranstaltung erscheinen können.
 * Version:           0.16.0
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
require_once __DIR__ . '/includes/bibeltext.php';
require_once __DIR__ . '/includes/anzeige.php';
require_once __DIR__ . '/includes/raumadressen.php';
require_once __DIR__ . '/includes/gottesdiensttexte.php';
require_once __DIR__ . '/includes/ical.php';
require_once __DIR__ . '/includes/raumpruefung.php';
require_once __DIR__ . '/includes/dashboard.php';

const EKG_TERMINE_VERSION = '0.16.0';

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
		'ekg_bibeltext'       => array( 'string', '' ),       // eingefügt aus der Lutherbibel 2017, leer = Lutherbibel 1912
		'ekg_prediger'        => array( 'string', '' ),
		'ekg_prediger_zeigen' => array( 'boolean', true ),   // gilt für Predigt und Orgel
		'ekg_orgel'           => array( 'boolean', false ),
		'ekg_orgel_name'      => array( 'string', '' ),       // erscheint nur zusammen mit ekg_orgel
		'ekg_musikteam'       => array( 'boolean', false ),
		'ekg_musik'           => array( 'string', '' ),       // weitere Musik, mit Komma getrennt: Kirchenchor, Violine
		'ekg_abendmahl'       => array( 'boolean', false ),
		'ekg_taufe'           => array( 'boolean', false ),
		'ekg_kinderkirche'    => array( 'boolean', false ),   // läuft parallel zum Gottesdienst
		'ekg_kirchencafe'     => array( 'boolean', false ),   // im Anschluss
		'ekg_ankommen'        => array( 'boolean', false ),   // vor Beginn, Minuten unter Gemeinde > Gottesdienst-Texte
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
					'ekg_bibeltext' === $key => 'sanitize_textarea_field',
					default              => 'sanitize_text_field',
				},
				'auth_callback'     => static fn( $allowed, $meta_key, $post_id ) => current_user_can( 'edit_post', $post_id ),
			)
		);
	}
}
add_action( 'init', 'ekg_termine_register', 9 );

/** Namen und lesbare Werte der Felder für die Prüfseite von EKG Kern. */
add_filter( 'ekg_feldnamen', static function ( array $f, callable $ja ): array {
	$zeit = static fn( string $w ): string => $w ? ekg_datum_text( $w, 'l, j. F Y' ) . ( str_contains( $w, 'T' ) ? ', ' . ekg_uhr( substr( $w, 11, 5 ) ) . ' Uhr' : '' ) : '';
	$tage = static fn( string $w ): string => implode( ', ', array_map( 'ekg_datum_text', array_filter( explode( ',', $w ) ) ) );
	return $f + array(
		'ekg_beginn'          => array( 'Beginn', $zeit ),
		'ekg_ende'            => array( 'Ende', $zeit ),
		'ekg_ort'             => array( 'Ort', null ),
		'ekg_strasse'         => array( 'Straße und Hausnummer', null ),
		'ekg_plz'             => array( 'PLZ', null ),
		'ekg_stadt'           => array( 'Ort (Stadt)', null ),
		'ekg_eintritt'        => array( 'Eintritt', null ),
		'ekg_abgesagt'        => array( 'Abgesagt', $ja ),
		'ekg_ganztags'        => array( 'Ganztägig', $ja ),
		'ekg_besonders'       => array( 'Besondere Veranstaltung', $ja ),
		'ekg_ausgeblendet'    => array( 'Auf der Website verbergen', $ja ),
		'ekg_serie'           => array( 'Wiederholung', static fn( string $w ): string => $w ? ekg_serie_text( $w, ekg_heute() ) : 'nicht' ),
		'ekg_serie_ausfall'   => array( 'Fällt aus am', $tage ),
		'ekg_serie_zusatz'    => array( 'Zusätzlich am', $tage ),
		'ekg_bibelstelle'     => array( 'Bibelstelle', null ),
		'ekg_bibeltext'       => array( 'Bibeltext', null ),
		'ekg_prediger'        => array( 'Predigt', null ),
		'ekg_prediger_zeigen' => array( 'Namen auf der Website zeigen', $ja ),
		'ekg_orgel'           => array( 'Mit Orgel', $ja ),
		'ekg_orgel_name'      => array( 'Name an der Orgel', null ),
		'ekg_musikteam'       => array( 'Mit Musikteam', $ja ),
		'ekg_musik'           => array( 'Weitere Musik', null ),
		'ekg_abendmahl'       => array( 'Abendmahl', $ja ),
		'ekg_taufe'           => array( 'Taufe', $ja ),
		'ekg_kinderkirche'    => array( 'Kinderkirche parallel', $ja ),
		'ekg_ankommen'        => array( 'Ankommen vor Beginn', $ja ),
		'ekg_kirchencafe'     => array( 'Kirchencafé im Anschluss', $ja ),
	);
}, 10, 2 );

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
	$adressen = array();
	foreach ( (array) get_terms( array( 'taxonomy' => 'raum', 'hide_empty' => false, 'fields' => 'ids' ) ) as $raum ) {
		$adresse                  = ekg_raum_adresse( (int) $raum );
		$adressen[ (int) $raum ] = $adresse ? ekg_adresse_text( $adresse ) : '';
	}
	wp_localize_script( 'ekg-termine-editor', 'ekgRaeume', array( 'adressen' => (object) $adressen, 'pflege' => ekg_raeume_darf() ? admin_url( 'admin.php?page=ekg-raeume' ) : '' ) );
} );

/** Wandelt den gespeicherten Ortszeit-Wert in ISO 8601 mit Zeitzone, z. B. 2026-12-24T16:30:00+01:00. */
function ekg_termine_iso( string $value ): string {
	if ( ! preg_match( '/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}$/', $value ) ) {
		return '';
	}
	return date_create_immutable( $value, wp_timezone() )->format( 'c' );
}

/**
 * schema.org/Event als JSON-LD. Wird nur ausgegeben, wenn der Beginn und eine Adresse (am Termin oder am Raum) vorhanden sind,
 * denn ohne diese Angaben wertet Google den Termin nicht als Veranstaltung.
 */
function ekg_termine_schema( WP_Post $post ): ?array {
	$m = static fn( string $key ) => get_post_meta( $post->ID, $key, true );

	// Bei Serien zählt der angezeigte, sonst der nächste Einzeltermin.
	$anzeige = ekg_termin_einzeln( $post->ID );
	$start   = ekg_termine_iso( $anzeige['beginn'] ?? (string) $m( 'ekg_beginn' ) );
	$wo      = ekg_termin_adresse( $post->ID );
	if ( '' === $start || '' === $wo['ort'] ) {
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
			'name'    => $wo['name'] ?: ( $wo['strasse'] ?: $wo['ort'] ),
			'address' => array_filter(
				array(
					'@type'           => 'PostalAddress',
					'streetAddress'   => $wo['strasse'],
					'postalCode'      => $wo['plz'],
					'addressLocality' => $wo['ort'],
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

/** Zusatz für den Seitentitel, denn viele Termine heißen gleich: „Gottesdienst, 27. Dezember 2026“. Eine Serie ohne gewählten Tag nennt ihren Rhythmus, ein Datum wäre bei Google bald veraltet. */
function ekg_termin_titelzusatz( int $id ): string {
	$t     = ekg_termin_einzeln( $id );
	$serie = ekg_serie_lesen( (string) get_post_meta( $id, 'ekg_serie', true ) );
	if ( ! $t ) {
		return '';
	}
	if ( $serie && ! ekg_termin_gewaehlt( $t ) ) {
		$serie['until'] = '';
		return ', ' . ekg_serie_text( ekg_serie_schreiben( $serie ), $t['beginn'] );
	}
	return ', ' . ekg_datum_text( $t['beginn'] );
}

/** Zeigt die Adresse mit ?datum=… genau diesen Einzeltermin? */
function ekg_termin_gewaehlt( array $t ): bool {
	$datum = ekg_datum( $_GET['datum'] ?? '' );
	return $datum && str_starts_with( $t['beginn'], $datum );
}

add_filter( 'document_title_parts', static function ( array $teile ): array {
	if ( is_singular( 'veranstaltung' ) && isset( $teile['title'] ) ) {
		$teile['title'] .= ekg_termin_titelzusatz( get_queried_object_id() );
	}
	return $teile;
} );

/** Kurzbeschreibung eines Termins: wann, wo und worum es geht. Bei einer Serie ohne gewählten Tag fehlt das Datum, siehe oben. */
add_filter( 'ekg_beschreibung', static function ( string $text ): string {
	if ( ! is_singular( 'veranstaltung' ) || post_password_required() ) {
		return $text;
	}
	$id = get_queried_object_id();
	$t  = ekg_termin_einzeln( $id );
	if ( ! $t ) {
		return $text;
	}
	$zeit  = ! get_post_meta( $id, 'ekg_serie', true ) || ekg_termin_gewaehlt( $t ) ? ekg_termin_zeit_lang( $t ) : '';
	$teile = array_filter( array( get_post_meta( $id, 'ekg_abgesagt', true ) ? 'Abgesagt' : '', $zeit, ekg_termin_ort( $id ) ) );
	return implode( ', ', $teile ) . ( $teile && $text ? '. ' : '' ) . $text;
} );

/** Wer einen einzelnen Tag einer Serie teilt, bekommt auch dessen Vorschau. */
add_filter( 'ekg_teilen', static function ( array $werte ): array {
	$t = is_singular( 'veranstaltung' ) ? ekg_termin_einzeln( get_queried_object_id() ) : null;
	if ( $t && get_post_meta( $t['id'], 'ekg_serie', true ) && ekg_termin_gewaehlt( $t ) ) {
		$werte['og:url'] = add_query_arg( 'datum', substr( $t['beginn'], 0, 10 ), $werte['og:url'] );
	}
	return $werte;
} );
