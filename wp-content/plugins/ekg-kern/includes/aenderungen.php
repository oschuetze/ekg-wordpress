<?php
/**
 * Änderungen an Veröffentlichtem: Wer nicht selbst veröffentlichen darf, bearbeitet eine Arbeitskopie. Bis zur Freigabe bleibt die
 * bisherige Fassung online. Beim Freigeben wandern nur die geänderten Angaben in das Original, danach verschwindet die Kopie.
 *
 * Eine Arbeitskopie ist ein gewöhnlicher Entwurf desselben Inhaltstyps mit zwei Angaben:
 *   _ekg_aenderung_von    Nummer des Originals
 *   _ekg_aenderung_basis  Prüfsummen aller Angaben zum Zeitpunkt des Kopierens. Daran ist zu erkennen, was hier geändert wurde und was inzwischen am Original.
 */
defined( 'ABSPATH' ) || exit;

/** Inhaltstypen mit Freigabe. */
function ekg_freigabe_typen(): array {
	return array_values( array_filter( array_merge( ekg_bereich_typen(), array( 'jahreslosung', 'ekg_startbox' ) ), 'post_type_exists' ) );
}

/** Nummer des Originals, 0 bei allem, was keine Arbeitskopie ist. Ohne Original ist die Kopie ein gewöhnlicher Entwurf. */
function ekg_aenderung_original( int $id ): int {
	$original = (int) get_post_meta( $id, '_ekg_aenderung_von', true );
	return $original && ! in_array( get_post_status( $original ), array( false, 'trash' ), true ) ? $original : 0;
}

/** Die offene Arbeitskopie zu einem Inhalt. */
function ekg_offene_aenderung( int $original ): ?WP_Post {
	return get_posts( array(
		'post_type'   => get_post_type( $original ),
		'post_status' => array( 'pending', 'draft' ),
		'numberposts' => 1,
		'meta_key'    => '_ekg_aenderung_von',
		'meta_value'  => $original,
	) )[0] ?? null;
}

/** Bereiche, die über Bearbeiten und Freigabe entscheiden. Bei einer Arbeitskopie zählt das Original, auch wenn sie den Bereich wechselt. */
function ekg_freigabe_bereiche( int $id ): array {
	return ekg_bereiche_des_inhalts( ekg_aenderung_original( $id ) ?: $id ) ?: array( EKG_HAUPTBEREICH );
}

/** Darf die angemeldete Person diesen veröffentlichten Inhalt nur mit Freigabe ändern? */
function ekg_darf_mit_freigabe_aendern( int $id ): bool {
	$post = get_post( $id );
	return $post && in_array( $post->post_type, ekg_freigabe_typen(), true ) && in_array( $post->post_status, array( 'publish', 'future' ), true )
		&& ! current_user_can( 'edit_post', $id ) && current_user_can( get_post_type_object( $post->post_type )->cap->edit_others_posts )
		&& ekg_darf_bereich( get_current_user_id(), ekg_freigabe_bereiche( $id ) );
}

function ekg_aendern_url( int $id ): string {
	return wp_nonce_url( admin_url( 'admin.php?action=ekg_aendern&post=' . $id ), 'ekg_aendern_' . $id );
}

/* ---------- Angaben eines Inhalts ---------- */

/** Interne Felder, der Stand in Social Media und Push sowie die Verbindung zu ChurchTools gehören nur zum Original. */
function ekg_aenderung_feld( string $feld ): bool {
	$gut = in_array( $feld, array( '_thumbnail_id', '_wp_page_template' ), true ) || ( ! str_starts_with( $feld, '_' ) && ! preg_match( '/^ekg_(ct_id$|social|push)/', $feld ) );
	return (bool) apply_filters( 'ekg_aenderung_feld', $gut, $feld );
}

/** Alle Angaben, die eine Änderung umfassen kann: „post:Spalte“, „tax:Taxonomie“ und „meta:Feld“ => Wert in einheitlicher Form. */
function ekg_aenderung_angaben( int $id ): array {
	$post    = get_post( $id );
	$angaben = array();
	foreach ( array( 'post_title', 'post_content', 'post_excerpt', 'post_parent', 'menu_order' ) as $spalte ) {
		$angaben[ 'post:' . $spalte ] = (string) $post->$spalte;
	}
	foreach ( get_object_taxonomies( $post->post_type ) as $tax ) {
		$ids = wp_get_object_terms( $id, $tax, array( 'fields' => 'ids' ) );
		$ids = is_array( $ids ) ? array_map( 'strval', $ids ) : array();
		sort( $ids );
		$angaben[ 'tax:' . $tax ] = $ids;
	}
	$felder = array_unique( array_merge( array( '_thumbnail_id', '_wp_page_template' ), array_keys( get_post_meta( $id ) ?: array() ), array_keys( get_registered_meta_keys( 'post', $post->post_type ) ) ) );
	foreach ( array_filter( $felder, 'ekg_aenderung_feld' ) as $feld ) {
		$werte = array_map( static fn( $w ): string => is_scalar( $w ) || null === $w ? (string) $w : (string) wp_json_encode( $w ), get_post_meta( $id, $feld ) );
		$werte = array_values( array_filter( $werte, 'strlen' ) );
		sort( $werte );
		$angaben[ 'meta:' . $feld ] = '_wp_page_template' === $feld && array( 'default' ) === $werte ? array() : $werte;
	}
	ksort( $angaben );
	return $angaben;
}

function ekg_aenderung_summe( $wert ): string {
	return md5( (string) wp_json_encode( $wert ?: array() ) );
}

/**
 * Was die Arbeitskopie am Original ändert.
 *
 * @return array<string, array{alt:mixed, neu:mixed, doppelt:bool}> „doppelt“ heißt: Diese Angabe wurde inzwischen auch am Original geändert.
 */
function ekg_aenderung_unterschiede( int $kopie ): array {
	$original = ekg_aenderung_original( $kopie );
	if ( ! $original ) {
		return array();
	}
	$basis = (array) get_post_meta( $kopie, '_ekg_aenderung_basis', true );
	$alt   = ekg_aenderung_angaben( $original );
	$neu   = ekg_aenderung_angaben( $kopie );
	$liste = array();
	foreach ( array_keys( $alt + $neu ) as $k ) {
		$a      = $alt[ $k ] ?? array();
		$n      = $neu[ $k ] ?? array();
		$vorher = $basis[ $k ] ?? ekg_aenderung_summe( array() );
		if ( ekg_aenderung_summe( $n ) !== $vorher && ekg_aenderung_summe( $a ) !== ekg_aenderung_summe( $n ) ) {
			$liste[ $k ] = array( 'alt' => $a, 'neu' => $n, 'doppelt' => ekg_aenderung_summe( $a ) !== $vorher );
		}
	}
	return array_intersect_key( $liste, array( 'post:post_title' => 1 ) ) + $liste;   // der Titel zuerst
}

/* ---------- Anlegen ---------- */

/** Führt etwas ohne die HTML-Filter der angemeldeten Person aus. Der Text stand schon so in der Datenbank und soll beim Übertragen gleich bleiben. */
function ekg_ohne_kses( callable $tun ) {
	$aktiv = false !== has_filter( 'content_save_pre', 'wp_filter_post_kses' );
	if ( $aktiv ) {
		kses_remove_filters();
	}
	try {
		return $tun();
	} finally {
		if ( $aktiv ) {
			kses_init_filters();
		}
	}
}

/** Schreibt die Werte eines Feldes. Einzelwerte über update_post_meta(), damit Sperren anderer Plugins gelten. */
function ekg_aenderung_feld_schreiben( int $von, int $nach, string $feld ): void {
	$werte = metadata_exists( 'post', $von, $feld ) ? get_post_meta( $von, $feld ) : array();
	if ( 1 === count( $werte ) && metadata_exists( 'post', $nach, $feld ) && count( get_post_meta( $nach, $feld ) ) < 2 ) {
		update_post_meta( $nach, $feld, wp_slash( $werte[0] ) );
		return;
	}
	delete_post_meta( $nach, $feld );
	foreach ( $werte as $wert ) {
		add_post_meta( $nach, $feld, wp_slash( $wert ) );
	}
}

/** Öffnet die Arbeitskopie zu einem Inhalt. Eine unveränderte wird erneuert, damit niemand mit einem alten Stand beginnt. */
function ekg_aenderung_anlegen( int $original ): int {
	$offen = ekg_offene_aenderung( $original );
	if ( $offen && ( 'pending' === $offen->post_status || ekg_aenderung_unterschiede( $offen->ID ) || wp_check_post_lock( $offen->ID ) ) ) {
		return $offen->ID;
	}
	if ( $offen ) {
		wp_delete_post( $offen->ID, true );
	}
	$post  = get_post( $original );
	$kopie = ekg_ohne_kses( static fn() => wp_insert_post( wp_slash( array(
		'post_type'      => $post->post_type,
		'post_status'    => 'draft',
		'post_title'     => $post->post_title,
		'post_content'   => $post->post_content,
		'post_excerpt'   => $post->post_excerpt,
		'post_parent'    => $post->post_parent,
		'menu_order'     => $post->menu_order,
		'comment_status' => $post->comment_status,
		'ping_status'    => $post->ping_status,
		'post_author'    => get_current_user_id(),
		'meta_input'     => array( '_ekg_aenderung_von' => $original ),
	) ), true ) );
	if ( is_wp_error( $kopie ) ) {
		return 0;
	}
	foreach ( get_object_taxonomies( $post->post_type ) as $tax ) {
		$ids = wp_get_object_terms( $original, $tax, array( 'fields' => 'ids' ) );
		wp_set_object_terms( $kopie, is_array( $ids ) ? $ids : array(), $tax );
	}
	foreach ( array_filter( array_keys( get_post_meta( $original ) ), 'ekg_aenderung_feld' ) as $feld ) {
		ekg_aenderung_feld_schreiben( $original, $kopie, $feld );
	}
	update_post_meta( $kopie, '_ekg_aenderung_basis', array_map( 'ekg_aenderung_summe', ekg_aenderung_angaben( $kopie ) ) );
	return $kopie;
}

add_action( 'admin_action_ekg_aendern', static function (): void {
	$id = (int) ( $_GET['post'] ?? 0 );
	check_admin_referer( 'ekg_aendern_' . $id );
	$kopie = ekg_darf_mit_freigabe_aendern( $id ) ? ekg_aenderung_anlegen( $id ) : 0;
	if ( ! $kopie ) {
		wp_die( 'Diesen Inhalt können Sie nicht ändern.' );
	}
	wp_safe_redirect( admin_url( 'post.php?action=edit&post=' . $kopie ) );
	exit;
} );

/** Alte Links zum Bearbeiten führen nicht in eine Fehlermeldung. Der Knopf dort legt die Kopie an. */
add_action( 'load-post.php', static function (): void {
	$id = 'edit' === ( $_GET['action'] ?? '' ) ? (int) ( $_GET['post'] ?? 0 ) : 0;
	if ( $id && ekg_darf_mit_freigabe_aendern( $id ) ) {
		wp_die(
			'<p>„' . esc_html( get_the_title( $id ) ) . '“ ist schon veröffentlicht. Sie können eine Änderung vorbereiten und zur Freigabe einreichen. Bis dahin bleibt die bisherige Fassung online.</p><p><a class="button" href="' . esc_url( ekg_aendern_url( $id ) ) . '">Änderung vorbereiten</a></p>',
			'Änderung vorbereiten',
			array( 'response' => 200, 'back_link' => true )
		);
	}
} );

/** Geöffnet und nichts geändert: Solche Kopien räumt der Zeitplan nach einem Tag weg. */
add_action( 'ekg_herzschlag', static function (): void {
	$alte = get_posts( array( 'post_type' => ekg_freigabe_typen(), 'post_status' => 'draft', 'numberposts' => 50, 'fields' => 'ids', 'meta_key' => '_ekg_aenderung_von', 'date_query' => array( array( 'column' => 'post_modified', 'before' => '1 day ago' ) ) ) );
	foreach ( $alte as $id ) {
		if ( ekg_aenderung_original( $id ) && ! ekg_aenderung_unterschiede( $id ) ) {
			wp_delete_post( $id, true );
		}
	}
} );

/* ---------- Freigeben ---------- */

/** Überträgt die Änderungen in das Original. Die Kopie räumt der Aufrufer weg. */
function ekg_aenderung_uebernehmen( int $kopie ): bool {
	$original = ekg_aenderung_original( $kopie );
	if ( ! $original ) {
		return false;
	}
	$aenderungen = ekg_aenderung_unterschiede( $kopie );
	$vorher      = get_post( $original );
	$spalten     = array( 'ID' => $original );
	foreach ( $aenderungen as $k => $a ) {
		if ( str_starts_with( $k, 'post:' ) ) {
			$spalten[ substr( $k, 5 ) ] = $a['neu'];
		}
	}
	// Wie im Editor: erst der Inhalt, dann Felder und Zuordnungen, zuletzt der Hinweis an alle anderen, dass gespeichert ist.
	$ergebnis = ekg_ohne_kses( static fn() => wp_update_post( wp_slash( $spalten ), true, false ) );
	if ( is_wp_error( $ergebnis ) ) {
		return false;
	}
	foreach ( $aenderungen as $k => $a ) {
		[ $art, $name ] = explode( ':', $k, 2 );
		if ( 'tax' === $art ) {
			wp_set_object_terms( $original, array_map( 'intval', $a['neu'] ), $name );
		} elseif ( 'meta' === $art ) {
			ekg_aenderung_feld_schreiben( $kopie, $original, $name );
		}
	}
	// Neu hochgeladene Bilder gehören künftig zum Original.
	foreach ( get_posts( array( 'post_type' => 'attachment', 'post_status' => 'any', 'post_parent' => $kopie, 'numberposts' => -1, 'fields' => 'ids' ) ) as $bild ) {
		$GLOBALS['wpdb']->update( $GLOBALS['wpdb']->posts, array( 'post_parent' => $original ), array( 'ID' => $bild ) );
		clean_post_cache( $bild );
	}
	wp_after_insert_post( $original, true, $vorher );

	$empfaenger = get_userdata( (int) get_post_meta( $kopie, '_ekg_eingereicht_von', true ) ?: (int) get_post( $kopie )->post_author );
	if ( $empfaenger && $empfaenger->ID !== get_current_user_id() ) {
		$titel  = html_entity_decode( get_the_title( $original ), ENT_QUOTES, 'UTF-8' );
		$online = 'publish' === get_post_status( $original );
		wp_mail( $empfaenger->user_email, 'Änderung freigegeben: ' . $titel, sprintf( "Ihre Änderung ist freigegeben%s.\n\n%s: %s%s", $online ? ' und jetzt online' : '', ekg_art_name( $vorher->post_type ), $titel, $online ? "\n" . get_permalink( $original ) : '' ) );
	}
	do_action( 'ekg_aenderung_uebernommen', $original, $kopie );
	return true;
}

/** Merkt freigegebene Kopien und löscht sie erst, wenn der Aufruf mit ihnen fertig ist. */
function ekg_aenderung_wegraeumen( int $kopie = 0 ): array {
	static $fertig = array();
	if ( $kopie ) {
		$fertig[ $kopie ] = true;
		return $fertig;
	}
	foreach ( array_keys( $fertig ) as $id ) {
		unset( $fertig[ $id ] );
		wp_delete_post( $id, true );
	}
	return $fertig;
}
add_filter( 'rest_request_after_callbacks', static function ( $antwort ) {
	ekg_aenderung_wegraeumen();
	return $antwort;
} );
add_action( 'shutdown', static fn() => ekg_aenderung_wegraeumen(), 1 );

/** „Veröffentlichen“ an einer Arbeitskopie: Sie selbst geht nie online, sondern wird übernommen. Merkt die Nummer und fragt sie wieder ab. */
function ekg_aenderung_wird_frei( int $kopie, bool $merken = false ): bool {
	static $ids = array();
	$da = isset( $ids[ $kopie ] );
	unset( $ids[ $kopie ] );
	if ( $merken ) {
		$ids[ $kopie ] = true;
	}
	return $da;
}
add_filter( 'wp_insert_post_data', static function ( array $daten, array $roh ): array {
	$id       = (int) ( $roh['ID'] ?? 0 );
	$original = $id ? ekg_aenderung_original( $id ) : 0;
	if ( ! $original ) {
		return $daten;
	}
	$bisher             = get_post( $id );
	$daten['post_name'] = $bisher->post_name;   // Die Adresse bleibt die des Originals.
	if ( in_array( $daten['post_status'], array( 'publish', 'future', 'private' ), true ) ) {
		if ( 'publish' === $daten['post_status'] && current_user_can( 'edit_post', $original ) ) {
			ekg_aenderung_wird_frei( $id, true );
		}
		$daten['post_status'] = in_array( $bisher->post_status, array( 'draft', 'pending' ), true ) ? $bisher->post_status : 'draft';
	}
	return $daten;
}, 20, 2 );
add_action( 'wp_after_insert_post', static function ( int $id ): void {
	if ( ekg_aenderung_wird_frei( $id ) && ekg_aenderung_uebernehmen( $id ) ) {
		ekg_aenderung_wegraeumen( $id );
	}
}, 15 );

/** Klare Meldungen im Editor, bevor etwas gespeichert wird. */
function ekg_aenderung_pruefen( $daten, WP_REST_Request $anfrage ) {
	$original = is_wp_error( $daten ) || empty( $daten->ID ) ? 0 : ekg_aenderung_original( $daten->ID );
	$status   = $daten->post_status ?? '';
	if ( $original && ! empty( $anfrage['slug'] ) && $anfrage['slug'] !== get_post( $daten->ID )->post_name ) {
		return new WP_Error( 'ekg_aenderung', 'Die Titelform und damit die Adresse lässt sich bei einer Änderung nicht mitändern. Bitte das Feld wieder leeren. Die Adresse ändert, wer freigibt, direkt an der veröffentlichten Fassung.', array( 'status' => 400 ) );
	}
	if ( ! $original || ! in_array( $status, array( 'publish', 'future', 'private' ), true ) ) {
		return $daten;
	}
	if ( ! current_user_can( 'edit_post', $original ) ) {
		return new WP_Error( 'ekg_aenderung', 'Diese Änderung kann nur freigeben, wer für den Bereich des veröffentlichten Inhalts zuständig ist.', array( 'status' => 403 ) );
	}
	if ( 'publish' !== $status || ( ! empty( $daten->post_date_gmt ) && strtotime( $daten->post_date_gmt . ' UTC' ) > time() + MINUTE_IN_SECONDS ) ) {
		return new WP_Error( 'ekg_aenderung', 'Eine Änderung lässt sich nur sofort freigeben, nicht planen oder auf „Privat“ stellen. Bitte als Datum „Sofort“ wählen.', array( 'status' => 400 ) );
	}
	return $daten;
}
add_action( 'init', static function (): void {
	foreach ( ekg_freigabe_typen() as $typ ) {
		add_filter( 'rest_pre_insert_' . $typ, 'ekg_aenderung_pruefen', 15, 2 );
		// Daran erkennt der Editor, dass die Änderung übernommen ist.
		add_filter( 'rest_prepare_' . $typ, static function ( WP_REST_Response $antwort, WP_Post $post ): WP_REST_Response {
			if ( current_user_can( 'edit_post', $post->ID ) && ekg_aenderung_original( $post->ID ) ) {
				$antwort->data['ekg_uebernommen'] = metadata_exists( 'post', $post->ID, '_ekg_aenderung_fertig' );
			}
			return $antwort;
		}, 10, 2 );
	}
}, 20 );
add_action( 'ekg_aenderung_uebernommen', static fn( int $original, int $kopie ) => update_post_meta( $kopie, '_ekg_aenderung_fertig', 1 ), 10, 2 );

/** Verwerfen darf eine Arbeitskopie, wer sie bearbeiten darf, auch ohne das Recht, Seiten zu löschen. Sie landet im Papierkorb. */
add_filter( 'map_meta_cap', static function ( array $rechte, string $recht, int $person, array $args ): array {
	return in_array( $recht, array( 'delete_post', 'delete_page' ), true ) && ! empty( $args[0] ) && ekg_aenderung_original( (int) $args[0] ) ? map_meta_cap( 'edit_post', $person, (int) $args[0] ) : $rechte;
}, 20, 4 );

/* ---------- Hinweise in Listen, Leiste und Editor ---------- */

function ekg_aendern_links( array $links, WP_Post $post ): array {
	if ( ekg_darf_mit_freigabe_aendern( $post->ID ) ) {
		$links = array( 'ekg_aendern' => '<a href="' . esc_url( ekg_aendern_url( $post->ID ) ) . '">Ändern (mit Freigabe)</a>' ) + $links;
	} elseif ( ekg_aenderung_original( $post->ID ) ) {
		unset( $links['ekg_kopieren'], $links['ekg_nachricht'] );
		if ( current_user_can( 'edit_post', $post->ID ) ) {
			$links['ekg_pruefen'] = '<a href="' . esc_url( ekg_pruef_url( $post->ID ) ) . '">Was ist neu?</a>';
		}
	}
	return $links;
}
add_filter( 'post_row_actions', 'ekg_aendern_links', 20, 2 );
add_filter( 'page_row_actions', 'ekg_aendern_links', 20, 2 );

add_filter( 'display_post_states', static function ( array $zusatz, WP_Post $post ): array {
	return ekg_aenderung_original( $post->ID ) ? array( 'ekg_aenderung' => 'Änderung an Veröffentlichtem' ) + $zusatz : $zusatz;
}, 10, 2 );

add_action( 'admin_bar_menu', static function ( WP_Admin_Bar $leiste ): void {
	$id = ! is_admin() && is_singular() ? get_queried_object_id() : 0;
	if ( $id && ekg_darf_mit_freigabe_aendern( $id ) ) {
		$leiste->add_node( array( 'id' => 'edit', 'title' => 'Ändern (mit Freigabe)', 'href' => ekg_aendern_url( $id ) ) );
	}
}, 80 );

/** Angaben für den Hinweis im Editor. */
function ekg_aenderung_editor( int $id ): ?array {
	$original = $id ? ekg_aenderung_original( $id ) : 0;
	if ( $original ) {
		$titel = html_entity_decode( get_the_title( $original ), ENT_QUOTES, 'UTF-8' );
		$frei  = current_user_can( 'edit_post', $original );
		return array(
			'kopie'   => true,
			'text'    => 'Das ist eine Änderung an „' . $titel . '“. Online bleibt die bisherige Fassung, bis die Änderung freigegeben ist. '
				. ( $frei ? '„Veröffentlichen“ gibt sie frei.' : 'Wenn Sie fertig sind, oben rechts auf „Zur Überprüfung einreichen“ klicken.' ),
			'links'   => array_values( array_filter( array(
				array( 'label' => 'Was ist neu?', 'url' => ekg_pruef_url( $id ) ),
				'publish' === get_post_status( $original ) ? array( 'label' => 'Bisherige Fassung ansehen', 'url' => get_permalink( $original ) ) : null,
			) ) ),
			'fertig'  => add_query_arg( array( 'ekg_hinweis' => 'freigegeben', 'inhalt' => $original ), ekg_freigabe_url() ),
		);
	}
	$offen = $id && in_array( get_post_status( $id ), array( 'publish', 'future' ), true ) && in_array( get_post_type( $id ), ekg_freigabe_typen(), true ) ? ekg_offene_aenderung( $id ) : null;
	if ( ! $offen || ! ekg_aenderung_unterschiede( $offen->ID ) ) {
		return null;
	}
	$wer = get_userdata( (int) $offen->post_author );
	return array(
		'kopie' => false,
		'text'  => 'Hierzu gibt es eine ' . ( 'pending' === $offen->post_status ? 'Änderung, die auf Freigabe wartet' : 'angefangene Änderung' ) . ( $wer ? ' (von ' . $wer->display_name . ')' : '' ) . '. Was Sie hier speichern, ist sofort online.',
		'links' => array( array( 'label' => 'Änderung ansehen', 'url' => ekg_pruef_url( $offen->ID ) ) ),
	);
}

/** Teilen, Push und Anmeldung hängen am Original. An der Kopie hätten diese Kästen keine Wirkung. */
add_action( 'enqueue_block_editor_assets', static function (): void {
	if ( ekg_aenderung_original( (int) get_the_ID() ) ) {
		foreach ( (array) apply_filters( 'ekg_aenderung_ohne_skripte', array( 'ekg-social-editor', 'ekg-push-editor', 'ekg-anmeldung-editor' ) ) as $skript ) {
			wp_dequeue_script( $skript );
		}
	}
}, 100 );
