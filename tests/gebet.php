<?php
/** Prüft ekg-gebet: Schicken, Lesen, Mitbeten, Rückmeldung, Nachrichten, Fristen, Rechte. Vorher starten: tests/mock-push.php. Dann wp eval-file tests/gebet.php, nur im Test-WordPress (sendmail_path=/bin/true). Löscht alle Anliegen und Anmeldungen dazu. */
require_once WP_PLUGIN_DIR . '/ekg-gebet/includes/verwaltung.php';
$f = 0; $ok = static function ( $g, string $w, $i = '' ) use ( &$f ): void { if ( ! $g ) { ++$f; } echo $g ? 'ok     ' : 'FEHLER ', $w, $g ? '' : ' ' . wp_json_encode( $i, JSON_UNESCAPED_UNICODE ), "\n"; };
global $wpdb; $ta = ekg_ge_tabelle(); $tb = ekg_ge_tabelle( 'abos' );
$wpdb->query( "DELETE FROM $ta" ); $wpdb->query( "DELETE FROM $tb" ); foreach ( array( 'ekg_gebet', 'ekg_gebet_stunde', 'ekg_gebet_erinnert' ) as $o ) { delete_option( $o ); }
$wpdb->query( "DELETE FROM $wpdb->options WHERE option_name LIKE '%transient%ekg_push%' OR option_name LIKE '%transient%ekg_gebet%'" ); wp_cache_flush();
$person = static function ( string $name, string $rolle ): int { $u = get_user_by( 'login', $name ); if ( $u ) { $u->set_role( $rolle ); return $u->ID; } return wp_insert_user( array( 'user_login' => $name, 'user_pass' => wp_generate_password(), 'user_email' => "$name@example.org", 'role' => $rolle ) ); };
$team = $person( 'gebet-team', 'ekg_freigabe' ); $pfarrer = $person( 'gebet-pfarrer', 'ekg_freigabe' ); $fremd = $person( 'gebet-fremd', 'ekg_freigabe' ); $admin = 1;
$mails = array(); $kaputt = false;
add_filter( 'pre_wp_mail', static function ( $x ) use ( &$kaputt ) { return $kaputt ? false : $x; } );
add_filter( 'pre_spawn_cron', '__return_true' ); add_filter( 'pre_http_request', static fn( $x, $a, $url ) => str_contains( $url, 'wp-cron.php' ) ? new WP_Error( 'aus' ) : $x, 10, 3 );
add_action( 'phpmailer_init', static function ( $m ) use ( &$mails ): void { $mails[] = array( 'an' => $m->getToAddresses()[0][0], 'betreff' => $m->Subject, 'html' => $m->Body, 'text' => $m->AltBody, 'kopf' => $m->getCustomHeaders() ); }, 99 );
$zeile = static fn( int $id ) => $wpdb->get_row( "SELECT * FROM $ta WHERE id = $id" );
$setze = static fn( string $t, int $id, array $w ) => $wpdb->update( $t, $w, array( 'id' => $id ) );

/* Anfangs aus */
$ok( '' === ekg_ge_block_start(), 'ausgeschaltet: kein Streifen auf der Startseite' );
$ok( ! ekg_ge_offen() && ! isset( ekg_bausteine()['gebet'] ) && ! str_contains( ekg_ge_block(), 'schicken' ) && str_contains( ekg_ge_block(), '0800 111 0 111' ), 'nach dem Aktivieren aus: keine Seite, kein Formular' );
$l = ekg_ge_einstellungen_lesen( array( 'an' => '1', 'personen' => array( 999999 ), 'wochen' => 99, 'tage' => 0, 'wer' => '<b>' ) );
$ok( ! $l['an'] && array() === $l['personen'] && 12 === $l['wochen'] && 1 === $l['tage'] && 'der Pfarrer' === $l['wer'], 'ohne vorhandene Person nicht einschaltbar, Zahlen begrenzt', $l );
update_option( 'ekg_gebet', ekg_ge_einstellungen_lesen( array( 'an' => '1', 'personen' => array( $team ), 'gebet' => 'Gott, sei nahe.' ) ) );
$alt = get_option( 'ekg_gebet' ); update_option( 'ekg_gebet', array( 'wer' => 'das Pfarramt' ) + (array) $alt );
$ok( array( 'der Pfarrer', 'die Pfarrerin', 'das Pfarrteam', 'das Gemeindebüro' ) === EKG_GE_WER && 'das Pfarramt' === ekg_ge_einstellungen_lesen( array( 'wer' => 'das Pfarramt' ) )['wer'] && 'das Gemeindebüro' === ekg_ge_einstellungen_lesen( array( 'wer' => 'das Gemeindebüro' ) )['wer'], 'vier Bezeichnungen, eine früher gespeicherte bleibt' );
update_option( 'ekg_gebet', $alt );
$h = ekg_ge_formular_anliegen(); $ok( strpos( $h, 'So geht es weiter' ) < strpos( $h, 'Sofort mit jemandem reden' ), 'Ablauf steht vor der Telefonseelsorge' );
preg_match_all( '/ name="([^"\[]+)/', $h . ekg_ge_formular_abo(), $felder ); $ok( count( $felder[1] ) > 8 && ! array_intersect( $felder[1], $GLOBALS['wp']->public_query_vars ), 'kein Feld heißt wie eine Abfrage von WordPress, sonst „Seite nicht gefunden“', $felder[1] );
$ok( ! str_contains( ekg_ge_formular_anliegen(), 'Pfarrteam' ), 'Formular behauptet nicht, wer prüft' );
$ok( ekg_ge_offen() && isset( ekg_bausteine()['gebet'] ) && ! str_contains( ekg_ge_formular_anliegen(), 'value="pfarrer"' ), 'eingeschaltet; ohne Person für Vertrauliches fehlt diese Auswahl' );
update_option( 'ekg_gebet', ekg_ge_einstellungen_lesen( array( 'an' => '1', 'personen' => array( $team ), 'pfarrer' => array( $pfarrer ), 'gebet' => 'Gott, sei nahe.', 'pro_stunde' => 1000 ) ) );
$fertig = (array) get_option( 'ekg_bausteine', array() ); unset( $fertig['gebet'] ); update_option( 'ekg_bausteine', $fertig ); ekg_bausteine_einrichten();
$seite = get_page_by_path( 'fuereinander-beten' ); $menue = array_column( (array) wp_get_nav_menu_items( get_nav_menu_locations()[ EKG_HAUPTBEREICH ] ), 'url' );
$ok( $seite && has_block( 'ekg/gebet', $seite ) && in_array( get_permalink( $seite ), $menue, true ), 'Seite und Menüpunkt angelegt', $menue );

/* Rechte */
$ok( user_can( $team, 'ekg_gebet' ) && user_can( $pfarrer, 'ekg_gebet' ) && user_can( $admin, 'ekg_gebet' ) && ! user_can( $fremd, 'ekg_gebet' ), 'Menü nur für Zuständige und Administration' );
$red = $person( 'gebet-redaktion', 'ekg_redaktion' ); $rechte = get_option( 'ekg_rechte' ); delete_option( 'ekg_rechte' ); $vorher = get_option( 'ekg_gebet' );
$liste = static function (): string { ob_start(); ekg_ge_seite_einstellungen(); return (string) ob_get_clean(); };
$kreuz = static fn( int $id, string $feld = 'personen' ): string => 'name="' . $feld . '[]" value="' . $id . '"';
wp_set_current_user( $admin ); $h = $liste();
$ok( str_contains( $h, $kreuz( $team ) ) && str_contains( $h, $kreuz( $admin ) ) && ! str_contains( $h, $kreuz( $red ) ) && ! in_array( $red, ekg_ge_einstellungen_lesen( array( 'personen' => array( $red ) ) )['personen'], true ), 'Voreinstellung: Redaktion steht nicht zur Wahl und lässt sich nicht eintragen' );
ekg_rechte_speichern( array( 'gebet' => array( 'ekg_redaktion', 'ekg_freigabe' ) ) ); $h = $liste();
$ok( str_contains( $h, $kreuz( $red ) ) && ! str_contains( $h, $kreuz( $red, 'pfarrer' ) ) && ! ekg_ge_darf( 'gemeinde', $red ) && ! user_can( $red, 'ekg_gebet' ) && ! user_can( $red, 'ekg_gemeinde' ), 'Rolle zugelassen: wählbar, liest aber erst nach dem Eintragen, Vertrauliches bleibt getrennt' );
update_option( 'ekg_gebet', ekg_ge_einstellungen_lesen( array( 'personen' => array( $red ), 'an' => '1' ) + $vorher ) ); $ok( ekg_ge_darf( 'gemeinde', $red ) && ekg_ge_offen(), 'eingetragene Redaktion liest' );
delete_option( 'ekg_rechte' ); $h = $liste();
$ok( ! ekg_ge_darf( 'gemeinde', $red ) && ! user_can( $red, 'ekg_gebet' ) && ! ekg_ge_offen() && str_contains( $h, 'liest zurzeit nicht' ) && array( $red ) === ekg_ge_einstellungen_lesen( array( 'personen' => array( $red ), 'an' => '1' ) )['personen'], 'Rolle entzogen: liest sofort nicht mehr, der Eintrag bleibt mit Hinweis stehen' );
false === $rechte ? delete_option( 'ekg_rechte' ) : update_option( 'ekg_rechte', $rechte ); update_option( 'ekg_gebet', $vorher ); wp_delete_user( $red );
$ok( ekg_ge_darf( 'gemeinde', $team ) && ! ekg_ge_darf( 'pfarrer', $team ) && ! ekg_ge_darf( 'gemeinde', $pfarrer ) && ekg_ge_darf( 'pfarrer', $pfarrer ) && ! ekg_ge_darf( 'gemeinde', $admin ), 'Lesen nur, wofür jemand eingetragen ist, auch die Administration nicht' );

/* Schicken */
$text = "Bitte betet für Erika Beispiel.\n[gallery]\nhttps://example.org/video"; $token = ekg_ge_anlegen( 'gemeinde', $text, 'Mara Muster', 'soll weg' );
$a = ekg_ge_anliegen_nach_token( $token );
$ok( $a && 'wartet' === $a->stand && $text === $a->d['text'] && '' === $a->d['kontakt'] && abs( $a->bis - time() - 4 * WEEK_IN_SECONDS ) < 5, 'gespeichert, Kontakt nur bei Vertraulichem, Frist vier Wochen', $a );
$roh = wp_json_encode( $wpdb->get_results( "SELECT * FROM $ta" ) ); $ok( ! str_contains( $roh, 'Erika' ) && ! str_contains( $roh, 'Muster' ) && ! str_contains( $roh, $token ), 'Text, Name und Link stehen nicht lesbar in der Datenbank' );
$ok( 1 === count( $mails ) && 'gebet-team@example.org' === $mails[0]['an'] && ! str_contains( $mails[0]['html'], 'Erika' ) && str_contains( $mails[0]['text'], 'page=ekg-gebet' ), 'Mail nur an Zuständige, ohne den Text', $mails );
$ok( ! ekg_ge_sichtbare() && ! str_contains( ekg_ge_liste(), 'Erika' ), 'vor dem Lesen nicht auf der Website' );
$privat = ekg_ge_anlegen( 'pfarrer', 'Ich möchte reden.', '', 'mara@example.org' ); $pa = ekg_ge_anliegen_nach_token( $privat );
$ok( 'gebet-pfarrer@example.org' === end( $mails )['an'] && 2 === count( $mails ), 'Vertrauliches: Mail nur an die Seelsorge' );
wp_set_current_user( $team ); $liste = wp_json_encode( array_filter( ekg_freigaben(), static fn( $e ) => 'Gebetsanliegen' === $e['art'] ) );
$ok( str_contains( $liste, 'anliegen-' . $a->id ) && ! str_contains( $liste, 'anliegen-' . $pa->id ) && ! str_contains( $liste, 'Erika' ), '„Zur Freigabe“ nennt es ohne Text, Vertrauliches nicht', $liste );
ob_start(); ekg_ge_seite_pruefen(); $html = ob_get_clean(); $ok( str_contains( $html, 'Erika' ) && str_contains( $html, 'Mara Muster' ) && ! str_contains( $html, 'möchte reden' ), 'Leseseite zeigt dem Team nur das Seine' );
$ok( 'ge_fort_fehler' === ekg_ge_entscheiden( $pa->id, 'gelesen', '' ) && 'wartet' === $zeile( $pa->id )->stand, 'Team kann Vertrauliches nicht anfassen' );
foreach ( array( $admin, $fremd ) as $u ) { wp_set_current_user( $u ); ob_start(); ekg_ge_seite_pruefen(); $html = ob_get_clean(); $ok( ! str_contains( $html, 'Erika' ) && 'ge_fort_fehler' === ekg_ge_entscheiden( $a->id, 'online', 'Text' ), 'nicht Zuständige sehen und entscheiden nichts' ); }
wp_set_current_user( $pfarrer ); $ok( 'ge_fort_fehler' === ekg_ge_entscheiden( $pa->id, 'online', 'Ich möchte reden.' ) && 'ge_gelesen' === ekg_ge_entscheiden( $pa->id, 'gelesen', '' ) && ! ekg_ge_sichtbare(), 'Vertrauliches lässt sich nie veröffentlichen' );
$ok( str_contains( ekg_ge_absenderseite( $privat, array() )[2], 'hat Ihr Anliegen gelesen' ), 'Absender sieht, dass es gelesen ist' );

/* Veröffentlichen */
wp_set_current_user( $team ); $neu = "Bitte betet für eine kranke Frau. <script>x</script>\n[gallery]\nhttps://example.org/video";
$ok( 'ge_leer_fehler' === ekg_ge_entscheiden( $a->id, 'online', ' ' ) && 'ge_leer_fehler' === ekg_ge_entscheiden( $a->id, 'online', str_repeat( 'ä', 601 ) ), 'leerer und zu langer Text werden abgelehnt' );
$ok( 'ge_online' === ekg_ge_entscheiden( $a->id, 'online', $neu ) && wp_next_scheduled( 'ekg_gebet_weiter' ), 'veröffentlicht, Versand geplant' );
$a = ekg_ge_anliegen( $a->id ); $ok( ! str_contains( wp_json_encode( $a->d ), 'Erika' ), 'ursprüngliche Fassung ist überschrieben' );
wp_set_current_user( 0 ); $html = ekg_ge_liste();
$ok( str_contains( $html, 'kranke Frau' ) && ! str_contains( $html, 'Muster' ) && ! str_contains( $html, '<script>' ) && ! str_contains( $html, '[gallery' ) && ! str_contains( $html, 'https://example.org/video' ), 'Liste: ohne Namen, fremder Text löst nichts aus' );
$ok( '' === ekg_ge_block_start(), 'Streifen abgeschaltet: Startseite bleibt leer' ); $o = get_option( 'ekg_gebet' ); update_option( 'ekg_gebet', array_diff_key( $o, array( 'startseite' => 1 ) ) ); ekg_bausteine_einrichten(); $html = ekg_ge_block_start();
$ok( str_contains( $html, 'Ein Mensch bittet' ) && str_contains( $html, 'gebet=schicken' ) && ! str_contains( $html, 'kranke' ), 'Startseite nennt die Zahl, nie den Text; ohne eigene Festlegung an', $html ); update_option( 'ekg_gebet', $o );
$ok( 'ge_fort_fehler' === ekg_ge_entscheiden( $a->id, 'ablehnen', '' ), 'ohne Anmeldung keine Entscheidung' );

/* Mitbeten */
$ok( ekg_ge_zaehlen( $a->id, 1 ) && ekg_ge_zaehlen( $a->id, 1 ) && ekg_ge_zaehlen( $a->id, -1 ) && 1 === ekg_ge_anliegen( $a->id )->gebete && ! ekg_ge_zaehlen( $pa->id, 1 ), 'zählt und nimmt zurück, nur bei Sichtbarem' );
ekg_ge_zaehlen( $a->id, -1 ); ekg_ge_zaehlen( $a->id, -1 ); $ok( 0 === ekg_ge_anliegen( $a->id )->gebete, 'nie unter null' );
$_COOKIE[ EKG_GE_COOKIE ] = ekg_ge_marke( $a->id ) . '_' . ( $a->id + 1 ) . '.0123456789abcdef_quatsch'; $ok( array( $a->id ) === ekg_ge_gebetet(), 'nur echte Merker im Cookie zählen', ekg_ge_gebetet() ); unset( $_COOKIE[ EKG_GE_COOKIE ] );

/* Rückmeldung per Mail */
ekg_ge_aendern( $a, array(), array( 'mail' => 'mara@example.org', 'token' => $token ) ); ekg_ge_zaehlen( $a->id, 1 ); $mails = array(); ekg_ge_rueckmeldungen(); $ok( ! $mails, 'ohne Bestätigung keine Rückmeldung' );
$link = $a->id . '-' . ekg_ge_mail_siegel( $a ); $s = ekg_ge_mailseite( $link, false ); $ok( ! ekg_ge_anliegen( $a->id )->d['mail_ok'] && ! str_contains( $s[2], 'kranke' ), 'bloßer Aufruf bestätigt nichts und verrät nichts' );
ekg_ge_mailseite( $link, true ); $ok( ekg_ge_anliegen( $a->id )->d['mail_ok'], 'Knopf bestätigt' ); ekg_ge_rueckmeldungen(); $ok( ! $mails, 'Gebete von vorher werden nicht nachgemeldet' );
ekg_ge_zaehlen( $a->id, 1 ); $kaputt = true; ekg_ge_rueckmeldungen(); $kaputt = false; $ok( 1 === ekg_ge_anliegen( $a->id )->gemeldet, 'gescheiterte Mail wird später wiederholt', $zeile( $a->id ) );
ekg_ge_rueckmeldungen(); $ok( 1 === count( $mails ) && '2 Menschen haben für Sie gebetet' === $mails[0]['betreff'] && ! str_contains( $mails[0]['html'], 'kranke' ) && str_contains( $mails[0]['text'], $token ), 'Rückmeldung mit Zahl, ohne den Text', $mails );
ekg_ge_zaehlen( $a->id, 1 ); ekg_ge_rueckmeldungen(); $ok( 1 === count( $mails ), 'höchstens einmal am Tag' ); $setze( $ta, $a->id, array( 'mail_am' => time() - DAY_IN_SECONDS ) ); ekg_ge_rueckmeldungen(); $ok( 2 === count( $mails ), 'am nächsten Tag wieder' );
$ok( str_contains( ekg_ge_mailseite( $a->id . '-' . str_repeat( 'a', 40 ), true )[2], 'nicht mehr gespeichert' ), 'falscher Link bewirkt nichts' ); $_POST = array( 'tun' => 'weg' ); ekg_ge_mailseite( $link, true ); $_POST = array(); $d = ekg_ge_anliegen( $a->id )->d; $ok( '' === $d['mail'] && '' === $d['token'], 'abgestellt: Adresse und Link gelöscht' );

/* Nachricht des Absenders */
$a = ekg_ge_anliegen( $a->id );
ekg_ge_aendern( $a, array( 'dank' => 'wartet' ), array( 'dank' => 'Danke, Erika geht es besser.' ) ); wp_set_current_user( $team );
$ok( ! str_contains( ekg_ge_liste(), 'besser' ) && 1 === count( ekg_ge_wartende( true, true ) ), 'Dank wartet auf das Lesen' ); ekg_ge_entscheiden( $a->id, 'dank', 'Danke, es geht ihr besser.' ); $ok( str_contains( ekg_ge_liste(), 'es geht ihr besser' ) && ! ekg_ge_wartende( true, true ), 'Dank steht unter dem Anliegen' );

/* Anmelden per Mail */
wp_set_current_user( 0 ); $mails = array(); $ok( ekg_ge_mail_anmelden( 'Eva@example.org', 'sofort' ) && 1 === count( $mails ) && str_contains( $mails[0]['text'], 'gebet-bestaetigen=' ), 'Mail zum Bestätigen' );
$eva = ekg_ge_abo_nach_mail( 'eva@example.org' ); $ok( $eva && ! $eva->aktiv && ! str_contains( strtolower( wp_json_encode( $wpdb->get_results( "SELECT * FROM $tb" ) ) ), 'eva' ), 'noch nicht aktiv, Adresse verschlüsselt' );
ekg_ge_mail_anmelden( 'eva@example.org', 'sofort' ); $ok( 1 === count( $mails ) && 1 === (int) $wpdb->get_var( "SELECT COUNT(*) FROM $tb" ), 'mehrfach abgeschickt: nur eine Mail' );
ekg_ge_aboseite( 'bestaetigen', $eva->d['token'], false ); $ok( 0 === ekg_ge_abo_anzahl( 'mail' ), 'bloßer Aufruf bestätigt nicht' ); ekg_ge_aboseite( 'bestaetigen', $eva->d['token'], true ); $ok( 1 === ekg_ge_abo_anzahl( 'mail' ), 'Knopf bestätigt' );
$mails = array(); ekg_ge_verschicken(); $ok( ! $mails, 'was schon da war, wird nicht gemeldet' );
foreach ( array( 'tag' => 'taeglich', 'woche' => 'woechentlich' ) as $n => $takt ) { ekg_ge_mail_anmelden( "$n@example.org", $takt ); ekg_ge_abo_bestaetigen( ekg_ge_abo_nach_mail( "$n@example.org" ) ); }
$online = static function ( int $vor ) use ( $ta, $setze, $team ): int { $t = ekg_ge_anlegen( 'gemeinde', 'Noch ein geheimes Anliegen' ); $x = ekg_ge_anliegen_nach_token( $t ); ekg_ge_veroeffentlichen( $x, 'Noch ein geheimes Anliegen' ); $setze( $ta, $x->id, array( 'online' => time() + $vor ) ); return $x->id; };
$b = $online( 1 ); $mails = array(); $kaputt = true; ekg_ge_verschicken(); $kaputt = false; $ok( 0 === (int) $wpdb->get_var( "SELECT MAX(gesendet) FROM $tb" ), 'gescheiterter Versand wird wiederholt' );
ekg_ge_verschicken(); $ok( 3 === count( $mails ) && 'Es gibt ein neues Gebetsanliegen' === $mails[0]['betreff'] && ! str_contains( wp_json_encode( $mails ), 'geheimes' ), 'neues Anliegen: alle drei bekommen Nachricht, ohne den Text', array_column( $mails, 'betreff' ) );
$ok( in_array( 'List-Unsubscribe-Post', array_column( $mails[0]['kopf'], 0 ), true ) && str_contains( $mails[0]['text'], 'gebet-abmelden=' ), 'jede Mail lässt sich abbestellen' );
ekg_ge_verschicken(); $ok( 3 === count( $mails ), 'keine doppelten Nachrichten' );
$online( 2 ); $online( 3 ); $mails = array(); ekg_ge_verschicken(); $ok( array( 'eva@example.org' ) === array_map( 'strtolower', array_column( $mails, 'an' ) ) && 'Es gibt 2 neue Gebetsanliegen' === $mails[0]['betreff'], 'gleich danach nur „sofort“, zwei in einer Mail', $mails );
$wpdb->query( "UPDATE $tb SET gesendet = gesendet - " . DAY_IN_SECONDS ); $mails = array(); ekg_ge_verschicken(); $ok( array( 'tag@example.org' ) === array_column( $mails, 'an' ), 'einen Tag später „täglich“', array_column( $mails, 'an' ) );
$wpdb->query( "UPDATE $tb SET gesendet = gesendet - " . WEEK_IN_SECONDS ); $mails = array(); ekg_ge_verschicken(); $ok( array( 'woche@example.org' ) === array_column( $mails, 'an' ), 'eine Woche später „wöchentlich“' );
$online( 4 ); update_option( 'ekg_gebet', array( 'pro_stunde' => 1 ) + get_option( 'ekg_gebet' ) ); delete_option( 'ekg_gebet_stunde' ); $wpdb->query( "UPDATE $tb SET gesendet = 0" ); if ( function_exists( 'ekg_nl_tabelle' ) ) { $wpdb->query( 'DELETE FROM ' . ekg_nl_tabelle( 'post' ) ); }
$mails = array(); ekg_ge_verschicken(); $ok( 1 === count( $mails ), 'Höchstzahl je Stunde gilt', count( $mails ) ); update_option( 'ekg_gebet', array( 'pro_stunde' => 1000 ) + get_option( 'ekg_gebet' ) ); ekg_ge_verschicken(); $ok( 3 === count( $mails ), 'der Rest folgt' );
$mails = array(); $wpdb->query( "UPDATE $tb SET mail_am = 0" ); ekg_ge_mail_anmelden( 'eva@example.org', 'woechentlich' ); $ok( 'sofort' === ekg_ge_abo_nach_mail( 'eva@example.org' )->takt && str_contains( $mails[0]['text'], 'takt=woechentlich' ), 'andere Häufigkeit erst nach Bestätigung' ); $_GET['takt'] = 'woechentlich'; ekg_ge_aboseite( 'bestaetigen', $eva->d['token'], true ); unset( $_GET['takt'] ); $ok( 'woechentlich' === ekg_ge_abo_nach_mail( 'eva@example.org' )->takt, 'Häufigkeit geändert' );
ekg_ge_aboseite( 'abmelden', $eva->d['token'], false ); $ok( ekg_ge_abo_nach_mail( 'eva@example.org' ), 'bloßer Aufruf meldet nicht ab' ); ekg_ge_aboseite( 'abmelden', $eva->d['token'], true ); $ok( ! ekg_ge_abo_nach_mail( 'eva@example.org' ), 'abgemeldet und gelöscht' );

/* Push */
if ( ekg_ge_push_da() ) {
	add_filter( 'ekg_push_adresse_erlaubt', static fn( $e, $u ) => $e || str_starts_with( $u, 'http://localhost:9200/' ), 10, 2 ); $wpdb->query( 'DELETE FROM ' . ekg_push_tabelle( 'abos' ) );
	$ablage = sys_get_temp_dir() . '/ekg-push.jsonl'; @unlink( $ablage ); $zahl = static fn(): int => is_file( $ablage ) ? count( file( $ablage ) ) : 0;
	$rufen = static function ( string $weg, array $d ) { $r = new WP_REST_Request( 'POST', $weg ); $r->set_body_params( $d ); $x = rest_do_request( $r ); return array( $x->get_status(), $x->get_data() ); };
	$geraet = static function ( string $pfad ): array { $p = ekg_push_schluesselpaar(); return array( 'adresse' => 'http://localhost:9200/' . $pfad, 'p256dh' => ekg_push_b64( $p[1] ), 'auth' => ekg_push_b64( random_bytes( 16 ) ) ); };
	$g = $geraet( 'ok/gebet' ); $r = $rufen( '/ekg-gebet/v1/geraet', $g + array( 'takt' => 'sofort' ) ); $ok( 200 === $r[0] && 1 === $zahl() && 1 === ekg_ge_abo_anzahl( 'push' ), 'Gerät angemeldet, Begrüßung verschickt', $r );
	$ok( 400 === $rufen( '/ekg-gebet/v1/geraet', array( 'adresse' => 'https://example.org/x', 'takt' => 'sofort' ) + $g )[0] && 502 === $rufen( '/ekg-gebet/v1/geraet', $geraet( '410/x' ) + array( 'takt' => 'sofort' ) )[0] && 400 === $rufen( '/ekg-gebet/v1/geraet', $g + array( 'takt' => 'dauernd' ) )[0] && 1 === ekg_ge_abo_anzahl( 'push' ), 'fremde und erfundene Adressen abgelehnt' );
	$online( 5 ); $mails = array(); $vor = $zahl(); ekg_ge_verschicken(); $ok( $vor + 1 === $zahl(), 'Push bei neuem Anliegen', $zahl() );
	$ok( array( 'an' => false, 'bereiche' => array() ) === $rufen( '/ekg-push/v1/geraet', $geraet( 'ok/gewechselt' ) + array( 'bisher' => $g['adresse'] ) )[1] && ! ekg_ge_abo_nach_geraet( $g['adresse'] ) && 'sofort' === ekg_ge_abo_nach_geraet( 'http://localhost:9200/ok/gewechselt' )->takt && 0 === ekg_push_anzahl(), 'neue Adresse des Browsers wird übernommen' );
	$g['adresse'] = 'http://localhost:9200/ok/gewechselt'; $rufen( '/ekg-push/v1/geraet', $g + array( 'bereiche' => array( EKG_HAUPTBEREICH ) ) ); $ok( true === $rufen( '/ekg-push/v1/geraet/aus', array( 'adresse' => $g['adresse'] ) )[1]['behalten'] && ekg_ge_abo_nach_geraet( $g['adresse'] ), 'Push der Website aus: Gebetsanliegen bleiben an' );
	$rufen( '/ekg-push/v1/geraet', $g + array( 'bereiche' => array( EKG_HAUPTBEREICH ) ) ); $ok( true === $rufen( '/ekg-gebet/v1/geraet/aus', array( 'adresse' => $g['adresse'] ) )[1]['behalten'] && 1 === ekg_push_anzahl(), 'Gebetsanliegen aus: Push der Website bleibt an' );
	$ok( false === $rufen( '/ekg-push/v1/geraet/aus', array( 'adresse' => $g['adresse'] ) )[1]['behalten'], 'beides aus: Anmeldung im Browser darf weg' );
	ekg_ge_geraet_speichern( 'http://localhost:9200/410/weg', $g['p256dh'], $g['auth'], 'sofort' ); $online( 6 ); ekg_ge_verschicken(); $ok( 0 === ekg_ge_abo_anzahl( 'push' ), 'im Browser abgeschaltetes Gerät wird gelöscht' );
} else { $ok( false, 'ekg-push ab 1.2.0 ist aktiv' ); }

/* Auskunft und Löschung */
$ok( 1 === count( apply_filters( 'wp_privacy_personal_data_exporters', array() )['ekg-gebet']['callback']( 'mara@example.org' )['data'] ), 'Auskunft findet den Kontakt' ); $weg = apply_filters( 'wp_privacy_personal_data_erasers', array() )['ekg-gebet']['callback']; $weg( 'mara@example.org' ); $weg( 'tag@example.org' ); $ok( ! ekg_ge_anliegen_nach_token( $privat ) && ! ekg_ge_abo_nach_mail( 'tag@example.org' ), 'Löschung entfernt Anliegen und Anmeldung' );

/* Fristen */
$setze( $ta, $b, array( 'bis' => time() - 1 ) ); $ok( ! ekg_ge_anliegen( $b ) && ! in_array( $b, array_column( ekg_ge_sichtbare(), 'id' ), true ), 'nach der Frist sofort nicht mehr zu sehen' ); ekg_ge_mail_anmelden( 'nie@example.org', 'sofort' ); $wpdb->query( "UPDATE $tb SET eingang = 1 WHERE aktiv = 0" ); ekg_ge_aufraeumen(); $ok( ! $zeile( $b ) && ! ekg_ge_abo_nach_mail( 'nie@example.org' ), 'aufgeräumt: Abgelaufenes und Unbestätigtes gelöscht' );
$x = ekg_ge_anliegen_nach_token( ekg_ge_anlegen( 'gemeinde', 'Liegt lange' ) ); $setze( $ta, $x->id, array( 'eingang' => time() - 5 * DAY_IN_SECONDS ) ); $mails = array(); ekg_ge_erinnern(); ekg_ge_erinnern(); $ok( count( $mails ) === ( (int) wp_date( 'G' ) >= 8 && (int) wp_date( 'N' ) < 6 ? 1 : 0 ), 'eine Erinnerung am Tag, nur werktags ab 8 Uhr', $mails );
wp_set_current_user( $team ); ekg_ge_entscheiden( $x->id, 'ablehnen', '' ); wp_set_current_user( 0 ); $ok( 'abgelehnt' === $zeile( $x->id )->stand && ! in_array( $x->id, array_column( ekg_ge_sichtbare(), 'id' ), true ), 'nicht veröffentlicht' );

/* Suchmaschinen */
$ids = get_posts( apply_filters( 'wp_sitemaps_posts_query_args', array( 'post_type' => 'page', 'numberposts' => -1, 'fields' => 'ids' ), 'page' ) ); $ok( $ids && ! in_array( $seite->ID, $ids, true ), 'steht nicht in der Sitemap' );
defined( 'REST_REQUEST' ) || define( 'REST_REQUEST', true ); $inhalt = rest_do_request( new WP_REST_Request( 'GET', '/wp/v2/pages/' . $seite->ID ) )->get_data()['content']['rendered'] ?? ''; $ok( ! str_contains( $inhalt, 'geheimes' ), 'WordPress-Schnittstelle zeigt keine Anliegen', $inhalt );
$wpdb->query( "DELETE FROM $ta" ); $wpdb->query( "DELETE FROM $tb" ); foreach ( array( 'ekg_gebet', 'ekg_gebet_stunde', 'ekg_gebet_erinnert' ) as $o ) { delete_option( $o ); }
echo $f ? "\n$f FEHLER\n" : "\nAlles in Ordnung.\n";
