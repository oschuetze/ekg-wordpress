<?php
/** Gemeinde > YouTube: Einrichtung, offene Zuordnungen und alle Videos. */
defined( 'ABSPATH' ) || exit;

/** Wer darf hier hinein? Festgelegt unter Gemeinde > Rollen & Rechte. Vor EKG Kern 0.20.0 nur Administratoren. */
function ekg_youtube_darf(): bool {
	return current_user_can( function_exists( 'ekg_abschnitt_recht' ) ? ekg_abschnitt_recht( 'youtube' ) : 'manage_options' );
}

add_filter( 'ekg_abschnitte', static fn( array $a ): array => $a + array( 'youtube' => array( 'name' => 'YouTube', 'text' => 'Videos abrufen und Gottesdiensten zuordnen. Kanal und Schlüssel bleiben bei der Administration.', 'seite' => 'ekg-youtube' ) ) );

add_action( 'admin_menu', static function (): void {
	add_submenu_page( 'ekg', 'YouTube', 'YouTube', function_exists( 'ekg_abschnitt_recht' ) ? ekg_abschnitt_recht( 'youtube' ) : 'manage_options', 'ekg-youtube', 'ekg_youtube_seite' );
}, 13 );

add_filter( 'ekg_hinweistexte', static fn( array $t ): array => $t + array(
	'yt_ok'           => 'Abgerufen. Neue Videos stehen unten in der Liste.',
	'yt_fehler'       => 'Der Abruf hat nicht geklappt. Der Grund steht unten bei „Letzter Abruf“.',
	'yt_google_ok'     => 'Google ist verbunden. Die Untertitel neuer Videos kommen jetzt von selbst.',
	'yt_google_fehler' => 'Google ist nicht verbunden. Der Grund steht unten bei „Untertitel von YouTube“.',
	'yt_laeuft'        => 'Gestartet. Das dauert meist ein bis zwei Minuten, die Seite aktualisiert sich von selbst.',
	'yt_datei_fehler'  => 'In der Datei stehen keine Untertitel. Bitte eine Datei im Format SRT oder VTT wählen.',
	'yt_frei'          => 'Freigegeben. Die Zusammenfassung ist online.',
	'yt_text_fehler'   => 'Nicht freigegeben: Die Zusammenfassung fehlt oder es ist kein Bild gewählt.',
	'yt_kanal_fehler' => 'Die Kanal-ID ist ungültig. Sie beginnt mit UC und hat 24 Zeichen. Der alte Wert gilt weiter.',
) );

/** Auswahl der Gottesdienste für ein Video: die am Tag des Titels, sonst die der Woche vor der Veröffentlichung. */
function ekg_youtube_auswahl( WP_Post $v ): array {
	$datum   = (string) get_post_meta( $v->ID, 'ekg_datum', true );
	$termin  = (int) get_post_meta( $v->ID, 'ekg_termin', true );
	$wahl    = array();
	$bis     = $datum ?: get_the_date( 'Y-m-d', $v );
	$termine = $datum ? ekg_gottesdienste_am( $datum ) : array();
	$termine = $termine ?: ekg_termine_liste( array( 'von' => wp_date( 'Y-m-d', strtotime( $bis . ' -14 days' ) ), 'bis' => $bis, 'art' => 'gottesdienst', 'anzahl' => 30, 'mit_ausgeblendeten' => true ) );
	foreach ( $termine as $t ) {
		$wahl[ $t['id'] . '|' . substr( $t['beginn'], 0, 10 ) ] = ekg_datum_text( $t['beginn'], 'D j.n.Y' ) . ', ' . ekg_termin_uhr( $t ) . ': ' . html_entity_decode( get_the_title( $t['id'] ), ENT_QUOTES | ENT_HTML5, 'UTF-8' );
	}
	$jetzt = $termin ? $termin . '|' . get_post_meta( $v->ID, 'ekg_termin_datum', true ) : '';
	if ( $jetzt && ! isset( $wahl[ $jetzt ] ) ) {
		$wahl[ $jetzt ] = html_entity_decode( get_the_title( $termin ), ENT_QUOTES | ENT_HTML5, 'UTF-8' );
	}
	return array( $wahl, $jetzt );
}

/** Knopf mit Linksymbol zum zugeordneten Gottesdienst. Leer, solange die Zuordnung nur ein Vorschlag oder der Gottesdienst nicht online ist. */
function ekg_youtube_termin_link( int $video, string $art ): string {
	$termin = in_array( $art, array( 'auto', 'hand' ), true ) ? (int) get_post_meta( $video, 'ekg_termin', true ) : 0;
	if ( ! $termin || 'publish' !== get_post_status( $termin ) ) {
		return '';
	}
	$url = ekg_termin_url( array( 'id' => $termin, 'beginn' => (string) get_post_meta( $video, 'ekg_termin_datum', true ) ) );
	return '<a class="button" href="' . esc_url( $url ) . '" target="_blank" rel="noopener" title="Gottesdienst ansehen" style="display:inline-flex;align-items:center;padding:0 9px;line-height:1"><span class="dashicons dashicons-admin-links" style="margin:0;line-height:1;vertical-align:middle" aria-hidden="true"></span><span class="screen-reader-text">Gottesdienst ansehen: ' . esc_html( get_the_title( $termin ) ) . '</span></a>';
}

function ekg_youtube_tabelle( array $videos ): void {
	$arten = array( 'auto' => 'automatisch', 'hand' => 'von Hand', 'vorschlag' => 'bitte bestätigen' );
	$mit   = function_exists( 'ekg_predigt_stand_text' );
	echo '<style>.ekg-yt-zuordnen{display:flex;gap:6px} @media (max-width:782px){.ekg-yt-zuordnen{flex-wrap:wrap}}</style>';
	echo '<table class="widefat striped"><thead><tr><th>Video</th><th>Gottesdienst</th><th>Zuordnung</th>' . ( $mit ? '<th>Zusammenfassung</th>' : '' ) . '</tr></thead><tbody>';
	foreach ( $videos as $v ) {
		[ $wahl, $jetzt ] = ekg_youtube_auswahl( $v );
		$art = (string) get_post_meta( $v->ID, 'ekg_zuordnung', true );
		echo '<tr><td><a href="' . esc_url( 'https://www.youtube.com/watch?v=' . get_post_meta( $v->ID, 'ekg_yt_id', true ) ) . '" target="_blank" rel="noopener">' . esc_html( get_the_title( $v ) ) . '</a></td><td><form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="ekg-yt-zuordnen"><input type="hidden" name="action" value="ekg_youtube_zuordnen"><input type="hidden" name="video" value="' . (int) $v->ID . '">';
		wp_nonce_field( 'ekg_youtube_zuordnen_' . $v->ID, '_wpnonce', false );
		echo '<select name="termin" aria-label="Gottesdienst zu ' . esc_attr( get_the_title( $v ) ) . '" style="max-width:26rem;min-width:0"><option value="">keiner</option>';
		foreach ( $wahl as $wert => $name ) {
			printf( '<option value="%s" %s>%s</option>', esc_attr( $wert ), selected( $jetzt, $wert, false ), esc_html( $name ) );
		}
		echo '</select><button class="button' . ( 'vorschlag' === $art ? ' button-primary' : '' ) . '">' . ( 'vorschlag' === $art ? 'Bestätigen' : 'Speichern' ) . '</button>' . ekg_youtube_termin_link( $v->ID, $art ) . '</form></td><td>' . esc_html( $arten[ $art ] ?? 'keine' ) . '</td>' . ( $mit ? '<td>' . ekg_predigt_tabelle_zelle( $v->ID ) . '</td>' : '' ) . '</tr>';
	}
	echo '</tbody></table>';
}

function ekg_youtube_seite(): void {
	echo '<div class="wrap"><h1>YouTube</h1>';
	ekg_admin_hinweis();
	if ( ! ekg_youtube_darf() ) {
		echo '<p>Die Videos pflegt die Kirchengemeinde.</p></div>';
		return;
	}
	if ( isset( $_GET['video'] ) && function_exists( 'ekg_predigt_verwaltung' ) ) {
		ekg_predigt_verwaltung( absint( $_GET['video'] ) );
		echo '</div>';
		return;
	}
	$o      = ekg_youtube_optionen();
	$stand  = (array) get_option( 'ekg_youtube_stand', array() );
	$offen  = ekg_videos_offen();
	$ziel   = esc_url( admin_url( 'admin-post.php' ) );
	if ( $offen ) {
		echo '<h2>Bitte bestätigen (' . count( $offen ) . ')</h2><p>An diesen Tagen gab es mehrere Gottesdienste. Bitte den richtigen wählen. Bis dahin steht das Video nur in der Videoliste.</p>';
		ekg_youtube_tabelle( $offen );
	}
	echo '<h2>Abruf</h2><p>Letzter Abruf: <strong>' . ( empty( $stand['zeit'] ) ? 'noch nie' : esc_html( wp_date( 'j. F Y, H:i', $stand['zeit'] ) ) . ' Uhr' ) . '</strong>' . ( empty( $stand['fehler'] ) ? '' : '<br><span style="color:#b32d2e">' . esc_html( $stand['fehler'] ) . '</span>' ) . '</p>';
	echo '<form method="post" action="' . $ziel . '"><input type="hidden" name="action" value="ekg_youtube_abrufen">';
	wp_nonce_field( 'ekg_youtube_abrufen' );
	submit_button( 'Jetzt abrufen', 'secondary', 'submit', false );
	echo '</form>';
	if ( current_user_can( 'manage_options' ) ) {
		echo '<h2>Einrichtung</h2><form method="post" action="' . $ziel . '"><input type="hidden" name="action" value="ekg_youtube">';
		wp_nonce_field( 'ekg_youtube' );
		echo '<table class="form-table"><tr><th><label for="y-kanal">Kanal-ID</label></th><td><input type="text" class="regular-text" id="y-kanal" name="kanal" value="' . esc_attr( $o['kanal'] ) . '"><p class="description">Beginnt mit UC. Bei YouTube unter Einstellungen &gt; Erweiterte Einstellungen.</p></td></tr>';
		echo '<tr><th><label for="y-schluessel">API-Schlüssel (freiwillig)</label></th><td><input type="password" class="regular-text" id="y-schluessel" name="schluessel" value="" autocomplete="off" placeholder="' . ( $o['schluessel'] ? 'gespeichert, zum Ändern neu eintragen' : '' ) . '"><p class="description">Ohne Schlüssel kommen die 15 neuesten Videos und alle folgenden. Mit einem kostenlosen Schlüssel für die „YouTube Data API v3“ aus einem Google-Konto der Gemeinde kommen auch alle älteren. Er wird verschlüsselt gespeichert.</p>' . ( $o['schluessel'] ? '<label><input type="checkbox" name="schluessel_weg" value="1"> Schlüssel löschen</label>' : '' ) . '</td></tr>';
		echo '</table>';
		submit_button( 'Speichern und abrufen' );
		echo '</form>';
		if ( function_exists( 'ekg_predigt_einstellungen' ) ) {
			ekg_predigt_einstellungen();
		} else {
			echo '<h2>Predigt-Zusammenfassungen</h2><p>Dafür bitte zuerst EKG Kern auf Version 0.36.0 oder neuer aktualisieren.</p>';
		}
	}
	$seite = max( 1, absint( $_GET['paged'] ?? 1 ) );
	$q     = new WP_Query( array( 'post_type' => 'ekg_video', 'posts_per_page' => 30, 'paged' => $seite ) );
	echo '<h2>Alle Videos (' . (int) $q->found_posts . ')</h2><p>Die Website erkennt den Gottesdienst am Datum im Titel, zum Beispiel „Predigt 14.05.2026 - 1. Könige 8“. Gab es an dem Tag mehrere, hilft die Uhrzeit im Titel („10 Uhr“) beim Vorschlag.</p>';
	if ( $q->posts ) {
		ekg_youtube_tabelle( $q->posts );
		echo '<div class="tablenav"><div class="tablenav-pages">' . wp_kses_post( (string) paginate_links( array( 'base' => add_query_arg( 'paged', '%#%', admin_url( 'admin.php?page=ekg-youtube' ) ), 'format' => '', 'current' => $seite, 'total' => $q->max_num_pages ) ) ) . '</div></div>';
	}
	echo '</div>';
}

add_action( 'admin_post_ekg_youtube', static function (): void {
	check_admin_referer( 'ekg_youtube' );
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( 'Keine Berechtigung.' );
	}
	$p     = wp_unslash( $_POST );
	$o     = ekg_youtube_optionen();
	$kanal = sanitize_text_field( $p['kanal'] ?? '' );
	$gut   = '' === $kanal || preg_match( '/^UC[A-Za-z0-9_-]{22}$/', $kanal );
	if ( $gut ) {
		$o['kanal'] = $kanal;
	}
	$neu = sanitize_text_field( $p['schluessel'] ?? '' );
	if ( $neu ) {
		$o['schluessel'] = EKG_Krypt::verschluesseln( $neu );
	} elseif ( ! empty( $p['schluessel_weg'] ) ) {
		$o['schluessel'] = '';
	}
	update_option( 'ekg_youtube', $o, false );
	if ( ! $gut ) {
		ekg_zurueck( 'ekg-youtube', 'yt_kanal_fehler' );
	}
	ekg_zurueck( 'ekg-youtube', $o['kanal'] ? ( is_wp_error( ekg_youtube_abrufen( true ) ) ? 'yt_fehler' : 'yt_ok' ) : 'gespeichert' );
} );

add_action( 'admin_post_ekg_youtube_abrufen', static function (): void {
	check_admin_referer( 'ekg_youtube_abrufen' );
	if ( ! ekg_youtube_darf() ) {
		wp_die( 'Keine Berechtigung.' );
	}
	ekg_zurueck( 'ekg-youtube', is_wp_error( ekg_youtube_abrufen( true ) ) ? 'yt_fehler' : 'yt_ok' );
} );

add_action( 'admin_post_ekg_youtube_zuordnen', static function (): void {
	$video = absint( $_POST['video'] ?? 0 );
	check_admin_referer( 'ekg_youtube_zuordnen_' . $video );
	if ( ! ekg_youtube_darf() || 'ekg_video' !== get_post_type( $video ) ) {
		wp_die( 'Keine Berechtigung.' );
	}
	[ $termin, $datum ] = array_pad( explode( '|', sanitize_text_field( wp_unslash( $_POST['termin'] ?? '' ) ) ), 2, '' );
	$termin = 'veranstaltung' === get_post_type( (int) $termin ) && ekg_datum( $datum ) ? (int) $termin : 0;
	ekg_video_verknuepfen( $video, $termin, $datum, 'hand' );
	ekg_zurueck( 'ekg-youtube' );
} );

add_filter( 'ekg_abkuerzungen', static function ( array $a ): array {
	if ( ekg_youtube_darf() ) {
		$n = count( ekg_videos_offen() );
		if ( $n ) {
			$a['Offen'][ 'Videos zuordnen: ' . $n ] = admin_url( 'admin.php?page=ekg-youtube' );
		}
		$a['Ansehen & ändern']['Videos'] = admin_url( 'admin.php?page=ekg-youtube' );
	}
	return $a;
} );
