<?php
/**
 * „Als Newsletter vorbereiten“: Aus einer veröffentlichten Nachricht oder einem Termin wird der Entwurf einer Ausgabe.
 *
 * - Verschickt wird dabei nichts. Anlegen darf nur, wer für eine Liste zuständig ist.
 * - Die Ausgabe ist eine Kopie. Spätere Änderungen an der Nachricht ändern sie nicht.
 * - Blöcke, die in Mailprogrammen nicht funktionieren, werden umgewandelt oder weggelassen. Was fehlt, steht im Kasten „Versand“.
 */
defined( 'ABSPATH' ) || exit;

const EKG_NL_QUELLE      = '_ekg_nl_quelle';
const EKG_NL_WEGGELASSEN = '_ekg_nl_weggelassen';

/* ---------- Blöcke umwandeln ---------- */

/** Baut einen Block mit fertigem HTML. */
function ekg_nl_block( string $name, string $html, array $attribute = array() ): string {
	return get_comment_delimited_block_content( $name, $attribute, $html );
}

/** Bild aus der Mediathek als Block. */
function ekg_nl_bild_block( int $id ): string {
	$bild = wp_attachment_is_image( $id ) ? wp_get_attachment_image_src( $id, 'large' ) : false;
	return $bild ? ekg_nl_block( 'core/image', '<figure class="wp-block-image size-large"><img src="' . esc_url( $bild[0] ) . '" alt="' . esc_attr( trim( (string) get_post_meta( $id, '_wp_attachment_image_alt', true ) ) ) . '" class="wp-image-' . $id . '"/></figure>', array( 'id' => $id, 'sizeSlug' => 'large', 'linkDestination' => 'none' ) ) : '';
}

/** Liste als Block, auch mit Unterlisten. */
function ekg_nl_liste_block( DOMElement $liste ): string {
	$punkte = '';
	foreach ( $liste->childNodes as $li ) {
		if ( 'li' !== $li->nodeName ) {
			continue;
		}
		$text  = '';
		$unter = '';
		foreach ( $li->childNodes as $k ) {
			if ( in_array( $k->nodeName, array( 'ul', 'ol' ), true ) ) {
				$unter .= ekg_nl_liste_block( $k );
			} else {
				$text .= $li->ownerDocument->saveHTML( $k );
			}
		}
		$punkte .= ekg_nl_block( 'core/list-item', '<li>' . ekg_nl_fliesstext( $text ) . $unter . '</li>' );
	}
	$ol = 'ol' === $liste->nodeName;
	return '' === $punkte ? '' : ekg_nl_block( 'core/list', ( $ol ? '<ol' : '<ul' ) . ' class="wp-block-list">' . $punkte . ( $ol ? '</ol>' : '</ul>' ), $ol ? array( 'ordered' => true ) : array() );
}

/** Nur, was in einer Textzeile stehen darf. */
function ekg_nl_fliesstext( string $html ): string {
	$html = wp_kses( $html, array( 'a' => array( 'href' => true ), 'strong' => array(), 'b' => array(), 'em' => array(), 'i' => array(), 'br' => array(), 'sub' => array(), 'sup' => array(), 's' => array() ) );
	return trim( preg_replace( '~^(\s|<br\s*/?>)+|(\s|<br\s*/?>)+$~', '', $html ) );
}

/** Freies HTML (alte Inhalte, Zitate, Tabellen) als Absätze, Überschriften, Listen und Bilder. */
function ekg_nl_html_bloecke( string $html ): string {
	$html = trim( strip_shortcodes( preg_replace( array( '~<(script|style|iframe|form|video|audio|object|svg|noscript)\b.*?</\1>~is', '~<!--.*?-->~s' ), '', $html ) ) );
	if ( '' === $html ) {
		return '';
	}
	$dom = new DOMDocument();
	$dom->loadHTML( '<?xml encoding="utf-8"?><div>' . $html . '</div>', LIBXML_NOERROR | LIBXML_NOWARNING | LIBXML_HTML_NODEFDTD );
	$aus   = '';
	$zeile = '';
	$fertig = static function () use ( &$aus, &$zeile ): void {
		$text = ekg_nl_fliesstext( $zeile );
		if ( '' !== trim( wp_strip_all_tags( $text ), " \n\r\t\u{a0}" ) ) {
			$aus .= ekg_nl_block( 'core/paragraph', '<p>' . $text . '</p>' );
		}
		$zeile = '';
	};
	$gehen = static function ( DOMNode $eltern ) use ( &$gehen, &$aus, &$zeile, $fertig, $dom ): void {
		foreach ( $eltern->childNodes as $k ) {
			$name = $k->nodeName;
			if ( preg_match( '/^h[1-6]$/', $name ) ) {
				$fertig();
				$stufe = max( 2, (int) $name[1] );
				$text  = ekg_nl_fliesstext( implode( '', array_map( array( $dom, 'saveHTML' ), iterator_to_array( $k->childNodes ) ) ) );
				$aus  .= '' === $text ? '' : ekg_nl_block( 'core/heading', "<h$stufe class=\"wp-block-heading\">$text</h$stufe>", 2 === $stufe ? array() : array( 'level' => $stufe ) );
			} elseif ( 'ul' === $name || 'ol' === $name ) {
				$fertig();
				$aus .= ekg_nl_liste_block( $k );
			} elseif ( 'tr' === $name ) {
				$fertig();
				$zellen = array();
				foreach ( $k->childNodes as $z ) {
					$text = in_array( $z->nodeName, array( 'td', 'th' ), true ) ? ekg_nl_fliesstext( implode( '', array_map( array( $dom, 'saveHTML' ), iterator_to_array( $z->childNodes ) ) ) ) : '';
					if ( '' !== $text ) {
						$zellen[] = $text;
					}
				}
				$zeile = implode( 2 === count( $zellen ) && ! str_ends_with( $zellen[0], ':' ) ? ': ' : ( 2 === count( $zellen ) ? ' ' : ', ' ), $zellen );
				$fertig();
			} elseif ( 'img' === $name ) {
				$fertig();
				$aus .= preg_match( '/\bwp-image-(\d+)\b/', $k->getAttribute( 'class' ), $t ) ? ekg_nl_bild_block( (int) $t[1] ) : '';
			} elseif ( $k instanceof DOMElement && ( in_array( $name, array( 'p', 'div', 'blockquote', 'figure', 'figcaption', 'table', 'caption', 'thead', 'tbody', 'tfoot', 'section', 'article', 'pre', 'cite', 'hr', 'dl', 'dt', 'dd' ), true ) || $k->getElementsByTagName( 'img' )->length ) ) {
				$fertig();
				$gehen( $k );
				$fertig();
			} else {
				$zeile .= $dom->saveHTML( $k );
			}
		}
	};
	$gehen( $dom->getElementsByTagName( 'div' )->item( 0 ) );
	$fertig();
	return $aus;
}

/** Besteht ein Block nur aus Teilen, die in Mailprogrammen funktionieren? */
function ekg_nl_block_passt( array $b ): bool {
	if ( ! in_array( $b['blockName'], ekg_nl_bloecke(), true ) || ekg_nl_block_versteckt( $b ) ) {
		return false;
	}
	foreach ( $b['innerBlocks'] as $k ) {
		if ( ! ekg_nl_block_passt( $k ) ) {
			return false;
		}
	}
	return true;
}

/** Im Editor ausgeblendete Blöcke sieht auf der Website niemand, also gehören sie auch nicht in die Mail. */
function ekg_nl_block_versteckt( array $b ): bool {
	return false === ( $b['attrs']['metadata']['blockVisibility'] ?? true );
}

/**
 * Wandelt Blöcke einer Nachricht in Blöcke einer Ausgabe um. $fehlt sammelt die Namen der weggelassenen.
 *
 * @param array    $bloecke Ergebnis von parse_blocks().
 * @param string[] $fehlt
 */
function ekg_nl_umwandeln( array $bloecke, array &$fehlt, int $tiefe = 0 ): string {
	$aus = '';
	foreach ( $bloecke as $b ) {
		$name = (string) $b['blockName'];
		$html = (string) $b['innerHTML'];
		if ( $tiefe > 20 || ekg_nl_block_versteckt( $b ) ) {
			continue;
		}
		if ( ekg_nl_block_passt( $b ) ) {
			$aus .= serialize_block( $b );
		} elseif ( '' === $name ) {
			$aus .= ekg_nl_html_bloecke( wpautop( $html ) );
		} elseif ( 'core/block' === $name ) {
			$muster = get_post( (int) ( $b['attrs']['ref'] ?? 0 ) );
			$aus   .= $muster && 'wp_block' === $muster->post_type && 'publish' === $muster->post_status ? ekg_nl_umwandeln( parse_blocks( $muster->post_content ), $fehlt, $tiefe + 5 ) : '';
		} elseif ( 'core/gallery' === $name ) {
			$bilder = array_values( array_filter( $b['innerBlocks'], 'ekg_nl_block_passt' ) );
			$aus   .= $bilder ? serialize_block( $bilder[0] ) : '';
			if ( 1 !== count( $bilder ) ) {
				$fehlt[] = $bilder ? 'Galerie (nur das erste Bild ist dabei)' : 'Galerie';
			}
		} elseif ( 'core/media-text' === $name || 'core/cover' === $name ) {
			$aus .= ekg_nl_bild_block( (int) ( $b['attrs'][ 'core/cover' === $name ? 'id' : 'mediaId' ] ?? 0 ) ) . ekg_nl_umwandeln( $b['innerBlocks'], $fehlt, $tiefe + 1 );
		} elseif ( 'core/file' === $name ) {
			$aus .= preg_match( '~<a\b[^>]*href="([^"]+)"[^>]*>(.*?)</a>~is', $html, $t ) ? ekg_nl_html_bloecke( '<p><a href="' . $t[1] . '">' . $t[2] . '</a></p>' ) : '';
		} elseif ( $b['innerBlocks'] ) {
			// Spalten, Gruppen, Aufklappbares: Der Inhalt steht in der Mail untereinander, die Zeile zum Aufklappen als Überschrift.
			$aus .= 'core/details' === $name && preg_match( '~<summary[^>]*>(.*?)</summary>~is', $html, $t ) ? ekg_nl_html_bloecke( '<h3>' . $t[1] . '</h3>' ) : '';
			$aus .= ekg_nl_umwandeln( $b['innerBlocks'], $fehlt, $tiefe + 1 );
		} elseif ( 'core/accordion-heading' === $name ) {
			$aus .= ekg_nl_html_bloecke( '<h3>' . ( preg_match( '~__toggle-title[^>]*>(.*?)</span>~is', $html, $t ) ? $t[1] : wp_strip_all_tags( $html ) ) . '</h3>' );
		} elseif ( in_array( $name, array( 'core/table', 'core/html', 'core/freeform', 'core/preformatted', 'core/verse', 'core/pullquote', 'core/code' ), true ) ) {
			$neu  = ekg_nl_html_bloecke( $html );
			$aus .= $neu;
			if ( '' === $neu && '' !== trim( $html ) ) {
				$fehlt[] = ekg_nl_block_titel( $name );
			}
		} elseif ( ! in_array( $name, array( 'core/spacer', 'core/more', 'core/nextpage' ), true ) ) {
			$fehlt[] = ekg_nl_block_titel( $name );
		}
	}
	return $aus;
}

function ekg_nl_block_titel( string $name ): string {
	return WP_Block_Type_Registry::get_instance()->get_registered( $name )?->title ?: $name;
}

/* ---------- Ausgabe aus einer Nachricht oder einem Termin ---------- */

/** @return string[] */
function ekg_nl_quelltypen(): array {
	return (array) apply_filters( 'ekg_newsletter_quellen', array( 'post', 'veranstaltung' ) );
}

/** Nur Öffentliches: Der Link in der Mail muss für alle funktionieren. */
function ekg_nl_quelle_geht( ?WP_Post $post ): bool {
	return $post && in_array( $post->post_type, ekg_nl_quelltypen(), true ) && 'publish' === $post->post_status && '' === $post->post_password;
}

/** Listen, für die jemand schreiben darf. @return array<string, array> */
function ekg_nl_meine_listen( int $person = 0 ): array {
	return array_filter( ekg_nl_listen(), static fn( $slug ): bool => ekg_nl_darf( (string) $slug, $person ), ARRAY_FILTER_USE_KEY );
}

/** Wann, wo und Eintritt als Absatz. Auf der Website steht das im Kasten neben dem Text. */
function ekg_nl_termin_absatz( int $id, ?array $t ): string {
	if ( ! $t ) {
		return '';
	}
	$m       = static fn( string $k ): string => trim( (string) get_post_meta( $id, $k, true ) );
	$wo      = ekg_termin_adresse( $id );
	$serie   = ekg_termin_wiederholung( $id );
	$betrag  = $m( 'ekg_eintritt' );
	$zeilen  = array_filter( array(
		'Wann'     => ekg_termin_zeit_lang( $t ) . ( $serie ? ' (' . $serie . ')' : '' ),
		'Wo'       => implode( ', ', array_filter( array( $wo['name'], $wo['strasse'], trim( $wo['plz'] . ' ' . $wo['ort'] ) ) ) ),
		'Eintritt' => preg_match( '/^[\d.,]+$/', $betrag ) ? $betrag . ' €' : $betrag,
	) );
	$text    = implode( '<br>', array_map( static fn( string $n, string $w ): string => '<strong>' . $n . ':</strong> ' . esc_html( $w ), array_keys( $zeilen ), $zeilen ) );
	$absage  = $m( 'ekg_abgesagt' ) ? ekg_nl_block( 'core/paragraph', '<p><strong>Dieser Termin fällt aus.</strong></p>' ) : '';
	return $absage . ekg_nl_block( 'core/paragraph', '<p>' . $text . '</p>' );
}

/** Betreff, Blöcke und was weggelassen wurde. @return array{titel:string, inhalt:string, fehlt:string[]} */
function ekg_nl_aus_inhalt( WP_Post $post ): array {
	$fehlt  = array();
	$termin = 'veranstaltung' === $post->post_type && function_exists( 'ekg_termin_einzeln' );
	$t      = $termin ? ekg_termin_einzeln( $post->ID ) : null;
	$link   = $t ? ekg_termin_url( $t ) : (string) get_permalink( $post );
	$text   = ekg_nl_umwandeln( parse_blocks( $post->post_content ), $fehlt );
	if ( '' === trim( wp_strip_all_tags( $text ) ) && '' !== trim( $post->post_excerpt ) ) {
		$text = ekg_nl_block( 'core/paragraph', '<p>' . esc_html( wp_strip_all_tags( $post->post_excerpt ) ) . '</p>' ) . $text;
	}
	// Sprunglinks führen zur Stelle auf der Website, in der Mail gibt es ihr Ziel nicht.
	$text = str_replace( 'href="#', 'href="' . esc_url( $link ) . '#', $text );
	$bild = (int) get_post_thumbnail_id( $post );
	$bild = $bild && ! in_array( $bild, ekg_bilder_in( $text ), true ) ? ekg_nl_bild_block( $bild ) : '';
	$knopf = ekg_nl_block( 'core/buttons', '<div class="wp-block-buttons">' . ekg_nl_block( 'core/button', '<div class="wp-block-button"><a class="wp-block-button__link wp-element-button" href="' . esc_url( $link ) . '">' . ( $termin ? 'Zum Termin auf der Website' : 'Auf der Website ansehen' ) . '</a></div>' ) . '</div>' );
	return array(
		'titel'  => ( $termin && get_post_meta( $post->ID, 'ekg_abgesagt', true ) ? 'Abgesagt: ' : '' ) . $post->post_title,
		'inhalt' => $bild . ( $termin ? ekg_nl_termin_absatz( $post->ID, $t ) : '' ) . $text . $knopf,
		'fehlt'  => array_values( array_unique( $fehlt ) ),
	);
}

/** Legt den Entwurf an. 0, wenn der Inhalt nicht öffentlich ist. */
function ekg_nl_aus_inhalt_anlegen( string $liste, int $quelle ): int {
	$post = get_post( $quelle );
	if ( ! ekg_nl_quelle_geht( $post ) ) {
		return 0;
	}
	$neu = ekg_nl_aus_inhalt( $post );
	return ekg_nl_ausgabe_anlegen( $liste, 0, array( 'post_title' => $neu['titel'], 'post_content' => $neu['inhalt'], 'meta_input' => array( EKG_NL_QUELLE => $quelle, EKG_NL_WEGGELASSEN => $neu['fehlt'] ) ) );
}

/* ---------- Verwaltung ---------- */

function ekg_nl_aus_url( int $quelle ): string {
	return add_query_arg( array( 'action' => 'ekg_nl_aus', 'post' => $quelle, '_wpnonce' => wp_create_nonce( 'ekg_nl_aus_' . $quelle ) ), admin_url( 'admin.php' ) );
}

/** Schon vorbereitete Ausgaben eigener Listen, neueste zuerst. @return WP_Post[] */
function ekg_nl_ausgaben_aus( int $quelle ): array {
	return $quelle ? array_values( array_filter( get_posts( array( 'post_type' => 'ekg_ausgabe', 'post_status' => 'private', 'numberposts' => 10, 'meta_key' => EKG_NL_QUELLE, 'meta_value' => $quelle ) ), static fn( WP_Post $a ): bool => ekg_nl_darf( ekg_nl_liste_von( $a->ID ) ) ) ) : array();
}

/** Bei einer Liste entsteht der Entwurf sofort, bei mehreren fragt vorher eine Seite. */
add_action( 'admin_action_ekg_nl_aus', static function (): void {
	$quelle = (int) ( $_REQUEST['post'] ?? 0 );
	check_admin_referer( 'ekg_nl_aus_' . $quelle );
	$meine = ekg_nl_meine_listen();
	$liste = is_string( $_REQUEST['liste'] ?? null ) ? sanitize_key( $_REQUEST['liste'] ) : '';
	if ( ! $meine || ( '' !== $liste && ! isset( $meine[ $liste ] ) ) ) {
		wp_die( 'Sie sind für keine passende Newsletter-Liste zuständig.' );
	}
	if ( ! ekg_nl_quelle_geht( get_post( $quelle ) ) ) {
		wp_die( 'Das geht nur mit veröffentlichten Nachrichten und Terminen ohne Passwort.' );
	}
	if ( '' === $liste && count( $meine ) > 1 ) {
		wp_safe_redirect( ekg_nl_url( '', array( 'aus' => $quelle ) ) );
		exit;
	}
	$neu = ekg_nl_aus_inhalt_anlegen( '' === $liste ? (string) array_key_first( $meine ) : $liste, $quelle );
	if ( ! $neu ) {
		wp_die( 'Der Entwurf ließ sich nicht anlegen. Bitte versuchen Sie es noch einmal.' );
	}
	wp_safe_redirect( admin_url( 'post.php?action=edit&post=' . $neu ) );
	exit;
} );

/** Auswahl der Liste. */
function ekg_nl_aus_seite( int $quelle ): void {
	$post = get_post( $quelle );
	echo '<div class="wrap"><h1>Als Newsletter vorbereiten</h1>';
	if ( ! ekg_nl_quelle_geht( $post ) || ! ekg_nl_meine_listen() ) {
		echo '<p>Das geht nur mit veröffentlichten Nachrichten und Terminen und nur für Zuständige einer Liste.</p></div>';
		return;
	}
	echo '<p>Aus „' . esc_html( get_the_title( $post ) ) . '“ entsteht ein Entwurf. Verschickt wird noch nichts.</p><form method="post" action="' . esc_url( ekg_nl_aus_url( $quelle ) ) . '"><fieldset><legend><strong>Für welche Liste?</strong></legend>';
	foreach ( ekg_nl_meine_listen() as $slug => $l ) {
		echo '<p><label><input type="radio" name="liste" required value="' . esc_attr( (string) $slug ) . '"> ' . esc_html( $l['name'] ) . ' (' . (int) ekg_nl_anzahl( (string) $slug ) . ' Abonnenten' . ( ekg_nl_ist_aktiv( $l ) ? '' : ', ausgeschaltet' ) . ')</label></p>';
	}
	echo '</fieldset><p><button class="button button-primary">Entwurf anlegen</button> <a class="button" href="' . esc_url( ekg_nl_url() ) . '">Abbrechen</a></p></form></div>';
}

/** Zusatz im Kasten „Versand“ der Ausgabe: woher sie stammt und was fehlt. */
function ekg_nl_quelle_html( int $ausgabe ): string {
	$quelle = get_post( (int) get_post_meta( $ausgabe, EKG_NL_QUELLE, true ) ?: -1 );
	if ( ! $quelle ) {
		return '';
	}
	$fehlt = array_filter( (array) get_post_meta( $ausgabe, EKG_NL_WEGGELASSEN, true ) );
	return '<hr><p>Vorbereitet aus <a href="' . esc_url( (string) get_permalink( $quelle ) ) . '">' . esc_html( get_the_title( $quelle ) ) . '</a>. Spätere Änderungen dort kommen hier nicht an.</p>'
		. ( $fehlt ? '<p><strong>Nicht oder nur teilweise übernommen:</strong> ' . esc_html( implode( ', ', $fehlt ) ) . '. Der Knopf am Ende führt zum vollständigen Inhalt auf der Website.</p>' : '' );
}

/** Link in den Listen der Nachrichten und Termine. */
add_filter( 'post_row_actions', static function ( array $links, WP_Post $post ): array {
	if ( ekg_nl_quelle_geht( $post ) && ekg_nl_meine_listen() ) {
		$links['ekg_newsletter'] = '<a href="' . esc_url( ekg_nl_aus_url( $post->ID ) ) . '">Als Newsletter vorbereiten</a>';
	}
	return $links;
}, 15, 2 );

/** Knopf im Editor. */
add_action( 'enqueue_block_editor_assets', static function (): void {
	$id = (int) get_the_ID();
	if ( ! $id || ! in_array( get_current_screen()->post_type ?? '', ekg_nl_quelltypen(), true ) || ! ekg_nl_meine_listen() ) {
		return;
	}
	wp_enqueue_script( 'ekg-newsletter-editor', plugins_url( 'assets/editor.js', __DIR__ ), array( 'wp-plugins', 'wp-editor', 'wp-element', 'wp-components', 'wp-data' ), EKG_NEWSLETTER_VERSION, true );
	wp_add_inline_script( 'ekg-newsletter-editor', 'window.ekgNewsletter = ' . wp_json_encode( array(
		'url'  => ekg_nl_aus_url( $id ),
		'schon' => array_map( static fn( WP_Post $a ): array => array( 'titel' => ekg_nl_betreff( $a ) ?: '(ohne Betreff)', 'stand' => ekg_nl_stand_text( $a->ID ), 'url' => ekg_nl_url( '', array( 'ausgabe' => $a->ID ) ) ), ekg_nl_ausgaben_aus( $id ) ),
	) ) . ';', 'before' );
} );
