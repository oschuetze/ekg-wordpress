<?php
/** Terminart, Gottesdiensttyp und Raum. */
defined( 'ABSPATH' ) || exit;

add_filter( 'ekg_bereich_typen', static fn( array $t ): array => array_merge( $t, array( 'veranstaltung' ) ) );
add_filter( 'ekg_verknuepfbare_typen', static fn( array $t ): array => array_merge( $t, array( 'veranstaltung' ) ) );
add_filter( 'ekg_kopierbar', static fn( array $t ): array => array_merge( $t, array( 'veranstaltung' ) ) );

function ekg_termine_taxonomien(): void {
	$gemeinsam = array(
		'public'             => true,
		'publicly_queryable' => false,
		'query_var'          => false,
		'show_in_rest'       => true,
		'show_admin_column'  => true,
		'rewrite'            => false,
		'hierarchical'       => true,
	);
	register_taxonomy( 'terminart', 'veranstaltung', $gemeinsam + array( 'labels' => array( 'name' => 'Terminarten', 'singular_name' => 'Terminart', 'add_new_item' => 'Neue Terminart' ) ) );
	register_taxonomy( 'gottesdiensttyp', 'veranstaltung', $gemeinsam + array( 'labels' => array( 'name' => 'Gottesdienstformen', 'singular_name' => 'Gottesdienstform', 'add_new_item' => 'Neue Gottesdienstform' ) ) );
	register_taxonomy( 'raum', 'veranstaltung', $gemeinsam + array( 'labels' => array( 'name' => 'Räume', 'singular_name' => 'Raum', 'add_new_item' => 'Neuer Raum' ) ) );
	register_term_meta( 'raum', 'ekg_im_filter', array( 'type' => 'boolean', 'single' => true, 'default' => true, 'sanitize_callback' => 'rest_sanitize_boolean' ) );
}

/** Die sechs Terminarten. Jede hat ihre feste Farbe im Theme (Klasse „art-…“). Bei mehreren Arten bestimmt die erste in dieser Reihenfolge die Farbe. */
function ekg_terminarten(): array {
	return array(
		'gottesdienst'   => 'Gottesdienste',
		'konzert'        => 'Musik & Konzerte',
		'jugend'         => 'Jugend & Konfirmanden',
		'kinder-familie' => 'Kinder & Familien',
		'gruppe'         => 'Gruppen & Treffpunkte',
		'veranstaltung'  => 'Feste & Veranstaltungen',
	);
}

/** Kürzel und Name der Terminart, leer, wenn keine gewählt ist. */
function ekg_terminart( int $id ): array {
	$begriffe = get_the_terms( $id, 'terminart' );
	$namen    = is_array( $begriffe ) ? array_map( static fn( $n ) => html_entity_decode( $n, ENT_QUOTES, 'UTF-8' ), wp_list_pluck( $begriffe, 'name', 'slug' ) ) : array();
	foreach ( ekg_terminarten() as $slug => $x ) {
		if ( isset( $namen[ $slug ] ) ) {
			return array( $slug, $namen[ $slug ] );
		}
	}
	return $namen ? array( (string) array_key_first( $namen ), reset( $namen ) ) : array( '', '' );
}

/** Stellt die Arten aus Fassungen vor 0.6.0 um. „Aktion“ geht in „Feste & Veranstaltungen“ auf. Selbst geänderte Namen bleiben. */
function ekg_terminarten_umstellen(): void {
	foreach ( array( 'gottesdienst' => 'Gottesdienst', 'veranstaltung' => 'Veranstaltung', 'kinder-familie' => 'Kinder & Familie', 'konzert' => 'Konzert', 'gruppe' => 'Gruppe' ) as $slug => $alt ) {
		$t = get_term_by( 'slug', $slug, 'terminart' );
		if ( $t && html_entity_decode( $t->name, ENT_QUOTES, 'UTF-8' ) === $alt ) {
			wp_update_term( $t->term_id, 'terminart', array( 'name' => ekg_terminarten()[ $slug ], 'slug' => $slug ) );
		}
	}
	ekg_termine_begriffe_anlegen();
	$aktion = get_term_by( 'slug', 'aktion', 'terminart' );
	if ( $aktion ) {
		foreach ( (array) get_objects_in_term( $aktion->term_id, 'terminart' ) as $id ) {
			wp_set_object_terms( (int) $id, 'veranstaltung', 'terminart', true );
		}
		wp_delete_term( $aktion->term_id, 'terminart' );
	}
}

function ekg_termine_begriffe_anlegen(): void {
	$begriffe = array(
		'terminart'       => ekg_terminarten(),
		'gottesdiensttyp' => array( 'im-gruenen' => 'Gottesdienst im Grünen', 'jugend' => 'Jugendgottesdienst', 'kinderkirche' => 'Kinderkirche', 'oekumenisch' => 'Ökumenisch', 'senioren' => 'Senioren', 'taufe' => 'Taufe' ),
	);
	// Formen sind nur ein Vorschlag für den Anfang. Wer eigene hat oder welche gelöscht hat, bekommt sie nicht wieder.
	if ( (int) wp_count_terms( array( 'taxonomy' => 'gottesdiensttyp', 'hide_empty' => false ) ) ) {
		unset( $begriffe['gottesdiensttyp'] );
	}
	foreach ( $begriffe as $tax => $liste ) {
		foreach ( $liste as $slug => $name ) {
			if ( ! term_exists( $slug, $tax ) ) {
				wp_insert_term( $name, $tax, array( 'slug' => $slug ) );
			}
		}
	}
}

/** Schalter am Raum: Erscheint er als Filter im öffentlichen Kalender? */
add_action( 'raum_edit_form_fields', static function ( WP_Term $t ): void {
	wp_nonce_field( 'ekg_raum', 'ekg_raum_nonce' );
	printf( '<tr class="form-field"><th>Kalenderfilter</th><td><label><input type="checkbox" name="ekg_im_filter" value="1" %s> Im öffentlichen Kalender als Filter anbieten</label></td></tr>', checked( (bool) get_term_meta( $t->term_id, 'ekg_im_filter', true ), true, false ) );
} );
add_action( 'edited_raum', static function ( int $id ): void {
	if ( wp_verify_nonce( $_POST['ekg_raum_nonce'] ?? '', 'ekg_raum' ) ) {
		update_term_meta( $id, 'ekg_im_filter', ! empty( $_POST['ekg_im_filter'] ) );
	}
} );

/** Interne Felder und verborgene Namen gehören nicht in die öffentliche Schnittstelle. */
add_filter( 'rest_prepare_veranstaltung', static function ( WP_REST_Response $antwort, WP_Post $post ): WP_REST_Response {
	if ( ! current_user_can( 'edit_post', $post->ID ) ) {
		$daten = $antwort->get_data();
		if ( isset( $daten['meta'] ) ) {
			$sichtbar      = array( 'ekg_beginn', 'ekg_ende', 'ekg_ort', 'ekg_strasse', 'ekg_plz', 'ekg_stadt', 'ekg_eintritt', 'ekg_abgesagt', 'ekg_ganztags', 'ekg_serie' );
			$daten['meta'] = array_intersect_key( $daten['meta'], array_flip( $sichtbar ) );
			$antwort->set_data( $daten );
		}
	}
	return $antwort;
}, 10, 2 );

/** Abkürzung „Besondere Veranstaltungen“ im Fuß und die passende Liste in der Verwaltung. */
add_filter( 'ekg_abkuerzungen', static function ( array $gruppen ): array {
	if ( isset( $gruppen['Ansehen & ändern']['Termine'] ) ) {
		$gruppen['Ansehen & ändern']['Besondere Veranstaltungen'] = admin_url( 'edit.php?post_type=veranstaltung&ekg_besonders=1' );
	}
	return $gruppen;
} );
add_action( 'pre_get_posts', static function ( WP_Query $q ): void {
	if ( is_admin() && $q->is_main_query() && 'veranstaltung' === $q->get( 'post_type' ) && ! empty( $_GET['ekg_besonders'] ) ) {
		$q->set( 'meta_query', array_merge( (array) ( $q->get( 'meta_query' ) ?: array() ), array( array( 'key' => 'ekg_besonders', 'value' => '1' ) ) ) );
	}
} );
