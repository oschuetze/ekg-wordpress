<?php
/**
 * Updates für alle EKG-Plugins und das Theme aus dem gemeinsamen GitHub-Repo. Neue Fassungen erscheinen unter
 * Dashboard > Aktualisierungen und lassen sich dort wie jedes andere Update einspielen.
 *
 * Woher die Updates kommen, steht im Kopf von ekg-kern.php („Update URI“). Jede Veröffentlichung dort enthält alle ZIP-Dateien
 * und die Liste versionen.json. Beides entsteht mit werkzeuge/pakete.php. Das Repo muss öffentlich sein, ein Zugang ist nicht nötig.
 */
defined( 'ABSPATH' ) || exit;

function ekg_update_quelle(): string {
	static $quelle = null;
	$quelle ??= get_file_data( EKG_KERN_DIR . 'ekg-kern.php', array( 'uri' => 'Update URI' ) )['uri'];
	return untrailingslashit( (string) apply_filters( 'ekg_update_quelle', $quelle ) );
}

/** Lädt die Liste der neuesten Fassungen. Ist GitHub nicht erreichbar, gilt die zuletzt geladene. */
function ekg_update_liste(): array {
	static $liste = null;
	if ( null !== $liste ) {
		return $liste;
	}
	$stand   = ekg_update_stand();
	$antwort = '' === ekg_update_quelle() ? new WP_Error( 'ekg_update', 'Es ist keine Quelle eingetragen.' ) : wp_remote_get( ekg_update_quelle() . '/releases/latest/download/versionen.json', array( 'timeout' => 8, 'user-agent' => 'EKG-Kern/' . EKG_KERN_VERSION ) );
	$code    = (int) wp_remote_retrieve_response_code( $antwort );
	$neu     = 200 === $code ? json_decode( wp_remote_retrieve_body( $antwort ), true ) : null;
	if ( is_array( $neu ) && is_array( $neu['pakete'] ?? null ) && preg_match( '/^[\w.-]+$/', (string) ( $neu['stand'] ?? '' ) ) ) {
		$stand = array( 'liste' => $neu, 'geladen' => time(), 'fehler' => '' );
	} else {
		$stand['fehler'] = is_wp_error( $antwort ) ? $antwort->get_error_message() : ( 200 === $code ? 'Die Liste der Fassungen ist nicht lesbar.' : 'GitHub antwortet mit Fehler ' . $code . '.' );
	}
	update_site_option( 'ekg_updates', $stand );
	return $liste = $stand['liste'];
}

/** Zuletzt geladene Liste, Zeitpunkt und Fehler der letzten Prüfung, ohne Abruf. */
function ekg_update_stand(): array {
	return array_merge( array( 'liste' => array(), 'geladen' => 0, 'fehler' => '' ), (array) get_site_option( 'ekg_updates', array() ) );
}

/** Angaben zu einem Paket in der Form, die WordPress für Updates erwartet. */
function ekg_update_paket( array $liste, string $slug, string $typ ): ?array {
	$p = $liste['pakete'][ $slug ] ?? null;
	if ( ! is_array( $p ) || $typ !== ( $p['typ'] ?? '' ) || ! preg_match( '/^\d+(\.\d+)*$/', (string) ( $p['version'] ?? '' ) ) ) {
		return null;
	}
	return array(
		'id'           => ekg_update_quelle(),
		'slug'         => $slug,
		'new_version'  => $p['version'],
		'url'          => 'plugin' === $typ ? ekg_update_quelle() : self_admin_url( 'plugin-install.php?tab=plugin-information&plugin=' . $slug ),
		'package'      => ekg_update_quelle() . '/releases/download/' . $liste['stand'] . '/' . $slug . '.zip',
		'requires'     => (string) ( $p['wordpress'] ?? '' ),
		'requires_php' => (string) ( $p['php'] ?? '' ),
		'tested'       => (string) ( $p['getestet'] ?? '' ),
	);
}

/**
 * Trägt die Pakete ein, wenn WordPress das Ergebnis seiner eigenen Suche nach Updates speichert.
 * Absichtlich nicht über den Filter „update_plugins_github.com“: Der erreicht nur Plugins, die schon eine „Update URI“ haben.
 * So bekommen auch ältere Fassungen Updates, sobald EKG Kern aktuell ist.
 */
function ekg_updates_eintragen( $daten, string $typ ) {
	if ( ! is_object( $daten ) || empty( $daten->checked ) ) {
		return $daten;
	}
	$vorhanden = array();
	foreach ( $daten->checked as $datei => $version ) {
		$slug = 'plugin' === $typ ? dirname( $datei ) : $datei;
		if ( str_starts_with( $slug, 'ekg-' ) && ( 'theme' === $typ || $slug . '/' . $slug . '.php' === $datei ) ) {
			$vorhanden[ $datei ] = $slug;
		}
	}
	$liste = $vorhanden ? ekg_update_liste() : array();
	foreach ( $vorhanden as $datei => $slug ) {
		$p = ekg_update_paket( $liste, $slug, $typ );
		if ( ! $p ) {
			continue;
		}
		$p[ $typ ] = $datei;
		unset( $daten->response[ $datei ], $daten->no_update[ $datei ] );
		$ziel = version_compare( $p['new_version'], (string) $daten->checked[ $datei ], '>' ) ? 'response' : 'no_update';
		$daten->{$ziel}[ $datei ] = 'plugin' === $typ ? (object) $p : $p;
	}
	return $daten;
}
add_filter( 'pre_set_site_transient_update_plugins', static fn( $d ) => ekg_updates_eintragen( $d, 'plugin' ) );
add_filter( 'pre_set_site_transient_update_themes', static fn( $d ) => ekg_updates_eintragen( $d, 'theme' ) );

/** Fenster „Details der Version ansehen“. */
add_filter( 'plugins_api', static function ( $ergebnis, $aktion, $args ) {
	$slug  = 'plugin_information' === $aktion ? (string) ( $args->slug ?? '' ) : '';
	$liste = ekg_update_stand()['liste'];
	$typ   = (string) ( $liste['pakete'][ $slug ]['typ'] ?? '' );
	$p     = $typ ? ekg_update_paket( $liste, $slug, $typ ) : null;
	if ( ! $p ) {
		return $ergebnis;
	}
	$text = '';
	foreach ( (array) ( $liste['pakete'][ $slug ]['neu'] ?? array() ) as $version => $punkte ) {
		$text .= '<h4>' . esc_html( $version ) . '</h4><ul><li>' . implode( '</li><li>', array_map( 'esc_html', (array) $punkte ) ) . '</li></ul>';
	}
	return (object) array(
		'name'          => (string) ( $liste['pakete'][ $slug ]['name'] ?? $slug ),
		'slug'          => $slug,
		'version'       => $p['new_version'],
		'homepage'      => ekg_update_quelle(),
		'requires'      => $p['requires'],
		'requires_php'  => $p['requires_php'],
		'tested'        => $p['tested'],
		'external'      => true,
		'sections'      => array( 'changelog' => $text ?: '<p>Keine Angaben.</p>' ),
		'download_link' => 'plugin' === $typ ? $p['package'] : '',
	);
}, 10, 3 );

/** Zeile unter Gemeinde > Einrichtung. */
function ekg_update_hinweis(): string {
	$s    = ekg_update_stand();
	$text = $s['geladen'] ? 'Zuletzt geprüft am ' . wp_date( 'j. F Y, H.i', $s['geladen'] ) . ' Uhr.' : 'Noch nicht geprüft.';
	if ( $s['fehler'] ) {
		$text .= ' Die letzte Prüfung ist gescheitert: ' . $s['fehler'];
	}
	return '<p>Neue Fassungen der EKG-Plugins und des Themes erscheinen unter <a href="' . esc_url( self_admin_url( 'update-core.php' ) ) . '">Dashboard &gt; Aktualisierungen</a>. Eingaben und Einstellungen bleiben beim Aktualisieren erhalten. ' . esc_html( $text ) . '</p>';
}
