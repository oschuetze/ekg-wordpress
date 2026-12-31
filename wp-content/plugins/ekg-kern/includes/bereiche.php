<?php
/**
 * Bereiche: die Kirchengemeinde und beliebig viele weitere, zum Beispiel Kitas.
 * Eine Website, ein Satz Vorlagen. Menü, Farben, Kontakt und Öffnungszeiten hängen am Bereich.
 */
defined( 'ABSPATH' ) || exit;

const EKG_HAUPTBEREICH = 'kirchengemeinde';

function ekg_bereich_typen(): array {
	return apply_filters( 'ekg_bereich_typen', array( 'post', 'page', 'person' ) );
}

function ekg_bereiche_registrieren(): void {
	register_taxonomy(
		'bereich',
		ekg_bereich_typen(),
		array(
			'labels'             => array(
				'name'          => 'Bereiche',
				'singular_name' => 'Bereich',
				'all_items'     => 'Alle Bereiche',
				'edit_item'     => 'Bereich bearbeiten',
				'add_new_item'  => 'Neuer Bereich',
				'menu_name'     => 'Bereiche',
			),
			'public'             => true,
			'publicly_queryable' => false,
			'hierarchical'       => true,
			'show_in_rest'       => true,
			'show_admin_column'  => true,
			'show_in_quick_edit' => false,   // dort ließe sich die Zuständigkeit umgehen
			'rewrite'            => false,
			'capabilities'       => array(
				'manage_terms' => 'manage_options',
				'edit_terms'   => 'manage_options',
				'delete_terms' => 'manage_options',
				'assign_terms' => 'edit_posts',
			),
		)
	);
}
add_action( 'init', 'ekg_bereiche_registrieren', 9 );

function ekg_bereiche_anlegen(): void {
	if ( ! term_exists( EKG_HAUPTBEREICH, 'bereich' ) ) {
		wp_insert_term( 'Kirchengemeinde', 'bereich', array( 'slug' => EKG_HAUPTBEREICH ) );
	}
}

/** Alle Bereiche außer der Kirchengemeinde: Kürzel => Name, der älteste zuerst. */
function ekg_weitere_bereiche(): array {
	$begriffe = get_terms( array( 'taxonomy' => 'bereich', 'hide_empty' => false, 'orderby' => 'term_id' ) );
	$liste    = array();
	foreach ( is_array( $begriffe ) ? $begriffe : array() as $t ) {
		if ( EKG_HAUPTBEREICH !== $t->slug ) {
			$liste[ $t->slug ] = html_entity_decode( $t->name, ENT_QUOTES | ENT_HTML5, 'UTF-8' );
		}
	}
	return $liste;
}

/** Farbreihen für weitere Bereiche. Das Theme kennt sie als Klasse „farben-…“. */
function ekg_farbreihen(): array {
	return array( 'petrol' => 'Petrol und Sand', 'wald' => 'Waldgrün und Lindgelb', 'gemeinde' => 'wie die Kirchengemeinde' );
}

/** Klassen eines Bereichs. Ohne eigene Wahl wechseln sich die beiden Farbreihen ab. */
function ekg_bereich_klassen( string $slug ): string {
	if ( EKG_HAUPTBEREICH === $slug ) {
		return 'bereich-' . $slug;
	}
	$t      = get_term_by( 'slug', $slug, 'bereich' );
	$farben = $t ? (string) get_term_meta( $t->term_id, 'ekg_farben', true ) : '';
	if ( ! isset( ekg_farbreihen()[ $farben ] ) ) {
		$farben = array( 'petrol', 'wald' )[ (int) array_search( $slug, array_keys( ekg_weitere_bereiche() ), true ) % 2 ];
	}
	return 'bereich-' . $slug . ' farben-' . $farben;
}

/** Kontaktfelder am Bereich, gepflegt unter Gemeinde > Öffnungszeiten & Kontakt. */
function ekg_bereich_felder(): array {
	return array(
		'strasse'    => 'Straße und Hausnummer',
		'plz'        => 'PLZ',
		'ort'        => 'Ort',
		'telefon'    => 'Telefon',
		'mail'       => 'E-Mail',
		'kartenpunkt' => 'Punkt auf der Karte',
		'startseite' => 'Startseite des Bereichs (Adresse, z. B. /kita-sonnenschein/)',
	);
}

function ekg_bereich_daten( string $slug ): array {
	$term  = get_term_by( 'slug', $slug, 'bereich' );
	$daten = array( 'slug' => $slug, 'id' => $term ? $term->term_id : 0, 'name' => $term ? $term->name : '' );
	foreach ( array_keys( ekg_bereich_felder() ) as $feld ) {
		$daten[ $feld ] = $term ? (string) get_term_meta( $term->term_id, 'ekg_' . $feld, true ) : '';
	}
	if ( $term && EKG_HAUPTBEREICH !== $slug ) {
		$daten['startseite'] = '/' . trim( $daten['startseite'] ?: $slug, '/' ) . '/';
	}
	return $daten;
}

/** Nummer des Logos eines weiteren Bereichs in der Mediathek, 0 = keins. Gewählt wird es unter Gemeinde > Öffnungszeiten & Kontakt. */
function ekg_bereich_logo_id( string $slug ): int {
	$d = EKG_HAUPTBEREICH === $slug ? array( 'id' => 0 ) : ekg_bereich_daten( $slug );
	return $d['id'] ? (int) get_term_meta( $d['id'], 'ekg_logo', true ) : 0;
}

/**
 * Logo eines weiteren Bereichs, ohne Logo leer. Daneben steht immer der Name, deshalb bleibt der Alternativtext leer.
 * Ein Logo ist immer ganz zu sehen, der „Ausschnitt für Teaser“ gilt hier nicht.
 */
function ekg_bereich_logo_html( string $slug, string $laden = 'lazy' ): string {
	$id = ekg_bereich_logo_id( $slug );
	return $id ? wp_get_attachment_image( $id, 'medium_large', false, array( 'class' => 'bereich-logo', 'alt' => '', 'sizes' => '350px', 'loading' => $laden ) ) : '';
}

/** Bereich eines Inhalts. Seiten ohne eigene Angabe übernehmen den Bereich der übergeordneten Seite. */
function ekg_bereich_von( int $post_id ): string {
	$slugs = wp_get_post_terms( $post_id, 'bereich', array( 'fields' => 'slugs' ) );
	if ( is_array( $slugs ) && $slugs ) {
		// Gemeinsame Termine erscheinen im Rahmen der Kirchengemeinde.
		return in_array( EKG_HAUPTBEREICH, $slugs, true ) ? EKG_HAUPTBEREICH : $slugs[0];
	}
	$eltern = wp_get_post_parent_id( $post_id );
	return $eltern ? ekg_bereich_von( $eltern ) : EKG_HAUPTBEREICH;
}

/** Bereich der gerade aufgerufenen Seite. */
function ekg_bereich(): string {
	return is_singular() ? ekg_bereich_von( (int) get_queried_object_id() ) : EKG_HAUPTBEREICH;
}

/** Löst das Block-Attribut „bereich“ auf: leer bedeutet „Bereich der aktuellen Seite“. */
function ekg_bereich_attribut( array $attribute, $block = null ): string {
	if ( ! empty( $attribute['bereich'] ) && 'aktuell' !== $attribute['bereich'] ) {
		return sanitize_title( $attribute['bereich'] );
	}
	$id = is_singular() ? 0 : ( $block ? ekg_block_inhalt( $block ) : 0 );
	return $id ? ekg_bereich_von( $id ) : ekg_bereich();
}

function ekg_bereich_attribut_schema(): array {
	return array(
		'type'    => 'string',
		'label'   => 'Bereich',
		'enum'    => array_merge( array( 'aktuell', EKG_HAUPTBEREICH ), array_keys( ekg_weitere_bereiche() ) ),
		'default' => 'aktuell',
	);
}

add_filter( 'body_class', static function ( array $klassen ): array {
	return array_merge( $klassen, explode( ' ', ekg_bereich_klassen( ekg_bereich() ) ) );
} );

/** Ohne gewählten Bereich gilt: Bereich der übergeordneten Seite, sonst der Standardbereich der Person. */
add_action( 'wp_after_insert_post', static function ( int $post_id, WP_Post $post ): void {
	if ( ! in_array( $post->post_type, ekg_bereich_typen(), true ) || 'auto-draft' === $post->post_status || wp_is_post_revision( $post_id ) ) {
		return;
	}
	if ( wp_get_post_terms( $post_id, 'bereich', array( 'fields' => 'ids' ) ) ) {
		return;
	}
	$slug = $post->post_parent ? ekg_bereich_von( $post->post_parent ) : '';
	if ( ! $slug ) {
		$slug = ekg_standardbereich( (int) $post->post_author );
	}
	wp_set_object_terms( $post_id, $slug, 'bereich' );
}, 5, 2 );

/** Die Kirchengemeinde, wenn die Person dafür zuständig ist, sonst ihr erster eigener Bereich. */
function ekg_standardbereich( int $person ): string {
	$eigene = ekg_bereiche_der_person( $person );
	return in_array( EKG_HAUPTBEREICH, $eigene, true ) ? EKG_HAUPTBEREICH : ( $eigene[0] ?? EKG_HAUPTBEREICH );
}

/* ---------- Vorauswahl beim Anlegen ---------- */

/** Bereich, aus dem heraus gerade etwas angelegt wird: auf der Website der Bereich der Seite, in der Verwaltung der gefilterte. */
function ekg_bereich_zum_anlegen(): string {
	if ( ! is_admin() ) {
		return did_action( 'wp' ) ? ekg_bereich() : '';
	}
	$slug = 'edit.php' === ( $GLOBALS['pagenow'] ?? '' ) && is_string( $_GET['bereich'] ?? null ) ? sanitize_title( wp_unslash( $_GET['bereich'] ) ) : '';
	return $slug && term_exists( $slug, 'bereich' ) ? $slug : '';
}

/** Alle Links zum Anlegen nehmen den Bereich mit: „Für Mitarbeitende“, „Neu“ in der Leiste oben und der Knopf über den Listen. */
add_filter( 'admin_url', static function ( string $url, string $pfad ): string {
	if ( ! str_starts_with( ltrim( $pfad, '/' ), 'post-new.php' ) || str_contains( $pfad, 'bereich=' ) ) {
		return $url;
	}
	wp_parse_str( (string) wp_parse_url( $pfad, PHP_URL_QUERY ), $angaben );
	$slug = in_array( $angaben['post_type'] ?? 'post', ekg_bereich_typen(), true ) ? ekg_bereich_zum_anlegen() : '';
	return $slug ? add_query_arg( 'bereich', $slug, $url ) : $url;
}, 10, 2 );

/** Der neue, noch leere Inhalt bekommt den Bereich sofort, damit er im Editor schon gewählt ist. Fremde Bereiche werden nicht übernommen. */
add_action( 'wp_after_insert_post', static function ( int $id, WP_Post $post ): void {
	if ( 'auto-draft' !== $post->post_status || ! is_admin() || 'post-new.php' !== ( $GLOBALS['pagenow'] ?? '' ) || ! in_array( $post->post_type, ekg_bereich_typen(), true ) ) {
		return;
	}
	$person = get_current_user_id();
	$slug   = is_string( $_GET['bereich'] ?? null ) ? sanitize_title( wp_unslash( $_GET['bereich'] ) ) : '';
	if ( ! $slug || ! term_exists( $slug, 'bereich' ) || ! ekg_darf_bereich( $person, array( $slug ) ) ) {
		$slug = ekg_standardbereich( $person );
	}
	wp_set_object_terms( $id, $slug, 'bereich' );
}, 5, 2 );

/* ---------- Sichtbarkeit in anderen Bereichen ---------- */

/**
 * Nachrichten und Termine gehören zu genau einem Bereich und stehen nur in dessen Übersichten.
 * „Zusätzlich anzeigen in“ (Meta ekg_auch_in, eine Zeile pro Bereich) macht Ausnahmen für einzelne Inhalte.
 */
function ekg_teilbare_typen(): array {
	return array_values( array_diff( ekg_verknuepfbare_typen(), array( 'page' ) ) );
}

function ekg_auch_in_saeubern( $slug ): string {
	$slug = sanitize_title( (string) $slug );
	return term_exists( $slug, 'bereich' ) ? $slug : '';
}

add_action( 'init', static function (): void {
	foreach ( ekg_teilbare_typen() as $typ ) {
		register_post_meta( $typ, 'ekg_auch_in', array(
			'type' => 'string', 'single' => false, 'show_in_rest' => true, 'sanitize_callback' => 'ekg_auch_in_saeubern',
			'auth_callback' => static fn( $e, $k, $id ) => current_user_can( 'edit_post', $id ),
		) );
	}
}, 11 );

/** SQL-Bedingung „Inhalt ist in diesem Bereich sichtbar“ für die Beitragstabelle mit dem Kürzel $p. */
function ekg_bereich_sql( string $slug, string $p ): string {
	global $wpdb;
	return $wpdb->prepare( // phpcs:ignore WordPress.DB.PreparedSQL
		"( EXISTS (SELECT 1 FROM $wpdb->term_relationships br JOIN $wpdb->term_taxonomy bx ON bx.term_taxonomy_id = br.term_taxonomy_id JOIN $wpdb->terms bt ON bt.term_id = bx.term_id WHERE br.object_id = $p.ID AND bx.taxonomy = 'bereich' AND bt.slug = %s)"
		. " OR EXISTS (SELECT 1 FROM $wpdb->postmeta bm WHERE bm.post_id = $p.ID AND bm.meta_key = 'ekg_auch_in' AND bm.meta_value = %s) )",
		$slug,
		$slug
	);
}

/** Jede Abfrage mit der Angabe „ekg_bereich“ zeigt nur, was in diesem Bereich sichtbar ist. */
add_filter( 'posts_where', static function ( string $wo, WP_Query $q ): string {
	global $wpdb;
	$slug = (string) $q->get( 'ekg_bereich' );
	return $slug ? $wo . ' AND ' . ekg_bereich_sql( $slug, $wpdb->posts ) : $wo;
}, 10, 2 );

/** Jede Abfrage mit der Angabe „ekg_sichtbar“ lässt Nachrichten weg, deren „Sichtbar bis“ vorbei ist. */
add_filter( 'posts_where', static function ( string $wo, WP_Query $q ): string {
	global $wpdb;
	return $q->get( 'ekg_sichtbar' ) ? $wo . $wpdb->prepare( " AND NOT EXISTS (SELECT 1 FROM $wpdb->postmeta sb WHERE sb.post_id = $wpdb->posts.ID AND sb.meta_key = 'ekg_sichtbar_bis' AND sb.meta_value <> '' AND sb.meta_value < %s)", ekg_heute() ) : $wo;
}, 10, 2 );

/** Wie get_posts(), aber nur mit Inhalten, die im Bereich sichtbar und nicht abgelaufen sind. */
function ekg_posts_im_bereich( string $bereich, array $abfrage ): array {
	return get_posts( array( 'ekg_bereich' => $bereich, 'ekg_sichtbar' => true, 'suppress_filters' => false ) + $abfrage );
}

/** Nachrichtenübersicht, Archive und Feed gehören der Kirchengemeinde. Abgelaufene Nachrichten fehlen dort. Die Suche findet weiterhin alles. */
add_action( 'pre_get_posts', static function ( WP_Query $q ): void {
	if ( is_admin() || ! $q->is_main_query() || $q->is_singular() || $q->is_search() ) {
		return;
	}
	if ( $q->is_home() || ( $q->is_feed() && ! $q->is_post_type_archive() ) || $q->is_date() || $q->is_category() || $q->is_tag() || $q->is_author() || $q->is_post_type_archive( 'veranstaltung' ) ) {
		$q->set( 'ekg_bereich', EKG_HAUPTBEREICH );
		$q->set( 'ekg_sichtbar', true );
	}
} );

/** Inhalte, über deren Liste die Zeile „Bereiche“ steht. */
function ekg_bereich_zeile_typen(): array {
	return array_merge( ekg_teilbare_typen(), array( 'page', 'person' ) );
}

/** Auswahl „Alle Bereiche“ über den übrigen Listen der Verwaltung. Die Abfrage selbst erledigt WordPress. */
add_action( 'restrict_manage_posts', static function ( string $typ ): void {
	if ( ! in_array( $typ, ekg_bereich_typen(), true ) || ! ekg_weitere_bereiche() ) {
		return;
	}
	if ( in_array( $typ, ekg_bereich_zeile_typen(), true ) ) {   // dort steht die Auswahl als Zeile über der Liste, siehe unten
		$wahl = sanitize_title( (string) get_query_var( 'bereich' ) );
		echo $wahl ? '<input type="hidden" name="bereich" value="' . esc_attr( $wahl ) . '">' : '';
		return;
	}
	echo '<label class="screen-reader-text" for="ekg-bereich-filter">Nach Bereich filtern</label>';
	wp_dropdown_categories( array(
		'taxonomy'          => 'bereich',
		'name'              => 'bereich',
		'id'                => 'ekg-bereich-filter',
		'value_field'       => 'slug',
		'selected'          => sanitize_title( (string) get_query_var( 'bereich' ) ),
		'show_option_none'  => 'Alle Bereiche',
		'option_none_value' => '',
		'hide_empty'        => false,
		'orderby'           => 'name',
	) );
} );

/**
 * Zeile „Bereiche: Alle (9) | Kirchengemeinde (5) | …“ über einer Liste der Verwaltung.
 *
 * @param array  $punkte Kürzel => array( Name, Zahl ), das leere Kürzel steht für alles.
 * @param string $wahl   Gewähltes Kürzel.
 * @param string $feld   Name in der Adresse.
 */
function ekg_bereich_zeile_html( array $punkte, string $wahl, string $feld ): string {
	$adresse = remove_query_arg( array( $feld, 'paged', 'filter_action', 'action', 'action2', '_wpnonce', '_wp_http_referer', 'trashed', 'untrashed', 'deleted', 'updated', 'locked', 'skipped', 'ids', 'message', 'error', 'ekg_hinweis', 'inhalt' ) );
	$teile   = array();
	foreach ( $punkte as $slug => [ $name, $zahl ] ) {
		$slug    = (string) $slug;
		$teile[] = '<li><a href="' . esc_url( '' !== $slug ? add_query_arg( $feld, $slug, $adresse ) : $adresse ) . '"' . ( $slug === $wahl ? ' class="current" aria-current="page"' : '' ) . '>'
			. esc_html( $name ) . ' <span class="count">(' . number_format_i18n( $zahl ) . ')</span></a>';
	}
	return '<nav aria-label="Nach Bereichen filtern"><ul class="subsubsub ekg-bereich-zeile" style="float:none"><li>Bereiche:&nbsp;</li>' . implode( " |</li>\n", $teile ) . '</li></ul></nav>';
}

/** Alle Bereiche für die Zeile: Kürzel => Name, die Kirchengemeinde zuerst. */
function ekg_bereich_namen(): array {
	return array( EKG_HAUPTBEREICH => html_entity_decode( ekg_bereich_daten( EKG_HAUPTBEREICH )['name'], ENT_QUOTES | ENT_HTML5, 'UTF-8' ) ) + ekg_weitere_bereiche();
}

/** Die Zeile für Inhalte wie Nachrichten und Termine. Suche, Status und Monat bleiben beim Wechsel erhalten und zählen mit. */
function ekg_bereich_zeile(): string {
	global $wp_query;
	$punkte = array();
	foreach ( array( '' => 'Alle' ) + ekg_bereich_namen() as $slug => $name ) {
		$abfrage         = array( 'bereich' => (string) $slug, 'meta_query' => $wp_query->get( 'meta_query' ) ?: array(), 'posts_per_page' => 1, 'paged' => 1, 'fields' => 'ids', 'update_post_meta_cache' => false, 'update_post_term_cache' => false );
		$punkte[ $slug ] = array( $name, ( new WP_Query( $abfrage + $wp_query->query ) )->found_posts );
	}
	return ekg_bereich_zeile_html( $punkte, sanitize_title( (string) get_query_var( 'bereich' ) ), 'bereich' );
}
add_action( 'load-edit.php', static function (): void {
	$typ = get_current_screen()->post_type;
	if ( in_array( $typ, ekg_bereich_zeile_typen(), true ) && ekg_weitere_bereiche() ) {
		// WordPress hat dort keine Stelle für eine zweite Zeile, deshalb die Ausgabe direkt vor „Alle | Veröffentlicht | …“.
		add_filter( "views_edit-$typ", static function ( array $links ): array {
			echo ekg_bereich_zeile(); // phpcs:ignore WordPress.Security.EscapeOutput
			return $links;
		} );
	}
} );

/** Spalte „Auch in“ in den Übersichten der Verwaltung. */
add_action( 'admin_init', static function (): void {
	foreach ( ekg_teilbare_typen() as $typ ) {
		add_filter( "manage_{$typ}_posts_columns", static function ( array $s ): array {
			$neu = array();
			foreach ( $s as $name => $titel ) {
				$neu[ $name ] = $titel;
				if ( 'taxonomy-bereich' === $name ) {
					$neu['ekg_auch_in'] = 'Auch in';
				}
			}
			return $neu;
		}, 20 );
		add_action( "manage_{$typ}_posts_custom_column", static function ( string $spalte, int $id ): void {
			if ( 'ekg_auch_in' === $spalte ) {
				echo esc_html( implode( ', ', array_map( static fn( $s ) => ekg_bereich_daten( $s )['name'], array_filter( get_post_meta( $id, 'ekg_auch_in' ) ) ) ) ?: '—' );
			}
		}, 10, 2 );
	}
} );
