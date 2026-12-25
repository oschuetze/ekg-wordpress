<?php
/**
 * Grundstruktur: Seiten, Funktionen und Menüs. Abweichende Seiten und ein eigenes Menü liefert das Gemeinde-Plugin.
 * Texte, die noch fehlen, sind als rosa Platzhalter markiert. Vorhandenes bleibt unverändert.
 */
defined( 'ABSPATH' ) || exit;

/** Überschrift und Karte am Ende der Kontaktseite eines weiteren Bereichs. */
const EKG_ANFAHRT = '<!-- wp:heading {"anchor":"anfahrt"} --><h2 class="wp-block-heading" id="anfahrt">Anfahrt</h2><!-- /wp:heading --><!-- wp:ekg/karte /-->';

/** Pfad => [Titel, Kurztext, Blöcke]. Kurztext leer = keiner. */
function ekg_struktur_seiten(): array {
	$platz = EKG_PLATZHALTER;
	$block = static fn( string $name, array $attr = array() ): string => '<!-- wp:ekg/' . $name . ( $attr ? ' ' . wp_json_encode( $attr, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ) : '' ) . ' /-->';
	$h2    = static fn( string $t, string $anker = '' ): string => '<!-- wp:heading' . ( $anker ? ' {"anchor":"' . $anker . '"}' : '' ) . ' --><h2 class="wp-block-heading"' . ( $anker ? ' id="' . $anker . '"' : '' ) . '>' . $t . '</h2><!-- /wp:heading -->';
	$unter = $block( 'unterseiten' );

	$kita = static fn( string $basis, string $empfaenger ): array => array(
		$basis . '/unsere-kita'  => array( 'Unsere Kita', '', $platz ),
		$basis . '/team'         => array( 'Team', '', $block( 'personen' ) ),
		$basis . '/aktuelles'    => array( 'Aktuelles & Termine', '', $h2( 'Termine' ) . $block( 'kalender' ) . $block( 'kalender-abo' ) . $h2( 'Nachrichten' ) . $block( 'nachrichten' ) ),
		$basis . '/kontakt'      => array( 'Anmeldung & Kontakt', '', $h2( 'So erreichen Sie uns' ) . $block( 'kontaktdaten' ) . $h2( 'Öffnungszeiten' ) . $block( 'oeffnungszeiten' ) . $block( 'kontaktformular', array( 'empfaenger' => $empfaenger ) ) . EKG_ANFAHRT ),
	);

	$seiten = array(
		'start'                               => array( 'Startseite', '', '' ),
		'aktuelles'                           => array( 'Aktuelles', '', '' ),
		'gottesdienste'                       => array( 'Gottesdienste', 'Wann wir Gottesdienst feiern und was Sie dabei erwartet.', $block( 'naechster-gottesdienst' ) . $h2( 'Weitere Gottesdienste' ) . $block( 'terminliste', array( 'art' => 'gottesdienst', 'ohne_naechsten' => true, 'anzahl' => 8 ) ) . $h2( 'Mehr zum Thema' ) . $unter ),
		'gottesdienste/formen'                => array( 'Gottesdienstformen', 'Welche Gottesdienste es bei uns gibt und was sie unterscheidet.', $platz ),
		'gottesdienste/abendmahl'             => array( 'Abendmahl', 'Wie wir Abendmahl feiern und wer eingeladen ist.', $platz ),
		'gottesdienste/kirche-im-gruenen'     => array( 'Kirche im Grünen', 'Gottesdienste unter freiem Himmel.', $platz ),
		'gemeindeleben'                       => array( 'Gemeindeleben', 'Gruppen und Kreise für jedes Alter.', $unter ),
		'gemeindeleben/kinder-familien'       => array( 'Kinder & Familien', 'Angebote für Kinder und ihre Familien.', $platz ),
		'gemeindeleben/jugend'                => array( 'Jugend', 'Treffpunkte und Freizeiten für Jugendliche.', $platz ),
		'gemeindeleben/erwachsene'            => array( 'Erwachsene', 'Kreise und Treffen für Erwachsene.', $platz ),
		'gemeindeleben/senioren'              => array( 'Senioren', 'Begegnung und Gemeinschaft im Alter.', $platz ),
		'gemeindeleben/musik'                 => array( 'Musik', 'Mitsingen, mitspielen oder einfach zuhören.', $platz ),
		'gemeindeleben/feste'                 => array( 'Feste im Jahr', 'Was wir im Lauf des Kirchenjahres feiern.', $platz ),
		'mitmachen'                           => array( 'Mitmachen & Ehrenamt', '', $platz ),
		'kitas'                               => array( 'Unsere Kitas', 'Einrichtungen unter dem Dach der Kirchengemeinde.', $block( 'kita-kacheln' ) ),
		'lebensfeste'                         => array( 'Lebensfeste & Hilfe', 'Was steht bei Ihnen an? Wir begleiten Sie.', $unter ),
		'lebensfeste/taufe'                   => array( 'Taufe', 'Von der Anmeldung bis zum Tauftag.', $platz ),
		'lebensfeste/konfirmation'            => array( 'Konfirmation', 'Der Weg zur Konfirmation für Jugendliche und Eltern.', $platz ),
		'lebensfeste/trauung'                 => array( 'Trauung', 'Kirchlich heiraten: So bereiten wir es gemeinsam vor.', $platz ),
		'lebensfeste/bestattung'              => array( 'Bestattung', 'Was bei einem Trauerfall zu tun ist und wer Sie begleitet.', $platz ),
		'lebensfeste/kircheneintritt'         => array( 'Kircheneintritt', 'So werden Sie Mitglied der evangelischen Kirche.', $platz ),
		'hilfe'                               => array( 'Hilfsangebote', 'Wo Sie Unterstützung finden, auf einen Blick.', $unter ),
		'hilfe/seelsorge'                     => array( 'Seelsorge', 'Jemand hört Ihnen zu, vertraulich.', $platz ),
		'hilfe/diakonie'                      => array( 'Diakonie', 'Beratung und Hilfe in schwierigen Lagen.', $platz ),
		'hilfe/nachbarschaftshilfe'           => array( 'Nachbarschaftshilfe', 'Unterstützung im Alltag zu Hause.', $platz ),
		'hilfe/besuchsdienst'                 => array( 'Besuchsdienst', 'Besuche von Mensch zu Mensch.', $platz ),
		'ueber-uns'                           => array( 'Über uns', 'Menschen, Räume und Geschichte der Gemeinde.', $unter ),
		'ueber-uns/ansprechpartner'           => array( 'Ansprechpartner', 'Wer wofür zuständig ist und wie Sie uns erreichen.', $block( 'personen' ) ),
		'ueber-uns/gemeindebuero'             => array( 'Gemeindebüro', 'Öffnungszeiten, Telefon und Adresse.', $h2( 'Öffnungszeiten' ) . $block( 'oeffnungszeiten' ) . $h2( 'Kontakt' ) . $block( 'kontaktdaten' ) . $block( 'personen', array( 'funktion' => 'gemeindebuero' ) ) ),
		'ueber-uns/kirchengemeinderat'        => array( 'Kirchengemeinderat', 'Wer die Gemeinde leitet.', $block( 'personen', array( 'funktion' => 'kirchengemeinderat' ) ) ),
		'ueber-uns/kirche'                    => array( 'Kirche & Räume', 'Unsere Kirche und die Räume der Gemeinde.', $platz ),
		'ueber-uns/geschichte'                => array( 'Geschichte', 'Die Geschichte der Kirche und der Gemeinde.', $platz ),
		'ueber-uns/partner'                   => array( 'Kirchenbezirk & Partner', 'Mit wem wir verbunden sind.', $platz ),
		'ueber-uns/stellenangebote'           => array( 'Stellenangebote', 'Offene Stellen in der Gemeinde.', $platz ),
		'spenden'                             => array( 'Spenden', '', $platz ),
		'neu-hier'                            => array( 'Neu hier?', 'Das Wichtigste für Ihren ersten Besuch.', $block( 'naechster-gottesdienst' ) . $platz ),
		'kontakt'                             => array( 'Kontakt & Anfahrt', 'So erreichen Sie die Kirchengemeinde.', $h2( 'Gemeindebüro' ) . $block( 'kontaktdaten' ) . $block( 'oeffnungszeiten' ) . $block( 'kontaktformular', array( 'empfaenger' => 'gemeinde' ) ) . EKG_ANFAHRT ),
		'mitarbeitende'                       => array( 'Für Mitarbeitende', 'Unterlagen und Hinweise für Haupt- und Ehrenamtliche.', $platz ),
		'a-z'                                 => array( 'A–Z', 'Alle Seiten auf einen Blick.', $block( 'a-z' ) ),
		'impressum'                           => array( 'Impressum', '', $platz ),
		'datenschutz'                         => array( 'Datenschutz', '', $platz ),
		'barrierefreiheit'                    => array( 'Barrierefreiheit', '', $platz ),
	);
	foreach ( ekg_weitere_bereiche() as $slug => $name ) {
		$basis   = trim( ekg_bereich_daten( $slug )['startseite'], '/' );
		$seiten += array( $basis => array( $name, '', $platz . $block( 'terminleiste' ) . $block( 'besondere-termine' ) . $h2( 'Aktuelles' ) . $block( 'nachrichten', array( 'anzahl' => 3 ) ), $slug ) ) + $kita( $basis, $slug );
	}
	if ( ! ekg_weitere_bereiche() ) {
		unset( $seiten['kitas'] );
	}

	// Abweichungen aus dem Gemeinde-Plugin: false lässt eine Seite weg, sonst gelten Titel, Text und Inhalt von dort.
	foreach ( (array) ( ekg_gemeinde()['seiten'] ?? array() ) as $pfad => $e ) {
		$pfad = implode( '/', array_map( 'sanitize_title', explode( '/', trim( (string) $pfad, '/' ) ) ) );
		if ( ! is_array( $e ) ) {
			unset( $seiten[ $pfad ] );
			continue;
		}
		$alt  = $seiten[ $pfad ] ?? array( basename( $pfad ), '', $platz );
		$neu  = array( sanitize_text_field( $e['titel'] ?? $alt[0] ), sanitize_text_field( $e['text'] ?? $alt[1] ), wp_kses_post( $e['inhalt'] ?? $alt[2] ) ) + $alt;
		$nach = isset( $seiten[ $pfad ] ) ? false : array_search( $e['nach'] ?? '', array_keys( $seiten ), true );
		if ( false === $nach ) {
			$seiten[ $pfad ] = $neu;
		} else {
			$seiten = array_slice( $seiten, 0, $nach + 1, true ) + array( $pfad => $neu ) + $seiten;
		}
	}
	return $seiten;
}

function ekg_struktur_menues(): array {
	$kita = static fn( string $b ): array => array( $b . '|Start' => array(), $b . '/unsere-kita' => array(), $b . '/team' => array(), $b . '/aktuelles' => array(), $b . '/kontakt' => array() );
	$menues = array(
		'kirchengemeinde' => array( 'Hauptmenü Kirchengemeinde', array(
			'gottesdienste' => array( 'gottesdienste/formen', 'gottesdienste/abendmahl', 'gottesdienste/kirche-im-gruenen' ),
			'/termine/|Termine & Aktuelles' => array( '/termine/|Kalender', 'aktuelles', '/jahreslosung/|Jahreslosung' ),
			'gemeindeleben' => array( 'gemeindeleben/kinder-familien', 'gemeindeleben/jugend', 'gemeindeleben/erwachsene', 'gemeindeleben/senioren', 'gemeindeleben/musik', 'gemeindeleben/feste', 'mitmachen', ...( ekg_weitere_bereiche() ? array( 'kitas' ) : array() ) ),
			'lebensfeste'   => array( 'lebensfeste/taufe', 'lebensfeste/konfirmation', 'lebensfeste/trauung', 'lebensfeste/bestattung', 'lebensfeste/kircheneintritt', 'hilfe/seelsorge', 'hilfe' ),
			'ueber-uns'     => array( 'ueber-uns/ansprechpartner', 'ueber-uns/gemeindebuero', 'ueber-uns/kirchengemeinderat', 'ueber-uns/kirche', 'ueber-uns/geschichte', 'ueber-uns/partner', 'ueber-uns/stellenangebote', 'kontakt' ),
			'spenden'       => array(),
		) ),
	);
	$eigenes = (array) ( ekg_gemeinde()['menue'] ?? array() );
	if ( $eigenes ) {
		$punkt = static fn( $m ): string => is_array( $m ) ? ( $m['ziel'] ?? '' ) . ( empty( $m['titel'] ) ? '' : '|' . $m['titel'] ) : (string) $m;
		$baum  = array();
		foreach ( $eigenes as $m ) {
			$baum[ $punkt( $m ) ] = array_map( $punkt, (array) ( is_array( $m ) ? $m['unter'] ?? array() : array() ) );
		}
		$menues[ EKG_HAUPTBEREICH ][1] = $baum;
	}
	foreach ( ekg_weitere_bereiche() as $slug => $name ) {
		$menues[ $slug ] = array( 'Menü ' . $name, $kita( trim( ekg_bereich_daten( $slug )['startseite'], '/' ) ) );
	}
	return $menues;
}

function ekg_struktur_anlegen(): array {
	ekg_startwerte_uebernehmen();
	ekg_bereiche_anlegen();
	foreach ( array( 'pfarramt' => 'Pfarramt', 'gemeindebuero' => 'Gemeindebüro', 'kirchengemeinderat' => 'Kirchengemeinderat', 'jugendreferent' => 'Jugendreferent', 'mesnerdienst' => 'Mesnerdienst', 'hausmeister' => 'Hausmeister', 'kita-leitung' => 'Kita-Leitung', 'kita-team' => 'Kita-Team' ) as $slug => $name ) {
		if ( ! term_exists( $slug, 'funktion' ) ) {
			wp_insert_term( $name, 'funktion', array( 'slug' => $slug ) );
		}
	}
	$ids       = array();
	$neu       = 0;
	$seiten    = ekg_struktur_seiten();
	$rang      = 0;
	foreach ( $seiten as $pfad => $s ) {
		$vorhanden = get_page_by_path( $pfad );
		if ( $vorhanden ) {
			$ids[ $pfad ] = $vorhanden->ID;
			continue;
		}
		$ober = dirname( $pfad );
		$id   = wp_insert_post( wp_slash( array(
			'post_type'    => 'page',
			'post_status'  => 'publish',
			'post_title'   => $s[0],
			'post_name'    => basename( $pfad ),
			'post_excerpt' => $s[1],
			'post_content' => $s[2],
			'post_parent'  => '.' === $ober ? 0 : ( $ids[ $ober ] ?? 0 ),
			'menu_order'   => ++$rang,
			'tax_input'    => array(),
		) ), true );
		if ( ! is_wp_error( $id ) ) {
			$ids[ $pfad ] = $id;
			++$neu;
			if ( isset( $s[3] ) ) {
				wp_set_object_terms( $id, $s[3], 'bereich' );
			}
		}
	}
	// Unterseiten der Kitas erben den Bereich.
	foreach ( $ids as $pfad => $id ) {
		$ober = strtok( $pfad, '/' );
		if ( isset( $seiten[ $ober ][3] ) ) {
			wp_set_object_terms( $id, $seiten[ $ober ][3], 'bereich' );
		}
	}
	if ( 'page' !== get_option( 'show_on_front' ) ) {
		update_option( 'show_on_front', 'page' );
		update_option( 'page_on_front', $ids['start'] );
		update_option( 'page_for_posts', $ids['aktuelles'] );
	}
	$orte = (array) get_theme_mod( 'nav_menu_locations', array() );
	foreach ( ekg_struktur_menues() as $ort => [ $name, $punkte ] ) {
		if ( wp_get_nav_menu_object( $name ) || ( ! empty( $orte[ $ort ] ) && wp_get_nav_menu_object( $orte[ $ort ] ) ) ) {
			continue;
		}
		$menue = wp_create_nav_menu( $name );
		if ( is_wp_error( $menue ) ) {
			continue;
		}
		$anlegen = static function ( string $ziel, int $ober ) use ( $menue, $ids ): int {
			[ $pfad, $titel ] = array_pad( explode( '|', $ziel, 2 ), 2, '' );
			$daten            = array( 'menu-item-status' => 'publish', 'menu-item-parent-id' => $ober );
			$daten           += isset( $ids[ $pfad ] )
				? array( 'menu-item-type' => 'post_type', 'menu-item-object' => 'page', 'menu-item-object-id' => $ids[ $pfad ], 'menu-item-title' => $titel )
				: array( 'menu-item-type' => 'custom', 'menu-item-url' => preg_match( '~^https?://~', $pfad ) ? $pfad : home_url( $pfad ), 'menu-item-title' => $titel );
			return (int) wp_update_nav_menu_item( $menue, 0, wp_slash( $daten ) );
		};
		foreach ( $punkte as $ziel => $unter ) {
			$oben = $anlegen( $ziel, 0 );
			foreach ( $unter as $u ) {
				$anlegen( $u, $oben );
			}
		}
		$orte[ $ort ] = $menue;
	}
	set_theme_mod( 'nav_menu_locations', $orte );

	// Adressen der Nachrichten: /aktuelles/2027/titel/. Eine eigene, bewusst gewählte Einstellung bleibt.
	global $wp_rewrite;
	if ( in_array( get_option( 'permalink_structure' ), array( '', '/%year%/%monthnum%/%day%/%postname%/', '/index.php/%year%/%monthnum%/%day%/%postname%/' ), true ) ) {
		$wp_rewrite->set_permalink_structure( '/aktuelles/%year%/%postname%/' );
	}
	if ( in_array( get_option( 'timezone_string' ), array( '', 'UTC' ), true ) ) {
		update_option( 'timezone_string', 'Europe/Berlin' );
	}
	ekg_bausteine_einrichten();
	delete_option( 'rewrite_rules' );   // Der nächste Aufruf baut die Regeln neu auf. In diesem kennen die Inhaltstypen die neue Adressform noch nicht.
	return array( 'neu' => $neu, 'seiten' => count( $ids ) );
}

/**
 * Bis 0.14 hatten die Kontaktseiten der weiteren Bereiche keine Karte. Sie kommt einmal je Bereich dazu,
 * aber nur, wenn die Seite noch genau so aussieht, wie sie angelegt wurde. Bearbeitete Seiten bleiben unverändert.
 */
function ekg_anfahrt_nachtragen(): void {
	$fertig = (array) get_option( 'ekg_anfahrt', array() );
	$offen  = array_diff_key( ekg_weitere_bereiche(), $fertig );
	if ( ! $offen ) {
		return;
	}
	update_option( 'ekg_anfahrt', $fertig + array_fill_keys( array_keys( $offen ), 1 ) );
	$seiten = ekg_struktur_seiten();
	$glatt  = static fn( string $t ): string => (string) preg_replace( '/\s+/', '', $t );
	foreach ( array_keys( $offen ) as $slug ) {
		$pfad = trim( ekg_bereich_daten( $slug )['startseite'], '/' ) . '/kontakt';
		$neu  = (string) ( $seiten[ $pfad ][2] ?? '' );
		$da   = get_page_by_path( $pfad );
		if ( $da && str_ends_with( $neu, EKG_ANFAHRT ) && $glatt( $da->post_content ) === $glatt( substr( $neu, 0, -strlen( EKG_ANFAHRT ) ) ) ) {
			wp_update_post( wp_slash( array( 'ID' => $da->ID, 'post_content' => $neu ) ) );
		}
	}
}
add_action( 'admin_init', static function (): void {
	if ( ! wp_doing_ajax() && current_user_can( 'manage_options' ) ) {
		ekg_anfahrt_nachtragen();
	}
} );

if ( defined( 'WP_CLI' ) && WP_CLI ) {
	WP_CLI::add_command( 'ekg struktur', static function (): void {
		$e = ekg_struktur_anlegen();
		WP_CLI::success( $e['neu'] . ' Seiten neu, ' . $e['seiten'] . ' insgesamt.' );
	} );
}
