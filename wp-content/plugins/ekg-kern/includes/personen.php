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
		'ekg_kontakt_empfaenger' => array( 'string', '' ),   // leer = passend zum Bereich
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
			// Wer freigibt, legt auch Gruppen an, zum Beispiel für das Team der eigenen Kita. Löschen bleibt der Administration.
			'capabilities'      => array( 'manage_terms' => 'publish_posts', 'edit_terms' => 'publish_posts', 'delete_terms' => 'manage_categories', 'assign_terms' => 'edit_posts' ),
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

/** Eine Funktion, die auch in fremden Bereichen verwendet wird, ändern beschränkte Rollen nicht. */
add_filter( 'map_meta_cap', static function ( array $rechte, string $recht, int $person, array $args ): array {
	if ( 'edit_term' !== $recht || 'funktion' !== ( get_term( (int) ( $args[0] ?? 0 ) )->taxonomy ?? '' ) || ! ekg_ist_beschraenkt( $person ) ) {
		return $rechte;
	}
	$fremde = get_posts( array( 'post_type' => 'person', 'post_status' => 'any', 'numberposts' => 1, 'fields' => 'ids', 'tax_query' => array(
		array( 'taxonomy' => 'funktion', 'terms' => (int) $args[0] ),
		array( 'taxonomy' => 'bereich', 'field' => 'slug', 'terms' => ekg_bereiche_der_person( $person ), 'operator' => 'NOT IN' ),
	) ) );
	return $fremde ? array( 'do_not_allow' ) : $rechte;
}, 10, 4 );

/** Funktionen in der Reihenfolge der Überschriften: nach der eingetragenen Zahl, sonst so, wie sie angelegt wurden. */
function ekg_funktionen(): array {
	$alle  = get_terms( array( 'taxonomy' => 'funktion', 'hide_empty' => true ) );
	$reihe = static function ( WP_Term $t ): array {
		$zahl = get_term_meta( $t->term_id, 'ekg_reihe', true );
		return array( '' === $zahl ? 1000 : (int) $zahl, $t->term_id );
	};
	$alle  = is_array( $alle ) ? $alle : array();
	usort( $alle, static fn( WP_Term $a, WP_Term $b ): int => $reihe( $a ) <=> $reihe( $b ) );
	return $alle;
}

const EKG_REIHE_HILFE = 'Kleine Zahlen stehen auf der Seite weiter oben. Ohne Zahl folgen die Gruppen danach in der Reihenfolge, in der sie angelegt wurden.';
add_action( 'funktion_add_form_fields', static function (): void {
	echo '<div class="form-field"><label for="ekg-reihe">Reihenfolge</label><input type="number" id="ekg-reihe" name="ekg_reihe" min="0" max="999" style="width:6rem"><p>' . esc_html( EKG_REIHE_HILFE ) . '</p></div>';
} );
add_action( 'funktion_edit_form_fields', static function ( WP_Term $t ): void {
	echo '<tr class="form-field"><th scope="row"><label for="ekg-reihe">Reihenfolge</label></th><td><input type="number" id="ekg-reihe" name="ekg_reihe" min="0" max="999" style="width:6rem" value="' . esc_attr( (string) get_term_meta( $t->term_id, 'ekg_reihe', true ) ) . '"><p class="description">' . esc_html( EKG_REIHE_HILFE ) . '</p></td></tr>';
} );
/** Läuft nur nach den Formularen von WordPress, die Nonce und Recht schon geprüft haben. */
$ekg_reihe_speichern = static function ( int $id ): void {
	if ( ! isset( $_POST['ekg_reihe'] ) || ! is_string( $_POST['ekg_reihe'] ) || ! current_user_can( 'edit_term', $id ) ) {
		return;
	}
	is_numeric( $_POST['ekg_reihe'] ) ? update_term_meta( $id, 'ekg_reihe', min( 999, absint( $_POST['ekg_reihe'] ) ) ) : delete_term_meta( $id, 'ekg_reihe' );
};
add_action( 'created_funktion', $ekg_reihe_speichern );
add_action( 'edited_funktion', $ekg_reihe_speichern );
add_filter( 'manage_edit-funktion_columns', static fn( array $s ): array => $s + array( 'ekg_reihe' => 'Reihenfolge' ) );
add_filter( 'manage_funktion_custom_column', static fn( $html, string $spalte, int $id ) => 'ekg_reihe' === $spalte ? esc_html( (string) get_term_meta( $id, 'ekg_reihe', true ) ?: '–' ) : $html, 10, 3 );

/** An wen der Knopf einer Person schreibt. In weiteren Bereichen immer an den Bereich selbst, nie an das Gemeindebüro. */
function ekg_person_empfaenger( int $id ): string {
	$wahl    = (string) get_post_meta( $id, 'ekg_kontakt_empfaenger', true );
	$bereich = ekg_bereiche_des_inhalts( $id )[0] ?? EKG_HAUPTBEREICH;
	return EKG_HAUPTBEREICH === $bereich ? ( $wahl ?: 'gemeindebuero' ) : ( in_array( $wahl, array( '', 'gemeindebuero' ), true ) ? $bereich : $wahl );
}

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

/** Freigegebene Kontaktdaten, sonst ein Knopf zum Formular. Ohne $knopf bleibt es dann leer. */
function ekg_person_kontakt_html( int $id, bool $knopf = true ): string {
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
	if ( ! $teile && ! $knopf ) {
		return '';
	}
	if ( ! $teile ) {
		$teile[] = '<a class="btn klein" href="' . esc_url( ekg_kontakt_url( ekg_person_empfaenger( $id ), get_the_title( $id ) ) ) . '">Nachricht schreiben<span class="sr-only"> an ' . esc_html( get_the_title( $id ) ) . '</span></a>';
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

function ekg_person_karte( WP_Post $p, string $ebene = 'h3', bool $knopf = true ): string {
	$aufgabe = (string) get_post_meta( $p->ID, 'ekg_aufgabe', true );
	$name    = esc_html( get_the_title( $p ) );
	if ( trim( wp_strip_all_tags( $p->post_content ) ) ) {
		$name = '<a href="' . esc_url( get_permalink( $p ) ) . '">' . $name . '</a>';
	}
	return '<li class="person">' . ekg_person_foto( $p->ID ) . '<div><' . $ebene . '>' . $name . '</' . $ebene . '>'
		. ( $aufgabe ? '<p class="aufgabe">' . esc_html( $aufgabe ) . '</p>' : '' )
		. ( has_excerpt( $p ) ? '<p>' . esc_html( get_the_excerpt( $p ) ) . '</p>' : '' )
		. ekg_person_kontakt_html( $p->ID, $knopf ) . '</div></li>';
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
				: ekg_funktionen();
			$html    = '';
			$haupt   = EKG_HAUPTBEREICH === $bereich;   // ein Kita-Team bekommt einen Knopf für alle statt einen je Person
			foreach ( $gruppen as $gruppe ) {
				$personen = ekg_personen_liste( $gruppe->slug, $bereich );
				if ( ! $personen ) {
					continue;
				}
				$html .= $a['funktion'] ? '' : '<h2>' . esc_html( $gruppe->name ) . '</h2>';
				$html .= '<ul class="personen">' . implode( '', array_map( static fn( $p ) => ekg_person_karte( $p, 'h3', $haupt ), $personen ) ) . '</ul>';
			}
			if ( ! $haupt && ! $a['funktion'] ) {   // wer im Team noch keiner Gruppe zugeordnet ist, soll nicht unbemerkt fehlen
				$ohne  = array_filter( ekg_personen_liste( '', $bereich ), static fn( $p ) => ! get_the_terms( $p, 'funktion' ) );
				$html .= $ohne ? ( $html ? '<h2>Außerdem im Team</h2>' : '' ) . '<ul class="personen">' . implode( '', array_map( static fn( $p ) => ekg_person_karte( $p, 'h3', false ), $ohne ) ) . '</ul>' : '';
			}
			if ( $html && ! $haupt ) {
				$html .= '<p class="knopf team-knopf"><a class="btn" href="' . esc_url( ekg_kontakt_url( $bereich ) ) . '">Nachricht an uns schreiben</a></p>';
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
