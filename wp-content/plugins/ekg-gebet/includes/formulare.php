<?php
/** Die beiden Formulare der Seite: Anliegen schicken und bei neuen Anliegen informiert werden. Beide gehen auch ohne JavaScript. */
defined( 'ABSPATH' ) || exit;

const EKG_GE_PRO_STUNDE = 5;   // Anliegen und Anmeldungen je Internetanschluss

/** Nimmt Text aus einem Formular an, vereinheitlicht Zeilenenden. */
function ekg_ge_eingabe( array $p, string $feld ): string {
	return is_string( $p[ $feld ] ?? null ) ? trim( str_replace( "\r\n", "\n", sanitize_textarea_field( $p[ $feld ] ) ) ) : '';
}

/** Prüfungen gegen Programme. @return string Fehlertext, leer wenn alles stimmt */
function ekg_ge_schutz( array $p, string $formular ): string {
	$alter = ekg_kontakt_alter( is_string( $p['ekg_siegel'] ?? null ) ? $p['ekg_siegel'] : '', 'gebet-' . $formular );
	if ( null === $alter || $alter > DAY_IN_SECONDS || $alter < 3 ) {
		return 'Das Formular war abgelaufen oder ging zu schnell hinaus. Bitte senden Sie es noch einmal ab.';
	}
	return ekg_kontakt_grenze_erreicht( 'gebet-' . $formular, EKG_GE_PRO_STUNDE ) ? 'Von Ihrem Anschluss kam gerade mehrmals dieses Formular. Bitte versuchen Sie es in einer Stunde wieder.' : '';
}

add_action( 'template_redirect', static function (): void {
	$was = $_POST['ekg_gebet_formular'] ?? '';
	if ( 'POST' !== ( $_SERVER['REQUEST_METHOD'] ?? '' ) || ! in_array( $was, array( 'schicken', 'informieren' ), true ) || ! ekg_ge_ist_seite() || ! ekg_ge_offen() || post_password_required( get_queried_object() ) ) {
		return;
	}
	$p = wp_unslash( $_POST );
	if ( ! empty( $p['ekg_webseite'] ) ) {   // Verstecktes Feld ausgefüllt: ein Programm.
		wp_safe_redirect( ekg_ge_seite(), 303 );
		exit;
	}
	'schicken' === $was ? ekg_ge_schicken_annehmen( $p ) : ekg_ge_informieren_annehmen( $p );
}, 5 );

function ekg_ge_schicken_annehmen( array $p ): void {
	$w      = array( 'art' => 'pfarrer' === ( $p['art'] ?? '' ) ? 'pfarrer' : ( 'gemeinde' === ( $p['art'] ?? '' ) ? 'gemeinde' : '' ), 'text' => ekg_ge_eingabe( $p, 'text' ), 'name' => mb_substr( sanitize_text_field( ekg_ge_eingabe( $p, 'absender' ) ), 0, 120 ), 'kontakt' => mb_substr( sanitize_text_field( ekg_ge_eingabe( $p, 'kontakt' ) ), 0, 200 ), 'ja' => ! empty( $p['ja'] ) );
	$fehler = array();
	$laenge = 'pfarrer' === $w['art'] ? EKG_GE_LAENGE_PRIVAT : EKG_GE_LAENGE;
	if ( '' === $w['art'] || ! ekg_ge_zustaendige( $w['art'] ) ) {
		$fehler['art'] = 'Bitte wählen Sie aus, wer Ihr Anliegen lesen darf.';
	}
	if ( mb_strlen( $w['text'] ) < 3 ) {
		$fehler['text'] = 'Bitte schreiben Sie Ihr Anliegen in das Feld.';
	} elseif ( mb_strlen( $w['text'] ) > $laenge ) {
		$fehler['text'] = 'Ihr Text ist zu lang. Bitte kürzen Sie ihn auf ' . number_format_i18n( $laenge ) . ' Zeichen, zurzeit sind es ' . number_format_i18n( mb_strlen( $w['text'] ) ) . '.';
	}
	if ( ! $w['ja'] ) {
		$fehler['ja'] = 'Bitte bestätigen Sie, dass Sie einverstanden sind.';
	}
	if ( ! $fehler ) {
		$schutz = ekg_ge_schutz( $p, 'schicken' );
		$token  = $schutz ? '' : ekg_ge_anlegen( $w['art'], $w['text'], $w['name'], $w['kontakt'] );
		if ( $token ) {
			wp_safe_redirect( add_query_arg( 'neu', 1, ekg_ge_link( 'anliegen', $token ) ), 303 );
			exit;
		}
		$fehler['allgemein'] = $schutz ?: 'Ihr Anliegen ließ sich nicht speichern. Bitte versuchen Sie es später noch einmal.';
	}
	$GLOBALS['ekg_ge_stand'] = array( 'werte' => $w, 'fehler' => $fehler );
}

function ekg_ge_informieren_annehmen( array $p ): void {
	$mail   = sanitize_email( ekg_ge_eingabe( $p, 'mail' ) );
	$takt   = is_string( $p['takt'] ?? null ) && isset( EKG_GE_TAKTE[ $p['takt'] ] ) ? $p['takt'] : 'taeglich';
	$fehler = array();
	if ( ! is_email( $mail ) || strlen( $mail ) > 200 ) {
		$fehler['mail'] = 'Bitte geben Sie eine gültige E-Mail-Adresse an.';
	}
	if ( empty( $p['ja'] ) ) {
		$fehler['ja'] = 'Bitte bestätigen Sie, dass Sie einverstanden sind.';
	}
	if ( ! $fehler ) {
		$schutz = ekg_ge_schutz( $p, 'informieren' );
		if ( ! $schutz && ekg_ge_mail_anmelden( $mail, $takt ) ) {
			wp_safe_redirect( add_query_arg( 'geschickt', 1, ekg_ge_seite( 'informieren' ) ), 303 );
			exit;
		}
		$fehler['allgemein'] = $schutz ?: 'Die Mail an Sie ließ sich nicht verschicken. Bitte versuchen Sie es später noch einmal.';
	}
	$GLOBALS['ekg_ge_stand'] = array( 'werte' => array( 'mail' => mb_substr( sanitize_text_field( ekg_ge_eingabe( $p, 'mail' ) ), 0, 200 ), 'takt' => $takt, 'ja' => ! empty( $p['ja'] ) ), 'fehler' => $fehler );
}

/* ---------- Bausteine der Formulare ---------- */

function ekg_ge_fehlerliste( array $fehler ): string {
	if ( ! $fehler ) {
		return '';
	}
	$liste = '';
	foreach ( array_diff_key( $fehler, array( 'allgemein' => 1 ) ) as $feld => $t ) {
		$liste .= '<li><a href="#gebet-' . $feld . '">' . esc_html( $t ) . '</a></li>';
	}
	return '<div class="hinweis schlecht" role="alert"><strong>' . esc_html( $fehler['allgemein'] ?? 'Bitte prüfen Sie diese Angaben:' ) . '</strong>' . ( $liste ? '<ul>' . $liste . '</ul>' : '' ) . '</div>';
}

function ekg_ge_fehlertext( array $fehler, string $feld ): string {
	return isset( $fehler[ $feld ] ) ? '<p class="fehler" id="gebet-' . $feld . '-fehler">' . esc_html( $fehler[ $feld ] ) . '</p>' : '';
}

/** id, name und die Verbindung zu Hinweis und Fehlertext. Ein Feld „name“ hielte WordPress für die Adresse eines Beitrags und zeigte „Seite nicht gefunden“, deshalb „absender“. */
function ekg_ge_attr( array $fehler, string $feld, string $hinweis = '' ): string {
	$dazu = trim( ( $hinweis ? 'gebet-' . $feld . '-hinweis ' : '' ) . ( isset( $fehler[ $feld ] ) ? 'gebet-' . $feld . '-fehler' : '' ) );
	return ' id="gebet-' . $feld . '" name="' . ( 'name' === $feld ? 'absender' : $feld ) . '"' . ( isset( $fehler[ $feld ] ) ? ' aria-invalid="true"' : '' ) . ( $dazu ? ' aria-describedby="' . $dazu . '"' : '' );
}

function ekg_ge_wahl( string $name, string $wert, bool $an, string $titel, string $text = '' ): string {
	return '<label class="wahl"><input type="radio" name="' . $name . '" value="' . $wert . '"' . checked( $an, true, false ) . '><span><strong>' . esc_html( $titel ) . '</strong>' . ( $text ? '<span>' . esc_html( $text ) . '</span>' : '' ) . '</span></label>';
}

function ekg_ge_haken( array $fehler, bool $an, string $html ): string {
	return '<div class="feld"><label class="haken"><input type="checkbox" value="1" required' . ekg_ge_attr( $fehler, 'ja' ) . checked( $an, true, false ) . '><span>' . $html . '</span></label>' . ekg_ge_fehlertext( $fehler, 'ja' ) . '</div>';
}

function ekg_ge_form_anfang( string $was, string $attribute = '' ): string {
	return '<form method="post" action="' . esc_url( ekg_ge_seite( $was ) ) . '" class="kontaktformular" novalidate' . $attribute . '><input type="hidden" name="ekg_gebet_formular" value="' . $was . '"><input type="hidden" name="ekg_siegel" value="' . esc_attr( ekg_kontakt_siegel( time(), 'gebet-' . $was ) ) . '">'
		. '<div class="ekg-leer" aria-hidden="true"><label>Bitte leer lassen <input type="text" name="ekg_webseite" tabindex="-1" autocomplete="off"></label></div>';
}

/** Was nur für eine der beiden Möglichkeiten gilt, steht immer im Dokument. gebet.css blendet das andere aus, deshalb geht es ohne JavaScript. */
function ekg_ge_formular_anliegen(): string {
	$s      = $GLOBALS['ekg_ge_stand'] ?? array( 'werte' => array(), 'fehler' => array() );
	$w      = $s['werte'] + array( 'art' => 'gemeinde', 'text' => '', 'name' => '', 'kontakt' => '', 'ja' => false );
	$f      = $s['fehler'];
	$privat = (bool) ekg_ge_zustaendige( 'pfarrer' );
	$wer    = ekg_ge_wer();
	$gross  = ekg_ge_wer( true );
	$je     = static fn( string $gemeinde, string $pfarrer ): string => '<span class="nur-gemeinde">' . $gemeinde . '</span>' . ( $privat ? '<span class="nur-pfarrer">' . $pfarrer . '</span>' : '' );
	$link   = ' Den <a href="' . esc_url( ekg_ge_datenschutz() ) . '">Hinweis zum Datenschutz</a> habe ich gelesen.';

	$html = '<div class="ekg-gebet gebet-wahl zweispaltig"><div class="text"><div class="kasten">' . ekg_ge_form_anfang( 'schicken', ' data-anliegen data-gemeinde="' . EKG_GE_LAENGE . '" data-pfarrer="' . EKG_GE_LAENGE_PRIVAT . '"' ) . ekg_ge_fehlerliste( $f )
		. '<fieldset class="feld auswahl" id="gebet-art" tabindex="-1"><legend>Wer darf Ihr Anliegen lesen?</legend>'
		. ekg_ge_wahl( 'art', 'gemeinde', 'pfarrer' !== $w['art'] || ! $privat, 'Die Gemeinde darf mitbeten', 'Es erscheint ohne Ihren Namen auf der Website. Vorher liest es eine Person, die wir damit beauftragt haben.' )
		. ( $privat ? ekg_ge_wahl( 'art', 'pfarrer', 'pfarrer' === $w['art'], 'Nur ' . $wer, 'Es wird nicht veröffentlicht.' ) : '' ) . ekg_ge_fehlertext( $f, 'art' ) . '</fieldset>'
		. '<div class="feld"><label for="gebet-text">Ihr Anliegen</label><textarea rows="6" required' . ekg_ge_attr( $f, 'text', 'ja' ) . '>' . ekg_ge_harmlos( esc_textarea( $w['text'] ) ) . '</textarea>' . ekg_ge_fehlertext( $f, 'text' )
		. '<p class="klein" id="gebet-text-hinweis">' . $je( 'Höchstens ' . EKG_GE_LAENGE . ' Zeichen. Bitte nennen Sie keine Namen und keine Einzelheiten, an denen man jemanden erkennt, auch nicht bei anderen Menschen.', 'Schreiben Sie so viel oder so wenig, wie Sie möchten.' ) . '</p></div>'
		. '<div class="feld"><label for="gebet-name">Ihr Name (freiwillig)</label><input type="text" autocomplete="name" maxlength="120"' . ekg_ge_attr( $f, 'name', 'ja' ) . ' value="' . ekg_ge_harmlos( esc_attr( $w['name'] ) ) . '"><p class="klein" id="gebet-name-hinweis">' . $je( 'Nur wer die Anliegen prüft, sieht ihn. Er wird nie veröffentlicht.', 'Nur ' . esc_html( $wer ) . ' sieht ihn.' ) . '</p></div>'
		. ( $privat ? '<div class="feld nur-pfarrer"><label for="gebet-kontakt">Telefon oder E-Mail (freiwillig)</label><input type="text" maxlength="200"' . ekg_ge_attr( $f, 'kontakt', 'ja' ) . ' value="' . ekg_ge_harmlos( esc_attr( $w['kontakt'] ) ) . '"><p class="klein" id="gebet-kontakt-hinweis">Nur wenn Sie sich eine Antwort wünschen.</p></div>' : '' )
		. ekg_ge_haken( $f, $w['ja'], $je( 'Ich bin einverstanden, dass mein Anliegen geprüft, ohne Namen veröffentlicht und nach ' . ekg_ge_wochen_text() . ' gelöscht wird. Ich kann es jederzeit selbst löschen.', 'Ich bin einverstanden, dass ' . esc_html( $wer ) . ' mein Anliegen liest und es ' . ekg_ge_wochen_text_akk() . ' gespeichert wird. Ich kann es jederzeit selbst löschen.' ) . $link )
		. '<div><button class="btn" type="submit">Anliegen abschicken</button></div></form></div></div>';

	return $html . '<aside class="seitenleiste"><section class="kasten"><h2>So geht es weiter</h2><ol class="ablauf nur-gemeinde"><li>Eine Person, die wir damit beauftragt haben, liest Ihr Anliegen ' . ekg_ge_tage_text() . ' und nimmt Namen heraus.</li><li>Es erscheint unter „Füreinander beten“.</li><li>Sie sehen, wie viele Menschen mitgebetet haben.</li><li>Nach ' . ekg_ge_wochen_text() . ' wird es gelöscht.</li></ol>'
		. ( $privat ? '<ol class="ablauf nur-pfarrer"><li>' . esc_html( $gross ) . ' liest Ihr Anliegen ' . ekg_ge_tage_text() . ' und betet dafür.</li><li>Wenn Sie es möchten, bekommen Sie eine Antwort.</li><li>Nach ' . ekg_ge_wochen_text() . ' wird es gelöscht.</li></ol>' : '' ) . '</section>' . ekg_ge_not() . '</aside></div>';
}

function ekg_ge_formular_abo(): string {
	$anfang = '<div class="ekg-gebet gebet-abo zweispaltig"><div class="text"><div class="kasten">';
	$mail   = '<div class="nur-mail mail"><p class="kopfz"><strong>' . ekg_ge_neu_text( 1 ) . '</strong><br>' . esc_html( ekg_profil( 'name' ) ) . '</p><p>Guten Tag,</p><p>jemand bittet um Ihr Gebet. Sie finden das Anliegen auf unserer Website.</p></div>';
	$push   = ekg_ge_push_da() ? '<div class="nur-push push"><strong>Füreinander beten</strong><span>' . ekg_ge_neu_text( 1 ) . '.</span></div>' : '';
	$rand   = '</div></div><aside class="seitenleiste"><section class="kasten"><h2>So sieht die Nachricht aus</h2>' . $mail . $push . '<p class="klein">Das Anliegen selbst steht nie in der Nachricht. So liest niemand auf dem Sperrbildschirm oder im Postfach mit.</p></section></aside></div>';
	$s      = $GLOBALS['ekg_ge_stand'] ?? null;
	if ( ! $s && isset( $_GET['geschickt'] ) ) {
		return $anfang . '<div role="status"><h2>Bitte sehen Sie in Ihr Postfach</h2><p>Wir haben Ihnen eine Mail geschickt. Erst wenn Sie den Link darin öffnen und bestätigen, sind Sie angemeldet. Nichts angekommen? Dann sehen Sie bitte auch im Spam-Ordner nach.</p></div><p class="knoepfe"><a class="btn" href="' . esc_url( ekg_ge_seite() ) . '">Zu den Anliegen</a></p>' . $rand;
	}
	$s   ??= array( 'werte' => array(), 'fehler' => array() );
	$w     = $s['werte'] + array( 'mail' => '', 'takt' => 'taeglich', 'ja' => false );
	$f     = $s['fehler'];
	$html  = $anfang . ekg_ge_push_huelle() . ekg_ge_form_anfang( 'informieren', ' data-abo' ) . ekg_ge_fehlerliste( $f );
	if ( $push ) {   // Nur sichtbar, wenn gebet.js läuft: Push geht nicht ohne JavaScript.
		$html .= '<fieldset class="feld auswahl" data-weg hidden><legend>Wie möchten Sie informiert werden?</legend>' . ekg_ge_wahl( 'weg', 'mail', true, 'Per E-Mail' ) . ekg_ge_wahl( 'weg', 'push', false, 'Per Push-Nachricht', 'Direkt auf dieses Gerät, ohne E-Mail-Adresse. Auf iPhone und iPad muss die Website dafür auf dem Home-Bildschirm liegen.' ) . '</fieldset>';
	}
	$html .= '<fieldset class="feld auswahl"><legend>Wie oft?</legend>';
	foreach ( EKG_GE_TAKTE as $k => $t ) {
		$html .= ekg_ge_wahl( 'takt', $k, $k === $w['takt'], $t[0] );
	}
	$html .= '</fieldset><div class="feld nur-mail"><label for="gebet-mail">Ihre E-Mail-Adresse</label><input type="email" autocomplete="email" maxlength="200" required' . ekg_ge_attr( $f, 'mail' ) . ' value="' . ekg_ge_harmlos( esc_attr( $w['mail'] ) ) . '">' . ekg_ge_fehlertext( $f, 'mail' ) . '</div>'
		. '<div class="nur-mail">' . ekg_ge_haken( $f, $w['ja'], 'Ja, ich möchte bei neuen Gebetsanliegen eine E-Mail bekommen. Meine Adresse wird nur dafür gespeichert. Ich kann mich jederzeit abmelden. Den <a href="' . esc_url( ekg_ge_datenschutz() ) . '">Hinweis zum Datenschutz</a> habe ich gelesen.' ) . '</div>';
	if ( $push ) {
		$html .= '<p class="klein nur-push">Mit dem Einschalten willigen Sie ein, dass wir die Adresse Ihres Browsers für Benachrichtigungen und Ihre Auswahl speichern. Zugestellt werden die Nachrichten verschlüsselt über den Dienst Ihres Browsers, zum Beispiel von Google, Apple, Mozilla oder Microsoft. Mehr dazu in der <a href="' . esc_url( ekg_ge_datenschutz() ) . '">Datenschutzerklärung</a>.</p><p class="nur-push" role="status" data-push-meldung></p>';
	}
	return $html . '<div class="knoepfe"><button class="btn" type="submit"><span class="nur-mail">Anmelden</span>' . ( $push ? '<span class="nur-push" data-push-knopf>Push einschalten</span>' : '' ) . '</button>' . ( $push ? ' <button class="btn zweit nur-push" type="button" data-push-aus hidden>Ausschalten</button>' : '' ) . '</div></form>' . $rand;
}
