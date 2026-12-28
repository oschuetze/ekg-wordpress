<?php
/** Prüft ekg-anmeldung: Plätze, Warteliste, Nachrücken, Mails, Fristen, Rechte. wp eval-file tests/anmeldung.php, nur im Test-WordPress. */
require_once WP_PLUGIN_DIR . '/ekg-anmeldung/includes/verwaltung.php'; require_once WP_PLUGIN_DIR . '/ekg-anmeldung/includes/einrichten.php';
$f = 0; $ok = static function ( $g, string $w, $i = '' ) use ( &$f ): void { if ( ! $g ) { ++$f; } echo $g ? 'ok     ' : 'FEHLER ', $w, $g ? '' : ' ' . wp_json_encode( $i, JSON_UNESCAPED_UNICODE ), "\n"; };
global $wpdb; $tab = ekg_anm_tabelle();
foreach ( get_posts( array( 'post_type' => 'veranstaltung', 'numberposts' => -1, 'post_status' => 'any', 's' => 'ANM-Test' ) ) as $p ) { wp_delete_post( $p->ID, true ); }
$jetzt = '2026-12-01 10:00:00'; add_filter( 'ekg_jetzt', static function () use ( &$jetzt ) { return $jetzt; } );
$mails = array(); $kaputt = false; $von = array();
add_filter( 'pre_wp_mail', static function ( $x, $m ) use ( &$mails, &$kaputt, &$von ) { $m['von'] = apply_filters( 'wp_mail_from', 'x@example.org' ); $mails[] = $m; return ! $kaputt; }, 1, 2 );
$termin = static function ( string $titel, string $beginn, array $k = array(), array $meta = array() ): int { $id = wp_insert_post( array( 'post_type' => 'veranstaltung', 'post_status' => 'publish', 'post_title' => 'ANM-Test ' . $titel ) ); foreach ( array( 'ekg_beginn' => $beginn, 'ekg_ort' => 'Gemeindehaus' ) + $meta as $a => $b ) { update_post_meta( $id, $a, $b ); } update_post_meta( $id, EKG_ANM_META, wp_slash( array_merge( ekg_anm_vorgabe(), array( 'aktiv' => true ), $k ) ) ); return $id; };
$an = static function ( int $t, string $name, int $n = 1 ): array { return ekg_anm_eintragen( $t, ekg_anm_konfig( $t ), array( 'name' => $name, 'mail' => strtolower( $name ) . '@example.org', 'felder' => array(), 'personen' => array_map( static fn( $i ) => array( 'name' => "$name $i", 'felder' => array() ), range( 1, $n ) ) ) ); };
$st = static fn( int $id ): string => ekg_anm_lesen( $id )->status ?? 'weg';

/* Plätze und Reihenfolge */
$t = $termin( 'Musical & Fest', '2026-12-20T15:00', array( 'plaetze' => 4, 'wer' => 'andere', 'preis' => 1250, 'preis_weitere' => 500 ) );
[ $l1, $a ] = $an( $t, 'Anna', 3 ); [ $l2, $b ] = $an( $t, 'Bernd', 3 ); [ $l3, $c ] = $an( $t, 'Clara', 1 ); [ $l4, $d ] = $an( $t, 'Dora', 2 );
$ok( array( 'offen', 'offen', 'warteliste', 'warteliste' ) === array( $l1, $l2, $l3, $l4 ), 'letzter Platz: Anmeldung gilt ganz, danach Warteliste', array( $l1, $l2, $l3, $l4 ) );
$ok( 6 === ekg_anm_stand( $t )['angemeldet'] && 3 === ekg_anm_stand( $t )['wartend'], 'Stand gezählt', ekg_anm_stand( $t ) );
$ok( 'doppelt' === $an( $t, 'Anna', 3 )[0], 'doppelte Anmeldung abgewiesen' );
$ok( 2250 === ekg_anm_lesen( $a )->betrag, 'Betrag 12,50 + 2 × 5,00', ekg_anm_lesen( $a )->betrag );
$ok( ! str_contains( $wpdb->get_var( "SELECT GROUP_CONCAT(daten) FROM $tab" ), 'Anna' ), 'Angaben liegen verschlüsselt' );
$mails = array(); ekg_anm_status_setzen( $a, 'abgemeldet', 'abgemeldet', 'selbst' );
$ok( 'angemeldet' === $st( $c ) && 'warteliste' === $st( $d ) && 2 === count( $mails ), 'einer rückt nach (3 + 1 = 4 von 4), der nächste wartet weiter', array( $st( $c ), $st( $d ), count( $mails ) ) );
$ok( str_contains( $mails[1]['message'], 'nachgerückt' ) && str_contains( $mails[1]['message'], 'ANM-Test Musical &amp; Fest' ) && str_contains( $mails[1]['message'], '12,50' ) && str_contains( $mails[1]['message'], 'DE85' ) && str_contains( $mails[1]['message'], 'abmelden=' ) && ! str_contains( $mails[1]['message'], '{' ), 'Mail zum Nachrücken vollständig', $mails[1] );
ekg_anm_status_setzen( $b, 'warteliste', 'verschoben', 'Team' );
$ok( 'warteliste' === $st( $b ) && 'angemeldet' === $st( $d ), 'vom Team verschoben: rückt nicht selbst nach, der nächste schon', array( $st( $b ), $st( $d ) ) );
$ok( 'offen' === $an( $t, 'Emil', 1 )[0], 'nur von Hand Wartende blockieren keine freien Plätze' );
ekg_anm_status_setzen( $b, 'angemeldet', '', 'Team' ); $ok( 7 === ekg_anm_stand( $t )['angemeldet'], 'Team darf überbuchen' );

/* Warteliste begrenzt, ohne, Nachrücken von Hand, mehr Plätze */
$t2 = $termin( 'Begrenzt', '2026-12-20T15:00', array( 'plaetze' => 1, 'wer' => 'andere', 'warteliste' => 'begrenzt', 'warteliste_max' => 1, 'nachruecken' => 'hand' ) );
[ , $x ] = $an( $t2, 'A' ); [ $l, $y ] = $an( $t2, 'B', 2 ); $ok( 'warteliste' === $l && 'voll' === $an( $t2, 'C' )[0], 'begrenzte Warteliste ist voll' );
ekg_anm_status_setzen( $x, 'storniert', '', 'Team' ); $ok( 'warteliste' === $st( $y ) && 'warteliste' === ekg_anm_lage( $t2, array( 'warteliste' => 'unbegrenzt' ) + ekg_anm_konfig( $t2 ) ), 'Nachrücken von Hand: Platz bleibt frei, Neue stellen sich hinten an' );
update_post_meta( $t2, EKG_ANM_META, array( 'nachruecken' => 'auto', 'plaetze' => 0 ) + ekg_anm_konfig( $t2 ) ); $ok( 1 === ekg_anm_plaetze_neu_verteilen( $t2 ) && 'angemeldet' === $st( $y ), 'mehr Plätze: Wartende rücken nach' );

/* Zeitraum */
$t3 = $termin( 'Zeit', '2026-12-20T15:00', array( 'beginn' => '2026-12-05T18:00', 'ende' => '2026-12-10T12:00' ) );
foreach ( array( '2026-12-05 17:59:59' => 'noch_nicht', '2026-12-05 18:00:00' => 'offen', '2026-12-10 11:59:00' => 'offen', '2026-12-10 12:00:00' => 'vorbei' ) as $jetzt => $soll ) { $ok( $soll === ekg_anm_lage( $t3, ekg_anm_konfig( $t3 ) ), "Zeitraum $jetzt: $soll", ekg_anm_lage( $t3, ekg_anm_konfig( $t3 ) ) ); }
$jetzt = '2026-12-06 10:00:00'; update_post_meta( $t3, 'ekg_abgesagt', '1' ); $ok( 'abgesagt' === $an( $t3, 'Z' )[0], 'abgesagter Termin nimmt nichts an' );

/* Eingaben */
$k = array( 'wer' => 'weitere', 'max_personen' => 3, 'felder' => array( array( 'key' => 'geb', 'name' => 'Geburtstag', 'art' => 'geburtsdatum', 'je' => 'person', 'pflicht' => true, 'optionen' => array(), 'min' => 6, 'max' => 12 ), array( 'key' => 'essen', 'name' => 'Essen', 'art' => 'auswahl', 'je' => 'anmeldung', 'pflicht' => false, 'optionen' => array( 'mit', 'ohne' ), 'min' => null, 'max' => null ) ) );
$t4 = $termin( 'Eingaben', '2026-12-20T15:00', $k ); $kk = ekg_anm_konfig( $t4 );
$e = static fn( array $p ) => ekg_anm_eingaben( $p + array( 'name' => 'Eva Test', 'mail' => 'eva@example.org', 'einwilligung' => '1' ), $t4, $kk );
[ $w, $fe ] = $e( array( 'personen' => array( 101 => array( 'name' => 'Max Test', 'felder' => array( 'geb' => '20.12.2020' ) ), 0 => array( 'felder' => array( 'geb' => '2014-12-20' ) ), 102 => array( 'name' => '', 'felder' => array( 'geb' => '' ) ) ) ) );
$ok( ! $fe && array( 'Eva Test', 'Max Test' ) === array_column( $w['personen'], 'name' ) && '2020-12-20' === $w['personen'][1]['felder']['geb'], 'zwei Personen, leere Zeile fällt weg, Alter genau 6 und 12 am Termin', array( $w, $fe ) );
$ok( 'p0-geb' === array_key_first( $e( array( 'personen' => array( array( 'felder' => array( 'geb' => '2020-12-21' ) ) ) ) )[1] ), 'einen Tag zu jung' );
$ok( isset( $e( array( 'name' => 'Klick www.x.de', 'personen' => array( array( 'felder' => array( 'geb' => '2016-01-01' ) ) ) ) )[1]['name'] ), 'Link im Namen abgewiesen' );
$ok( isset( $e( array( 'felder' => array( 'essen' => 'böse' ), 'personen' => 'x' ) )[1]['f-essen'] ), 'fremde Auswahl abgewiesen, falsche Typen stören nicht' );
$fe = array(); $gel = ekg_anm_konfig_lesen( array( 'preis' => '12,5', 'preis_weitere' => '0', 'plaetze' => '-3', 'beginn' => '2026-02-31T10:00', 'felder' => array( array( 'name' => 'Neu', 'art' => 'text', 'je' => 'person' ) ) ), $kk, true, $fe );
$ok( 1250 === $gel['preis'] && 0 === $gel['preis_weitere'] && 0 === $gel['plaetze'] && '' === $gel['beginn'] && 1 === count( $fe ), 'Einstellungen gelesen', $gel ); $ok( 3 === count( $gel['felder'] ) && 1 === count( ekg_anm_felder( $gel ) ), 'entfernte Fragen bleiben für alte Antworten erhalten' );

/* Gesundheitsangaben */
$gf = static fn( string $key, string $name, string $je, string $art = 'text' ): array => array( 'key' => $key, 'name' => $name, 'art' => $art, 'je' => $je, 'pflicht' => false, 'gesundheit' => true, 'optionen' => array(), 'min' => null, 'max' => null );
$t5 = $termin( 'Gesundheit', '2026-12-20T15:00', array( 'wer' => 'andere', 'felder' => array( $gf( 'allergie', 'Allergien', 'person' ), $gf( 'medi', 'Medikamente', 'anmeldung', 'haken' ), array( 'gesundheit' => false, 'key' => 'schule' ) + $gf( '', 'Schule', 'person' ) ) ) ); $k5 = ekg_anm_konfig( $t5 );
$e5 = static fn( array $p, string $allergie, array $f = array() ) => ekg_anm_eingaben( $p + array( 'name' => 'Eva Test', 'mail' => 'eva@example.org', 'einwilligung' => '1', 'felder' => $f, 'personen' => array( array( 'name' => 'Max Test', 'felder' => array( 'schule' => 'Lindenschule' ) ), array( 'name' => 'Mia Test', 'felder' => array( 'allergie' => $allergie ) ) ) ), $t5, $k5 );
$ok( array( 'gesundheit' ) === array_keys( $e5( array(), 'Nüsse' )[1] ) && array( 'gesundheit' ) === array_keys( $e5( array(), '', array( 'medi' => 'ja' ) )[1] ), 'Gesundheitsangabe ohne Einwilligung abgewiesen, auch bei der zweiten Person und als Ankreuzfeld' );
$ok( ! $e5( array(), '' )[1], 'ohne Gesundheitsangabe keine Einwilligung nötig', $e5( array(), '' )[1] ); $ok( ! isset( ekg_anm_eingaben( array( 'gesundheit' => '1' ), $t4, $kk )[0]['gesundheit'] ), 'Termin ohne Gesundheitsfrage kennt keine Einwilligung' );
[ $w, $fe ] = $e5( array( 'gesundheit' => '1' ), 'Nüsse' ); [ , $g5 ] = ekg_anm_eintragen( $t5, $k5, $w ); $z5 = ekg_anm_lesen( $g5 );
$ok( ! $fe && array( 'allergie' ) === $z5->d['gesundheit']['felder'] && str_contains( $z5->d['verlauf'][1][1], $k5['einwilligung_gesundheit'] ), 'Einwilligung mit Wortlaut gespeichert', $z5->d );
$html5 = static function () use ( $g5, $k5, $t5 ): string { ob_start(); ekg_anm_zeile( ekg_anm_lesen( $g5 ), 1, $k5, ekg_anm_stand( $t5 ) ); return ob_get_clean(); };
$ok( str_contains( $html5(), 'Einwilligung liegt vor' ) && str_contains( $html5(), 'value="gesundheit"' ), 'Liste zeigt die Einwilligung' );
$k6 = $k5; $k6['felder'][0]['gesundheit'] = false; update_post_meta( $t5, EKG_ANM_META, wp_slash( $k6 ) );
$ok( ekg_anm_gesundheit_loeschen( $g5, 'Test' ) && ! str_contains( wp_json_encode( ekg_anm_lesen( $g5 )->d, JSON_UNESCAPED_UNICODE ), 'Nüsse' ) && 'Lindenschule' === ekg_anm_lesen( $g5 )->d['personen'][0]['felder']['schule'] && 'Mia Test' === ekg_anm_lesen( $g5 )->d['personen'][1]['name'] && 'angemeldet' === $st( $g5 ), 'Widerruf löscht nur die Gesundheitsangaben, auch wenn die Frage inzwischen umgestellt ist', ekg_anm_lesen( $g5 )->d );
$ok( ! str_contains( $html5(), 'value="gesundheit"' ) && ! ekg_anm_gesundheit_loeschen( $g5, 'Test' ), 'danach nichts mehr zu löschen' ); update_post_meta( $t5, EKG_ANM_META, wp_slash( $k5 ) );
[ $w ] = $e5( array( 'gesundheit' => '1', 'mail' => 'zwei@example.org' ), '' ); [ , $g6 ] = ekg_anm_eintragen( $t5, $k5, $w ); $ok( empty( ekg_anm_lesen( $g6 )->d['gesundheit'] ) && 1 === count( ekg_anm_lesen( $g6 )->d['verlauf'] ), 'angekreuzt ohne Angaben: nichts vermerkt' );
$fe = array(); $gel = ekg_anm_konfig_lesen( array( 'felder' => array( array( 'name' => 'Allergien', 'art' => 'text', 'je' => 'person', 'gesundheit' => '1', 'pflicht' => '1' ) ) ), array(), false, $fe ); $ok( $gel['felder'][0]['gesundheit'] && ! $gel['felder'][0]['pflicht'] && ekg_anm_vorgabe()['einwilligung_gesundheit'] === $gel['einwilligung_gesundheit'], 'Gesundheitsfrage ist nie Pflicht, leerer Text wird zur Vorgabe', $gel );
$ok( ! ekg_anm_gesundheit_felder( $kk ) && ! str_contains( ekg_anm_formular_html( $t4, $kk, 'offen' ), 'anm-gesundheit' ) && str_contains( ekg_anm_formular_html( $t5, $k5, 'offen' ), 'id="anm-gesundheit"' ), 'alte Einstellungen ohne das neue Merkmal: Formular wie bisher' );

/* Auskunft und Löschung über Werkzeuge > Personenbezogene Daten */
$aus = apply_filters( 'wp_privacy_personal_data_exporters', array() )['ekg-anmeldung']['callback']; $weg = apply_filters( 'wp_privacy_personal_data_erasers', array() )['ekg-anmeldung']['callback'];
$d1 = $termin( 'Auskunft', '2026-12-20T15:00', array( 'plaetze' => 1, 'preis' => 1250, 'team_mail' => 'team@example.org', 'wer' => 'andere', 'felder' => array( $gf( 'allergie', 'Allergien', 'person' ) ) ) ); $kd = ekg_anm_konfig( $d1 );
[ , $x1 ] = ekg_anm_eintragen( $d1, $kd, array( 'name' => 'Ina <b>Test', 'mail' => 'Ina@example.org', 'felder' => array(), 'personen' => array( array( 'name' => 'Kind Test', 'felder' => array( 'allergie' => 'Nüsse' ) ) ) ) ); [ , $x2 ] = $an( $d1, 'Jan' );
ekg_anm_aendern( $x1, array( 'bezahlt' => 1 ), array( 'notiz' => 'ruft an' ), 'als bezahlt markiert von Petra Team' );
$d2 = $termin( 'Vorbei', '2026-11-20T15:00', array( 'team_mail' => 'team@example.org' ) ); $wpdb->insert( $tab, array( 'status' => 'angemeldet', 'termin' => $d2, 'schluessel' => str_repeat( 'a', 64 ) ) + array_diff_key( (array) $wpdb->get_row( "SELECT * FROM $tab WHERE id = $x1" ), array( 'id' => 1 ) ) ); $x3 = (int) $wpdb->insert_id;
$a = $aus( 'ina@EXAMPLE.org', 1 ); $txt = wp_json_encode( $a, JSON_UNESCAPED_UNICODE );
$ok( $a['done'] && 2 === count( $a['data'] ) && ! array_diff( array( 'group_id', 'group_label', 'item_id', 'data' ), array_keys( $a['data'][0] ) ), 'Auskunft findet beide Anmeldungen, Großschreibung egal', $a );
$ok( str_contains( $txt, 'Kind Test' ) && str_contains( $txt, 'Nüsse' ) && str_contains( $txt, '12,50' ) && str_contains( $txt, 'ruft an' ) && str_contains( $txt, 'ANM-Test Auskunft' ) && ! str_contains( $txt, 'Jan' ), 'Auskunft vollständig, nichts von anderen', $a );
$ok( str_contains( $txt, 'als bezahlt markiert' ) && ! str_contains( $txt, 'Petra' ) && str_contains( $txt, 'Ina &lt;b&gt;Test' ) && ! str_contains( $txt, ekg_anm_lesen( $x1 )->d['token'] ), 'ohne Namen aus dem Team, ohne Abmeldeschlüssel, HTML entschärft', $a );
$ok( ! $aus( 'niemand@example.org', 1 )['data'] && ! $weg( 'niemand@example.org', 1 )['items_removed'] && 'angemeldet' === $st( $x1 ), 'fremde Adresse: nichts gefunden, nichts gelöscht' );
$mails = array(); $r = $weg( 'ina@example.org', 1 );
$ok( $r['done'] && $r['items_removed'] && ! $r['items_retained'] && 'weg' === $st( $x1 ) && 'weg' === $st( $x3 ), 'Löschung entfernt alle Anmeldungen der Adresse', $r );
$ok( 'angemeldet' === $st( $x2 ) && array( 'jan@example.org', 'team@example.org' ) === array_column( $mails, 'to' ) && 1 === count( $r['messages'] ), 'Warteliste rückt nach, Team erfährt es, beim vergangenen Termin keine Mail', array( $mails, $r ) );
$ok( ! str_contains( wp_json_encode( $mails ), 'Ina' ), 'keine Mail nennt die gelöschte Person' );

/* Absender, Mailfehler, Kopie, Vorlage */
update_option( EKG_ANM_ABSENDER, array( 'jugend' => array( 'name' => 'Jugend', 'mail' => 'jugend@example.org' ) ) );
update_post_meta( $t4, EKG_ANM_META, array( 'absender' => 'jugend', 'antwort' => 'team@example.org', 'team_mail' => 'team@example.org' ) + $kk ); [ , $m ] = $an( $t4, 'Mia' );
$mails = array(); ekg_anm_mail( $m, 'bestaetigung' ); $ok( 'jugend@example.org' === $mails[0]['von'] && in_array( 'Reply-To: team@example.org', $mails[0]['headers'], true ), 'Absender und Antwortadresse', $mails[0] );
wp_mail( 'x@example.org', 'danach', 'x' ); $ok( 'jugend@example.org' !== $mails[1]['von'], 'Absender gilt nur für diese Mail' );
$mails = array(); ekg_anm_mail_team( $t4, 'Neue Anmeldung' ); $ok( ! str_contains( $mails[0]['message'], 'Mia' ), 'Mail an das Team ohne Namen' );
$kaputt = true; ekg_anm_mail( $m, 'bestaetigung' ); $kaputt = false; $ok( str_starts_with( end( ekg_anm_lesen( $m )->d['verlauf'] )[1], 'FEHLER' ), 'gescheiterte Mail steht im Verlauf' );
$kop = ekg_kopieren( $t4 ); $kn = ekg_anm_konfig( $kop ); $ok( $kn && ! $kn['aktiv'] && 2 === count( $kn['felder'] ) && ! ekg_anm_vorhanden( $kop ), 'kopierter Termin: Einstellungen ja, Anmeldungen nein, nicht freigeschaltet', $kn );
ekg_anm_vorlage_speichern( 'Kibiwo', $kk ); ekg_anm_vorlage_speichern( 'KIBIWO', $kk ); $ok( 1 === count( array_filter( ekg_anm_vorlagen(), static fn( $v ) => 'kibiwo' === strtolower( $v['name'] ) ) ), 'Vorlage gleichen Namens wird ersetzt' );

/* Rechte */
foreach ( array( 'anm_eins', 'anm_zwei' ) as $u ) { $pers[] = username_exists( $u ) ?: wp_insert_user( array( 'user_login' => $u, 'user_pass' => 'test', 'user_email' => $u . '@example.org', 'role' => 'ekg_freigabe' ) ); }
update_post_meta( $t4, EKG_ANM_META, array( 'personen' => array( $pers[0] ) ) + $kk ); wp_set_current_user( $pers[0] ); $ok( ekg_anm_darf( $t4 ) && ekg_anm_darf_einrichten( $t4 ), 'eingetragene Person hat Zugriff' );
wp_set_current_user( $pers[1] ); $ok( ! ekg_anm_darf( $t4 ) && ! ekg_anm_darf_einrichten( $t4 ) && ekg_anm_darf_einrichten( $kop ), 'andere kommen nicht an die Liste, auch nicht über das Einrichten' ); wp_set_current_user( 0 ); $ok( ! ekg_anm_darf( $t4 ), 'ohne Konto kein Zugriff' ); wp_set_current_user( 1 );

/* CSV */
$csv = $termin( 'CSV', '2026-12-20T15:00' ); ekg_anm_eintragen( $csv, ekg_anm_konfig( $csv ), array( 'name' => '=1+1', 'mail' => 'c@example.org', 'felder' => array(), 'personen' => array( array( 'name' => '=1+1', 'felder' => array() ) ) ) );
$ok( str_contains( ekg_anm_csv( $csv ), "'=1+1" ) && ! str_contains( ekg_anm_csv( $csv ), ';=1+1' ), 'CSV führt keine Formeln aus', ekg_anm_csv( $csv ) );

/* Nachricht in Paketen */
$gr = $termin( 'Paket', '2026-12-20T15:00' ); for ( $i = 1; $i <= 23; $i++ ) { $an( $gr, "P$i" ); }
$mails = array(); ekg_anm_post_vormerken( $gr, '{termin}', 'Hallo {name}', ekg_anm_empfaenger_ids( $gr, 'angemeldet' ) ); $ok( ! ekg_anm_post_vormerken( $gr, 'x', 'y', array( 1 ) ), 'zweite Nachricht wartet' ); ekg_anm_post_weiter( $gr ); $n1 = count( $mails ); ekg_anm_post_weiter( $gr ); ekg_anm_post_weiter( $gr ); ekg_anm_post_weiter( $gr );
$ok( 10 === $n1 && 23 === count( $mails ) && 23 === count( array_unique( array_column( $mails, 'to' ) ) ) && 23 === get_post_meta( $gr, EKG_ANM_POST, true )['gesendet'], 'Pakete zu zehn, jede Person genau einmal', array( $n1, count( $mails ) ) );

/* Erinnerung, Löschen */
$er = $termin( 'Erinnern', '2026-12-20T15:00', array( 'plaetze' => 1, 'erinnern_tage' => 3 ) ); [ , $e1 ] = $an( $er, 'Eins' ); [ , $e2 ] = $an( $er, 'Zwei' ); $wpdb->query( "UPDATE $tab SET eingang = '2026-11-01 10:00:00' WHERE termin = $er" );
$mails = array(); $jetzt = '2026-12-16 23:00:00'; ekg_anm_erinnern(); $ok( ! $mails, 'vier Tage vorher noch nichts', count( $mails ) ); $jetzt = '2026-12-17 06:00:00'; ekg_anm_erinnern(); ekg_anm_erinnern(); $ok( 1 === count( $mails ) && 'eins@example.org' === $mails[0]['to'], 'drei Tage vorher genau einmal, nur an Angemeldete', $mails );
$jetzt = '2026-12-21 06:00:00'; ekg_anm_aufraeumen(); $ok( 'weg' === $st( $e2 ) && 'angemeldet' === $st( $e1 ), 'Warteliste wird mit dem Ende gelöscht' ); $jetzt = '2027-01-17 12:00:00'; ekg_anm_aufraeumen(); $ok( 'angemeldet' === $st( $e1 ), 'vier Wochen noch da' ); $jetzt = '2027-01-19 00:00:00'; ekg_anm_aufraeumen(); $s = get_post_meta( $er, '_ekg_anm_statistik', true ); $ok( 'weg' === $st( $e1 ) && 1 === $s['personen'] && 1 === $s['warteliste'], 'danach gelöscht, nur Zahlen bleiben', $s );
$jetzt = '2026-12-01 10:00:00'; $se = $termin( 'Reihe', '2026-01-05T10:00', array(), array( 'ekg_serie' => 'FREQ=WEEKLY;BYDAY=MO' ) ); $ok( 'offen' === ekg_anm_lage( $se, ekg_anm_konfig( $se ) ) && '' === ekg_anm_zeitraum( $se )['ende'], 'Reihe ohne Ende bleibt offen', ekg_anm_zeitraum( $se ) );
[ , $lo ] = $an( $csv, 'Weg' ); wp_delete_post( $csv, true ); $ok( 'weg' === $st( $lo ), 'mit dem Termin verschwinden seine Anmeldungen' );
foreach ( get_posts( array( 'post_type' => 'veranstaltung', 'numberposts' => -1, 'post_status' => 'any', 's' => 'ANM-Test' ) ) as $p ) { wp_delete_post( $p->ID, true ); }
echo $f ? "$f FEHLER\n" : "alles in Ordnung\n"; exit( $f ? 1 : 0 );
