<?php
/**
 * Was Claude lesen kann: die veröffentlichte Website und die eigenen Entwürfe der verbundenen Person, mit ihren Zusammenhängen.
 * Nie dabei: Passwortgeschütztes, Verborgenes, Entwürfe anderer, Ansprechpartner, Newsletter-Adressen, Konten. Von Anmeldungen nur Zahlen.
 */
defined( 'ABSPATH' ) || exit;

/** Kürzel für Claude => Inhaltstyp. */
function ekg_claude_typen(): array {
	return array_filter( array( 'nachricht' => 'post', 'termin' => 'veranstaltung', 'seite' => 'page', 'startbox' => 'ekg_startbox', 'gemeindebrief' => 'gemeindebrief' ), 'post_type_exists' );
}

/** Was Claude neu anlegen kann. Eine Ausgabe des Gemeindebriefs entsteht aus dem PDF und deshalb nur im Editor. */
function ekg_claude_typen_neu(): array {
	return array_diff_key( ekg_claude_typen(), array( 'gemeindebrief' => 1 ) );
}

/** Angaben einer Startseiten-Box für Claude => Feld in EKG Kern. */
const EKG_CLAUDE_STARTBOX = array(
	'zeigen_von'        => 'ekg_box_von',
	'zeigen_bis'        => 'ekg_box_bis',
	'knopf_text'        => 'ekg_box_knopf',
	'knopf_ziel'        => 'ekg_box_ziel',
	'gottesdienste_von' => 'ekg_box_gd_von',
	'gottesdienste_bis' => 'ekg_box_gd_bis',
);

function ekg_claude_ist_startbox( WP_Post $p ): bool {
	return 'ekg_startbox' === $p->post_type;
}

function ekg_claude_ist_eigener( WP_Post $p ): bool {
	return get_current_user_id() === (int) $p->post_author && in_array( $p->post_status, array( 'draft', 'pending', 'future' ), true ) && current_user_can( 'edit_post', $p->ID );
}

function ekg_claude_lesbar( WP_Post $p ): bool {
	// Boxen stehen auch vor ihrem ersten und nach ihrem letzten Tag auf „veröffentlicht“, deshalb nur für Zuständige.
	return in_array( $p->post_type, ekg_claude_typen(), true ) && '' === $p->post_password
		&& ( ! ekg_claude_ist_startbox( $p ) || ekg_darf_startbox( get_current_user_id() ) )
		&& ( ekg_claude_ist_eigener( $p ) || ( 'publish' === $p->post_status && ! get_post_meta( $p->ID, 'ekg_ausgeblendet', true ) ) );
}

/** @throws EKG_Claude_Fehler */
function ekg_claude_inhalt( int $id ): WP_Post {
	$p = get_post( $id );
	if ( ! $p || ! ekg_claude_lesbar( $p ) ) {
		throw new EKG_Claude_Fehler( "Der Inhalt $id ist nicht vorhanden oder nicht öffentlich." );
	}
	return $p;
}

function ekg_claude_titel( WP_Post $p ): string {
	return html_entity_decode( get_the_title( $p ), ENT_QUOTES, 'UTF-8' ) ?: 'Ohne Titel';
}

function ekg_claude_bereichname( string $slug ): string {
	return html_entity_decode( ekg_bereich_daten( $slug )['name'], ENT_QUOTES, 'UTF-8' ) ?: $slug;
}

/** Was im Text fehlt. Seiten ganz ohne Text füllt oft das Theme, zum Beispiel die Startseite. */
function ekg_claude_luecke( WP_Post $p ): string {
	if ( '' === trim( $p->post_content ) ) {
		return 'ohne eigenen Text';
	}
	$ohne = preg_replace( '~<span class="platzhalter">.*?</span>~s', '', $p->post_content, -1, $anzahl );
	return ! $anzahl ? '' : ( '' === trim( wp_strip_all_tags( $ohne ) ) ? 'noch leer' : 'einzelne Angaben fehlen' );
}

function ekg_claude_status( WP_Post $p ): string {
	$original = ekg_aenderung_original( $p->ID );
	return ( $original ? 'Änderung an [' . $original . '], ' : '' ) . array( 'publish' => 'online', 'draft' => 'Entwurf', 'pending' => 'wartet auf Freigabe', 'future' => 'geplant' )[ $p->post_status ];
}

/** Eine Zeile: Nummer, Titel, Adresse und was sonst zum Einordnen nötig ist. */
function ekg_claude_zeile( WP_Post $p, string $zusatz = '' ): string {
	$pfad = 'publish' === $p->post_status ? ( ekg_claude_ist_startbox( $p ) ? 'Startseiten-Box, ' . ekg_startbox_stand( $p->ID ) : (string) wp_parse_url( get_permalink( $p ), PHP_URL_PATH ) ) : ekg_claude_status( $p );
	return '[' . $p->ID . '] ' . ekg_claude_titel( $p ) . ' (' . $pfad . ')' . ( '' === $zusatz ? '' : ', ' . $zusatz );
}

function ekg_claude_auszug( WP_Post $p, int $woerter = 30 ): string {
	return wp_trim_words( '' !== $p->post_excerpt ? $p->post_excerpt : ekg_claude_klartext( strip_shortcodes( excerpt_remove_blocks( $p->post_content ) ) ), $woerter, ' …' );
}

function ekg_claude_termin_zeile( array $t ): string {
	$p = get_post( $t['id'] );
	return ekg_datum_text( $t['beginn'], 'D, j. F Y' ) . ( get_post_meta( $p->ID, 'ekg_ganztags', true ) ? '' : ', ' . ekg_uhr( substr( $t['beginn'], 11 ) ) . ( $t['ende'] ? ' bis ' . ( substr( $t['ende'], 0, 10 ) === substr( $t['beginn'], 0, 10 ) ? '' : ekg_datum_text( $t['ende'], 'D, j. F, ' ) ) . ekg_uhr( substr( $t['ende'], 11 ) ) : '' ) . ' Uhr' )
		. ': ' . ekg_claude_zeile( $p, implode( ', ', array_filter( array( ekg_termin_ort( $p->ID ), ekg_claude_bereichname( ekg_bereich_von( $p->ID ) ), get_post_meta( $p->ID, 'ekg_abgesagt', true ) ? 'ABGESAGT' : '' ) ) ) );
}

/** @return WP_Post[] offene Vorschläge und Entwürfe der verbundenen Person */
function ekg_claude_eigene(): array {
	return array_filter( get_posts( array( 'post_type' => array_values( ekg_claude_typen() ), 'post_status' => array( 'draft', 'pending', 'future' ), 'author' => get_current_user_id(), 'numberposts' => 30, 'orderby' => 'modified' ) ), 'ekg_claude_lesbar' );
}

/** Prüfsumme von Text und Angaben. Ohne sie nimmt aenderung_vorschlagen nichts an, so geht keine Änderung verloren, die inzwischen dazukam. */
function ekg_claude_stand( WP_Post $p ): string {
	return substr( md5( wp_json_encode( array( $p->ID, $p->post_title, $p->post_content, $p->post_excerpt, ekg_claude_angaben_zeilen( $p ) ) ) ), 0, 10 );
}

/** Die Fassung, an der weitergearbeitet wird: die eigene offene Änderung, sonst der Inhalt selbst. @return array{0:WP_Post, 1:WP_Post} Original und Arbeitsfassung */
function ekg_claude_fassung( int $id ): array {
	$p        = ekg_claude_inhalt( $id );
	$original = ekg_aenderung_original( $p->ID );
	if ( $original ) {
		return array( ekg_claude_inhalt( $original ), $p );
	}
	$offen = 'publish' === $p->post_status ? ekg_offene_aenderung( $p->ID ) : null;
	return array( $p, $offen && ekg_claude_ist_eigener( $offen ) && ekg_aenderung_unterschiede( $offen->ID ) ? $offen : $p );
}

/* ---------- Werkzeuge ---------- */

function ekg_claude_werkzeuge_lesen(): array {
	$bereiche = array( 'type' => 'string', 'enum' => array_keys( ekg_bereich_namen() ), 'description' => 'Nur dieser Bereich. Ohne Angabe alle.' );
	$datum    = array( 'type' => 'string', 'pattern' => '^\d{4}-\d{2}-\d{2}$' );
	$w        = array(
		'website_ueberblick' => array(
			'titel'   => 'Überblick über die Website',
			'text'    => 'Bereiche mit Kontakt und Öffnungszeiten, alle Seiten als Baum, neueste Nachrichten, nächste Termine und die eigenen offenen Vorschläge. Immer zuerst aufrufen.',
			'angaben' => array(),
			'tun'     => 'ekg_claude_ueberblick',
		),
		'inhalte_suchen'     => array(
			'titel'   => 'Inhalte suchen',
			'text'    => 'Sucht in Titel und Text von Seiten, Nachrichten, Terminen, Startseiten-Boxen und Gemeindebriefen (dort nur die Einleitung, nicht das PDF). Auch vor dem Verfassen nutzen, um Doppeltes und Zusammenhänge zu finden. Ohne Suchwort die neuesten zuerst.',
			'angaben' => array(
				'suche'   => array( 'type' => 'string', 'maxLength' => 200, 'description' => 'Ein oder mehrere Wörter, alle müssen vorkommen. Lieber ein kurzer Wortstamm.' ),
				'art'     => array( 'type' => 'string', 'enum' => array_keys( ekg_claude_typen() ) ),
				'bereich' => $bereiche,
				'seite'   => array( 'type' => 'integer', 'minimum' => 1, 'description' => 'Zum Weiterblättern, je 20 Treffer.' ),
			),
			'tun'     => 'ekg_claude_suchen',
		),
		'inhalt_lesen'       => array(
			'titel'   => 'Inhalt lesen',
			'text'    => 'Vollständiger Text mit allen Angaben (Kategorien, Bereich, Fristen, bei Terminen auch Ort, Wiederholung und Gottesdienst) und Zusammenhängen: übergeordnete Seite, Unterseiten, zugeordnete Nachrichten und Termine, Links hinein und hinaus. Liefert auch „stand“, den aenderung_vorschlagen braucht.',
			'angaben' => array( 'id' => array( 'type' => 'integer', 'description' => 'Nummer in eckigen Klammern' ) ),
			'pflicht' => array( 'id' ),
			'tun'     => 'ekg_claude_lesen',
		),
		'termine_lesen'      => array(
			'titel'   => 'Termine lesen',
			'text'    => 'Einzelne Termine in einem Zeitraum, auch aus Wiederholungen, der früheste zuerst.',
			'angaben' => array( 'von' => $datum + array( 'description' => 'JJJJ-MM-TT, ohne Angabe ab jetzt' ), 'bis' => $datum, 'bereich' => $bereiche, 'suche' => array( 'type' => 'string', 'maxLength' => 200 ) ),
			'tun'     => 'ekg_claude_termine',
		),
	);
	if ( ! function_exists( 'ekg_termine_liste' ) ) {
		unset( $w['termine_lesen'] );
	}
	return array_map( static fn( array $x ): array => $x + array( 'pflicht' => array(), 'liest' => true ), $w );
}

function ekg_claude_ueberblick(): string {
	$z   = array( '# ' . html_entity_decode( get_bloginfo( 'name' ), ENT_QUOTES, 'UTF-8' ) . ', ' . home_url( '/' ), 'Heute ist ' . ekg_datum_text( ekg_heute(), 'l, j. F Y' ) . '.' );
	$ich = wp_get_current_user();
	$z[] = 'Verbunden: ' . $ich->display_name . ', zuständig für ' . implode( ', ', array_map( 'ekg_claude_bereichname', ekg_bereiche_der_person( $ich->ID ) ) ) . '.';

	$z[] = "\n## Bereiche\nNachrichten und Termine gehören zu genau einem Bereich und erscheinen nur dort.";
	foreach ( ekg_bereich_namen() as $slug => $name ) {
		$d      = ekg_bereich_daten( $slug );
		$zeiten = str_replace( "\n", '; ', ekg_vergleichstext( ekg_oeffnungszeiten_html( $slug, true ) ) );
		$z[]    = "- $name (Kürzel $slug): " . implode( ', ', array_filter( array( $d['strasse'], trim( $d['plz'] . ' ' . $d['ort'] ), $d['telefon'], $d['mail'], $zeiten ? 'Öffnungszeiten: ' . $zeiten : '' ) ) );
	}

	$z[]     = "\n## Seiten\nAufbau: [Nummer] Titel (Adresse). „noch leer“ heißt, dort fehlt der Text. „ohne eigenen Text“ heißt, die Seite zeigt nur, was das Theme einsetzt, zum Beispiel Listen.";
	$kinder  = array();
	foreach ( array_filter( get_posts( array( 'post_type' => 'page', 'numberposts' => -1, 'orderby' => 'menu_order title', 'order' => 'ASC' ) ), 'ekg_claude_lesbar' ) as $p ) {
		$kinder[ $p->post_parent ][] = $p;
	}
	$da   = array_flip( array_map( static fn( $p ) => $p->ID, array_merge( ...array_values( $kinder ) ?: array( array() ) ) ) );
	$baum = static function ( int $eltern, int $tiefe ) use ( &$baum, &$z, $kinder ): void {
		foreach ( $kinder[ $eltern ] ?? array() as $p ) {
			$bereich = ekg_bereich_von( $p->ID );
			$z[]     = str_repeat( '  ', $tiefe ) . '- ' . ekg_claude_zeile( $p, implode( ', ', array_filter( array( 0 === $tiefe && EKG_HAUPTBEREICH !== $bereich ? 'Bereich ' . ekg_claude_bereichname( $bereich ) : '', ekg_claude_luecke( $p ) ) ) ) );
			$baum( $p->ID, $tiefe + 1 );
		}
	};
	foreach ( array_keys( $kinder ) as $eltern ) {
		if ( ! isset( $da[ $eltern ] ) ) {   // oberste Ebene und Seiten, deren übergeordnete Seite nicht öffentlich ist
			$baum( $eltern, 0 );
		}
	}

	$z[] = "\n## Neueste Nachrichten";
	foreach ( array_filter( get_posts( array( 'numberposts' => 12 ) ), 'ekg_claude_lesbar' ) as $p ) {
		$z[] = '- ' . get_the_date( 'j. F Y', $p ) . ': ' . ekg_claude_zeile( $p, ekg_claude_bereichname( ekg_bereich_von( $p->ID ) ) );
	}
	if ( function_exists( 'ekg_termine_liste' ) ) {
		$z[] = "\n## Nächste Termine (jede Wiederholung nur einmal)";
		foreach ( ekg_claude_termine_filtern( array( 'anzahl' => 15, 'einmal' => true ) ) as $t ) {
			$z[] = '- ' . ekg_claude_termin_zeile( $t );
		}
	}
	$boxen = post_type_exists( 'ekg_startbox' ) ? array_filter( get_posts( array( 'post_type' => 'ekg_startbox', 'numberposts' => 15 ) ), 'ekg_claude_lesbar' ) : array();
	if ( $boxen ) {
		$z[] = "\n## Startseiten-Boxen\nZeitweise Kästen auf der Startseite für besondere Anlässe. Abgelaufene dienen als Vorlage für das nächste Jahr.";
		foreach ( $boxen as $p ) {
			$z[] = '- ' . ekg_claude_zeile( $p );
		}
	}
	$briefe = post_type_exists( 'gemeindebrief' ) ? array_filter( get_posts( array( 'post_type' => 'gemeindebrief', 'numberposts' => 4, 'meta_key' => 'ekg_ausgabe', 'orderby' => 'meta_value', 'order' => 'DESC' ) ), 'ekg_claude_lesbar' ) : array();
	if ( $briefe ) {
		$z[] = "\n## Neueste Gemeindebriefe\nAuf der Website steht je Ausgabe die Einleitung, das ganze Heft ist ein PDF. Ältere mit inhalte_suchen und art=gemeindebrief.";
		foreach ( $briefe as $p ) {
			$z[] = '- ' . ekg_claude_zeile( $p );
		}
	}
	$eigene = ekg_claude_eigene();
	$z[]    = "\n## Eigene Entwürfe und offene Vorschläge";
	foreach ( $eigene as $p ) {
		$z[] = '- ' . ekg_claude_zeile( $p );
	}
	$vorschlaege = array_filter( ekg_claude_vorschlaege(), static fn( array $v ): bool => get_current_user_id() === $v['autor'] );
	foreach ( $vorschlaege as $v ) {
		$z[] = '- ' . ekg_claude_arten()[ $v['art'] ]['name'] . ': ' . ekg_claude_vorschlag_titel( $v ) . ' (wartet auf Freigabe)';
	}
	if ( ! $eigene && ! $vorschlaege ) {
		$z[] = 'Keine.';
	}
	$z[] = "\nNicht enthalten: Ansprechpartner mit ihren Kontaktdaten, Newsletter, Inhalte mit Passwort und wer sich zu etwas angemeldet hat.";
	return implode( "\n", $z );
}

function ekg_claude_termine_filtern( array $f ): array {
	return array_values( array_filter( ekg_termine_liste( $f ), static fn( array $t ): bool => ekg_claude_lesbar( get_post( $t['id'] ) ) ) );
}

function ekg_claude_suchen( array $a ): string {
	$typen = ekg_claude_typen();
	$basis = array(
		'post_type'           => isset( $a['art'] ) ? $typen[ $a['art'] ] : array_values( $typen ),
		's'                   => $a['suche'] ?? '',
		'has_password'        => false,
		'ignore_sticky_posts' => true,
		'suppress_filters'    => false,
		'ekg_bereich'         => $a['bereich'] ?? '',
	);
	$seite  = $a['seite'] ?? 1;
	$suche  = new WP_Query( $basis + array( 'post_status' => 'publish', 'posts_per_page' => 20, 'paged' => $seite ) );
	$posts  = $suche->posts;
	if ( 1 === $seite ) {
		$posts = array_merge( get_posts( $basis + array( 'post_status' => array( 'draft', 'pending', 'future' ), 'author' => get_current_user_id(), 'numberposts' => 10 ) ), $posts );
	}
	$z = array();
	foreach ( array_filter( $posts, 'ekg_claude_lesbar' ) as $p ) {
		$art  = ucfirst( (string) array_search( $p->post_type, $typen, true ) );
		$wann = 'veranstaltung' === $p->post_type ? ekg_datum_text( (string) get_post_meta( $p->ID, 'ekg_beginn', true ) ) : ( 'post' === $p->post_type ? get_the_date( 'j. F Y', $p ) : '' );
		$z[]  = "- $art " . ekg_claude_zeile( $p, implode( ', ', array_filter( array( $wann, ekg_claude_bereichname( ekg_bereich_von( $p->ID ) ) ) ) ) ) . "\n  " . ( in_array( ekg_claude_luecke( $p ), array( '', 'einzelne Angaben fehlen' ), true ) ? ekg_claude_auszug( $p ) : ekg_claude_luecke( $p ) );
	}
	if ( ! $z ) {
		return 'Nichts gefunden.';
	}
	return implode( "\n", $z ) . ( $suche->max_num_pages > $seite ? "\n\nWeitere Treffer mit seite=" . ( $seite + 1 ) . '.' : '' );
}

function ekg_claude_termine( array $a ): string {
	$termine = ekg_claude_termine_filtern( array_filter( $a, static fn( $w ) => '' !== $w ) + array( 'anzahl' => 60 ) );
	return $termine ? implode( "\n", array_map( static fn( $t ) => '- ' . ekg_claude_termin_zeile( $t ), $termine ) ) . ( 60 <= count( $termine ) ? "\n\nHöchstens 60 Termine. Für mehr den Zeitraum verschieben." : '' ) : 'Keine Termine in diesem Zeitraum.';
}

/** @return WP_Post[] veröffentlichte Inhalte, deren Text auf diesen verweist */
function ekg_claude_links_hierher( WP_Post $p ): array {
	global $wpdb;
	if ( 'publish' !== $p->post_status || ekg_claude_ist_startbox( $p ) || (int) get_option( 'page_on_front' ) === $p->ID ) {
		return array();
	}
	$pfad = $wpdb->esc_like( (string) wp_parse_url( get_permalink( $p ), PHP_URL_PATH ) );
	$host = $wpdb->esc_like( home_url() );
	$ids  = $wpdb->get_col( $wpdb->prepare(
		"SELECT ID FROM $wpdb->posts WHERE post_status = 'publish' AND ID <> %d AND ( post_content LIKE %s OR post_content LIKE %s ) ORDER BY post_modified DESC LIMIT 30",
		$p->ID, '%href="' . $pfad . '"%', '%href="' . $host . $pfad . '"%'
	) );
	return array_filter( array_map( 'get_post', $ids ), 'ekg_claude_lesbar' );
}

/** Zusammenhänge eines Inhalts als Überschrift => Zeilen. */
function ekg_claude_zusammenhaenge( WP_Post $p ): array {
	$zeilen = static fn( array $posts ): array => array_map( 'ekg_claude_zeile', array_values( array_filter( $posts, static fn( $x ) => $x && ekg_claude_lesbar( $x ) ) ) );
	$k      = array();
	if ( 'page' === $p->post_type ) {
		$seiten = array( 'post_type' => 'page', 'numberposts' => 60, 'orderby' => 'menu_order title', 'order' => 'ASC' );
		$k['Übergeordnete Seite']       = $p->post_parent ? $zeilen( array( get_post( $p->post_parent ) ) ) : array();
		$k['Unterseiten']               = $zeilen( get_posts( $seiten + array( 'post_parent' => $p->ID ) ) );
		$k['Seiten daneben']            = $p->post_parent ? $zeilen( get_posts( $seiten + array( 'post_parent' => $p->post_parent, 'exclude' => array( $p->ID ) ) ) ) : array();
		$k['Nachrichten zu dieser Seite'] = $zeilen( ekg_nachrichten_zu( $p->ID, 15 ) );
		if ( function_exists( 'ekg_termine_liste' ) ) {
			$k['Nächste Termine zu dieser Seite'] = array_map( 'ekg_claude_termin_zeile', ekg_claude_termine_filtern( array( 'seite' => $p->ID, 'anzahl' => 15, 'einmal' => true ) ) );
		}
	} else {
		$k['Gehört zu Seite'] = $zeilen( ekg_seiten_zu( $p->ID ) );
	}
	$k['Hierher verlinken'] = $zeilen( ekg_claude_links_hierher( $p ) );
	return array_filter( $k );
}

function ekg_claude_lesen( array $a ): string {
	[ $p, $fassung ] = ekg_claude_fassung( $a['id'] );
	$z   = array( '# ' . ekg_claude_titel( $fassung ) );
	$z[] = implode( ', ', array_filter( array(
		ucfirst( (string) array_search( $p->post_type, ekg_claude_typen(), true ) ) . ' [' . $p->ID . ']',
		ekg_claude_status( $p ),
		'publish' === $p->post_status ? get_permalink( $p ) : '',
		'Bereich ' . ekg_claude_bereichname( ekg_bereich_von( $p->ID ) ),
		'geändert am ' . get_the_modified_date( 'j. F Y', $p ),
	) ) );
	if ( $fassung !== $p ) {
		$z[] = 'Dazu gibt es Ihren offenen Vorschlag (' . ekg_claude_status( $fassung ) . '). Unten steht dessen Text, eine weitere Änderung ergänzt ihn.';
	} else {
		$offen = 'publish' === $p->post_status ? ekg_offene_aenderung( $p->ID ) : null;
		if ( $offen && ekg_aenderung_unterschiede( $offen->ID ) ) {
			$z[] = 'Achtung: Jemand anderes hat dazu schon eine offene Änderung. Solange sie offen ist, lässt sich keine weitere einreichen.';
		}
	}
	if ( 'veranstaltung' === $p->post_type ) {
		$m   = static fn( string $feld ): string => (string) get_post_meta( $fassung->ID, $feld, true );
		$z[] = 'Zeit: ' . $m( 'ekg_beginn' ) . ( $m( 'ekg_ende' ) ? ' bis ' . $m( 'ekg_ende' ) : '' ) . ( $m( 'ekg_serie' ) ? ', ' . ekg_serie_text( $m( 'ekg_serie' ), ekg_heute() ) : '' ) . ( $m( 'ekg_ganztags' ) ? ', ganztägig' : '' ) . ( $m( 'ekg_abgesagt' ) ? ', ABGESAGT' : '' );
		$z[] = 'Ort: ' . ( ekg_termin_ort( $fassung->ID ) ?: 'fehlt' ) . ( $m( 'ekg_eintritt' ) ? '. Eintritt: ' . $m( 'ekg_eintritt' ) : '' );
		if ( get_post_meta( $p->ID, 'ekg_ct_id', true ) ) {
			$z[] = 'Titel, Beginn und Ende kommen aus ChurchTools und werden dort geändert. Alles andere lässt sich hier ändern und bleibt beim Abgleich erhalten.';
		}
	}
	if ( ekg_claude_ist_startbox( $p ) ) {
		$z[] = 'Startseiten-Box, Angaben „startbox“:';
		foreach ( EKG_CLAUDE_STARTBOX as $angabe => $feld ) {
			$z[] = "- $angabe: " . ( (string) get_post_meta( $fassung->ID, $feld, true ) ?: 'leer' );
		}
	}
	if ( 'gemeindebrief' === $p->post_type ) {
		$heft = (string) get_post_meta( $fassung->ID, 'ekg_heft', true );
		$z[]  = 'Ausgabe: ' . get_post_meta( $fassung->ID, 'ekg_ausgabe', true ) . ( $heft ? ', Heft ' . $heft : '' ) . '. PDF: ' . ( wp_get_attachment_url( (int) get_post_meta( $fassung->ID, 'ekg_pdf', true ) ) ?: 'fehlt' );
		$z[]  = 'Der Text ist die Einleitung und wurde aus dem PDF ausgelesen. Dabei können Wörter, Absätze und Bildunterschriften durcheinandergeraten, im Zweifel gilt das PDF. Das PDF und das Titelbild lassen sich hier nicht ändern.';
	}
	$z[] = 'stand: ' . ekg_claude_stand( $fassung );
	if ( 'gemeindebrief' !== $p->post_type ) {
		$z[] = "\n## Auszug (Kurztext für Kacheln und Listen)\n" . ( $fassung->post_excerpt ?: 'keiner, es erscheint der Anfang des Textes' );
	}
	$angaben = ekg_claude_angaben_zeilen( $fassung );
	if ( $angaben ) {
		$z[] = "\n## Angaben\n" . implode( "\n", $angaben );
	}
	$z[] = "\n## Text" . ( '' !== ekg_claude_luecke( $fassung ) ? ' (' . ekg_claude_luecke( $fassung ) . ')' : '' ) . "\n" . $fassung->post_content;
	if ( ekg_claude_mit_anmeldung() && 'veranstaltung' === $p->post_type && current_user_can( 'edit_post', $p->ID ) && ekg_anm_konfig( $p->ID ) ) {
		$z[] = "\n## Anmeldung\n" . ucfirst( ekg_claude_anmeldung_zahlen( $p->ID ) );
	}
	$dazu = ekg_claude_dazu_zeilen( $p );
	if ( $dazu ) {
		$z[] = "\n## Dazu vorbereitet\n- " . implode( "\n- ", $dazu );
	}
	foreach ( ekg_claude_zusammenhaenge( $p ) as $titel => $zeilen ) {
		$z[] = "\n## $titel\n- " . implode( "\n- ", $zeilen );
	}
	return implode( "\n", $z );
}
