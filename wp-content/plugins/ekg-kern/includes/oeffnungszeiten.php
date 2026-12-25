<?php
/**
 * Öffnungszeiten je Bereich: reguläre Wochenzeiten und im Voraus geplante Ausnahmen.
 * Was gerade gilt, wird bei der Anzeige berechnet. Es gibt keinen Auftrag, der ausfallen könnte.
 */
defined( 'ABSPATH' ) || exit;

function ekg_wochentage(): array {
	return array( 1 => 'Montag', 2 => 'Dienstag', 3 => 'Mittwoch', 4 => 'Donnerstag', 5 => 'Freitag', 6 => 'Samstag', 7 => 'Sonntag' );
}

/** @return array<int, array<int, array{0:string,1:string,2?:string}>> Wochentag => Zeitspannen, je mit Beginn, Ende und freier Bezeichnung */
function ekg_zeiten( string $bereich ): array {
	$daten = ekg_bereich_daten( $bereich );
	$z     = $daten['id'] ? get_term_meta( $daten['id'], 'ekg_zeiten', true ) : array();
	return is_array( $z ) ? $z : array();
}

function ekg_ausnahmen( string $bereich ): array {
	$daten = ekg_bereich_daten( $bereich );
	$a     = $daten['id'] ? get_term_meta( $daten['id'], 'ekg_ausnahmen', true ) : array();
	return is_array( $a ) ? $a : array();
}

function ekg_zeiten_pruefen( $eingabe ): array {
	$ergebnis = array();
	foreach ( array_keys( ekg_wochentage() ) as $tag ) {
		foreach ( (array) ( $eingabe[ $tag ] ?? array() ) as $spanne ) {
			$von = $spanne[0] ?? '';
			$bis = $spanne[1] ?? '';
			if ( preg_match( '/^([01]\d|2[0-3]):[0-5]\d$/', $von ) && preg_match( '/^([01]\d|2[0-3]):[0-5]\d$/', $bis ) && $von < $bis ) {
				$name               = sanitize_text_field( $spanne[2] ?? '' );
				$ergebnis[ $tag ][] = '' === $name ? array( $von, $bis ) : array( $von, $bis, $name );
			}
		}
	}
	return $ergebnis;
}

/** Prüft die Ausnahmen, lässt Vergangenes (älter als ein Jahr) weg und sortiert nach Beginn. */
function ekg_ausnahmen_pruefen( $eingabe ): array {
	$grenze   = wp_date( 'Y-m-d', strtotime( '-1 year' ) );
	$ergebnis = array();
	foreach ( (array) $eingabe as $a ) {
		$von = ekg_datum( $a['von'] ?? '' );
		$bis = ekg_datum( $a['bis'] ?? '' ) ?: $von;
		if ( ! $von || $bis < $von || $bis < $grenze ) {
			continue;
		}
		$ergebnis[] = array(
			'von'    => $von,
			'bis'    => $bis,
			'art'    => 'anders' === ( $a['art'] ?? '' ) ? 'anders' : 'geschlossen',
			'zeiten' => sanitize_text_field( $a['zeiten'] ?? '' ),
			'text'   => sanitize_text_field( $a['text'] ?? '' ),
			'ab'     => ekg_datum( $a['ab'] ?? '' ) ?: wp_date( 'Y-m-d', strtotime( $von . ' -14 days 12:00' ) ),
		);
	}
	usort( $ergebnis, static fn( $x, $y ) => strcmp( $x['von'], $y['von'] ) );
	return $ergebnis;
}

/** Ausnahmen, die heute anzuzeigen sind: ab dem Ankündigungstag bis zum letzten Tag. */
function ekg_ausnahmen_sichtbar( array $ausnahmen, string $heute ): array {
	return array_values( array_filter( $ausnahmen, static fn( $a ) => $a['ab'] <= $heute && $heute <= $a['bis'] ) );
}

function ekg_ausnahme_text( array $a ): string {
	$gleich  = $a['von'] === $a['bis'];
	$zeit    = $gleich
		? 'Am ' . ekg_datum_text( $a['von'], 'l, j. F Y' )
		: 'Vom ' . ekg_datum_text( $a['von'], substr( $a['von'], 0, 4 ) === substr( $a['bis'], 0, 4 ) ? 'j. F' : 'j. F Y' ) . ' bis ' . ekg_datum_text( $a['bis'], 'j. F Y' );
	$zustand = 'geschlossen' === $a['art'] ? 'geschlossen' : 'geänderte Zeiten' . ( $a['zeiten'] ? ' (' . $a['zeiten'] . ')' : '' );
	return $zeit . ' ' . $zustand . '.' . ( $a['text'] ? ' ' . $a['text'] : '' );
}

/** Spannen eines Tages. Unbenannte stehen in einer Zeile, jede benannte („mit Mittagessen“) bekommt ihre eigene. */
function ekg_spannen_html( array $spannen ): string {
	$ohne   = array();
	$zeilen = array();
	foreach ( $spannen as $s ) {
		$zeit = ekg_uhr( $s[0] ) . ' bis ' . ekg_uhr( $s[1] );
		if ( empty( $s[2] ) ) {
			$ohne[] = $zeit;
		} else {
			$zeilen[] = '<span class="benannt">' . esc_html( $s[2] ) . ': <span class="zeit">' . esc_html( $zeit ) . '&nbsp;Uhr</span></span>';
		}
	}
	if ( $ohne ) {
		array_unshift( $zeilen, esc_html( implode( ' und ', $ohne ) ) . '&nbsp;Uhr' );
	}
	return implode( ' ', $zeilen );
}

function ekg_oeffnungszeiten_html( string $bereich, bool $mit_einleitung = false ): string {
	$zeiten = ekg_zeiten( $bereich );
	$html   = '';
	foreach ( ekg_ausnahmen_sichtbar( ekg_ausnahmen( $bereich ), ekg_heute() ) as $a ) {
		$html .= '<p class="ausnahme"><strong>' . esc_html( ekg_ausnahme_text( $a ) ) . '</strong></p>';
	}
	if ( ! $zeiten ) {
		return $html ?: ekg_leerhinweis( 'Noch keine Öffnungszeiten eingetragen.' );
	}
	$einleitung = $mit_einleitung ? (string) get_term_meta( ekg_bereich_daten( $bereich )['id'], 'ekg_zeiten_text', true ) : '';
	$html      .= ( $einleitung ? '<p class="einleitung">' . esc_html( $einleitung ) . '</p>' : '' ) . '<dl class="zeiten">';
	foreach ( $zeiten as $tag => $spannen ) {
		$html .= '<div><dt>' . esc_html( ekg_wochentage()[ $tag ] ) . '</dt><dd>' . ekg_spannen_html( $spannen ) . '</dd></div>';
	}
	return $html . '</dl>';
}

/* ---------- Jahresübersicht der Schließzeiten ---------- */

/**
 * Alle Ausnahmen des laufenden Jahres, unabhängig vom Ankündigungstag. Das nächste Jahr kommt dazu, sobald dafür etwas eingetragen ist.
 * Ferien über den Jahreswechsel stehen in beiden Jahren, lösen das neue Jahr aber nicht allein aus.
 *
 * @return array<int, array> Jahr => Ausnahmen
 */
function ekg_schliesszeiten( string $bereich ): array {
	$jahr  = (int) substr( ekg_heute(), 0, 4 );
	$alle  = ekg_ausnahmen( $bereich );
	$liste = array();
	foreach ( array( $jahr, $jahr + 1 ) as $j ) {
		$im_jahr = array_values( array_filter( $alle, static fn( $a ) => (int) substr( $a['von'], 0, 4 ) <= $j && (int) substr( $a['bis'], 0, 4 ) >= $j ) );
		$beginnt = array_filter( $im_jahr, static fn( $a ) => (int) substr( $a['von'], 0, 4 ) === $j );
		if ( $im_jahr && ( $j === $jahr || $beginnt ) ) {
			$liste[ $j ] = $im_jahr;
		}
	}
	return $liste;
}

function ekg_schliesszeiten_html( string $bereich ): string {
	$html = '';
	foreach ( ekg_schliesszeiten( $bereich ) as $jahr => $liste ) {
		$anders = in_array( 'anders', array_column( $liste, 'art' ), true );
		$html  .= '<table><caption>' . ( $anders ? 'Schließzeiten und geänderte Zeiten ' : 'Schließzeiten ' ) . $jahr . '</caption><thead class="sr-only"><tr><th scope="col">Zeitraum</th><th scope="col">Anlass</th></tr></thead><tbody>';
		foreach ( $liste as $a ) {
			$ein_jahr = substr( $a['von'], 0, 4 ) === substr( $a['bis'], 0, 4 );
			$zeit     = $a['von'] === $a['bis']
				? ekg_datum_text( $a['von'], 'l, j. F' )
				: ekg_datum_text( $a['von'], $ein_jahr ? 'j. F' : 'j. F Y' ) . ' bis ' . ekg_datum_text( $a['bis'], $ein_jahr ? 'j. F' : 'j. F Y' );
			$text     = array_filter( array( $a['text'], 'anders' === $a['art'] ? 'geänderte Zeiten' . ( $a['zeiten'] ? ': ' . $a['zeiten'] : '' ) : '' ) );
			$html    .= '<tr><th scope="row">' . esc_html( $zeit ) . '</th><td>' . esc_html( implode( ', ', $text ) ?: 'geschlossen' ) . '</td></tr>';
		}
		$html .= '</tbody></table>';
	}
	if ( ! $html ) {
		return '';
	}
	static $anker = false;
	$id    = $anker ? '' : ' id="schliesszeiten"';
	$anker = true;
	return '<div class="schliesszeiten"' . $id . '>' . $html . '</div>';
}

/** Adresse, Telefon, Mail und Öffnungszeiten eines Bereichs, etwa für den Fuß. */
/** Kanäle der Kirchengemeinde in sozialen Medien. Ein leeres Feld blendet den Kanal aus. */
function ekg_kanaele(): array {
	$namen   = array( 'youtube' => 'YouTube', 'instagram' => 'Instagram', 'facebook' => 'Facebook' );
	$vorgabe = array( 'youtube' => '', 'instagram' => '', 'facebook' => '' );
	$werte   = array_merge( $vorgabe, array_intersect_key( (array) get_option( 'ekg_kanaele', array() ), $vorgabe ) );
	return array_map( static fn( $slug ) => array( 'name' => $namen[ $slug ], 'url' => (string) $werte[ $slug ] ), array_combine( array_keys( $namen ), array_keys( $namen ) ) );
}

/** Einfache Links mit Zeichen. Es wird nichts von den Anbietern geladen. */
function ekg_kanaele_html(): string {
	$zeichen = array(
		'youtube'   => '<path fill-rule="evenodd" d="M4 5h16a2 2 0 0 1 2 2v10a2 2 0 0 1-2 2H4a2 2 0 0 1-2-2V7a2 2 0 0 1 2-2zm6 3.5v7l6-3.5z"/>',
		'instagram' => '<path fill-rule="evenodd" d="M7 2h10a5 5 0 0 1 5 5v10a5 5 0 0 1-5 5H7a5 5 0 0 1-5-5V7a5 5 0 0 1 5-5zm0 2a3 3 0 0 0-3 3v10a3 3 0 0 0 3 3h10a3 3 0 0 0 3-3V7a3 3 0 0 0-3-3zm5 3a5 5 0 1 1 0 10 5 5 0 0 1 0-10zm0 2a3 3 0 1 0 0 6 3 3 0 0 0 0-6z"/><circle cx="17.3" cy="6.7" r="1.2"/>',
		'facebook'  => '<path d="M13.5 22v-8.5h3l.5-3.5h-3.5V7.8c0-1 .4-1.8 1.9-1.8H17V2.900A17 17 0 0 0 14.600 2.700C12 2.700 10 4.300 10 7.300V10H7v3.500h3V22z"/>',
	);
	$html = '';
	foreach ( ekg_kanaele() as $slug => $k ) {
		if ( $k['url'] ) {
			$html .= '<li><a href="' . esc_url( $k['url'] ) . '" rel="noopener"><svg viewBox="0 0 24 24" width="24" height="24" fill="currentColor" aria-hidden="true" focusable="false">' . $zeichen[ $slug ] . '</svg>' . esc_html( $k['name'] ) . '</a></li>';
		}
	}
	return $html ? '<ul class="kanaele">' . $html . '</ul>' : '';
}

function ekg_kontakt_html( string $bereich ): string {
	$d     = ekg_bereich_daten( $bereich );
	$zeile = array_filter( array( esc_html( $d['strasse'] ), esc_html( trim( $d['plz'] . ' ' . $d['ort'] ) ) ) );
	$html  = $zeile ? '<address>' . implode( '<br>', $zeile ) . '</address>' : '';
	$wege  = array_filter( array(
		$d['telefon'] ? 'Telefon ' . ekg_telefon_link( $d['telefon'] ) : '',
		$d['mail'] ? ekg_mail_link( $d['mail'] ) : '',
	) );
	return $html . ( $wege ? '<p>' . implode( '<br>', $wege ) . '</p>' : '' );
}

add_action( 'init', static function (): void {
	ekg_block( 'oeffnungszeiten', 'Öffnungszeiten', 'Reguläre Zeiten und aktuelle Ausnahmen eines Bereichs.', 'clock',
		array(
			'bereich'        => ekg_bereich_attribut_schema(),
			'schliesszeiten' => array( 'type' => 'string', 'label' => 'Jahresübersicht der Schließzeiten', 'enum' => array( 'automatisch', 'zeigen', 'weglassen' ), 'default' => 'automatisch' ),
		),
		static function ( array $attribute, string $inhalt, $block ): string {
			$bereich = ekg_bereich_attribut( $attribute, $block );
			$html    = ekg_oeffnungszeiten_html( $bereich, true );
			// Automatisch heißt: bei Kitas und anderen weiteren Bereichen, nicht beim Gemeindebüro.
			if ( 'zeigen' === $attribute['schliesszeiten'] || ( 'automatisch' === $attribute['schliesszeiten'] && EKG_HAUPTBEREICH !== $bereich ) ) {
				$html .= ekg_schliesszeiten_html( $bereich );
			}
			return $html ? '<div ' . get_block_wrapper_attributes( array( 'class' => 'oeffnungszeiten' ) ) . '>' . $html . '</div>' : '';
		}
	);
	ekg_block( 'schliesszeiten', 'Schließzeiten', 'Jahresübersicht aller Schließzeiten eines Bereichs, das nächste Jahr sobald es Einträge gibt.', 'calendar-alt',
		array( 'bereich' => ekg_bereich_attribut_schema() ),
		static function ( array $attribute, string $inhalt, $block ): string {
			$html = ekg_schliesszeiten_html( ekg_bereich_attribut( $attribute, $block ) ) ?: ekg_leerhinweis( 'Für dieses Jahr sind keine Schließzeiten eingetragen.' );
			return $html ? '<div ' . get_block_wrapper_attributes() . '>' . $html . '</div>' : '';
		}
	);
	ekg_block( 'kontaktdaten', 'Kontaktdaten', 'Adresse, Telefon und E-Mail eines Bereichs.', 'location',
		array( 'bereich' => ekg_bereich_attribut_schema() ),
		static function ( array $attribute, string $inhalt, $block ): string {
			$html = ekg_kontakt_html( ekg_bereich_attribut( $attribute, $block ) ) ?: ekg_leerhinweis( 'Noch keine Kontaktdaten eingetragen.' );
			return $html ? '<div ' . get_block_wrapper_attributes( array( 'class' => 'kontaktdaten' ) ) . '>' . $html . '</div>' : '';
		}
	);
} );
