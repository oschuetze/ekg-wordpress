<?php
/** Videos auf der Website. Das Vorschaubild kommt vom eigenen Server, YouTube erst nach dem Klick. */
defined( 'ABSPATH' ) || exit;

/** $knopf_unten: „Video ansehen“ als Knopf unter dem Text statt im Bild. Das Bild startet das Video dann auch, aber nur für Maus und Finger, damit derselbe Link nicht zweimal vorgelesen wird. */
function ekg_video_html( string $yt, string $titel, string $datum = '', string $ebene = 'h3', string $zusatz = '', bool $knopf_unten = false ): string {
	wp_enqueue_style( 'ekg-youtube' );
	wp_enqueue_script( 'ekg-youtube' );
	$bild = ekg_video_bild_url( $yt );
	$ziel = 'href="' . esc_url( 'https://www.youtube.com/watch?v=' . $yt ) . '" rel="noopener"';
	$name = '<span>Video ansehen<span class="sr-only">: ' . esc_html( $titel ) . '</span></span>';
	return '<article class="ekg-video"><div class="flaeche" data-ekg-video="' . esc_attr( $yt ) . '" data-titel="' . esc_attr( $titel ) . '">'
		. ( $bild ? '<img src="' . esc_url( $bild ) . '" alt="" loading="lazy" width="1280" height="720">' : '' )
		. ( $knopf_unten ? '<a class="abspielen-bild" ' . $ziel . ' tabindex="-1" aria-hidden="true"></a>' : '<a class="abspielen" ' . $ziel . '><span class="pfeil" aria-hidden="true"></span>' . $name . '</a>' ) . '</div>'
		. '<div class="ekg-video-text"><' . $ebene . '>' . esc_html( $titel ) . '</' . $ebene . '>' . ( $datum ? '<p class="wann">' . esc_html( $datum ) . '</p>' : '' ) . $zusatz . ( $knopf_unten ? '<p class="knopf"><a class="btn abspielen-knopf" ' . $ziel . '>' . $name . '</a></p>' : '' ) . '</div></article>';
}

const EKG_VIDEO_HINWEIS = '<p class="ekg-video-hinweis">Erst wenn Sie ein Video starten, werden Daten an YouTube (Google) übertragen.</p>';

/** Ein gespeichertes Video, mit Link zum Gottesdienst, wenn es einen gibt. */
function ekg_video_eintrag( WP_Post $v, string $ebene = 'h3', bool $mit_termin = true, bool $knopf_unten = false ): string {
	$datum  = (string) get_post_meta( $v->ID, 'ekg_datum', true );
	$termin = (int) get_post_meta( $v->ID, 'ekg_termin', true );
	$zusatz = '';
	if ( $mit_termin && $termin && 'publish' === get_post_status( $termin ) && 'vorschlag' !== get_post_meta( $v->ID, 'ekg_zuordnung', true ) ) {
		$zusatz = '<p><a href="' . esc_url( ekg_termin_url( array( 'id' => $termin, 'beginn' => (string) get_post_meta( $v->ID, 'ekg_termin_datum', true ) ) ) ) . '">Zum Gottesdienst</a></p>';
	}
	if ( ! $knopf_unten && function_exists( 'ekg_predigt_html' ) ) {
		$zusatz .= ekg_predigt_html( $v, ! $mit_termin );   // auf der Seite des Gottesdienstes gleich lesbar, in Listen zum Aufklappen
	}
	return ekg_video_html( (string) get_post_meta( $v->ID, 'ekg_yt_id', true ), html_entity_decode( get_the_title( $v ), ENT_QUOTES | ENT_HTML5, 'UTF-8' ), ekg_datum_text( $datum ?: get_the_date( 'Y-m-d', $v ) ), $ebene, $zusatz, $knopf_unten );
}

/** Adresse eines Videos auf der eigenen Website: beim Gottesdienst, sonst einzeln unter „Predigten & Videos“. Nur ohne diese Seite YouTube. */
function ekg_video_adresse( int $video ): string {
	$termin = (int) get_post_meta( $video, 'ekg_termin', true );
	if ( $termin && 'publish' === get_post_status( $termin ) && 'vorschlag' !== get_post_meta( $video, 'ekg_zuordnung', true ) ) {
		return ekg_termin_url( array( 'id' => $termin, 'beginn' => (string) get_post_meta( $video, 'ekg_termin_datum', true ) ) );
	}
	$yt    = (string) get_post_meta( $video, 'ekg_yt_id', true );
	$seite = get_page_by_path( 'predigten' );
	return $seite && 'publish' === $seite->post_status ? add_query_arg( 'video', $yt, get_permalink( $seite ) ) : 'https://www.youtube.com/watch?v=' . $yt;
}

add_action( 'init', static function (): void {
	wp_register_style( 'ekg-youtube', plugins_url( 'assets/youtube.css', __DIR__ ), array(), EKG_YOUTUBE_VERSION );
	wp_register_script( 'ekg-predigt-bibel', plugins_url( 'assets/predigt-bibel.js', __DIR__ ), array(), EKG_YOUTUBE_VERSION, array( 'in_footer' => true, 'strategy' => 'defer' ) );
	wp_register_script( 'ekg-youtube', plugins_url( 'assets/youtube.js', __DIR__ ), array(), EKG_YOUTUBE_VERSION, array( 'in_footer' => true, 'strategy' => 'defer' ) );

	ekg_block( 'videos', 'Predigten & Videos', 'Alle Videos des YouTube-Kanals, neueste zuerst, mit Suche und Seitenzahlen.', 'video-alt3',
		array( 'anzahl' => array( 'type' => 'integer', 'label' => 'Videos je Seite', 'default' => 12 ) ),
		static function ( array $a ): string {
			$seite = max( 1, absint( $_GET['videoseite'] ?? 1 ) );
			$suche = is_string( $_GET['video'] ?? null ) ? mb_substr( sanitize_text_field( wp_unslash( $_GET['video'] ) ), 0, 80 ) : '';
			$eins  = ekg_youtube_id( $suche ) ? ekg_video_finden( $suche ) : 0;   // Link auf ein einzelnes Video
			$je    = max( 1, min( 48, $a['anzahl'] ) );
			// Das Auswahlfeld „Videos pro Seite“ bringt das Theme „EKG Kirchenfenster“ ab 0.12.0 mit.
			$stufen = function_exists( 'ekg_anzahl_feld' ) ? ekg_anzahl_stufen( $je, array( 12, 24, 48 ) ) : array();
			$q     = new WP_Query( array( 'post_type' => 'ekg_video', 'post_status' => 'publish', 'posts_per_page' => $stufen ? ekg_anzahl_gewaehlt( $stufen ) : $je, 'paged' => $seite ) + ( $eins ? array( 'p' => $eins ) : array( 's' => $suche ) ) );
			if ( ! $q->posts && ! $suche ) {
				return ekg_leerhinweis( 'Noch keine Videos abgerufen: Gemeinde > YouTube.' ) ?: '<p>Zurzeit gibt es keine Videos.</p>';
			}
			$html = '<form class="suchform" method="get" action=""><label for="videosuche">Video suchen, zum Beispiel nach Bibelstelle oder Thema</label><div><input type="search" id="videosuche" name="video" value="' . esc_attr( $eins ? '' : $suche ) . '"><button class="btn" type="submit">Suchen</button></div></form>';
			if ( $eins ) {
				$html .= '<p><a href="' . esc_url( remove_query_arg( array( 'video', 'videoseite' ) ) ) . '">Alle Videos zeigen</a></p>';
			} elseif ( $suche ) {
				$html .= '<p role="status">' . ( $q->found_posts ? (int) $q->found_posts . ' Videos' : 'Kein Video' ) . ' zu „' . esc_html( $suche ) . '“. <a href="' . esc_url( remove_query_arg( array( 'video', 'videoseite' ) ) ) . '">Alle Videos zeigen</a></p>';
			}
			$html  .= '<div class="ekg-videos">' . implode( '', array_map( static fn( $v ) => ekg_video_eintrag( $v, 'h2' ), $q->posts ) ) . '</div>' . ( $q->posts ? EKG_VIDEO_HINWEIS : '' );
			$zahlen = $q->max_num_pages > 1 ? paginate_links( array( 'base' => add_query_arg( 'videoseite', '%#%' ), 'format' => '', 'current' => $seite, 'total' => $q->max_num_pages, 'type' => 'list', 'prev_text' => 'Neuere', 'next_text' => 'Ältere' ) ) : '';
			$feld   = $stufen ? ekg_anzahl_feld( $stufen, (int) $q->found_posts, (string) get_permalink( get_queried_object_id() ), 'Videos', array( 'video' => $suche ) ) : '';
			return '<div ' . get_block_wrapper_attributes() . '>' . $html . ( $zahlen ? '<nav class="seitenzahlen" aria-label="Seiten">' . $zahlen . '</nav>' : '' ) . $feld . '</div>';
		}
	);

	ekg_block( 'neuestes-video', 'Neuestes Video', 'Das neueste Video des Kanals, für die Startseite. Ohne Videos bleibt der Block unsichtbar.', 'video-alt3',
		array( 'titel' => array( 'type' => 'string', 'label' => 'Überschrift', 'default' => 'Neuestes Video' ) ),
		static function ( array $a ): string {
			$v = get_posts( array( 'post_type' => 'ekg_video', 'numberposts' => 1 ) );
			if ( ! $v ) {
				return ekg_leerhinweis( 'Hier erscheint das neueste Video, sobald der YouTube-Abruf eingerichtet ist.' );
			}
			$alle = get_page_by_path( 'predigten' );
			return '<section ' . get_block_wrapper_attributes( array( 'class' => 'neuestes-video' ) ) . '><div class="leiste-kopf"><h2 class="titel">' . esc_html( $a['titel'] ) . '</h2>' . ( $alle ? '<p><a href="' . esc_url( get_permalink( $alle ) ) . '">Alle Videos →</a></p>' : '' ) . '</div>' . ekg_video_eintrag( $v[0], 'h3', true, true ) . EKG_VIDEO_HINWEIS . '</section>';
		}
	);

	ekg_block( 'video', 'Einzelnes YouTube-Video', 'Für Seiten und Nachrichten. Lädt erst nach einem Klick, anders als der YouTube-Block von WordPress.', 'video-alt3',
		array( 'adresse' => array( 'type' => 'string', 'label' => 'Adresse des Videos', 'default' => '' ), 'titel' => array( 'type' => 'string', 'label' => 'Titel (leer = Titel bei YouTube, wenn das Video vom eigenen Kanal ist)', 'default' => '' ) ),
		static function ( array $a ): string {
			$yt = ekg_youtube_id_aus( $a['adresse'] );
			if ( ! $yt ) {
				return ekg_leerhinweis( 'Bitte rechts die Adresse eines YouTube-Videos eintragen.' );
			}
			$da = ekg_video_finden( $yt );
			if ( ! $da && ekg_ist_vorschau() ) {
				ekg_video_bild_holen( $yt );   // fremdes Video: Bild beim Bearbeiten holen, nicht beim Besuch
			}
			return '<div ' . get_block_wrapper_attributes() . '>' . ekg_video_html( $yt, $a['titel'] ?: ( $da ? html_entity_decode( get_the_title( $da ), ENT_QUOTES | ENT_HTML5, 'UTF-8' ) : 'Video' ), '', 'h3', $da && function_exists( 'ekg_predigt_html' ) ? ekg_predigt_html( get_post( $da ), false ) : '' ) . EKG_VIDEO_HINWEIS . '</div>';
		},
		'ueberall'
	);

	ekg_block( 'video-zum-termin', 'Video zum Gottesdienst', 'Das zugeordnete Video auf der Seite des Gottesdienstes.', 'video-alt3', array(),
		static function ( array $a, string $i, $b ): string {
			$id = ekg_block_inhalt( $b );
			$t  = 'veranstaltung' === get_post_type( $id ) ? ekg_termin_einzeln( $id ) : null;
			if ( ! $t ) {
				return '';
			}
			$html   = '';
			$videos = ekg_videos_zum_termin( $id, substr( $t['beginn'], 0, 10 ) );
			if ( $videos ) {
				$html = '<h2>Predigt zum Nachhören</h2>' . implode( '', array_map( static fn( $v ) => ekg_video_eintrag( $v, 'h3', false ), $videos ) ) . EKG_VIDEO_HINWEIS;
			}
			return $html ? '<section ' . get_block_wrapper_attributes( array( 'class' => 'video-zum-termin' ) ) . '>' . $html . '</section>' : '';
		},
		'vorlage'
	);
} );

add_filter( 'ekg_bausteine', static function ( array $b ): array {
	$b['youtube'] = array(
		'seite' => array( 'pfad' => 'predigten', 'titel' => 'Predigten & Videos', 'text' => 'Predigten und Gottesdienste zum Ansehen und Nachhören.', 'inhalt' => '<!-- wp:ekg/videos /-->' ),
		'menue' => array( 'unter' => '/gottesdienste/', 'ziel' => '/predigten/', 'titel' => 'Predigten & Videos' ),
	);
	return $b;
} );
