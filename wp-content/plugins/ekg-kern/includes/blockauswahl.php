<?php
/**
 * Welche Blöcke der Editor zum Einfügen anbietet. Blöcke, die schon in einem Inhalt stehen, funktionieren immer und bleiben bearbeitbar.
 *
 * - Nachrichten, Termine, Personen und alle weiteren Inhaltsarten: nur Blöcke zum Schreiben.
 * - Seiten: dazu Spalten und die Gemeinde-Blöcke. Die Administration bekommt dort zusätzlich alle übrigen Blöcke.
 * - Die Voreinstellung lässt sich unter Gemeinde > Blöcke im Editor ändern.
 * - Website-Editor: unverändert alles.
 *
 * Eigene Blöcke sagen in ekg_block() mit „ort“, wohin sie gehören. Für fremde Blöcke gibt es den Filter „ekg_bloecke“.
 */
defined( 'ABSPATH' ) || exit;

/** Merkt sich den Ort eines Blocks oder liefert alle Blöcke eines Orts: seite, vorlage oder ueberall. @return string[] */
function ekg_block_ort( string $ort, string $block = '' ): array {
	static $orte = array();
	if ( $block ) {
		$orte[ $block ] = $ort;
	}
	return array_keys( $orte, $ort, true );
}

/** Blöcke zum Schreiben. Einbettungen fehlen mit Absicht: Sie laden sofort Inhalte fremder Anbieter, ohne Einwilligung. */
function ekg_bloecke_text(): array {
	return array_map( static fn( string $n ): string => 'core/' . $n, array(
		'paragraph', 'heading', 'list', 'quote', 'table', 'details',
		'image', 'gallery', 'media-text', 'file', 'video', 'audio',
		'buttons', 'separator', 'block',
	) );
}

/** Inhaltsarten mit eigener Auswahl. @return array<string, string> */
function ekg_bloecke_typen(): array {
	$typen = array();
	foreach ( get_post_types( array( 'public' => true, 'show_in_rest' => true ), 'objects' ) as $slug => $t ) {
		if ( 'attachment' !== $slug && post_type_supports( $slug, 'editor' ) ) {
			$typen[ $slug ] = 'post' === $slug ? 'Nachrichten' : $t->labels->name;
		}
	}
	return $typen;
}

/** Blöcke, die sich auswählen lassen: ohne die für Vorlagen und ohne Teile anderer Blöcke. @return array<string, WP_Block_Type> */
function ekg_bloecke_waehlbar(): array {
	$vorlage = ekg_block_ort( 'vorlage' );
	return array_filter( WP_Block_Type_Registry::get_instance()->get_all_registered(), static function ( WP_Block_Type $b ) use ( $vorlage ): bool {
		return $b->title && 'theme' !== $b->category && ! $b->parent && ( 'core/block' === $b->name || false !== ( $b->supports['inserter'] ?? true ) )
			&& ! in_array( $b->name, $vorlage, true ) && ! in_array( $b->name, array( 'core/legacy-widget', 'core/widget-group', 'core/navigation-overlay-close' ), true );
	} );
}

/** Voreinstellung für eine Inhaltsart. @return string[] */
function ekg_bloecke_vorgabe( string $typ ): array {
	$bloecke = array_merge( ekg_bloecke_text(), ekg_block_ort( 'ueberall' ) );
	if ( 'page' === $typ ) {
		$bloecke = array_merge( $bloecke, ekg_block_ort( 'seite' ), array( 'core/columns', 'core/group', 'core/spacer', 'core/accordion' ) );
	}
	return $bloecke;
}

/** Voreinstellung mit den Abweichungen aus Gemeinde > Blöcke im Editor. Gespeichert sind nur Abweichungen, damit neue Blöcke von selbst richtig einsortiert sind. */
function ekg_bloecke_auswahl( string $typ ): array {
	$ab = ( (array) get_option( 'ekg_bloecke', array() ) )[ $typ ] ?? array();
	return array_values( array_unique( array_merge( array_diff( ekg_bloecke_vorgabe( $typ ), $ab['aus'] ?? array() ), $ab['an'] ?? array() ) ) );
}

/** Teile gehören zu ihrem Block: Wer Listen einfügen darf, braucht auch Listenelemente. */
function ekg_bloecke_mit_teilen( array $bloecke ): array {
	$alle = WP_Block_Type_Registry::get_instance()->get_all_registered();
	do {
		$vorher = count( $bloecke );
		foreach ( $alle as $name => $b ) {
			if ( $b->parent && ! in_array( $name, $bloecke, true ) && array_intersect( $b->parent, $bloecke ) ) {
				$bloecke[] = $name;
			}
		}
	} while ( count( $bloecke ) > $vorher );
	return $bloecke;
}

function ekg_bloecke_erlaubt( string $typ, bool $verwaltung ): array {
	$bloecke = ekg_bloecke_mit_teilen( ekg_bloecke_auswahl( $typ ) );
	if ( $verwaltung ) {
		$bloecke = 'page' === $typ
			? array_diff( array_keys( WP_Block_Type_Registry::get_instance()->get_all_registered() ), ekg_block_ort( 'vorlage' ) )
			: array_merge( $bloecke, array( 'core/html' ) );   // Auffangblock, wenn alte Inhalte in Blöcke umgewandelt werden
	}
	return array_values( array_unique( (array) apply_filters( 'ekg_bloecke', $bloecke, $typ, $verwaltung ) ) );
}

add_filter( 'allowed_block_types_all', static function ( $erlaubt, WP_Block_Editor_Context $kontext ) {
	$typ = $kontext->post->post_type ?? '';
	if ( false === $erlaubt || '' === $typ || str_starts_with( $typ, 'wp_' ) ) {
		return $erlaubt;
	}
	$bloecke = ekg_bloecke_erlaubt( $typ, current_user_can( 'manage_options' ) );
	return is_array( $erlaubt ) ? array_values( array_intersect( $erlaubt, $bloecke ) ) : $bloecke;
}, 10, 2 );

/* ---------- Gemeinde > Blöcke im Editor ---------- */

/** @param mixed $eingabe Inhaltsart => Liste angekreuzter Blöcke. @return array<string, array{an?:string[], aus?:string[]}> */
function ekg_bloecke_abweichungen( $eingabe ): array {
	$waehlbar = array_keys( ekg_bloecke_waehlbar() );
	$ab       = array();
	foreach ( array_keys( ekg_bloecke_typen() ) as $typ ) {
		$an      = array_intersect( $waehlbar, (array) ( $eingabe[ $typ ] ?? array() ) );
		$vorgabe = array_intersect( $waehlbar, ekg_bloecke_vorgabe( $typ ) );
		$ab[ $typ ] = array_filter( array( 'an' => array_values( array_diff( $an, $vorgabe ) ), 'aus' => array_values( array_diff( $vorgabe, $an ) ) ) );
	}
	return array_filter( $ab );
}

/** Abweichungen aus dem Gemeinde-Plugin in der Form der Einstellung. */
function ekg_bloecke_startwert( $angabe ): array {
	$namen = static fn( $l ): array => array_values( array_filter( (array) $l, static fn( $n ): bool => is_string( $n ) && (bool) preg_match( '~^[a-z0-9-]+/[a-z0-9-]+$~', $n ) ) );
	return array_filter( array( 'an' => $namen( $angabe['an'] ?? array() ), 'aus' => $namen( $angabe['aus'] ?? array() ) ) );
}

add_action( 'admin_menu', static function (): void {
	add_submenu_page( 'ekg', 'Blöcke im Editor', 'Blöcke im Editor', ekg_abschnitt_recht( 'bloecke' ), 'ekg-bloecke', 'ekg_seite_bloecke' );
}, 11 );

function ekg_seite_bloecke(): void {
	$typen     = ekg_bloecke_typen();
	$auswahl   = array_combine( array_keys( $typen ), array_map( 'ekg_bloecke_auswahl', array_keys( $typen ) ) );
	$hinweise  = array(
		'core/embed'     => 'Lädt sofort Inhalte fremder Anbieter, ohne Einwilligung.',
		'core/html'      => 'Nur für Administratoren sinnvoll, bei anderen entfernt WordPress vieles davon.',
		'core/shortcode' => 'Nur für Plugins, die es verlangen.',
		'core/block'     => 'Eigene, mehrfach verwendete Bausteine.',
	);
	$kategorien = array_column( get_block_categories( new WP_Block_Editor_Context( array( 'name' => 'core/edit-post' ) ) ), 'title', 'slug' );
	$gruppen    = array_fill_keys( array_keys( $kategorien ), array() );
	foreach ( ekg_bloecke_waehlbar() as $name => $b ) {
		$gruppen[ isset( $gruppen[ $b->category ] ) ? $b->category : 'widgets' ][ $name ] = $b->title;
	}
	echo '<div class="wrap"><h1>Blöcke im Editor</h1>';
	ekg_admin_hinweis();
	echo '<p>Hier legen Sie fest, welche Blöcke der Editor zum Einfügen anbietet. Was schon in einem Inhalt steht, bleibt immer erhalten und bearbeitbar. Administratoren sehen auf Seiten alle Blöcke, sonst dieselbe Auswahl und „Individuelles HTML“. Blöcke für Kopf, Fuß und Vorlagen gibt es nur im Website-Editor.</p>';
	echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="ekg_bloecke">';
	wp_nonce_field( 'ekg_bloecke' );
	foreach ( array_filter( $gruppen ) as $slug => $bloecke ) {
		uasort( $bloecke, static fn( string $a, string $b ): int => strnatcasecmp( remove_accents( $a ), remove_accents( $b ) ) );
		$titel = $kategorien[ $slug ] ?: 'Weitere';
		echo '<h2>' . esc_html( $titel ) . '</h2><div style="overflow-x:auto"><table class="widefat striped" style="max-width:1100px;table-layout:fixed;min-width:46rem"><thead><tr><th scope="col" style="width:34%">Block</th>';
		foreach ( $typen as $name ) {
			echo '<th scope="col">' . esc_html( $name ) . '</th>';
		}
		echo '</tr></thead><tbody>';
		foreach ( $bloecke as $block => $name ) {
			echo '<tr><th scope="row">' . esc_html( $name ) . ( isset( $hinweise[ $block ] ) ? '<br><small>' . esc_html( $hinweise[ $block ] ) . '</small>' : '' ) . '</th>';
			foreach ( $typen as $typ => $typname ) {
				printf( '<td><input type="checkbox" name="bloecke[%s][]" value="%s" aria-label="%s" %s></td>', esc_attr( $typ ), esc_attr( $block ), esc_attr( $name . ' bei ' . $typname ), checked( in_array( $block, $auswahl[ $typ ], true ), true, false ) );
			}
			echo '</tr>';
		}
		echo '</tbody></table></div>';
	}
	echo '<p style="margin-top:1.5em">';
	submit_button( 'Speichern', 'primary', 'speichern', false );
	echo ' ';
	submit_button( 'Auf Voreinstellung zurücksetzen', 'secondary', 'zuruecksetzen', false );
	echo '</p></form></div>';
}

add_action( 'admin_post_ekg_bloecke', static function (): void {
	check_admin_referer( 'ekg_bloecke' );
	if ( ! ekg_darf_abschnitt( 'bloecke' ) ) {
		wp_die( 'Keine Berechtigung.' );
	}
	$ab = isset( $_POST['zuruecksetzen'] ) ? array() : ekg_bloecke_abweichungen( wp_unslash( $_POST['bloecke'] ?? array() ) );
	// Auch leer speichern: Dann ist es eine bewusste Wahl, die ein Gemeinde-Plugin nicht mehr ändert.
	update_option( 'ekg_bloecke', $ab, false );
	ekg_zurueck( 'ekg-bloecke' );
} );
