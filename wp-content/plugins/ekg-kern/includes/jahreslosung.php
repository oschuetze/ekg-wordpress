<?php
/**
 * Jahreslosung: ein Eintrag pro Jahr. Welcher gilt, entscheidet das Datum bei der Anzeige.
 * Titel = Losungstext, Inhalt = „Gedanken“ (optional), Beitragsbild = Motiv.
 */
defined( 'ABSPATH' ) || exit;

function ekg_jahreslosung_registrieren(): void {
	register_post_type(
		'jahreslosung',
		array(
			'labels'       => array(
				'name'          => 'Jahreslosungen',
				'singular_name' => 'Jahreslosung',
				'add_new'       => 'Neue Jahreslosung',
				'add_new_item'  => 'Neue Jahreslosung anlegen',
				'edit_item'     => 'Jahreslosung bearbeiten',
				'all_items'     => 'Alle Jahreslosungen',
				'not_found'     => 'Keine Jahreslosung gefunden',
			),
			'public'       => true,
			'has_archive'  => 'jahreslosung',
			'rewrite'      => array( 'slug' => 'jahreslosung', 'with_front' => false ),
			'menu_icon'    => 'dashicons-book',
			'show_in_rest' => true,
			'supports'     => array( 'title', 'editor', 'thumbnail', 'custom-fields', 'revisions' ),
		)
	);
	register_post_meta( 'jahreslosung', 'ekg_jahr', array(
		'type' => 'integer', 'single' => true, 'default' => 0, 'show_in_rest' => true, 'sanitize_callback' => 'absint',
		'auth_callback' => static fn( $e, $k, $id ) => current_user_can( 'edit_post', $id ),
	) );
	register_post_meta( 'jahreslosung', 'ekg_stelle', array(
		'type' => 'string', 'single' => true, 'default' => '', 'show_in_rest' => true, 'sanitize_callback' => 'sanitize_text_field',
		'auth_callback' => static fn( $e, $k, $id ) => current_user_can( 'edit_post', $id ),
	) );
}
add_action( 'init', 'ekg_jahreslosung_registrieren', 9 );

/** Losung des laufenden Jahres. Fehlt sie, gilt die jüngste vergangene, nie eine künftige. */
function ekg_jahreslosung_aktuell(): ?WP_Post {
	$treffer = get_posts( array(
		'post_type'   => 'jahreslosung',
		'numberposts' => 1,
		'meta_key'    => 'ekg_jahr',
		'orderby'     => 'meta_value_num',
		'order'       => 'DESC',
		'meta_query'  => array( array( 'key' => 'ekg_jahr', 'value' => (int) substr( ekg_heute(), 0, 4 ), 'compare' => '<=', 'type' => 'NUMERIC' ) ),
	) );
	return $treffer[0] ?? null;
}

/** Das Archiv zeigt nur Jahre bis heute, neueste zuerst. Künftige Einträge bleiben vor dem 1. Januar verborgen. */
add_action( 'pre_get_posts', static function ( WP_Query $q ): void {
	if ( is_admin() || ! $q->is_main_query() || ! $q->is_post_type_archive( 'jahreslosung' ) ) {
		return;
	}
	$q->set( 'meta_key', 'ekg_jahr' );
	$q->set( 'orderby', 'meta_value_num' );
	$q->set( 'order', 'DESC' );
	$q->set( 'posts_per_page', 50 );
	$q->set( 'meta_query', array( array( 'key' => 'ekg_jahr', 'value' => (int) substr( ekg_heute(), 0, 4 ), 'compare' => '<=', 'type' => 'NUMERIC' ) ) );
} );

function ekg_jahreslosung_html( WP_Post $p, bool $mit_link, string $ebene = 'h2' ): string {
	$bild   = get_post_thumbnail_id( $p );
	$jahr   = (int) get_post_meta( $p->ID, 'ekg_jahr', true );
	$stelle = (string) get_post_meta( $p->ID, 'ekg_stelle', true );
	$mehr   = $mit_link && trim( wp_strip_all_tags( $p->post_content ) );
	return '<article class="losung">'
		. ( $bild ? '<figure>' . wp_get_attachment_image( $bild, 'large' ) . ekg_bildnachweis_html( $bild ) . '</figure>' : '' )
		. '<div class="losung-text"><' . $ebene . '>Jahreslosung ' . $jahr . '</' . $ebene . '><blockquote><p>' . esc_html( get_the_title( $p ) ) . '</p>'
		. ( $stelle ? '<cite>' . esc_html( $stelle ) . '</cite>' : '' ) . '</blockquote>'
		. ( $mehr ? '<p><a href="' . esc_url( get_permalink( $p ) ) . '">Gedanken zur Jahreslosung ' . $jahr . '</a></p>' : '' ) . '</div></article>';
}

add_action( 'init', static function (): void {
	ekg_block( 'jahreslosung', 'Jahreslosung', 'Die Losung des laufenden Jahres mit Bild.', 'book', array(),
		static function ( array $a, string $inhalt, $block ): string {
			$p = 'jahreslosung' === get_post_type( ekg_block_inhalt( $block ) ) ? get_post( ekg_block_inhalt( $block ) ) : ekg_jahreslosung_aktuell();
			if ( ! $p ) {
				return ekg_leerhinweis( 'Für dieses Jahr ist noch keine Jahreslosung angelegt.' );
			}
			return '<div ' . get_block_wrapper_attributes() . '>' . ekg_jahreslosung_html( $p, ! is_singular( 'jahreslosung' ) ) . '</div>';
		}
	);
} );
