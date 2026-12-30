<?php
/** Das Fenster oben auf der Startseite: nächster Gottesdienst und Hervorgehobenes. */
defined( 'ABSPATH' ) || exit;

if ( ! function_exists( 'ekg_titel_html' ) ) {   // kommt aus EKG Termine ab 0.7.2
	function ekg_titel_html( int $id ): string {
		return esc_html( html_entity_decode( get_the_title( $id ), ENT_QUOTES | ENT_HTML5, 'UTF-8' ) );
	}
}

/**
 * Was neben dem Gottesdienst steht: bis zu drei besondere Veranstaltungen, sonst die nächste Veranstaltung überhaupt, sonst eine hervorgehobene Nachricht.
 * Neben einem Termin stehen alle hervorgehobenen Nachrichten unter „Aktuelles“ (Block „Hervorgehobene Nachrichten“).
 */
function ekg_fenster_highlights_waehlen(): array {
	$termine = ekg_besondere_termine( EKG_HAUPTBEREICH, 3, ekg_im_fenster() ) ?: ekg_termine_liste( array( 'bereich' => EKG_HAUPTBEREICH, 'art' => array( 'veranstaltung', 'konzert' ), 'einmal' => true, 'abgesagt' => 'ohne', 'ausser' => ekg_im_fenster(), 'anzahl' => 1 ) );
	if ( $termine ) {
		return array_map( static fn( array $t ): array => array( 'id' => $t['id'], 'termin' => $t ), $termine );
	}
	return array_map( static fn( WP_Post $p ): array => array( 'id' => $p->ID, 'termin' => null ), ekg_highlights( 1 ) );
}

/** Tag, Monat und Uhrzeit als Zahlenblock. Das volle Datum steht für Vorleseprogramme im Text daneben. */
function ekg_fenster_zahl( array $t ): string {
	return '<span class="zahl" aria-hidden="true"><b>' . esc_html( ekg_datum_text( $t['beginn'], 'j' ) ) . '</b><span>' . esc_html( ekg_datum_text( $t['beginn'], 'F' ) ) . '</span><span>' . esc_html( ekg_termin_uhr( $t ) ) . '</span></span>';
}

/** Eine von zwei oder drei gleich großen Karten: Foto mit Datum, darunter der Titel. Vorleseprogramme bekommen das volle Datum. */
function ekg_fenster_karte( array $t ): string {
	$bild = get_post_thumbnail_id( $t['id'] );
	return '<div class="scheibe hl gleich' . ( $bild ? '' : ' ohne-bild' ) . '"><div class="bild">' . ( $bild ? (string) apply_filters( 'ekg_teaserbild', wp_get_attachment_image( $bild, 'large', false, array( 'alt' => '', 'loading' => 'eager', 'sizes' => '(max-width:900px) 40vw, 410px' ) ), (int) $bild ) . ekg_bildnachweis_html( $bild ) : '' ) . '</div>' . ekg_fenster_zahl( $t )
		. '<div class="hl-text"><h2><a href="' . esc_url( ekg_termin_url( $t ) ) . '">' . ekg_titel_html( $t['id'] ) . '</a></h2><p class="sr-only">' . esc_html( ekg_termin_zeit_lang( $t ) ) . '</p></div></div>';
}

function ekg_fenster_highlight( array $h, bool $gross ): string {
	$t    = $h['termin'];
	$bild = $gross ? get_post_thumbnail_id( $h['id'] ) : 0;
	$zahl = $t ? ekg_fenster_zahl( $t ) : '';
	$text = has_excerpt( $h['id'] ) ? get_the_excerpt( $h['id'] ) : wp_trim_words( wp_strip_all_tags( excerpt_remove_blocks( get_post_field( 'post_content', $h['id'] ) ) ), $gross ? 26 : 14, ' …' );
	$html = '<div class="scheibe hl ' . ( $gross ? 'hl1' : 'hl2' ) . ( $bild ? '' : ' ohne-bild' ) . '">';
	if ( $bild ) {
		$html .= '<div class="bild">' . (string) apply_filters( 'ekg_teaserbild', wp_get_attachment_image( $bild, 'large', false, array( 'alt' => '', 'loading' => 'eager', 'sizes' => '(max-width:900px) 100vw, 380px' ) ), (int) $bild ) . $zahl . ekg_bildnachweis_html( $bild ) . '</div>';
	}
	$html .= '<div class="hl-text"><h2><a href="' . esc_url( $t ? ekg_termin_url( $t ) : get_permalink( $h['id'] ) ) . '">' . ekg_titel_html( $h['id'] ) . '</a></h2>'
		. ( $t ? '<p class="wann">' . esc_html( ekg_termin_zeit_lang( $t ) ) . '</p>' : '' ) . ( $text ? '<p>' . esc_html( $text ) . '</p>' : '' ) . '</div>';
	return $html . ( $bild ? '' : $zahl ) . '</div>';
}

add_action( 'init', static function (): void {
	ekg_block( 'fenster', 'Kirchenfenster', 'Nächster Gottesdienst und daneben bis zu drei besondere Veranstaltungen.', 'screenoptions', array(), static function (): string {
		$html = '';
		$gd   = ekg_naechster_gottesdienst();
		if ( $gd ) {
			ekg_im_fenster( $gd['id'] );
			$ort     = ekg_termin_ort( $gd['id'] );
			$angaben = ekg_gottesdienst_angaben( $gd['id'] );
			$zeile   = array_filter( array( $ort, isset( $angaben['Ankommen'] ) ? 'Ankommen ' . $angaben['Ankommen'] : '', isset( $angaben['Predigt'] ) ? 'Predigt: ' . html_entity_decode( $angaben['Predigt'], ENT_QUOTES, 'UTF-8' ) : '', html_entity_decode( $angaben['Musik'] ?? '', ENT_QUOTES, 'UTF-8' ), isset( $angaben['Wir feiern'] ) ? 'mit ' . $angaben['Wir feiern'] : '', isset( $angaben['Taufe'] ) ? 'Taufe möglich' : '', isset( $angaben['Kinderkirche'] ) && ! str_contains( get_the_title( $gd['id'] ), 'Kinderkirche' ) ? 'Kinderkirche parallel' : '', isset( $angaben['Kirchencafé'] ) ? 'danach Kirchencafé' : '' ) );
			$html   .= '<div class="scheibe gd"><div><p class="kopf">Nächster Gottesdienst</p>' . ekg_termin_grosser_tag( $gd ) . '</div><div><h2><a href="' . esc_url( ekg_termin_url( $gd ) ) . '">' . ekg_titel_html( $gd['id'] ) . '</a></h2><p>' . esc_html( implode( ', ', $zeile ) ) . '</p>' . ( function_exists( 'ekg_kirchenjahr_zeile' ) ? ekg_kirchenjahr_zeile( $gd ) : '' ) . '<p><a class="mehr" href="' . esc_url( home_url( '/gottesdienste/' ) ) . '">Alle Gottesdienste →</a></p></div></div>';
		} else {
			$html .= '<div class="scheibe gd"><p class="kopf">Gottesdienste</p><div><h2><a href="' . esc_url( home_url( '/gottesdienste/' ) ) . '">Alle Gottesdienste →</a></h2></div></div>';
		}
		$hl = ekg_fenster_highlights_waehlen();
		if ( ! $hl ) {
			$html .= '<div class="scheibe hl hl1 ohne-bild"><div class="hl-text"><h2><a href="' . esc_url( home_url( '/neu-hier/' ) ) . '">Neu hier?</a></h2><p>Das Wichtigste für Ihren ersten Besuch.</p></div></div>';
		}
		if ( $hl ) {
			array_map( 'ekg_im_fenster', array_column( $hl, 'id' ) );
			$html .= count( $hl ) > 1 ? implode( '', array_map( 'ekg_fenster_karte', array_column( $hl, 'termin' ) ) ) : ekg_fenster_highlight( $hl[0], true );
			$html .= '<div class="scheibe willkommen"><h2><a href="' . esc_url( home_url( '/neu-hier/' ) ) . '">' . esc_html( ekg_profil( 'ortsname' ) ? 'Neu in ' . ekg_profil( 'ortsname' ) . '?' : 'Neu hier?' ) . '</a></h2><p><span class="lang">Herzlich willkommen! </span>Das Wichtigste für Ihren ersten Besuch.</p></div>';
		}
		$box = static fn( string $platz ): string => function_exists( 'ekg_startboxen_html' ) ? ekg_startboxen_html( $platz ) : '';   // ab ekg-kern 0.33.0
		return '<div class="fensterbereich"><div class="wrap"><h1 class="sr-only">' . esc_html( get_bloginfo( 'name' ) ) . '</h1>' . $box( 'oben' ) . '<div class="fenster' . ( count( $hl ) > 1 ? ' karten-' . count( $hl ) : '' ) . '">' . $html . '</div>' . $box( 'unten' ) . '</div></div>';
	}, 'vorlage' );
	ekg_block( 'hervorgehoben', 'Hervorgehobene Nachrichten', 'Alle hervorgehobenen Nachrichten und Seiten untereinander, je eine schmale Zeile. Was schon im Fenster steht, fehlt hier.', 'megaphone', array(), static function (): string {
		$zeilen = '';
		foreach ( ekg_highlights( -1 ) as $p ) {
			if ( ! in_array( $p->ID, ekg_im_fenster(), true ) ) {
				ekg_im_fenster( $p->ID );
				$zeilen .= ekg_fenster_highlight( array( 'id' => $p->ID, 'termin' => null ), false );
			}
		}
		if ( ! $zeilen ) {
			return ekg_leerhinweis( 'Hier erscheint eine Nachricht mit „Hervorheben bis“.' );
		}
		return '<div ' . get_block_wrapper_attributes( array( 'class' => 'hinweiszeile' ) ) . '>' . $zeilen . '</div>';
	}, 'vorlage' );
	ekg_block( 'offene-stellen', 'Offene Stellen', 'Schmaler Streifen mit allen Nachrichten der Kategorie „Stellenangebot“, deren „Sichtbar bis“ noch nicht vorbei ist. Ohne offene Stelle bleibt er unsichtbar.', 'businessperson', array(), static function (): string {
		$stellen = function_exists( 'ekg_abgelaufen' ) ? ekg_offene_stellen() : array();   // ekg-kern vor 0.32.0 kennt die Kategorie nicht
		if ( ! $stellen ) {
			return ekg_leerhinweis( 'Hier erscheinen Nachrichten der Kategorie „Stellenangebot“.' );
		}
		$links = implode( '', array_map( static fn( WP_Post $p ): string => '<li><a href="' . esc_url( get_permalink( $p ) ) . '">' . esc_html( wp_strip_all_tags( get_the_title( $p ) ) ) . '</a></li>', $stellen ) );
		$seite = ekg_stellen_seite();
		return '<section ' . get_block_wrapper_attributes( array( 'class' => 'stellen', 'aria-labelledby' => 'stellen-titel' ) ) . '><h3 id="stellen-titel">Wir suchen Verstärkung</h3><ul>' . $links . '</ul>'
			. ( $seite ? '<p><a href="' . esc_url( get_permalink( $seite ) ) . '">Alle Stellenangebote →</a></p>' : '' ) . '</section>';
	}, 'vorlage' );
}, 11 );
