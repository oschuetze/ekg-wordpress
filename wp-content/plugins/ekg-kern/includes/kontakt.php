<?php
/**
 * Kontaktformulare: eins für die Kirchengemeinde (Auswahl Gemeindebüro mit Kopie an das Pfarramt, nur Pfarramt oder Website-Team) und je eins pro weiterem Bereich.
 * Nachrichten gehen nur per Mail hinaus. WordPress speichert sie nicht.
 */
defined( 'ABSPATH' ) || exit;

const EKG_KONTAKT_MINDESTZEIT = 4;      // Sekunden, schneller füllt kein Mensch das Formular aus
const EKG_KONTAKT_PRO_STUNDE  = 5;

function ekg_kontakt_empfaenger(): array {
	$vorgabe     = array(
		'gemeindebuero' => array( 'name' => 'Gemeindebüro', 'mail' => '', 'kopie_an' => 'pfarrer', 'bereich' => EKG_HAUPTBEREICH, 'seite' => '/kontakt/' ),
		'pfarrer'       => array( 'name' => 'Pfarramt', 'mail' => '', 'kopie_an' => '', 'bereich' => EKG_HAUPTBEREICH, 'seite' => '/kontakt/' ),
		'homepage'      => array( 'name' => 'Website-Team', 'mail' => '', 'kopie_an' => '', 'bereich' => EKG_HAUPTBEREICH, 'seite' => '/kontakt/' ),
	);
	foreach ( ekg_weitere_bereiche() as $slug => $name ) {
		$vorgabe[ $slug ] = array( 'name' => $name, 'mail' => '', 'kopie_an' => '', 'bereich' => $slug, 'seite' => ekg_bereich_daten( $slug )['startseite'] . 'kontakt/' );
	}
	$gespeichert = (array) get_option( 'ekg_kontakt', array() );
	foreach ( $vorgabe as $slug => $e ) {
		$vorgabe[ $slug ]['mail'] = (string) ( $gespeichert[ $slug ]['mail'] ?? '' );
		$vorgabe[ $slug ]['name'] = ( $gespeichert[ $slug ]['name'] ?? '' ) ?: $e['name'];
		$vorgabe[ $slug ]['hinweis'] = (string) ( $gespeichert[ $slug ]['hinweis'] ?? '' );
	}
	return $vorgabe;
}

/** Mailadressen eines Empfängers. Rückmeldungen zur Website gehen ohne eigene Adresse an alle Administratoren. @return string[] */
function ekg_kontakt_adressen( string $slug ): array {
	$mail = ekg_kontakt_empfaenger()[ $slug ]['mail'] ?? '';
	if ( is_email( $mail ) ) {
		return array( $mail );
	}
	return 'homepage' === $slug ? array_values( array_unique( array_filter( get_users( array( 'role' => 'administrator', 'fields' => 'user_email' ) ), 'is_email' ) ) ) : array();
}

/** Formulare und ihre möglichen Empfänger. Bei mehreren wählt die Person im Formular aus. */
function ekg_kontakt_formulare(): array {
	$formulare = array( 'gemeinde' => array( 'gemeindebuero', 'pfarrer', 'homepage' ) );
	foreach ( array_keys( ekg_weitere_bereiche() ) as $slug ) {
		$formulare[ $slug ] = array( $slug );
	}
	return $formulare;
}

/** Sagt vor dem Absenden, wer die Nachricht bekommt. */
function ekg_kontakt_erlaeuterung( string $slug ): string {
	$alle = ekg_kontakt_empfaenger();
	if ( 'pfarrer' === $slug ) {
		return $alle['pfarrer']['hinweis'] ?: 'Ihre Nachricht geht nur an das Pfarramt.';
	}
	if ( 'gemeindebuero' === $slug ) {
		return is_email( $alle['pfarrer']['mail'] ) ? ( $alle['gemeindebuero']['hinweis'] ?: 'Ihre Nachricht geht an das Gemeindebüro, das Pfarramt erhält eine Kopie.' ) : 'Ihre Nachricht geht an das Gemeindebüro.';
	}
	if ( 'homepage' === $slug ) {
		return $alle['homepage']['hinweis'] ?: 'Für Fehler auf der Website, Rückmeldungen und Wünsche dazu. Ihre Nachricht geht nur an die Personen, die die Website betreuen.';
	}
	return '';
}

function ekg_kontakt_url( string $empfaenger, string $person = '' ): string {
	$alle = ekg_kontakt_empfaenger();
	$slug = isset( $alle[ $empfaenger ] ) ? $empfaenger : 'gemeindebuero';
	$url  = home_url( $alle[ $slug ]['seite'] );
	foreach ( ekg_kontakt_formulare() as $formular => $empfaenger_liste ) {
		if ( in_array( $slug, $empfaenger_liste, true ) ) {
			break;
		}
	}
	$url = count( $empfaenger_liste ) > 1 ? add_query_arg( 'an', $slug, $url ) : $url;
	return ( $person ? add_query_arg( 'fuer', rawurlencode( $person ), $url ) : $url ) . '#formular-' . $formular;
}

function ekg_kontakt_siegel( int $zeit, string $slug ): string {
	return $zeit . '.' . substr( hash_hmac( 'sha256', $zeit . '|' . $slug, wp_salt( 'nonce' ) ), 0, 32 );
}

/** Alter des Siegels in Sekunden, null bei Fälschung. */
function ekg_kontakt_alter( string $siegel, string $slug ): ?int {
	$zeit = (int) strtok( $siegel, '.' );
	return $zeit > 0 && hash_equals( ekg_kontakt_siegel( $zeit, $slug ), $siegel ) ? time() - $zeit : null;
}

/** Begrenzt Nachrichten pro Absender. Gespeichert wird nur ein Hashwert der IP-Adresse, höchstens eine Stunde. */
function ekg_kontakt_grenze_erreicht( string $art = 'kf', int $pro_stunde = EKG_KONTAKT_PRO_STUNDE ): bool {
	$schluessel = 'ekg_' . $art . '_' . substr( hash_hmac( 'sha256', (string) ( $_SERVER['REMOTE_ADDR'] ?? '' ), wp_salt( 'nonce' ) ), 0, 32 );
	$stand      = get_transient( $schluessel );
	$stand      = is_array( $stand ) ? $stand : array( 'n' => 0, 'bis' => time() + HOUR_IN_SECONDS );
	if ( $stand['n'] >= $pro_stunde ) {
		return true;
	}
	++$stand['n'];
	set_transient( $schluessel, $stand, max( 1, $stand['bis'] - time() ) );
	return false;
}

/** Nimmt ein abgeschicktes Formular an. Bei Fehlern bleiben die Eingaben erhalten. */
function ekg_kontakt_annehmen(): void {
	if ( 'POST' !== ( $_SERVER['REQUEST_METHOD'] ?? '' ) || empty( $_POST['ekg_kontakt'] ) ) {
		return;
	}
	$p    = wp_unslash( $_POST );
	$slug = is_string( $p['ekg_kontakt'] ) ? sanitize_key( $p['ekg_kontakt'] ) : '';
	$alle = ekg_kontakt_empfaenger();
	$wahl = ekg_kontakt_formulare()[ $slug ] ?? array();
	if ( ! $wahl ) {
		return;
	}
	// Bei mehreren Empfängern zählt nur eine ausdrückliche Auswahl, es wird nie einer geraten.
	$an_slug = is_string( $p['ekg_an'] ?? null ) ? sanitize_key( $p['ekg_an'] ) : '';
	$an_slug = 1 === count( $wahl ) ? $wahl[0] : ( in_array( $an_slug, $wahl, true ) ? $an_slug : '' );
	$bereich = $alle[ $wahl[0] ]['bereich'];
	$werte  = array(
		'an'        => $an_slug,
		'name'      => sanitize_text_field( $p['ekg_name'] ?? '' ),
		'mail'      => sanitize_email( $p['ekg_mail'] ?? '' ),
		'betreff'   => sanitize_text_field( $p['ekg_betreff'] ?? '' ),
		'nachricht' => sanitize_textarea_field( $p['ekg_nachricht'] ?? '' ),
	);
	$fehler = array();
	if ( '' === $an_slug ) {
		$fehler['an'] = 'Bitte wählen Sie aus, an wen Ihre Nachricht gehen soll.';
	}
	if ( '' === $werte['name'] ) {
		$fehler['name'] = 'Bitte geben Sie Ihren Namen an.';
	}
	if ( ! is_email( $werte['mail'] ) ) {
		$fehler['mail']  = 'Bitte geben Sie eine gültige E-Mail-Adresse an, damit wir antworten können.';
		$werte['mail'] = sanitize_text_field( $p['ekg_mail'] ?? '' );
	}
	if ( mb_strlen( $werte['nachricht'] ) < 5 ) {
		$fehler['nachricht'] = 'Bitte schreiben Sie uns Ihre Nachricht.';
	} elseif ( mb_strlen( $werte['nachricht'] ) > 10000 ) {
		$fehler['nachricht'] = 'Die Nachricht ist zu lang (höchstens 10.000 Zeichen).';
	}
	if ( empty( $p['ekg_einwilligung'] ) ) {
		$fehler['einwilligung'] = 'Bitte bestätigen Sie den Hinweis zum Datenschutz.';
	}
	$alter = ekg_kontakt_alter( (string) ( $p['ekg_siegel'] ?? '' ), $slug );
	$ziel  = add_query_arg( 'gesendet', $slug, remove_query_arg( array( 'gesendet', 'fuer', 'an' ) ) ) . '#formular-' . $slug;

	if ( ! empty( $p['ekg_webseite'] ) ) {
		// Verstecktes Feld ausgefüllt: ein Programm. Es bekommt dieselbe Antwort wie ein Mensch.
		wp_safe_redirect( $ziel );
		exit;
	}
	if ( ! $fehler && ( null === $alter || $alter > DAY_IN_SECONDS || $alter < EKG_KONTAKT_MINDESTZEIT ) ) {
		$fehler['allgemein'] = 'Das Formular war abgelaufen oder ging zu schnell hinaus. Bitte senden Sie es noch einmal ab.';
	}
	if ( ! $fehler && ekg_kontakt_grenze_erreicht() ) {
		$fehler['allgemein'] = 'Von Ihrem Anschluss kamen gerade mehrere Nachrichten. Bitte versuchen Sie es in einer Stunde wieder.' . ekg_kontakt_telefon( $bereich );
	}
	if ( ! $fehler ) {
		if ( ekg_kontakt_senden( $an_slug, $werte ) ) {
			wp_safe_redirect( $ziel );
			exit;
		}
		$fehler['allgemein'] = 'Ihre Nachricht konnte nicht gesendet werden.' . ekg_kontakt_telefon( $bereich );
	}
	$GLOBALS['ekg_kontakt_stand'] = array( 'slug' => $slug, 'werte' => $werte, 'fehler' => $fehler );
}
add_action( 'template_redirect', 'ekg_kontakt_annehmen', 5 );

function ekg_kontakt_telefon( string $bereich ): string {
	$telefon = ekg_bereich_daten( $bereich )['telefon'];
	return $telefon ? ' Sie erreichen uns auch telefonisch: ' . $telefon . '.' : '';
}

function ekg_kontakt_senden( string $slug, array $w ): bool {
	$alle = ekg_kontakt_empfaenger();
	$an   = $alle[ $slug ];
	$ziel = ekg_kontakt_adressen( $slug );
	if ( ! $ziel ) {
		return false;
	}
	$name = trim( preg_replace( '/[\r\n"<>,;:@\\\\]+/', ' ', $w['name'] ) );
	$kopf = array( 'Content-Type: text/html; charset=UTF-8', 'Reply-To: "' . $name . '" <' . $w['mail'] . '>' );
	if ( $an['kopie_an'] && is_email( $alle[ $an['kopie_an'] ]['mail'] ) ) {
		$kopf[] = 'Cc: ' . $alle[ $an['kopie_an'] ]['mail'];
	}
	$html = '<p>Über das Kontaktformular der Website ist eine Nachricht an <strong>' . esc_html( $an['name'] ) . '</strong> eingegangen.</p>'
		. '<p><strong>Von:</strong> ' . esc_html( $w['name'] ) . ' (' . esc_html( $w['mail'] ) . ')<br><strong>Betreff:</strong> ' . esc_html( $w['betreff'] ?: 'ohne Betreff' ) . '</p>'
		. '<p style="border-left:4px solid #ebbeac;padding-left:16px;">' . nl2br( esc_html( $w['nachricht'] ) ) . '</p>'
		. '<p style="font-size:14px;color:#4d4350;">Mit „Antworten“ schreiben Sie direkt an ' . esc_html( $w['name'] ) . '. Die Website hat die Nachricht nicht gespeichert.</p>';
	return (bool) wp_mail( $ziel, 'Kontaktformular: ' . ( $w['betreff'] ?: 'Nachricht von ' . $name ), $html, $kopf );
}

function ekg_kontakt_formular( string $slug ): string {
	$alle = ekg_kontakt_empfaenger();
	$wahl = ekg_kontakt_formulare()[ $slug ] ?? array();
	if ( ! $wahl ) {
		return ekg_leerhinweis( 'Dieses Formular gibt es nicht.' );
	}
	$mehrere = count( $wahl ) > 1;
	$anker  = 'formular-' . $slug;
	$stand  = $GLOBALS['ekg_kontakt_stand'] ?? array();
	$stand  = ( $stand['slug'] ?? '' ) === $slug ? $stand : array( 'werte' => array(), 'fehler' => array() );
	$an     = isset( $_GET['an'] ) && in_array( $_GET['an'], $wahl, true ) ? $_GET['an'] : '';
	$w      = $stand['werte'] + array( 'an' => $an, 'name' => '', 'mail' => '', 'betreff' => '', 'nachricht' => '' );
	$fehler = $stand['fehler'];
	$fuer   = isset( $_GET['fuer'] ) && is_string( $_GET['fuer'] ) ? mb_substr( sanitize_text_field( wp_unslash( $_GET['fuer'] ) ), 0, 80 ) : '';
	if ( '' === $w['betreff'] && $fuer && ! in_array( $w['an'], array( 'pfarrer', 'homepage' ), true ) ) {
		$w['betreff'] = 'Nachricht für ' . $fuer;
	}
	$kopf = '<h2 id="' . $anker . '">' . ( $mehrere ? 'Schreiben Sie uns' : 'Nachricht an: ' . esc_html( $alle[ $slug ]['name'] ) ) . '</h2>';
	if ( array_filter( $wahl, static fn( string $s ): bool => ! ekg_kontakt_adressen( $s ) ) ) {
		return $kopf . '<p><span class="platzhalter">Dieses Formular ist noch nicht eingerichtet, eine Empfängeradresse fehlt.</span></p>';
	}
	if ( ( $_GET['gesendet'] ?? '' ) === $slug && ! $fehler ) {
		return $kopf . '<p class="hinweis gut" role="status"><strong>Vielen Dank, Ihre Nachricht ist unterwegs.</strong></p>';
	}
	$feld = static function ( string $name, string $label, string $typ, string $extra = '' ) use ( $w, $fehler, $anker ): string {
		$id   = $anker . '-' . $name;
		$attr = 'id="' . $id . '" name="ekg_' . $name . '"' . $extra . ( isset( $fehler[ $name ] ) ? ' aria-invalid="true" aria-describedby="' . $id . '-fehler"' : '' );
		$html = 'textarea' === $typ ? '<textarea ' . $attr . ' rows="7">' . esc_textarea( $w[ $name ] ) . '</textarea>' : '<input type="' . $typ . '" ' . $attr . ' value="' . esc_attr( $w[ $name ] ) . '">';
		return '<div class="feld"><label for="' . $id . '">' . $label . '</label>' . $html . ( isset( $fehler[ $name ] ) ? '<p class="fehler" id="' . $id . '-fehler">' . esc_html( $fehler[ $name ] ) . '</p>' : '' ) . '</div>';
	};
	$html  = $kopf;
	if ( $fehler ) {
		$html .= '<div class="hinweis schlecht" role="alert"><strong>' . esc_html( $fehler['allgemein'] ?? 'Bitte prüfen Sie diese Angaben:' ) . '</strong>';
		$ziele = array( 'an' => 'an-' . $wahl[0] );
		$liste = '';
		foreach ( array_diff_key( $fehler, array( 'allgemein' => 1 ) ) as $name => $text ) {
			$liste .= '<li><a href="#' . $anker . '-' . ( $ziele[ $name ] ?? $name ) . '">' . esc_html( $text ) . '</a></li>';
		}
		$html .= ( $liste ? '<ul>' . $liste . '</ul>' : '' ) . '</div>';
	}
	$auswahl = '';
	if ( $mehrere ) {
		$fehler_id = $anker . '-an-fehler';
		$auswahl   = '<fieldset class="feld auswahl"' . ( isset( $fehler['an'] ) ? ' aria-describedby="' . $fehler_id . '"' : '' ) . '><legend>An wen soll Ihre Nachricht gehen?</legend>';
		foreach ( $wahl as $s ) {
			$id       = $anker . '-an-' . $s;
			$auswahl .= '<label class="wahl" for="' . $id . '"><input type="radio" id="' . $id . '" name="ekg_an" value="' . esc_attr( $s ) . '" required aria-describedby="' . $id . '-text"' . checked( $w['an'], $s, false ) . '>'
				. '<span><strong>' . esc_html( $alle[ $s ]['name'] ) . '</strong><span id="' . $id . '-text">' . esc_html( ekg_kontakt_erlaeuterung( $s ) ) . '</span></span></label>';
		}
		$auswahl .= ( isset( $fehler['an'] ) ? '<p class="fehler" id="' . $fehler_id . '">' . esc_html( $fehler['an'] ) . '</p>' : '' ) . '</fieldset>';
	}
	$html .= '<form method="post" action="' . esc_url( remove_query_arg( array( 'gesendet', 'fuer', 'an' ) ) ) . '#' . $anker . '" class="kontaktformular" novalidate>'
		. '<input type="hidden" name="ekg_kontakt" value="' . esc_attr( $slug ) . '"><input type="hidden" name="ekg_siegel" value="' . esc_attr( ekg_kontakt_siegel( time(), $slug ) ) . '">'
		. $auswahl
		. $feld( 'name', 'Ihr Name', 'text', ' required autocomplete="name"' )
		. $feld( 'mail', 'Ihre E-Mail-Adresse', 'email', ' required autocomplete="email"' )
		. $feld( 'betreff', 'Betreff (freiwillig)', 'text' )
		. $feld( 'nachricht', 'Ihre Nachricht', 'textarea', ' required maxlength="10000"' )
		. '<div class="ekg-leer" aria-hidden="true"><label>Bitte leer lassen <input type="text" name="ekg_webseite" tabindex="-1" autocomplete="off"></label></div>'
		. '<div class="feld"><label class="haken"><input type="checkbox" id="' . $anker . '-einwilligung" name="ekg_einwilligung" value="1" required' . ( isset( $fehler['einwilligung'] ) ? ' aria-invalid="true" aria-describedby="' . $anker . '-einwilligung-fehler"' : '' ) . '><span>Meine Angaben werden zur Beantwortung per E-Mail übermittelt und nicht auf der Website gespeichert. Den <a href="' . esc_url( home_url( '/datenschutz/' ) ) . '">Hinweis zum Datenschutz</a> habe ich gelesen.</span></label>'
		. ( isset( $fehler['einwilligung'] ) ? '<p class="fehler" id="' . $anker . '-einwilligung-fehler">' . esc_html( $fehler['einwilligung'] ) . '</p>' : '' ) . '</div>'
		. '<div><button class="btn" type="submit">Nachricht senden</button></div></form>';
	return $html;
}

add_action( 'init', static function (): void {
	ekg_block( 'kontaktformular', 'Kontaktformular', 'Formular an die Kirchengemeinde (Gemeindebüro, Pfarramt oder Website-Team) oder an einen weiteren Bereich, zum Beispiel eine Kita.', 'email',
		array( 'empfaenger' => array( 'type' => 'string', 'label' => 'Formular', 'enum' => array_keys( ekg_kontakt_formulare() ), 'default' => 'gemeinde' ) ),
		static fn( array $a ): string => '<div ' . get_block_wrapper_attributes( array( 'class' => 'kasten' ) ) . '>' . ekg_kontakt_formular( $a['empfaenger'] ) . '</div>'
	);
} );
