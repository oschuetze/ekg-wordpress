<?php
/** Listen aus der Hauptabfrage: Nachrichten, Suche, Archiv der Jahreslosungen. */
defined( 'ABSPATH' ) || exit;

/** Zur Wahl stehende Einträge pro Seite: die übliche Zahl und größere. */
function ekg_anzahl_stufen( int $standard, array $weitere = array( 10, 20, 50, 100 ) ): array {
	return array( $standard, ...array_values( array_filter( $weitere, static fn( $n ) => $n > $standard ) ) );
}

/** Gewählte Einträge pro Seite aus der Adresse („?anzahl=50“). Andere Werte zählen nicht, damit niemand riesige Seiten abrufen kann. */
function ekg_anzahl_gewaehlt( array $stufen ): int {
	$wahl = absint( is_scalar( $_GET['anzahl'] ?? null ) ? $_GET['anzahl'] : 0 );
	return in_array( $wahl, $stufen, true ) ? $wahl : $stufen[0];
}

/** Auswahlfeld „Einträge pro Seite“. Es führt zur ersten Seite. Passt alles in die kleinste Stufe, bleibt es weg. */
function ekg_anzahl_feld( array $stufen, int $gesamt, string $ziel, string $was, array $mitnehmen = array() ): string {
	if ( $gesamt <= $stufen[0] || count( $stufen ) < 2 ) {
		return '';
	}
	$html = '';
	foreach ( array_filter( $mitnehmen, 'strlen' ) as $name => $wert ) {
		$html .= '<input type="hidden" name="' . esc_attr( $name ) . '" value="' . esc_attr( $wert ) . '">';
	}
	$html .= '<label for="anzahl">' . esc_html( $was ) . ' pro Seite</label><select id="anzahl" name="anzahl">';
	foreach ( $stufen as $n ) {
		$html .= '<option value="' . $n . '"' . selected( $n, ekg_anzahl_gewaehlt( $stufen ), false ) . '>' . $n . '</option>';
	}
	return '<form class="anzahlwahl" method="get" action="' . esc_url( $ziel ) . '">' . $html . '</select><button class="btn" type="submit">Anzeigen</button></form>';
}

/** Übliche Zahl der Nachrichten: Einstellungen > Lesen. */
function ekg_nachrichten_stufen(): array {
	return ekg_anzahl_stufen( max( 1, (int) get_option( 'posts_per_page' ) ) );
}

add_action( 'pre_get_posts', static function ( WP_Query $q ): void {
	if ( isset( $_GET['anzahl'] ) && ! is_admin() && $q->is_main_query() && $q->is_home() && ! $q->is_feed() ) {
		$q->set( 'posts_per_page', ekg_anzahl_gewaehlt( ekg_nachrichten_stufen() ) );
	}
} );

/** Dieselbe Liste in anderer Länge soll nicht mehrfach bei Google stehen. */
add_filter( 'wp_robots', static fn( array $r ): array => isset( $_GET['anzahl'] ) ? array( 'noindex' => true, 'follow' => true ) + $r : $r );

function ekg_seitenzahlen(): string {
	global $wp_query;
	$l    = paginate_links( array( 'type' => 'list', 'prev_text' => '← Zurück', 'next_text' => 'Weiter →' ) );
	$feld = is_home() ? ekg_anzahl_feld( ekg_nachrichten_stufen(), (int) $wp_query->found_posts, (string) strtok( get_pagenum_link( 1, false ), '?' ), 'Nachrichten' ) : '';
	return ( $l ? '<nav class="seitenzahlen" aria-label="Seiten">' . $l . '</nav>' : '' ) . $feld;
}

function ekg_nachricht_eintrag( WP_Post $p ): string {
	$bild = get_post_thumbnail_id( $p );
	$text = has_excerpt( $p ) ? get_the_excerpt( $p ) : wp_trim_words( wp_strip_all_tags( strip_shortcodes( excerpt_remove_blocks( $p->post_content ) ) ), 34, ' …' );
	return '<li><article class="nachricht"><div><time datetime="' . esc_attr( get_the_date( 'Y-m-d', $p ) ) . '">' . esc_html( get_the_date( 'j. F Y', $p ) ) . '</time><h2><a href="' . esc_url( get_permalink( $p ) ) . '">' . esc_html( html_entity_decode( get_the_title( $p ), ENT_QUOTES | ENT_HTML5, 'UTF-8' ) ) . '</a></h2><p>' . esc_html( $text ) . '</p></div>' . ( $bild ? '<div class="foto">' . (string) apply_filters( 'ekg_teaserbild', wp_get_attachment_image( $bild, 'medium', false, array( 'alt' => '' ) ), (int) $bild ) . ekg_bildnachweis_html( $bild ) . '</div>' : '' ) . '</article></li>';
}

/** Die Suche findet auch Termine und Personen. Alle Treffer stehen auf einer Seite, nach Art geordnet. */
add_action( 'pre_get_posts', static function ( WP_Query $q ): void {
	if ( ! is_admin() && $q->is_main_query() && $q->is_search() ) {
		$q->set( 'post_type', apply_filters( 'ekg_suchtypen', array( 'page', 'post', 'veranstaltung', 'person' ) ) );
		$q->set( 'posts_per_page', 200 );
	}
} );

/** Ordnet Treffer: Seiten, Personen, kommende Termine nach Datum, Nachrichten, zuletzt vergangene Termine. */
function ekg_treffer_ordnen( array $posts ): array {
	$gruppen = array( 'Seiten' => array(), 'Personen' => array(), 'Kommende Termine' => array(), 'Nachrichten' => array(), 'Vergangene Termine' => array() );
	$jetzt   = wp_date( 'Y-m-d\\TH:i' );
	foreach ( $posts as $p ) {
		if ( ! in_array( $p->post_type, array( 'page', 'person', 'post', 'veranstaltung' ), true ) ) {
			$gruppen[ get_post_type_object( $p->post_type )->labels->name ][] = array( '', '<li><h4><a href="' . esc_url( get_permalink( $p ) ) . '">' . esc_html( html_entity_decode( get_the_title( $p ), ENT_QUOTES | ENT_HTML5, 'UTF-8' ) ) . '</a></h4></li>' );
			continue;
		}
		$t      = 'veranstaltung' === $p->post_type ? ekg_termin_einzeln( $p->ID ) : null;
		$gruppe = array( 'page' => 'Seiten', 'person' => 'Personen', 'post' => 'Nachrichten' )[ $p->post_type ] ?? ( $t && max( $t['ende'], $t['beginn'] ) >= $jetzt ? 'Kommende Termine' : 'Vergangene Termine' );
		$serie  = $t ? ekg_termin_wiederholung( $p->ID ) : '';
		$ort    = $t ? ekg_termin_ort( $p->ID ) : '';
		$zeile  = 'post' === $p->post_type ? get_the_date( 'j. F Y', $p ) : ( $t ? ekg_termin_zeit_lang( $t ) . ( $ort ? ', ' . $ort : '' ) . ( $serie ? ' (' . $serie . ')' : '' ) : ( 'person' === $p->post_type ? (string) get_post_meta( $p->ID, 'ekg_aufgabe', true ) : ( has_excerpt( $p ) ? get_the_excerpt( $p ) : '' ) ) );
		$aus    = ekg_bereich_von( $p->ID );
		$zeile .= EKG_HAUPTBEREICH === $aus ? '' : ( $zeile ? ' · ' : '' ) . ekg_bereich_daten( $aus )['name'];
		$gruppen[ $gruppe ][] = array( $t['beginn'] ?? '', '<li><h4><a href="' . esc_url( $t ? ekg_termin_url( $t ) : get_permalink( $p ) ) . '">' . esc_html( html_entity_decode( get_the_title( $p ), ENT_QUOTES | ENT_HTML5, 'UTF-8' ) ) . '</a></h4>' . ( $zeile ? '<p class="art">' . esc_html( $zeile ) . '</p>' : '' ) . '</li>' );
	}
	usort( $gruppen['Kommende Termine'], static fn( $a, $b ) => $a[0] <=> $b[0] );
	usort( $gruppen['Vergangene Termine'], static fn( $a, $b ) => $b[0] <=> $a[0] );
	return array_filter( $gruppen );
}

add_action( 'init', static function (): void {
	ekg_block( 'nachrichtenliste', 'Nachrichtenliste mit Seitenzahlen', 'Für die Übersicht der Nachrichten.', 'list-view', array(), static function (): string {
		global $wp_query;
		if ( ! $wp_query->posts ) {
			return '<p>Zurzeit gibt es keine Nachrichten.</p>';
		}
		return '<ul class="nachrichtenliste">' . implode( '', array_map( 'ekg_nachricht_eintrag', $wp_query->posts ) ) . '</ul>' . ekg_seitenzahlen();
	}, 'vorlage' );

	ekg_block( 'suchergebnis', 'Suche mit Ergebnissen', 'Suchfeld und Trefferliste.', 'search', array(), static function (): string {
		global $wp_query;
		$wort = get_search_query( false );
		$html = '<form role="search" class="suchform" method="get" action="' . esc_url( home_url( '/' ) ) . '"><label for="suchwort">Wonach suchen Sie?</label><div><input type="search" id="suchwort" name="s" value="' . esc_attr( $wort ) . '"><button class="btn" type="submit">Suchen</button></div></form>';
		if ( ! is_search() || '' === trim( $wort ) ) {
			return $html . '<p>Alle Seiten von A bis Z finden Sie im <a href="' . esc_url( home_url( '/a-z/' ) ) . '">A–Z-Index</a>.</p>';
		}
		$n     = (int) $wp_query->found_posts;
		$html .= '<h2 role="status">' . ( $n ? $n . ' Treffer' : 'Nichts gefunden' ) . ' für „' . esc_html( $wort ) . '“</h2>';
		if ( ! $n ) {
			return $html . '<p>Versuchen Sie es mit einem anderen Wort oder im <a href="' . esc_url( home_url( '/a-z/' ) ) . '">A–Z-Index</a>.</p>';
		}
		foreach ( ekg_treffer_ordnen( $wp_query->posts ) as $gruppe => $eintraege ) {
			$html .= '<h3>' . $gruppe . '</h3><ul class="treffer">' . implode( '', array_column( $eintraege, 1 ) ) . '</ul>';
		}
		return $html . ( $n > count( $wp_query->posts ) ? '<p>Es gibt noch mehr Treffer. Ein genaueres Suchwort hilft weiter.</p>' : '' );
	}, 'vorlage' );

	ekg_block( 'losungsarchiv', 'Alle Jahreslosungen', 'Archiv der Jahreslosungen, neueste zuerst.', 'book', array(), static function (): string {
		global $wp_query;
		return $wp_query->posts ? implode( '', array_map( static fn( $p ) => ekg_jahreslosung_html( $p, true ), $wp_query->posts ) ) : '<p>Noch keine Jahreslosung eingetragen.</p>';
	}, 'vorlage' );

	ekg_block( 'weitere-nachrichten', 'Weitere Nachrichten', 'Kurze Liste für die Seitenleiste.', 'list-view', array(), static function ( array $a, string $i, $b ): string {
		$posts = ekg_posts_im_bereich( ekg_bereich(), array( 'numberposts' => 4, 'exclude' => array( ekg_block_inhalt( $b ) ) ) );
		return $posts ? '<div class="kasten"><h2>Weitere Nachrichten</h2><ul class="mehr-nachr">' . implode( '', array_map( 'ekg_nachricht_zeile', $posts ) ) . '</ul></div>' : '';
	}, 'vorlage' );

	ekg_block( 'gottesdienst-kasten', 'Kasten: Nächster Gottesdienst', 'Kasten für die Seitenleiste.', 'info', array(), static function (): string {
		$t = ekg_naechster_gottesdienst();
		return $t ? '<div class="kasten rose"><h2>Nächster Gottesdienst</h2><p>' . esc_html( ekg_termin_zeit_lang( array( 'ende' => '' ) + $t ) ) . ( ekg_termin_ort( $t['id'] ) ? ', ' . esc_html( ekg_termin_ort( $t['id'] ) ) : '' ) . '</p><p><a class="btn" href="' . esc_url( home_url( '/gottesdienste/' ) ) . '">Zu den Gottesdiensten</a></p></div>' : '';
	}, 'vorlage' );
}, 11 );
