<?php
/**
 * Verknüpfungen zwischen Inhalten: „Gehört zu Seite“, Hervorheben mit Ablaufdatum, Themenliste, A–Z, Karte.
 */
defined( 'ABSPATH' ) || exit;

function ekg_verknuepfbare_typen(): array {
	return apply_filters( 'ekg_verknuepfbare_typen', array( 'post' ) );
}

/** Nachrichten und Seiten werden bis zu einem Datum hervorgehoben. Termine haben dafür den Schalter „Besondere Veranstaltung“. */
function ekg_hervorhebbare_typen(): array {
	return array( 'post', 'page' );
}

/** Was das Fenster der Startseite schon zeigt, lassen die Listen darunter aus. Mit Nummer: merken, ohne: abfragen. */
function ekg_im_fenster( int $id = 0 ): array {
	static $ids = array();
	if ( $id ) {
		$ids[ $id ] = $id;
	}
	return array_values( $ids );
}

add_action( 'init', static function (): void {
	$darf = static fn( $e, $k, $id ) => current_user_can( 'edit_post', $id );
	foreach ( ekg_verknuepfbare_typen() as $typ ) {
		// Eine Zeile pro Seite, damit sich danach suchen lässt.
		register_post_meta( $typ, 'ekg_seite', array(
			'type' => 'integer', 'single' => false, 'show_in_rest' => true, 'sanitize_callback' => 'absint', 'auth_callback' => $darf,
		) );
	}
	register_post_meta( 'post', 'ekg_offen_bis', array(
		'type' => 'string', 'single' => true, 'default' => '', 'show_in_rest' => true, 'sanitize_callback' => 'ekg_datum', 'auth_callback' => $darf,
	) );
	foreach ( ekg_hervorhebbare_typen() as $typ ) {
		register_post_meta( $typ, 'ekg_hervorheben_bis', array(
			'type' => 'string', 'single' => true, 'default' => '', 'show_in_rest' => true, 'sanitize_callback' => 'ekg_datum', 'auth_callback' => $darf,
		) );
	}
}, 11 );

/** Hervorgehobene Nachrichten und Seiten der Kirchengemeinde (oder dort zusätzlich gezeigte), deren Ablaufdatum noch nicht vorbei ist. Was zuerst abläuft, steht vorn. */
function ekg_highlights( int $anzahl = 2 ): array {
	return ekg_posts_im_bereich( EKG_HAUPTBEREICH, array(
		'post_type'   => ekg_hervorhebbare_typen(),
		'numberposts' => $anzahl,
		'meta_key'    => 'ekg_hervorheben_bis',
		'orderby'     => 'meta_value',
		'order'       => 'ASC',
		'meta_query'  => array( array( 'key' => 'ekg_hervorheben_bis', 'value' => ekg_heute(), 'compare' => '>=' ) ),
	) );
}

/** Stellenanzeigen der Kirchengemeinde (oder dort zusätzlich gezeigte), die noch offen sind. Die neueste steht vorn. */
function ekg_offene_stellen(): array {
	return ekg_posts_im_bereich( EKG_HAUPTBEREICH, array(
		'numberposts'  => 20,
		'has_password' => false,
		'meta_query'   => array( array( 'key' => 'ekg_offen_bis', 'value' => ekg_heute(), 'compare' => '>=' ) ),
	) );
}

/** Die Übersicht aller Stellen: die Seite, zu der die Anzeigen gehören, sonst die mitgelieferte. */
function ekg_stellen_seite( array $stellen ): ?WP_Post {
	foreach ( $stellen as $p ) {
		$seiten = ekg_seiten_zu( $p->ID );
		if ( $seiten ) {
			return $seiten[0];
		}
	}
	$seite = get_page_by_path( 'ueber-uns/stellenangebote' );
	return $seite && 'publish' === $seite->post_status ? $seite : null;
}

/** Entfallen mit 0.22.0. Bleibt leer stehen, weil das Theme bis 0.9.7 die Funktion noch aufruft und sonst jede Seite abbricht, wenn nur dieses Plugin aktualisiert ist. */
function ekg_meldung(): ?array {
	return null;
}

/** Nachrichten zu einer Seite. Stellenanzeigen, deren „Stelle offen bis“ vorbei ist, fehlen. */
function ekg_nachrichten_zu( int $seite, int $anzahl ): array {
	return get_posts( array( 'post_type' => 'post', 'numberposts' => $anzahl, 'meta_query' => array(
		array( 'key' => 'ekg_seite', 'value' => $seite ),
		array(
			'relation' => 'OR',
			array( 'key' => 'ekg_offen_bis', 'compare' => 'NOT EXISTS' ),
			array( 'key' => 'ekg_offen_bis', 'value' => '' ),
			array( 'key' => 'ekg_offen_bis', 'value' => ekg_heute(), 'compare' => '>=' ),
		),
	) ) );
}

/** Der Rückweg: veröffentlichte Seiten, zu denen eine Nachricht oder ein Termin gehört. Reihenfolge wie im Editor. */
function ekg_seiten_zu( int $id ): array {
	$ids = array_unique( array_filter( array_map( 'absint', (array) get_post_meta( $id, 'ekg_seite' ) ) ) );
	return array_values( array_filter( array_map( 'get_post', $ids ), static fn( $p ) => $p && 'page' === $p->post_type && 'publish' === $p->post_status ) );
}

function ekg_nachricht_zeile( WP_Post $p ): string {
	return '<li><time datetime="' . esc_attr( get_the_date( 'Y-m-d', $p ) ) . '">' . esc_html( get_the_date( 'j. F Y', $p ) ) . '</time><a href="' . esc_url( get_permalink( $p ) ) . '">' . esc_html( get_the_title( $p ) ) . '</a></li>';
}

/**
 * Breite und Länge aus einer Eingabe: „48.68, 9.27“, auch mit deutschem Komma, oder ein kopierter Link von OpenStreetMap.
 *
 * @return array{0:float,1:float}|null
 */
function ekg_kartenpunkt( $eingabe ): ?array {
	$text = is_scalar( $eingabe ) ? trim( (string) $eingabe ) : '';
	$zahl = '(-?\d{1,3}(?:[.,]\d+)?)';
	if ( ! preg_match( '~[?&]m?lat=' . $zahl . '&(?:amp;)?m?lon=' . $zahl . '~', $text, $t )
		&& ! preg_match( '~#map=[\d.]+/' . $zahl . '/' . $zahl . '~', $text, $t )
		&& ! preg_match( '~^' . $zahl . '(?:\s*[,;/]\s+|\s+|[;/])' . $zahl . '$~', $text, $t )
		&& ! preg_match( '~^(-?\d{1,3}\.\d+),(-?\d{1,3}\.\d+)$~', $text, $t ) ) {
		return null;
	}
	$b = (float) str_replace( ',', '.', $t[1] );
	$l = (float) str_replace( ',', '.', $t[2] );
	return abs( $b ) <= 90 && abs( $l ) <= 180 ? array( $b, $l ) : null;
}

function ekg_kartenpunkt_hilfe( string $wert = '' ): string {
	return ( '' !== $wert && ! ekg_kartenpunkt( $wert ) ? 'Diese Angabe ist nicht lesbar, die Karte fehlt deshalb. ' : '' )
		. 'Breite und Länge, zum Beispiel 48.12345, 9.12345, oder ein Link von openstreetmap.org. Dort den Ort mit der rechten Maustaste anklicken und „Adresse anzeigen“ wählen. Bei einer neuen Adresse auch diesen Punkt ändern. Leer = nur Adresse und Link.';
}

/** Adresse und Punkt für die Anfahrt zu einem Bereich. */
function ekg_kartenziel( string $bereich ): array {
	if ( EKG_HAUPTBEREICH === $bereich ) {
		return array( 'adresse' => ekg_profil( 'kartenadresse' ), 'punkt' => ekg_kartenpunkt( ekg_profil( 'kartenpunkt' ) ) );
	}
	$d = ekg_bereich_daten( $bereich );
	return array( 'adresse' => implode( ', ', array_filter( array( $d['strasse'], trim( $d['plz'] . ' ' . $d['ort'] ) ) ) ), 'punkt' => ekg_kartenpunkt( $d['kartenpunkt'] ) );
}

add_action( 'init', static function (): void {
	ekg_block( 'themenliste', 'Termine und Nachrichten zu dieser Seite', 'Zeigt alles, was über „Gehört zu Seite“ hierher verweist. Ohne Einträge bleibt der Block unsichtbar.', 'list-view',
		array(
			'termine'     => array( 'type' => 'integer', 'label' => 'Anzahl Termine', 'default' => 5 ),
			'nachrichten' => array( 'type' => 'integer', 'label' => 'Anzahl Nachrichten', 'default' => 3 ),
		),
		static function ( array $a, string $inhalt, $block ): string {
			$seite = ekg_block_inhalt( $block );
			$seite = ekg_aenderung_original( $seite ) ?: $seite;   // auch in der Vorschau einer Änderung
			$html  = '';
			if ( $a['termine'] > 0 && function_exists( 'ekg_termine_liste' ) ) {
				$termine = ekg_termine_liste( array( 'seite' => $seite, 'anzahl' => min( 50, $a['termine'] ) ) );
				if ( $termine ) {
					$html .= '<h2>Nächste Termine</h2><ul class="terminliste">' . implode( '', array_map( 'ekg_termin_zeile', $termine ) ) . '</ul>';
				}
			}
			$nachrichten = $a['nachrichten'] > 0 ? ekg_nachrichten_zu( $seite, min( 50, $a['nachrichten'] ) ) : array();
			if ( $nachrichten ) {
				$html .= '<h2>Aktuelles dazu</h2><ul class="mehr-nachr">' . implode( '', array_map( 'ekg_nachricht_zeile', $nachrichten ) ) . '</ul>';
			}
			$html = $html ?: ekg_leerhinweis( 'Hier erscheinen Termine und Nachrichten, die über „Gehört zu Seite“ auf diese Seite verweisen.' );
			return $html ? '<section ' . get_block_wrapper_attributes( array( 'class' => 'themenliste' ) ) . '>' . $html . '</section>' : '';
		}
	);

	ekg_block( 'zugehoerige-seiten', 'Links zu den zugeordneten Seiten', 'Führt von einer Nachricht oder einem Termin zu den Seiten aus „Gehört zu Seite“. Ohne Zuordnung bleibt der Block unsichtbar.', 'admin-links', array(),
		static function ( array $a, string $inhalt, $block ): string {
			$links = array_map( static fn( $p ) => '<p><a class="btn" href="' . esc_url( get_permalink( $p ) ) . '">' . esc_html( wp_strip_all_tags( get_the_title( $p ) ) ) . '</a></p>', ekg_seiten_zu( ekg_block_inhalt( $block ) ) );
			return $links ? '<div ' . get_block_wrapper_attributes( array( 'class' => 'kasten rose zugehoerig' ) ) . '><h2>Mehr dazu</h2>' . implode( '', $links ) . '</div>' : '';
		}, 'vorlage'
	);

	ekg_block( 'a-z', 'A–Z-Index', 'Alle Seiten aller Bereiche, alphabetisch.', 'editor-ol', array(),
		static function (): string {
			$gruppen = array();
			foreach ( get_posts( array( 'post_type' => 'page', 'numberposts' => -1, 'has_password' => false, 'exclude' => array( (int) get_option( 'page_on_front' ) ) ) ) as $p ) {
				$titel = get_the_title( $p );
				$a     = strtoupper( remove_accents( mb_substr( $titel, 0, 1 ) ) )[0] ?? '#';
				$zusatz = ekg_bereich_von( $p->ID );
				$gruppen[ ctype_alpha( $a ) ? $a : '#' ][] = array( remove_accents( mb_strtolower( $titel ) ), '<li><a href="' . esc_url( get_permalink( $p ) ) . '">' . esc_html( $titel ) . '</a>' . ( EKG_HAUPTBEREICH !== $zusatz ? ' <small>(' . esc_html( ekg_bereich_daten( $zusatz )['name'] ) . ')</small>' : '' ) . '</li>' );
			}
			ksort( $gruppen );
			$sprung = '';
			$html   = '';
			foreach ( $gruppen as $buchstabe => $eintraege ) {
				usort( $eintraege, static fn( $x, $y ) => strnatcmp( $x[0], $y[0] ) );
				$anker   = 'az-' . ( '#' === $buchstabe ? 'sonst' : strtolower( $buchstabe ) );
				$sprung .= '<li><a href="#' . $anker . '">' . $buchstabe . '</a></li>';
				$html   .= '<h2 id="' . $anker . '">' . $buchstabe . '</h2><ul>' . implode( '', array_column( $eintraege, 1 ) ) . '</ul>';
			}
			return '<div ' . get_block_wrapper_attributes( array( 'class' => 'a-z' ) ) . '><nav aria-label="Buchstaben"><ul class="sprung">' . $sprung . '</ul></nav>' . $html . '</div>';
		}
	);

	ekg_block( 'karte', 'Karte (Zwei-Klick)', 'OpenStreetMap-Karte, die erst nach einem Klick lädt. Zeigt von selbst die Adresse des Bereichs.', 'location-alt',
		array(
			'bereich' => ekg_bereich_attribut_schema(),
			'adresse' => array( 'type' => 'string', 'label' => 'Andere Adresse (leer = Adresse des Bereichs)', 'default' => '' ),
			'breite'  => array( 'type' => 'string', 'label' => 'Breitengrad dazu (z. B. 48.68)', 'default' => '' ),
			'laenge'  => array( 'type' => 'string', 'label' => 'Längengrad dazu (z. B. 9.27)', 'default' => '' ),
		),
		static function ( array $a, string $inhalt, $block ): string {
			$ziel  = ekg_kartenziel( ekg_bereich_attribut( $a, $block ) );
			$punkt = is_numeric( $a['breite'] ) && is_numeric( $a['laenge'] ) ? ekg_kartenpunkt( $a['breite'] . ', ' . $a['laenge'] ) : null;
			if ( '' !== $a['adresse'] ) {
				$ziel = array( 'adresse' => $a['adresse'], 'punkt' => null );   // Der Punkt des Bereichs gehört nicht zu einer anderen Adresse.
			}
			$punkt   = $punkt ?: $ziel['punkt'];
			$adresse = $ziel['adresse'];
			if ( '' === $adresse && ! $punkt ) {
				return ekg_leerhinweis( 'Noch keine Adresse eingetragen.' );
			}
			$html   = '' === $adresse ? '' : '<p><strong>' . esc_html( $adresse ) . '</strong></p>';
			$extern = 'https://www.openstreetmap.org/search?query=' . rawurlencode( $adresse );
			if ( $punkt ) {
				[ $b, $l ] = $punkt;
				$extern    = sprintf( 'https://www.openstreetmap.org/?mlat=%1$.5F&mlon=%2$.5F#map=17/%1$.5F/%2$.5F', $b, $l );
				$url       = sprintf( 'https://www.openstreetmap.org/export/embed.html?bbox=%.5F%%2C%.5F%%2C%.5F%%2C%.5F&layer=mapnik&marker=%.5F%%2C%.5F', $l - .0032, $b - .0024, $l + .0032, $b + .0024, $b, $l );
				$html     .= '<p data-ekg-karte-hinweis>Beim Laden der Karte wird Ihre IP-Adresse an OpenStreetMap übertragen.</p><p><button class="btn" type="button" data-ekg-karte="' . esc_url( $url ) . '" data-ekg-karte-titel="' . esc_attr( 'Karte von OpenStreetMap' . ( '' === $adresse ? '' : ': ' . $adresse ) ) . '">Karte laden</button></p>';
				wp_enqueue_script( 'ekg-karte', EKG_KERN_URL . 'assets/karte.js', array(), EKG_KERN_VERSION, array( 'in_footer' => true ) );
			} elseif ( ekg_ist_vorschau() ) {
				$html .= ekg_leerhinweis( 'Für die Karte fehlt der „Punkt auf der Karte“. Er steht bei der Kirchengemeinde unter Gemeinde > Einrichtung, sonst unter Gemeinde > Öffnungszeiten & Kontakt.' );
			}
			return '<div ' . get_block_wrapper_attributes( array( 'class' => 'zwei-klick' ) ) . '>' . $html . '<p><a href="' . esc_url( $extern ) . '" rel="noopener">Bei OpenStreetMap ansehen</a></p></div>';
		}
	);
} );

/** Mailadressen in Texten verschleiern. */
add_filter( 'the_content', static function ( string $html ): string {
	return preg_replace_callback( '/(mailto:)?[A-Za-z0-9._%+-]+@[A-Za-z0-9.-]+\.[A-Za-z]{2,}/', static fn( $t ) => antispambot( $t[0] ), $html );
}, 99 );

/** Künftige Jahreslosungen sind bis zum 1. Januar nur für die Redaktion sichtbar. */
add_action( 'template_redirect', static function (): void {
	if ( is_singular( 'jahreslosung' ) && ! current_user_can( 'edit_posts' )
		&& (int) get_post_meta( get_queried_object_id(), 'ekg_jahr', true ) > (int) substr( ekg_heute(), 0, 4 ) ) {
		$GLOBALS['wp_query']->set_404();
		status_header( 404 );
		nocache_headers();
	}
}, 1 );

/* ---------- Listen und Kacheln ---------- */

/** Nachricht mit Datum, Titel, Kurztext und kleinem Foto für die Übersicht. */
function ekg_nachricht_kurz( WP_Post $p ): string {
	$bild = get_post_thumbnail_id( $p );
	$text = has_excerpt( $p ) ? get_the_excerpt( $p ) : wp_strip_all_tags( strip_shortcodes( excerpt_remove_blocks( $p->post_content ) ) );
	$foto = $bild ? '<div class="foto">' . wp_get_attachment_image( $bild, 'medium', false, array( 'alt' => '', 'sizes' => '210px' ) ) . ekg_bildnachweis_html( $bild ) . '</div>' : '';
	return '<article class="nachricht"><div><time datetime="' . esc_attr( get_the_date( 'Y-m-d', $p ) ) . '">' . esc_html( get_the_date( 'j. F Y', $p ) ) . '</time><h3><a href="' . esc_url( get_permalink( $p ) ) . '">' . esc_html( get_the_title( $p ) ) . '</a></h3><p>' . esc_html( wp_trim_words( $text, 18, ' …' ) ) . '</p></div>' . $foto . '</article>';
}

/** Eine Scheibe im Nachrichtenfenster. Das Foto füllt die Scheibe, der Text steht auf einem farbigen Feld. */
function ekg_nachricht_scheibe( WP_Post $p, bool $gross ): string {
	$bild = get_post_thumbnail_id( $p );
	$text = has_excerpt( $p ) ? get_the_excerpt( $p ) : wp_strip_all_tags( strip_shortcodes( excerpt_remove_blocks( $p->post_content ) ) );
	$foto = $bild ? '<div class="foto">' . wp_get_attachment_image( $bild, 'large', false, array( 'alt' => '', 'sizes' => $gross ? '(max-width:900px) 100vw, 720px' : '(max-width:900px) 100vw, 500px' ) ) . ekg_bildnachweis_html( $bild ) . '</div>' : '';
	return '<article class="glas-nachricht' . ( $gross ? ' gross' : '' ) . ( $bild ? ' mit-foto' : '' ) . '">' . $foto . '<div class="feld"><time datetime="' . esc_attr( get_the_date( 'Y-m-d', $p ) ) . '">' . esc_html( get_the_date( 'j. F Y', $p ) ) . '</time><h3><a href="' . esc_url( get_permalink( $p ) ) . '">' . esc_html( get_the_title( $p ) ) . '</a></h3><p>' . esc_html( wp_trim_words( $text, $gross ? 30 : 16, ' …' ) ) . '</p></div></article>';
}

/** Die neueste Nachricht mit Foto kommt in die große Scheibe, ohne Foto einfach die neueste. */
function ekg_nachrichten_html( array $posts ): string {
	$posts = array_values( $posts );
	$gross = 0;
	foreach ( $posts as $i => $p ) {
		if ( has_post_thumbnail( $p ) ) {
			$gross = $i;
			break;
		}
	}
	[ $haupt ] = array_splice( $posts, $gross, 1 );
	return ekg_nachricht_scheibe( $haupt, true ) . implode( '', array_map( static fn( $p ) => ekg_nachricht_scheibe( $p, false ), $posts ) );
}

function ekg_kachel( string $url, string $titel, string $text = '', string $klasse = '' ): string {
	return '<li class="kachel ' . esc_attr( $klasse ) . '"><h3><a href="' . esc_url( $url ) . '">' . esc_html( $titel ) . '</a></h3>' . ( $text ? '<p>' . esc_html( $text ) . '</p>' : '' ) . '</li>';
}

/**
 * Unterer Link auf der Kachel eines Bereichs, einstellbar unter Gemeinde > Öffnungszeiten & Kontakt.
 * Ohne Angabe führt er zur Kontaktseite. Ist die gewählte Seite nicht mehr öffentlich, gilt wieder dieser Link samt Text.
 */
function ekg_kachel_link( array $d ): array {
	$text  = (string) get_term_meta( $d['id'], 'ekg_kachel_text', true );
	$seite = (int) get_term_meta( $d['id'], 'ekg_kachel_seite', true );
	if ( $seite && 'publish' === get_post_status( $seite ) ) {
		return array( 'text' => $text ?: wp_strip_all_tags( get_the_title( $seite ) ), 'url' => get_permalink( $seite ) );
	}
	return array( 'text' => $seite || ! $text ? 'Anmeldung & Kontakt' : $text, 'url' => home_url( $d['startseite'] . 'kontakt/' ) );
}

add_action( 'init', static function (): void {
	ekg_block( 'nachrichten', 'Nachrichten', 'Die neuesten Nachrichten als farbige Scheiben, die jüngste mit Foto groß.', 'format-aside',
		array( 'anzahl' => array( 'type' => 'integer', 'label' => 'Anzahl', 'default' => 6 ), 'bereich' => ekg_bereich_attribut_schema() ),
		static function ( array $a, string $inhalt, $block ): string {
			$posts = ekg_posts_im_bereich( ekg_bereich_attribut( $a, $block ), array( 'numberposts' => max( 1, min( 30, $a['anzahl'] ) ), 'post__not_in' => ekg_im_fenster() ) );
			if ( ! $posts ) {
				return '<p>Zurzeit gibt es keine Nachrichten.</p>';
			}
			return '<div ' . get_block_wrapper_attributes( array( 'class' => 'glasrahmen' ) ) . '><div class="nachrichten n' . min( 5, count( $posts ) ) . '">' . ekg_nachrichten_html( $posts ) . '</div></div>';
		}
	);
	ekg_block( 'unterseiten', 'Kacheln der Unterseiten', 'Zeigt alle Unterseiten der aktuellen Seite als Kacheln.', 'grid-view', array(),
		static function ( array $a, string $inhalt, $block ): string {
			$seiten = get_pages( array( 'parent' => ekg_block_inhalt( $block ), 'sort_column' => 'menu_order,post_title' ) );
			return $seiten ? '<div ' . get_block_wrapper_attributes() . '><ul class="kacheln">' . implode( '', array_map( static fn( $p ) => ekg_kachel( get_permalink( $p ), get_the_title( $p ), has_excerpt( $p ) ? get_the_excerpt( $p ) : '' ), $seiten ) ) . '</ul></div>' : ekg_leerhinweis( 'Diese Seite hat keine Unterseiten.' );
		}
	);
	ekg_block( 'kita-kacheln', 'Kacheln der Kitas', 'Links zu allen weiteren Bereichen in ihren Farben. Den Satz darunter liefert der Auszug der jeweiligen Startseite, den Link stellen Sie unter Gemeinde > Öffnungszeiten & Kontakt ein.', 'smiley',
		array( 'titel' => array( 'type' => 'string', 'label' => 'Überschrift (freiwillig)', 'default' => '' ) ),
		static function ( array $a ): string {
			$html = '';
			foreach ( array_keys( ekg_weitere_bereiche() ) as $slug ) {
				$d     = ekg_bereich_daten( $slug );
				$seite = get_page_by_path( trim( $d['startseite'], '/' ) );
				$satz  = $seite && has_excerpt( $seite ) ? get_the_excerpt( $seite ) : 'Unsere Kita, das Team, Aktuelles und Termine.';
				$link  = ekg_kachel_link( $d );
				$html .= str_replace( '</li>', '<p class="mehr"><a href="' . esc_url( $link['url'] ) . '">' . esc_html( $link['text'] ) . '<span class="sr-only"> ' . esc_html( $d['name'] ) . '</span></a></p></li>', ekg_kachel( home_url( $d['startseite'] ), $d['name'], $satz, ekg_bereich_klassen( $slug ) ) );
			}
			if ( ! $html ) {
				return ekg_leerhinweis( 'Hier erscheinen weitere Bereiche wie Kitas, sobald es welche gibt.' );
			}
			return '<div ' . get_block_wrapper_attributes() . '>' . ( $a['titel'] ? '<h2 class="titel">' . esc_html( $a['titel'] ) . '</h2>' : '' ) . '<ul class="kacheln">' . $html . '</ul></div>';
		}
	);
} );
