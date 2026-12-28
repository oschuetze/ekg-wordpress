<?php
/** Aus einer Ausgabe wird eine Mail: Blöcke bekommen ihre Gestaltung direkt am Element, denn Mailprogramme kennen das CSS der Website nicht. */
defined( 'ABSPATH' ) || exit;

function ekg_nl_link( string $was, string $token ): string {
	return add_query_arg( 'newsletter-' . $was, $token, home_url( '/' ) );
}

/** Blöcke mit Bildnachweis. In der Verwaltung ergänzt EKG Kern ihn nicht, verschickt wird aber auch von dort. */
function ekg_nl_bloecke_html( string $inhalt ): string {
	$nachweis = static function ( string $html, array $block ): string {
		$n = 'core/image' === $block['blockName'] && ! str_contains( $html, 'class="bildnachweis"' ) ? ekg_bildnachweis_html( (int) ( $block['attrs']['id'] ?? 0 ) ) : '';
		if ( ! $n ) {
			return $html;
		}
		$da  = strpos( $html, '</figcaption>' );
		$bei = false !== $da ? $da : strpos( $html, '</figure>' );
		return false === $bei ? $html : substr( $html, 0, $bei ) . ( false !== $da ? ' ' . $n : '<figcaption>' . $n . '</figcaption>' ) . substr( $html, $bei );
	};
	add_filter( 'render_block', $nachweis, 20, 2 );
	$html = do_blocks( $inhalt );
	remove_filter( 'render_block', $nachweis, 20 );
	return $html;
}

/** Der mittlere Teil der Mail. */
function ekg_nl_inhalt( string $inhalt ): string {
	$html = trim( ekg_nl_bloecke_html( $inhalt ) );
	if ( '' === $html ) {
		return '';
	}
	$stile = array(
		'p'          => 'margin:0 0 16px;',
		'h1'         => 'margin:28px 0 10px;font-size:26px;line-height:1.25;color:#591855;',
		'h2'         => 'margin:28px 0 10px;font-size:23px;line-height:1.3;color:#591855;',
		'h3'         => 'margin:22px 0 8px;font-size:19px;line-height:1.35;color:#591855;',
		'h4'         => 'margin:18px 0 6px;font-size:17px;line-height:1.4;color:#591855;',
		'ul'         => 'margin:0 0 16px;padding-left:24px;',
		'ol'         => 'margin:0 0 16px;padding-left:24px;',
		'li'         => 'margin:0 0 6px;',
		'blockquote' => 'margin:0 0 16px;padding:2px 0 2px 16px;border-left:4px solid #ebbeac;',
		'cite'       => 'font-size:15px;font-style:normal;color:#4d4350;',
		'figure'     => 'margin:0 0 18px;',
		'figcaption' => 'margin:6px 0 0;font-size:14px;line-height:1.5;color:#4d4350;',
		'img'        => 'display:block;border:0;max-width:100%;height:auto;',
		'hr'         => 'margin:24px 0;border:0;border-top:2px solid #ebbeac;',
		'a'          => 'color:#8d197c;',
	);
	$dom   = new DOMDocument();
	$dom->loadHTML( '<?xml encoding="utf-8"?><div>' . $html . '</div>', LIBXML_NOERROR | LIBXML_NOWARNING | LIBXML_HTML_NODEFDTD );
	$pfad = new DOMXPath( $dom );
	foreach ( iterator_to_array( $pfad->query( '//script|//style|//iframe|//form|//input|//button|//svg|//video|//audio|//object|//comment()' ) ) as $weg ) {
		$weg->parentNode?->removeChild( $weg );
	}
	foreach ( iterator_to_array( $pfad->query( '//body//*' ) ) as $e ) {
		$klasse = ' ' . $e->getAttribute( 'class' ) . ' ';
		$mitte  = str_contains( $klasse, ' has-text-align-center ' ) || str_contains( $klasse, ' aligncenter ' );
		$name   = strtolower( $e->nodeName );
		foreach ( iterator_to_array( $e->attributes ) as $a ) {
			if ( ! in_array( $a->nodeName, array( 'href', 'src', 'alt', 'width', 'start', 'reversed' ), true ) ) {
				$e->removeAttribute( $a->nodeName );
			}
		}
		foreach ( array( 'href', 'src' ) as $a ) {
			if ( str_starts_with( $e->getAttribute( $a ), '/' ) && ! str_starts_with( $e->getAttribute( $a ), '//' ) ) {
				$teile = wp_parse_url( home_url() );
				$e->setAttribute( $a, $teile['scheme'] . '://' . $teile['host'] . ( isset( $teile['port'] ) ? ':' . $teile['port'] : '' ) . $e->getAttribute( $a ) );
			}
		}
		if ( 'img' === $name ) {
			// Outlook beachtet nur die Breite am Bild selbst. 544 Pixel sind im Rahmen Platz.
			$breite = (int) $e->getAttribute( 'width' );
			if ( ! $breite && preg_match( '/ wp-image-(\d+) /', $klasse, $t ) ) {
				$breite = (int) ( wp_get_attachment_image_src( (int) $t[1], 'large' )[1] ?? 0 );
			}
			$e->removeAttribute( 'width' );
			if ( $breite > 1 ) {   // 1 heißt: Größe unbekannt
				$e->setAttribute( 'width', (string) min( 544, $breite ) );
			}
			if ( ! $e->hasAttribute( 'alt' ) ) {
				$e->setAttribute( 'alt', '' );
			}
		}
		$stil = $stile[ $name ] ?? '';
		if ( str_contains( $klasse, ' wp-block-button__link ' ) ) {
			$stil = 'display:inline-block;margin:4px 0 16px;padding:12px 22px;background:#8d197c;color:#ffffff;font-weight:600;text-decoration:none;';
		}
		$stil .= $mitte ? 'text-align:center;' : '';
		if ( $stil ) {
			$e->setAttribute( 'style', $stil );
		}
	}
	$aus = '';
	foreach ( $pfad->query( '//body/div' )->item( 0 )->childNodes as $k ) {
		$aus .= $dom->saveHTML( $k );
	}
	return trim( $aus );
}

/** Die ganze Mail im Rahmen der Website, unten der Abmeldelink. Ohne Token (Vorschau, Testmail) führt er zur Startseite. */
function ekg_nl_mail_html( string $koerper, string $betreff, string $liste, string $token = '' ): string {
	$l    = ekg_nl_listen()[ $liste ] ?? ekg_nl_vorgabe();
	$a    = static fn( string $url, string $text ): string => '<a href="' . esc_url( $url ) . '" style="color:#ffffff;">' . $text . '</a>';
	$fuss = $a( home_url( '/impressum/' ), 'Impressum' ) . '<br><br>Sie bekommen diese Mail, weil Sie den Newsletter „' . esc_html( $l['name'] ) . '“ abonniert haben.<br>' . $a( $token ? ekg_nl_link( 'abmelden', $token ) : home_url( '/' ), 'Newsletter abbestellen' );
	return ekg_mail_rahmen( $koerper, $betreff, $fuss );
}

/** Verschickt eine Mail mit dem Absender der Liste. Er gilt nur für diese eine Mail. */
function ekg_nl_senden( string $liste, string $an, string $betreff, string $text, array $kopf = array() ): bool {
	$l     = ekg_nl_listen()[ $liste ] ?? ekg_nl_vorgabe();
	$von   = static fn( string $v ): string => $l['absender_mail'] ?: $v;
	$name  = static fn( string $n ): string => $l['absender_name'] ?: $n;
	// In der Textfassung stehen die Adressen der Links, sonst fehlte dort auch die zum Abbestellen.
	$klartext = static function ( $post ): void {
		$html          = preg_replace( array( '~<(title|style)\b.*?</\1>~is', '~\s+~u' ), array( '', ' ' ), $post->Body );
		$html          = preg_replace_callback( '~<a\b[^>]*href="([^"]+)"[^>]*>(.*?)</a>~is', static function ( array $t ): string {
			$text = trim( wp_strip_all_tags( $t[2] ) );
			return $text === $t[1] || str_starts_with( $t[1], 'mailto:' ) ? $text : $text . ' (' . $t[1] . ')';
		}, $html );
		$html          = preg_replace( array( '~<img\b[^>]*alt="([^"]+)"[^>]*>~i', '~<li\b[^>]*>~i', '~<br\s*/?>~i', '~</li>~i', '~</(p|tr|h\d|ul|ol|figure|blockquote)>~i' ), array( "\$1\n", '- ', "\n", "\n", "\n\n" ), $html );
		$html          = html_entity_decode( wp_strip_all_tags( $html ), ENT_QUOTES | ENT_HTML5, 'UTF-8' );
		$post->AltBody = trim( preg_replace( array( '/[ \t]*\n[ \t]*/', '/\n{3,}/' ), array( "\n", "\n\n" ), $html ) );
	};
	add_filter( 'wp_mail_from', $von, 50 );
	add_filter( 'wp_mail_from_name', $name, 50 );
	add_action( 'phpmailer_init', $klartext, 20 );
	if ( $l['antwort'] ) {
		$kopf[] = 'Reply-To: ' . $l['antwort'];
	}
	$ok = wp_mail( $an, trim( preg_replace( '/\s+/', ' ', $betreff ) ), $text, $kopf );
	remove_filter( 'wp_mail_from', $von, 50 );
	remove_filter( 'wp_mail_from_name', $name, 50 );
	remove_action( 'phpmailer_init', $klartext, 20 );
	return (bool) $ok;
}

function ekg_nl_mail_bestaetigen( object $abo ): bool {
	$name = ekg_nl_listen()[ $abo->liste ]['name'] ?? 'Newsletter';
	return ekg_nl_senden( $abo->liste, $abo->d['mail'], 'Bitte bestätigen: ' . $name, "Guten Tag,\n\nfür diese Adresse wurde der Newsletter „{$name}“ bestellt. Bitte bestätigen Sie das über diesen Link, erst dann bekommen Sie ihn:\n\n" . ekg_nl_link( 'bestaetigen', $abo->d['token'] ) . "\n\nDer Link gilt " . EKG_NL_FRIST_TAGE . ' Tage. Waren Sie das nicht? Dann brauchen Sie nichts zu tun, Ihre Adresse wird von selbst gelöscht.' );
}

function ekg_nl_mail_schon_da( object $abo ): bool {
	$name = ekg_nl_listen()[ $abo->liste ]['name'] ?? 'Newsletter';
	return ekg_nl_senden( $abo->liste, $abo->d['mail'], 'Sie bekommen den Newsletter „' . $name . '“ schon', "Guten Tag,\n\ngerade wurde der Newsletter „{$name}“ für diese Adresse bestellt. Sie stehen schon auf der Liste und brauchen nichts weiter zu tun.\n\nMöchten Sie ihn abbestellen?\n" . ekg_nl_link( 'abmelden', $abo->d['token'] ) );
}
