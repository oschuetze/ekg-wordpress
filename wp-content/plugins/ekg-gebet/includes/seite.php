<?php
/** Seite „Füreinander beten“: Liste der Anliegen, Knopf „Ich habe gebetet“, Formular für ein Anliegen und Anmeldung für Nachrichten. */
defined( 'ABSPATH' ) || exit;

/** Seite und Menüpunkt entstehen erst, wenn die Funktion zum ersten Mal eingeschaltet wird. */
add_filter( 'ekg_bausteine', static function ( array $b ): array {
	if ( ekg_ge_offen() ) {
		$b['gebet'] = array(
			'seite' => array( 'pfad' => 'fuereinander-beten', 'titel' => 'Füreinander beten', 'text' => 'Sie sind mit Ihrer Sorge nicht allein. Hier beten Menschen aus der Gemeinde mit.', 'inhalt' => '<!-- wp:ekg/gebet /-->' ),
			'menue' => array( 'unter' => '/lebensfeste/', 'ziel' => '/fuereinander-beten/', 'titel' => 'Füreinander beten' ),
		);
	}
	return $b;
} );

/** Unteransichten der Seite: Titel und Einleitung. */
const EKG_GE_ANSICHTEN = array(
	'schicken'    => array( 'Anliegen schicken', 'Schreiben Sie uns, was Sie bewegt. Ihren Namen müssen Sie nicht nennen.' ),
	'informieren' => array( 'Mitbeten und informiert werden', 'Wir sagen Ihnen Bescheid, wenn es ein neues Anliegen gibt.' ),
);

/** Veröffentlichte Seite mit dem Block, auch wenn sie jemand umbenannt oder verschoben hat. */
function ekg_ge_seite_id(): int {
	static $id = 0;
	if ( ! $id ) {
		$seite = get_page_by_path( 'fuereinander-beten' );
		$id    = $seite && 'publish' === $seite->post_status && has_block( 'ekg/gebet', $seite ) ? $seite->ID : (int) $GLOBALS['wpdb']->get_var( "SELECT ID FROM {$GLOBALS['wpdb']->posts} WHERE post_type = 'page' AND post_status = 'publish' AND post_content LIKE '%<!-- wp:ekg/gebet %' ORDER BY ID LIMIT 1" );
	}
	return $id;
}

function ekg_ge_seite( string $ansicht = '' ): string {
	$url = ekg_ge_seite_id() ? (string) get_permalink( ekg_ge_seite_id() ) : home_url( '/' );
	return $ansicht ? add_query_arg( 'gebet', $ansicht, $url ) : $url;
}

function ekg_ge_ist_seite(): bool {
	return is_page() && has_block( 'ekg/gebet', get_queried_object() );
}

function ekg_ge_ansicht(): string {
	$a = $_GET['gebet'] ?? '';
	return is_string( $a ) && isset( EKG_GE_ANSICHTEN[ $a ] ) ? $a : '';
}

function ekg_ge_datenschutz(): string {
	return get_privacy_policy_url() ?: home_url( '/datenschutz/' );
}

/** Brotkrumen: Start, übergeordnete Seiten, dann „Füreinander beten“. */
function ekg_ge_krumen(): array {
	$krumen = array( array( 'Start', home_url( '/' ) ) );
	$id     = ekg_ge_seite_id();
	foreach ( $id ? array_merge( array_reverse( get_post_ancestors( $id ) ), array( $id ) ) : array() as $s ) {
		$krumen[] = array( get_the_title( $s ), get_permalink( $s ) );
	}
	return $krumen;
}

add_filter( 'ekg_titeldaten', static function ( $daten ) {
	return ekg_ge_ist_seite() && ekg_ge_ansicht() ? array( ...EKG_GE_ANSICHTEN[ ekg_ge_ansicht() ], ekg_ge_krumen() ) : $daten;
} );
add_filter( 'document_title_parts', static function ( array $t ): array {
	if ( ekg_ge_ist_seite() && ekg_ge_ansicht() ) {
		$t['title'] = EKG_GE_ANSICHTEN[ ekg_ge_ansicht() ][0];
	}
	return $t;
} );

/* ---------- Nicht in Suchmaschinen, nicht im Zwischenspeicher ---------- */

add_filter( 'wp_robots', static fn( array $r ): array => ekg_ge_ist_seite() ? array( 'noindex' => true, 'nofollow' => true, 'noarchive' => true ) : $r, 99 );
add_filter( 'wp_sitemaps_posts_query_args', static function ( array $args, string $typ ): array {
	if ( 'page' === $typ && ekg_ge_seite_id() ) {
		$args['post__not_in'] = array_merge( (array) ( $args['post__not_in'] ?? array() ), array( ekg_ge_seite_id() ) );   // phpcs:ignore
	}
	return $args;
}, 10, 2 );
add_action( 'template_redirect', static function (): void {
	if ( ekg_ge_ist_seite() ) {
		nocache_headers();
		header( 'X-Robots-Tag: noindex, noarchive' );
	}
}, 3 );

/* ---------- „Ich habe gebetet“ ---------- */

const EKG_GE_BETEN_PRO_STUNDE = 200;   // je Internetanschluss, im WLAN des Gemeindehauses beten viele gemeinsam

add_action( 'template_redirect', static function (): void {
	if ( 'POST' !== ( $_SERVER['REQUEST_METHOD'] ?? '' ) || ! isset( $_POST['ekg_gebet_tun'], $_POST['anliegen'] ) || ! ekg_ge_ist_seite() || ! ekg_ge_offen() || post_password_required( get_queried_object() ) ) {
		return;
	}
	$id      = (int) $_POST['anliegen'];
	$a       = ekg_ge_anliegen( $id );
	$gebetet = ekg_ge_gebetet();
	$da      = in_array( $id, $gebetet, true );
	$fehler  = '';
	if ( ! $a || 'sichtbar' !== $a->stand ) {
		$fehler = 'Dieses Anliegen steht nicht mehr auf der Website.';
	} elseif ( 'beten' === $_POST['ekg_gebet_tun'] && ! $da ) {
		if ( ekg_kontakt_grenze_erreicht( 'gebetet', EKG_GE_BETEN_PRO_STUNDE ) ) {
			$fehler = 'Über diesen Internetanschluss kamen gerade sehr viele Gebete. Bitte tippen Sie in einer Stunde noch einmal.';
		} elseif ( ekg_ge_zaehlen( $id, 1 ) ) {
			ekg_ge_gebetet_merken( array_merge( $gebetet, array( $id ) ) );
		}
	} elseif ( 'zurueck' === $_POST['ekg_gebet_tun'] && $da && ekg_ge_zaehlen( $id, -1 ) ) {
		ekg_ge_gebetet_merken( array_diff( $gebetet, array( $id ) ) );
	}
	if ( isset( $_POST['ekg_json'] ) ) {
		$a = $fehler ? null : ekg_ge_anliegen( $id );
		wp_send_json( array( 'fehler' => $fehler, 'html' => $a ? ekg_ge_karte( $a, ekg_ge_gebetet() ) : '', 'text' => $a ? ekg_ge_menge( $a->gebete ) . ( $a->gebete ? '.' : '' ) : '' ) );
	}
	wp_safe_redirect( ekg_ge_seite() . ( $fehler ? '' : '#anliegen-' . $id ), 303 );
	exit;
}, 5 );

/* ---------- Ausgabe ---------- */

add_action( 'init', static function (): void {
	wp_register_style( 'ekg-gebet', plugins_url( 'assets/gebet.css', __DIR__ ), array(), EKG_GEBET_VERSION );
	wp_register_script( 'ekg-gebet', plugins_url( 'assets/gebet.js', __DIR__ ), array(), EKG_GEBET_VERSION, array( 'in_footer' => true, 'strategy' => 'defer' ) );
	ekg_block( 'gebet', 'Füreinander beten', 'Gebetsanliegen zum Mitbeten, dazu das Formular für ein eigenes Anliegen und die Anmeldung für Nachrichten.', 'heart', array(), 'ekg_ge_block' );
	ekg_block( 'gebet-start', 'Füreinander beten: Startseite', 'Streifen, der zum Mitbeten einlädt. Er nennt nur die Zahl der Anliegen. Ausgeschaltet bleibt er unsichtbar.', 'heart', array(), 'ekg_ge_block_start' );
}, 11 );

/** Ohne die Texte: Die Startseite steht in Suchmaschinen, die Anliegen sollen dort nicht hin. */
function ekg_ge_block_start(): string {
	if ( ! ekg_ge_offen() || ! ekg_ge_o( 'startseite' ) || ! ekg_ge_seite_id() || 'publish' !== get_post_status( ekg_ge_seite_id() ) ) {
		return '';
	}
	wp_enqueue_style( 'ekg-gebet' );
	$n = count( ekg_ge_sichtbare() );
	return '<div ' . get_block_wrapper_attributes( array( 'class' => 'wrap' ) ) . '><section class="gebet-streifen" aria-labelledby="gebet-start"><div><h2 id="gebet-start">Füreinander beten</h2><p>'
		. ( $n ? ( 1 === $n ? 'Ein Mensch bittet' : ( $n <= 12 ? ucfirst( ekg_ge_zahlwort( $n ) ) : $n ) . ' Menschen bitten' ) . ' gerade um Ihr Gebet. Und wenn Sie selbst etwas bewegt, beten andere für Sie.' : 'Bewegt Sie etwas? Schreiben Sie es uns, wenn Sie möchten ohne Namen. Dann beten andere für Sie.' )
		. '</p></div><p class="mehr">' . ( $n ? '<a class="btn" href="' . esc_url( ekg_ge_seite() ) . '">Mitbeten</a>' : '' ) . '<a class="btn' . ( $n ? ' zweit' : '' ) . '" href="' . esc_url( ekg_ge_seite( 'schicken' ) ) . '">Anliegen schicken</a></p></section></div>';
}

function ekg_ge_block(): string {
	wp_enqueue_style( 'ekg-gebet' );
	if ( defined( 'REST_REQUEST' ) && REST_REQUEST ) {
		// Vorschau im Editor und Schnittstelle von WordPress: Die Anliegen selbst stehen nur auf der Seite.
		return '<p class="platzhalter">Hier erscheinen die Gebetsanliegen' . ( ekg_ge_offen() ? '.' : ', sobald sie unter Gebetsanliegen > Einstellungen eingeschaltet sind.' ) . '</p>';
	}
	if ( ! ekg_ge_offen() ) {
		return '<div class="ekg-gebet zweispaltig"><div class="text"><p>Zurzeit nehmen wir hier keine Gebetsanliegen an. Wenn Sie etwas auf dem Herzen haben, sprechen Sie uns gern direkt an.</p></div><aside class="seitenleiste">' . ekg_ge_not() . '</aside></div>';
	}
	wp_enqueue_script( 'ekg-gebet' );
	return match ( ekg_ge_ansicht() ) {
		'schicken'    => ekg_ge_formular_anliegen(),
		'informieren' => ekg_ge_formular_abo(),
		default       => ekg_ge_liste(),
	};
}

/** Kasten für alle, die nicht warten können. */
function ekg_ge_not(): string {
	return '<section class="kasten rose gebet-not"><h2>Sofort mit jemandem reden</h2><p>Wir lesen Anliegen nicht rund um die Uhr. Die Telefonseelsorge ist Tag und Nacht da, kostenlos und anonym:</p>'
		. '<p><strong class="nr"><a href="tel:08001110111">0800 111 0 111</a></strong><strong class="nr"><a href="tel:08001110222">0800 111 0 222</a></strong></p>'
		. '<p>Bei Lebensgefahr wählen Sie bitte den Notruf <a href="tel:112"><strong>112</strong></a>.</p></section>';
}

/** Ein farbiges Fenster je Gebet, höchstens 60. */
function ekg_ge_licht( int $n, string $klasse = '' ): string {
	return $n ? '<div class="licht ' . $klasse . '" aria-hidden="true">' . str_repeat( '<i></i>', min( $n, 60 ) ) . '</div>' : '';
}

/** Fremder Text läuft auf der Seite noch durch WordPress. Shortcodes und allein stehende Adressen darin dürfen dort nichts auslösen. */
function ekg_ge_harmlos( string $html ): string {
	return str_replace( array( '[', '://' ), array( '&#91;', '&#58;//' ), $html );
}

function ekg_ge_text( string $text ): string {
	return nl2br( ekg_ge_harmlos( esc_html( $text ) ) );
}

function ekg_ge_karte( object $a, array $gebetet ): string {
	$ich   = in_array( $a->id, $gebetet, true );
	$knopf = $ich ? '<p class="gebetet">Danke, dass Sie mitgebetet haben. <button class="link" name="ekg_gebet_tun" value="zurueck">Zurücknehmen</button></p>' : '<button class="btn" name="ekg_gebet_tun" value="beten">Ich habe gebetet</button>';
	return '<li id="anliegen-' . $a->id . '"><p class="zeit">' . ekg_ge_vor( $a->online ) . '</p><blockquote>' . ekg_ge_text( $a->d['text'] ) . '</blockquote><div class="unten">'
		. ( 'sichtbar' === $a->dank ? '<div class="rueckmeldung"><strong>Nachricht vom Absender</strong>' . ekg_ge_text( $a->d['dank'] ) . '</div>' : '' )
		. ekg_ge_licht( $a->gebete ) . '<p class="klein">' . ekg_ge_menge( $a->gebete ) . '</p>'
		. '<form method="post" action="' . esc_url( ekg_ge_seite() ) . '" data-beten><input type="hidden" name="anliegen" value="' . $a->id . '">' . $knopf . '</form></div></li>';
}

function ekg_ge_liste(): string {
	$liste   = ekg_ge_sichtbare();
	$gebetet = ekg_ge_gebetet();
	$html    = '<div class="ekg-gebet zweispaltig"><div class="text">'
		. '<p>Lesen Sie ein Anliegen, beten Sie dafür in Ihren eigenen Worten und tippen Sie dann auf „Ich habe gebetet“. Wer das Anliegen geschickt hat, sieht: Da hat jemand an mich gedacht. Wer Sie sind, erfährt niemand.</p>'
		. '<p class="einstieg"><a class="btn" href="' . esc_url( ekg_ge_seite( 'schicken' ) ) . '">Eigenes Anliegen schicken</a><a class="btn zweit" href="' . esc_url( ekg_ge_seite( 'informieren' ) ) . '">Bei neuen Anliegen informiert werden</a></p>'
		. '<p class="sr-only" role="status" data-meldung></p>';
	if ( $liste ) {
		$html .= '<h2 class="sr-only">Aktuelle Anliegen</h2><ul class="anliegen">' . implode( '', array_map( static fn( object $a ): string => ekg_ge_karte( $a, $gebetet ), $liste ) ) . '</ul>'
			. '<p class="klein">Jedes Fenster steht für ein Gebet. Nach ' . ekg_ge_wochen_text() . ' löschen wir ein Anliegen.</p>';
	} else {
		$html .= '<p class="kasten">Zurzeit steht hier kein Anliegen. Schicken Sie gern das erste.</p>';
	}
	$gebet = trim( (string) ekg_ge_o( 'gebet' ) );
	return $html . '</div><aside class="seitenleiste">' . ( $gebet ? '<section class="kasten"><details><summary>Mir fehlen die Worte</summary><p>' . ekg_ge_text( $gebet ) . '</p></details></section>' : '' ) . ekg_ge_not() . '</aside></div>';
}
