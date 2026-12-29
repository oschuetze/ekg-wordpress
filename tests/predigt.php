<?php
/** Zusammenfassungen zu Predigten mit nachgebautem YouTube, Google und Cloudflare. wp eval-file tests/predigt.php, nur im Test-WordPress. Alle Namen und Texte sind erfunden. */
$f = 0; $ok = static function ( $g, string $w, $i = '' ) use ( &$f ): void { if ( ! $g ) { ++$f; } echo $g ? 'ok     ' : 'FEHLER ', $w, $g ? '' : ' ' . wp_json_encode( $i, JSON_UNESCAPED_UNICODE ), "\n"; };
foreach ( get_posts( array( 'post_type' => array( 'veranstaltung', 'person', 'ekg_social_beitrag' ), 'numberposts' => -1, 'post_status' => 'any', 's' => 'PR-Test' ) ) as $v ) { wp_delete_post( $v->ID, true ); }
foreach ( get_posts( array( 'post_type' => 'ekg_video', 'numberposts' => -1, 'post_status' => 'any' ) ) as $v ) { ekg_video_loeschen( $v->ID ); }
foreach ( array( 'ekg_predigt', 'ekg_predigt_sperre', 'ekg_youtube_google', 'ekg_ki' ) as $o ) { delete_option( $o ); } delete_transient( 'ekg_youtube_google' );
wp_clear_scheduled_hook( 'ekg_predigt_weiter' );
$vorher = get_option( 'ekg_youtube' );
$gd     = static function ( string $titel, string $beginn, string $wer ): int { $id = wp_insert_post( array( 'post_type' => 'veranstaltung', 'post_status' => 'publish', 'post_title' => $titel ) ); update_post_meta( $id, 'ekg_beginn', $beginn ); update_post_meta( $id, 'ekg_prediger', $wer ); update_post_meta( $id, 'ekg_prediger_zeigen', '' ); wp_set_object_terms( $id, 'gottesdienst', 'terminart' ); return $id; };
$zurueck = 2; do { $tag = wp_date( 'Y-m-d', time() - $zurueck++ * DAY_IN_SECONDS ); } while ( ekg_gottesdienste_am( $tag ) );   // ein Tag ohne Beispiel-Gottesdienst
$t1     = $gd( 'PR-Test Gottesdienst', $tag . 'T10:00', 'Kim Beispiel' );
$person = wp_insert_post( array( 'post_type' => 'person', 'post_status' => 'publish', 'post_title' => 'Pfarrerin Dr. Kim  Beispiel', 'post_content' => 'PR-Test', 'meta_input' => array( 'ekg_mail' => 'kim@example.org' ) ) );

/* Titel, Namen, Untertitel */
foreach ( array( 'Predigt 14.05.2026 - 1. Könige 8, 22-28 - Das Staunen ist der Anfang.' => array( '1. Könige 8,22-28', 'Das Staunen ist der Anfang' ), 'Predigt 1.2.2026 – Psalm 23 – Der gute Hirte' => array( 'Psalm 23', 'Der gute Hirte' ), 'Gottesdienst 6. April 2026, 10.30 Uhr' => array( '', '' ), 'Osterpredigt: Offenbarung 21,5' => array( 'Offenbarung 21,5', '' ), 'Predigt 3.5.2026 - Vom Suchen und Finden' => array( '', 'Vom Suchen und Finden' ) ) as $t => $soll ) { $ok( $soll === array_values( ekg_predigt_titel( $t ) ), 'Titel „' . $t . '“', ekg_predigt_titel( $t ) ); }
$ok( 'kim@example.org' === ekg_predigt_adresse( 'Pfr. kim beispiel' ), 'Adresse aus Personen, Titel und Schreibweise egal', ekg_predigt_adresse( 'Pfr. kim beispiel' ) );
$ok( '' === ekg_predigt_adresse( 'Kim' ) && '' === ekg_predigt_adresse( '' ), 'halber Name findet niemanden' );
$zweite = wp_insert_post( array( 'post_type' => 'person', 'post_status' => 'publish', 'post_title' => 'Kim Beispiel', 'post_content' => 'PR-Test', 'meta_input' => array( 'ekg_mail' => 'andere@example.org' ) ) );
$ok( '' === ekg_predigt_adresse( 'Kim Beispiel' ), 'zwei verschiedene Adressen: keine raten' ); wp_delete_post( $zweite, true );
$srt = "1\r\n00:00:01,000 --> 00:00:04,000\r\n[Musik]\r\n\r\n2\r\n00:00:05,000 --> 00:00:09,000\r\nLiebe Gemeinde, es war\r\n\r\n3\r\n00:00:07,000 --> 00:00:11,000\r\neinmal ein <i>Gärtner</i>\r\n\r\n4\r\n01:02:00,500 --> 01:02:03,000\r\nAmen &amp; Schluss\r\n";
$ok( "[00:05] Liebe Gemeinde, es war einmal ein Gärtner\n[1:02:00] Amen & Schluss" === ekg_untertitel_text( $srt ), 'SRT wird Text', ekg_untertitel_text( $srt ) );
$ok( '[00:05] Hallo Welt' === ekg_untertitel_text( "WEBVTT\n\n00:05.000 --> 00:07.000\nHallo\nWelt\n" ), 'WebVTT', ekg_untertitel_text( "WEBVTT\n\n00:05.000 --> 00:07.000\nHallo\nWelt\n" ) );
$ok( '' === ekg_untertitel_text( "Irgendein Text\n12\n" ) && '' === ekg_untertitel_text( "\x00\xFF\xFE" ), 'keine Untertitel: leer' );
$ok( 'b' === ekg_untertitel_spur( array( array( 'id' => 'a', 'snippet' => array( 'language' => 'de', 'trackKind' => 'asr' ) ), array( 'id' => 'b', 'snippet' => array( 'language' => 'de-DE', 'trackKind' => 'standard' ) ), array( 'id' => 'c', 'snippet' => array( 'language' => 'en', 'trackKind' => 'standard' ) ) ) ), 'geprüftes Deutsch vor automatischem' );

/* Nachgebaute Dienste */
$lange = ''; for ( $i = 0; $i < 40; $i++ ) { $lange .= $i . "\n" . sprintf( '00:%02d:00,000 --> 00:%02d:30,000', $i, $i ) . "\nDer Gärtner wartet auf den Samen Nummer $i\n\n"; }
$z = array( 'spuren' => array(), 'ki' => 'gut', 'bild' => 'gut', 'anfragen' => array() ); $mails = array();
add_filter( 'pre_http_request', static function ( $x, $arg, $url ) use ( &$z, $lange ) {
	$r = static fn( $d, $c = 200 ) => array( 'headers' => array(), 'body' => is_string( $d ) ? $d : wp_json_encode( $d ), 'response' => array( 'code' => $c, 'message' => '' ), 'cookies' => array(), 'filename' => null );
	$z['anfragen'][] = $url;
	if ( str_contains( $url, 'oauth2.googleapis.com' ) ) { return empty( $z['abgelaufen'] ) ? $r( array( 'access_token' => 'zugriff', 'expires_in' => 3600 ) ) : $r( array( 'error' => 'invalid_grant' ), 400 ); }
	if ( str_contains( $url, '/youtube/v3/captions/' ) ) { return 'Bearer zugriff' === $arg['headers']['Authorization'] ? $r( $lange ) : $r( '{}', 401 ); }
	if ( str_contains( $url, '/youtube/v3/captions?' ) ) { return $r( array( 'items' => $z['spuren'] ) ); }
	if ( str_contains( $url, 'api.cloudflare.com' ) ) {
		if ( 'leer' === $z['ki'] ) { return $r( array( 'success' => false, 'errors' => array( array( 'code' => 4006, 'message' => 'you have used up your daily free allocation of 10,000 neurons' ) ) ), 429 ); }
		if ( 'kaputt' === $z['ki'] ) { return $r( array( 'errors' => array( array( 'code' => 1, 'message' => 'kaputt' ) ) ), 500 ); }
		if ( str_contains( $url, 'flux' ) ) {
			if ( 'kaputt' === $z['bild'] ) { return $r( array( 'errors' => array( array( 'code' => 3, 'message' => 'NSFW' ) ) ), 400 ); }
			$g = imagecreatetruecolor( 1088, 768 ); imagefilledrectangle( $g, 0, 0, 1088, 768, imagecolorallocate( $g, 60, 120, substr_count( implode( ' ', $z['anfragen'] ), 'flux' ) * 60 % 255, ) ); ob_start(); imagejpeg( $g ); return $r( array( 'result' => array( 'image' => base64_encode( ob_get_clean() ) ) ) );
		}
		$d = json_decode( $arg['body'], true );
		$t = str_contains( $d['messages'][0]['content'], 'Hauptgliederung' ) ? wp_json_encode( array( 'punkte' => array( array( 'ueberschrift' => 'Warten lernen.' ), array( 'ueberschrift' => 'Wachsen lassen' ), array( 'ueberschrift' => 'Dankbar ernten' ) ) ) )
			: wp_json_encode( array( 'zusammenfassung' => str_repeat( 'Wir warten wie ein Gärtner auf den Samen und staunen. ', 6 ), 'instagram' => 'Worauf warten Sie? <b>Schauen</b> Sie rein. #Hoffnung', 'bildideen_englisch' => array( 'A quiet garden at dawn', 'A clay pot with a seedling' ) ), JSON_UNESCAPED_UNICODE );
		return $r( array( 'result' => array( 'choices' => array( array( 'message' => array( 'content' => "```json\n$t\n```" ) ) ) ) ) );
	}
	return new WP_Error( 'x', 'kein Netz im Test' );
}, 10, 3 );
add_filter( 'pre_wp_mail', static function ( $x, $m ) use ( &$mails ) { $mails[] = $m; return true; }, 10, 2 );
$video = static fn( string $yt, string $titel ): int => ekg_video_speichern( $yt, array( 'titel' => $titel, 'zeit' => time() - HOUR_IN_SECONDS ) );
$laufe = static function (): void { for ( $i = 0; $i < 4; $i++ ) { ekg_predigt_arbeiten(); } wp_clear_scheduled_hook( 'ekg_predigt_weiter' ); };
$sofort = static fn( int $id ) => ekg_predigt_setzen( $id, array( 'naechster' => 0 ) );

/* Ohne Einrichtung passiert nichts */
$a = $video( 'pppppppppp1', 'Predigt ' . wp_date( 'd.m.Y', strtotime( $tag ) ) . ' - Markus 4,26-29 - Vom Wachsen [Teil 1]' );
$ok( 'auto' === get_post_meta( $a, 'ekg_zuordnung', true ), 'Video gehört zum Gottesdienst' );
$plan = static function () { remove_all_actions( 'ekg_youtube_abruf', 10 ); do_action( 'ekg_youtube_abruf' ); };
$plan(); $ok( '' === ekg_predigt( $a )['stand'], 'nicht eingeschaltet: nichts beginnt' );
update_option( 'ekg_ki', array( 'konto' => str_repeat( 'a', 32 ), 'token' => EKG_Krypt::verschluesseln( 'geheim' ) ) );
update_option( 'ekg_predigt', array( 'automatisch' => true, 'seit' => time(), 'ersatz' => 'ersatz@example.org', 'adressen' => array( 'Gast Muster' => 'gast@example.org' ) ) );
$plan(); $ok( '' === ekg_predigt( $a )['stand'], 'ältere Videos bleiben unberührt' );
update_option( 'ekg_predigt', array( 'seit' => time() - DAY_IN_SECONDS ) + get_option( 'ekg_predigt' ) );
$plan(); $ok( 'untertitel' === ekg_predigt( $a )['stand'] && ! wp_next_scheduled( 'ekg_predigt_weiter' ), 'neues Video wartet ohne Google auf eine Datei', ekg_predigt( $a ) );
update_option( 'ekg_youtube_google', array( 'id' => 'x', 'geheim' => EKG_Krypt::verschluesseln( 'y' ), 'token' => EKG_Krypt::verschluesseln( 'z' ), 'seit' => time() ) );

/* Fehler und Wiederholung */
$laufe(); $p = ekg_predigt( $a ); $ok( 'untertitel' === $p['stand'] && $p['naechster'] > time() + 3000 && str_contains( $p['fehler'], 'noch keine' ), 'ohne Untertitel später noch einmal', $p );
$n = count( $z['anfragen'] ); $laufe(); $ok( $n === count( $z['anfragen'] ), 'vorher keine weitere Anfrage' );
$z['spuren'] = array( array( 'id' => 'spur', 'snippet' => array( 'language' => 'de', 'trackKind' => 'asr' ) ) ); $z['ki'] = 'leer'; $sofort( $a ); $laufe(); $p = ekg_predigt( $a );
$ok( 'texte' === $p['stand'] && 0 === $p['versuche'] && $p['naechster'] === strtotime( 'tomorrow 00:10 UTC' ), 'Kontingent leer: morgen weiter', $p );
$ok( str_starts_with( get_post_meta( $a, 'ekg_transkript', true ), '[00:00] Der Gärtner' ), 'Transkript gespeichert' );
$z['ki'] = 'kaputt'; for ( $i = 0; $i < 8; $i++ ) { $sofort( $a ); $laufe(); } $p = ekg_predigt( $a );
$ok( $p['halt'] && 7 === $p['versuche'] && ! str_contains( $p['fehler'], 'geheim' ), 'nach sieben Fehlern angehalten, ohne Token in der Meldung', $p );
$z['ki'] = 'gut'; ekg_predigt_setzen( $a, array( 'halt' => false, 'versuche' => 0, 'naechster' => 0 ) );
add_option( 'ekg_predigt_sperre', time() ); $laufe(); $ok( 'texte' === ekg_predigt( $a )['stand'], 'zweiter Lauf wartet auf den ersten' ); update_option( 'ekg_predigt_sperre', time() - 600 );
$laufe(); $p = ekg_predigt( $a );
$ok( 'wartet' === $p['stand'] && array( 'Warten lernen', 'Wachsen lassen', 'Dankbar ernten' ) === $p['punkte'] && 2 === count( $p['bilder'] ) && 3 === count( $p['karten'] ), 'fertig: Text, drei Punkte, zwei Bilder', $p );
$ok( ! str_contains( $p['instagram'], '<b>' ), 'kein HTML aus der KI', $p['instagram'] );

/* Mail */
$m = end( $mails ); $ok( 1 === count( $mails ) && array( 'kim@example.org' ) === (array) $m['to'] && 2 === count( $m['embeds'] ), 'Mail an die Predigerin mit zwei Bildern', array( count( $mails ), $m['to'] ) );
preg_match( '~predigt-pruefen=(\d+-[a-f0-9]{40})~', $m['message'], $t ); $schl = $t[1] ?? '';
$ok( $schl && ! str_contains( wp_json_encode( get_post_meta( $a ) ), explode( '-', $schl )[1] ), 'Schlüssel steht nur in der Mail, nicht in der Datenbank' );
$ok( str_contains( $m['message'], 'Warten lernen' ) && str_contains( $m['message'], 'wie ein Gärtner' ), 'Mail enthält Punkte und Zusammenfassung' );
$ok( str_contains( $m['message'], esc_url( ekg_video_adresse( $a ) ) ) && ! str_contains( $m['message'], 'youtube.com' ), 'Mail verlinkt das Video auf der eigenen Website', ekg_video_adresse( $a ) );
$ohne = ekg_video_speichern( 'eeeeeeeeeee', array( 'titel' => 'Einzelnes Probevideo', 'zeit' => time() - 60 ) ); delete_post_meta( $ohne, 'ekg_termin' ); $_GET['video'] = 'eeeeeeeeeee'; $liste = do_blocks( '<!-- wp:ekg/videos /-->' ); unset( $_GET['video'] );
$ok( str_ends_with( ekg_video_adresse( $ohne ), '/predigten/?video=eeeeeeeeeee' ) && 1 === substr_count( $liste, '<article' ) && str_contains( $liste, 'Einzelnes Probevideo' ) && str_contains( $liste, 'Alle Videos zeigen' ), 'ohne Gottesdienst führt der Link zum einzelnen Video', ekg_video_adresse( $ohne ) ); ekg_video_loeschen( $ohne );

/* Vor der Freigabe nichts öffentlich */
wp_set_current_user( 0 ); $html = static fn( int $id, bool $termin = false ): string => ekg_video_eintrag( get_post( $id ), 'h3', $termin );
$ok( ! str_contains( $html( $a ), 'Gärtner' ) && ! str_contains( $html( $a ), 'ranskript' ), 'vor der Freigabe zeigt die Website nichts' );
$ok( ! array_filter( (array) ekg_freigaben(), static fn( $e ) => 'Predigt-Zusammenfassung' === $e['art'] ), 'Liste nur für Berechtigte' );
wp_set_current_user( 1 ); $ok( 1 === count( array_filter( ekg_freigaben(), static fn( $e ) => $e['id'] === $a ) ), 'steht unter „Zur Freigabe“' ); wp_set_current_user( 0 );

/* Link */
$ok( 0 === ekg_predigt_video_zum_link( $a . '-' . str_repeat( '0', 40 ) ) && 0 === ekg_predigt_video_zum_link( $t1 . '-' . explode( '-', $schl )[1] ) && $a === ekg_predigt_video_zum_link( $schl ), 'nur der richtige Schlüssel gilt' );
[ $titel, $seite ] = ekg_predigt_pruefseite( $schl, false ); $ok( str_contains( $seite, 'Freigeben' ) && 'wartet' === ekg_predigt( $a )['stand'], 'Öffnen des Links gibt nichts frei' );
$_POST = array( 'antwort' => 'ja', 'zusammenfassung' => ' ', 'wahl' => '1' ); $s = ekg_predigt_pruefseite( $schl, true ); $ok( str_contains( $s[1], 'role="alert"' ) && 'wartet' === ekg_predigt( $a )['stand'], 'leere Zusammenfassung abgelehnt' );
$_POST = array( 'antwort' => 'ja', 'zusammenfassung' => 'Wir warten geduldig wie ein Gärtner.', 'wahl' => '9' ); $s = ekg_predigt_pruefseite( $schl, true ); $ok( str_contains( $s[1], 'wählen Sie ein Bild' ), 'unbekanntes Bild abgelehnt' );
$_POST = wp_slash( array( 'antwort' => 'ja', 'zusammenfassung' => "Wir warten \"geduldig\" wie ein Gärtner.\n\n<script>x</script>Zweiter Absatz \\ Ende.", 'punkte' => array( 'Warten', '', 'Wachsen & Reifen' ), 'instagram' => 'Kommt mit.', 'wahl' => '2', 'bibelstelle' => 'Psalm 23', 'bibeltext' => "Erfundene \"Zeile\" \\ eins\nZeile zwei" ) ); $n = count( $mails ); $s = ekg_predigt_pruefseite( $schl, true ); $p = ekg_predigt( $a );
$ok( 'frei' === $p['stand'] && array( 'Warten', 'Wachsen & Reifen' ) === $p['punkte'] && str_contains( $s[1], 'jetzt online' ), 'freigegeben mit Änderungen', $p );
$ok( ! glob( wp_upload_dir()['basedir'] . "/ekg-predigt/$a-*.jpg" ), 'Entwürfe der Bilder sind weg' );
$ok( 'Psalm 23' === get_post_meta( $t1, 'ekg_bibelstelle', true ) && "Erfundene \"Zeile\" \\ eins\nZeile zwei" === get_post_meta( $t1, 'ekg_bibeltext', true ) && ! isset( ekg_predigt( $a )['bibeltext'] ), 'Bibelstelle und Bibeltext stehen am Gottesdienst', get_post_meta( $t1, 'ekg_bibeltext', true ) );

/* Anzeige */
$h = $html( $a ); $ok( str_contains( $h, '<div class="ekg-predigt"><p>Wir warten' ) && ! str_contains( $h, '<script' ) && str_contains( $h, 'Zweiter Absatz \\ Ende' ) && ! str_contains( $h, 'ranskript' ), 'Gottesdienst: Zusammenfassung lesbar, kein Transkript für Gäste', $h );
$ok( str_contains( $html( $a, true ), '<details class="ekg-predigt">' ), 'Videoliste: zum Aufklappen' );
wp_set_current_user( username_exists( 'pr_abo' ) ?: wp_insert_user( array( 'user_login' => 'pr_abo', 'user_pass' => wp_generate_password(), 'user_email' => 'pr_abo@example.org', 'role' => 'subscriber' ) ) );
$h = $html( $a ); $ok( str_contains( $h, 'ekg-transkript' ) && ! str_contains( $h, 'Samen Nummer' ), 'Angemeldete sehen den Bereich, der Text lädt erst beim Aufklappen' );
$ok( has_action( 'wp_ajax_ekg_transkript' ) && ! has_action( 'wp_ajax_nopriv_ekg_transkript' ), 'Abruf nur für Angemeldete' ); wp_set_current_user( 0 );
$ok( 1 === ( new WP_Query( array( 'post_type' => 'ekg_video', 's' => 'geduldig' ) ) )->found_posts && 0 === ( new WP_Query( array( 'post_type' => 'ekg_video', 's' => 'Samen Nummer' ) ) )->found_posts, 'Suche findet die Zusammenfassung, nicht das Transkript' );

/* Social Media */
$sp = get_post( $p['social'] ); $d = json_decode( get_post_meta( $p['social'], 'ekg_social', true ), true );
$ok( $sp && 'pending' === $sp->post_status && str_contains( $sp->post_content, '1. Warten<br>2. Wachsen &amp; Reifen' ) && str_contains( $sp->post_content, 'Kommt mit.' ), 'Beitrag wartet im Vorrat', $sp );
$ig = $d['bilder']['instagram']; $mass = wp_getimagesize( get_attached_file( $ig ) );
$ok( array( 1080, 1350 ) === array( $mass[0], $mass[1] ) && 'KI-generiert' === get_post_meta( $ig, 'ekg_copyright', true ) && 'KI-generiert' === get_post_meta( $d['bild_id'], 'ekg_copyright', true ), 'Bilder mit Angabe „KI-generiert“ in der Mediathek' );
$e = EKG_Social_Instagram_Bild::erzeugen( $sp, EKG_Social_Vorschlag::effektiv( $sp ) ); $ok( ! is_wp_error( $e ), 'Instagram nimmt das fertige Bild', $e );
$ok( str_contains( get_post_meta( $p['social'], 'ekg_social_link', true ), 'pr-test-gottesdienst' ), 'Link zum Gottesdienst' );
$ok( count( $mails ) > $n && str_starts_with( end( $mails )['subject'], 'Zur Freigabe' ), 'Freigabe erfährt vom neuen Beitrag' );
$_POST = array( 'antwort' => 'nein' ); ekg_predigt_pruefseite( $schl, true ); $ok( 'frei' === ekg_predigt( $a )['stand'], 'zweites Absenden ändert nichts mehr' );
ekg_video_speichern( 'pppppppppp1', array( 'titel' => 'Predigt ' . wp_date( 'd.m.Y', strtotime( $tag ) ) . ' - neuer Titel', 'zeit' => time() ) ); $ok( str_contains( get_post( $a )->post_excerpt, 'geduldig' ), 'neuer Titel bei YouTube lässt die Zusammenfassung stehen' );

/* Ersatzkontakt, Gast, Ablehnen, Bildfehler, abgelaufener Link */
$z['bild'] = 'kaputt'; update_post_meta( $t1, 'ekg_prediger', 'Kim Beispiel und Unbekannt Person' ); $b = $video( 'pppppppppp2', 'Predigt ' . wp_date( 'd.m.Y', strtotime( $tag ) ) . ' - Zweites Video' ); ekg_predigt_beginnen( $b ); for ( $i = 0; $i < 7; $i++ ) { $laufe(); $sofort( $b ); } $p = ekg_predigt( $b ); $m = end( $mails );
$ok( 'wartet' === $p['stand'] && ! $p['bilder'] && array( 'standard' ) === array_keys( $p['karten'] ), 'ohne KI-Bild bleibt der Standard-Hintergrund', $p );
$ok( array( 'ersatz@example.org' ) === (array) $m['to'] && str_contains( $m['message'], 'Unbekannt Person' ), 'fehlt eine Adresse, geht die Mail an den Ersatzkontakt', $m['to'] );
preg_match( '~predigt-pruefen=(\d+-[a-f0-9]{40})~', $m['message'], $t ); update_post_meta( $t1, 'ekg_prediger', 'Gast Muster' ); ekg_predigt_setzen( $b, ekg_predigt_mail( $b ) ); $m = end( $mails );
$ok( array( 'gast@example.org' ) === (array) $m['to'] && ! ekg_predigt_video_zum_link( $t[1] ), 'Gast aus der Liste, alter Link gilt nicht mehr', $m['to'] );
preg_match( '~predigt-pruefen=(\d+-[a-f0-9]{40})~', $m['message'], $t ); $_POST = array( 'antwort' => 'nein' ); $s = ekg_predigt_pruefseite( $t[1], true ); $ok( 'abgelehnt' === ekg_predigt( $b )['stand'] && '' === get_post( $b )->post_excerpt && ! ekg_predigt( $b )['social'], 'Nicht veröffentlichen' );
ekg_predigt_setzen( $b, array( 'bis' => time() - 1 ) ); $ok( ! ekg_predigt_video_zum_link( $t[1] ), 'abgelaufener Link' );
update_option( 'ekg_predigt', array( 'ersatz' => '' ) + get_option( 'ekg_predigt' ) ); update_post_meta( $t1, 'ekg_prediger', '' ); $ok( is_wp_error( ekg_predigt_mail( $b ) ), 'ohne Ersatzkontakt keine Mail ins Leere' );
delete_transient( 'ekg_youtube_google' ); $z['abgelaufen'] = true; $e = ekg_untertitel_holen( 'pppppppppp1' ); $ok( is_wp_error( $e ) && str_contains( ekg_google_optionen()['fehler'], 'Testing' ), 'abgelaufene Google-Anmeldung wird erklärt', $e );
/* Zugangsdaten vom Google-Unternehmensprofil mitbenutzen */
$social = get_option( 'ekg_social_settings', array() ); delete_option( 'ekg_youtube_google' );
update_option( 'ekg_social_settings', array( 'google_client_id' => '', 'google_client_secret' => '' ) + (array) $social );
$ok( ! ekg_google_client()['geteilt'] && ! ekg_google_client()['id'], 'ohne Angaben bei Social Media bleibt der Zugang leer' );
update_option( 'ekg_social_settings', array( 'google_client_id' => 'social-id', 'google_client_secret' => EKG_Social_Crypt::encrypt( 'social-geheim' ) ) + (array) $social );
$ok( array( 'id' => 'social-id', 'geheim' => 'social-geheim', 'geteilt' => true ) === ekg_google_client(), 'Zugangsdaten von Social Media gelten mit', ekg_google_client() );
$anfrage = array(); $merken = static function ( $v, $a, $url ) use ( &$anfrage ) { if ( str_contains( $url, 'oauth2.googleapis.com' ) ) { $anfrage = $a['body']; } return $v; }; add_filter( 'pre_http_request', $merken, 99, 3 );
ekg_google_token_anfrage( array( 'grant_type' => 'refresh_token' ) ); remove_filter( 'pre_http_request', $merken, 99 );
$ok( 'social-id' === ( $anfrage['client_id'] ?? '' ) && 'social-geheim' === ( $anfrage['client_secret'] ?? '' ) && ! get_option( 'ekg_youtube_google' ), 'sie gehen an Google, ohne kopiert zu werden', $anfrage );
ob_start(); ekg_predigt_einstellungen(); $h = ob_get_clean(); $ok( str_contains( $h, 'schon da' ) && ! str_contains( $h, 'social-geheim' ), 'die Seite sagt es und zeigt den Schlüssel nicht' );
update_option( 'ekg_youtube_google', array( 'id' => 'eigen', 'geheim' => EKG_Krypt::verschluesseln( 'y' ) ) ); $ok( 'eigen' === ekg_google_client()['id'], 'eigene Angaben gehen vor' );
$social ? update_option( 'ekg_social_settings', $social ) : delete_option( 'ekg_social_settings' );
$e1912 = static fn( string $st, string $vor, string $txt ) => ekg_predigt_eingaben( array( 'zusammenfassung' => str_repeat( 'Text ', 9 ), 'wahl' => 'ohne', 'bibelstelle' => $st, 'bibel_vor' => $vor, 'bibeltext' => $txt ), ekg_predigt( $a ) )[0]['bibeltext'];
$ok( '' === $e1912( 'Psalm 23', 'Psalm 23', str_replace( "\n", "\r\n", ekg_bibel_1912_text( 'Psalm 23' ) ) ) && '' === $e1912( 'Joh 3,16', 'Psalm 23', ekg_bibel_1912_text( 'Psalm 23' ) ) && 'Neu' === $e1912( 'Joh 3,16', 'Joh 3,16', 'Neu' ), 'vorausgefüllter Bibeltext wird nicht gespeichert, eigener schon' );
ekg_video_loeschen( $b ); $ok( ! glob( wp_upload_dir()['basedir'] . "/ekg-predigt/$b-*.jpg" ), 'mit dem Video verschwinden seine Bilder' );
$_POST = array(); wp_delete_post( $person, true ); foreach ( array( 'ekg_predigt', 'ekg_youtube_google', 'ekg_ki' ) as $o ) { delete_option( $o ); } delete_transient( 'ekg_youtube_google' ); update_option( 'ekg_youtube', $vorher );
echo $f ? "$f FEHLER\n" : "alles in Ordnung\n"; exit( $f ? 1 : 0 );
