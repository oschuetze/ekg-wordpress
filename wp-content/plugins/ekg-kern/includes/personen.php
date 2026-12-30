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
				'not_found'     => 'Keine Funktionen gefunden',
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
	// Nummern der Gruppen, die diese Person leitet, eine Zeile je Gruppe.
	register_post_meta( 'person', 'ekg_leitet', array(
		'type' => 'integer', 'single' => false, 'show_in_rest' => true, 'sanitize_callback' => 'absint',
		'auth_callback' => static fn( $erlaubt, $schluessel, $post_id ) => current_user_can( 'edit_post', $post_id ),
	) );
}
add_action( 'init', 'ekg_personen_registrieren', 9 );

/** Bereich, zu dem eine Funktion gehört, zum Beispiel die Kita einer Gruppe. Leer = für alle Bereiche. */
function ekg_funktion_bereich( int $id ): string {
	$slug = (string) get_term_meta( $id, 'ekg_bereich', true );
	return $slug && term_exists( $slug, 'bereich' ) ? $slug : '';
}

/** Eine Funktion, die zu einem fremden Bereich gehört oder dort verwendet wird, ändern beschränkte Rollen nicht. */
add_filter( 'map_meta_cap', static function ( array $rechte, string $recht, int $person, array $args ): array {
	if ( 'edit_term' !== $recht || 'funktion' !== ( get_term( (int) ( $args[0] ?? 0 ) )->taxonomy ?? '' ) || ! ekg_ist_beschraenkt( $person ) ) {
		return $rechte;
	}
	$eigentum = ekg_funktion_bereich( (int) $args[0] );
	if ( $eigentum && ! in_array( $eigentum, ekg_bereiche_der_person( $person ), true ) ) {
		return array( 'do_not_allow' );
	}
	$fremde = get_posts( array( 'post_type' => 'person', 'post_status' => 'any', 'numberposts' => 1, 'fields' => 'ids', 'tax_query' => array(
		array( 'taxonomy' => 'funktion', 'terms' => (int) $args[0] ),
		array( 'taxonomy' => 'bereich', 'field' => 'slug', 'terms' => ekg_bereiche_der_person( $person ), 'operator' => 'NOT IN' ),
	) ) );
	return $fremde ? array( 'do_not_allow' ) : $rechte;
}, 10, 4 );

/** Funktionen in der Reihenfolge der Überschriften: nach der eingetragenen Zahl, sonst so, wie sie angelegt wurden. */
function ekg_funktionen( bool $nur_benutzte = true ): array {
	$alle  = get_terms( array( 'taxonomy' => 'funktion', 'hide_empty' => $nur_benutzte ) );
	$reihe = static function ( WP_Term $t ): array {
		$zahl = get_term_meta( $t->term_id, 'ekg_reihe', true );
		return array( '' === $zahl ? 1000 : (int) $zahl, $t->term_id );
	};
	$alle  = is_array( $alle ) ? $alle : array();
	usort( $alle, static fn( WP_Term $a, WP_Term $b ): int => $reihe( $a ) <=> $reihe( $b ) );
	return $alle;
}

const EKG_REIHE_HILFE = 'Kleine Zahlen stehen auf der Seite weiter oben. Ohne Zahl folgen die Gruppen danach in der Reihenfolge, in der sie angelegt wurden.';
const EKG_FUNKTION_BEREICH_HILFE = 'Eine Gruppe steht nur bei Personen dieses Bereichs zur Auswahl. Haben zwei Einrichtungen eine Gruppe mit demselben Namen, braucht die zweite eine eigene Titelform, zum Beispiel „fuechse-“ und dahinter der Name der Einrichtung.';

/** Auswahl „Bereich“. Beschränkte Rollen sehen nur ihre Bereiche, dazu den bisherigen Stand. */
function ekg_funktion_bereich_auswahl( ?int $id ): string {
	$wahl    = $id ? ekg_funktion_bereich( $id ) : '';
	$namen   = array( '' => 'alle Bereiche', EKG_HAUPTBEREICH => ekg_bereich_daten( EKG_HAUPTBEREICH )['name'] ) + ekg_weitere_bereiche();
	$person  = get_current_user_id();
	$erlaubt = ekg_ist_beschraenkt( $person ) ? array_merge( ekg_bereiche_der_person( $person ), $id ? array( $wahl ) : array() ) : array_keys( $namen );
	$html    = '';
	foreach ( $namen as $slug => $name ) {
		$html .= in_array( $slug, $erlaubt, true ) ? '<option value="' . esc_attr( $slug ) . '"' . selected( $slug, $wahl, false ) . '>' . esc_html( $name ) . '</option>' : '';
	}
	return '<select id="ekg-funktion-bereich" name="ekg_bereich">' . $html . '</select>';
}
add_action( 'funktion_add_form_fields', static function (): void {
	echo '<div class="form-field"><label for="ekg-funktion-bereich">Bereich</label>' . ekg_funktion_bereich_auswahl( null ) . '<p>' . esc_html( EKG_FUNKTION_BEREICH_HILFE ) . '</p></div>';
	echo '<div class="form-field"><label for="ekg-reihe">Reihenfolge</label><input type="number" id="ekg-reihe" name="ekg_reihe" min="0" max="999" style="width:6rem"><p>' . esc_html( EKG_REIHE_HILFE ) . '</p></div>';
} );
add_action( 'funktion_edit_form_fields', static function ( WP_Term $t ): void {
	echo '<tr class="form-field"><th scope="row"><label for="ekg-funktion-bereich">Bereich</label></th><td>' . ekg_funktion_bereich_auswahl( $t->term_id ) . '<p class="description">' . esc_html( EKG_FUNKTION_BEREICH_HILFE ) . '</p></td></tr>';
	echo '<tr class="form-field"><th scope="row"><label for="ekg-reihe">Reihenfolge</label></th><td><input type="number" id="ekg-reihe" name="ekg_reihe" min="0" max="999" style="width:6rem" value="' . esc_attr( (string) get_term_meta( $t->term_id, 'ekg_reihe', true ) ) . '"><p class="description">' . esc_html( EKG_REIHE_HILFE ) . '</p></td></tr>';
} );
/** Läuft nur nach den Formularen von WordPress, die Nonce und Recht schon geprüft haben. */
$ekg_reihe_speichern = static function ( int $id ): void {
	if ( ! isset( $_POST['ekg_reihe'] ) || ! is_string( $_POST['ekg_reihe'] ) || ! current_user_can( 'edit_term', $id ) ) {
		return;
	}
	is_numeric( $_POST['ekg_reihe'] ) ? update_term_meta( $id, 'ekg_reihe', min( 999, absint( $_POST['ekg_reihe'] ) ) ) : delete_term_meta( $id, 'ekg_reihe' );
};
/** Legt ein beschränktes Konto eine Gruppe an, gehört sie zu seinem Bereich, auch wenn sie über die Schnittstelle kommt. */
$ekg_funktion_bereich_speichern = static function ( int $id, bool $neu ): void {
	$formular = isset( $_POST['ekg_bereich'] ) && is_string( $_POST['ekg_bereich'] );
	if ( ! $formular && ! ( $neu && defined( 'REST_REQUEST' ) ) ) {
		return;
	}
	$person  = get_current_user_id();
	$slug    = $formular ? sanitize_title( wp_unslash( $_POST['ekg_bereich'] ) ) : '';
	$eigene  = ekg_bereiche_der_person( $person );
	if ( ekg_ist_beschraenkt( $person ) && ! in_array( $slug, $eigene, true ) ) {
		if ( ! $neu ) {
			return;
		}
		$slug = $eigene[0];
	}
	if ( ! current_user_can( 'edit_term', $id ) || ( $slug && ! term_exists( $slug, 'bereich' ) ) ) {
		return;
	}
	$slug ? update_term_meta( $id, 'ekg_bereich', $slug ) : delete_term_meta( $id, 'ekg_bereich' );
};
add_action( 'created_funktion', static fn( int $id ) => $ekg_funktion_bereich_speichern( $id, true ) );
add_action( 'edited_funktion', static fn( int $id ) => $ekg_funktion_bereich_speichern( $id, false ) );
add_action( 'created_funktion', $ekg_reihe_speichern );
add_action( 'edited_funktion', $ekg_reihe_speichern );
add_filter( 'manage_edit-funktion_columns', static fn( array $s ): array => $s + array( 'ekg_bereich' => 'Bereiche', 'ekg_reihe' => 'Reihenfolge' ) );
add_filter( 'manage_funktion_custom_column', static function ( $html, string $spalte, int $id ) {
	if ( 'ekg_bereich' === $spalte ) {
		$bereich = ekg_funktion_bereich( $id );
		return esc_html( $bereich ? ekg_bereich_daten( $bereich )['name'] : 'alle Bereiche' );
	}
	return 'ekg_reihe' === $spalte ? esc_html( (string) get_term_meta( $id, 'ekg_reihe', true ) ?: '–' ) : $html;
}, 10, 3 );

/** Spalten „Aufgabe“ und „E-Mail“ in der Übersicht der Personen. Die Adresse sieht dort nur, wer die Person bearbeiten darf. */
add_filter( 'manage_person_posts_columns', static function ( array $s ): array {
	$platz = array_search( 'taxonomy-funktion', array_keys( $s ), true );
	$platz = false === $platz ? count( $s ) : $platz + 1;   // rechts von „Funktionen“
	return array_slice( $s, 0, $platz, true ) + array( 'ekg_aufgabe' => 'Aufgabe', 'ekg_mail' => 'E-Mail' ) + array_slice( $s, $platz, null, true );
} );
add_action( 'manage_person_posts_custom_column', static function ( string $spalte, int $id ): void {
	if ( 'ekg_aufgabe' === $spalte ) {
		echo esc_html( (string) get_post_meta( $id, 'ekg_aufgabe', true ) ?: '–' );
	} elseif ( 'ekg_mail' === $spalte ) {
		$mail = current_user_can( 'edit_post', $id ) ? (string) get_post_meta( $id, 'ekg_mail', true ) : '';
		echo $mail ? '<a href="' . esc_url( 'mailto:' . $mail ) . '" style="overflow-wrap:anywhere">' . esc_html( $mail ) . '</a>' : '–';
	}
}, 10, 2 );

/** Funktionen je Bereich, wie in der Spalte „Bereiche“: Kürzel => Nummern, „-“ = für alle Bereiche. */
function ekg_funktionen_je_bereich(): array {
	$liste = array( '-' => array(), EKG_HAUPTBEREICH => array() ) + array_fill_keys( array_keys( ekg_weitere_bereiche() ), array() );
	foreach ( ekg_funktionen( false ) as $t ) {
		$liste[ ekg_funktion_bereich( $t->term_id ) ?: '-' ][] = $t->term_id;
	}
	return $liste;
}

/** In der Übersicht der Funktionen gewählter Filter, leer = alles zeigen. */
function ekg_funktion_filter(): string {
	$wahl = isset( $_GET['ekg_bereich'] ) && is_string( $_GET['ekg_bereich'] ) ? wp_unslash( $_GET['ekg_bereich'] ) : '';
	return '' !== $wahl && isset( ekg_funktionen_je_bereich()[ $wahl ] ) ? $wahl : '';
}

/** Zeile „Bereiche“ über der Übersicht der Funktionen. */
add_filter( 'views_edit-funktion', static function ( array $links ): array {
	$gruppen = ekg_funktionen_je_bereich();
	$punkte  = array( '' => array( 'Alle', array_sum( array_map( 'count', $gruppen ) ) ) );
	foreach ( array( '-' => 'für alle Bereiche' ) + ekg_bereich_namen() as $slug => $name ) {
		$punkte[ $slug ] = array( $name, count( $gruppen[ $slug ] ) );
	}
	echo ekg_bereich_zeile_html( $punkte, ekg_funktion_filter(), 'ekg_bereich' ); // phpcs:ignore WordPress.Security.EscapeOutput
	return $links;
} );
add_action( 'load-edit-tags.php', static function (): void {
	if ( 'edit-funktion' !== get_current_screen()->id || ! ekg_funktion_filter() ) {
		return;
	}
	// Mit Sortierung zeigt WordPress eine flache Liste. Sonst fehlten Untergruppen, deren Obergruppe herausgefiltert ist.
	$_REQUEST['orderby'] = empty( $_REQUEST['orderby'] ) ? 'name' : $_REQUEST['orderby'];
	add_action( 'pre_get_terms', static function ( WP_Term_Query $q ): void {
		$v = $q->query_vars;
		// Nur die Tabelle („page“) und ihre Gesamtzahl, nicht die Auswahl „Übergeordnet“ und nicht den Zwischenspeicher der Rangfolge.
		if ( array( 'funktion' ) === (array) $v['taxonomy'] && ( isset( $v['page'] ) || 'count' === $v['fields'] ) ) {
			$q->query_vars['include'] = ekg_funktionen_je_bereich()[ ekg_funktion_filter() ] ?: array( 0 );
		}
	} );
} );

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

/** Leitet die Person diese Gruppe? */
function ekg_person_leitet( int $id, int $gruppe ): bool {
	return in_array( $gruppe, array_map( 'intval', get_post_meta( $id, 'ekg_leitet' ) ), true );
}

/** Text unter dem Namen im Abschnitt einer Gruppe. Wer noch in anderen Gruppen steht, bekommt bei der geleiteten nur „Gruppenleitung“. */
function ekg_person_aufgabe( int $id, int $gruppe ): string {
	$aufgabe = (string) get_post_meta( $id, 'ekg_aufgabe', true );
	if ( ! ekg_person_leitet( $id, $gruppe ) ) {
		return $aufgabe;
	}
	$gruppen = get_the_terms( $id, 'funktion' );
	return 'Gruppenleitung' . ( $aufgabe && 'Gruppenleitung' !== $aufgabe && is_array( $gruppen ) && 1 === count( $gruppen ) ? ', ' . $aufgabe : '' );
}

function ekg_person_karte( WP_Post $p, string $ebene = 'h3', bool $knopf = true, int $gruppe = 0 ): string {
	$aufgabe = ekg_person_aufgabe( $p->ID, $gruppe );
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

/** Feld einer Funktion mit der von Hand gewählten Reihenfolge ihrer Personen in einem Bereich. */
function ekg_personen_reihe_feld( string $bereich ): string {
	return 'ekg_personen_reihe_' . (int) ekg_bereich_daten( $bereich )['id'];
}

/** Personen einer Gruppe, wie sie auf der Website stehen: von Hand sortierte zuerst, alle anderen danach (Leitung, Zahl, Name). */
function ekg_personen_der_gruppe( WP_Term $gruppe, string $bereich ): array {
	$personen = ekg_personen_liste( $gruppe->slug, $bereich );
	$platz    = array_flip( array_filter( (array) get_term_meta( $gruppe->term_id, ekg_personen_reihe_feld( $bereich ), true ), 'is_int' ) );
	$rang     = static fn( WP_Post $p ): array => isset( $platz[ $p->ID ] ) ? array( 0, $platz[ $p->ID ] ) : array( 1, ekg_person_leitet( $p->ID, $gruppe->term_id ) ? 0 : 1 );
	usort( $personen, static fn( WP_Post $a, WP_Post $b ): int => $rang( $a ) <=> $rang( $b ) );
	return $personen;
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
				$personen = ekg_personen_der_gruppe( $gruppe, $bereich );
				if ( ! $personen ) {
					continue;
				}
				$html .= $a['funktion'] ? '' : '<h2>' . esc_html( $gruppe->name ) . '</h2>';
				$html .= '<ul class="personen">' . implode( '', array_map( static fn( $p ) => ekg_person_karte( $p, 'h3', $haupt, $gruppe->term_id ), $personen ) ) . '</ul>';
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
