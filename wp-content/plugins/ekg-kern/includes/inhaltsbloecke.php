<?php
/**
 * Blöcke zum Gestalten von Texten: Infobox, Zeitleiste und Diagramm. Das Aussehen steht im Theme.
 *
 * Infobox und Zeitleiste enthalten andere Blöcke, das Diagramm ein mehrzeiliges Datenfeld. Beides kann „autoRegister“ nicht,
 * deshalb haben sie ein eigenes Skript für den Editor (assets/bloecke.js).
 */
defined( 'ABSPATH' ) || exit;

/** Arten der Infobox: Name und Zeichen (24 × 24). */
function ekg_infobox_arten(): array {
	return array(
		'info'    => array( 'Information', '<circle cx="12" cy="12" r="10"/><path d="M12 11v6M12 7v.01"/>' ),
		'wichtig' => array( 'Wichtig', '<path d="M12 3 2 20h20L12 3zM12 10v4M12 17v.01"/>' ),
		'tipp'    => array( 'Tipp', '<path d="M9 18h6M10 21h4M12 3a6 6 0 0 0-4 10.5c.8.8 1 1.5 1 2.5h6c0-1 .2-1.7 1-2.5A6 6 0 0 0 12 3z"/>' ),
	);
}

function ekg_diagramm_arten(): array {
	return array( 'balken' => 'Balken (waagerecht)', 'saeulen' => 'Säulen (senkrecht)', 'linie' => 'Linie (Verlauf)', 'kreis' => 'Kreis (Anteile)', 'fortschritt' => 'Fortschrittsbalken (Ziel)' );
}

/** Zahl in deutscher oder technischer Schreibweise: 1.234,5 | 1234.5 | 12 %. Punkte vor genau drei Ziffern sind Tausenderpunkte. */
function ekg_diagramm_zahl( string $text ): ?float {
	$z = preg_replace( '/[^\d.,\-]/u', '', str_replace( array( '−', '–' ), '-', $text ) );
	if ( str_contains( $z, ',' ) || preg_match( '/^-?\d{1,3}(\.\d{3})+$/', $z ) ) {
		$z = str_replace( array( '.', ',' ), array( '', '.' ), $z );
	}
	return is_numeric( $z ) ? (float) $z : null;
}

/**
 * Liest das Datenfeld. Jede Zeile ist „Name; Wert; Wert“, aus Excel kopierte Zeilen mit Tabulator gehen auch.
 * Steht in der ersten Zeile keine einzige Zahl, sind es die Namen der Reihen. Jahreszahlen als Reihennamen brauchen ein leeres erstes Feld.
 *
 * @return array{reihen: string[], zeilen: array<int, array{0: string, 1: array<int, float|null>}>}
 */
function ekg_diagramm_daten( string $text ): array {
	$zeilen = array();
	foreach ( preg_split( '/\R/u', $text ) as $zeile ) {
		if ( '' !== trim( $zeile ) ) {
			$zeilen[] = array_map( 'trim', preg_split( str_contains( $zeile, "\t" ) ? '/\t/' : '/;/', $zeile ) );
		}
	}
	$reihen = array();
	if ( $zeilen && count( $zeilen[0] ) > 1 && ( '' === $zeilen[0][0] || ! array_filter( array_slice( $zeilen[0], 1 ), static fn( string $w ): bool => null !== ekg_diagramm_zahl( $w ) ) ) ) {
		$reihen = array_slice( array_shift( $zeilen ), 1 );
	}
	$anzahl = $zeilen ? max( array_map( 'count', $zeilen ) ) - 1 : 0;
	return array(
		'reihen' => $anzahl > 0 ? array_pad( array_slice( $reihen, 0, $anzahl ), $anzahl, '' ) : array(),
		'zeilen' => $anzahl > 0 ? array_map( static fn( array $z ): array => array( $z[0], array_pad( array_map( 'ekg_diagramm_zahl', array_slice( $z, 1 ) ), $anzahl, null ) ), $zeilen ) : array(),
	);
}

function ekg_diagramm_wert( ?float $wert, string $einheit ): string {
	if ( null === $wert ) {
		return '–';
	}
	$stellen = min( 2, strlen( rtrim( substr( strrchr( number_format( $wert, 2, '.', '' ), '.' ), 1 ), '0' ) ) );
	return number_format_i18n( $wert, 1 === $stellen && str_contains( $einheit, '€' ) ? 2 : $stellen ) . ( $einheit ? "\u{a0}" . $einheit : '' );
}

function ekg_diagramm_html( array $a ): string {
	$art     = isset( ekg_diagramm_arten()[ $a['art'] ] ) ? $a['art'] : 'balken';
	$einheit = trim( $a['einheit'] );
	$daten   = ekg_diagramm_daten( $a['daten'] );
	$titel   = trim( $a['titel'] );
	if ( ! $daten['zeilen'] ) {
		return ekg_leerhinweis( 'Diagramm: Bitte rechts in der Seitenleiste die Zahlen eintragen.' );
	}
	$kopf = '<figure class="diagramm diagramm-' . $art . '">' . ( $titel ? '<p class="diagramm-titel">' . esc_html( $titel ) . '</p>' : '' );
	$fuss = ( $a['quelle'] ? '<figcaption>' . esc_html( $a['quelle'] ) . '</figcaption>' : '' ) . '</figure>';

	if ( 'fortschritt' === $art ) {
		$html = '';
		foreach ( $daten['zeilen'] as [ $name, $werte ] ) {
			$ist  = (float) $werte[0];
			$ziel = (float) ( $werte[1] ?? 0 ) ?: 100.0;
			$teil = $ziel > 0 ? max( 0, min( 100, $ist / $ziel * 100 ) ) : 0;
			// Ohne Ziel ist der Wert schon eine Prozentzahl.
			$text = isset( $werte[1] ) ? ekg_diagramm_wert( $ist, $einheit ) . ' von ' . ekg_diagramm_wert( $ziel, $einheit ) : ekg_diagramm_wert( $ist, $einheit ?: '%' );
			$html .= '<li><span class="name">' . esc_html( $name ) . '</span><span class="wert">' . esc_html( $text ) . '</span><span class="bahn" aria-hidden="true"><span style="width:' . round( $teil, 2 ) . '%"></span></span></li>';
		}
		return $kopf . '<ul class="fortschritt">' . $html . '</ul>' . $fuss;
	}

	// Die Bibliothek lädt nur auf Seiten, auf denen dieser Block wirklich steht.
	wp_enqueue_script( 'ekg-diagramm' );
	$namen = array_filter( $daten['reihen'] );
	$html  = '<table><thead><tr><th scope="col"><span class="sr-only">Angabe</span></th>';
	foreach ( $daten['reihen'] as $r ) {
		$html .= '<th scope="col">' . esc_html( $r ?: ( $titel ?: 'Wert' ) ) . '</th>';
	}
	$html .= '</tr></thead><tbody>';
	foreach ( $daten['zeilen'] as [ $name, $werte ] ) {
		$html .= '<tr><th scope="row">' . esc_html( $name ) . '</th>';
		foreach ( $werte as $w ) {
			$html .= '<td>' . esc_html( ekg_diagramm_wert( $w, $einheit ) ) . '</td>';
		}
		$html .= '</tr>';
	}
	$json   = array( 'art' => $art, 'einheit' => $einheit, 'namen' => array_column( $daten['zeilen'], 0 ), 'reihen' => array() );
	foreach ( $daten['reihen'] as $i => $r ) {
		$json['reihen'][] = array( 'name' => $r, 'werte' => array_map( static fn( array $z ) => $z[1][ $i ], $daten['zeilen'] ) );
	}
	$hoehe  = 'balken' === $art ? 4 + count( $daten['zeilen'] ) * max( 2.6, count( $daten['reihen'] ) * 1.5 ) + ( $namen ? 2.5 : 0 ) : 22;
	$flaeche = '<div class="diagramm-flaeche" style="height:' . round( $hoehe, 1 ) . 'rem"><canvas role="img" aria-label="' . esc_attr( ( $titel ?: 'Diagramm' ) . '. Die Zahlen stehen in der Tabelle darunter.' ) . '" data-diagramm="' . esc_attr( wp_json_encode( $json ) ) . '"></canvas></div>';
	// Ohne JavaScript bliebe die Fläche leer. Dann entfällt sie, die Tabelle lässt sich trotzdem aufklappen.
	return $kopf . $flaeche . '<details class="diagramm-zahlen"><summary>Zahlen als Tabelle</summary><div class="wp-block-table">' . $html . '</tbody></table></div></details>'
		. '<noscript><style>.diagramm-flaeche{display:none}</style></noscript>' . $fuss;
}

add_action( 'init', static function (): void {
	wp_register_script( 'ekg-chartjs', EKG_KERN_URL . 'assets/chartjs/chart.umd.min.js', array(), '4.6.2', array( 'in_footer' => true, 'strategy' => 'defer' ) );
	wp_register_script( 'ekg-diagramm', EKG_KERN_URL . 'assets/diagramm.js', array( 'ekg-chartjs' ), EKG_KERN_VERSION, array( 'in_footer' => true, 'strategy' => 'defer' ) );
	wp_register_script( 'ekg-bloecke-editor', EKG_KERN_URL . 'assets/bloecke.js', array( 'wp-blocks', 'wp-block-editor', 'wp-element', 'wp-components', 'wp-server-side-render', 'ekg-diagramm' ), EKG_KERN_VERSION, true );
	$auswahl = static fn( array $l ): array => array_map( static fn( $w, $n ): array => array( 'value' => $w, 'label' => is_array( $n ) ? $n[0] : $n ), array_keys( $l ), $l );
	wp_add_inline_script( 'ekg-bloecke-editor', 'window.ekgBloecke = ' . wp_json_encode( array( 'infobox' => $auswahl( ekg_infobox_arten() ), 'zeichen' => array_map( static fn( array $a ): string => $a[1], ekg_infobox_arten() ), 'diagramm' => $auswahl( ekg_diagramm_arten() ) ) ) . ';', 'before' );

	$text  = static fn( string $vorgabe = '' ): array => array( 'type' => 'string', 'default' => $vorgabe );
	$block = static function ( string $name, string $titel, string $beschreibung, string $icon, array $attribute, callable $ausgabe, array $mehr = array() ): void {
		register_block_type( 'ekg/' . $name, $mehr + array(
			'api_version'           => 3,
			'title'                 => $titel,
			'description'           => $beschreibung,
			'icon'                  => $icon,
			'category'              => 'ekg',
			'attributes'            => $attribute,
			'supports'              => array( 'html' => false ),
			'editor_script_handles' => array( 'ekg-bloecke-editor' ),
			'render_callback'       => $ausgabe,
		) );
		if ( empty( $mehr['parent'] ) ) {
			ekg_block_ort( 'ueberall', 'ekg/' . $name );
		}
	};

	$block( 'infobox', 'Infobox', 'Hebt einen kurzen Hinweis hervor, zum Beispiel eine Frist oder was mitzubringen ist.', 'info-outline',
		array( 'art' => $text( 'info' ) + array( 'enum' => array_keys( ekg_infobox_arten() ) ), 'titel' => $text() ),
		static function ( array $a, string $inhalt ): string {
			$art   = isset( ekg_infobox_arten()[ $a['art'] ] ) ? $a['art'] : 'info';
			$titel = trim( $a['titel'] );
			if ( ! $titel && ! trim( wp_strip_all_tags( $inhalt, true ) ) && ! str_contains( $inhalt, '<img' ) ) {
				return '';
			}
			return '<aside class="infobox infobox-' . $art . '" aria-label="' . esc_attr( $titel ?: ekg_infobox_arten()[ $art ][0] ) . '"><svg viewBox="0 0 24 24" width="28" height="28" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' . ekg_infobox_arten()[ $art ][1] . '</svg><div>'
				. ( $titel ? '<p class="infobox-titel">' . esc_html( $titel ) . '</p>' : '' ) . $inhalt . '</div></aside>';
		}
	);

	$block( 'zeitleiste', 'Zeitleiste', 'Ereignisse in zeitlicher Folge, zum Beispiel die Geschichte einer Kirche.', 'clock', array(),
		static fn( array $a, string $inhalt ): string => trim( $inhalt ) ? '<ol class="zeitleiste" role="list">' . $inhalt . '</ol>' : ''
	);
	$block( 'zeitleiste-eintrag', 'Eintrag der Zeitleiste', 'Zeitangabe, Überschrift und Text.', 'marker', array( 'zeit' => $text(), 'titel' => $text() ),
		static function ( array $a, string $inhalt ): string {
			if ( ! trim( $a['zeit'] . $a['titel'] ) && ! trim( wp_strip_all_tags( $inhalt, true ) ) ) {
				return '';
			}
			return '<li>' . ( trim( $a['zeit'] ) ? '<p class="zeit">' . esc_html( $a['zeit'] ) . '</p>' : '' ) . '<div>' . ( trim( $a['titel'] ) ? '<h3>' . esc_html( $a['titel'] ) . '</h3>' : '' ) . $inhalt . '</div></li>';
		},
		array( 'parent' => array( 'ekg/zeitleiste' ) )
	);

	$block( 'diagramm', 'Diagramm', 'Zahlen als Balken, Säulen, Linie, Kreis oder Fortschrittsbalken.', 'chart-bar',
		array( 'art' => $text( 'balken' ) + array( 'enum' => array_keys( ekg_diagramm_arten() ) ), 'titel' => $text(), 'daten' => $text(), 'einheit' => $text(), 'quelle' => $text() ),
		static fn( array $a ): string => ekg_diagramm_html( $a )
	);
} );
