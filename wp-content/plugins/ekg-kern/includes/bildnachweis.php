<?php
/**
 * Bildnachweise: Copyright (Pflicht) und Link (optional) an jedem Bild der Mediathek.
 * Der Nachweis erscheint automatisch beim Bild. Ohne Copyright lässt sich ein Inhalt mit dem Bild nicht veröffentlichen.
 */
defined( 'ABSPATH' ) || exit;

add_action( 'init', static function (): void {
	foreach ( array( 'ekg_copyright' => 'sanitize_text_field', 'ekg_copyright_url' => 'esc_url_raw' ) as $feld => $pruefung ) {
		register_post_meta( 'attachment', $feld, array(
			'type' => 'string', 'single' => true, 'default' => '', 'show_in_rest' => true, 'sanitize_callback' => $pruefung,
			'auth_callback' => static fn( $e, $k, $id ) => current_user_can( 'edit_post', $id ),
		) );
	}
} );

/** Setzt „©“ vor die Angabe, damit ein Name am Porträt nicht wie der Name der gezeigten Person wirkt. Gespeichert bleibt die Eingabe. Ohne Zeichen: wenn es schon dasteht oder niemand ein Recht am Bild hat (KI, gemeinfrei). */
function ekg_copyright_text( string $text ): string {
	$text = trim( $text );
	return '' === $text || preg_match( '~©|\(c\)|^copyright\b|^KI\b|\bCC0\b|\bgemeinfrei|\bpublic domain\b~iu', $text ) ? $text : "©\u{00A0}" . $text;
}

function ekg_bildnachweis_html( int $id ): string {
	$text = ekg_copyright_text( (string) get_post_meta( $id, 'ekg_copyright', true ) );
	if ( '' === $text ) {
		return '';
	}
	$url  = esc_url( (string) get_post_meta( $id, 'ekg_copyright_url', true ), array( 'http', 'https' ) );
	$text = esc_html( $text );
	return '<small class="bildnachweis">' . ( $url ? '<a href="' . $url . '" rel="noopener">' . $text . '</a>' : $text ) . '</small>';
}

/** Felder in der Mediathek und im Auswahlfenster. */
add_filter( 'attachment_fields_to_edit', static function ( array $felder, WP_Post $bild ): array {
	if ( wp_attachment_is_image( $bild ) ) {
		$felder['ekg_copyright']     = array(
			'label' => 'Copyright *',
			// Eigenes Feld statt der Vorgabe: Am leeren Platzhalter erkennt das CSS, dass die Angabe fehlt.
			'input' => 'html',
			'html'  => sprintf( '<input type="text" class="text" id="attachments-%1$d-ekg_copyright" name="attachments[%1$d][ekg_copyright]" value="%2$s" placeholder=" " aria-required="true">', $bild->ID, esc_attr( (string) get_post_meta( $bild->ID, 'ekg_copyright', true ) ) ),
			'helps' => 'Pflicht: Wer hat das Bild gemacht? Zum Beispiel „Kirchengemeinde“. Das Zeichen © ergänzt die Website.',
		);
		$felder['ekg_copyright_url'] = array(
			'label' => 'Copyright-Link',
			'value' => get_post_meta( $bild->ID, 'ekg_copyright_url', true ),
			'helps' => 'Nur wenn die Lizenz einen Link verlangt.',
		);
	}
	return $felder;
}, 10, 2 );

add_filter( 'attachment_fields_to_save', static function ( array $post, array $eingabe ): array {
	foreach ( array( 'ekg_copyright', 'ekg_copyright_url' ) as $feld ) {
		if ( isset( $eingabe[ $feld ] ) ) {
			update_post_meta( $post['ID'], $feld, $eingabe[ $feld ] );
		}
	}
	return $post;
}, 10, 2 );

add_filter( 'wp_prepare_attachment_for_js', static function ( array $antwort, WP_Post $bild ): array {
	$antwort['ekgCopyright']      = (string) get_post_meta( $bild->ID, 'ekg_copyright', true );
	$antwort['ekgCopyrightFehlt'] = ekg_copyright_fehlt( $bild->ID );
	return $antwort;
}, 10, 2 );

/** Fehlt die Angabe? Das eigene Logo braucht keine, es steht nur im Kopf der Website. */
function ekg_copyright_fehlt( int $id ): bool {
	return ekg_logo_id() !== $id && (bool) ekg_bilder_ohne_copyright( array( $id ) );
}

/** Felder oben, Hinweis auf den Bildern: in der Mediathek und in jedem Auswahlfenster. */
add_action( 'wp_enqueue_media', static function (): void {
	if ( ! is_admin() ) {
		return;
	}
	wp_enqueue_script( 'ekg-kern-mediathek', EKG_KERN_URL . 'assets/mediathek.js', array( 'media-views', ...( 'upload.php' === $GLOBALS['pagenow'] ? array( 'media-grid' ) : array() ) ), EKG_KERN_VERSION, true );
	wp_enqueue_style( 'ekg-kern-mediathek', EKG_KERN_URL . 'assets/mediathek.css', array(), EKG_KERN_VERSION );
} );

/** Editor: Knopf „Bilddaten bearbeiten“ beim Beitragsbild und Nachfrage bei Bildern ohne Copyright. */
add_action( 'enqueue_block_editor_assets', static function (): void {
	if ( empty( get_current_screen()->post_type ) ) {
		return;
	}
	wp_enqueue_media();
	wp_enqueue_script( 'ekg-kern-bilddaten', EKG_KERN_URL . 'assets/bilddaten.js', array( 'wp-plugins', 'wp-editor', 'wp-element', 'wp-components', 'wp-data', 'wp-core-data', 'wp-hooks', 'wp-notices', 'media-views' ), EKG_KERN_VERSION, true );
	wp_add_inline_script( 'ekg-kern-bilddaten', 'window.ekgBilddaten = ' . wp_json_encode( array( 'mediathek' => admin_url( 'upload.php?item=' ) ) ) . ';', 'before' );
} );

/** Alle Mediathek-Bilder, die ein Inhalt verwendet: Beitragsbild und Bilder in Blöcken. */
function ekg_bilder_in( string $inhalt, int $beitragsbild = 0 ): array {
	$ids    = $beitragsbild ? array( $beitragsbild ) : array();
	$suchen = static function ( array $bloecke ) use ( &$suchen, &$ids ): void {
		foreach ( $bloecke as $b ) {
			$id = match ( $b['blockName'] ) {
				'core/image', 'core/cover' => $b['attrs']['id'] ?? 0,
				'core/media-text'          => $b['attrs']['mediaId'] ?? 0,
				default                    => 0,
			};
			if ( $id ) {
				$ids[] = (int) $id;
			}
			$suchen( $b['innerBlocks'] );
		}
	};
	$suchen( parse_blocks( $inhalt ) );
	return array_values( array_unique( $ids ) );
}

function ekg_bilder_ohne_copyright( array $ids ): array {
	return array_values( array_filter( $ids, static fn( $id ) => wp_attachment_is_image( $id ) && '' === trim( (string) get_post_meta( $id, 'ekg_copyright', true ) ) ) );
}

/** Mit Text und Beitragsbild nennt die Meldung auch, wo das Bild steht. Sonst sucht man bei einem gerade getauschten Beitragsbild an der falschen Stelle. */
function ekg_copyright_fehler( array $ids, ?string $inhalt = null, int $beitragsbild = 0 ): string {
	$im_text = null === $inhalt ? array() : ekg_bilder_in( $inhalt );
	$namen   = array_map( static function ( $id ) use ( $im_text, $beitragsbild ): string {
		$orte = array_filter( array( $id === $beitragsbild ? 'Beitragsbild' : '', in_array( $id, $im_text, true ) ? 'Bild im Text' : '' ) );
		return '„' . ( get_the_title( $id ) ?: basename( (string) get_attached_file( $id ) ) ) . '“' . ( $orte ? ' (' . implode( ' und ', $orte ) . ')' : '' );
	}, $ids );
	return 'Bitte zuerst das Copyright eintragen für: ' . implode( ', ', $namen ) . '. Das Feld steht in der Mediathek beim Bild' . ( in_array( $beitragsbild, $ids, true ) ? ', beim Beitragsbild auch im Editor unter „Bilddaten bearbeiten“.' : '.' )
		. ( array_intersect( $ids, $im_text ) ? ' Wird ein Bild im Text nicht mehr gebraucht, können Sie es dort auch löschen.' : '' );
}

function ekg_copyright_pruefen( $daten, WP_REST_Request $anfrage ) {
	if ( is_wp_error( $daten ) ) {
		return $daten;
	}
	$alt    = empty( $daten->ID ) ? null : get_post( $daten->ID );
	$status = $daten->post_status ?? ( $alt->post_status ?? 'draft' );
	if ( ! in_array( $status, array( 'publish', 'future', 'pending', 'private' ), true ) ) {
		return $daten;
	}
	$bild  = $anfrage->has_param( 'featured_media' ) ? (int) $anfrage['featured_media'] : ( $alt ? (int) get_post_thumbnail_id( $alt ) : 0 );
	$text  = $daten->post_content ?? ( $alt->post_content ?? '' );
	$fehlt = ekg_bilder_ohne_copyright( ekg_bilder_in( $text, $bild ) );
	return $fehlt ? new WP_Error( 'ekg_copyright_fehlt', ekg_copyright_fehler( $fehlt, $text, $bild ), array( 'status' => 400 ) ) : $daten;
}

add_action( 'init', static function (): void {
	foreach ( array( 'post', 'page', 'veranstaltung', 'person', 'jahreslosung' ) as $typ ) {
		add_filter( 'rest_pre_insert_' . $typ, 'ekg_copyright_pruefen', 20, 2 );
	}
}, 20 );

/** Nachweis an Bild-Blöcken und Beitragsbildern ergänzen. */
add_filter( 'render_block', static function ( string $html, array $block ): string {
	if ( '' === $html || is_admin() || is_feed() ) {
		return $html;
	}
	$id = match ( $block['blockName'] ) {
		'core/image'               => (int) ( $block['attrs']['id'] ?? 0 ),
		'core/post-featured-image' => (int) get_post_thumbnail_id(),
		default                    => 0,
	};
	$nachweis = $id ? ekg_bildnachweis_html( $id ) : '';
	if ( '' === $nachweis ) {
		return $html;
	}
	if ( str_contains( $html, '</figcaption>' ) ) {
		return preg_replace( '~</figcaption>~', ' ' . addcslashes( $nachweis, '\\$' ) . '</figcaption>', $html, 1 );
	}
	return preg_replace( '~</figure>~', '<figcaption class="wp-element-caption">' . addcslashes( $nachweis, '\\$' ) . '</figcaption></figure>', $html, 1 );
}, 10, 2 );

/** Mediathek (Listenansicht): Spalte und Filter „Ohne Copyright“ zum Nachtragen. */
add_filter( 'manage_media_columns', static fn( array $s ): array => array_slice( $s, 0, 2, true ) + array( 'ekg_copyright' => 'Copyright' ) + $s );
add_action( 'manage_media_custom_column', static function ( string $spalte, int $id ): void {
	if ( 'ekg_copyright' === $spalte && wp_attachment_is_image( $id ) ) {
		$text = get_post_meta( $id, 'ekg_copyright', true );
		echo ekg_copyright_fehlt( $id ) ? '<strong style="color:#b32d2e">fehlt</strong>' : esc_html( $text );
	}
}, 10, 2 );
add_action( 'restrict_manage_posts', static function ( string $typ ): void {
	if ( 'attachment' === $typ ) {
		printf( '<label class="alignleft" style="margin:6px 8px 0 0"><input type="checkbox" name="ekg_ohne_copyright" value="1" %s> nur Bilder ohne Copyright</label>', checked( ! empty( $_GET['ekg_ohne_copyright'] ), true, false ) );
	}
} );
add_action( 'pre_get_posts', static function ( WP_Query $q ): void {
	if ( is_admin() && $q->is_main_query() && 'attachment' === $q->get( 'post_type' ) && ! empty( $_GET['ekg_ohne_copyright'] ) ) {
		$q->set( 'post_mime_type', 'image' );
		$q->set( 'meta_query', array( 'relation' => 'OR', array( 'key' => 'ekg_copyright', 'compare' => 'NOT EXISTS' ), array( 'key' => 'ekg_copyright', 'value' => '' ) ) );
	}
} );
