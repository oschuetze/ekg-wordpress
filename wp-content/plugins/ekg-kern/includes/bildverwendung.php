<?php
/**
 * Mediathek: Bei jedem Bild und jeder Datei steht, wo sie verwendet werden. Die Listenansicht zeigt auf Wunsch nur Medien ohne Fundstelle.
 *
 * Gesucht wird bei jedem Öffnen neu, es gibt keinen Zwischenspeicher, der veralten könnte.
 * Gefunden werden Dateien im Text (Blöcke, Bilder und Links), in Angaben eines Inhalts und in Einstellungen.
 *
 * Andere Plugins melden ihre Angaben an:
 *   ekg_bild_felder         Feld eines Inhalts => array( Bezeichnung, Funktion, die aus dem Wert die Nummern der Medien liest )
 *   ekg_bild_einstellungen  Liste aus array( 'id' => Nummer, 'name' => Bezeichnung, 'url' => Adresse der Einstellung )
 */
defined( 'ABSPATH' ) || exit;

/** @return array<string, array{0:string, 1:callable}> */
function ekg_bild_felder(): array {
	return (array) apply_filters( 'ekg_bild_felder', array( '_thumbnail_id' => array( 'Beitragsbild', static fn( $wert ): array => array( (int) $wert ) ) ) );
}

/** @return array<int, array{id:int, name:string, url:string}> */
function ekg_bild_einstellungen(): array {
	$logos = array();
	foreach ( ekg_weitere_bereiche() as $slug => $name ) {
		$logos[] = array( 'id' => ekg_bereich_logo_id( $slug ), 'name' => 'Logo „' . $name . '“', 'url' => admin_url( 'admin.php?page=ekg&bereich=' . $slug ) );
	}
	return (array) apply_filters( 'ekg_bild_einstellungen', array(
		array( 'id' => ekg_logo_id(), 'name' => 'Logo der Website', 'url' => admin_url( 'admin.php?page=ekg-einrichtung' ) ),
		array( 'id' => (int) get_option( 'site_icon' ), 'name' => 'Icon im Browser-Tab', 'url' => admin_url( 'admin.php?page=ekg-einrichtung' ) ),
		array( 'id' => (int) get_theme_mod( 'custom_logo' ), 'name' => 'Logo im Design', 'url' => admin_url( 'site-editor.php' ) ),
		...$logos,
	) );
}

/** Dateipfade aller Medien (ab dem Upload-Ordner) => Nummer. */
function ekg_medien_pfade(): array {
	global $wpdb;
	$pfade = array();
	foreach ( $wpdb->get_results( "SELECT post_id, meta_value FROM $wpdb->postmeta WHERE meta_key = '_wp_attached_file'" ) as $z ) {
		$pfade[ $z->meta_value ] = (int) $z->post_id;
	}
	return $pfade;
}

/** Zu welchem Medium gehört diese Datei? WordPress legt zu großen Bildern „-scaled“ an, zu jedem Bild Größen wie „-300x200“ und zu PDFs eine Vorschau „-pdf.jpg“. */
function ekg_medium_zu_pfad( string $pfad, array $pfade ): int {
	if ( isset( $pfade[ $pfad ] ) ) {
		return $pfade[ $pfad ];
	}
	if ( ! preg_match( '~^(.+?)(?:-\d+x\d+)?\.(\w+)$~', $pfad, $t ) ) {
		return 0;
	}
	[ , $stamm, $endung ] = $t;
	return $pfade[ "$stamm.$endung" ] ?? $pfade[ "$stamm-scaled.$endung" ] ?? $pfade[ "$stamm-rotated.$endung" ]
		?? ( str_ends_with( $stamm, '-pdf' ) ? $pfade[ substr( $stamm, 0, -4 ) . '.pdf' ] ?? 0 : 0 );
}

/** Alle Medien in einem Text: an der Nummer im Block, in der klassischen Galerie und an der Adresse der Datei. */
function ekg_medien_im_text( string $text, array $pfade ): array {
	$ids = array();
	preg_match_all( '~<!-- wp:(?:image|cover|media-text|file|video|audio|gallery) (\{.*?\}) /?-->~s', $text, $bloecke );
	foreach ( $bloecke[1] as $json ) {
		$a   = (array) json_decode( $json, true );
		$ids = array_merge( $ids, array( $a['id'] ?? 0, $a['mediaId'] ?? 0 ), (array) ( $a['ids'] ?? array() ) );
	}
	preg_match_all( '~\[(?:gallery|playlist)[^\]]*\bids=["\']?([\d, ]+)~', $text, $galerien );
	foreach ( $galerien[1] as $liste ) {
		$ids = array_merge( $ids, explode( ',', $liste ) );
	}
	$ordner = (string) wp_parse_url( wp_get_upload_dir()['baseurl'], PHP_URL_PATH );
	preg_match_all( '~' . preg_quote( $ordner, '~' ) . '/([^"\'\s<>()\\\\?#&;]+)~', str_replace( '\/', '/', $text ), $adressen );
	foreach ( array_unique( $adressen[1] ) as $pfad ) {
		$ids[] = ekg_medium_zu_pfad( rawurldecode( $pfad ), $pfade );
	}
	return array_values( array_unique( array_filter( array_map( 'intval', $ids ) ) ) );
}

/**
 * Verzeichnis aller Fundstellen in Inhalten. Die Mediathek fragt für viele Bilder auf einmal, deshalb gilt es für den ganzen Aufruf.
 *
 * @return array<int, array<int, string[]>> Nummer des Mediums => Nummer des Inhalts => Bezeichnungen
 */
function ekg_medien_verzeichnis( bool $neu = false ): array {
	static $verzeichnis = null;
	if ( null !== $verzeichnis && ! $neu ) {
		return $verzeichnis;
	}
	global $wpdb;
	$verzeichnis = array();
	$merken      = static function ( array $medien, int $inhalt, string $name ) use ( &$verzeichnis ): void {
		foreach ( $medien as $id ) {
			if ( $id > 0 && ! in_array( $name, $verzeichnis[ $id ][ $inhalt ] ?? array(), true ) ) {
				$verzeichnis[ $id ][ $inhalt ][] = $name;
			}
		}
	};
	$pfade  = ekg_medien_pfade();
	$ordner = '%' . $wpdb->esc_like( basename( wp_get_upload_dir()['basedir'] ) ) . '%';
	$inhalt = "p.post_type NOT IN ( 'attachment', 'revision' ) AND p.post_status NOT IN ( 'auto-draft', 'inherit' )";

	$felder = ekg_bild_felder();
	$namen  = implode( ',', array_fill( 0, count( $felder ), '%s' ) );
	// phpcs:ignore WordPress.DB.PreparedSQL
	foreach ( $wpdb->get_results( $wpdb->prepare( "SELECT m.post_id, m.meta_key, m.meta_value FROM $wpdb->postmeta m JOIN $wpdb->posts p ON p.ID = m.post_id WHERE $inhalt AND ( m.meta_key IN ( $namen ) OR m.meta_value LIKE %s )", ...array_keys( $felder ), ...array( $ordner ) ) ) as $z ) {
		if ( isset( $felder[ $z->meta_key ] ) ) {
			$merken( array_map( 'intval', $felder[ $z->meta_key ][1]( maybe_unserialize( $z->meta_value ) ) ), (int) $z->post_id, $felder[ $z->meta_key ][0] );
		} else {
			$merken( ekg_medien_im_text( $z->meta_value, $pfade ), (int) $z->post_id, 'Weitere Angabe' );
		}
	}
	// phpcs:ignore WordPress.DB.PreparedSQL
	foreach ( $wpdb->get_results( $wpdb->prepare( "SELECT p.ID, p.post_content, p.post_excerpt FROM $wpdb->posts p WHERE $inhalt AND ( p.post_content LIKE %s OR p.post_content LIKE '%%<!-- wp:%%\"id\":%%' OR p.post_content LIKE '%%<!-- wp:%%\"mediaId\":%%' OR p.post_content LIKE '%%ids=%%' OR p.post_excerpt LIKE %s )", $ordner, $ordner ) ) as $z ) {
		$merken( ekg_medien_im_text( $z->post_content . "\n" . $z->post_excerpt, $pfade ), (int) $z->ID, 'Im Text' );
	}
	return $verzeichnis;
}

/**
 * Wo wird dieses Bild oder diese Datei verwendet?
 *
 * @return array<int, array{titel:string, art:string, url:string}> Inhalte, die die angemeldete Person nicht sehen darf, stehen ohne Titel darin.
 */
function ekg_bild_verwendung( int $id ): array {
	$liste = array();
	foreach ( ekg_bild_einstellungen() as $e ) {
		if ( $id > 0 && $id === (int) $e['id'] ) {
			$liste[] = array( 'titel' => $e['name'], 'art' => 'Einstellung', 'url' => current_user_can( 'manage_options' ) ? $e['url'] : '' );
		}
	}
	$inhalte = ekg_medien_verzeichnis()[ $id ] ?? array();
	_prime_post_caches( array_keys( $inhalte ), false, true );
	// Zuerst, was online ist, zuletzt der Papierkorb.
	$rang = static fn( int $p ): int => array( 'publish' => 0, 'trash' => 2 )[ get_post_status( $p ) ] ?? 1;
	uksort( $inhalte, static fn( int $a, int $b ): int => array( $rang( $a ), $b ) <=> array( $rang( $b ), $a ) );
	foreach ( $inhalte as $inhalt => $namen ) {
		$post = get_post( $inhalt );
		if ( ! $post ) {
			continue;
		}
		$typ      = get_post_type_object( $post->post_type );
		$sichtbar = is_post_publicly_viewable( $post );
		$art      = $typ ? $typ->labels->singular_name : $post->post_type;
		if ( ! $sichtbar && ! current_user_can( 'edit_post', $inhalt ) ) {
			$liste[] = array( 'titel' => 'Inhalt ohne Zugriff für Sie', 'art' => $art, 'url' => '' );
			continue;
		}
		$status = 'publish' === $post->post_status ? '' : ( get_post_status_object( $post->post_status )->label ?? '' );
		if ( 'trash' !== $post->post_status && ekg_aenderung_original( $inhalt ) ) {
			$status = 'Änderung, noch nicht freigegeben';
		}
		$liste[] = array(
			'titel' => trim( wp_strip_all_tags( html_entity_decode( get_the_title( $post ), ENT_QUOTES | ENT_HTML5, 'UTF-8' ) ) ) ?: ( $post->post_name ?: 'Ohne Titel' ),
			'art'   => implode( ', ', array_filter( array( $art, implode( ' und ', $namen ), $status ) ) ),
			'url'   => 'trash' === $post->post_status ? '' : ( (string) get_edit_post_link( $post, 'raw' ) ?: ( $sichtbar ? (string) get_permalink( $post ) : '' ) ),
		);
	}
	return $liste;
}

function ekg_bild_verwendung_html( int $id, int $anzahl = 8 ): string {
	$zeilen = array_map( static function ( array $v ): string {
		// Neuer Tab: Im Auswahlfenster ginge sonst der gerade bearbeitete Inhalt verloren.
		$titel = $v['url'] ? '<a href="' . esc_url( $v['url'] ) . '" target="_blank" rel="noopener">' . esc_html( $v['titel'] ) . '<span class="screen-reader-text"> (öffnet in neuem Tab)</span></a>' : esc_html( $v['titel'] );
		return '<li>' . $titel . ' <span class="ekg-verwendung-art">' . esc_html( $v['art'] ) . '</span></li>';
	}, ekg_bild_verwendung( $id ) );
	if ( ! $zeilen ) {
		return '';
	}
	$rest = array_slice( $zeilen, $anzahl );
	return '<ul class="ekg-verwendung">' . implode( '', array_slice( $zeilen, 0, $anzahl ) ) . '</ul>'
		. ( $rest ? '<details class="ekg-verwendung-rest"><summary>' . count( $rest ) . ' weitere anzeigen</summary><ul class="ekg-verwendung">' . implode( '', $rest ) . '</ul></details>' : '' );
}

/** Details in der Mediathek, im Auswahlfenster und unter „Medien bearbeiten“, zwischen „Nicht beschneiden“ (Rang 15) und Bildbereich (Rang 20). */
add_filter( 'attachment_fields_to_edit', static function ( array $felder, WP_Post $bild ): array {
	$html = ekg_bild_verwendung_html( $bild->ID );
	$felder['ekg_verwendung'] = array(
		'label' => 'Verwendet in',
		'input' => 'html',
		'html'  => $html ?: '<p class="ekg-verwendung-keine">Keine Fundstelle auf dieser Website. Links aus Mails oder von anderen Websites sind hier nicht zu sehen.</p>',
	);
	return $felder;
}, 18, 2 );

/** Listenansicht: Spalte und Filter „nur nicht verwendete“. */
add_filter( 'manage_media_columns', static function ( array $spalten ): array {
	$neu = array();
	foreach ( $spalten as $k => $name ) {
		$neu[ $k ] = $name;
		if ( 'ekg_copyright' === $k ) {
			$neu['ekg_verwendung'] = 'Verwendet in';
		}
	}
	return $neu + array( 'ekg_verwendung' => 'Verwendet in' );
}, 20 );
add_action( 'manage_media_custom_column', static function ( string $spalte, int $id ): void {
	if ( 'ekg_verwendung' === $spalte ) {
		echo ekg_bild_verwendung_html( $id, 2 ) ?: 'keine Fundstelle'; // phpcs:ignore WordPress.Security.EscapeOutput
	}
}, 10, 2 );
add_action( 'restrict_manage_posts', static function ( string $typ ): void {
	if ( 'attachment' === $typ ) {
		printf( '<label class="alignleft" style="margin:6px 8px 0 0"><input type="checkbox" name="ekg_nicht_verwendet" value="1" %s> nur nicht verwendete</label>', checked( ! empty( $_GET['ekg_nicht_verwendet'] ), true, false ) );
	}
}, 11 );
add_action( 'pre_get_posts', static function ( WP_Query $q ): void {
	if ( is_admin() && $q->is_main_query() && 'attachment' === $q->get( 'post_type' ) && ! empty( $_GET['ekg_nicht_verwendet'] ) ) {
		$verwendet = array_merge( array_keys( ekg_medien_verzeichnis() ), array_column( ekg_bild_einstellungen(), 'id' ) );
		$q->set( 'post__not_in', array_merge( (array) $q->get( 'post__not_in' ), array_filter( array_map( 'intval', $verwendet ) ) ) );
	}
} );

/** Die Gestaltung der Mediathek fehlt in der Liste und unter „Medien bearbeiten“, dort lädt das Auswahlfenster nicht. */
add_action( 'admin_enqueue_scripts', static function (): void {
	if ( in_array( get_current_screen()->id ?? '', array( 'upload', 'attachment' ), true ) ) {
		wp_enqueue_style( 'ekg-kern-mediathek', EKG_KERN_URL . 'assets/mediathek.css', array(), EKG_KERN_VERSION );
	}
} );
