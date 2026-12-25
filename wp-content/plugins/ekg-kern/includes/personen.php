<?php
/**
 * Personen: Pfarramt, Gemeindebüro, Kirchengemeinderat, Kita-Teams.
 * Listen entstehen aus der Funktion. Foto und Kontaktdaten erscheinen nur mit festgehaltener Einwilligung.
 */
defined( 'ABSPATH' ) || exit;

function ekg_person_felder(): array {
	return array(
		'ekg_aufgabe'           => array( 'string', '' ),   // z. B. „Vorsitz“
		'ekg_telefon'           => array( 'string', '' ),
		'ekg_mail'              => array( 'string', '' ),
		'ekg_telefon_zeigen'    => array( 'boolean', false ),
		'ekg_mail_zeigen'       => array( 'boolean', false ),
		'ekg_einwilligung'      => array( 'boolean', false ),
		'ekg_einwilligung_am'   => array( 'string', '' ),
		'ekg_kontakt_empfaenger' => array( 'string', 'gemeindebuero' ),
	);
}

function ekg_personen_registrieren(): void {
	register_post_type(
		'person',
		array(
			'labels'       => array(
				'name'          => 'Personen',
				'singular_name' => 'Person',
				'add_new'       => 'Neue Person',
				'add_new_item'  => 'Neue Person anlegen',
				'edit_item'     => 'Person bearbeiten',
				'all_items'     => 'Alle Personen',
				'search_items'  => 'Personen durchsuchen',
				'not_found'     => 'Keine Personen gefunden',
			),
			'public'       => true,
			'has_archive'  => false,
			'rewrite'      => array( 'slug' => 'person', 'with_front' => false ),
			'menu_icon'    => 'dashicons-groups',
			'show_in_rest' => true,
			'map_meta_cap' => true,
			'supports'     => array( 'title', 'editor', 'excerpt', 'thumbnail', 'page-attributes', 'custom-fields', 'revisions' ),
		)
	);
	register_taxonomy(
		'funktion',
		'person',
		array(
			'labels'            => array(
				'name'          => 'Funktionen',
				'singular_name' => 'Funktion',
				'add_new_item'  => 'Neue Funktion',
				'all_items'     => 'Alle Funktionen',
			),
			'public'            => true,
			'publicly_queryable' => false,
			'hierarchical'      => true,
			'show_in_rest'      => true,
			'show_admin_column' => true,
			'rewrite'           => false,
		)
	);
	foreach ( ekg_person_felder() as $feld => [ $typ, $vorgabe ] ) {
		// Telefon und Mail sind nur für Bearbeitende über die Schnittstelle lesbar, siehe Filter unten.
		register_post_meta( 'person', $feld, array(
			'type'              => $typ,
			'single'            => true,
			'default'           => $vorgabe,
			'show_in_rest'      => true,
			'sanitize_callback' => 'boolean' === $typ ? 'rest_sanitize_boolean' : ( 'ekg_mail' === $feld ? 'sanitize_email' : 'sanitize_text_field' ),
			'auth_callback'     => static fn( $erlaubt, $schluessel, $post_id ) => current_user_can( 'edit_post', $post_id ),
		) );
	}
}
add_action( 'init', 'ekg_personen_registrieren', 9 );

/** Interne Angaben und nicht freigegebene Kontaktdaten gehören nicht in die öffentliche Schnittstelle. */
add_filter( 'rest_prepare_person', static function ( WP_REST_Response $antwort, WP_Post $post ): WP_REST_Response {
	if ( current_user_can( 'edit_post', $post->ID ) ) {
		return $antwort;
	}
	$daten = $antwort->get_data();
	unset( $daten['meta'] );
	if ( ! get_post_meta( $post->ID, 'ekg_einwilligung', true ) ) {
		unset( $daten['featured_media'] );
		$antwort->remove_link( 'https://api.w.org/featuredmedia' );
	}
	$antwort->set_data( $daten );
	return $antwort;
}, 10, 2 );

function ekg_person_kontakt_html( int $id ): string {
	$m     = static fn( string $f ) => get_post_meta( $id, $f, true );
	$teile = array();
	if ( $m( 'ekg_einwilligung' ) ) {
		if ( $m( 'ekg_telefon_zeigen' ) && $m( 'ekg_telefon' ) ) {
			$teile[] = ekg_telefon_link( $m( 'ekg_telefon' ) );
		}
		if ( $m( 'ekg_mail_zeigen' ) && $m( 'ekg_mail' ) ) {
			$teile[] = ekg_mail_link( $m( 'ekg_mail' ) );
		}
	}
	if ( ! $teile ) {
		$teile[] = '<a class="btn klein" href="' . esc_url( ekg_kontakt_url( (string) $m( 'ekg_kontakt_empfaenger' ), get_the_title( $id ) ) ) . '">Nachricht schreiben<span class="sr-only"> an ' . esc_html( get_the_title( $id ) ) . '</span></a>';
	}
	return '<p class="person-kontakt">' . implode( '<br>', $teile ) . '</p>';
}

function ekg_person_foto( int $id, string $groesse = 'medium' ): string {
	$bild = get_post_meta( $id, 'ekg_einwilligung', true ) ? get_post_thumbnail_id( $id ) : 0;
	if ( ! $bild ) {
		return '<div class="person-foto leer" aria-hidden="true"></div>';
	}
	return '<figure class="person-foto">' . wp_get_attachment_image( $bild, $groesse, false, array( 'alt' => 'Porträt von ' . get_the_title( $id ) ) ) . ekg_bildnachweis_html( $bild ) . '</figure>';
}

function ekg_person_karte( WP_Post $p, string $ebene = 'h3' ): string {
	$aufgabe = (string) get_post_meta( $p->ID, 'ekg_aufgabe', true );
	$name    = esc_html( get_the_title( $p ) );
	if ( trim( wp_strip_all_tags( $p->post_content ) ) ) {
		$name = '<a href="' . esc_url( get_permalink( $p ) ) . '">' . $name . '</a>';
	}
	return '<li class="person">' . ekg_person_foto( $p->ID ) . '<div><' . $ebene . '>' . $name . '</' . $ebene . '>'
		. ( $aufgabe ? '<p class="aufgabe">' . esc_html( $aufgabe ) . '</p>' : '' )
		. ( has_excerpt( $p ) ? '<p>' . esc_html( get_the_excerpt( $p ) ) . '</p>' : '' )
		. ekg_person_kontakt_html( $p->ID ) . '</div></li>';
}

function ekg_personen_liste( string $funktion, string $bereich ): array {
	$filter = array( array( 'taxonomy' => 'bereich', 'field' => 'slug', 'terms' => $bereich ) );
	if ( $funktion ) {
		$filter[] = array( 'taxonomy' => 'funktion', 'field' => 'slug', 'terms' => $funktion );
	}
	return get_posts( array(
		'post_type'   => 'person',
		'numberposts' => 100,
		'orderby'     => array( 'menu_order' => 'ASC', 'title' => 'ASC' ),
		'tax_query'   => $filter,
	) );
}

add_action( 'init', static function (): void {
	ekg_block( 'personen', 'Personenliste', 'Alle Personen mit einer bestimmten Funktion, zum Beispiel Kirchengemeinderat.', 'groups',
		array(
			'funktion'   => array( 'type' => 'string', 'label' => 'Funktion (Kürzel, leer = nach Funktion gruppiert)', 'default' => '' ),
			'bereich'    => ekg_bereich_attribut_schema(),
		),
		static function ( array $a, string $inhalt, $block ): string {
			$bereich = ekg_bereich_attribut( $a, $block );
			$gruppen = $a['funktion'] ? array_filter( array( get_term_by( 'slug', sanitize_title( $a['funktion'] ), 'funktion' ) ) )
				: get_terms( array( 'taxonomy' => 'funktion', 'hide_empty' => true, 'orderby' => 'term_order' ) );
			$html    = '';
			foreach ( $gruppen as $gruppe ) {
				$personen = ekg_personen_liste( $gruppe->slug, $bereich );
				if ( ! $personen ) {
					continue;
				}
				$html .= $a['funktion'] ? '' : '<h2>' . esc_html( $gruppe->name ) . '</h2>';
				$html .= '<ul class="personen">' . implode( '', array_map( static fn( $p ) => ekg_person_karte( $p ), $personen ) ) . '</ul>';
			}
			$html = $html ?: ekg_leerhinweis( 'Noch keine Personen mit dieser Funktion.' );
			return $html ? '<div ' . get_block_wrapper_attributes() . '>' . $html . '</div>' : '';
		}
	);
	ekg_block( 'person-kopf', 'Person: Foto und Kontakt', 'Foto, Aufgabe und Kontakt auf der Seite einer Person.', 'id', array(),
		static function ( array $a, string $inhalt, $block ): string {
			$id = ekg_block_inhalt( $block );
			if ( 'person' !== get_post_type( $id ) ) {
				return '';
			}
			$aufgabe = (string) get_post_meta( $id, 'ekg_aufgabe', true );
			return '<div ' . get_block_wrapper_attributes( array( 'class' => 'person' ) ) . '>' . ekg_person_foto( $id, 'large' )
				. '<div>' . ( $aufgabe ? '<p class="aufgabe">' . esc_html( $aufgabe ) . '</p>' : '' ) . ekg_person_kontakt_html( $id ) . '</div></div>';
		}, 'vorlage'
	);
} );
