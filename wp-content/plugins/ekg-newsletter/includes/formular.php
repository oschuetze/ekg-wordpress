<?php
/** Block „Newsletter“ mit dem Anmeldeformular, dazu die Seiten hinter den Links zum Bestätigen und Abbestellen. */
defined( 'ABSPATH' ) || exit;

/* ---------- Formular ---------- */

/** Listen, die ein Block anbietet. */
function ekg_nl_block_listen( string $wahl ): array {
	$offen = ekg_nl_offene_listen();
	return 'alle' === $wahl ? $offen : array_intersect_key( $offen, array( $wahl => 1 ) );
}

add_action( 'template_redirect', static function (): void {
	if ( 'POST' !== ( $_SERVER['REQUEST_METHOD'] ?? '' ) || ! isset( $_POST['ekg_nl'] ) || ! is_string( $_POST['ekg_nl'] ) ) {
		return;
	}
	$p      = wp_unslash( $_POST );
	$wahl   = sanitize_key( $p['ekg_nl'] );
	$listen = ekg_nl_block_listen( $wahl );
	if ( ! $listen ) {
		return;
	}
	$text     = static fn( string $f ): string => is_string( $p[ $f ] ?? null ) ? trim( $p[ $f ] ) : '';
	$mail     = sanitize_text_field( $text( 'ekg_nl_mail' ) );
	$gewaehlt = 1 === count( $listen ) ? array_keys( $listen ) : array_values( array_intersect( array_map( 'strval', array_keys( $listen ) ), array_filter( (array) ( $p['ekg_nl_listen'] ?? array() ), 'is_string' ) ) );
	$ziel     = add_query_arg( 'newsletter-bestellt', $wahl, remove_query_arg( 'newsletter-bestellt' ) ) . '#newsletter-' . $wahl;
	if ( '' !== $text( 'ekg_webseite' ) ) {
		wp_safe_redirect( $ziel );   // verstecktes Feld ausgefüllt: ein Programm
		exit;
	}
	$fehler = array();
	if ( ! $gewaehlt ) {
		$fehler['listen'] = 'Bitte wählen Sie mindestens einen Newsletter aus.';
	}
	if ( ! is_email( $mail ) ) {
		$fehler['mail'] = 'Bitte geben Sie eine gültige E-Mail-Adresse an.';
	}
	if ( empty( $p['ekg_nl_einwilligung'] ) ) {
		$fehler['einwilligung'] = 'Bitte bestätigen Sie, dass Sie den Newsletter bekommen möchten.';
	}
	$alter = ekg_kontakt_alter( $text( 'ekg_siegel' ), 'newsletter-' . $wahl );
	if ( ! $fehler && ( null === $alter || $alter > DAY_IN_SECONDS || $alter < 2 ) ) {
		$fehler['allgemein'] = 'Das Formular war abgelaufen oder ging zu schnell hinaus. Bitte senden Sie es noch einmal ab.';
	}
	if ( ! $fehler && ekg_kontakt_grenze_erreicht( 'nl', 10 ) ) {
		$fehler['allgemein'] = 'Von Ihrem Anschluss kamen gerade viele Anmeldungen. Bitte versuchen Sie es in einer Stunde wieder.';
	}
	if ( ! $fehler ) {
		$gut = true;
		foreach ( $gewaehlt as $liste ) {
			$gut = ekg_nl_anmelden( (string) $liste, $mail ) && $gut;
		}
		if ( $gut ) {
			wp_safe_redirect( $ziel );
			exit;
		}
		$fehler['allgemein'] = 'Die Mail zum Bestätigen konnte nicht verschickt werden. Bitte versuchen Sie es später noch einmal.';
	}
	$GLOBALS['ekg_nl_stand'] = array( 'wahl' => $wahl, 'mail' => $mail, 'listen' => $gewaehlt, 'fehler' => $fehler );
}, 5 );

function ekg_nl_formular( string $wahl ): string {
	$listen = ekg_nl_block_listen( $wahl );
	if ( ! $listen ) {
		return ekg_leerhinweis( 'Zurzeit ist kein Newsletter eingeschaltet. Listen verwaltet die Administration unter Newsletter > Listen.' );
	}
	$anker   = 'newsletter-' . $wahl;
	$mehrere = count( $listen ) > 1;
	$erste   = reset( $listen );
	$html    = '<h2 id="' . esc_attr( $anker ) . '">' . esc_html( $mehrere ? 'Newsletter bestellen' : $erste['name'] ) . '</h2>';
	if ( ( $_GET['newsletter-bestellt'] ?? '' ) === $wahl && empty( $GLOBALS['ekg_nl_stand'] ) ) {
		return $html . '<p class="hinweis gut" role="status" style="margin-top:.8rem"><strong>Fast geschafft: Bitte sehen Sie in Ihr Postfach.</strong> Wir haben Ihnen eine Mail geschickt. Erst wenn Sie den Link darin öffnen und bestätigen, bekommen Sie den Newsletter. Nichts angekommen? Dann sehen Sie bitte auch im Spam-Ordner nach.</p>';
	}
	$stand  = $GLOBALS['ekg_nl_stand'] ?? array();
	$stand  = ( $stand['wahl'] ?? '' ) === $wahl ? $stand : array( 'mail' => '', 'listen' => array(), 'fehler' => array() );
	$fehler = $stand['fehler'];
	$text   = static fn( string $feld ): string => isset( $fehler[ $feld ] ) ? '<p class="fehler" id="' . esc_attr( "$anker-$feld-fehler" ) . '">' . esc_html( $fehler[ $feld ] ) . '</p>' : '';
	$attr   = static fn( string $feld ): string => isset( $fehler[ $feld ] ) ? ' aria-invalid="true" aria-describedby="' . esc_attr( "$anker-$feld-fehler" ) . '"' : '';
	if ( ! $mehrere && $erste['text'] ) {
		$html .= '<p>' . nl2br( esc_html( $erste['text'] ) ) . '</p>';
	}
	if ( $fehler ) {
		$liste = '';
		foreach ( array_diff_key( $fehler, array( 'allgemein' => 1 ) ) as $feld => $t ) {
			$liste .= '<li><a href="#' . esc_attr( "$anker-$feld" ) . '">' . esc_html( $t ) . '</a></li>';
		}
		$html .= '<div class="hinweis schlecht" role="alert"><strong>' . esc_html( $fehler['allgemein'] ?? 'Bitte prüfen Sie diese Angaben:' ) . '</strong>' . ( $liste ? '<ul>' . $liste . '</ul>' : '' ) . '</div>';
	}
	$html .= '<form method="post" action="' . esc_url( remove_query_arg( 'newsletter-bestellt' ) ) . '#' . esc_attr( $anker ) . '" class="kontaktformular" novalidate>'
		. '<input type="hidden" name="ekg_nl" value="' . esc_attr( $wahl ) . '"><input type="hidden" name="ekg_siegel" value="' . esc_attr( ekg_kontakt_siegel( time(), 'newsletter-' . $wahl ) ) . '">';
	if ( $mehrere ) {
		$html .= '<fieldset class="feld auswahl" id="' . esc_attr( $anker ) . '-listen" tabindex="-1"' . ( isset( $fehler['listen'] ) ? ' aria-describedby="' . esc_attr( $anker ) . '-listen-fehler"' : '' ) . '><legend>Welchen Newsletter möchten Sie?</legend>';
		foreach ( $listen as $slug => $l ) {
			$html .= '<label class="wahl"><input type="checkbox" name="ekg_nl_listen[]" value="' . esc_attr( (string) $slug ) . '"' . checked( in_array( (string) $slug, array_map( 'strval', $stand['listen'] ), true ), true, false ) . '><span><strong>' . esc_html( $l['name'] ) . '</strong>' . ( $l['text'] ? '<span>' . esc_html( $l['text'] ) . '</span>' : '' ) . '</span></label>';
		}
		$html .= $text( 'listen' ) . '</fieldset>';
	}
	return $html . '<div class="feld"><label for="' . esc_attr( $anker ) . '-mail">Ihre E-Mail-Adresse</label><input type="email" id="' . esc_attr( $anker ) . '-mail" name="ekg_nl_mail" required autocomplete="email" maxlength="200" value="' . esc_attr( $stand['mail'] ) . '"' . $attr( 'mail' ) . '>' . $text( 'mail' ) . '</div>'
		. '<div class="ekg-leer" aria-hidden="true"><label>Bitte leer lassen <input type="text" name="ekg_webseite" tabindex="-1" autocomplete="off"></label></div>'
		. '<div class="feld"><label class="haken"><input type="checkbox" id="' . esc_attr( $anker ) . '-einwilligung" name="ekg_nl_einwilligung" value="1" required' . $attr( 'einwilligung' ) . '><span>Ja, ich möchte den Newsletter per E-Mail bekommen. Meine Adresse wird nur dafür gespeichert. Ich kann ihn jederzeit über den Link in jeder Ausgabe abbestellen. Den <a href="' . esc_url( home_url( '/datenschutz/' ) ) . '">Hinweis zum Datenschutz</a> habe ich gelesen.</span></label>' . $text( 'einwilligung' ) . '</div>'
		. '<div><button class="btn" type="submit">Newsletter bestellen</button></div></form>';
}

add_action( 'init', static function (): void {
	ekg_block( 'newsletter', 'Newsletter bestellen', 'Formular für die Anmeldung zum Newsletter, für alle eingeschalteten Listen oder eine bestimmte.', 'email-alt',
		array( 'liste' => array( 'type' => 'string', 'label' => 'Liste', 'enum' => array_merge( array( 'alle' ), array_map( 'strval', array_keys( ekg_nl_listen() ) ) ), 'default' => 'alle' ) ),
		static function ( array $a ): string {
			$html = ekg_nl_formular( (string) $a['liste'] );
			return $html ? '<div ' . get_block_wrapper_attributes( array( 'class' => 'kasten' ) ) . '>' . $html . '</div>' : '';
		}
	);
} );

/* ---------- Links aus den Mails ---------- */

/**
 * Bestätigt oder bestellt ab wird erst mit dem Knopf (POST). Manche Mailprogramme rufen Links zur Prüfung von selbst auf,
 * ein bloßer Aufruf darf deshalb nichts ändern. Der Abbestellen-Knopf der Mailprogramme schickt selbst einen POST (RFC 8058).
 */
function ekg_nl_linkseite( string $was, string $token, bool $abgeschickt ): array {
	$abo    = ekg_nl_abo_nach_token( $token );
	$name   = $abo ? 'den Newsletter „' . ( ekg_nl_listen()[ $abo->liste ]['name'] ?? 'Newsletter' ) . '“' : '';
	$knopf  = static fn( string $text ): string => '<form method="post" action="' . esc_url( ekg_nl_link( $was, $token ) ) . '"><p class="knopf" style="margin-top:1rem"><button class="btn" type="submit">' . $text . '</button></p></form>';
	$melden = static fn( string $art, string $text ): string => '<p class="hinweis ' . $art . '" role="' . ( 'gut' === $art ? 'status' : 'alert' ) . '">' . $text . '</p>';
	if ( 'abmelden' === $was ) {
		if ( ! $abo ) {
			return array( 'Newsletter abbestellen', $melden( 'gut', 'Diese Adresse steht nicht mehr auf der Liste. Sie bekommen keinen weiteren Newsletter.' ) );
		}
		if ( $abgeschickt ) {
			ekg_nl_loeschen( $abo->id );
			return array( 'Newsletter abbestellt', $melden( 'gut', '<strong>Erledigt.</strong> Sie bekommen ' . esc_html( $name ) . ' nicht mehr, Ihre Adresse ist gelöscht.' ) );
		}
		return array( 'Newsletter abbestellen', '<p>Möchten Sie ' . esc_html( $name ) . ' nicht mehr bekommen? Ihre Adresse wird dann sofort gelöscht.</p>' . $knopf( 'Jetzt abbestellen' ) );
	}
	if ( ! $abo || ( ! $abo->aktiv && $abo->eingang < time() - EKG_NL_FRIST_TAGE * DAY_IN_SECONDS ) ) {
		return array( 'Newsletter bestätigen', $melden( 'schlecht', 'Dieser Link gilt nicht mehr. Bitte bestellen Sie den Newsletter noch einmal.' ) );
	}
	if ( $abgeschickt && ! $abo->aktiv ) {
		ekg_nl_bestaetigen( $abo );
		$abo->aktiv = true;
	}
	if ( $abo->aktiv ) {
		return array( 'Newsletter bestellt', $melden( 'gut', '<strong>Vielen Dank, das hat geklappt.</strong> Sie bekommen ' . esc_html( $name ) . ' ab der nächsten Ausgabe.' ) );
	}
	return array( 'Newsletter bestätigen', '<p>Möchten Sie ' . esc_html( $name ) . ' per E-Mail bekommen?</p>' . $knopf( 'Ja, Newsletter bestellen' ) );
}

add_action( 'template_redirect', static function (): void {
	foreach ( array( 'abmelden', 'bestaetigen' ) as $was ) {
		$token = $_GET[ 'newsletter-' . $was ] ?? null;
		if ( ! is_string( $token ) ) {
			continue;
		}
		[ $titel, $html ] = ekg_nl_linkseite( $was, $token, 'POST' === ( $_SERVER['REQUEST_METHOD'] ?? '' ) );
		// Der Link ist persönlich: nicht zwischenspeichern, nicht an andere Seiten weitergeben, nicht in Suchmaschinen.
		nocache_headers();
		header( 'Referrer-Policy: no-referrer' );
		header( 'X-Robots-Tag: noindex' );
		remove_action( 'template_redirect', 'redirect_canonical' );
		// Die Adresse ist die der Startseite, gezeigt wird aber eine eigene Seite im Rahmen der Website.
		$q = $GLOBALS['wp_query'];
		$q->is_home = $q->is_page = $q->is_singular = $q->is_front_page = false;
		$q->queried_object    = null;
		$q->queried_object_id = 0;
		add_filter( 'ekg_titeldaten', static fn(): array => array( $titel, '', array( array( 'Start', home_url( '/' ) ) ) ) );
		add_filter( 'pre_get_document_title', static fn(): string => $titel . ' – ' . get_bloginfo( 'name' ) );
		add_filter( 'template_include', static function () use ( $html ): string {
			$GLOBALS['_wp_current_template_content'] = '<!-- wp:template-part {"slug":"header","tagName":"header"} /--><!-- wp:html --><main class="wp-block-group wrap seite"><div class="wp-block-group text"><div class="kasten">' . $html . '</div></div></main><!-- /wp:html --><!-- wp:template-part {"slug":"footer","tagName":"footer"} /-->';
			return ABSPATH . WPINC . '/template-canvas.php';
		}, 99 );
		return;
	}
}, 4 );
