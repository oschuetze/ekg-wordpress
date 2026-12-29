<?php
/** Gemeinde > YouTube: Einrichtung der Zusammenfassungen und die Seite zu einem einzelnen Video. */
defined( 'ABSPATH' ) || exit;

function ekg_predigt_url( int $video ): string {
	return admin_url( 'admin.php?page=ekg-youtube&video=' . $video );
}

function ekg_predigt_stand_text( array $p ): string {
	$texte = array(
		''           => 'keine',
		'untertitel' => ekg_google_verbunden() ? 'wartet auf Untertitel' : 'Untertitel fehlen',
		'texte'      => 'wird erstellt',
		'punkte'     => 'wird erstellt',
		'bilder'     => 'Bilder entstehen',
		'mail'       => 'Mail steht an',
		'wartet'     => 'wartet auf Freigabe',
		'frei'       => 'freigegeben',
		'abgelehnt'  => 'nicht veröffentlichen',
	);
	return $p['halt'] ? 'angehalten' : ( $texte[ $p['stand'] ] ?? '' );
}

function ekg_predigt_tabelle_zelle( int $video ): string {
	$p = ekg_predigt( $video );
	return '<a href="' . esc_url( ekg_predigt_url( $video ) ) . '">' . esc_html( ekg_predigt_stand_text( $p ) ) . '<span class="screen-reader-text">: ' . esc_html( ekg_video_titel( $video ) ) . '</span></a>';
}

/* ---------- Einrichtung ---------- */

function ekg_predigt_einstellungen(): void {
	$o    = ekg_predigt_optionen();
	$g    = ekg_google_optionen();
	$ziel = esc_url( admin_url( 'admin-post.php' ) );
	$ja   = static fn( bool $gut, string $text ): string => '<li>' . ( $gut ? '✅ ' : '⬜ ' ) . $text . '</li>';
	echo '<h2 id="predigt">Predigt-Zusammenfassungen</h2><p style="max-width:46rem">Aus den Untertiteln eines Videos schreibt KI eine Zusammenfassung, nennt die Hauptpunkte und erzeugt zwei Bilder für Social Media. Wer gepredigt hat, bekommt eine Mail und gibt frei. Vorher erscheint nichts. Das vollständige Transkript sehen nur Angemeldete.</p><ul>'
		. $ja( ekg_ki_bereit(), '<a href="' . esc_url( admin_url( 'admin.php?page=ekg-ki' ) ) . '">KI-Zugang</a> ist eingetragen' )
		. $ja( (bool) is_email( $o['ersatz'] ), 'Ersatzkontakt ist eingetragen' )
		. $ja( ekg_google_verbunden(), 'Untertitel kommen von selbst von YouTube (freiwillig, sonst je Video eine Datei hochladen)' )
		. $ja( ekg_predigt_bild_moeglich(), 'EKG Social Media ist aktiv (nur für die Bilder nötig)' ) . '</ul>';

	echo '<form method="post" action="' . $ziel . '"><input type="hidden" name="action" value="ekg_predigt_einstellungen">';
	wp_nonce_field( 'ekg_predigt_einstellungen' );
	$zeilen = array();
	foreach ( $o['adressen'] as $name => $mail ) {
		$zeilen[] = $name . ' = ' . $mail;
	}
	echo '<table class="form-table"><tr><th>Neue Videos</th><td><label><input type="checkbox" name="automatisch" value="1"' . checked( $o['automatisch'], true, false ) . '> Bei neuen Predigten von selbst eine Zusammenfassung erstellen und zum Prüfen schicken</label><p class="description">Gilt für Videos, die ab dem Einschalten erscheinen. Zu älteren Videos geht es unten in der Liste, Spalte „Zusammenfassung“.</p></td></tr>';
	echo '<tr><th><label for="p-ersatz">Ersatzkontakt</label></th><td><input type="email" class="regular-text" id="p-ersatz" name="ersatz" value="' . esc_attr( $o['ersatz'] ) . '"><p class="description">Bekommt die Mail, wenn zu einem Namen keine Adresse hinterlegt ist oder nicht feststeht, wer gepredigt hat.</p></td></tr>';
	echo '<tr><th><label for="p-adressen">Weitere Adressen</label></th><td><textarea class="large-text" style="max-width:34rem" rows="4" id="p-adressen" name="adressen" placeholder="Kim Beispiel = kim@example.org">' . esc_textarea( implode( "\n", $zeilen ) ) . '</textarea><p class="description">Je Zeile ein Name und eine Adresse, zum Beispiel für Gäste. Die Website vergleicht den Namen mit „Predigt“ am Gottesdienst. Sie sucht zuerst hier, dann unter Personen und bei den Benutzerkonten. Titel wie „Pfarrer“ stören nicht.</p></td></tr></table>';
	submit_button( 'Speichern' );
	echo '</form>';

	echo '<h3>Untertitel von YouTube</h3><p>' . ( ekg_google_verbunden() ? 'Verbunden seit ' . esc_html( wp_date( 'd.m.Y', (int) $g['seit'] ) ) . '.' : 'Noch nicht verbunden.' ) . ( $g['fehler'] ? '<br><span style="color:#b32d2e">' . esc_html( $g['fehler'] ) . '</span>' : '' ) . '</p>';
	$c       = ekg_google_client();
	$adresse = '<br><code>' . esc_html( ekg_google_rueckadresse() ) . '</code>';
	$warnung = '<li>Beim Verbinden warnt Google, dass die App nicht überprüft ist. Das ist die eigene App, deshalb über „Erweitert“ fortfahren und ein Konto wählen, das den Kanal verwaltet.</li></ol>';
	$felder  = '<table class="form-table"><tr><th><label for="g-id">Client-ID</label></th><td><input type="text" class="regular-text" id="g-id" name="id" value="' . esc_attr( $g['id'] ) . '" autocomplete="off"></td></tr><tr><th><label for="g-geheim">Clientschlüssel</label></th><td><input type="password" class="regular-text" id="g-geheim" name="geheim" value="" autocomplete="new-password" placeholder="' . ( $g['geheim'] ? 'gespeichert, zum Ändern neu eintragen' : '' ) . '"></td></tr></table>';
	echo '<details' . ( ekg_google_verbunden() ? '' : ' open' ) . '><summary>Verbindung einrichten</summary><p style="max-width:46rem">YouTube gibt Untertitel nur an ein Google-Konto, das den Kanal verwaltet. Der API-Schlüssel genügt dafür nicht. ';
	if ( $c['geteilt'] ) {
		echo '<strong>Client-ID und Clientschlüssel sind schon da:</strong> Es gelten die Angaben zum Google-Unternehmensprofil unter <a href="' . esc_url( EKG_Social_Settings::page_url() ) . '">Einstellungen > Social Media</a>. In der <a href="https://console.cloud.google.com/" target="_blank" rel="noopener">Google Cloud Console</a> im selben Projekt:</p><ol style="max-width:46rem"><li>Beim vorhandenen OAuth-Client diese Weiterleitungs-URI <strong>zusätzlich</strong> eintragen, die bisherige bleibt stehen:' . $adresse . '</li><li>„YouTube Data API v3“ aktivieren, falls noch nicht geschehen.</li><li>Unter „Google Auth Platform“ bei „Zielgruppe“ („Audience“) prüfen, dass die App auf <strong>In production</strong> steht. Sonst endet die Verbindung nach sieben Tagen.</li>' . $warnung;
	} else {
		echo 'In der <a href="https://console.cloud.google.com/" target="_blank" rel="noopener">Google Cloud Console</a>:</p><ol style="max-width:46rem"><li>„YouTube Data API v3“ aktivieren.</li><li>Unter „Google Auth Platform“ die App anlegen und bei „Zielgruppe“ („Audience“) auf <strong>In production</strong> stellen, sonst endet die Verbindung nach sieben Tagen.</li><li>Eine OAuth-Client-ID vom Typ „Webanwendung“ anlegen und als Weiterleitungs-URI eintragen:' . $adresse . '</li>' . $warnung;
	}
	echo '<form method="post" action="' . $ziel . '"><input type="hidden" name="action" value="ekg_youtube_google">';
	wp_nonce_field( 'ekg_youtube_google' );
	echo $c['geteilt'] ? '<details style="margin:1em 0"><summary>Stattdessen andere Zugangsdaten verwenden</summary>' . $felder . '</details>' : $felder;   // phpcs:ignore WordPress.Security.EscapeOutput -- oben maskiert
	submit_button( ekg_google_verbunden() ? 'Neu verbinden' : ( $c['geteilt'] ? 'Mit Google verbinden' : 'Speichern und mit Google verbinden' ), 'secondary', 'verbinden', false );
	if ( ekg_google_verbunden() ) {
		echo ' ';
		submit_button( 'Verbindung trennen', 'link-delete', 'trennen', false );
	}
	echo '</form></details>';
}

add_action( 'admin_post_ekg_predigt_einstellungen', static function (): void {
	check_admin_referer( 'ekg_predigt_einstellungen' );
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( 'Keine Berechtigung.' );
	}
	$p = wp_unslash( $_POST );
	$o = ekg_predigt_optionen();
	$adressen = array();
	foreach ( preg_split( '/\R/', (string) ( $p['adressen'] ?? '' ) ) as $zeile ) {
		if ( preg_match( '/^(.+?)\s*[=;:]\s*(\S+@\S+)\s*$/u', $zeile, $t ) && is_email( $t[2] ) ) {
			$adressen[ sanitize_text_field( $t[1] ) ] = sanitize_email( $t[2] );
		}
	}
	$an = ! empty( $p['automatisch'] );
	update_option( 'ekg_predigt', array(
		'automatisch' => $an,
		'seit'        => $an ? ( $o['automatisch'] && $o['seit'] ? $o['seit'] : time() ) : 0,
		'ersatz'      => sanitize_email( $p['ersatz'] ?? '' ),
		'adressen'    => $adressen,
	), false );
	ekg_zurueck( 'ekg-youtube', 'gespeichert', '#predigt' );
} );

/* ---------- Ein Video ---------- */

function ekg_predigt_verwaltung( int $video ): void {
	if ( 'ekg_video' !== get_post_type( $video ) ) {
		echo '<p>Dieses Video gibt es nicht mehr.</p>';
		return;
	}
	$p     = ekg_predigt( $video );
	$text  = (string) get_post_meta( $video, 'ekg_transkript', true );
	$e     = ekg_predigt_empfaenger( $video );
	$laeuft = in_array( $p['stand'], EKG_PREDIGT_SCHRITTE, true ) && ! $p['halt'] && ( 'untertitel' !== $p['stand'] || ekg_google_verbunden() );
	$form  = static function ( string $was, string $inhalt, string $mehr = '' ) use ( $video ): void {
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" ' . $mehr . '><input type="hidden" name="action" value="ekg_predigt"><input type="hidden" name="video" value="' . (int) $video . '"><input type="hidden" name="was" value="' . esc_attr( $was ) . '">'; // phpcs:ignore WordPress.Security.EscapeOutput
		wp_nonce_field( 'ekg_predigt_' . $video, '_wpnonce', false );
		echo $inhalt . '</form>'; // phpcs:ignore WordPress.Security.EscapeOutput
	};
	echo '<p><a href="' . esc_url( admin_url( 'admin.php?page=ekg-youtube' ) ) . '">← Alle Videos</a></p><h2>' . esc_html( ekg_video_titel( $video ) ) . '</h2>';
	echo '<table class="widefat striped" style="max-width:46rem"><tbody><tr><th scope="row" style="width:12rem">Stand</th><td><strong>' . esc_html( ekg_predigt_stand_text( $p ) ) . '</strong>'
		. ( $p['fehler'] && ! in_array( $p['stand'], array( 'wartet', 'frei' ), true ) ? '<br><span style="color:#b32d2e">' . esc_html( $p['fehler'] ) . '</span>' . ( ! $p['halt'] && $p['naechster'] > time() ? '<br>Nächster Versuch: ' . esc_html( wp_date( 'd.m.Y, H:i', $p['naechster'] ) ) . ' Uhr' : '' ) : '' )
		. ( $p['frei_am'] && in_array( $p['stand'], array( 'frei', 'abgelehnt' ), true ) ? '<br>' . esc_html( wp_date( 'd.m.Y, H:i', $p['frei_am'] ) . ' Uhr, ' . $p['frei_von'] ) : '' ) . '</td></tr>'
		. '<tr><th scope="row">Predigt</th><td>' . esc_html( $e['name'] ?: 'nicht eingetragen' ) . '<br>Mail geht an: ' . esc_html( $e['an'] ? implode( ', ', $e['an'] ) . ( $e['ersatz'] ? ' (Ersatzkontakt)' : '' ) : 'niemand, der Ersatzkontakt fehlt' ) . ( $p['gesendet'] ? '<br>Zuletzt gesendet: ' . esc_html( wp_date( 'd.m.Y, H:i', $p['gesendet'] ) ) . ' Uhr' : '' ) . '</td></tr>'
		. '<tr><th scope="row">Transkript</th><td>' . ( $text ? 'vorhanden, etwa ' . esc_html( number_format_i18n( count( preg_split( '/\s+/u', $text ) ) ) ) . ' Wörter<details><summary>Ansehen</summary><div style="max-height:24rem;overflow:auto">' . ekg_transkript_html( $text ) . '</div></details>' : 'fehlt' ) . '</td></tr>'
		. ( $p['social'] && get_post( $p['social'] ) ? '<tr><th scope="row">Social Media</th><td><a href="' . esc_url( (string) get_edit_post_link( $p['social'] ) ) . '">Vorbereiteter Beitrag</a></td></tr>' : '' ) . '</tbody></table>';

	if ( $laeuft && $p['naechster'] <= time() + 5 * MINUTE_IN_SECONDS ) {
		echo '<p>Die Website arbeitet im Hintergrund, meist ein bis zwei Minuten.</p><script>setTimeout(function(){location.replace(' . wp_json_encode( ekg_predigt_url( $video ) ) . ')},15000)</script>';
	}
	if ( in_array( $p['stand'], array( 'wartet', 'frei', 'abgelehnt' ), true ) ) {
		echo '<h2>' . ( 'frei' === $p['stand'] ? 'Texte ändern' : 'Prüfen und freigeben' ) . '</h2>' . ( 'wartet' === $p['stand'] ? '<p>Normalerweise gibt frei, wer gepredigt hat. Hier geht es auch, zum Beispiel nach einer Absprache.</p>' : '' );
		$form( 'freigeben', ekg_predigt_felder( $video, $p ) . '<p><button class="button button-primary">' . ( 'frei' === $p['stand'] ? 'Speichern' : 'Freigeben und veröffentlichen' ) . '</button></p>', 'class="ekg-predigt-formular" style="max-width:46rem"' );
	}
	echo '<h2>Aktionen</h2>';
	if ( ! ekg_ki_bereit() ) {
		echo '<p>Zuerst fehlt der KI-Zugang (Gemeinde &gt; KI-Zugang).</p>';
	} elseif ( $text || ekg_google_verbunden() ) {
		$form( 'beginnen', '<p><button class="button">' . ( $p['stand'] && ! $p['halt'] ? 'Neu erstellen' : ( $p['halt'] ? 'Noch einmal versuchen' : 'Zusammenfassung erstellen' ) ) . '</button> ' . ( in_array( $p['stand'], array( 'wartet', 'frei' ), true ) ? 'Die bisherigen Texte werden ersetzt' . ( 'frei' === $p['stand'] ? ' und verschwinden bis zur neuen Freigabe von der Website' : '' ) . '. Es geht eine neue Mail hinaus.' : 'Danach geht die Mail zum Prüfen hinaus.' ) . '</p>' );
	}
	if ( 'wartet' === $p['stand'] ) {
		$form( 'mail', '<p><button class="button">Mail noch einmal senden</button> Der bisherige Link gilt dann nicht mehr.</p>' );
	}
	if ( in_array( $p['stand'], array( 'frei', 'wartet' ), true ) ) {
		$form( 'ablehnen', '<p><button class="button">' . ( 'frei' === $p['stand'] ? 'Von der Website nehmen' : 'Nicht veröffentlichen' ) . '</button></p>' );
	}
	$form( 'datei', '<p><label for="p-datei">Untertiteldatei hochladen (SRT oder VTT)</label><br><input type="file" id="p-datei" name="datei" accept=".srt,.vtt" required> <button class="button">Hochladen' . ( ekg_ki_bereit() ? ' und Zusammenfassung erstellen' : '' ) . '</button></p><p class="description">Bei YouTube Studio unter „Untertitel“ das Video wählen, bei der deutschen Spur auf die drei Punkte und „Herunterladen“.' . ( $text ? ' Ersetzt das bisherige Transkript.' : '' ) . '</p>', 'enctype="multipart/form-data"' );
	if ( $text ) {
		$form( 'transkript_weg', '<p><button class="button button-link-delete">Transkript löschen</button></p>' );
	}
}

add_action( 'admin_post_ekg_predigt', static function (): void {
	$video = absint( $_POST['video'] ?? 0 );
	check_admin_referer( 'ekg_predigt_' . $video );
	if ( ! ekg_youtube_darf() || 'ekg_video' !== get_post_type( $video ) ) {
		wp_die( 'Keine Berechtigung.' );
	}
	$weiter = static fn( string $hinweis = 'gespeichert' ) => ekg_zurueck( 'ekg-youtube', $hinweis, '&video=' . $video );
	$neu    = static function () use ( $video ): void {
		wp_update_post( array( 'ID' => $video, 'post_excerpt' => '' ) );
		ekg_predigt_beginnen( $video );
		ekg_predigt_anstossen();
		spawn_cron();
	};
	$p = ekg_predigt( $video );
	switch ( sanitize_key( $_POST['was'] ?? '' ) ) {
		case 'datei':
			$f    = $_FILES['datei'] ?? array();
			$text = isset( $f['tmp_name'] ) && is_uploaded_file( $f['tmp_name'] ) && $f['size'] < 3 * MB_IN_BYTES ? ekg_untertitel_text( (string) file_get_contents( $f['tmp_name'] ) ) : '';
			if ( ! $text ) {
				$weiter( 'yt_datei_fehler' );
			}
			update_post_meta( $video, 'ekg_transkript', wp_slash( $text ) );
			if ( ! ekg_ki_bereit() ) {
				$weiter();
			}
			$neu();
			$weiter( 'yt_laeuft' );
			// Kein break: ekg_zurueck() beendet den Aufruf.
		case 'beginnen':
			if ( $p['halt'] ) {   // dort weitermachen, wo es stehen blieb
				ekg_predigt_setzen( $video, array( 'halt' => false, 'versuche' => 0, 'naechster' => 0, 'fehler' => '', 'seit' => time() ) );
				ekg_predigt_anstossen();
				spawn_cron();
			} else {
				$neu();
			}
			$weiter( 'yt_laeuft' );
		case 'mail':
			if ( 'wartet' !== $p['stand'] ) {
				$weiter();
			}
			$e = ekg_predigt_mail( $video );
			ekg_predigt_setzen( $video, is_wp_error( $e ) ? array( 'fehler' => $e->get_error_message() ) : $e );
			$weiter( is_wp_error( $e ) ? 'test_fehler' : 'gespeichert' );
		case 'freigeben':
			[ $eingaben, $fehler ] = ekg_predigt_eingaben( wp_unslash( $_POST ), $p );
			if ( $fehler || ! in_array( $p['stand'], array( 'wartet', 'frei', 'abgelehnt' ), true ) ) {
				$weiter( 'yt_text_fehler' );
			}
			ekg_predigt_freigeben( $video, $eingaben, wp_get_current_user()->display_name );
			$weiter( 'yt_frei' );
		case 'ablehnen':
			ekg_predigt_ablehnen( $video, wp_get_current_user()->display_name );
			$weiter();
		case 'transkript_weg':
			delete_post_meta( $video, 'ekg_transkript' );
			$weiter();
	}
	$weiter();
} );

/** Offene Predigten stehen auch in der gemeinsamen Liste „Zur Freigabe“. */
add_filter( 'ekg_freigaben', static function ( array $liste ): array {
	if ( ! ekg_youtube_darf() ) {
		return $liste;
	}
	foreach ( ekg_predigt_videos( array( 'wartet' ) ) as $id ) {
		$p       = ekg_predigt( $id );
		$liste[] = array( 'id' => $id, 'titel' => ekg_video_titel( $id ), 'art' => 'Predigt-Zusammenfassung', 'seit' => $p['gesendet'], 'link' => ekg_predigt_url( $id ), 'hinweis' => 'wartet auf ' . ( $p['empfaenger'] ?: 'Rückmeldung per Mail' ) );
	}
	return $liste;
} );

/** Angehaltenes gehört auf die Übersicht, sonst bemerkt es niemand. */
add_filter( 'ekg_abkuerzungen', static function ( array $a ): array {
	if ( ekg_youtube_darf() ) {
		$n = count( array_filter( ekg_predigt_videos( EKG_PREDIGT_SCHRITTE ), static fn( int $id ): bool => ekg_predigt( $id )['halt'] ) );
		if ( $n ) {
			$a['Offen'][ 'Predigt-Zusammenfassung angehalten: ' . $n ] = admin_url( 'admin.php?page=ekg-youtube' );
		}
	}
	return $a;
} );
