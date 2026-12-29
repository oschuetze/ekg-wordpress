<?php
/**
 * Prüfen und Freigeben. Dasselbe Formular gibt es zweimal: über den Link in der Mail ohne Anmeldung und in der Verwaltung.
 * Der Link allein ändert nie etwas, erst das Absenden. Mailprogramme rufen Links nämlich zur Prüfung selbst auf.
 */
defined( 'ABSPATH' ) || exit;

/** Video zum Schlüssel aus dem Link, 0 bei falschem oder abgelaufenem Schlüssel. */
function ekg_predigt_video_zum_link( string $wert ): int {
	if ( ! preg_match( '/^(\d+)-([a-f0-9]{40})$/', $wert, $t ) || 'ekg_video' !== get_post_type( (int) $t[1] ) ) {
		return 0;
	}
	$p = ekg_predigt( (int) $t[1] );
	return $p['schluessel'] && $p['bis'] > time() && hash_equals( $p['schluessel'], hash( 'sha256', $t[2] ) ) ? (int) $t[1] : 0;
}

/** Eingaben säubern. @return array{0:array, 1:string} Angaben und Fehlermeldung */
function ekg_predigt_eingaben( array $e, array $p ): array {
	$erlaubt = array_merge( array_map( 'strval', array_keys( $p['bilder'] ) ), array( 'standard', 'ohne' ) );
	$wahl    = is_string( $e['wahl'] ?? null ) ? $e['wahl'] : '';
	$neu     = array(
		'zusammenfassung' => mb_substr( ekg_predigt_absatz( $e['zusammenfassung'] ?? '' ), 0, 3000 ),
		'punkte'          => ekg_predigt_punkte( (array) ( $e['punkte'] ?? array() ) ),
		'instagram'       => array_key_exists( 'instagram', $e ) ? mb_substr( ekg_predigt_absatz( $e['instagram'] ), 0, 1500 ) : $p['instagram'],
		'wahl'            => in_array( $wahl, $erlaubt, true ) ? $wahl : ( $p['karten'] && ! $p['social'] ? '' : 'ohne' ),
	);
	foreach ( array( 'bibelstelle' => 100, 'bibeltext' => 20000 ) as $feld => $laenge ) {
		if ( is_string( $e[ $feld ] ?? null ) ) {
			$neu[ $feld ] = mb_substr( 'bibeltext' === $feld ? ekg_predigt_absatz( $e[ $feld ] ) : sanitize_text_field( $e[ $feld ] ), 0, $laenge );
		}
	}
	if ( isset( $neu['bibeltext'] ) && function_exists( 'ekg_bibeltext_eigen' ) ) {   // unverändert vorausgefüllt: nichts speichern, dann erscheint 1912 von selbst
		$neu['bibeltext'] = ekg_bibeltext_eigen( $neu['bibeltext'], $neu['bibelstelle'] ?? '', is_string( $e['bibel_vor'] ?? null ) ? mb_substr( $e['bibel_vor'], 0, 100 ) : '' );
	}
	$fehler = '';
	if ( mb_strlen( $neu['zusammenfassung'] ) < 20 ) {
		$fehler = 'Bitte schreiben Sie eine Zusammenfassung.';
	} elseif ( ! $neu['wahl'] ) {
		$fehler = 'Bitte wählen Sie ein Bild oder „Keinen Beitrag für Social Media vorbereiten“.';
	}
	return array( $neu, $fehler );
}

/** Gottesdienst, bei dem Bibelstelle und Bibeltext stehen. 0 ohne bestätigte Zuordnung und bei Reihen, dort gälte der Text für alle Tage. */
function ekg_predigt_bibel_termin( int $video ): int {
	$termin = in_array( get_post_meta( $video, 'ekg_zuordnung', true ), array( 'auto', 'hand' ), true ) ? (int) get_post_meta( $video, 'ekg_termin', true ) : 0;
	return $termin && function_exists( 'ekg_bibeltext_html' ) && 'veranstaltung' === get_post_type( $termin ) && ! get_post_meta( $termin, 'ekg_serie', true ) ? $termin : 0;
}

/** Gibt frei: Die Zusammenfassung erscheint sofort, der Beitrag für Social Media wartet im Vorrat. */
function ekg_predigt_freigeben( int $video, array $neu, string $wer ): void {
	$termin = ekg_predigt_bibel_termin( $video );
	foreach ( array( 'bibelstelle', 'bibeltext' ) as $feld ) {
		if ( $termin && isset( $neu[ $feld ] ) && (string) get_post_meta( $termin, 'ekg_' . $feld, true ) !== $neu[ $feld ] ) {
			update_post_meta( $termin, 'ekg_' . $feld, wp_slash( $neu[ $feld ] ) );
		}
		unset( $neu[ $feld ] );   // gehört zum Gottesdienst, nicht zum Video
	}
	$p = ekg_predigt_setzen( $video, $neu + array( 'stand' => 'frei', 'frei_am' => time(), 'frei_von' => $wer, 'fehler' => '', 'halt' => false ) );
	wp_update_post( wp_slash( array( 'ID' => $video, 'post_excerpt' => $p['zusammenfassung'] ) ) );
	if ( ! $p['social'] ) {
		$social = ekg_predigt_social( $video, $p );
		// Die Bilder liegen jetzt in der Mediathek. Entwürfe werden nicht länger gebraucht.
		ekg_predigt_dateien_loeschen( $video );
		ekg_predigt_setzen( $video, array( 'social' => $social, 'bilder' => array(), 'karten' => array() ) );
	}
}

function ekg_predigt_ablehnen( int $video, string $wer ): void {
	ekg_predigt_setzen( $video, array( 'stand' => 'abgelehnt', 'frei_am' => time(), 'frei_von' => $wer ) );
	wp_update_post( array( 'ID' => $video, 'post_excerpt' => '' ) );
}

/** Feld für den Bibeltext. Vorausgefüllt mit der Lutherbibel 1912, daneben der Link zum Text von 2017. */
function ekg_predigt_bibelfeld( string $stelle, string $text ): string {
	if ( ! function_exists( 'ekg_bibeltext_eigen' ) ) {   // EKG Termine vor 0.17.0
		return '<p class="feld"><label for="p-bibel">Bibeltext aus der Lutherbibel 2017 (freiwillig)</label><span class="klein" id="p-bibel-h">Steht beim Gottesdienst zum Aufklappen, die Copyright-Angabe setzt die Website. Bleibt das Feld leer, erscheint der Text der Lutherbibel von 1912.</span><textarea id="p-bibel" name="bibeltext" rows="6" maxlength="20000" aria-describedby="p-bibel-h">' . esc_textarea( $text ) . '</textarea></p>';
	}
	wp_enqueue_script( 'ekg-predigt-bibel' );
	$eigen = ekg_bibeltext_eigen( $text, $stelle );
	$links = '';
	$ziele = ekg_bibel_2017_links( $stelle );
	foreach ( $ziele as $i => $ziel ) {
		$links .= ( $i ? ' · ' : '' ) . '<a href="' . esc_url( $ziel ) . '" target="_blank" rel="noopener noreferrer">Lutherbibel 2017 öffnen' . ( count( $ziele ) > 1 ? ' (' . ( $i + 1 ) . '. Stelle)' : '' ) . '</a>';
	}
	return '<p class="feld" id="p-bibelfeld" data-weg="' . esc_url( rest_url( 'ekg/v1/bibeltext' ) ) . '"><label for="p-bibel">Bibeltext</label><span class="klein" id="p-bibel-h">Steht beim Gottesdienst zum Aufklappen. Vorausgefüllt ist die Lutherbibel von 1912. Sie können den Text ganz durch den der Lutherbibel 2017 ersetzen, die Copyright-Angabe wechselt von selbst.</span><span class="klein" id="p-bibel-links">' . $links . '</span>'
		. '<textarea id="p-bibel" name="bibeltext" rows="8" maxlength="20000" aria-describedby="p-bibel-h">' . esc_textarea( $eigen ?: ekg_bibel_1912_text( $stelle ) ) . '</textarea><input type="hidden" id="p-bibel-vor" name="bibel_vor" value="' . esc_attr( $stelle ) . '"><span class="klein" id="p-bibel-quelle" aria-live="polite"></span></p>';
}

/** Felder des Formulars, ohne <form>. */
function ekg_predigt_felder( int $video, array $p, string $fehler = '' ): string {
	wp_enqueue_style( 'ekg-youtube' );
	$html = $fehler ? '<p class="fehler" role="alert"><strong>' . esc_html( $fehler ) . '</strong></p>' : '';
	$html .= '<p class="feld"><label for="p-text">Zusammenfassung</label><span class="klein" id="p-text-h">Erscheint nach der Freigabe beim Gottesdienst und beim Video. Automatische Untertitel enthalten Hörfehler, bitte achten Sie auf Namen und Bibelstellen.</span><textarea id="p-text" name="zusammenfassung" rows="9" maxlength="3000" required aria-describedby="p-text-h">' . esc_textarea( $p['zusammenfassung'] ) . '</textarea></p>';
	$termin = ekg_predigt_bibel_termin( $video );
	if ( $termin ) {
		$stelle = $p['bibelstelle'] ?? ( get_post_meta( $termin, 'ekg_bibelstelle', true ) ?: ekg_predigt_titel( ekg_video_titel( $video ) )['stelle'] );
		$html  .= '<p class="feld"><label for="p-stelle">Bibelstelle</label><input type="text" id="p-stelle" name="bibelstelle" maxlength="100" placeholder="1. Könige 8,22-28" value="' . esc_attr( $stelle ) . '"></p>';
		$html  .= ekg_predigt_bibelfeld( (string) $stelle, $p['bibeltext'] ?? (string) get_post_meta( $termin, 'ekg_bibeltext', true ) );
	}
	if ( $p['karten'] ) {
		$html .= '<fieldset><legend>Hauptpunkte</legend><p class="klein">Stehen im Bild für Social Media. Leere Zeilen fallen weg.</p>';
		for ( $i = 0; $i < max( 3, count( $p['punkte'] ) ); $i++ ) {
			$html .= '<p class="punkt"><label for="p-' . $i . '">' . ( $i + 1 ) . '.<span class="sr-only screen-reader-text"> Hauptpunkt</span></label><input type="text" id="p-' . $i . '" name="punkte[]" maxlength="80" value="' . esc_attr( $p['punkte'][ $i ] ?? '' ) . '"></p>';
		}
		$html .= '</fieldset><fieldset><legend>Bild für Social Media</legend><p class="klein">Ändern Sie oben die Punkte, setzt die Website die Schrift im Bild nach der Freigabe neu.</p><div class="wahl">';
		foreach ( $p['karten'] as $wahl => $datei ) {
			$name  = 'standard' === $wahl ? 'Standard-Hintergrund' : 'Bild ' . $wahl;
			$html .= '<label><input type="radio" name="wahl" value="' . esc_attr( (string) $wahl ) . '" required' . checked( (string) $wahl, $p['wahl'], false ) . '> ' . esc_html( $name ) . '<img src="' . esc_url( ekg_predigt_datei_url( $datei ) ) . '" alt="" width="1080" height="1350"></label>';
		}
		$html .= '</div><p><label><input type="radio" name="wahl" value="ohne"' . checked( 'ohne', $p['wahl'], false ) . '> Keinen Beitrag für Social Media vorbereiten</label></p></fieldset>';
		$html .= '<p class="feld"><label for="p-ig">Text für Social Media</label><textarea id="p-ig" name="instagram" rows="5" maxlength="1500">' . esc_textarea( $p['instagram'] ) . '</textarea></p><p class="klein">Der Beitrag wird nur vorbereitet. Das Team für Social Media prüft ihn und entscheidet, wann er erscheint.</p>';
	} else {
		foreach ( $p['punkte'] as $x ) {
			$html .= '<input type="hidden" name="punkte[]" value="' . esc_attr( $x ) . '">';
		}
	}
	return $html;
}

/** Seite zum Link. @return array{0:string, 1:string} Titel und HTML */
function ekg_predigt_pruefseite( string $wert, bool $senden ): array {
	$video = ekg_predigt_video_zum_link( $wert );
	if ( ! $video ) {
		return array( 'Dieser Link gilt nicht mehr', '<p>Der Link ist abgelaufen oder es gibt inzwischen eine neuere Mail. Bitte wenden Sie sich an das Gemeindebüro.</p>' );
	}
	$p     = ekg_predigt( $video );
	$titel = ekg_video_titel( $video );
	$kopf  = '<p><strong>' . esc_html( $titel ) . '</strong><br><a href="' . esc_url( ekg_video_adresse( $video ) ) . '" target="_blank" rel="noopener noreferrer">Video ansehen</a></p>';
	$fehler = '';
	if ( $senden && 'wartet' === $p['stand'] ) {
		$e = wp_unslash( $_POST );   // phpcs:ignore WordPress.Security.NonceVerification -- der geheime Schlüssel im Link ist der Nachweis
		$wer = 'Link in der Mail' . ( $p['empfaenger'] ? ' (' . $p['empfaenger'] . ')' : '' );
		if ( 'nein' === ( $e['antwort'] ?? '' ) ) {
			ekg_predigt_ablehnen( $video, $wer );
		} else {
			[ $neu, $fehler ] = ekg_predigt_eingaben( $e, $p );
			if ( $fehler ) {
				$p = $neu + $p;
			} else {
				ekg_predigt_freigeben( $video, $neu, $wer );
			}
		}
		$p = $fehler ? $p : ekg_predigt( $video );
	}
	if ( 'frei' === $p['stand'] ) {
		$ziel = ekg_video_adresse( $video );
		return array( 'Vielen Dank, das ist freigegeben', $kopf . '<p>Die Zusammenfassung ist jetzt online.' . ( $p['social'] ? ' Der Beitrag für Social Media ist vorbereitet, das Team prüft ihn vor dem Teilen.' : '' ) . '</p><p><a class="btn" href="' . esc_url( $ziel ) . '">Auf der Website ansehen</a></p><p>Möchten Sie später noch etwas ändern? Dann wenden Sie sich bitte an das Gemeindebüro.</p>' );
	}
	if ( 'abgelehnt' === $p['stand'] ) {
		return array( 'Es wird nichts veröffentlicht', $kopf . '<p>Zusammenfassung und Bilder erscheinen nicht. Haben Sie es sich anders überlegt, wenden Sie sich bitte an das Gemeindebüro.</p>' );
	}
	if ( 'wartet' !== $p['stand'] ) {
		return array( 'Gerade in Arbeit', $kopf . '<p>Die Texte werden neu erstellt. Sie bekommen danach eine neue Mail.</p>' );
	}
	return array( 'Predigt prüfen und freigeben', $kopf
		. '<p>KI hat diese Texte aus den Untertiteln des Videos erstellt. Bitte ändern Sie, was nicht passt. Veröffentlicht wird erst etwas, wenn Sie unten freigeben.</p>'
		. '<form class="ekg-predigt-formular" method="post" action="">' . ekg_predigt_felder( $video, $p, $fehler )
		. '<p class="knoepfe"><button class="btn" type="submit" name="antwort" value="ja">Freigeben und veröffentlichen</button> <button class="btn zweit" type="submit" name="antwort" value="nein" formnovalidate>Nicht veröffentlichen</button></p></form>' );
}

add_action( 'template_redirect', static function (): void {
	$wert = $_GET['predigt-pruefen'] ?? null;
	if ( ! is_string( $wert ) ) {
		return;
	}
	// Vor allem anderen: Der Link ist persönlich. Nicht zwischenspeichern, nicht an andere Seiten weitergeben, nicht in Suchmaschinen.
	nocache_headers();
	header( 'Referrer-Policy: no-referrer' );
	header( 'X-Robots-Tag: noindex' );
	header( 'X-Frame-Options: DENY' );
	[ $titel, $html ] = ekg_predigt_pruefseite( $wert, 'POST' === ( $_SERVER['REQUEST_METHOD'] ?? '' ) );
	remove_action( 'template_redirect', 'redirect_canonical' );
	$q = $GLOBALS['wp_query'];
	$q->is_home = $q->is_page = $q->is_singular = $q->is_front_page = false;
	$q->queried_object    = null;
	$q->queried_object_id = 0;
	add_filter( 'no_texturize_tags', static fn( array $t ): array => array_merge( $t, array( 'textarea' ) ) );   // Eingaben nicht verändern
	add_filter( 'ekg_titeldaten', static fn(): array => array( $titel, '', array( array( 'Start', home_url( '/' ) ) ) ) );
	add_filter( 'pre_get_document_title', static fn(): string => $titel . ' – ' . get_bloginfo( 'name' ) );
	add_filter( 'template_include', static function () use ( $html ): string {
		// Eckige Klammern und Block-Kommentare in den Texten sollen nichts auslösen.
		$html = str_replace( array( '[', ']' ), array( '&#91;', '&#93;' ), $html );
		$GLOBALS['_wp_current_template_content'] = '<!-- wp:template-part {"slug":"header","tagName":"header"} /--><!-- wp:html --><main class="wp-block-group wrap seite"><div class="wp-block-group text"><div class="kasten">' . $html . '</div></div></main><!-- /wp:html --><!-- wp:template-part {"slug":"footer","tagName":"footer"} /-->';
		return ABSPATH . WPINC . '/template-canvas.php';
	}, 99 );
}, 4 );
