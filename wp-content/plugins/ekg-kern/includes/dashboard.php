<?php
/**
 * Eigene Kästen auf dem Dashboard. Jede Person sieht nur, was sie auch in der Verwaltung öffnen darf, und kann jeden Kasten
 * wie die von WordPress unter „Ansicht anpassen“ ausblenden.
 *
 * Plugins ergänzen ihre Kästen über den Filter „ekg_dashboard“. Fehlt ein Plugin, fehlt auch sein Kasten.
 */
defined( 'ABSPATH' ) || exit;

/**
 * Kästen für die angemeldete Person, in der Reihenfolge der Vorgabe.
 *
 * titel: Überschrift. darf: Sieht die angemeldete Person ihn? inhalt: Funktion, die den Inhalt ausgibt.
 * spalte: normal | side | column3 | column4. Wer die Kästen selbst verschoben hat, behält die eigene Anordnung.
 *
 * @return array<string, array{titel:string, darf:bool, inhalt:callable, spalte:string}>
 */
function ekg_dashboard_kaesten(): array {
	$kaesten = (array) apply_filters( 'ekg_dashboard', array(
		'schnellzugriff'   => array( 'titel' => 'Schnellzugriff', 'darf' => ekg_schnellzugriff() || ekg_jahreslosung_knopf(), 'inhalt' => 'ekg_kasten_schnellzugriff' ),
		'freigabe'         => array( 'titel' => 'Zur Freigabe', 'darf' => current_user_can( 'edit_posts' ), 'inhalt' => 'ekg_kasten_freigabe' ),
		'aktualisierungen' => array( 'titel' => 'Aktualisierungen', 'darf' => current_user_can( 'update_plugins' ), 'inhalt' => 'ekg_kasten_aktualisierungen', 'spalte' => 'column3' ),
	) );
	$kaesten = array_map( static fn( $k ): array => (array) $k + array( 'titel' => '', 'darf' => false, 'inhalt' => '', 'spalte' => 'normal' ), $kaesten );
	return array_filter( $kaesten, static fn( array $k ): bool => $k['darf'] && is_callable( $k['inhalt'] ) );
}

add_action( 'wp_dashboard_setup', static function (): void {
	foreach ( ekg_dashboard_kaesten() as $id => $k ) {
		wp_add_dashboard_widget( 'ekg_' . $id, $k['titel'], $k['inhalt'], null, null, $k['spalte'], 'high' );
	}
	// Kästen von WordPress, die hier niemand braucht. Eine Gemeinde, die sie behalten möchte, leert die Liste über den Filter.
	$weg = (array) apply_filters( 'ekg_dashboard_entfernen', array( 'dashboard_quick_press', 'dashboard_primary', 'welcome_panel' ) );
	foreach ( array_intersect( array( 'dashboard_quick_press', 'dashboard_primary' ), $weg ) as $id ) {
		remove_meta_box( $id, 'dashboard', 'side' );
	}
	if ( in_array( 'welcome_panel', $weg, true ) ) {
		remove_action( 'welcome_panel', 'wp_welcome_panel' );
	}
} );

add_action( 'admin_enqueue_scripts', static function ( string $seite ): void {
	if ( 'index.php' !== $seite ) {
		return;
	}
	wp_add_inline_style( 'dashboard', '.ekg-liste{margin:0}.ekg-liste li{margin:0;padding:8px 0;border-bottom:1px solid #f0f0f1}.ekg-liste li:last-child{border-bottom:0}.ekg-liste a{font-weight:600}.ekg-liste span{display:block;color:#50575e}.ekg-liste .ekg-warnung{color:#b32d2e}.ekg-knoepfe{display:flex;flex-wrap:wrap;gap:8px}.ekg-knoepfe a.button.ekg-knopf-rot,.ekg-knoepfe a.button.ekg-knopf-rot:hover,.ekg-knoepfe a.button.ekg-knopf-rot:focus{background:#b32d2e;border-color:#b32d2e;color:#fff}.ekg-knoepfe a.button.ekg-knopf-rot:hover{background:#8a2424;border-color:#8a2424}.ekg-knoepfe a.button.ekg-knopf-rot:focus{box-shadow:0 0 0 1px #fff,0 0 0 3px #b32d2e}.ekg-fuss{margin:8px 0 0}.ekg-fuss+.description{margin-top:8px}' );
	if ( current_user_can( 'update_plugins' ) ) {
		add_thickbox();   // Fenster „Was ist neu?“
	}
} );

/**
 * Liste in einem Kasten.
 *
 * @param array<array{titel:string, link?:string, zeilen?:string[], warnungen?:string[]}> $eintraege Einfacher Text, wird hier maskiert.
 * @param string $leer Satz, wenn es nichts gibt.
 * @param array<string, string> $links Beschriftung => Adresse, unter der Liste.
 */
function ekg_kasten_liste( array $eintraege, string $leer, array $links = array() ): void {
	if ( $eintraege ) {
		echo '<ul class="ekg-liste">';
		foreach ( $eintraege as $e ) {
			$titel = esc_html( $e['titel'] ?: 'Ohne Titel' );
			echo '<li>' . ( empty( $e['link'] ) ? '<strong>' . $titel . '</strong>' : '<a href="' . esc_url( $e['link'] ) . '">' . $titel . '</a>' ); // phpcs:ignore WordPress.Security.EscapeOutput
			foreach ( array_filter( $e['zeilen'] ?? array() ) as $z ) {
				echo '<span>' . esc_html( $z ) . '</span>';
			}
			foreach ( array_filter( $e['warnungen'] ?? array() ) as $z ) {
				echo '<span class="ekg-warnung">' . esc_html( $z ) . '</span>';
			}
			echo '</li>';
		}
		echo '</ul>';
	} else {
		echo '<p>' . esc_html( $leer ) . '</p>';
	}
	if ( $links ) {
		echo '<p class="ekg-fuss">' . implode( ' | ', array_map( static fn( string $name, string $url ): string => '<a href="' . esc_url( $url ) . '">' . esc_html( $name ) . '</a>', array_keys( $links ), $links ) ) . '</p>'; // phpcs:ignore WordPress.Security.EscapeOutput
	}
}

/* ---------- Schnellzugriff ---------- */

/** @return array<string, string> Beschriftung => Adresse, nur was die Person anlegen darf */
function ekg_schnellzugriff(): array {
	$knoepfe = array();
	foreach ( array( 'post' => 'Neue Nachricht', 'veranstaltung' => 'Neuer Termin', 'gemeindebrief' => 'Neuer Gemeindebrief' ) as $typ => $name ) {
		$objekt = get_post_type_object( $typ );
		if ( $objekt && current_user_can( $objekt->cap->create_posts ) ) {
			$knoepfe[ $name ] = admin_url( 'post-new.php?post_type=' . $typ );
		}
	}
	return (array) apply_filters( 'ekg_schnellzugriff', $knoepfe );
}

function ekg_kasten_schnellzugriff(): void {
	echo '<div class="ekg-knoepfe">';
	foreach ( ekg_schnellzugriff() as $name => $url ) {
		echo '<a class="button button-primary" href="' . esc_url( $url ) . '">' . esc_html( $name ) . '</a>';
	}
	foreach ( ekg_jahreslosung_knopf() as $name => $url ) {
		echo '<a class="button button-primary ekg-knopf-rot" href="' . esc_url( $url ) . '">' . esc_html( $name ) . '</a>';
	}
	echo '</div>';
}

/* ---------- Zur Freigabe ---------- */

function ekg_kasten_freigabe(): void {
	$alle  = ekg_freigaben();
	$liste = array();
	foreach ( array_slice( $alle, 0, 5 ) as $e ) {
		$wer     = $e['autor'] ? get_userdata( (int) $e['autor'] ) : null;
		$liste[] = array(
			'titel'  => $e['titel'],
			'link'   => $e['link'],
			'zeilen' => array(
				$e['art'] . ( $e['original'] ? ' (Änderung)' : ' (neu)' ) . ', ' . html_entity_decode( ekg_bereich_daten( $e['bereich'] )['name'], ENT_QUOTES, 'UTF-8' ),
				'Eingereicht' . ( $wer ? ' von ' . $wer->display_name : '' ) . ( $e['seit'] ? ' am ' . ekg_zeitpunkt( (int) $e['seit'] ) : '' ),
				$e['hinweis'],
			),
		);
	}
	$n = count( $alle );
	ekg_kasten_liste( $liste, 'Zurzeit wartet nichts auf Freigabe.', $n ? array( ( $n > 5 ? 'Alle ' . $n . ' Einträge' : 'Zur Liste' ) => ekg_freigabe_url() ) : array() );
}

/* ---------- Aktualisierungen ---------- */

/** Verfügbare Updates aus der letzten Prüfung von WordPress, ohne neuen Abruf. @return array<array{titel:string, zeilen:string[], link?:string}> */
function ekg_verfuegbare_updates(): array {
	require_once ABSPATH . 'wp-admin/includes/update.php';
	require_once ABSPATH . 'wp-admin/includes/plugin.php';
	$liste = array();
	$zeile = static fn( string $alt, string $neu ): array => array( 'Version ' . $alt . ' → ' . $neu );
	if ( current_user_can( 'update_core' ) ) {
		foreach ( (array) get_core_updates() as $u ) {
			if ( 'upgrade' === ( $u->response ?? '' ) ) {
				$liste[] = array( 'titel' => 'WordPress', 'zeilen' => $zeile( wp_get_wp_version(), (string) $u->current ) );
				break;
			}
		}
	}
	foreach ( get_plugin_updates() as $p ) {
		$liste[] = array(
			'titel'  => html_entity_decode( $p->Name, ENT_QUOTES, 'UTF-8' ),
			'zeilen' => $zeile( (string) $p->Version, (string) $p->update->new_version ),
			'slug'   => (string) ( $p->update->slug ?? '' ),
		);
	}
	if ( current_user_can( 'update_themes' ) ) {
		foreach ( get_theme_updates() as $t ) {
			$liste[] = array( 'titel' => 'Theme ' . html_entity_decode( $t->display( 'Name' ), ENT_QUOTES, 'UTF-8' ), 'zeilen' => $zeile( (string) $t->display( 'Version' ), (string) $t->update['new_version'] ), 'slug' => str_starts_with( $t->get_stylesheet(), 'ekg-' ) ? $t->get_stylesheet() : '' );
		}
	}
	return $liste;
}

function ekg_kasten_aktualisierungen(): void {
	$liste = ekg_verfuegbare_updates();
	if ( $liste ) {
		echo '<ul class="ekg-liste">';
		foreach ( $liste as $u ) {
			echo '<li><strong>' . esc_html( $u['titel'] ) . '</strong><span>' . esc_html( $u['zeilen'][0] );
			if ( ! empty( $u['slug'] ) ) {
				echo ' | <a class="thickbox open-plugin-details-modal" href="' . esc_url( self_admin_url( 'plugin-install.php?tab=plugin-information&plugin=' . rawurlencode( $u['slug'] ) . '&TB_iframe=true&width=600&height=550' ) ) . '">Was ist neu?<span class="screen-reader-text"> ' . esc_html( $u['titel'] ) . '</span></a>';
			}
			echo '</span></li>';
		}
		echo '</ul>';
	} else {
		echo '<p>Alles ist auf dem neuesten Stand.</p>';
	}
	$geprueft = (int) ( get_site_transient( 'update_plugins' )->last_checked ?? 0 );
	echo '<p class="ekg-fuss"><a class="button' . ( $liste ? ' button-primary' : '' ) . '" href="' . esc_url( self_admin_url( 'update-core.php' ) ) . '">' . ( $liste ? 'Zu den Aktualisierungen' : 'Jetzt nachsehen' ) . '</a></p>';
	echo '<p class="description">' . esc_html( $geprueft ? 'Zuletzt geprüft: ' . ekg_zeitpunkt( $geprueft ) : 'Noch nicht geprüft.' ) . '</p>';
}
