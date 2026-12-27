<?php
/** Übersicht, einzelne Ausgabe und Block für die Startseite. Die Vorlagen bringt das Plugin mit, ein Theme kann sie überschreiben. */
defined( 'ABSPATH' ) || exit;

function ekg_gemeindebrief_pdf( int $id ): array {
	$pdf   = (int) get_post_meta( $id, 'ekg_pdf', true );
	$datei = $pdf ? (string) get_attached_file( $pdf ) : '';
	return $datei && is_file( $datei ) ? array( (string) wp_get_attachment_url( $pdf ), size_format( filesize( $datei ), 1 ) ) : array( '', '' );
}

/** Titel ohne Wiederholung: leer, wenn er nur „Gemeindebrief <Monat Jahr>“ lautet. */
function ekg_gemeindebrief_eigener_titel( int $id ): string {
	$titel = html_entity_decode( get_the_title( $id ), ENT_QUOTES | ENT_HTML5, 'UTF-8' );
	return str_contains( $titel, ekg_ausgabe_text( $id ) ) ? '' : $titel;
}

/** „Heft 1/2025, Dezember bis Februar“ oder „Dezember 2024“. */
function ekg_gemeindebrief_bezeichnung( int $id ): string {
	return implode( ', ', array_filter( ekg_gemeindebrief_heft( $id ) ) );
}

function ekg_gemeindebrief_titelbild( int $id, string $groesse = 'medium_large' ): string {
	$bild = get_post_thumbnail_id( $id );
	return $bild ? wp_get_attachment_image( $bild, $groesse, false, array( 'alt' => '' ) ) : '<span class="ohne-titelbild" aria-hidden="true">' . esc_html( ekg_ausgabe_text( $id ) ) . '</span>';
}

function ekg_gemeindebrief_knopf( int $id ): string {
	[ $url, $groesse ] = ekg_gemeindebrief_pdf( $id );
	return $url ? '<p class="knopf"><a class="btn" href="' . esc_url( $url ) . '">Gemeindebrief lesen (PDF, ' . esc_html( $groesse ) . ')<span class="sr-only"> ' . esc_html( ekg_ausgabe_text( $id ) ) . '</span></a></p>' : '';
}

/** Große Darstellung mit Titelbild, Einleitung und Knopf. */
function ekg_gemeindebrief_gross( WP_Post $p, string $ebene, int $woerter ): string {
	wp_enqueue_style( 'ekg-gemeindebrief' );
	$url   = get_permalink( $p );
	$text  = trim( wp_strip_all_tags( strip_shortcodes( excerpt_remove_blocks( $p->post_content ) ) ) );
	$titel = html_entity_decode( get_the_title( $p ), ENT_QUOTES | ENT_HTML5, 'UTF-8' );
	$mass  = wp_get_attachment_metadata( get_post_thumbnail_id( $p ) ) ?: array();
	$quer  = ( $mass['width'] ?? 0 ) > ( $mass['height'] ?? 0 ) ? ' quer' : '';
	return '<article class="gemeindebrief' . $quer . '"><div class="titelbild">' . ekg_gemeindebrief_titelbild( $p->ID ) . '</div><div>' . ( ekg_gemeindebrief_eigener_titel( $p->ID ) || ekg_gemeindebrief_heft( $p->ID )[1] ? '<p class="ausgabe">' . esc_html( ekg_gemeindebrief_bezeichnung( $p->ID ) ) . '</p>' : '' ) . '<' . $ebene . '><a href="' . esc_url( $url ) . '">' . esc_html( $titel ) . '</a></' . $ebene . '>' . ( $text ? '<p>' . esc_html( wp_trim_words( $text, $woerter, ' …' ) ) . '</p>' : '' ) . ekg_gemeindebrief_knopf( $p->ID ) . '</div></article>';
}

add_action( 'init', static function (): void {
	wp_register_style( 'ekg-gemeindebrief', plugins_url( 'assets/gemeindebrief.css', __DIR__ ), array(), EKG_GEMEINDEBRIEF_VERSION );

	ekg_block( 'gemeindebrief-aktuell', 'Aktueller Gemeindebrief', 'Die neueste Ausgabe mit Titelbild und Einleitung. Ohne Ausgabe bleibt der Block unsichtbar.', 'media-document',
		array( 'titel' => array( 'type' => 'string', 'label' => 'Überschrift', 'default' => 'Gemeindebrief' ) ),
		static function ( array $a ): string {
			$p = ekg_gemeindebriefe( 1 );
			return $p ? '<section ' . get_block_wrapper_attributes( array( 'class' => 'gemeindebrief-aktuell' ) ) . '><div class="leiste-kopf"><h2 class="titel">' . esc_html( $a['titel'] ) . '</h2><p><a href="' . esc_url( get_post_type_archive_link( 'gemeindebrief' ) ) . '">Alle Ausgaben →</a></p></div>' . ekg_gemeindebrief_gross( $p[0], 'h3', 40 ) . '</section>' : ekg_leerhinweis( 'Hier erscheint die neueste Ausgabe des Gemeindebriefs.' );
		}
	);

	ekg_block( 'gemeindebrief-archiv', 'Alle Gemeindebriefe', 'Die neueste Ausgabe groß, darunter alle älteren nach Jahren.', 'media-document', array(),
		static function (): string {
			$alle = ekg_gemeindebriefe();
			if ( ! $alle ) {
				return '<p>Zurzeit gibt es hier noch keine Ausgabe.</p>';
			}
			$html  = ekg_gemeindebrief_gross( array_shift( $alle ), 'h2', 70 );
			$jahre = array();
			foreach ( $alle as $p ) {
				[ $heft, $monate ] = ekg_gemeindebrief_heft( $p->ID );
				$jahre[ ekg_gemeindebrief_jahr( $p->ID ) ][] = '<li><a href="' . esc_url( get_permalink( $p ) ) . '">' . ekg_gemeindebrief_titelbild( $p->ID, 'medium_large' ) . '<strong>' . esc_html( $heft ) . '</strong>' . ( $monate ? '<em>' . esc_html( $monate ) . '</em> ' : '' ) . '<span>' . esc_html( ekg_gemeindebrief_eigener_titel( $p->ID ) ) . '</span></a></li>';
			}
			krsort( $jahre );
			foreach ( $jahre as $jahr => $eintraege ) {
				$html .= '<h2>' . (int) $jahr . '</h2><ul class="gemeindebriefe">' . implode( '', $eintraege ) . '</ul>';
			}
			return '<div ' . get_block_wrapper_attributes( array( 'class' => 'gemeindebrief-archiv text' ) ) . '>' . $html . '</div>';
		},
		'seite'
	);

	ekg_block( 'gemeindebrief-kopf', 'Ausgabe: Titelbild und PDF', 'Kasten auf der Seite einer Ausgabe.', 'media-document', array(),
		static function ( array $a, string $i, $b ): string {
			$id = ekg_block_inhalt( $b );
			if ( 'gemeindebrief' !== get_post_type( $id ) ) {
				return '';
			}
			wp_enqueue_style( 'ekg-gemeindebrief' );
			return '<div ' . get_block_wrapper_attributes( array( 'class' => 'gemeindebrief-kopf' ) ) . '>' . ekg_gemeindebrief_titelbild( $id, 'large' ) . ekg_gemeindebrief_knopf( $id ) . '<p><a href="' . esc_url( get_post_type_archive_link( 'gemeindebrief' ) ) . '">Alle Ausgaben</a></p></div>';
		},
		'vorlage'
	);

	$rahmen = static fn( string $inhalt ): string => '<!-- wp:template-part {"slug":"header","tagName":"header"} /--><!-- wp:group {"tagName":"main","className":"wrap seite","layout":{"type":"default"}} --><main class="wp-block-group wrap seite">' . $inhalt . '</main><!-- /wp:group --><!-- wp:template-part {"slug":"footer","tagName":"footer"} /-->';
	register_block_template( 'ekg-gemeindebrief//archive-gemeindebrief', array( 'title' => 'Gemeindebriefe: Übersicht', 'content' => $rahmen( '<!-- wp:ekg/gemeindebrief-archiv /-->' ) ) );
	register_block_template( 'ekg-gemeindebrief//single-gemeindebrief', array( 'title' => 'Gemeindebrief: einzelne Ausgabe', 'content' => $rahmen( '<!-- wp:group {"className":"zweispaltig gemeindebrief-seite","layout":{"type":"default"}} --><div class="wp-block-group zweispaltig gemeindebrief-seite"><!-- wp:group {"className":"text","layout":{"type":"default"}} --><div class="wp-block-group text"><!-- wp:post-content {"layout":{"type":"default"}} /--></div><!-- /wp:group --><!-- wp:ekg/gemeindebrief-kopf /--></div><!-- /wp:group -->' ) ) );
} );

add_filter( 'ekg_titeldaten', static function ( $daten ) {
	$start = array( array( 'Start', home_url( '/' ) ) );
	if ( is_post_type_archive( 'gemeindebrief' ) ) {
		return array( 'Gemeindebrief', 'Alle Ausgaben zum Lesen und Herunterladen.', $start );
	}
	if ( is_singular( 'gemeindebrief' ) ) {
		$start[] = array( 'Gemeindebrief', get_post_type_archive_link( 'gemeindebrief' ) );
		$id = get_queried_object_id();
		[ $heft, $monate ] = ekg_gemeindebrief_heft( $id );
		return array( get_the_title( $id ), ekg_gemeindebrief_eigener_titel( $id ) || $monate ? 'Gemeindebrief' . ( $monate ? ', ' : ' ' ) . ekg_gemeindebrief_bezeichnung( $id ) : '', $start );
	}
	return $daten;
} );
