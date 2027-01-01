<?php
/** Ausgaben: ein eigener, nicht öffentlicher Inhaltstyp mit wenigen Blöcken. Der Titel ist der Betreff. */
defined( 'ABSPATH' ) || exit;

const EKG_NL_LISTE   = '_ekg_nl_liste';
const EKG_NL_VERSAND = '_ekg_nl_versand';

add_action( 'init', static function (): void {
	register_post_type( 'ekg_ausgabe', array(
		'labels'          => array( 'name' => 'Newsletter-Ausgaben', 'singular_name' => 'Newsletter-Ausgabe', 'edit_item' => 'Ausgabe bearbeiten', 'search_items' => 'Ausgaben suchen', 'not_found' => 'Keine Ausgaben gefunden.', 'not_found_in_trash' => 'Der Papierkorb ist leer.' ),
		'public'          => false,
		'show_ui'         => true,
		'show_in_menu'    => false,
		'show_in_rest'    => true,
		'supports'        => array( 'title', 'editor', 'revisions' ),
		'capability_type' => array( 'ekg_ausgabe', 'ekg_ausgaben' ),
		'capabilities'    => array( 'create_posts' => 'do_not_allow' ),   // Neue Ausgaben entstehen über die Übersicht, dort steht die Liste fest.
		'map_meta_cap'    => true,
	) );
} );

function ekg_nl_liste_von( int $ausgabe ): string {
	return (string) get_post_meta( $ausgabe, EKG_NL_LISTE, true );
}

/** Betreff als reiner Text. WordPress speichert „&“ im Titel je nach Rechten als „&amp;“. */
function ekg_nl_betreff( WP_Post $post ): string {
	return trim( html_entity_decode( $post->post_title, ENT_QUOTES | ENT_HTML5, 'UTF-8' ) );
}

/** Stand des Versands. „stand“: leer (Entwurf), geplant, laeuft oder fertig. */
function ekg_nl_stand( int $ausgabe ): array {
	return (array) ( get_post_meta( $ausgabe, EKG_NL_VERSAND, true ) ?: array() ) + array( 'stand' => '', 'zeit' => 0, 'ende' => 0, 'gesendet' => 0, 'fehler' => 0, 'problem' => '', 'betreff' => '', 'html' => '' );
}

/** Ausgaben sind immer „privat“: Der Editor zeigt dann „Speichern“ statt „Veröffentlichen“, und nichts davon erscheint auf der Website. */
add_filter( 'wp_insert_post_data', static function ( array $daten ): array {
	if ( 'ekg_ausgabe' === $daten['post_type'] && ! in_array( $daten['post_status'], array( 'trash', 'auto-draft' ), true ) ) {
		$daten['post_status'] = 'private';
	}
	return $daten;
} );

/** Legt eine Ausgabe an, auf Wunsch mit dem Inhalt einer früheren oder mit eigenen Angaben, siehe uebernehmen.php. */
function ekg_nl_ausgabe_anlegen( string $liste, int $vorlage = 0, array $eigen = array() ): int {
	$alt = $vorlage ? get_post( $vorlage ) : null;
	return (int) wp_insert_post( wp_slash( array_replace_recursive( array(
		'post_type'    => 'ekg_ausgabe',
		'post_status'  => 'private',
		'post_title'   => $alt ? $alt->post_title . ' (Kopie)' : ( ekg_nl_listen()[ $liste ]['name'] ?? '' ) . ', ' . wp_date( 'F Y' ),
		'post_content' => $alt->post_content ?? '',
		'post_author'  => get_current_user_id(),
		'meta_input'   => array( EKG_NL_LISTE => $liste ),
	), $eigen ) ) );
}

/** Nur Blöcke, die auch in Mailprogrammen funktionieren. */
function ekg_nl_bloecke(): array {
	return array( 'core/paragraph', 'core/heading', 'core/list', 'core/list-item', 'core/quote', 'core/image', 'core/buttons', 'core/button', 'core/separator' );
}
add_filter( 'ekg_bloecke', static fn( array $b, string $typ ): array => 'ekg_ausgabe' === $typ ? ekg_nl_bloecke() : $b, 10, 2 );

add_filter( 'enter_title_here', static fn( string $t, WP_Post $p ): string => 'ekg_ausgabe' === $p->post_type ? 'Betreff der Mail' : $t, 10, 2 );

/** In der WordPress-Liste (sie dient nur als Papierkorb) stehen nur Ausgaben der eigenen Listen. */
add_action( 'pre_get_posts', static function ( WP_Query $q ): void {
	if ( is_admin() && $q->is_main_query() && 'ekg_ausgabe' === $q->get( 'post_type' ) ) {
		$meine = array_filter( array_map( 'strval', array_keys( ekg_nl_listen() ) ), 'ekg_nl_darf' );
		$q->set( 'meta_query', array( array( 'key' => EKG_NL_LISTE, 'value' => $meine ?: array( '' ), 'compare' => 'IN' ) ) );
	}
} );

add_action( 'before_delete_post', static function ( int $id ): void {
	if ( 'ekg_ausgabe' === get_post_type( $id ) ) {
		$GLOBALS['wpdb']->delete( ekg_nl_tabelle( 'post' ), array( 'ausgabe' => $id ) );
		wp_clear_scheduled_hook( 'ekg_newsletter_weiter', array( $id ) );
	}
} );
/** Im Papierkorb gilt ein geplanter Versand nicht mehr. */
add_action( 'wp_trash_post', static function ( int $id ): void {
	if ( 'ekg_ausgabe' === get_post_type( $id ) && 'geplant' === ekg_nl_stand( $id )['stand'] ) {
		ekg_nl_planung_aufheben( $id );
	}
} );
