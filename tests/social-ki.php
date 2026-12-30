<?php
/** Social Media mit KI: Texte je Kanal, Wochenvorschlag, „Was kommt an?“, mit nachgebautem Cloudflare und Meta. wp eval-file tests/social-ki.php, nur im Test-WordPress, leert die Liste der Sendungen. Alle Texte sind erfunden. */
global $wpdb;
$f = 0; $ok = static function ( $g, string $w, $i = '' ) use ( &$f ): void { if ( ! $g ) { ++$f; } echo $g ? 'ok     ' : 'FEHLER ', $w, $g ? '' : ' ' . wp_json_encode( $i, JSON_UNESCAPED_UNICODE ), "\n"; };
$t = EKG_Social_Planung::tabelle(); $wpdb->query( "DELETE FROM $t" );
$namen = array( 'ekg_social_settings', 'ekg_social_meta', 'ekg_social_woche', 'ekg_social_woche_lauf', 'ekg_social_statistik', 'ekg_ki' );
$alt = array(); foreach ( $namen as $o ) { $alt[ $o ] = get_option( $o ); if ( 'ekg_social_settings' !== $o ) { delete_option( $o ); } }
delete_option( 'ekg_social_woche_sperre' ); delete_option( 'ekg_social_woche_sperre_antwort' );
foreach ( get_posts( array( 'post_type' => array( 'post', 'veranstaltung', EKG_Social_Beitrag::TYP ), 'numberposts' => -1, 'post_status' => array( 'any', 'trash' ), 's' => 'KI-Test' ) ) as $p ) { wp_delete_post( $p->ID, true ); }
update_option( 'ekg_social_settings', array( 'testmodus' => true, 'hashtags' => '#test', 'ig_linkhinweis' => 'Link in der Bio.', 'absender' => 'Test' ) );
$chef = username_exists( 'sm_freigabe' ) ?: wp_insert_user( array( 'user_login' => 'sm_freigabe', 'user_pass' => wp_generate_password(), 'user_email' => 'sm_freigabe@example.org', 'role' => 'ekg_freigabe' ) );
$rest = static function ( string $art, string $pfad, array $daten = array() ) { $r = new WP_REST_Request( $art, $pfad ); foreach ( $daten as $k => $v ) { $r->set_param( $k, $v ); } return rest_do_request( $r ); };

$z = array( 'ki' => 'gut', 'wahl' => 1, 'anfragen' => array(), 'meta' => 'gut' ); $mails = array(); $mailok = true;
add_filter( 'pre_wp_mail', static function ( $x, $m ) use ( &$mails, &$mailok ) { $mails[] = $m; return $mailok; }, 10, 2 );
add_filter( 'pre_http_request', static function ( $x, $arg, $url ) use ( &$z ) {
	$r = static fn( $d, $c = 200 ) => array( 'headers' => array(), 'body' => wp_json_encode( $d ), 'response' => array( 'code' => $c, 'message' => '' ), 'cookies' => array(), 'filename' => null );
	if ( str_contains( $url, 'api.cloudflare.com' ) ) {
		if ( 'leer' === $z['ki'] ) { return $r( array( 'errors' => array( array( 'code' => 4006, 'message' => 'daily free allocation' ) ) ), 429 ); }
		if ( 'kaputt' === $z['ki'] ) { return $r( array( 'errors' => array( array( 'code' => 1, 'message' => 'kaputt' ) ) ), 500 ); }
		$d = json_decode( $arg['body'], true ); $z['anfragen'][] = $d['messages'][1]['content'];
		$t = str_contains( $d['messages'][0]['content'], '"nr"' ) ? array( 'nr' => $z['wahl'], 'grund' => 'Das ist etwas Besonderes.' )
			: array( 'instagram' => array( 'Habt ihr Lust auf Musik?', 'Bringt <b>Freunde</b> mit #toll https://boese.example' ), 'facebook' => array( 'Wir singen zusammen.', 'Alle sind eingeladen. 99 Plätze.' ), 'google' => array( 'Offenes Singen für alle, auch ohne Vorkenntnisse.' ), 'bild_titel' => 'Wir singen zusammen.' );
		return $r( array( 'result' => array( 'choices' => array( array( 'message' => array( 'content' => wp_json_encode( $t, JSON_UNESCAPED_UNICODE ) ) ) ) ) ) );
	}
	if ( str_contains( $url, 'graph.facebook.com' ) ) {
		$z['anfragen'][] = $url;
		if ( 'gesperrt' === $z['meta'] ) { return $r( array( 'error' => array( 'message' => 'Unsupported', 'code' => 10 ) ), 400 ); }
		if ( str_contains( $url, '/insights' ) ) { return $r( array( 'data' => array( array( 'name' => 'views', 'values' => array( array( 'value' => 300 ) ) ), array( 'name' => 'reach', 'values' => array( array( 'value' => str_contains( $url, '/ig1/' ) ? 900 : 120 ) ) ) ) ) ); }
		if ( str_contains( $url, '/media' ) ) { return $r( array( 'data' => array_map( static fn( int $i ): array => array( 'id' => "ig$i", 'caption' => "Beitrag $i\nmehr", 'permalink' => "https://www.instagram.com/p/$i/", 'timestamp' => gmdate( 'c', time() - ( 3 + $i ) * DAY_IN_SECONDS ), 'like_count' => 10 * $i, 'comments_count' => 1 ), range( 1, 6 ) ) ) ); }
		if ( str_contains( $url, '/published_posts' ) ) { return str_contains( $url, 'reactions' ) ? $r( array( 'error' => array( 'message' => 'Missing Permissions', 'code' => 10 ) ), 400 ) : $r( array( 'data' => array( array( 'id' => 'seite_1', 'message' => 'Auf Facebook', 'permalink_url' => 'https://www.facebook.com/seite/1', 'created_time' => gmdate( 'c', time() - 5 * DAY_IN_SECONDS ) ) ) ) ); }
	}
	return new WP_Error( 'x', 'kein Netz im Test' );
}, 10, 3 );

/* ---------- Texte je Kanal ---------- */
$termin = static function ( string $titel, string $wann, array $meta = array() ): int { $b = wp_date( 'Y-m-d', strtotime( $wann ) ) . 'T19:00'; return wp_insert_post( array( 'post_type' => 'veranstaltung', 'post_status' => 'publish', 'post_title' => $titel, 'post_content' => '<p>Wir singen gemeinsam bekannte Lieder. Vorkenntnisse braucht niemand, Notenblätter liegen aus.</p>', 'meta_input' => $meta + array( 'ekg_beginn' => $b, 'ekg_ort' => 'Saal' ) ) ); };
$sing   = $termin( 'KI-Test Offenes Singen', '+9 days', array( 'ekg_besonders' => '1' ) );
$pfad   = '/ekg-social/v1/ki-texte/' . $sing;
$eing   = array( 'titel' => 'KI-Test Offenes Singen', 'auszug' => '', 'inhalt' => '<p>Neu im Editor</p>', 'termin' => 'Freitag, 1. Januar, 19:00 Uhr · Saal', 'link' => 'https://example.org/singen' );
wp_set_current_user( 0 ); $ok( 401 === $rest( 'POST', $pfad, $eing )->get_status(), 'ohne Anmeldung keine KI-Texte' );
wp_set_current_user( $chef ); $ok( 400 === $rest( 'POST', $pfad, $eing )->get_status(), 'ohne KI-Zugang: verständliche Meldung' );
update_option( 'ekg_ki', array( 'konto' => str_repeat( 'a', 32 ), 'token' => EKG_Krypt::verschluesseln( 'geheim' ) ) );
$ok( 'laeuft' === ( $rest( 'POST', $pfad, $eing )->get_data()['stand'] ?? '' ) && wp_next_scheduled( 'ekg_social_ki', array( $sing, $chef ) ) && ! $z['anfragen'], 'KI-Aufruf nur im Hintergrund' );
EKG_Social_KI::arbeiten( $sing, $chef );
$a = $rest( 'GET', $pfad )->get_data();
$ok( str_contains( $z['anfragen'][0], 'Neu im Editor' ) && ! str_contains( $z['anfragen'][0], 'Notenblätter' ), 'KI bekommt den Text aus dem Editor' );
$ok( "Habt ihr Lust auf Musik?\n\nBringt Freunde mit\n\nFreitag, 1. Januar, 19:00 Uhr · Saal\n\nLink in der Bio.\n\n#test" === $a['texte']['instagram'], 'Instagram: Datum, Hinweis und Hashtags setzt die Website, fremde Links und Hashtags fallen weg', $a );
$ok( str_ends_with( $a['texte']['facebook'], "19:00 Uhr · Saal\n\nMehr dazu: https://example.org/singen" ) && ! str_contains( $a['texte']['google'], 'Uhr' ), 'Facebook mit Link, Google ohne Datum', $a );
$ok( 'Wir singen zusammen' === $a['bild_titel'] && str_contains( implode( $a['hinweise'] ), '99' ), 'Hinweis auf erfundene Zahl', $a['hinweise'] );
$ok( '' === $rest( 'GET', $pfad )->get_data()['stand'] && '' === (string) get_post_meta( $sing, 'ekg_social', true ), 'Ergebnis nur einmal, am Inhalt ändert sich nichts' );
$z['ki'] = 'kaputt'; $rest( 'POST', $pfad, $eing ); EKG_Social_KI::arbeiten( $sing, $chef ); $ok( 'fehler' === $rest( 'GET', $pfad )->get_data()['stand'], 'Fehler der KI kommt an' ); $z['ki'] = 'gut'; $z['anfragen'] = array();
$ok( (bool) EKG_Social_KI::hinweise( array( 'facebook' => 'Kommt diesen Sonntag!' ), '' ) && ! EKG_Social_KI::hinweise( array( 'facebook' => 'Um 9 Uhr' ), '09:00' ), 'Hinweis auf „diesen Sonntag“, bekannte Zahlen nicht' );

/* ---------- Wochenvorschlag ---------- */
wp_set_current_user( 0 );
$W = 'EKG_Social_Woche'; $lauf = static fn( array $n ) => update_option( 'ekg_social_woche_lauf', $n + $W::lauf(), false );
$laufe = static function () use ( $W, $lauf ): void { for ( $i = 0; $i < 9; $i++ ) { $lauf( array( 'naechster' => 0 ) ); $W::arbeiten(); if ( ! in_array( $W::lauf()['stand'], $W::SCHRITTE, true ) ) { break; } } wp_clear_scheduled_hook( $W::HAKEN ); };
$W::nachsehen(); $ok( '' === $W::lauf()['stand'], 'ausgeschaltet: nichts beginnt' );
$soll = array( 'an' => true, 'tag' => (int) wp_date( 'N' ), 'zeit' => wp_date( 'H:i', time() - 60 ), 'mails' => array( 'buero@example.org', 'pfarramt@example.org' ), 'seit' => time() );
update_option( 'ekg_social_woche', $soll ); $W::nachsehen(); $ok( '' === $W::lauf()['stand'], 'Zeitpunkt vor dem Einschalten zählt nicht' );
$k = $W::kandidaten( $W::lauf() ); $punkte = array_column( $k, 'punkte', 'id' ); $ok( $k[0]['punkte'] - $punkte[ $sing ] <= 10, 'besondere Veranstaltung steht vorn, nur ein Foto zählt noch mehr', $k );
$fremd = array_fill_keys( array_diff( array_keys( $punkte ), array( $sing ) ), time() ); $lauf( array( 'ausgelassen' => $fremd ) );   // ab hier geht es nur um den eigenen Termin
$soll['seit'] = time() - DAY_IN_SECONDS; update_option( 'ekg_social_woche', $soll ); $W::nachsehen(); $ok( 'auswahl' === $W::lauf()['stand'] && wp_next_scheduled( $W::HAKEN ), 'fällig: beginnt im Hintergrund', $W::lauf() );
$ok( $W::naechster_termin() > time() + 6 * DAY_IN_SECONDS, 'nächster in einer Woche' );
$ok( array( $sing ) === array_column( $W::kandidaten( $W::lauf() ), 'id' ), 'Ausgelassenes fehlt' );
$z['wahl'] = 1; $laufe(); $l = $W::lauf();
$ok( 'wartet' === $l['stand'] && 2 === count( $mails ), 'zwei Mails, dann warten', array( $l, $mails ) );
$b = get_post( $l['post'] ); $d = json_decode( get_post_meta( $b->ID, 'ekg_social', true ), true );
$ok( 'pending' === $b->post_status && $sing === (int) get_post_meta( $b->ID, $W::QUELLE, true ) && 'EVENT' === $d['google']['typ'] && ! EKG_Social_Planung::liste( array( 'geplant' ) ), 'Beitrag wartet auf Freigabe, nichts eingeplant', $d );
$html = $mails[0]['message']; preg_match( '/social-vorschlag=([a-f0-9]{40})/', $html, $m1 ); preg_match( '/social-vorschlag=([a-f0-9]{40})/', $mails[1]['message'], $m2 );
$ok( 3 === preg_match_all( '~<table[^>]*border-collapse:separate.*?</table>~s', $html, $kaesten ) && ! str_contains( implode( $kaesten[0] ), 'Passt es diese Woche' ) && strpos( $html, 'Gut zu wissen' ) > strpos( $html, end( $kaesten[0] ) ), 'Mail: jeder Text in eigenem Kasten, Hinweise danach' );
$ok( $m1 && $m2 && $m1[1] !== $m2[1] && ! str_contains( wp_json_encode( $l ), $m1[1] ), 'jede Person eigener Link, gespeichert nur als Prüfsumme' );
$ok( str_contains( $html, 'Besondere Veranstaltung' ) && str_contains( $html, 'Bitte prüfen' ) && str_contains( $html, 'cid:vorschlag' ), 'Mail nennt Grund und Hinweise und zeigt das Bild' );
$zeit = $l['zeit']; $ok( $zeit === ( new DateTimeImmutable( '+6 days 17:00', wp_timezone() ) )->getTimestamp(), 'Zeitpunkt drei Tage vorher, höchstens in sechs Tagen', wp_date( 'c', $zeit ) );
$ok( 'Dieser Link gilt nicht mehr' === $W::seite_zum_link( str_repeat( 'a', 40 ), false )[0] && 'Dieser Link gilt nicht mehr' === $W::seite_zum_link( 'x', true )[0], 'falscher Link' );
$_POST = array(); [ $titel, $form ] = $W::seite_zum_link( $m1[1], false );
$ok( 'Vorschlag für Social Media' === $titel && 3 === substr_count( $form, '<textarea' ) && 'pending' === get_post_status( $b->ID ), 'Öffnen allein ändert nichts' );
$gut = array( 'antwort' => 'ja', 'kanaele' => array( 'facebook', 'instagram' ), 'text_facebook' => 'Neuer "Text" \\ mit Zeichen', 'text_instagram' => 'Insta', 'text_google' => 'G', 'bild_titel' => 'Singt mit', 'tag' => wp_date( 'Y-m-d', $zeit ), 'uhr' => '18:30' );
$sende = static function ( string $s, array $p ) use ( $W ): array { delete_option( 'ekg_social_woche_sperre_antwort' ); $_POST = wp_slash( $p ); return $W::seite_zum_link( $s, true ); };
$ok( str_contains( $sende( $m1[1], array( 'kanaele' => array() ) + $gut )[1], 'mindestens einen Kanal' ), 'ohne Kanal: Fehler' );
$ok( str_contains( $sende( $m1[1], array( 'text_facebook' => ' ' ) + $gut )[1], 'ist leer' ), 'leerer Text: Fehler' );
$ok( str_contains( $sende( $m1[1], array( 'tag' => '2020-01-01' ) + $gut )[1], 'Vergangenheit' ) && str_contains( $sende( $m1[1], array( 'tag' => wp_date( 'Y-m-d', strtotime( '+12 days' ) ) ) + $gut )[1], 'schon begonnen' ), 'Zeitpunkt vorbei oder nach dem Termin: Fehler' );
$ok( 'pending' === get_post_status( $b->ID ) && 'wartet' === $W::lauf()['stand'], 'nach Fehlern wartet er weiter' );
$n = count( $mails ); $s = $sende( $m2[1], $gut ); $p = EKG_Social_Planung::liste( array( 'geplant' ) );
$ok( 'Eingeplant' === $s[0] && 1 === count( $p ) && array( 'facebook', 'instagram' ) === $p[0]->kanaele && '18:30' === wp_date( 'H:i', $p[0]->zeit ) && 'publish' === get_post_status( $b->ID ), 'freigegeben und eingeplant', array( $s, $p ) );
$d = EKG_Social_Vorschlag::effektiv( get_post( $b->ID ) ); $ok( 'Neuer "Text" \\ mit Zeichen' === $d['facebook']['text'] && 'Singt mit' === $d['instagram']['bild_titel'] && ! $d['google']['aktiv'], 'Änderungen gespeichert', $d );
$ok( $n === count( $mails ), 'keine zusätzlichen Mails' );
$ok( 'Eingeplant' === $sende( $m1[1], $gut )[0] && 1 === count( EKG_Social_Planung::liste( array( 'geplant' ) ) ), 'zweite Person plant nicht noch einmal' );
$ok( ! in_array( $sing, array_column( $W::kandidaten( $W::lauf() ), 'id' ), true ), 'Eingeplantes kommt nicht noch einmal' );

// Anlass ändert sich
$grund = static fn(): string => EKG_Social_Woche::anlass_geaendert( get_post( $b->ID ) );
$ok( '' === $grund(), 'Anlass unverändert', $grund() );
update_post_meta( $sing, 'ekg_ort', 'Kirche' ); $ok( str_contains( $grund(), 'Ort' ), 'anderer Ort' ); update_post_meta( $sing, 'ekg_ort', 'Saal' );
$bg = get_post_meta( $sing, 'ekg_beginn', true ); update_post_meta( $sing, 'ekg_beginn', str_replace( 'T19', 'T20', $bg ) ); ekg_termin_neu_berechnen( $sing ); $ok( str_contains( $grund(), 'verschoben' ), 'andere Uhrzeit', $grund() ); update_post_meta( $sing, 'ekg_beginn', $bg ); ekg_termin_neu_berechnen( $sing );
update_post_meta( $sing, 'ekg_abgesagt', '1' ); $wpdb->update( $t, array( 'zeit' => time() - 60 ), array( 'id' => $p[0]->id ) ); EKG_Social_Planung::abarbeiten(); $e = EKG_Social_Planung::eine( $p[0]->id ); $ok( 'gestoppt' === $e->stand && str_contains( $e->grund, 'abgesagt' ) && 'pfarramt@example.org' === end( $mails )['to'], 'abgesagt: geht nicht hinaus, wer freigegeben hat, bekommt Bescheid', array( $e, end( $mails ) ) ); delete_post_meta( $sing, 'ekg_abgesagt' );

// Zurückziehen, auslassen
$wpdb->query( "DELETE FROM $t" ); wp_delete_post( $b->ID, true ); $mails = array(); $W::beginnen( true ); $laufe(); preg_match( '/social-vorschlag=([a-f0-9]{40})/', $mails[0]['message'], $m3 );
$ok( 'Dieser Link gilt nicht mehr' === $W::seite_zum_link( $m1[1], false )[0], 'alter Link gilt nach neuem Vorschlag nicht mehr' );
$gut['tag'] = wp_date( 'Y-m-d', $W::lauf()['zeit'] ); $sende( $m3[1], $gut ); $s = $sende( $m3[1], array( 'antwort' => 'zurueck' ) );
$ok( 'Vorschlag für Social Media' === $s[0] && ! EKG_Social_Planung::liste( array( 'geplant' ) ) && 'pending' === get_post_status( $W::lauf()['post'] ), 'Planung zurückgezogen', $s );
$id = $W::lauf()['post']; $s = $sende( $m3[1], array( 'antwort' => 'aus' ) ); $ok( 'Diese Woche ausgelassen' === $s[0] && 'trash' === get_post_status( $id ) && ! in_array( $sing, array_column( $W::kandidaten( $W::lauf() ), 'id' ), true ), 'ausgelassen, kommt vier Wochen nicht wieder' );
$ok( 'Diese Woche ausgelassen' === $sende( $m3[1], $gut )[0] && ! EKG_Social_Planung::liste( array( 'geplant' ) ), 'danach keine Freigabe mehr' );

// Fehler, Kontingent, Ablauf, schon geplant
$lauf( array( 'ausgelassen' => $fremd ) ); $zwei = $termin( 'KI-Test Chorkonzert', '+10 days' );
$z['wahl'] = 2; $W::beginnen( true ); $laufe(); $l = $W::lauf(); $ok( $zwei === $l['kandidat']['id'] && 'Das ist etwas Besonderes.' === $l['grund'], 'bei mehreren Anlässen wählt die KI und nennt den Grund', $l ); $z['wahl'] = 1;
$z['ki'] = 'leer'; $W::beginnen( true ); $W::arbeiten(); $l = $W::lauf(); $ok( 'auswahl' === $l['stand'] && 0 === $l['versuche'] && $l['naechster'] === strtotime( 'tomorrow 00:10 UTC' ), 'Kontingent verbraucht: morgen weiter', $l );
$mails = array(); $z['ki'] = 'kaputt'; $laufe(); $l = $W::lauf(); $ok( 'wartet' === $l['stand'] && ! $l['ki'] && str_contains( $mails[0]['message'] ?? '', 'Notenblätter' ) && ! str_contains( $mails[0]['message'], 'eine KI' ), 'KI fällt aus: Vorschlag mit Texten der Website', $l ); $z['ki'] = 'gut';
$id = $l['post']; $lauf( array( 'bis' => time() - 1 ) ); update_option( 'ekg_social_woche', array( 'an' => false ) + $soll ); $W::nachsehen(); $ok( 'abgelaufen' === $W::lauf()['stand'] && 'trash' === get_post_status( $id ), 'keine Antwort: läuft ab, nichts erscheint', $W::lauf() );
$mailok = false; $W::beginnen( true ); $laufe(); $ok( 'fehler' === $W::lauf()['stand'], 'Mail geht nie hinaus: Fehler steht in der Verwaltung', $W::lauf() ); $mailok = true;
$W::beginnen( true ); $mails = array(); $laufe(); $id = $W::lauf()['post']; wp_update_post( array( 'ID' => $id, 'post_content' => 'von Hand geändert', 'post_modified_gmt' => gmdate( 'Y-m-d H:i:s', time() + 5 ) ) ); $wpdb->update( $wpdb->posts, array( 'post_modified_gmt' => gmdate( 'Y-m-d H:i:s', time() + 5 ) ), array( 'ID' => $id ) ); clean_post_cache( $id ); $W::beginnen( true ); $ok( 'pending' === get_post_status( $id ), 'von Menschen Geändertes bleibt beim nächsten Vorschlag erhalten' ); wp_delete_post( $id, true );
$v = wp_insert_post( array( 'post_type' => EKG_Social_Beitrag::TYP, 'post_status' => 'publish', 'post_title' => 'KI-Test Vorrat', 'post_content' => 'Ein Satz.' ) ); EKG_Social_Planung::planen( get_post( $v ), array( 'facebook' ), wp_date( 'Y-m-d\TH:i', time() + 2 * DAY_IN_SECONDS ), $chef );
$W::beginnen( false ); $laufe(); $ok( 'nichts' === $W::lauf()['stand'], 'schon etwas eingeplant: kein Vorschlag', $W::lauf() );
$wpdb->query( "DELETE FROM $t" ); $ok( in_array( $v, array_column( $W::kandidaten( $W::lauf() ), 'id' ), true ), 'Vorbereitetes aus dem Vorrat steht zur Wahl' );
$mails = array(); $W::beginnen( true );
$lauf( array( 'stand' => 'texte', 'kandidat' => array( 'id' => $v, 'beginn' => '', 'ende' => '', 'ort' => '' ) ) ); $laufe(); $l = $W::lauf(); preg_match( '/social-vorschlag=([a-f0-9]{40})/', $mails[0]['message'], $m4 );
$ok( $v === $l['post'] && ! $l['neu'] && str_contains( $mails[0]['message'], 'Ein Satz.' ), 'Vorrat: eigener Text bleibt, keine KI', $l ); $sende( $m4[1], array( 'antwort' => 'aus' ) ); $ok( 'publish' === get_post_status( $v ), 'auslassen lässt den Vorrat unverändert' );

/* ---------- Was kommt an? ---------- */
$S = 'EKG_Social_Statistik';
$S::holen(); $ok( 0 === $S::daten()['stand'], 'ohne Verbindung kein Abruf' );
$verb = array( 'page_id' => 'seite', 'page_name' => 'Test', 'page_token' => EKG_Social_Crypt::encrypt( 'geheim' ), 'ig_id' => '17', 'ig_name' => 'test' ); update_option( 'ekg_social_meta', $verb );
$z['anfragen'] = array(); $S::holen(); $x = $S::daten();
$ok( 7 === count( $x['beitraege'] ) && 10 === $x['beitraege']['instagram:ig1']['gefaellt'] && null === $x['beitraege']['instagram:ig1']['erreicht'] && ! str_contains( implode( $z['anfragen'] ), 'insights' ), 'ohne Freischaltung: Gefällt mir und Kommentare', $x );
$ok( null === $x['beitraege']['facebook:seite_1']['gefaellt'] && ! $x['fehler'], 'Facebook ohne Recht auf Reaktionen: Beitrag trotzdem da', $x );
$ok( str_contains( $S::gelernt(), "Kam gut an:\n- „Beitrag 6“ (direkt gepostet): 60 Gefällt mir" ), 'Lerntext nach Gefällt mir', $S::gelernt() );
update_option( 'ekg_social_meta', $verb + array( 'statistik' => true ) ); $S::holen(); $x = $S::daten(); $ok( 900 === $x['beitraege']['instagram:ig1']['erreicht'] && 300 === $x['beitraege']['instagram:ig1']['gesehen'], 'freigeschaltet: gesehen und erreicht', $x['beitraege']['instagram:ig1'] );
$ok( str_contains( $S::gelernt(), "Kam gut an:\n- „Beitrag 1“" ), 'Lerntext nach Reichweite', $S::gelernt() );
$z['meta'] = 'gesperrt'; $S::holen(); $x = $S::daten(); $ok( 7 === count( $x['beitraege'] ) && $x['fehler'], 'Meta antwortet nicht: alte Zahlen bleiben', $x['fehler'] ); $z['meta'] = 'gut';
$wpdb->insert( $t, array( 'post_id' => $v, 'zeit' => time() - 4 * DAY_IN_SECONDS, 'stand' => 'fertig', 'kanaele' => 'instagram', 'ergebnis' => wp_json_encode( array( 'instagram' => array( 'ok' => true, 'test' => false, 'id' => '', 'url' => 'https://www.instagram.com/p/1/', 'text' => '' ) ) ), 'grund' => '' ) );
$b = array_values( array_filter( $S::beitraege( 0, time() ), static fn( $b ) => 'ig1' === $b['id'] ) )[0]; $ok( 'KI-Test Vorrat' === $b['titel'] && $v === $b['post'], 'zum Inhalt der Website zugeordnet', $b );
wp_set_current_user( $chef ); foreach ( array( $S, $W ) as $s ) { ob_start(); $s::seite(); $h = ob_get_clean(); $ok( str_contains( $h, '</div>' ) && ! str_contains( $h, 'geheim' ), $s . ': Seite' ); }
$ok( ! str_contains( $h, 'woche-mails' ), 'Einstellungen nur für die Administration' );

/* Aufräumen */
foreach ( get_posts( array( 'post_type' => array( 'veranstaltung', EKG_Social_Beitrag::TYP ), 'numberposts' => -1, 'post_status' => array( 'any', 'trash' ), 's' => 'KI-Test' ) ) as $p ) { wp_delete_post( $p->ID, true ); }
$wpdb->query( "DELETE FROM $t" ); foreach ( $alt as $o => $w ) { false === $w ? delete_option( $o ) : update_option( $o, $w ); } wp_clear_scheduled_hook( $W::HAKEN ); delete_option( 'ekg_social_woche_sperre_antwort' );
echo $f ? "\n$f FEHLER\n" : "\nAlles in Ordnung.\n"; exit( $f ? 1 : 0 );
