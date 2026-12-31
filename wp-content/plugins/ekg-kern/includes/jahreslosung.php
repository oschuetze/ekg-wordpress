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

/* ---------- Verwaltung ---------- */

/** Spalte „Jahr“ in der Übersicht, rechts vom Titel und sortierbar. */
add_filter( 'manage_jahreslosung_posts_columns', static fn( array $s ): array => array_slice( $s, 0, 2, true ) + array( 'ekg_jahr' => 'Jahr' ) + $s );
add_action( 'manage_jahreslosung_posts_custom_column', static function ( string $spalte, int $id ): void {
	if ( 'ekg_jahr' === $spalte ) {
		echo esc_html( (int) get_post_meta( $id, 'ekg_jahr', true ) ?: '–' );
	}
}, 10, 2 );
add_filter( 'manage_edit-jahreslosung_sortable_columns', static fn( array $s ): array => $s + array( 'ekg_jahr' => array( 'ekg_jahr', true ) ) );   // erster Klick: neueste zuerst
add_action( 'pre_get_posts', static function ( WP_Query $q ): void {
	if ( ! is_admin() || ! $q->is_main_query() || 'jahreslosung' !== $q->get( 'post_type' ) || 'ekg_jahr' !== $q->get( 'orderby' ) ) {
		return;
	}
	// Einträge ohne Jahr bleiben in der Liste.
	$q->set( 'meta_query', array(
		'relation' => 'OR',
		'jahr'     => array( 'key' => 'ekg_jahr', 'compare' => 'EXISTS', 'type' => 'NUMERIC' ),
		'ohne'     => array( 'key' => 'ekg_jahr', 'compare' => 'NOT EXISTS' ),
	) );
	$q->set( 'orderby', 'jahr' );
} );

/** Nummer eines Eintrags für dieses Jahr mit einem der Status, sonst 0. */
function ekg_jahreslosung_eintrag( int $jahr, array $status ): int {
	return (int) ( get_posts( array(
		'post_type'   => 'jahreslosung',
		'post_status' => $status,
		'numberposts' => 1,
		'fields'      => 'ids',
		'meta_key'    => 'ekg_jahr',
		'meta_value'  => (string) $jahr,
	) )[0] ?? 0 );
}

/** Jahr, für das eine Jahreslosung fehlt, sonst 0. Ab Dezember zählt das kommende Jahr, davor das laufende. Auch ein Entwurf gilt als angelegt. */
function ekg_jahreslosung_fehlt(): int {
	$jahr = (int) substr( ekg_heute(), 0, 4 ) + ( '12' === substr( ekg_heute(), 5, 2 ) ? 1 : 0 );
	return ekg_jahreslosung_eintrag( $jahr, array( 'publish', 'future', 'draft', 'pending', 'private' ) ) ? 0 : $jahr;
}

/** Roter Knopf im Schnellzugriff, nur für Zuständige der Kirchengemeinde. @return array<string, string> Beschriftung => Adresse */
function ekg_jahreslosung_knopf(): array {
	$objekt = get_post_type_object( 'jahreslosung' );
	if ( ! $objekt || ! current_user_can( $objekt->cap->create_posts ) || ! in_array( EKG_HAUPTBEREICH, ekg_bereiche_der_person( get_current_user_id() ), true ) ) {
		return array();
	}
	$jahr = ekg_jahreslosung_fehlt();
	return $jahr ? array( 'Neue Jahreslosung ' . $jahr => admin_url( 'post-new.php?post_type=jahreslosung&jahr=' . $jahr ) ) : array();
}

/** Der Knopf gibt das Jahr mit, damit es im Editor schon eingetragen ist. */
add_action( 'wp_after_insert_post', static function ( int $id, WP_Post $post ): void {
	$jahr = is_string( $_GET['jahr'] ?? null ) ? absint( $_GET['jahr'] ) : 0;
	if ( $jahr && 'jahreslosung' === $post->post_type && 'auto-draft' === $post->post_status && is_admin() && 'post-new.php' === ( $GLOBALS['pagenow'] ?? '' ) ) {
		update_post_meta( $id, 'ekg_jahr', $jahr );
	}
}, 10, 2 );

/**
 * Erinnerung an alle Administratoren, wenn die Jahreslosung am 30. Dezember fehlt oder noch nicht freigegeben ist.
 * Einmal im Jahr. Der 31. zählt mit, falls der Cronjob am 30. nicht lief oder der Mailserver nicht erreichbar war.
 */
add_action( 'ekg_herzschlag', static function (): void {
	$jahr = (int) substr( ekg_heute(), 0, 4 ) + 1;
	if ( substr( ekg_heute(), 5 ) < '12-30' || $jahr === (int) get_option( 'ekg_jahreslosung_erinnert' ) || ekg_jahreslosung_eintrag( $jahr, array( 'publish', 'future' ) ) ) {
		return;
	}
	$id   = ekg_jahreslosung_eintrag( $jahr, array( 'pending', 'draft', 'private' ) );
	$text = $id
		? sprintf( "die Jahreslosung %d ist angelegt, aber noch nicht freigegeben.\n\nPrüfen und veröffentlichen:\n%s", $jahr, admin_url( 'post.php?post=' . $id . '&action=edit' ) )
		: sprintf( "für %d ist noch keine Jahreslosung angelegt.\n\nJahreslosung anlegen:\n%s", $jahr, admin_url( 'post-new.php?post_type=jahreslosung&jahr=' . $jahr ) );
	$text = "Guten Tag,\n\n" . $text . "\n\nOhne sie zeigt die Website ab dem 1. Januar weiter die bisherige Jahreslosung.";
	$ok   = false;
	foreach ( ekg_admin_mails() as $adresse ) {
		$ok = wp_mail( $adresse, 'Erinnerung: Jahreslosung ' . $jahr . ( $id ? ' freigeben' : ' fehlt' ), $text ) || $ok;
	}
	if ( $ok ) {
		update_option( 'ekg_jahreslosung_erinnert', $jahr, false );
	}
} );
