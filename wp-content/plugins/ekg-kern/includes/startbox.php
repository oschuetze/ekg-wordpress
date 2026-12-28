<?php
/**
 * Startseiten-Box: ein Kasten für besondere Anlässe, zum Beispiel alle Weihnachtsgottesdienste oder der Beginn einer Anmeldung.
 * Sie erscheint von selbst zwischen „Zeigen von“ und „Zeigen bis“ und bleibt danach als Vorlage für das nächste Jahr in der Liste.
 *
 * Titel = Überschrift, Inhalt = kurzer Text. Das Theme gibt die Boxen über ekg_startboxen_html() aus, über oder unter dem Kirchenfenster.
 * Sie gehören immer zur Kirchengemeinde. Wer nur für andere Bereiche zuständig ist, sieht sie in der Verwaltung nicht.
 */
defined( 'ABSPATH' ) || exit;

const EKG_STARTBOX = 'ekg_startbox';

/** Felder: Name => [ Bezeichnung, Prüfung ]. */
function ekg_startbox_felder(): array {
	return array(
		'ekg_box_von'    => array( 'Zeigen von', 'ekg_datum' ),
		'ekg_box_bis'    => array( 'Zeigen bis', 'ekg_datum' ),
		'ekg_box_knopf'  => array( 'Text des Knopfs', 'sanitize_text_field' ),
		'ekg_box_ziel'   => array( 'Ziel des Knopfs', 'esc_url_raw' ),
		'ekg_box_gd_von' => array( 'Gottesdienste von', 'ekg_datum' ),
		'ekg_box_gd_bis' => array( 'Gottesdienste bis', 'ekg_datum' ),
	);
}

add_action( 'init', static function (): void {
	register_post_type( EKG_STARTBOX, array(
		'labels'            => array(
			'name'               => 'Startseiten-Boxen',
			'singular_name'      => 'Startseiten-Box',
			'add_new'            => 'Neue Box',
			'add_new_item'       => 'Neue Startseiten-Box',
			'edit_item'          => 'Startseiten-Box bearbeiten',
			'all_items'          => 'Alle Boxen',
			'search_items'       => 'Boxen suchen',
			'not_found'          => 'Noch keine Box angelegt',
			'not_found_in_trash' => 'Keine Box im Papierkorb',
		),
		'public'            => false,
		'show_ui'           => true,
		'show_in_admin_bar' => false,
		'show_in_rest'      => true,
		'menu_icon'         => 'dashicons-megaphone',
		'menu_position'     => 21,
		'map_meta_cap'      => true,
		'supports'          => array( 'title', 'editor', 'custom-fields', 'revisions' ),
	) );
	foreach ( ekg_startbox_felder() as $feld => [ , $pruefung ] ) {
		register_post_meta( EKG_STARTBOX, $feld, array(
			'type' => 'string', 'single' => true, 'default' => '', 'show_in_rest' => true,
			'sanitize_callback' => static fn( $wert ): string => (string) $pruefung( is_scalar( $wert ) ? (string) $wert : '' ),
			'auth_callback'     => static fn( $e, $k, $id ) => current_user_can( 'edit_post', $id ),
		) );
	}
}, 9 );

/* ---------- Zuständigkeit ---------- */

function ekg_darf_startbox( int $person ): bool {
	return ekg_darf_bereich( $person, array( EKG_HAUPTBEREICH ) );
}

add_filter( 'map_meta_cap', static function ( array $rechte, string $recht, int $person, array $args ): array {
	return in_array( $recht, array( 'edit_post', 'delete_post', 'publish_post' ), true ) && ! empty( $args[0] ) && EKG_STARTBOX === get_post_type( $args[0] ) && ! ekg_darf_startbox( $person ) ? array( 'do_not_allow' ) : $rechte;
}, 10, 4 );

add_action( 'admin_menu', static function (): void {
	if ( ! ekg_darf_startbox( get_current_user_id() ) ) {
		remove_menu_page( 'edit.php?post_type=' . EKG_STARTBOX );
	}
}, 999 );

/** Vorbereitete Boxen sollen vor ihrem ersten Tag auch über die Schnittstelle niemand lesen, der nicht mitarbeitet. */
add_filter( 'rest_request_before_callbacks', static function ( $antwort, $handler, WP_REST_Request $anfrage ) {
	return str_starts_with( $anfrage->get_route(), '/wp/v2/' . EKG_STARTBOX ) && ! current_user_can( 'edit_posts' ) ? new WP_Error( 'ekg_startbox', 'Dafür ist eine Anmeldung nötig.', array( 'status' => 401 ) ) : $antwort;
}, 10, 3 );

/** Eine Box hat keine eigene Seite. Links in Mails und Meldungen führen zur Startseite. */
add_filter( 'post_type_link', static fn( string $url, WP_Post $post ): string => EKG_STARTBOX === $post->post_type ? home_url( '/' ) : $url, 10, 2 );

/* ---------- Prüfen und Kopieren ---------- */

/** Beim Einreichen und Veröffentlichen müssen die Angaben zusammenpassen. Entwürfe dürfen unvollständig sein. */
add_filter( 'rest_pre_insert_' . EKG_STARTBOX, static function ( $daten, WP_REST_Request $anfrage ) {
	if ( is_wp_error( $daten ) ) {
		return $daten;
	}
	if ( ! ekg_darf_startbox( get_current_user_id() ) ) {
		return new WP_Error( 'ekg_startbox', 'Startseiten-Boxen gehören zur Kirchengemeinde. Dafür haben Sie keine Berechtigung.', array( 'status' => 403 ) );
	}
	$id = (int) ( $daten->ID ?? 0 );
	if ( ! in_array( $daten->post_status ?? get_post_status( $id ), array( 'publish', 'future', 'pending' ), true ) ) {
		return $daten;
	}
	$meta   = (array) ( $anfrage['meta'] ?? array() );
	$wert   = static fn( string $feld ): string => trim( (string) ( $meta[ $feld ] ?? ( $id ? get_post_meta( $id, $feld, true ) : '' ) ) );
	$fehler = '';
	if ( ! ekg_datum( $wert( 'ekg_box_bis' ) ) ) {
		$fehler = 'Bitte „Zeigen bis“ ausfüllen, damit die Box wieder von der Startseite verschwindet.';
	} elseif ( $wert( 'ekg_box_von' ) > $wert( 'ekg_box_bis' ) ) {
		$fehler = '„Zeigen bis“ liegt vor „Zeigen von“. Bitte die beiden Tage prüfen.';
	} elseif ( ( '' === $wert( 'ekg_box_knopf' ) ) !== ( '' === $wert( 'ekg_box_ziel' ) ) ) {
		$fehler = 'Der Knopf braucht einen Text und ein Ziel. Ohne Knopf bitte beide Felder leeren.';
	} elseif ( ( '' === $wert( 'ekg_box_gd_von' ) ) !== ( '' === $wert( 'ekg_box_gd_bis' ) ) || $wert( 'ekg_box_gd_von' ) > $wert( 'ekg_box_gd_bis' ) ) {
		$fehler = 'Für die Gottesdienste bitte den ersten und den letzten Tag angeben. Ohne Gottesdienste beide Felder leeren.';
	}
	return $fehler ? new WP_Error( 'ekg_startbox', $fehler, array( 'status' => 400 ) ) : $daten;
}, 10, 2 );

/** Text und Beschriftung des Knopfs kommen mit. Tage und Ziel gelten nur für das alte Jahr und bleiben leer. */
add_action( 'ekg_kopiert', static function ( int $neu ): void {
	if ( EKG_STARTBOX === get_post_type( $neu ) ) {
		foreach ( array_diff( array_keys( ekg_startbox_felder() ), array( 'ekg_box_knopf' ) ) as $feld ) {
			delete_post_meta( $neu, $feld );
		}
	}
} );

add_filter( 'ekg_feldnamen', static function ( array $namen ): array {
	foreach ( ekg_startbox_felder() as $feld => [ $name, $pruefung ] ) {
		$namen[ $feld ] = array( $name, 'ekg_datum' === $pruefung ? static fn( string $w ): string => ekg_datum_text( $w ) : null );
	}
	return $namen;
} );

/** Nur Überschriften, Absätze, Listen und Tabellen: Die Box soll kurz bleiben. */
add_filter( 'ekg_bloecke', static fn( array $bloecke, string $typ ): array => EKG_STARTBOX === $typ ? array( 'core/paragraph', 'core/heading', 'core/list', 'core/list-item', 'core/table' ) : $bloecke, 10, 2 );

/* ---------- Ausgabe ---------- */

/** Adresse der Startseite, auf der diese Box schon vor ihrem ersten Tag zu sehen ist. Das gilt nur für Personen, die sie bearbeiten dürfen. */
function ekg_startbox_probe_url( int $id ): string {
	return add_query_arg( 'startbox', $id, home_url( '/' ) );
}

/** Nummer der Box, die gerade jemand Berechtigtes vorab ansieht, sonst 0. */
function ekg_startbox_probe(): int {
	$probe = absint( is_scalar( $_GET['startbox'] ?? null ) ? $_GET['startbox'] : 0 );
	return $probe && EKG_STARTBOX === get_post_type( $probe ) && current_user_can( 'edit_post', $probe ) ? $probe : 0;
}

/** Boxen, die heute zu sehen sind. Was zuerst abläuft, steht vorn. @return WP_Post[] */
function ekg_startboxen(): array {
	$probe = ekg_startbox_probe();
	if ( $probe ) {
		return array( get_post( $probe ) );
	}
	$heute = ekg_heute();
	return array_values( array_filter( get_posts( array(
		'post_type'   => EKG_STARTBOX,
		'numberposts' => -1,
		'meta_key'    => 'ekg_box_bis',
		'orderby'     => 'meta_value',
		'order'       => 'ASC',
		'meta_query'  => array( array( 'key' => 'ekg_box_bis', 'value' => $heute, 'compare' => '>=' ) ),
	) ), static fn( WP_Post $p ): bool => (string) get_post_meta( $p->ID, 'ekg_box_von', true ) <= $heute ) );
}

/**
 * Gottesdienste eines Zeitraums aus dem Kalender, nach Tagen. Vergangene Tage fallen weg, außer mit $alle.
 * Ein Gottesdienst um Mitternacht steht beim Abend davor, an Heiligabend also nicht unter dem 25. Dezember.
 *
 * @return array<string, array<int, array{termin:array, uhr:string}>> Tag => Einträge
 */
function ekg_startbox_gottesdienste( string $von, string $bis, bool $alle = false ): array {
	if ( ! $von || ! $bis || ! function_exists( 'ekg_termine_liste' ) ) {
		return array();
	}
	$tage   = array();
	$danach = date_create_immutable( $bis )->modify( '+1 day' )->format( 'Y-m-d' );
	foreach ( ekg_termine_liste( array( 'art' => 'gottesdienst', 'bereich' => EKG_HAUPTBEREICH, 'von' => $von, 'bis' => $danach . ' 00:00:00', 'anzahl' => 60 ) ) as $t ) {
		$tag = substr( $t['beginn'], 0, 10 );
		$uhr = ekg_termin_uhr( $t );
		if ( str_ends_with( $t['beginn'], 'T00:00' ) && ! get_post_meta( $t['id'], 'ekg_ganztags', true ) ) {
			$tag = date_create_immutable( $tag )->modify( '-1 day' )->format( 'Y-m-d' );
			$uhr = "0.00\u{a0}Uhr" === $uhr ? "24.00\u{a0}Uhr" : $uhr;
		}
		if ( $tag >= ( $alle ? $von : max( $von, ekg_heute() ) ) && $tag <= $bis ) {
			$tage[ $tag ][] = array( 'termin' => $t, 'uhr' => $uhr );
		}
	}
	foreach ( $tage as &$eintraege ) {   // Mitternacht gehört ans Ende des Abends
		usort( $eintraege, static fn( array $a, array $b ): int => $a['termin']['beginn'] <=> $b['termin']['beginn'] );
	}
	return $tage;
}

function ekg_startbox_html( WP_Post $p ): string {
	$m     = static fn( string $feld ): string => (string) get_post_meta( $p->ID, $feld, true );
	$knopf = $m( 'ekg_box_knopf' ) && $m( 'ekg_box_ziel' ) ? '<p class="startbox-knopf"><a class="btn" href="' . esc_url( $m( 'ekg_box_ziel' ) ) . '">' . esc_html( $m( 'ekg_box_knopf' ) ) . '</a></p>' : '';
	$tage  = '';
	foreach ( ekg_startbox_gottesdienste( $m( 'ekg_box_gd_von' ), $m( 'ekg_box_gd_bis' ), $p->ID === ekg_startbox_probe() ) as $tag => $eintraege ) {
		$tage .= '<div><h3>' . esc_html( ekg_datum_text( $tag, 'l, j. F' ) ) . '</h3><ul>';
		foreach ( $eintraege as $e ) {
			$tage .= '<li><span class="uhr">' . esc_html( $e['uhr'] ) . '</span> <a href="' . esc_url( ekg_termin_url( $e['termin'] ) ) . '">' . ekg_titel_html( $e['termin']['id'] ) . '</a></li>';
		}
		$tage .= '</ul></div>';
	}
	return '<section class="startbox" aria-labelledby="startbox-' . $p->ID . '"><div class="startbox-kopf"><div class="startbox-text"><h2 id="startbox-' . $p->ID . '">' . esc_html( html_entity_decode( get_the_title( $p ), ENT_QUOTES | ENT_HTML5, 'UTF-8' ) ) . '</h2>'
		. wp_kses_post( do_blocks( $p->post_content ) ) . '</div>' . $knopf . '</div>' . ( $tage ? '<div class="startbox-tage">' . $tage . '</div>' : '' ) . '</section>';
}

/** Alle heutigen Boxen, wenn sie laut Einstellung an diesen Platz gehören. */
function ekg_startboxen_html( string $platz ): string {
	return $platz === ekg_startbox_platz() ? implode( '', array_map( 'ekg_startbox_html', ekg_startboxen() ) ) : '';
}

/* ---------- Gemeinde > Einrichtung: Platz auf der Startseite ---------- */

function ekg_startbox_plaetze(): array {
	return array(
		'oben'  => array( 'Ganz oben', 'Direkt unter dem Menü, über „Nächster Gottesdienst“. Auch am Handy sofort zu sehen.' ),
		'unten' => array( 'Unter dem Kirchenfenster', 'Nach „Nächster Gottesdienst“ und den besonderen Veranstaltungen. Am Handy muss man dafür scrollen.' ),
	);
}

function ekg_startbox_platz(): string {
	$platz = get_option( 'ekg_startbox_platz', 'oben' );
	return is_string( $platz ) && isset( ekg_startbox_plaetze()[ $platz ] ) ? $platz : 'oben';
}

add_action( 'ekg_einrichtung', static function (): void {
	echo '<h2 id="startbox">Startseiten-Box</h2><p>Kasten für besondere Anlässe, zum Beispiel alle Weihnachtsgottesdienste. <a href="' . esc_url( admin_url( 'edit.php?post_type=' . EKG_STARTBOX ) ) . '">Boxen verwalten</a></p><form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="ekg_startbox_platz">';
	wp_nonce_field( 'ekg_startbox_platz' );
	echo '<fieldset><legend><strong>Wo steht die Box auf der Startseite?</strong></legend>';
	foreach ( ekg_startbox_plaetze() as $platz => [ $name, $text ] ) {
		printf( '<p><label><input type="radio" name="platz" value="%s" %s> %s</label><br><span class="description" style="margin-left:1.8em">%s</span></p>', esc_attr( $platz ), checked( $platz, ekg_startbox_platz(), false ), esc_html( $name ), esc_html( $text ) );
	}
	echo '</fieldset>';
	submit_button( 'Platz speichern', 'secondary' );
	echo '</form>';
}, 5 );

add_action( 'admin_post_ekg_startbox_platz', static function (): void {
	check_admin_referer( 'ekg_startbox_platz' );
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( 'Keine Berechtigung.' );
	}
	$platz = sanitize_key( $_POST['platz'] ?? '' );
	if ( isset( ekg_startbox_plaetze()[ $platz ] ) ) {
		update_option( 'ekg_startbox_platz', $platz );
		do_action( 'ekg_anzeige_geaendert' );
	}
	ekg_zurueck( 'ekg-einrichtung' );
} );

/* ---------- Liste in der Verwaltung ---------- */

/** Stand einer Box in Worten. */
function ekg_startbox_stand( int $id ): string {
	if ( 'publish' !== get_post_status( $id ) ) {
		return 'noch nicht veröffentlicht';
	}
	$von = (string) get_post_meta( $id, 'ekg_box_von', true );
	$bis = (string) get_post_meta( $id, 'ekg_box_bis', true );
	if ( ! $bis || $bis < ekg_heute() ) {
		return 'abgelaufen';
	}
	return $von > ekg_heute() ? 'kommt noch' : 'auf der Startseite';
}

add_filter( 'manage_' . EKG_STARTBOX . '_posts_columns', static fn( array $s ): array => array( 'cb' => $s['cb'] ?? '', 'title' => 'Titel', 'ekg_zeitraum' => 'Zeigen', 'ekg_stand' => 'Stand' ) );
add_action( 'manage_' . EKG_STARTBOX . '_posts_custom_column', static function ( string $spalte, int $id ): void {
	if ( 'ekg_stand' === $spalte ) {
		echo esc_html( ekg_startbox_stand( $id ) );
	} elseif ( 'ekg_zeitraum' === $spalte ) {
		$von = (string) get_post_meta( $id, 'ekg_box_von', true );
		$bis = (string) get_post_meta( $id, 'ekg_box_bis', true );
		echo esc_html( trim( ( $von ? ekg_datum_text( $von ) : '' ) . ( $bis ? ' bis ' . ekg_datum_text( $bis ) : '' ) ) ?: '—' );
	}
}, 10, 2 );
add_filter( 'post_row_actions', static function ( array $links, WP_Post $post ): array {
	if ( EKG_STARTBOX === $post->post_type ) {
		unset( $links['inline hide-if-no-js'] );   // dort fehlen die Tage
		if ( 'trash' !== $post->post_status && current_user_can( 'edit_post', $post->ID ) ) {
			$links['ekg_probe'] = '<a href="' . esc_url( ekg_startbox_probe_url( $post->ID ) ) . '">Auf der Startseite ansehen</a>';
		}
	}
	return $links;
}, 20, 2 );
