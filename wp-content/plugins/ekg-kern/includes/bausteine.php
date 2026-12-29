<?php
/**
 * Bausteine: Zusatz-Plugins melden hier ihre Seite und ihren Menüpunkt an (Filter „ekg_bausteine“).
 * Beides entsteht genau einmal, sobald die Grundstruktur steht. Was danach geändert oder gelöscht wird, bleibt so.
 */
defined( 'ABSPATH' ) || exit;

const EKG_PLATZHALTER = '<!-- wp:paragraph --><p><span class="platzhalter">Text folgt mit dem Umzug der alten Inhalte.</span></p><!-- /wp:paragraph -->';

/**
 * Schlüssel => [
 *   'seite' => [ 'pfad' => 'predigten', 'titel' => '…', 'text' => 'Kurztext', 'inhalt' => 'Blöcke' ],
 *   'menue' => [ 'unter' => Pfad des Hauptpunkts, 'ziel' => '/gemeindebrief/', 'titel' => '…' ],
 * ]
 */
function ekg_bausteine(): array {
	return array_filter( (array) apply_filters( 'ekg_bausteine', array() ), 'is_array' );
}

/** Legt die Seite an. Gibt es sie schon, wird nur ein unberührter Platzhalter ersetzt. */
function ekg_baustein_seite( array $s ): int {
	$pfad = trim( (string) $s['pfad'], '/' );
	$da   = get_page_by_path( $pfad );
	if ( $da ) {
		if ( trim( $da->post_content ) === EKG_PLATZHALTER ) {
			wp_update_post( wp_slash( array( 'ID' => $da->ID, 'post_content' => $s['inhalt'], 'post_excerpt' => $da->post_excerpt ?: $s['text'] ) ) );
		}
		return $da->ID;
	}
	$ober = dirname( $pfad );
	$ober = '.' === $ober ? null : get_page_by_path( $ober );
	return (int) wp_insert_post( wp_slash( array(
		'post_type'    => 'page',
		'post_status'  => 'publish',
		'post_title'   => $s['titel'],
		'post_name'    => basename( $pfad ),
		'post_excerpt' => $s['text'],
		'post_content' => $s['inhalt'],
		'post_parent'  => $ober ? $ober->ID : 0,
	) ) );
}

/** Pfad eines Menüpunkts ohne Domain, damit sich Ziele vergleichen lassen. */
function ekg_menuepfad( string $url ): string {
	return trim( (string) wp_parse_url( $url, PHP_URL_PATH ), '/' );
}

/** Hängt einen Punkt an das Hauptmenü der Kirchengemeinde, wenn es das Ziel dort noch nicht gibt. */
function ekg_baustein_menue( array $m, int $seite ): void {
	$menue = (int) ( get_nav_menu_locations()[ EKG_HAUPTBEREICH ] ?? 0 );
	$url   = $seite ? (string) get_permalink( $seite ) : home_url( $m['ziel'] );
	$ober  = 0;
	foreach ( $menue ? (array) wp_get_nav_menu_items( $menue ) : array() as $p ) {
		if ( ekg_menuepfad( $p->url ) === ekg_menuepfad( $url ) ) {
			return;
		}
		if ( ! $p->menu_item_parent && ekg_menuepfad( $p->url ) === ekg_menuepfad( home_url( $m['unter'] ) ) ) {
			$ober = (int) $p->ID;
		}
	}
	if ( $ober ) {
		wp_update_nav_menu_item( $menue, 0, wp_slash( array( 'menu-item-status' => 'publish', 'menu-item-parent-id' => $ober, 'menu-item-title' => $m['titel'] ) + ( $seite
			? array( 'menu-item-type' => 'post_type', 'menu-item-object' => 'page', 'menu-item-object-id' => $seite )
			: array( 'menu-item-type' => 'custom', 'menu-item-url' => $url ) ) ) );
	}
}

/** Setzt „Start“ an den Anfang des Hauptmenüs, genau einmal. Führt schon ein Punkt zur Startseite, bleibt das Menü, wie es ist. */
function ekg_menue_start_ergaenzen(): void {
	$menue = (int) ( get_nav_menu_locations()[ EKG_HAUPTBEREICH ] ?? 0 );
	$seite = (int) get_option( 'page_on_front' );
	if ( ! $menue || ! $seite || get_option( 'ekg_menue_start' ) ) {
		return;
	}
	update_option( 'ekg_menue_start', 1 );   // zuerst merken: Wer den Punkt löscht, bekommt ihn nicht wieder
	foreach ( (array) wp_get_nav_menu_items( $menue ) as $p ) {
		if ( untrailingslashit( $p->url ) === untrailingslashit( home_url() ) || ( 'post_type' === $p->type && (int) $p->object_id === $seite ) ) {
			return;
		}
	}
	$punkt = wp_update_nav_menu_item( $menue, 0, array( 'menu-item-status' => 'publish', 'menu-item-type' => 'post_type', 'menu-item-object' => 'page', 'menu-item-object-id' => $seite, 'menu-item-title' => 'Start' ) );
	if ( ! is_wp_error( $punkt ) ) {
		wp_update_post( array( 'ID' => $punkt, 'menu_order' => -1 ) );   // vor alle anderen, ohne sie zu verändern (WordPress zählt ab 0)
	}
}

function ekg_bausteine_einrichten(): void {
	ekg_menue_start_ergaenzen();
	$fertig = (array) get_option( 'ekg_bausteine', array() );
	$offen  = array_diff_key( ekg_bausteine(), $fertig );
	if ( ! $offen || empty( get_nav_menu_locations()[ EKG_HAUPTBEREICH ] ) ) {
		return;   // Ohne Grundstruktur warten: Sie ruft diese Funktion am Ende selbst auf.
	}
	foreach ( $offen as $schluessel => $b ) {
		$fertig[ $schluessel ] = 1;
		update_option( 'ekg_bausteine', $fertig );   // zuerst merken, damit ein zweiter Aufruf nichts doppelt anlegt
		$seite = empty( $b['seite'] ) ? 0 : ekg_baustein_seite( $b['seite'] );
		if ( ! empty( $b['menue'] ) ) {
			ekg_baustein_menue( $b['menue'], $seite );
		}
	}
	delete_option( 'rewrite_rules' );
}
add_action( 'admin_init', static function (): void {
	if ( ! wp_doing_ajax() && current_user_can( 'manage_options' ) ) {
		ekg_bausteine_einrichten();
	}
} );

/**
 * Startwerte eines Zusatz-Plugins aus dem Gemeinde-Plugin, genau einmal je Feld.
 *
 * @return array Option mit den ergänzten Werten
 */
function ekg_abschnitt_startwerte( string $option, string $abschnitt, array $felder ): array {
	$werte  = (array) get_option( $option, array() );
	$start  = (array) ( ekg_gemeinde()[ $abschnitt ] ?? array() );
	$merker = (array) get_option( 'ekg_abschnitt_startwerte', array() );
	$neu    = false;
	foreach ( $felder as $feld ) {
		$wert = $start[ $feld ] ?? '';
		if ( ! is_scalar( $wert ) || '' === trim( (string) $wert ) || isset( $merker[ $abschnitt . '.' . $feld ] ) ) {
			continue;
		}
		$merker[ $abschnitt . '.' . $feld ] = 1;
		$neu                                = true;
		if ( empty( $werte[ $feld ] ) ) {
			$werte[ $feld ] = sanitize_textarea_field( (string) $wert );
		}
	}
	if ( $neu ) {
		update_option( $option, $werte, false );
		update_option( 'ekg_abschnitt_startwerte', $merker );
	}
	return $werte;
}
