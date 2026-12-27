<?php
/**
 * Texte zwischen Claude und dem Block-Editor. Claude schreibt einfaches HTML, daraus werden Blöcke, die der Editor ohne Meldung öffnet.
 * Vorhandene Blöcke bleiben Zeichen für Zeichen stehen, neue dürfen nur sein, was der Editor an dieser Stelle anbietet.
 */
defined( 'ABSPATH' ) || exit;

function ekg_claude_klartext( string $html ): string {
	return html_entity_decode( wp_strip_all_tags( $html ), ENT_QUOTES | ENT_HTML5, 'UTF-8' );
}

/** Blöcke mit Bildern, Dateien oder fremden Inhalten. Neue davon setzt ein Mensch im Editor ein, dort gelten Copyright und Einwilligung. */
function ekg_claude_medienbloecke(): array {
	return array( 'core/image', 'core/gallery', 'core/media-text', 'core/cover', 'core/file', 'core/video', 'core/audio', 'core/embed', 'core/html', 'core/shortcode', 'core/block' );
}

/** Alles, was ein Text einbindet: Medienblöcke mit ihrer Nummer oder Adresse und die Quellen im HTML. @return string[] */
function ekg_claude_eingebunden( array $bloecke ): array {
	$liste = array();
	foreach ( $bloecke as $b ) {
		if ( in_array( $b['blockName'], ekg_claude_medienbloecke(), true ) ) {
			$a       = $b['attrs'];
			$liste[] = $b['blockName'] . ' ' . ( $a['id'] ?? $a['mediaId'] ?? $a['ref'] ?? $a['url'] ?? $a['href'] ?? ( in_array( $b['blockName'], array( 'core/html', 'core/shortcode' ), true ) ? md5( $b['innerHTML'] ) : '' ) );
		}
		preg_match_all( '~<(?:img|video|audio|source|iframe|embed|object|track)\b[^>]*~i', $b['innerHTML'], $t );
		foreach ( $t[0] as $marke ) {
			$liste[] = preg_match( '~\s(?:src|data)\s*=\s*(["\'])(.*?)\1~i', $marke, $q ) ? 'Quelle ' . $q[2] : 'Quelle unbekannt';
		}
		$liste = array_merge( $liste, ekg_claude_eingebunden( $b['innerBlocks'] ) );
	}
	return $liste;
}

/** @return string[] Namen aller Blöcke, auch der inneren */
function ekg_claude_blocknamen( array $bloecke ): array {
	$namen = array();
	foreach ( $bloecke as $b ) {
		$namen = array_merge( $namen, array( (string) $b['blockName'] ), ekg_claude_blocknamen( $b['innerBlocks'] ) );
	}
	return array_values( array_unique( array_filter( $namen ) ) );
}

/** Absatz, Überschrift, Liste oder Zitat ohne eigene Gestaltung: Den Aufbau schreibt das Plugin selbst neu, damit er sicher stimmt. */
function ekg_claude_ist_schlicht( array $b ): bool {
	return in_array( $b['blockName'], array( 'core/paragraph', 'core/heading', 'core/list', 'core/list-item', 'core/quote' ), true )
		&& ! array_diff( array_keys( $b['attrs'] ), array( 'level', 'ordered' ) )
		&& ! array_filter( $b['innerBlocks'], static fn( $i ): bool => ! ekg_claude_ist_schlicht( $i ) );
}

/**
 * Prüft einen neuen Text und liefert ihn als Blöcke.
 *
 * @param string $alt Bisheriger Text, leer bei neuen Inhalten.
 * @throws EKG_Claude_Fehler Mit einer Erklärung, was zu ändern ist.
 */
function ekg_claude_bloecke( string $neu, string $alt, string $typ ): string {
	if ( $neu === $alt ) {
		return $alt;
	}
	$bisher       = parse_blocks( $alt );
	$unveraendert = array_flip( array_map( static fn( $b ): string => trim( serialize_block( $b ) ), $bisher ) );
	$bloecke      = parse_blocks( trim( $neu ) );

	$fremd = array_diff( ekg_claude_blocknamen( $bloecke ), ekg_bloecke_erlaubt( $typ, false ), ekg_claude_blocknamen( $bisher ) );
	if ( $fremd ) {
		throw new EKG_Claude_Fehler( 'Diese Blöcke gibt es hier nicht: ' . implode( ', ', $fremd ) . '. Bitte einfaches HTML verwenden (p, h2 bis h4, ul, ol, blockquote, table, hr).' );
	}
	if ( array_diff( ekg_claude_eingebunden( $bloecke ), ekg_claude_eingebunden( $bisher ) ) ) {
		throw new EKG_Claude_Fehler( 'Neue Bilder, Dateien, Videos und eingebettete Inhalte lassen sich so nicht einfügen. Bitte den Text ohne sie einreichen und der Person sagen, dass sie im Editor ergänzt werden. Vorhandene Bildblöcke unverändert übernehmen.' );
	}

	$teile = array();
	foreach ( $bloecke as $b ) {
		$roh = trim( serialize_block( $b ) );
		if ( '' === $roh ) {
			continue;
		}
		if ( isset( $unveraendert[ $roh ] ) ) {
			$teile[] = $roh;
			continue;
		}
		if ( null === $b['blockName'] || ekg_claude_ist_schlicht( $b ) ) {
			$teile[] = ekg_claude_html_zu_bloecken( (string) preg_replace( '~<!--.*?-->~s', '', $roh ) );
			continue;
		}
		$sauber = trim( wp_kses_post( serialize_block( filter_block_kses( $b, 'post' ) ) ) );
		if ( ekg_claude_marken( $sauber ) !== ekg_claude_marken( $roh ) ) {
			throw new EKG_Claude_Fehler( 'Im Block ' . $b['blockName'] . ' steht HTML, das nicht erlaubt ist. Bitte nur einfache Textauszeichnung verwenden.' );
		}
		$teile[] = $sauber;
	}
	return implode( "\n\n", $teile );
}

/** @return string[] alle HTML-Marken der Reihe nach */
function ekg_claude_marken( string $html ): array {
	preg_match_all( '~<(/?[a-z][a-z0-9]*)~i', $html, $t );
	return array_map( 'strtolower', $t[1] );
}

/** Einfaches HTML als Blöcke. */
function ekg_claude_html_zu_bloecken( string $html ): string {
	$dok    = new DOMDocument();
	$vorher = libxml_use_internal_errors( true );
	$dok->loadHTML( '<?xml encoding="UTF-8"><html><body>' . $html . '</body></html>', LIBXML_NONET );
	libxml_clear_errors();
	libxml_use_internal_errors( $vorher );
	$dok->encoding = 'UTF-8';
	$rumpf = $dok->getElementsByTagName( 'body' )->item( 0 );
	return $rumpf ? implode( "\n\n", ekg_claude_knoten_zu_bloecken( $rumpf ) ) : '';
}

/** Inhalt eines Absatzes, einer Zelle oder Überschrift: nur Auszeichnung im Text. */
function ekg_claude_im_text( iterable $knoten ): string {
	$html = '';
	foreach ( $knoten as $k ) {
		$html .= $k->ownerDocument->saveHTML( $k );
	}
	$erlaubt = array( 'a' => array( 'href' => true ), 'strong' => array(), 'b' => array(), 'em' => array(), 'i' => array(), 'br' => array(), 'sub' => array(), 'sup' => array(), 's' => array(), 'code' => array(), 'mark' => array(), 'abbr' => array( 'title' => true ), 'span' => array( 'lang' => true ) );
	$fremd   = array_diff( array_map( static fn( $m ) => ltrim( $m, '/' ), ekg_claude_marken( $html ) ), array_keys( $erlaubt ) );
	if ( $fremd ) {
		throw new EKG_Claude_Fehler( 'Im Text ist <' . reset( $fremd ) . '> nicht möglich. Erlaubt sind a, strong, em, br, sub, sup und s.' );
	}
	return trim( wp_kses( $html, $erlaubt ) );
}

/** @return string[] */
function ekg_claude_knoten_zu_bloecken( DOMNode $eltern ): array {
	$bloecke = array();
	$lose    = array();
	$absatz  = static function () use ( &$bloecke, &$lose ): void {
		$text = ekg_claude_im_text( $lose );
		$lose = array();
		if ( '' !== $text ) {
			$bloecke[] = "<!-- wp:paragraph -->\n<p>$text</p>\n<!-- /wp:paragraph -->";
		}
	};
	foreach ( $eltern->childNodes as $k ) {
		if ( XML_COMMENT_NODE === $k->nodeType ) {
			continue;
		}
		$name = $k instanceof DOMElement ? strtolower( $k->tagName ) : '';
		if ( '' === $name || in_array( $name, array( 'a', 'strong', 'b', 'em', 'i', 'br', 'sub', 'sup', 's', 'code', 'mark', 'abbr', 'span' ), true ) ) {
			$lose[] = $k;
			continue;
		}
		$absatz();
		if ( 'p' === $name ) {
			$lose = iterator_to_array( $k->childNodes );
			$absatz();
		} elseif ( preg_match( '/^h([1-6])$/', $name, $t ) ) {
			$stufe     = min( 4, max( 2, (int) $t[1] ) );   // Die erste Stufe ist der Titel der Seite.
			$bloecke[] = '<!-- wp:heading' . ( 2 === $stufe ? '' : ' {"level":' . $stufe . '}' ) . " -->\n<h$stufe class=\"wp-block-heading\">" . ekg_claude_im_text( $k->childNodes ) . "</h$stufe>\n<!-- /wp:heading -->";
		} elseif ( 'ul' === $name || 'ol' === $name ) {
			$bloecke[] = ekg_claude_liste( $k );
		} elseif ( 'blockquote' === $name ) {
			$bloecke[] = "<!-- wp:quote -->\n<blockquote class=\"wp-block-quote\">" . implode( "\n\n", ekg_claude_knoten_zu_bloecken( $k ) ) . "</blockquote>\n<!-- /wp:quote -->";
		} elseif ( 'table' === $name ) {
			$bloecke[] = ekg_claude_tabelle( $k );
		} elseif ( 'hr' === $name ) {
			$bloecke[] = "<!-- wp:separator -->\n<hr class=\"wp-block-separator has-alpha-channel-opacity\"/>\n<!-- /wp:separator -->";
		} else {
			throw new EKG_Claude_Fehler( "<$name> ist im Text nicht möglich. Erlaubt sind p, h2 bis h4, ul, ol, blockquote, table und hr. Vorhandene Blöcke mit ihren Kommentaren unverändert übernehmen oder nur einzelne Stellen über „ersetzungen“ ändern." );
		}
	}
	$absatz();
	return $bloecke;
}

function ekg_claude_liste( DOMElement $liste ): string {
	$ol     = 'ol' === strtolower( $liste->tagName );
	$punkte = array();
	foreach ( $liste->childNodes as $li ) {
		if ( ! $li instanceof DOMElement ) {
			continue;
		}
		if ( 'li' !== strtolower( $li->tagName ) ) {
			throw new EKG_Claude_Fehler( 'In einer Liste sind nur <li> möglich.' );
		}
		$text  = array();
		$unter = '';
		foreach ( $li->childNodes as $k ) {
			$name = $k instanceof DOMElement ? strtolower( $k->tagName ) : '';
			if ( 'ul' === $name || 'ol' === $name ) {
				$unter .= ekg_claude_liste( $k );
			} elseif ( 'p' === $name ) {
				array_push( $text, ...iterator_to_array( $k->childNodes ) );
			} else {
				$text[] = $k;
			}
		}
		$punkte[] = "<!-- wp:list-item -->\n<li>" . ekg_claude_im_text( $text ) . $unter . "</li>\n<!-- /wp:list-item -->";
	}
	$marke = $ol ? 'ol' : 'ul';
	return '<!-- wp:list' . ( $ol ? ' {"ordered":true}' : '' ) . " -->\n<$marke class=\"wp-block-list\">" . implode( "\n\n", $punkte ) . "</$marke>\n<!-- /wp:list -->";
}

function ekg_claude_tabelle( DOMElement $tabelle ): string {
	$teile = array( 'thead' => '', 'tbody' => '', 'tfoot' => '' );
	foreach ( iterator_to_array( $tabelle->getElementsByTagName( 'tr' ) ) as $tr ) {
		$zellen = '';
		$nur_th = true;
		foreach ( $tr->childNodes as $z ) {
			$name = $z instanceof DOMElement ? strtolower( $z->tagName ) : '';
			if ( 'td' === $name || 'th' === $name ) {
				$nur_th  = $nur_th && 'th' === $name;
				$zellen .= "<$name>" . ekg_claude_im_text( $z->childNodes ) . "</$name>";
			}
		}
		$teil = strtolower( $tr->parentNode->nodeName );
		$teil = isset( $teile[ $teil ] ) && 'tbody' !== $teil ? $teil : ( $nur_th && '' === $teile['thead'] && '' === $teile['tbody'] ? 'thead' : 'tbody' );
		$teile[ $teil ] .= "<tr>$zellen</tr>";
	}
	$html = '';
	foreach ( $teile as $name => $zeilen ) {
		$html .= '' === $zeilen ? '' : "<$name>$zeilen</$name>";
	}
	return "<!-- wp:table {\"hasFixedLayout\":false} -->\n<figure class=\"wp-block-table\"><table>$html</table></figure>\n<!-- /wp:table -->";
}
