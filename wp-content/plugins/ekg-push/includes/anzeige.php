<?php
/** Seite „Push-Nachrichten“ mit dem Block zum Ein- und Ausschalten. */
defined( 'ABSPATH' ) || exit;

add_filter( 'ekg_bausteine', static function ( array $b ): array {
	$b['push'] = array(
		'seite' => array( 'pfad' => 'push-nachrichten', 'titel' => 'Push-Nachrichten', 'text' => 'Neuigkeiten direkt aufs Handy oder auf den Rechner.', 'inhalt' => '<!-- wp:paragraph --><p>Neue Nachrichten und Termine melden sich auf Wunsch direkt auf Ihrem Handy oder Rechner. Sie brauchen dafür keine App und geben weder Namen noch E-Mail-Adresse an.</p><!-- /wp:paragraph --><!-- wp:ekg/push /-->' ),
		'menue' => array( 'unter' => '/termine/', 'ziel' => '/push-nachrichten/', 'titel' => 'Push-Nachrichten' ),
	);
	return $b;
} );

/** Adresse der Seite mit dem Block, leer, solange sie nicht veröffentlicht ist. */
function ekg_push_link(): string {
	$seite = get_page_by_path( 'push-nachrichten' );
	return $seite && 'publish' === $seite->post_status ? (string) get_permalink( $seite ) : '';
}

function ekg_push_seite(): string {
	return ekg_push_link() ?: home_url( '/' );
}

function ekg_push_glocke( int $groesse ): string {
	return '<svg viewBox="0 0 24 24" width="' . $groesse . '" height="' . $groesse . '" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="M6 8a6 6 0 0 1 12 0c0 7 3 8 3 8H3s3-1 3-8"/><path d="M10 20a2.2 2.2 0 0 0 4 0"/></svg>';
}

/** Link im Fuß: bei den Kanälen, sonst am Ende der ersten Linkliste. Fehlt beides, bleibt der Fuß, wie er ist. */
add_filter( 'render_block_ekg/fuss', static function ( string $html ): string {
	$link = ekg_push_link();
	if ( ! $link ) {
		return $html;
	}
	$kanaele = '<ul class="kanaele">';
	$auf     = '<li><a href="' . esc_url( $link ) . '">';
	$stelle  = strpos( $html, $kanaele );
	if ( false !== $stelle ) {
		return substr_replace( $html, $auf . ekg_push_glocke( 24 ) . 'Push-Nachrichten</a></li>', $stelle + strlen( $kanaele ), 0 );
	}
	$liste = strpos( $html, '<h2>Schnell gefunden</h2>' );
	$ende  = false === $liste ? false : strpos( $html, '</ul>', $liste );
	return false === $ende ? $html : substr_replace( $html, $auf . 'Push-Nachrichten</a></li>', $ende, 0 );
} );

function ekg_push_hinweis( string $klasse ): string {
	$link = ekg_push_link();
	if ( ! $link ) {
		return '';
	}
	wp_enqueue_style( 'ekg-push' );
	return '<div class="push-hinweis ' . $klasse . '">' . ekg_push_glocke( 28 ) . '<p>Neuigkeiten aufs Handy bekommen: <a href="' . esc_url( $link ) . '"><span>Push-Nachrichten</span> einschalten</a></p></div>';
}

/** Hinweis beim Kalender: am Rechner unter „Kalender abonnieren“. Am Handy stünde er dort unter allen Terminen, deshalb über der Liste. push.css zeigt immer nur einen. */
add_filter( 'render_block_ekg/kalender-abo', static fn( string $html ): string => $html . ekg_push_hinweis( 'breit' ) );
add_filter( 'render_block_ekg/kalender', static function ( string $html ): string {
	$stelle = strpos( $html, '<p class="stand">' );
	return false === $stelle ? $html : substr_replace( $html, ekg_push_hinweis( 'schmal' ), $stelle, 0 );
} );

add_action( 'wp_head', static function (): void {
	echo '<link rel="manifest" href="' . esc_url( rest_url( 'ekg-push/v1/manifest' ) ) . '">' . "\n";
} );

add_action( 'init', static function (): void {
	wp_register_style( 'ekg-push', plugins_url( 'assets/push.css', __DIR__ ), array(), EKG_PUSH_VERSION );
	wp_register_script( 'ekg-push', plugins_url( 'assets/push.js', __DIR__ ), array(), EKG_PUSH_VERSION, array( 'in_footer' => true, 'strategy' => 'defer' ) );
	ekg_block( 'push', 'Push-Nachrichten', 'Knopf zum Ein- und Ausschalten der Benachrichtigungen, mit Auswahl der Bereiche.', 'bell', array(), 'ekg_push_block' );
}, 11 );

/** Adresse des Service Workers. Andere Plugins, die selbst etwas zustellen, müssen genau dieselbe benutzen, sonst hätte der Browser zwei Anmeldungen. */
function ekg_push_dienst_url(): string {
	return add_query_arg( 'rest', rawurlencode( rest_url( 'ekg-push/v1/geraet' ) ), plugins_url( 'assets/sw.js', __DIR__ ) );
}

function ekg_push_block(): string {
	$schluessel = ekg_push_schluessel();
	if ( ! $schluessel['geheim'] ) {
		return '<p class="hinweis schlecht">Push-Nachrichten sind zurzeit nicht möglich.</p>';
	}
	wp_enqueue_style( 'ekg-push' );
	wp_enqueue_script( 'ekg-push' );
	$bereiche = array( EKG_HAUPTBEREICH => ekg_bereich_daten( EKG_HAUPTBEREICH )['name'] ) + ekg_weitere_bereiche();
	$rest     = rest_url( 'ekg-push/v1/geraet' );
	$recht    = get_page_by_path( 'datenschutz' );
	$recht    = get_privacy_policy_url() ?: ( $recht && 'publish' === $recht->post_status ? (string) get_permalink( $recht ) : '' );
	$html     = '<div class="ekg-push" data-rest="' . esc_url( $rest ) . '" data-schluessel="' . esc_attr( $schluessel['oeffentlich'] ) . '" data-dienst="' . esc_url( ekg_push_dienst_url() ) . '">';
	$html    .= '<p class="hinweis" data-zeigen="laden">Einen Moment, Ihr Gerät wird geprüft. Ohne JavaScript lassen sich Benachrichtigungen nicht einschalten.</p>';
	$html    .= '<div class="hinweis" data-zeigen="iphone" hidden><p><strong>Auf iPhone und iPad ist vorher ein Schritt nötig:</strong> Die Website muss auf dem Home-Bildschirm liegen, so verlangt es Apple.</p><ol><li>Unten oder oben im Browser auf „Teilen“ tippen, das Quadrat mit dem Pfeil nach oben. Falls es fehlt, zuerst auf die drei Punkte tippen.</li><li>„Zum Home-Bildschirm“ wählen und bestätigen.</li><li>Die Website über das neue Zeichen öffnen und im Menü wieder „Push-Nachrichten“ aufrufen.</li></ol><p>Es geht ab iOS 16.4.</p></div>';
	$html    .= '<p class="hinweis" data-zeigen="unmoeglich" hidden>Dieser Browser kann keine Benachrichtigungen empfangen. In einem privaten Fenster geht es nie, sonst hilft meist ein aktueller Browser wie Firefox, Chrome, Edge oder Safari.</p>';
	$html    .= '<p class="hinweis schlecht" data-zeigen="gesperrt" hidden>Benachrichtigungen sind für diese Website im Browser gesperrt. Erlauben Sie sie in den Einstellungen der Website, meist über das Zeichen links neben der Adresse. Laden Sie die Seite danach neu.</p>';
	$html    .= '<form class="kontaktformular" data-zeigen="formular" hidden><p class="hinweis gut" data-an hidden><strong>Auf diesem Gerät sind Benachrichtigungen eingeschaltet.</strong></p>';
	$html    .= '<fieldset class="auswahl feld"' . ( count( $bereiche ) < 2 ? ' hidden' : '' ) . '><legend>Wovon möchten Sie hören?</legend>';
	foreach ( $bereiche as $slug => $name ) {
		$html .= '<label class="wahl"><input type="checkbox" name="bereich" value="' . esc_attr( $slug ) . '"' . checked( $slug, EKG_HAUPTBEREICH, false ) . '><span>' . esc_html( $name ) . '</span></label>';
	}
	$html .= '</fieldset><p class="push-knoepfe"><button type="submit" class="btn" data-ein>Benachrichtigungen einschalten</button><button type="button" class="btn zweit" data-aus hidden>Ausschalten</button></p>';
	$html .= '<p class="push-klein" data-klein>Mit dem Einschalten willigen Sie ein, dass wir die Adresse Ihres Browsers für Benachrichtigungen und Ihre Auswahl speichern. Zugestellt werden die Nachrichten verschlüsselt über den Dienst Ihres Browsers, zum Beispiel von Google, Apple, Mozilla oder Microsoft. Sie können sie hier jederzeit wieder ausschalten.' . ( $recht ? ' Mehr dazu in der <a href="' . esc_url( $recht ) . '">Datenschutzerklärung</a>.' : '' ) . '</p></form>';
	return $html . '<p class="push-meldung" role="status" data-meldung></p></div>';
}
