<?php
/** Prüft ekg-newsletter: Anmeldung, Rechte, Mail, Versand, Fristen. wp eval-file tests/newsletter.php, nur im Test-WordPress (sendmail_path=/bin/true). Löscht alle Listen und Ausgaben. */
require_once WP_PLUGIN_DIR . '/ekg-newsletter/includes/verwaltung.php';
$f = 0; $ok = static function ( $g, string $w, $i = '' ) use ( &$f ): void { if ( ! $g ) { ++$f; } echo $g ? 'ok     ' : 'FEHLER ', $w, $g ? '' : ' ' . wp_json_encode( $i, JSON_UNESCAPED_UNICODE ), "\n"; };
global $wpdb; $ta = ekg_nl_tabelle(); $tp = ekg_nl_tabelle( 'post' );
foreach ( get_posts( array( 'post_type' => 'ekg_ausgabe', 'numberposts' => -1, 'post_status' => array( 'private', 'trash' ) ) ) as $p ) { wp_delete_post( $p->ID, true ); }
$wpdb->query( "DELETE FROM $ta" ); $wpdb->query( "DELETE FROM $tp" ); delete_option( 'ekg_newsletter_pro_stunde' ); update_option( 'ekg_newsletter_pro_stunde', 1000 );
$person = static function ( string $name, string $rolle ): int { $u = get_user_by( 'login', $name ); return $u ? $u->ID : wp_insert_user( array( 'user_login' => $name, 'user_pass' => wp_generate_password(), 'user_email' => "$name@example.org", 'role' => $rolle ) ); };
$jugend = $person( 'nl-jugend', 'ekg_redaktion' ); $andere = $person( 'nl-andere', 'ekg_redaktion' ); $leser = $person( 'nl-leser', 'subscriber' ); $admin = $person( 'nl-admin', 'administrator' );
$mails = array(); $kaputt = false;
add_filter( 'pre_wp_mail', static function ( $x ) use ( &$kaputt ) { return $kaputt ? false : $x; } );
add_action( 'phpmailer_init', static function ( $m ) use ( &$mails ): void { $mails[] = array( 'an' => $m->getToAddresses()[0][0], 'von' => $m->From, 'betreff' => $m->Subject, 'html' => $m->Body, 'text' => $m->AltBody, 'kopf' => $m->getCustomHeaders(), 'antwort' => array_column( $m->getReplyToAddresses(), 0 ) ); }, 99 );

/* Listen */
$fe = array(); $l = ekg_nl_liste_lesen( array( 'name' => 'Jugend <b>& Co</b>', 'aktiv' => '1', 'personen' => array( $leser ), 'absender_mail' => 'quatsch' ), $fe );
$ok( ! $l['aktiv'] && array() === $l['personen'] && '' === $l['absender_mail'] && 2 === count( $fe ), 'ohne zuständige Person bleibt die Liste aus, ungültige Adresse fällt weg', array( $l, $fe ) );
$grund = ekg_nl_vorgabe();
update_option( EKG_NL_LISTEN, array( 'jugend' => array( 'name' => 'Jugend & Co', 'aktiv' => true, 'personen' => array( $jugend ), 'absender_mail' => 'jugend@example.org', 'absender_name' => 'Jugend', 'antwort' => 'team@example.org' ) + $grund, 'zwei' => array( 'name' => 'Zwei', 'aktiv' => true, 'personen' => array( $andere ) ) + $grund, 'verwaist' => array( 'name' => 'Verwaist', 'aktiv' => true, 'personen' => array( 999999 ) ) + $grund ) );
$ok( array( 'jugend', 'zwei' ) === array_keys( ekg_nl_offene_listen() ), 'Liste ohne vorhandenes Konto ist nicht bestellbar' );

/* Anmeldung */
$ok( ekg_nl_anmelden( 'jugend', 'Eva@Example.org' ) && 1 === count( $mails ) && str_contains( $mails[0]['text'], 'newsletter-bestaetigen=' ) && 'jugend@example.org' === $mails[0]['von'], 'Mail zum Bestätigen', $mails );
$eva = ekg_nl_abo_nach_mail( 'jugend', 'eva@example.org' );
$ok( $eva && ! $eva->aktiv && 0 === ekg_nl_anzahl( 'jugend' ), 'vor der Bestätigung nicht auf der Liste' );
$ok( ! str_contains( strtolower( wp_json_encode( $wpdb->get_results( "SELECT * FROM $ta" ) ) ), 'eva' ), 'Adresse liegt verschlüsselt' );
$ok( ekg_nl_anmelden( 'jugend', 'eva@example.org' ) && 1 === count( $mails ) && 1 === count( ekg_nl_abos( 'jugend' ) ), 'zweites Absenden: keine zweite Mail, kein doppelter Eintrag' );
$tok = $eva->d['token'];
ekg_nl_linkseite( 'bestaetigen', $tok, false ); $ok( ! ekg_nl_abo( $eva->id )->aktiv, 'bloßer Aufruf des Links bestätigt nicht' );
$s = ekg_nl_linkseite( 'bestaetigen', $tok, true ); $ok( ekg_nl_abo( $eva->id )->aktiv && ekg_nl_abo( $eva->id )->d['bestaetigt'] && str_contains( $s[1], 'Jugend &amp; Co' ), 'Knopf bestätigt, Zeitpunkt gespeichert', $s );
$mails = array(); ekg_nl_anmelden( 'jugend', 'eva@example.org' ); $ok( 1 === count( $mails ) && str_contains( $mails[0]['text'], 'newsletter-abmelden=' ) && ekg_nl_abo( $eva->id )->aktiv, 'schon angemeldet: Mail sagt Bescheid, Abonnement bleibt' );
ekg_nl_linkseite( 'abmelden', $tok, false ); $ok( (bool) ekg_nl_abo( $eva->id ), 'bloßer Aufruf meldet nicht ab' );
ekg_nl_linkseite( 'abmelden', $tok, true ); $ok( ! ekg_nl_abo( $eva->id ), 'Abmeldung löscht die Adresse' );
$ok( str_contains( ekg_nl_linkseite( 'abmelden', $tok, true )[1], 'nicht mehr' ) && str_contains( ekg_nl_linkseite( 'bestaetigen', 'x', true )[1], 'gilt nicht mehr' ), 'alte und falsche Links' );
$kaputt = true; $ok( ! ekg_nl_anmelden( 'jugend', 'ute@example.org' ), 'Mail ging nicht: Formular meldet Fehler' ); $kaputt = false; $mails = array(); $ok( ekg_nl_anmelden( 'jugend', 'ute@example.org' ) && 1 === count( $mails ), 'danach klappt es sofort wieder' );
$ute = ekg_nl_abo_nach_mail( 'jugend', 'ute@example.org' ); $wpdb->update( $ta, array( 'eingang' => time() - 8 * DAY_IN_SECONDS ), array( 'id' => $ute->id ) );
$ok( str_contains( ekg_nl_linkseite( 'bestaetigen', $ute->d['token'], true )[1], 'gilt nicht mehr' ), 'Link gilt sieben Tage' ); ekg_nl_aufraeumen(); $ok( ! ekg_nl_abo( $ute->id ), 'Unbestätigte werden gelöscht' );

/* Übernahme */
$ok( array( 'a@example.org', 'b@example.org' ) === ekg_nl_adressen_aus( "Anna;<a@example.org>\nB <b@example.org>, a@example.org quatsch@" ), 'Adressen aus Text gelesen' );
ekg_nl_anmelden( 'jugend', 'b@example.org' );
$ok( array( 2, 0 ) === ekg_nl_uebernehmen( 'jugend', array( 'a@example.org', 'b@example.org' ), 'alte Website' ) && array( 0, 2 ) === ekg_nl_uebernehmen( 'jugend', array( 'a@example.org', 'b@example.org' ), 'x' ) && 2 === ekg_nl_anzahl( 'jugend' ), 'Übernahme ohne Doppelte, Wartende werden bestätigt' );

/* Rechte */
wp_set_current_user( $jugend ); $a = ekg_nl_ausgabe_anlegen( 'jugend' );
$ok( user_can( $jugend, 'edit_post', $a ) && user_can( $jugend, 'ekg_newsletter' ) && ! user_can( $jugend, 'manage_options' ), 'Zuständige dürfen schreiben' );
$ok( ! user_can( $andere, 'edit_post', $a ) && ! user_can( $andere, 'read_post', $a ) && ! user_can( $andere, 'delete_post', $a ) && ! ekg_nl_darf( 'jugend', $andere ), 'andere Zuständige nicht' );
$ok( ! user_can( $admin, 'edit_post', $a ) && user_can( $admin, 'ekg_newsletter' ) && ! user_can( $leser, 'ekg_newsletter' ), 'Administration verwaltet, schreibt aber nicht' );
$rest = static function ( int $wer, string $art, array $p ) use ( $a ): WP_REST_Response { wp_set_current_user( $wer ); $r = new WP_REST_Request( $art, '/wp/v2/ekg_ausgabe/' . $a ); foreach ( $p as $k => $v ) { $r->set_param( $k, $v ); } return rest_do_request( $r ); };
$ok( 403 === $rest( $andere, 'POST', array( 'title' => 'x' ) )->get_status() && in_array( $rest( 0, 'GET', array() )->get_status(), array( 401, 403 ), true ), 'über die Schnittstelle ebenso' );
wp_set_current_user( $andere ); $r = new WP_REST_Request( 'POST', '/wp/v2/ekg_ausgabe' ); $r->set_param( 'title', 'x' ); $ok( 403 === rest_do_request( $r )->get_status(), 'keine Ausgabe an der Liste vorbei' );
$r = $rest( $jugend, 'POST', array( 'title' => 'Sommer & "Sonne"', 'status' => 'publish', 'content' => '' ) ); $ok( 200 === $r->get_status() && 'private' === get_post_status( $a ), 'Ausgabe bleibt privat, auch bei „Veröffentlichen“', $r->get_data() );
$ok( ! array_diff( ekg_bloecke_erlaubt( 'ekg_ausgabe', true ), ekg_nl_bloecke() ), 'nur mailtaugliche Blöcke' );

/* Mail */
$ok( array( 'Die Ausgabe hat noch keinen Inhalt.' ) === ekg_nl_fehlt( $a ), 'ohne Inhalt kein Versand', ekg_nl_fehlt( $a ) );
$bild = wp_insert_attachment( array( 'post_title' => 'Testbild', 'post_mime_type' => 'image/png', 'post_status' => 'inherit' ), wp_upload_dir()['basedir'] . '/nl-test.png' );
$text = '<!-- wp:heading --><h2 class="wp-block-heading">Hallo Jülich</h2><!-- /wp:heading --><!-- wp:paragraph --><p onclick="x()">Mehr <a href="/termine/?a=1&amp;b=2">im Kalender</a> 😀</p><!-- /wp:paragraph --><!-- wp:image {"id":' . $bild . '} --><figure class="wp-block-image"><img src="/bild.png" alt="Ein Bild" class="wp-image-' . $bild . '"/></figure><!-- /wp:image --><!-- wp:buttons --><div class="wp-block-buttons"><!-- wp:button --><div class="wp-block-button"><a class="wp-block-button__link wp-element-button" href="https://example.org/x">Zum Fest</a></div><!-- /wp:button --></div><!-- /wp:buttons --><!-- wp:html --><script>alert(1)</script><!-- /wp:html -->';
kses_remove_filters(); wp_update_post( wp_slash( array( 'ID' => $a, 'post_content' => $text ) ) );
$ok( str_contains( ekg_nl_fehlt( $a )[0] ?? '', 'Copyright' ), 'Bild ohne Copyright hält den Versand auf' );
update_post_meta( $bild, 'ekg_copyright', 'Foto: Gemeinde' ); $ok( ! ekg_nl_fehlt( $a ), 'dann bereit', ekg_nl_fehlt( $a ) );
$h = ekg_nl_inhalt( $text );
$ok( str_contains( $h, 'Hallo Jülich' ) && str_contains( $h, '😀' ) && str_contains( $h, 'href="' . home_url( '/termine/?a=1&amp;b=2' ) . '"' ) && str_contains( $h, 'src="' . home_url( '/bild.png' ) . '"' ), 'Umlaute, Emoji, ganze Adressen', $h );
$ok( ! str_contains( $h, 'script' ) && ! str_contains( $h, 'onclick' ) && ! str_contains( $h, 'class=' ) && 1 === substr_count( $h, 'Foto: Gemeinde' ), 'kein Skript, Bildnachweis genau einmal', $h );

/* Versand */
$mails = array(); $ok( ! ekg_nl_starten( $a ) && ekg_nl_starten( $a ), 'lässt sich nur einmal starten' );
ekg_nl_uebernehmen( 'jugend', array( 'spaet@example.org' ), 'x' ); ekg_nl_paket( $a, 20 ); $s = ekg_nl_stand( $a );
$ok( 'fertig' === $s['stand'] && 2 === $s['gesendet'] && 0 === $s['fehler'] && array( 'b@example.org', 'a@example.org' ) === array_column( $mails, 'an' ), 'an alle, die beim Start auf der Liste standen, jede Adresse einzeln', array( $s, array_column( $mails, 'an' ) ) );
$m = $mails[1]; $kopf = array_column( $m['kopf'], 1, 0 ); $ta1 = ekg_nl_abo_nach_mail( 'jugend', 'a@example.org' )->d['token'];
$ok( 'Sommer & "Sonne"' === $m['betreff'] && array( 'team@example.org' ) === $m['antwort'] && 'List-Unsubscribe=One-Click' === ( $kopf['List-Unsubscribe-Post'] ?? '' ) && str_contains( $kopf['List-Unsubscribe'] ?? '', $ta1 ), 'Betreff, Antwortadresse, Abbestellen-Knopf', array( $m['betreff'], $m['antwort'], $m['kopf'], $ta1 ) );
$ok( 1 === substr_count( $m['html'], '<!-- ekg-rahmen -->' ) && str_contains( $m['html'], 'newsletter-abmelden=' . $ta1 ) && str_contains( $m['html'], 'Jugend &amp; Co' ) && str_contains( $m['html'], '/impressum/' ), 'Rahmen, Abmeldelink, Impressum' );
$ok( str_contains( $m['text'], 'newsletter-abmelden=' . $ta1 ) && str_contains( $m['text'], 'Zum Fest (https://example.org/x)' ) && ! str_contains( $m['text'], '<' ), 'Textfassung mit Links', $m['text'] );
ekg_nl_paket( $a, 20 ); $ok( 2 === count( $mails ), 'fertige Ausgabe geht nicht noch einmal hinaus' );
$ok( ! user_can( $jugend, 'edit_post', $a ) && user_can( $jugend, 'delete_post', $a ), 'verschickte Ausgabe ist gesperrt' );

/* Pannen, Grenzen, Planung */
$neu = static function () use ( $text, $jugend ): int { wp_set_current_user( $jugend ); $id = ekg_nl_ausgabe_anlegen( 'jugend' ); wp_update_post( wp_slash( array( 'ID' => $id, 'post_content' => $text ) ) ); return $id; };
$b = $neu(); $mails = array(); ekg_nl_starten( $b ); $wpdb->update( $tp, array( 'stand' => 'unterwegs', 'zeit' => time() - 700 ), array( 'ausgabe' => $b, 'abo' => ekg_nl_abo_nach_mail( 'jugend', 'a@example.org' )->id ) ); ekg_nl_loeschen( ekg_nl_abo_nach_mail( 'jugend', 'b@example.org' )->id );
ekg_nl_paket( $b, 20 ); $s = ekg_nl_stand( $b ); $ok( array( 'spaet@example.org' ) === array_column( $mails, 'an' ) && 'fertig' === $s['stand'] && 1 === $s['fehler'] && 1 === $s['gesendet'], 'unterbrochene Mail nicht doppelt, Abgemeldete bekommen nichts', array( $s, array_column( $mails, 'an' ) ) );
ekg_nl_fehler_wiederholen( $b ); ekg_nl_paket( $b, 20 ); $s = ekg_nl_stand( $b ); $ok( 2 === $s['gesendet'] && 0 === $s['fehler'], 'Gescheiterte noch einmal versucht', $s );
$c = $neu(); $kaputt = true; ekg_nl_starten( $c ); ekg_nl_paket( $c, 20 ); $n = wp_next_scheduled( 'ekg_newsletter_weiter', array( $c ) );
$ok( 2 === ekg_nl_zahlen( $c )['offen'] && $n >= time() + 800, 'Mailserver gestört: neuer Versuch in einer Viertelstunde', array( ekg_nl_zahlen( $c ), $n - time() ) );
foreach ( array( 1, 2 ) as $i ) { $wpdb->update( $tp, array( 'ab' => 0 ), array( 'ausgabe' => $c ) ); ekg_nl_paket( $c, 20 ); } $kaputt = false; $s = ekg_nl_stand( $c ); $ok( 'fertig' === $s['stand'] && 2 === $s['fehler'], 'nach drei Versuchen Schluss', $s );
$d = $neu(); $wpdb->query( "DELETE FROM $tp" ); update_option( 'ekg_newsletter_pro_stunde', 1 ); $mails = array(); ekg_nl_starten( $d ); ekg_nl_paket( $d, 20 ); $n = wp_next_scheduled( 'ekg_newsletter_weiter', array( $d ) );
$ok( 1 === count( $mails ) && $n > time() + 3500, 'Höchstzahl je Stunde eingehalten, Rest später', array( count( $mails ), $n - time() ) );
$wpdb->query( "UPDATE $tp SET zeit = zeit - 3700 WHERE stand = 'gesendet'" ); ekg_nl_weiter( $d ); $ok( 2 === count( $mails ) && 'fertig' === ekg_nl_stand( $d )['stand'], 'eine Stunde später geht der Rest hinaus' ); update_option( 'ekg_newsletter_pro_stunde', 1000 );
$e = $neu(); $mails = array(); $ok( ! ekg_nl_planen( $e, time() + 3600 ) && 'geplant' === ekg_nl_stand( $e )['stand'] && user_can( $jugend, 'edit_post', $e ), 'geplant, noch änderbar' ); ekg_nl_weiter( $e ); $ok( ! $mails, 'nicht vor der Zeit' );
ekg_nl_stand_setzen( $e, array( 'zeit' => time() - 5 ) ); wp_clear_scheduled_hook( 'ekg_newsletter_weiter', array( $e ) ); do_action( 'ekg_newsletter_taeglich' ); $ok( (bool) wp_next_scheduled( 'ekg_newsletter_weiter', array( $e ) ), 'verlorene Aufgabe wird wieder geweckt' );
ekg_nl_weiter( $e ); $ok( 2 === count( $mails ), 'geplanter Versand läuft' );
$g = $neu(); ekg_nl_planen( $g, time() + 3600 ); wp_update_post( array( 'ID' => $g, 'post_content' => '' ) ); ekg_nl_stand_setzen( $g, array( 'zeit' => time() - 5 ) ); ekg_nl_weiter( $g ); $s = ekg_nl_stand( $g ); $ok( '' === $s['stand'] && str_contains( $s['problem'], 'keinen Inhalt' ), 'leere geplante Ausgabe: kein Versand, Grund steht da', $s );
$i = $neu(); ekg_nl_planen( $i, time() + 3600 ); wp_trash_post( $i ); $ok( ! wp_next_scheduled( 'ekg_newsletter_weiter', array( $i ) ), 'Papierkorb hebt die Planung auf' ); wp_untrash_post( $i ); $ok( 'private' === get_post_status( $i ) && '' === ekg_nl_stand( $i )['stand'], 'wiederhergestellt als Entwurf', get_post_status( $i ) );
$wpdb->query( "UPDATE $tp SET zeit = 1" ); foreach ( array( $a, $b, $c, $d, $e ) as $x ) { ekg_nl_stand_setzen( $x, array( 'ende' => time() - 2 * DAY_IN_SECONDS ) ); } do_action( 'ekg_newsletter_taeglich' ); $ok( ! $wpdb->get_var( "SELECT COUNT(*) FROM $tp" ), 'wer was bekam, bleibt nicht gespeichert' );

/* Auskunft und Löschung */
$ok( 1 === count( apply_filters( 'wp_privacy_personal_data_exporters', array() )['ekg-newsletter']['callback']( 'a@example.org' )['data'] ), 'Auskunft' );
apply_filters( 'wp_privacy_personal_data_erasers', array() )['ekg-newsletter']['callback']( 'a@example.org' ); $ok( ! ekg_nl_abo_nach_mail( 'jugend', 'a@example.org' ), 'Löschung auf Antrag' );

/* Aufräumen */
foreach ( get_posts( array( 'post_type' => 'ekg_ausgabe', 'numberposts' => -1, 'post_status' => array( 'private', 'trash' ) ) ) as $p ) { wp_delete_post( $p->ID, true ); }
wp_delete_attachment( $bild, true ); $wpdb->query( "DELETE FROM $ta" ); delete_option( EKG_NL_LISTEN ); delete_option( 'ekg_newsletter_pro_stunde' );
require_once ABSPATH . 'wp-admin/includes/user.php'; foreach ( array( $jugend, $andere, $leser, $admin ) as $u ) { wp_delete_user( $u ); }
echo $f ? "$f Fehler\n" : "alles in Ordnung\n";
