<?php
/** Inhaltstyp „Gemeindebrief“: Titel, Ausgabe (JJJJ-MM), PDF, Titelbild (Beitragsbild) und Einleitung (Inhalt). */
defined( 'ABSPATH' ) || exit;

add_filter( 'ekg_bereich_typen', static fn( array $t ): array => array_merge( $t, array( 'gemeindebrief' ) ) );   // Freigabe wie bei Nachrichten
add_filter( 'ekg_suchtypen', static fn( array $t ): array => array_merge( $t, array( 'gemeindebrief' ) ) );

/** Die Adresse /gemeindebrief/ einmal bekannt machen. Der nächste Aufruf baut die Adressregeln neu auf. */
add_action( 'init', static function (): void {
	if ( EKG_GEMEINDEBRIEF_VERSION !== get_option( 'ekg_gemeindebrief_version' ) ) {
		update_option( 'ekg_gemeindebrief_version', EKG_GEMEINDEBRIEF_VERSION );
		delete_option( 'rewrite_rules' );
	}
}, 99 );

/**
 * Der Gemeindebrief gehört immer der Kirchengemeinde. Daran hängen Bearbeiten, Freigabe und Push-Nachrichten, eine Auswahl gibt es nicht.
 * Eine Gemeinde mit eigenen Briefen je Bereich schaltet die Auswahl ein: add_filter( 'ekg_gemeindebrief_bereich_waehlbar', '__return_true' );
 */
function ekg_gemeindebrief_bereich_fest(): bool {
	return ! apply_filters( 'ekg_gemeindebrief_bereich_waehlbar', false );
}

/** Läuft vor der Vorgabe von EKG Kern, vor den Mails zur Freigabe und vor dem Versand von Push-Nachrichten. */
add_action( 'wp_after_insert_post', static function ( int $id, WP_Post $post ): void {
	if ( 'gemeindebrief' === $post->post_type && 'auto-draft' !== $post->post_status && ekg_gemeindebrief_bereich_fest() && array( EKG_HAUPTBEREICH ) !== ekg_bereiche_des_inhalts( $id ) ) {
		wp_set_object_terms( $id, EKG_HAUPTBEREICH, 'bereich' );
	}
}, 4, 2 );

/** Neu anlegen darf nur, wer für die Kirchengemeinde zuständig ist. Sonst dürfte die Person ihre eigene Ausgabe nach dem Speichern nicht mehr öffnen. */
add_filter( 'map_meta_cap', static function ( array $rechte, string $recht, int $person ): array {
	if ( 'ekg_gemeindebrief_anlegen' !== $recht ) {
		return $rechte;
	}
	return ! ekg_gemeindebrief_bereich_fest() || ekg_darf_bereich( $person, array( EKG_HAUPTBEREICH ) ) ? array( 'edit_posts' ) : array( 'do_not_allow' );
}, 10, 3 );

/** In der Liste der Ausgaben entfällt auch der Filter nach Bereich. */
add_filter( 'wp_dropdown_cats', static function ( string $html, array $a ): string {
	return 'ekg-bereich-filter' === ( $a['id'] ?? '' ) && 'gemeindebrief' === ( $GLOBALS['typenow'] ?? '' ) && ekg_gemeindebrief_bereich_fest() ? '' : $html;
}, 10, 2 );

/** Heftnummer wie auf dem Umschlag, „1/2027“. Aus „1/27“ wird „1/2027“, alles andere fällt weg. */
function ekg_heft_saeubern( $wert ): string {
	return is_string( $wert ) && preg_match( '~^\s*([1-9]\d?)\s*/\s*(?:20)?(\d{2})\s*$~', $wert, $t ) ? (int) $t[1] . '/20' . $t[2] : '';
}

function ekg_ausgabe_saeubern( $wert ): string {
	return is_string( $wert ) && preg_match( '/^20\d{2}-(0[1-9]|1[0-2])$/', $wert ) ? $wert : '';
}

add_action( 'init', static function (): void {
	register_post_type( 'gemeindebrief', array(
		'labels'       => array(
			'name'          => 'Gemeindebriefe',
			'singular_name' => 'Gemeindebrief',
			'add_new'       => 'Neue Ausgabe',
			'add_new_item'  => 'Neue Ausgabe anlegen',
			'edit_item'     => 'Ausgabe bearbeiten',
			'all_items'     => 'Alle Ausgaben',
			'search_items'  => 'Ausgaben durchsuchen',
			'not_found'     => 'Noch keine Ausgabe',
		),
		'public'       => true,
		'has_archive'  => 'gemeindebrief',
		'rewrite'      => array( 'slug' => 'gemeindebrief', 'with_front' => false ),
		'menu_icon'    => 'dashicons-media-document',
		'show_in_rest' => true,
		'supports'     => array( 'title', 'editor', 'thumbnail', 'custom-fields', 'revisions' ),
		'map_meta_cap' => true,
		'capabilities' => array( 'create_posts' => 'ekg_gemeindebrief_anlegen' ),
	) );
	$darf = static fn( $e, $k, $id ) => current_user_can( 'edit_post', $id );
	register_post_meta( 'gemeindebrief', 'ekg_ausgabe', array( 'type' => 'string', 'single' => true, 'default' => '', 'show_in_rest' => true, 'sanitize_callback' => 'ekg_ausgabe_saeubern', 'auth_callback' => $darf ) );
	register_post_meta( 'gemeindebrief', 'ekg_heft', array( 'type' => 'string', 'single' => true, 'default' => '', 'show_in_rest' => true, 'sanitize_callback' => 'ekg_heft_saeubern', 'auth_callback' => $darf ) );
	register_post_meta( 'gemeindebrief', 'ekg_zeitraum', array( 'type' => 'string', 'single' => true, 'default' => '', 'show_in_rest' => true, 'sanitize_callback' => 'sanitize_text_field', 'auth_callback' => $darf ) );
	register_post_meta( 'gemeindebrief', 'ekg_pdf', array( 'type' => 'integer', 'single' => true, 'default' => 0, 'show_in_rest' => true, 'sanitize_callback' => 'absint', 'auth_callback' => $darf ) );
	register_post_meta( 'gemeindebrief', 'ekg_pdf_auswahl', array( 'type' => 'string', 'single' => true, 'default' => '', 'show_in_rest' => true, 'sanitize_callback' => 'ekg_pdf_auswahl_saeubern', 'auth_callback' => $darf ) );
}, 9 );

/** „Teile-Titelbild-Einleitung“, zum Beispiel 7-2-3: Eine PDF-Seite hat 7 Abschnitte, der zweite ist das Titelbild, der dritte die Einleitung. Teile 0 = selbst erkennen. */
function ekg_pdf_auswahl_saeubern( $wert ): string {
	return is_string( $wert ) && preg_match( '/^(\d|1[0-6])-[1-9]\d{0,2}-[1-9]\d{0,2}$/', $wert ) ? $wert : '';
}

add_action( 'init', static fn() => ekg_abschnitt_startwerte( 'ekg_gemeindebrief', 'gemeindebrief', array( 'titelbild', 'einleitung' ) ), 12 );

add_filter( 'ekg_gemeinde_abschnitte', static fn( array $a ): array => array( 'gemeindebrief' => array( 'titelbild', 'einleitung', 'hefte' ) ) + $a );

/** Vorschlag für eine neue Ausgabe: wie bei der letzten, sonst nach den Startwerten der Gemeinde, sonst Seite 1 und 3. */
function ekg_pdf_auswahl_vorschlag(): string {
	$letzte = get_posts( array( 'post_type' => 'gemeindebrief', 'post_status' => array( 'publish', 'future', 'pending', 'draft' ), 'numberposts' => 1, 'orderby' => 'date', 'order' => 'DESC', 'meta_query' => array( array( 'key' => 'ekg_pdf_auswahl', 'value' => '', 'compare' => '!=' ) ) ) );
	$start  = (array) get_option( 'ekg_gemeindebrief', array() );
	return ( $letzte ? ekg_pdf_auswahl_saeubern( get_post_meta( $letzte[0]->ID, 'ekg_pdf_auswahl', true ) ) : '' )
		?: ekg_pdf_auswahl_saeubern( '0-' . ( absint( $start['titelbild'] ?? 0 ) ?: 1 ) . '-' . ( absint( $start['einleitung'] ?? 0 ) ?: 3 ) ) ?: '0-1-3';
}

/** Ohne Ausgabe und PDF lässt sich nichts veröffentlichen. Das Titelbild braucht wie jedes Bild ein Copyright. */
add_action( 'init', static function (): void {
	add_filter( 'rest_pre_insert_gemeindebrief', 'ekg_copyright_pruefen', 20, 2 );
	add_filter( 'rest_pre_insert_gemeindebrief', static function ( $daten, WP_REST_Request $anfrage ) {
		$id     = (int) ( $daten->ID ?? 0 );
		$status = is_wp_error( $daten ) ? '' : ( $daten->post_status ?? ( $id ? get_post_status( $id ) : 'draft' ) );
		if ( ! in_array( $status, array( 'publish', 'future', 'pending' ), true ) ) {
			return $daten;
		}
		$m   = (array) $anfrage['meta'];
		$aus = ekg_ausgabe_saeubern( $m['ekg_ausgabe'] ?? ( $id ? get_post_meta( $id, 'ekg_ausgabe', true ) : '' ) );
		$pdf = (int) ( $m['ekg_pdf'] ?? ( $id ? get_post_meta( $id, 'ekg_pdf', true ) : 0 ) );
		if ( ! $aus || 'application/pdf' !== get_post_mime_type( $pdf ) ) {
			return new WP_Error( 'ekg_gemeindebrief', 'Bitte rechts im Kasten „Gemeindebrief“ die Ausgabe und das PDF wählen.', array( 'status' => 400 ) );
		}
		return $daten;
	}, 20, 2 );
}, 20 );

/** Adresse nach Ausgabe: /gemeindebrief/2026-12/. Sie wird einmal beim Veröffentlichen gesetzt. */
add_action( 'wp_after_insert_post', static function ( int $id, WP_Post $post ): void {
	$ausgabe = (string) get_post_meta( $id, 'ekg_ausgabe', true );
	if ( 'gemeindebrief' !== $post->post_type || ! in_array( $post->post_status, array( 'publish', 'future' ), true ) || ! $ausgabe || get_post_meta( $id, '_ekg_adresse', true ) ) {
		return;
	}
	update_post_meta( $id, '_ekg_adresse', 1 );
	wp_update_post( array( 'ID' => $id, 'post_name' => $ausgabe ) );
}, 30, 2 );

/** Ausgaben, neueste zuerst. */
function ekg_gemeindebriefe( int $anzahl = -1 ): array {
	return get_posts( array( 'post_type' => 'gemeindebrief', 'numberposts' => $anzahl, 'meta_key' => 'ekg_ausgabe', 'orderby' => 'meta_value', 'order' => 'DESC' ) );
}

function ekg_ausgabe_text( int $id ): string {
	$a = (string) get_post_meta( $id, 'ekg_ausgabe', true );
	return $a ? ekg_datum_text( $a . '-01', 'F Y' ) : '';
}

/** Unter diesem Jahr steht die Ausgabe in der Übersicht: Heft 1/2025 erscheint im Dezember 2024 und gehört zu 2025. */
function ekg_gemeindebrief_jahr( int $id ): int {
	return (int) substr( ekg_heft_saeubern( get_post_meta( $id, 'ekg_heft', true ) ), -4 ) ?: (int) substr( (string) get_post_meta( $id, 'ekg_ausgabe', true ), 0, 4 );
}

/** Bezeichnung in zwei Teilen: [ „Heft 1/2025“, „Dezember bis Februar“ ]. Ohne Heftnummer bleibt es bei [ „Dezember 2024“, „“ ]. */
function ekg_gemeindebrief_heft( int $id ): array {
	$heft = ekg_heft_saeubern( get_post_meta( $id, 'ekg_heft', true ) );
	return $heft ? array( 'Heft ' . $heft, trim( (string) get_post_meta( $id, 'ekg_zeitraum', true ) ) ?: ekg_ausgabe_text( $id ) ) : array( ekg_ausgabe_text( $id ), '' );
}

/**
 * Heftnummern älterer Ausgaben aus dem Gemeinde-Plugin: „hefte“ => [ „2024-12“ => „1/2025 Dezember bis Februar“ ].
 * Jeder Eintrag wird genau einmal angesehen und nur übernommen, wenn bei der Ausgabe noch nichts steht.
 */
add_action( 'init', static function (): void {
	$hefte = array_filter( (array) ( ekg_gemeinde()['gemeindebrief']['hefte'] ?? array() ), 'is_string' );
	$da    = (array) get_option( 'ekg_gemeindebrief_hefte', array() );
	$neu   = array_diff_key( $hefte, $da );
	if ( ! $neu ) {
		return;
	}
	update_option( 'ekg_gemeindebrief_hefte', $da + array_fill_keys( array_keys( $neu ), 1 ), true );
	foreach ( get_posts( array( 'post_type' => 'gemeindebrief', 'post_status' => array( 'publish', 'future', 'pending', 'draft', 'private' ), 'numberposts' => -1 ) ) as $p ) {
		[ $heft, $monate ] = explode( ' ', $neu[ (string) get_post_meta( $p->ID, 'ekg_ausgabe', true ) ] ?? '', 2 ) + array( '', '' );
		if ( ekg_heft_saeubern( $heft ) && ! metadata_exists( 'post', $p->ID, 'ekg_heft' ) && ! metadata_exists( 'post', $p->ID, 'ekg_zeitraum' ) ) {
			update_post_meta( $p->ID, 'ekg_heft', $heft );
			update_post_meta( $p->ID, 'ekg_zeitraum', $monate );
		}
	}
}, 20 );

add_filter( 'manage_gemeindebrief_posts_columns', static fn( array $s ): array => array_diff_key( array_slice( $s, 0, 2, true ) + array( 'ekg_ausgabe' => 'Ausgabe' ) + $s, ekg_gemeindebrief_bereich_fest() ? array( 'taxonomy-bereich' => 1 ) : array() ) );
add_action( 'manage_gemeindebrief_posts_custom_column', static function ( string $spalte, int $id ): void {
	if ( 'ekg_ausgabe' === $spalte ) {
		echo esc_html( implode( ', ', array_filter( array_unique( array( ekg_ausgabe_text( $id ), ...ekg_gemeindebrief_heft( $id ) ) ) ) ) ?: '—' );
	}
}, 10, 2 );

/** Skripte, die ein PDF im Browser lesen, für den Editor und die Liste der Ausgaben. */
function ekg_gemeindebrief_skripte(): void {
	$ordner = plugins_url( 'assets/', __DIR__ );
	wp_enqueue_script( 'ekg-gemeindebrief-text', $ordner . 'text.js', array(), EKG_GEMEINDEBRIEF_VERSION, true );
	wp_enqueue_script( 'ekg-gemeindebrief-pdf', $ordner . 'pdf.js', array( 'ekg-gemeindebrief-text', 'wp-api-fetch' ), EKG_GEMEINDEBRIEF_VERSION, true );
	wp_add_inline_script( 'ekg-gemeindebrief-pdf', 'window.ekgGemeindebrief = ' . wp_json_encode( array(
		'pdfjs'       => $ordner . 'pdfjs/',
		'version'     => EKG_GEMEINDEBRIEF_VERSION,
		'copyright'   => ekg_profil( 'kurzname' ),
		'bereichFest' => ekg_gemeindebrief_bereich_fest(),
		'auswahl'     => ekg_pdf_auswahl_vorschlag(),
	) ) . ';', 'before' );
}

add_action( 'enqueue_block_editor_assets', static function (): void {
	if ( 'gemeindebrief' !== ( get_current_screen()->post_type ?? '' ) ) {
		return;
	}
	wp_enqueue_media();
	ekg_gemeindebrief_skripte();
	wp_enqueue_script( 'ekg-gemeindebrief-editor', plugins_url( 'assets/editor.js', __DIR__ ), array( 'ekg-gemeindebrief-pdf', 'wp-plugins', 'wp-editor', 'wp-element', 'wp-components', 'wp-data', 'wp-core-data', 'wp-blocks', 'wp-block-editor', 'wp-escape-html' ), EKG_GEMEINDEBRIEF_VERSION, true );
} );

/** Mediathek, „Verwendet in“: das PDF der Ausgabe. */
add_filter( 'ekg_bild_felder', static fn( array $f ): array => $f + array( 'ekg_pdf' => array( 'PDF der Ausgabe', static fn( $wert ): array => array( (int) $wert ) ) ) );

add_filter( 'ekg_feldnamen', static fn( array $f, callable $ja, callable $anhang ): array => $f + array(
	'ekg_ausgabe'     => array( 'Ausgabe', static fn( string $w ): string => $w ? ekg_datum_text( $w . '-01', 'F Y' ) : '' ),
	'ekg_heft'        => array( 'Heftnummer', null ),
	'ekg_zeitraum'    => array( 'Monate', null ),
	'ekg_pdf'         => array( 'PDF', $anhang ),
	'ekg_pdf_auswahl' => array( 'Titelbild und Einleitung im PDF', null ),
), 10, 3 );

add_filter( 'ekg_abkuerzungen', static function ( array $a ): array {
	if ( current_user_can( 'edit_posts' ) && in_array( EKG_HAUPTBEREICH, ekg_bereiche_der_person( get_current_user_id() ), true ) ) {
		$a['Neu anlegen']['Gemeindebrief']       = admin_url( 'post-new.php?post_type=gemeindebrief' );
		$a['Ansehen & ändern']['Gemeindebriefe'] = admin_url( 'edit.php?post_type=gemeindebrief' );
		// Mit EKG Kern ab 0.19.0 steht alles zur Freigabe schon in der gemeinsamen Liste.
		foreach ( ( function_exists( 'ekg_freigabe_url' ) ? array() : array( 'pending' => 'Zur Freigabe' ) ) + array( 'future' => 'Geplant' ) as $status => $wort ) {
			$n = ekg_anzahl_mit_status( 'gemeindebrief', $status );
			if ( $n ) {
				$a['Offen'][ $wort . ': ' . $n . ' ' . ( 1 === $n ? 'Gemeindebrief' : 'Gemeindebriefe' ) ] = admin_url( 'edit.php?post_type=gemeindebrief&post_status=' . $status );
			}
		}
	}
	return $a;
} );

add_filter( 'ekg_bausteine', static function ( array $b ): array {
	$b['gemeindebrief'] = array( 'menue' => array( 'unter' => '/termine/', 'ziel' => '/gemeindebrief/', 'titel' => 'Gemeindebrief' ) );
	return $b;
} );
