<?php
/**
 * Startseite: ein Foto der Kirche und daneben Personen einer Funktion, zum Beispiel das Pfarramt.
 * Gewählt wird beides unter Gemeinde > Einrichtung. Ohne Auswahl bleibt der Abschnitt unsichtbar.
 */
defined( 'ABSPATH' ) || exit;

const EKG_STARTFOTO_PERSONEN = 3;   // mehr passen nicht nebeneinander

/** @return array{foto:int, titel:string, text:string, seite:int, funktion:int} */
function ekg_startfoto(): array {
	$w = (array) get_option( 'ekg_startfoto', array() );
	return array(
		'foto'     => (int) ( $w['foto'] ?? 0 ),
		'titel'    => (string) ( $w['titel'] ?? '' ),
		'text'     => (string) ( $w['text'] ?? '' ),
		'seite'    => (int) ( $w['seite'] ?? 0 ),
		'funktion' => (int) ( $w['funktion'] ?? 0 ),
	);
}

function ekg_startfoto_seite( int $id ): string {
	return $id && 'publish' === get_post_status( $id ) ? (string) get_permalink( $id ) : '';
}

/** Personen der gewählten Funktion, aber nur mit Foto und Einwilligung. @return WP_Post[] */
function ekg_startfoto_personen(): array {
	$gruppe = ekg_startfoto()['funktion'] ? get_term( ekg_startfoto()['funktion'], 'funktion' ) : null;
	if ( ! $gruppe instanceof WP_Term ) {
		return array();
	}
	$mit_foto = array_filter( ekg_personen_der_gruppe( $gruppe, EKG_HAUPTBEREICH ), static fn( WP_Post $p ): bool => get_post_meta( $p->ID, 'ekg_einwilligung', true ) && wp_attachment_is_image( (int) get_post_thumbnail_id( $p ) ) );
	return array_slice( array_values( $mit_foto ), 0, EKG_STARTFOTO_PERSONEN );
}

function ekg_startfoto_bild( int $bild, string $alt, string $sizes ): string {
	return '<div class="bild">' . (string) apply_filters( 'ekg_teaserbild', wp_get_attachment_image( $bild, 'large', false, array( 'alt' => $alt, 'sizes' => $sizes ) ), $bild ) . ekg_bildnachweis_html( $bild ) . '</div>';
}

function ekg_startfoto_html(): string {
	$w        = ekg_startfoto();
	$foto     = $w['foto'] && wp_attachment_is_image( $w['foto'] ) ? $w['foto'] : 0;
	$personen = ekg_startfoto_personen();
	if ( ! $foto && ! $personen ) {
		return '';
	}
	$verlinkt = static fn( string $text, string $url ): string => $url ? '<a href="' . esc_url( $url ) . '">' . esc_html( $text ) . '</a>' : esc_html( $text );
	$alle     = ekg_startfoto_seite( (int) ( get_page_by_path( 'ueber-uns/ansprechpartner' )->ID ?? 0 ) );
	$kacheln  = '';
	$klasse   = ' personen-' . count( $personen );
	if ( $foto ) {
		$masse    = (array) wp_get_attachment_metadata( $foto );
		$klasse  .= ' mit-kirche' . ( ( $masse['height'] ?? 0 ) > ( $masse['width'] ?? 0 ) ? ' hoch' : '' );
		$url      = ekg_startfoto_seite( $w['seite'] );
		$text     = $w['text'] ?: ( $url ? html_entity_decode( get_the_title( $w['seite'] ), ENT_QUOTES | ENT_HTML5, 'UTF-8' ) : '' );
		$alt      = trim( (string) get_post_meta( $foto, '_wp_attachment_image_alt', true ) );
		$kacheln .= '<li class="kirche">' . ekg_startfoto_bild( $foto, $alt, '(max-width:900px) 100vw, 800px' ) . ( $text ? '<div class="feld"><h3>' . $verlinkt( $text, $url ) . '</h3></div>' : '' ) . '</li>';
	}
	foreach ( $personen as $p ) {
		$name     = html_entity_decode( get_the_title( $p ), ENT_QUOTES | ENT_HTML5, 'UTF-8' );
		$aufgabe  = ekg_person_aufgabe( $p->ID, $w['funktion'] );
		$kacheln .= '<li class="mensch">' . ekg_startfoto_bild( (int) get_post_thumbnail_id( $p ), '', '(max-width:900px) 100vw, 410px' )
			. '<div class="feld"><h3>' . $verlinkt( $name, trim( wp_strip_all_tags( $p->post_content ) ) ? (string) get_permalink( $p ) : $alle ) . '</h3>' . ( $aufgabe ? '<p>' . esc_html( $aufgabe ) . '</p>' : '' ) . '</div></li>';
	}
	return '<section ' . get_block_wrapper_attributes( array( 'class' => 'wrap', 'aria-labelledby' => 'startfoto-titel' ) ) . '><div class="leiste-kopf"><h2 class="titel" id="startfoto-titel">' . esc_html( $w['titel'] ?: 'Herzlich willkommen' ) . '</h2>'
		. ( $alle && $personen ? '<p><a href="' . esc_url( $alle ) . '">Alle Ansprechpartner →</a></p>' : '' ) . '</div><ul class="startfoto' . $klasse . '">' . $kacheln . '</ul></section>';
}

add_action( 'init', static function (): void {
	ekg_block( 'startfoto', 'Kirche und Personen', 'Foto der Kirche und daneben Personen, zum Beispiel das Pfarramt. Auswahl unter Gemeinde > Einrichtung.', 'camera', array(),
		static fn(): string => ekg_startfoto_html() ?: ekg_leerhinweis( 'Hier erscheinen das Foto und die Personen aus Gemeinde > Einrichtung.' ), 'vorlage' );
} );

add_filter( 'ekg_bild_einstellungen', static function ( array $liste ): array {
	$liste[] = array( 'id' => ekg_startfoto()['foto'], 'name' => 'Foto der Kirche auf der Startseite', 'url' => admin_url( 'admin.php?page=ekg-einrichtung#startfoto' ) );
	return $liste;
} );

/* ---------- Gemeinde > Einrichtung ---------- */

add_filter( 'ekg_hinweistexte', static fn( array $t ): array => $t + array( 'startfoto_fehler' => 'Das Foto für die Startseite wurde nicht übernommen, weil das Copyright fehlt. Bitte in der Mediathek am Bild eintragen und das Foto hier noch einmal auswählen. Die übrigen Angaben sind gespeichert.' ) );

add_action( 'ekg_einrichtung', static function (): void {
	$w    = ekg_startfoto();
	$url  = $w['foto'] ? (string) wp_get_attachment_image_url( $w['foto'], 'medium' ) : '';
	$feld = static fn( string $name, string $titel, string $platz, string $hilfe ): string => sprintf( '<tr><th><label for="sf-%1$s">%2$s</label></th><td><input type="text" class="regular-text" id="sf-%1$s" name="startfoto[%1$s]" value="%3$s" placeholder="%4$s"><p class="description">%5$s</p></td></tr>', esc_attr( $name ), esc_html( $titel ), esc_attr( $w[ $name ] ), esc_attr( $platz ), esc_html( $hilfe ) );
	echo '<h2 id="startfoto">Kirche und Personen auf der Startseite</h2><p>Steht unter „Was als Nächstes kommt“. Ohne Foto und ohne Personen bleibt der Abschnitt unsichtbar.</p><form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="ekg_startfoto">';
	wp_nonce_field( 'ekg_startfoto' );
	echo '<table class="form-table">' . $feld( 'titel', 'Überschrift', 'Herzlich willkommen', 'Leer = „Herzlich willkommen“.' ); // phpcs:ignore WordPress.Security.EscapeOutput
	echo '<tr><th>Foto der Kirche</th><td><input type="hidden" id="sf-foto" name="startfoto[foto]" value="' . esc_attr( (string) $w['foto'] ) . '"><img id="sf-bild" src="' . esc_url( $url ) . '" alt="" style="max-width:300px;max-height:220px"' . ( $url ? '' : ' hidden' ) . '><p><button type="button" class="button" id="sf-waehlen">Foto auswählen</button> <button type="button" class="button" id="sf-weg">Ohne Foto</button></p><p class="description">Am besten mindestens 1200 Pixel breit. Das Copyright muss in der Mediathek eingetragen sein.</p></td></tr>';
	echo $feld( 'text', 'Text auf dem Foto', 'Unsere Kirche', 'Leer = Titel der verlinkten Seite.' ); // phpcs:ignore WordPress.Security.EscapeOutput
	echo '<tr><th><label for="sf-seite">Foto führt zur Seite</label></th><td>';
	wp_dropdown_pages( array( 'id' => 'sf-seite', 'name' => 'startfoto[seite]', 'selected' => $w['seite'], 'show_option_none' => 'keine', 'option_none_value' => '0' ) );
	echo '</td></tr><tr><th><label for="sf-funktion">Personen daneben</label></th><td>';
	wp_dropdown_categories( array( 'id' => 'sf-funktion', 'name' => 'startfoto[funktion]', 'taxonomy' => 'funktion', 'selected' => $w['funktion'], 'hide_empty' => false, 'show_option_none' => 'keine', 'option_none_value' => '0', 'orderby' => 'name' ) );
	echo '<p class="description">Höchstens ' . (int) EKG_STARTFOTO_PERSONEN . '. Gezeigt wird nur, wer unter „Personen“ ein Beitragsbild und den Haken bei der Einwilligung hat. Die Reihenfolge ist dieselbe wie auf der Seite „Ansprechpartner“.</p></td></tr></table>';
	submit_button( 'Startseite speichern', 'secondary' );
	echo '</form>';
	wp_print_inline_script_tag( "( function () {
	const feld = document.getElementById( 'sf-foto' ), bild = document.getElementById( 'sf-bild' );
	const setzen = ( id, url ) => { feld.value = id; bild.src = url; bild.hidden = ! url; };
	document.getElementById( 'sf-weg' ).addEventListener( 'click', () => setzen( 0, '' ) );
	document.getElementById( 'sf-waehlen' ).addEventListener( 'click', () => {
		const wahl = wp.media( { title: 'Foto der Kirche auswählen', library: { type: 'image' }, multiple: false } );
		wahl.on( 'select', () => { const b = wahl.state().get( 'selection' ).first().toJSON(); setzen( b.id, ( b.sizes && b.sizes.medium || b ).url ); } );
		wahl.open();
	} );
}() );" );
}, 4 );

add_action( 'admin_post_ekg_startfoto', static function (): void {
	check_admin_referer( 'ekg_startfoto' );
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( 'Keine Berechtigung.' );
	}
	$ein   = array_filter( (array) ( wp_unslash( $_POST )['startfoto'] ?? array() ), 'is_string' );
	$foto  = absint( $ein['foto'] ?? 0 );
	$foto  = $foto && wp_attachment_is_image( $foto ) ? $foto : 0;
	$ohne  = $foto && '' === trim( (string) get_post_meta( $foto, 'ekg_copyright', true ) );
	$seite = absint( $ein['seite'] ?? 0 );
	$gruppe = absint( $ein['funktion'] ?? 0 );
	update_option( 'ekg_startfoto', array(
		'foto'     => $ohne ? ekg_startfoto()['foto'] : $foto,
		'titel'    => sanitize_text_field( $ein['titel'] ?? '' ),
		'text'     => sanitize_text_field( $ein['text'] ?? '' ),
		'seite'    => 'page' === get_post_type( $seite ) ? $seite : 0,
		'funktion' => $gruppe && term_exists( $gruppe, 'funktion' ) ? $gruppe : 0,
	) );
	do_action( 'ekg_anzeige_geaendert' );
	ekg_zurueck( 'ekg-einrichtung', $ohne ? 'startfoto_fehler' : 'gespeichert' );
} );
