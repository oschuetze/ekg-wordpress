<?php
/**
 * Seiten hinter geheimen Links: die Seite des Absenders und die Links aus den Mails.
 * Ein bloßer Aufruf ändert nie etwas, denn manche Mailprogramme rufen Links zur Prüfung von selbst auf. Erst der Knopf (POST) zählt.
 */
defined( 'ABSPATH' ) || exit;

const EKG_GE_LINKS = array( 'anliegen', 'bestaetigen', 'abmelden', 'mail' );

function ekg_ge_link( string $was, string $token ): string {
	return add_query_arg( 'gebet-' . $was, $token, home_url( '/' ) );
}

add_action( 'template_redirect', static function (): void {
	foreach ( EKG_GE_LINKS as $was ) {
		$token = $_GET[ 'gebet-' . $was ] ?? null;
		if ( ! is_string( $token ) ) {
			continue;
		}
		$post = 'POST' === ( $_SERVER['REQUEST_METHOD'] ?? '' );
		[ $titel, $intro, $html ] = match ( $was ) {
			'anliegen' => ekg_ge_absenderseite( $token, $post ? wp_unslash( $_POST ) : array() ),
			'mail'     => ekg_ge_mailseite( $token, $post ),
			default    => ekg_ge_aboseite( $was, $token, $post ),
		};
		// Der Link ist persönlich: nicht zwischenspeichern, nicht an andere Seiten weitergeben, nicht in Suchmaschinen.
		nocache_headers();
		header( 'Referrer-Policy: no-referrer' );
		header( 'X-Robots-Tag: noindex, nofollow, noarchive' );
		remove_action( 'template_redirect', 'redirect_canonical' );
		wp_enqueue_style( 'ekg-gebet' );
		wp_enqueue_script( 'ekg-gebet' );
		// Die Adresse ist die der Startseite, gezeigt wird aber eine eigene Seite im Rahmen der Website.
		$q = $GLOBALS['wp_query'];
		$q->is_home = $q->is_page = $q->is_singular = $q->is_front_page = false;
		$q->queried_object    = null;
		$q->queried_object_id = 0;
		add_filter( 'ekg_titeldaten', static fn(): array => array( $titel, $intro, ekg_ge_krumen() ) );
		add_filter( 'pre_get_document_title', static fn(): string => $titel . ' – ' . get_bloginfo( 'name' ) );
		add_filter( 'template_include', static function () use ( $html ): string {
			$GLOBALS['_wp_current_template_content'] = '<!-- wp:template-part {"slug":"header","tagName":"header"} /--><!-- wp:html --><main class="wp-block-group wrap seite"><div class="wp-block-group text">' . $html . '</div></main><!-- /wp:html --><!-- wp:template-part {"slug":"footer","tagName":"footer"} /-->';
			return ABSPATH . WPINC . '/template-canvas.php';
		}, 99 );
		return;
	}
}, 4 );

function ekg_ge_hinweis( string $art, string $html ): string {
	return '<p class="hinweis ' . $art . '" role="' . ( 'gut' === $art ? 'status' : 'alert' ) . '">' . $html . '</p>';
}

/** Ein Knopf, der an die aktuelle Adresse schickt. */
function ekg_ge_knopf( string $url, string $text, string $tun = '', string $klasse = 'btn' ): string {
	return '<form method="post" action="' . esc_url( $url ) . '"><p class="knoepfe"><button class="' . $klasse . '" type="submit"' . ( $tun ? ' name="tun" value="' . $tun . '"' : '' ) . '>' . $text . '</button></p></form>';
}

/* ---------- Links für Nachrichten bei neuen Anliegen ---------- */

function ekg_ge_aboseite( string $was, string $token, bool $post ): array {
	$rahmen = static fn( string $html ): string => '<div class="ekg-gebet"><div class="kasten">' . $html . '</div></div>';
	$abo    = ekg_ge_abo_nach_token( $token );
	$zurueck = '<p class="knoepfe"><a class="btn" href="' . esc_url( ekg_ge_seite() ) . '">Zu den Anliegen</a></p>';
	if ( 'abmelden' === $was ) {
		if ( ! $abo ) {
			return array( 'Abmelden', '', $rahmen( ekg_ge_hinweis( 'gut', 'Diese Adresse ist nicht mehr angemeldet. Sie bekommen keine weiteren Nachrichten.' ) ) );
		}
		if ( $post ) {
			ekg_ge_abo_loeschen( $abo->id );
			return array( 'Abgemeldet', '', $rahmen( ekg_ge_hinweis( 'gut', '<strong>Erledigt.</strong> Sie bekommen keine Nachrichten bei neuen Gebetsanliegen mehr, Ihre Adresse ist gelöscht.' ) ) );
		}
		return array( 'Abmelden', '', $rahmen( '<p>Möchten Sie bei neuen Gebetsanliegen keine Nachricht mehr bekommen? Ihre Adresse wird dann sofort gelöscht.</p>' . ekg_ge_knopf( ekg_ge_link( 'abmelden', $token ), 'Jetzt abmelden' ) ) );
	}
	if ( ! $abo || ( ! $abo->aktiv && (int) $abo->eingang < time() - EKG_GE_FRIST_TAGE * DAY_IN_SECONDS ) ) {
		return array( 'Anmeldung bestätigen', '', $rahmen( ekg_ge_hinweis( 'schlecht', 'Dieser Link gilt nicht mehr. Bitte melden Sie sich noch einmal an.' ) ) );
	}
	$takt  = is_string( $_GET['takt'] ?? null ) && isset( EKG_GE_TAKTE[ $_GET['takt'] ] ) ? $_GET['takt'] : $abo->takt;
	$offen = ! $abo->aktiv || $takt !== $abo->takt;
	if ( $post ) {
		ekg_ge_abo_bestaetigen( $abo, $takt );
	}
	if ( $post || ! $offen ) {
		return array( 'Sie sind angemeldet', '', $rahmen( ekg_ge_hinweis( 'gut', '<strong>Vielen Dank, das hat geklappt.</strong> Sie bekommen Nachricht bei neuen Gebetsanliegen, ' . esc_html( EKG_GE_TAKTE[ $abo->takt ][1] ) . '.' ) . $zurueck ) );
	}
	return array( 'Anmeldung bestätigen', '', $rahmen( '<p>Möchten Sie bei neuen Gebetsanliegen eine E-Mail bekommen, ' . esc_html( EKG_GE_TAKTE[ $takt ][1] ) . '?</p>' . ekg_ge_knopf( $takt === $abo->takt ? ekg_ge_link( 'bestaetigen', $token ) : add_query_arg( 'takt', $takt, ekg_ge_link( 'bestaetigen', $token ) ), 'Ja, bitte benachrichtigen' ) ) );
}

/* ---------- Link für die Rückmeldung per Mail ---------- */

/** Bestätigen und abstellen über denselben Link. Der Inhalt des Anliegens steht hier nicht, die Adresse könnte ein Tippfehler sein. */
function ekg_ge_mailseite( string $wert, bool $post ): array {
	[ $id, $siegel ] = array_pad( explode( '-', $wert, 2 ), 2, '' );
	$a      = ekg_ge_anliegen( (int) $id );
	$rahmen = static fn( string $titel, string $html ): array => array( $titel, '', '<div class="ekg-gebet"><div class="kasten">' . $html . '</div></div>' );
	if ( ! $a || '' === $a->d['mail'] || ! hash_equals( ekg_ge_mail_siegel( $a ), $siegel ) ) {
		return $rahmen( 'Rückmeldung per Mail', ekg_ge_hinweis( 'gut', 'Diese Adresse ist nicht mehr gespeichert. Sie bekommen keine Mails zu einem Gebetsanliegen.' ) );
	}
	$url = ekg_ge_rueckmeldung_link( $a );
	if ( ! $a->d['mail_ok'] ) {
		if ( ! $post ) {
			return $rahmen( 'Rückmeldung bestätigen', '<p>Möchten Sie eine E-Mail bekommen, wenn Menschen für Ihr Anliegen gebetet haben, höchstens einmal am Tag?</p>' . ekg_ge_knopf( $url, 'Ja, bitte per Mail' ) );
		}
		ekg_ge_aendern( $a, array( 'gemeldet' => $a->gebete ), array( 'mail_ok' => true ) );
		return $rahmen( 'Rückmeldung bestätigt', ekg_ge_hinweis( 'gut', '<strong>Das hat geklappt.</strong> Wir schreiben Ihnen höchstens einmal am Tag, wenn Menschen für Sie gebetet haben.' ) );
	}
	if ( $post && 'weg' === ( $_POST['tun'] ?? '' ) ) {
		ekg_ge_aendern( $a, array(), array( 'mail' => '', 'mail_ok' => false, 'token' => '' ) );
		return $rahmen( 'Keine Mails mehr', ekg_ge_hinweis( 'gut', '<strong>Erledigt.</strong> Ihre Adresse ist gelöscht. Ihre Seite finden Sie weiter über den geheimen Link.' ) );
	}
	return $rahmen( 'Rückmeldung per Mail', '<p>Sie bekommen eine E-Mail, wenn Menschen für Ihr Anliegen gebetet haben, höchstens einmal am Tag.</p>' . ekg_ge_knopf( $url, 'Keine Mails mehr, Adresse löschen', 'weg' ) );
}

/* ---------- Seite des Absenders ---------- */

/** @return array{0:string,1:string,2:string} Titel, Einleitung, Inhalt */
function ekg_ge_absenderseite( string $token, array $p ): array {
	$titel = 'Ihr Anliegen';
	$a     = ekg_ge_anliegen_nach_token( $token );
	$zu    = '<p class="knoepfe"><a class="btn" href="' . esc_url( ekg_ge_seite() ) . '">Zu „Füreinander beten“</a></p>';
	if ( ! $a || ! $a->lesbar ) {
		return array( $titel, '', '<div class="ekg-gebet">' . ekg_ge_hinweis( 'schlecht', '<strong>Zu diesem Link gibt es kein Anliegen.</strong> Vielleicht ist es schon gelöscht, oder es fehlt ein Teil der Adresse.' ) . $zu . '</div>' );
	}
	$url    = ekg_ge_link( 'anliegen', $token );
	$tun    = is_string( $p['tun'] ?? null ) ? $p['tun'] : '';
	$fehler = array();
	$werte  = array( 'dank' => '', 'mail' => '' );
	$privat = 'pfarrer' === $a->art;
	$da     = 'sichtbar' === $a->stand;
	$weiter = static function ( string $ok ) use ( $url ): void {
		wp_safe_redirect( add_query_arg( 'ok', $ok, $url ) . '#' . $ok, 303 );
		exit;
	};
	if ( 'loeschen' === $tun ) {
		ekg_ge_loeschen( $a->id );
		return array( $titel, '', '<div class="ekg-gebet">' . ekg_ge_hinweis( 'gut', '<strong>Ihr Anliegen ist gelöscht.</strong> ' . ( $da ? 'Es steht nicht mehr auf der Website, und der' : 'Der' ) . ' geheime Link gilt nicht mehr.' ) . $zu . '</div>' );
	}
	if ( 'mailweg' === $tun ) {
		ekg_ge_aendern( $a, array(), array( 'mail' => '', 'mail_ok' => false, 'token' => '' ) );
		$weiter( 'mail' );
	}
	if ( 'dank' === $tun && $da && '' === $a->dank ) {
		$werte['dank'] = ekg_ge_eingabe( $p, 'dank' );
		$n             = mb_strlen( $werte['dank'] );
		if ( $n < 2 || $n > EKG_GE_LAENGE_DANK ) {
			$fehler['dank'] = $n < 2 ? 'Bitte schreiben Sie Ihre Nachricht in das Feld.' : 'Bitte kürzen Sie Ihre Nachricht auf ' . EKG_GE_LAENGE_DANK . ' Zeichen, zurzeit sind es ' . $n . '.';
		} else {
			ekg_ge_aendern( $a, array( 'dank' => 'wartet' ), array( 'dank' => $werte['dank'] ) );
			ekg_ge_mail_zustaendige( 'gemeinde', 'Eine Nachricht an die Mitbetenden wartet' );
			$weiter( 'dank' );
		}
	}
	if ( 'mail' === $tun && ! $privat && '' === $a->d['mail'] ) {
		$werte['mail'] = mb_substr( sanitize_text_field( ekg_ge_eingabe( $p, 'mail' ) ), 0, 200 );
		if ( ! is_email( $werte['mail'] ) ) {
			$fehler['mail'] = 'Bitte geben Sie eine gültige E-Mail-Adresse an.';
		} elseif ( ekg_kontakt_grenze_erreicht( 'gebet-mail', EKG_GE_PRO_STUNDE ) ) {
			$fehler['mail'] = 'Von Ihrem Anschluss kamen gerade mehrere Adressen. Bitte versuchen Sie es in einer Stunde wieder.';
		} else {
			ekg_ge_aendern( $a, array(), array( 'mail' => $werte['mail'], 'mail_ok' => false, 'token' => $token ) );
			if ( ekg_ge_mail_rueckmeldung_bestaetigen( $a ) ) {
				$weiter( 'mail' );
			}
			ekg_ge_aendern( $a, array(), array( 'mail' => '', 'token' => '' ) );
			$fehler['mail'] = 'Die Mail an Sie ließ sich nicht verschicken. Bitte versuchen Sie es später noch einmal.';
		}
	}

	/* Links */
	$html = '<div class="ekg-gebet zweispaltig"><div class="text stapel">';
	$neu  = isset( $_GET['neu'] ) && 'wartet' === $a->stand;   // direkt nach dem Abschicken
	if ( $neu ) {
		$html .= ekg_ge_hinweis( 'gut', '<strong>Danke, Ihr Anliegen ist angekommen.</strong> Bitte speichern Sie jetzt den geheimen Link.' );
	}
	if ( $da && $a->gebete ) {
		$html .= '<section><h2 class="sr-only">Rückmeldung</h2><p class="zahl-gross"><b>' . $a->gebete . '</b><span>' . ( 1 === $a->gebete ? 'Mensch hat' : 'Menschen haben' ) . '<br>für Sie gebetet</span></p>' . ekg_ge_licht( $a->gebete, 'gross' ) . '</section>';
	} else {
		$gelesen = 'wartet' !== $a->stand;
		$schritt = static fn( string $text, bool $an ): string => '<li' . ( $an ? ' class="an"' : '' ) . '>' . $text . ( $an ? '<span class="sr-only"> (erledigt)</span>' : '' ) . '</li>';
		$html   .= '<div><ol class="stand-liste">' . $schritt( 'Angekommen', true ) . $schritt( 'Gelesen', $gelesen ) . ( $privat || 'abgelehnt' === $a->stand ? '' : $schritt( 'Auf der Website', $da ) ) . '</ol><p>' . match ( $a->stand ) {
			'sichtbar'  => 'Ihr Anliegen steht jetzt auf der Website. Sobald jemand für Sie gebetet hat, sehen Sie es hier.',
			'abgelehnt' => 'Wir haben Ihr Anliegen gelesen und beten dafür. Auf der Website zeigen wir es nicht, um Sie oder andere zu schützen. Wenn Sie reden möchten, sind wir gern für Sie da.',
			'gelesen'   => esc_html( ekg_ge_wer( true ) ) . ' hat Ihr Anliegen gelesen und betet dafür.',
			default     => 'Wir lesen Ihr Anliegen ' . ekg_ge_tage_text() . '. Sobald es so weit ist, sehen Sie es hier.',
		} . '</p></div>';
	}
	$tage  = max( 1, (int) ceil( ( $a->bis - time() ) / DAY_IN_SECONDS ) );
	$html .= '<section class="kasten"><h2>' . ( $da ? 'So steht es auf der Website' : 'Ihr Anliegen' ) . '</h2><blockquote>' . ekg_ge_text( $a->d['text'] ) . '</blockquote><p class="klein">' . ekg_ge_vor( $a->eingang ) . ' geschickt, wird in ' . ( 1 === $tage ? '1 Tag' : $tage . ' Tagen' ) . ' gelöscht</p></section>';
	if ( $da ) {
		$html .= '<section class="kasten" id="dank"><h2>Danke sagen oder erzählen, wie es weiterging</h2>' . match ( $a->dank ) {
			'sichtbar'  => '<p>Ihre Nachricht steht auf der Website:</p><blockquote>' . ekg_ge_text( $a->d['dank'] ) . '</blockquote>',
			'wartet'    => ekg_ge_hinweis( 'gut', 'Ihre Nachricht ist angekommen. Wir lesen sie kurz und zeigen sie dann unter Ihrem Anliegen.' ),
			'abgelehnt' => '<p>Danke für Ihre Nachricht. Wir haben sie gelesen. Auf der Website zeigen wir sie nicht, um Sie oder andere zu schützen.</p>',
			default     => '<form method="post" action="' . esc_url( $url ) . '#dank" novalidate><div class="feld"><label for="gebet-dank">Ihre Nachricht an die Mitbetenden</label><textarea rows="3" maxlength="' . EKG_GE_LAENGE_DANK . '"' . ekg_ge_attr( $fehler, 'dank' ) . '>' . ekg_ge_harmlos( esc_textarea( $werte['dank'] ) ) . '</textarea>' . ekg_ge_fehlertext( $fehler, 'dank' ) . '<p class="klein">Bitte auch hier keine Namen. Wir lesen die Nachricht, bevor sie erscheint.</p></div><p class="knoepfe"><button class="btn" name="tun" value="dank">Nachricht schicken</button></p></form>',
		} . '</section>';
	}

	/* Rechts */
	$html .= '</div><aside class="seitenleiste">' . ( $neu
		? '<section class="kasten rose"><h2>Ihr geheimer Link</h2><p><strong>Bitte speichern Sie ihn jetzt.</strong> Nur damit kommen Sie auf diese Seite zurück. Er bleibt immer gleich. Wir können ihn nicht noch einmal schicken, weil wir nicht wissen, wer Sie sind.</p>'
		: '<section class="kasten"><h2>Ihr Link bleibt gleich</h2><p><strong>Das ist kein neuer Link.</strong> Es ist derselbe, den Sie nach dem Abschicken bekommen haben. Haben Sie ihn schon gespeichert, brauchen Sie nichts zu tun. Er gilt, bis Ihr Anliegen gelöscht wird.</p>' ) . '<div class="linkzeile"><code data-link>' . esc_html( $url ) . '</code><button type="button" class="btn klein" data-kopieren hidden>Link kopieren</button></div><p class="klein" role="status" data-kopiert></p></section>';
	if ( ! $privat && 'abgelehnt' !== $a->stand ) {
		$mail  = '<strong>' . ekg_ge_harmlos( esc_html( $a->d['mail'] ) ) . '</strong>';
		$html .= '<section class="kasten" id="mail"><h2>Auf Wunsch per E-Mail</h2>';
		if ( $a->d['mail'] ) {
			$html .= ( $a->d['mail_ok'] ? '<p>Wir schreiben an ' . $mail . ', wenn Menschen für Sie gebetet haben, höchstens einmal am Tag.</p>' : ekg_ge_hinweis( 'gut', '<strong>Bitte sehen Sie in Ihr Postfach.</strong> Wir haben eine Mail an ' . $mail . ' geschickt. Erst wenn Sie den Link darin bestätigen, bekommen Sie Rückmeldungen.' ) )
				. '<form method="post" action="' . esc_url( $url ) . '"><button class="link" name="tun" value="mailweg">Keine Mails mehr, Adresse löschen</button></form>';
		} else {
			$html .= '<form method="post" action="' . esc_url( $url ) . '#mail" novalidate><p>Wir schreiben Ihnen höchstens einmal am Tag. Die Mitbetenden sehen Ihre Adresse nie. Wir löschen sie zusammen mit dem Anliegen.</p><div class="feld"><label for="gebet-mail">Ihre E-Mail-Adresse</label><input type="email" autocomplete="email" maxlength="200"' . ekg_ge_attr( $fehler, 'mail' ) . ' value="' . ekg_ge_harmlos( esc_attr( $werte['mail'] ) ) . '">' . ekg_ge_fehlertext( $fehler, 'mail' ) . '</div><p class="knoepfe"><button class="btn klein" name="tun" value="mail">Rückmeldung per Mail</button></p></form>';
		}
		$html .= '</section>';
	}
	$html .= '<section class="kasten"><h2>Anliegen löschen</h2><p>' . ( $da ? 'Es verschwindet sofort von der Website.' : 'Es verschwindet sofort, auch bei uns.' ) . '</p><details><summary>Anliegen jetzt löschen</summary><p>Wirklich löschen? Das lässt sich nicht rückgängig machen.</p>' . ekg_ge_knopf( $url, 'Ja, löschen', 'loeschen', 'btn klein' ) . '</details></section>'
		. ( $da && $a->gebete ? '' : ekg_ge_not() ) . '</aside></div>';
	return array( $titel, 'Diese Seite sieht nur, wer den geheimen Link kennt.', $html );
}
