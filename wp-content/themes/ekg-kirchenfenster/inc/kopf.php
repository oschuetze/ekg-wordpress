<?php
/** Kopf und Fuß: Logo, Menü als Scheiben, Titelscheibe mit Brotkrumen und Bereichslinks. */
defined( 'ABSPATH' ) || exit;

/** Menü eines Bereichs als Baum. */
function ekg_menue( string $bereich ): array {
	$orte   = get_nav_menu_locations();
	$punkte = empty( $orte[ $bereich ] ) ? array() : (array) wp_get_nav_menu_items( $orte[ $bereich ] );
	$baum   = array();
	foreach ( array_filter( $punkte ) as $p ) {
		$eintrag = array( 'titel' => $p->title, 'url' => $p->url, 'seite' => 'post_type' === $p->type ? (int) $p->object_id : 0, 'unter' => array() );
		if ( ! (int) $p->menu_item_parent ) {
			$baum[ $p->ID ] = $eintrag;
		} elseif ( isset( $baum[ (int) $p->menu_item_parent ] ) ) {
			$baum[ (int) $p->menu_item_parent ]['unter'][] = $eintrag;
		}
	}
	return array_values( $baum );
}

/** Adresse, die im Menü als aktuell gilt. Inhalte mit eigener Übersicht (Termine, Gemeindebrief, Jahreslosung) und Nachrichten zählen zu ihrer Übersicht. */
function ekg_aktuelle_url(): string {
	foreach ( get_post_types( array( 'public' => true, '_builtin' => false ) ) as $typ ) {
		$uebersicht = is_singular( $typ ) || is_post_type_archive( $typ ) ? get_post_type_archive_link( $typ ) : '';
		if ( $uebersicht ) {
			return $uebersicht;
		}
	}
	if ( is_singular( 'post' ) || is_home() || is_date() || is_category() || is_tag() ) {
		return (string) get_permalink( (int) get_option( 'page_for_posts' ) );
	}
	if ( is_singular( 'person' ) ) {
		$seite = get_page_by_path( 'ueber-uns/ansprechpartner' );
		return $seite ? get_permalink( $seite ) : '';
	}
	return is_page() ? (string) get_permalink( get_queried_object_id() ) : '';
}

function ekg_ist_aktuell( array $punkt ): bool {
	if ( $punkt['seite'] && is_page() && ( get_queried_object_id() === $punkt['seite'] || in_array( $punkt['seite'], get_post_ancestors( get_queried_object_id() ), true ) ) ) {
		// Die Startseite einer Kita ist Elternseite aller Kita-Seiten und wäre sonst immer markiert.
		return get_queried_object_id() === $punkt['seite'] || untrailingslashit( $punkt['url'] ) !== untrailingslashit( home_url( ekg_bereich_daten( ekg_bereich() )['startseite'] ) );
	}
	$hier = ekg_aktuelle_url();
	return $hier && untrailingslashit( $punkt['url'] ) === untrailingslashit( $hier );
}

/** Welcher Punkt im Untermenü ist hervorgehoben? Höchstens einer: die Seite selbst, sonst ihre Oberseite. */
function ekg_unter_aktuell( array $unter ): int|string|null {
	$treffer = array_filter( $unter, 'ekg_ist_aktuell' );
	$genau   = array_filter( $treffer, static fn( array $u ): bool => untrailingslashit( $u['url'] ) === untrailingslashit( ekg_aktuelle_url() ) || ( $u['seite'] && is_page( $u['seite'] ) ) );
	return array_key_first( $genau ?: $treffer );
}

function ekg_menue_html( array $baum ): string {
	$html = '<ul class="hauptnav">';
	foreach ( $baum as $i => $p ) {
		$aktiv = ekg_ist_aktuell( $p ) || array_filter( $p['unter'], 'ekg_ist_aktuell' );
		$genau = untrailingslashit( $p['url'] ) === untrailingslashit( ekg_aktuelle_url() );
		$html .= '<li' . ( $aktiv ? ' class="aktiv"' : '' ) . '><a href="' . esc_url( $p['url'] ) . '"' . ( $aktiv ? ' aria-current="' . ( $genau ? 'page' : 'true' ) . '"' : '' ) . '>' . esc_html( $p['titel'] ) . '</a>';
		if ( $p['unter'] ) {
			$html .= '<button type="button" class="aufklappen" aria-expanded="false" aria-controls="unter-' . $i . '"><span class="sr-only">Untermenü ' . esc_html( $p['titel'] ) . '</span></button><ul class="unter" id="unter-' . $i . '">';
			$hier  = ekg_unter_aktuell( $p['unter'] );
			foreach ( $p['unter'] as $k => $u ) {
				$html .= '<li><a href="' . esc_url( $u['url'] ) . '"' . ( $k === $hier ? ' aria-current="page"' : '' ) . '>' . esc_html( $u['titel'] ) . '</a></li>';
			}
			$html .= '</ul>';
		}
		$html .= '</li>';
	}
	return $html . '</ul>';
}

/** Unterseite einer Kita als Brotkrume, etwa „aktuelles“. Fehlt die Seite, bleibt die Liste leer. */
function ekg_kita_krume( string $startseite, string $name ): array {
	$seite = get_page_by_path( trim( $startseite, '/' ) . '/' . $name );
	return $seite && 'publish' === $seite->post_status ? array( array( get_the_title( $seite ), get_permalink( $seite ) ) ) : array();
}

/** Titel, Einleitung und Brotkrumen der aktuellen Seite. */
function ekg_titeldaten(): array {
	// Zusatz-Plugins liefern Titel, Einleitung und Brotkrumen für ihre eigenen Inhalte.
	$eigene = apply_filters( 'ekg_titeldaten', null );
	if ( is_array( $eigene ) ) {
		return $eigene;
	}
	// In den Kitas beginnt der Weg bei der Kita. Zur Kirchengemeinde führt der Link ganz oben im Kopf.
	$kita   = EKG_HAUPTBEREICH !== ekg_bereich();
	$d      = ekg_bereich_daten( ekg_bereich() );
	$wurzel = home_url( $kita ? $d['startseite'] : '/' );
	$start  = array( array( $kita ? $d['name'] : 'Start', $wurzel ) );
	$termine = array( 'Termine & Aktuelles', get_post_type_archive_link( 'veranstaltung' ) );
	$id     = get_queried_object_id();
	if ( is_search() ) {
		return array( 'Suche', '', $start );
	}
	if ( is_404() ) {
		return array( 'Seite nicht gefunden', '', $start );
	}
	if ( is_post_type_archive( 'veranstaltung' ) ) {
		return array( 'Kalender', 'Alle Termine der Gemeinde auf einen Blick.', $start );
	}
	if ( is_post_type_archive( 'jahreslosung' ) ) {
		return array( 'Jahreslosung', 'Ein Bibelwort, das uns durch das Jahr begleitet.', array_merge( $start, array( $termine ) ) );
	}
	if ( is_home() ) {
		return array( get_the_title( (int) get_option( 'page_for_posts' ) ), 'Nachrichten aus der Gemeinde.', $start );
	}
	if ( is_archive() ) {
		return array( wp_strip_all_tags( get_the_archive_title() ), '', $start );
	}
	$intro = is_page() && has_excerpt( $id ) ? get_the_excerpt( $id ) : '';
	if ( is_singular( 'post' ) ) {
		$intro = get_the_date( 'j. F Y', $id );
		$start = array_merge( $start, $kita ? ekg_kita_krume( $d['startseite'], 'aktuelles' ) : array( array( 'Aktuelles', get_permalink( (int) get_option( 'page_for_posts' ) ) ) ) );
	} elseif ( is_singular( 'veranstaltung' ) ) {
		$t     = ekg_termin_einzeln( $id );
		$intro = $t ? ekg_termin_zeit_lang( $t ) : '';
		$start = array_merge( $start, $kita ? ekg_kita_krume( $d['startseite'], 'aktuelles' ) : array( array( 'Kalender', get_post_type_archive_link( 'veranstaltung' ) ) ) );
	} elseif ( is_singular( 'jahreslosung' ) ) {
		$start[] = array( 'Jahreslosung', get_post_type_archive_link( 'jahreslosung' ) );
		return array( 'Jahreslosung ' . (int) get_post_meta( $id, 'ekg_jahr', true ), '', $start );
	} elseif ( is_singular( 'person' ) ) {
		$intro = (string) get_post_meta( $id, 'ekg_aufgabe', true );
		$seite = get_page_by_path( 'ueber-uns/ansprechpartner' );
		if ( $kita ) {
			$start = array_merge( $start, ekg_kita_krume( $d['startseite'], 'team' ) );
		} elseif ( $seite ) {
			$start[] = array( get_the_title( $seite ), get_permalink( $seite ) );
		}
	}
	if ( $kita && untrailingslashit( get_permalink( $id ) ) === untrailingslashit( $wurzel ) ) {
		return array( get_the_title( $id ), $intro, array() );   // Startseite der Kita: Es gibt keinen Weg zurück.
	}
	foreach ( array_reverse( get_post_ancestors( $id ) ) as $ober ) {
		if ( ! $kita || untrailingslashit( get_permalink( $ober ) ) !== untrailingslashit( $wurzel ) ) {
			$start[] = array( get_the_title( $ober ), get_permalink( $ober ) );
		}
	}
	return array( get_the_title( $id ), $intro, $start );
}

function ekg_titelscheibe( array $baum ): string {
	[ $titel, $intro, $krumen ] = ekg_titeldaten();
	$titel = html_entity_decode( $titel, ENT_QUOTES | ENT_HTML5, 'UTF-8' );
	$html  = '<div class="titelscheibe">';
	if ( $krumen ) {
		$html .= '<nav class="krumen" aria-label="Brotkrumen"><ol>';
		foreach ( $krumen as [ $name, $url ] ) {
			$html .= '<li><a href="' . esc_url( $url ) . '">' . esc_html( html_entity_decode( $name, ENT_QUOTES | ENT_HTML5, 'UTF-8' ) ) . '</a></li>';
		}
		$html .= '<li aria-current="page">' . esc_html( $titel ) . '</li></ol></nav>';
	}
	$html .= '<div><h1>' . esc_html( $titel ) . '</h1>' . ( $intro ? '<p class="intro">' . esc_html( $intro ) . '</p>' : '' ) . '</div>';
	// Rechts stehen die Nachbarseiten aus dem Menü. Lange Listen werden zweispaltig.
	foreach ( $baum as $p ) {
		if ( $p['unter'] && ( ekg_ist_aktuell( $p ) || array_filter( $p['unter'], 'ekg_ist_aktuell' ) ) ) {
			$html .= '<nav class="bereich' . ( count( $p['unter'] ) > 5 ? ' lang' : '' ) . '" aria-label="' . esc_attr( $p['titel'] ) . '">';
			$hier  = ekg_unter_aktuell( $p['unter'] );
			foreach ( $p['unter'] as $k => $u ) {
				$html .= '<a href="' . esc_url( $u['url'] ) . '"' . ( $k === $hier ? ' aria-current="page"' : '' ) . '>' . esc_html( $u['titel'] ) . '</a>';
			}
			$html .= '</nav>';
			break;
		}
	}
	return $html . '</div>';
}

add_action( 'init', static function (): void {
	ekg_block( 'kopf', 'Kopf der Website', 'Logo, Menü und Titel. Richtet sich nach dem Bereich der Seite.', 'admin-home', array(), static function (): string {
		$bereich = ekg_bereich();
		$kita    = EKG_HAUPTBEREICH !== $bereich;
		$baum    = ekg_menue( $bereich );
		$html    = '<div class="logoleiste"><div class="wrap">';
		if ( $kita ) {
			$d     = ekg_bereich_daten( $bereich );
			$html .= '<a class="kita-name" href="' . esc_url( home_url( $d['startseite'] ) ) . '">' . ( ( function_exists( 'ekg_bereich_logo_html' ) ? ekg_bereich_logo_html( $bereich, 'eager' ) : '' ) ?: '<span class="kita-marke" aria-hidden="true"></span>' ) . '<span>' . esc_html( $d['name'] ) . '<small>' . esc_html( ekg_profil( 'kurzname' ) ) . '</small></span></a>';
			$hilfe = array( array( 'Zur Kirchengemeinde', home_url( '/' ) ), array( 'Suche', home_url( '/?s=' ) ) );
		} else {
			$html .= '<a href="' . esc_url( home_url( '/' ) ) . '">' . ekg_logo_html( ', Startseite' ) . '</a>';
			$hilfe = array( array( 'Neu hier?', home_url( '/neu-hier/' ) ), array( 'Suche', home_url( '/?s=' ) ), array( 'A–Z', home_url( '/a-z/' ) ), array( 'Kontakt', home_url( '/kontakt/' ) ) );
		}
		$html .= '<nav class="hilfe" aria-label="Schnellzugriff">';
		foreach ( $hilfe as [ $name, $url ] ) {
			$html .= '<a href="' . esc_url( $url ) . '"' . ( ( is_page() && untrailingslashit( $url ) === untrailingslashit( get_permalink() ) ) || ( is_search() && 'Suche' === $name ) ? ' aria-current="page"' : '' ) . ( 'Suche' === $name ? ' class="nur-schmal"' : '' ) . '>' . $name . '</a>';
		}
		$html .= '</nav><form role="search" class="kopfsuche" method="get" action="' . esc_url( home_url( '/' ) ) . '"><input type="search" name="s" aria-label="Suchwort" placeholder="Suchwort" value="' . ( is_search() ? esc_attr( get_search_query( false ) ) : '' ) . '"><button type="submit">Suchen</button></form></div></div>';
		$menue = '<nav class="hauptmenue" aria-label="Hauptmenü"><button type="button" class="menueknopf" aria-expanded="false" aria-controls="menue"><span class="wenn-zu">Menü</span><span class="wenn-offen">Menü schließen</span></button><div id="menue" class="menue-inhalt">' . ekg_menue_html( $baum ) . '</div></nav>';
		$html .= '<div class="menueleiste"><div class="wrap">' . $menue . '</div></div>';
		if ( is_front_page() ) {
			return $html;
		}
		return $html . '<div class="seitenkopf"><div class="wrap">' . ekg_titelscheibe( $baum ) . '</div></div>';
	}, 'vorlage' );

	ekg_block( 'fuss', 'Fuß der Website', 'Kontakt, Öffnungszeiten und Pflichtlinks.', 'align-full-width', array(), static function (): string {
		$bereich = ekg_bereich();
		$d       = ekg_bereich_daten( $bereich );
		$html    = ekg_abkuerzungen_html() . '<div class="fuss"><div class="wrap fuss-spalten"><section><h2>' . ( EKG_HAUPTBEREICH === $bereich ? 'Gemeindebüro' : esc_html( $d['name'] ) ) . '</h2>' . ekg_kontakt_html( $bereich ) . '<p><a href="' . esc_url( home_url( EKG_HAUPTBEREICH === $bereich ? '/kontakt/#anfahrt' : $d['startseite'] . 'kontakt/' ) ) . '">' . ( EKG_HAUPTBEREICH === $bereich ? 'Anfahrt' : 'Anmeldung & Kontakt' ) . '</a></p></section>';
		$zeiten  = ekg_oeffnungszeiten_html( $bereich );
		$plan    = $zeiten && EKG_HAUPTBEREICH !== $bereich && ekg_schliesszeiten( $bereich ) ? '<p><a href="' . esc_url( home_url( $d['startseite'] . 'kontakt/#schliesszeiten' ) ) . '">Schließzeiten im Überblick</a></p>' : '';
		$html   .= $zeiten ? '<section><h2>Öffnungszeiten</h2>' . $zeiten . $plan . '</section>' : '';
		$spalte  = static function ( string $titel, array $links ): string {
			$h = '<section><h2>' . $titel . '</h2><ul>';
			foreach ( $links as $name => $url ) {
				$h .= '<li><a href="' . esc_url( str_starts_with( $url, '/' ) ? home_url( $url ) : $url ) . '">' . esc_html( $name ) . '</a></li>';
			}
			return $h . '</ul></section>';
		};
		$html .= $spalte( 'Schnell gefunden', array( 'Kontakt' => '/kontakt/', 'Kalender' => '/termine/', 'A–Z' => '/a-z/', 'Für Mitarbeitende' => '/mitarbeitende/', 'Fehler gefunden? Schreiben Sie uns' => '/kontakt/' ) );
		$kitas = array();
		foreach ( ekg_weitere_bereiche() as $slug => $name ) {
			$kitas[ $name ] = ekg_bereich_daten( $slug )['startseite'];
		}
		$kanaele = EKG_HAUPTBEREICH === $bereich ? ekg_kanaele_html() : '';
		$letzte  = ( $kitas ? $spalte( 'Unsere Kitas', $kitas ) : '' ) . ( $kanaele ? '<section><h2>Folgen Sie uns</h2>' . $kanaele . '</section>' : '' );
		$html   .= $letzte ? '<div>' . $letzte . '</div>' : '';
		return $html . '</div><div class="wrap fuss-unten"><p><strong>' . esc_html( ekg_profil( 'name' ) ) . '</strong></p><p><a href="' . esc_url( home_url( '/impressum/' ) ) . '">Impressum</a> · <a href="' . esc_url( home_url( '/datenschutz/' ) ) . '">Datenschutz</a> · <a href="' . esc_url( home_url( '/barrierefreiheit/' ) ) . '">Barrierefreiheit</a> · ' . ( is_user_logged_in() ? '<a href="' . esc_url( wp_logout_url( home_url( '/' ) ) ) . '">Abmelden</a>' : '<a href="' . esc_url( wp_login_url( home_url( '/' ) ) ) . '" rel="nofollow">Anmelden</a>' ) . '</p></div></div>';
	}, 'vorlage' );
}, 11 );

/** Ist der Kopf in Bearbeitung, gibt es keine aufgerufene Seite. Dann zeigt der Editor den Rahmen der Kirchengemeinde. */
add_filter( 'body_class', static function ( array $k ): array {
	return is_front_page() ? array_merge( $k, array( 'ist-start' ) ) : $k;
} );
