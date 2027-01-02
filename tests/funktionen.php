<?php
/** Funktionstests im Test-WordPress mit Beispieldaten aus demo.php: wp eval-file tests/funktionen.php */
$n = $f = 0;
$ok = static function ( bool $gut, string $was, $ist = null ) use ( &$n, &$f ): void {
	++$n; if ( ! $gut ) { ++$f; echo 'FEHLER ', $was, null === $ist ? '' : ' | ist: ' . wp_json_encode( $ist, JSON_UNESCAPED_UNICODE ), "\n"; }
};
$mails = array();
add_action( 'phpmailer_init', static function ( $m ) use ( &$mails ) { $mails[] = array( 'an' => array_column( $m->getToAddresses(), 0 ), 'cc' => array_column( $m->getCcAddresses(), 0 ), 'antwort' => array_column( $m->getReplyToAddresses(), 0 ), 'betreff' => $m->Subject, 'html' => $m->Body, 'text' => $m->AltBody, 'bilder' => count( $m->getAttachments() ) ); $m->Mailer = 'test'; }, 99 );
// Kein echter Versand: Mailprogramm durch /bin/true ersetzen.
add_action( 'phpmailer_init', static function ( $m ) { $m->isSendmail(); $m->Sendmail = '/bin/true'; }, 100 );
add_filter( 'wp_mail_from', static fn() => 'website@example.org', 99 );

/* Serien */
$tage = static fn( string $b, string $r, string $bis, string $aus = '', string $zu = '', string $e = '' ) => array_map( static fn( $t ) => substr( $t['beginn'], 5, 5 ), ekg_serie_berechnen( $b, $e, $r, $aus, $zu, $bis ) );
$x = $tage( '2027-01-04T18:30', 'FREQ=WEEKLY;BYDAY=MO,WE', '2027-01-20', '2027-01-06', '2027-01-08' );
$ok( $x === array( '01-04', '01-08', '01-11', '01-13', '01-18', '01-20' ), 'wöchentlich mit Ausfall und Zusatz', $x );
$x = $tage( '2027-01-07T10:00', 'FREQ=WEEKLY;INTERVAL=2', '2027-02-10' );
$ok( $x === array( '01-07', '01-21', '02-04' ), 'alle zwei Wochen', $x );
$x = $tage( '2027-01-31T10:00', 'FREQ=MONTHLY', '2027-06-30' );
$ok( $x === array( '01-31', '03-31', '05-31' ), 'monatlich am 31., kurze Monate entfallen', $x );
$x = $tage( '2027-01-08T19:00', 'FREQ=MONTHLY;BYDAY=2FR', '2027-04-30' );
$ok( $x === array( '01-08', '02-12', '03-12', '04-09' ), 'jeden 2. Freitag', $x );
$x = $tage( '2027-01-31T19:00', 'FREQ=MONTHLY;BYDAY=-1SU', '2027-04-30' );
$ok( $x === array( '01-31', '02-28', '03-28', '04-25' ), 'letzter Sonntag', $x );
$x = $tage( '2027-01-04T18:30', 'FREQ=WEEKLY;COUNT=3', '2028-01-01' );
$ok( 3 === count( $x ), 'Anzahl 3', $x );
$x = $tage( '2027-01-04T18:30', 'FREQ=WEEKLY;UNTIL=20270118', '2028-01-01' );
$ok( $x === array( '01-04', '01-11', '01-18' ), 'bis Enddatum', $x );
$x = ekg_serie_berechnen( '2027-03-22T18:30', '2027-03-22T19:30', 'FREQ=WEEKLY', '', '', '2027-04-06' );
$ok( '2027-03-29T18:30' === $x[1]['beginn'] && '2027-03-29T19:30' === $x[1]['ende'], 'Sommerzeit ändert die Uhrzeit nicht', $x );

/* Bibelstellen */
foreach ( array( 'Lk 2, 1-20 Schlüssel' => 'Lukas 2,1-20', '1. Joh 1,1-4' => '1. Johannes 1,1-4', 'Joh 3, 16' => 'Johannes 3,16', 'Psalm 23' => 'Psalm 23', '1Kor 13,1–13' => '1. Korinther 13,1-13', 'Treffen um 10:30, Saal 2' => '', 'Mt 5,3a.7' => 'Matthäus 5,3a.7' ) as $t => $soll ) { $ok( $soll === ekg_ct_bibelstelle( $t ), "Bibelstelle $t", ekg_ct_bibelstelle( $t ) ); }
$ok( ! ekg_ct_notiz_lesen( 'Kein Abendmahl' )['ekg_abendmahl'], 'kein Abendmahl' );

$dn = array( 1 => 'Predigt', 40 => 'Kirchencafé 1', 41 => 'Kirchencafé 2', 42 => 'Kinderkirche', 43 => 'Kinderkirche 1' );
$an = static fn( array $dienste, string $notiz = '', string $titel = 'Gottesdienst' ) => array_values( ekg_ct_angebote( array( 'note' => $notiz, 'eventServices' => $dienste ), $titel, array( 'kinderkirche' => ekg_ct_ausloeser( 'kinderkirche', $dn ), 'kirchencafe' => ekg_ct_ausloeser( 'kirchencafe', $dn ) ) ) );   // Kinderkirche, Kirchencafé, Ankommen
$di = static fn( int $sid, ?string $name, ?int $person = null ) => array( 'serviceId' => $sid, 'name' => $name, 'personId' => $person );
$x = array( $an( array( $di( 40, 'Eva Beispiel', 7 ), $di( 41, null ), $di( 43, 'Max Muster', 8 ) ) ), $an( array( $di( 40, null ), $di( 42, 'KEINE Weihnachtsferien' ) ) ), $an( array( $di( 1, 'Max Muster' ) ) ), $an( array( $di( 40, 'KEIN Café' ), $di( 41, null ) ) ) );
$ok( $x === array( array( true, true, true ), array( false, true, true ), array( false, false, false ), array( false, false, false ) ), 'Kinderkirche, Kirchencafé und Ankommen aus dem Dienstplan', $x );
$x = array( $an( array(), '', 'Gottesdienst mit Kinderkirche' ), $an( array(), '', 'Krippenspiel der Kinderkirche' ), $an( array( $di( 40, null ), $di( 42, null ) ), "Keine Kinderkirche\nohne Ankommen" ), $an( array(), 'Ankommen 9:45' ) );
$ok( $x === array( array( true, false, false ), array( false, false, false ), array( false, true, false ), array( false, false, true ) ), 'Titel und Notiz ergänzen den Dienstplan, „keine“ gilt zuerst', $x );
$opt = get_option( 'ekg_churchtools' ); update_option( 'ekg_churchtools', array( 'dienste_kinderkirche' => '1', 'dienste_kirchencafe' => '' ) + $opt );
$x = $an( array( $di( 1, null ), $di( 40, null ), $di( 42, null ) ) ); $y = $an( array( $di( 42, null ) ) ); update_option( 'ekg_churchtools', $opt );
$ok( array( true, false, false ) === $x && array( false, false, false ) === $y, 'eigene Auswahl der auslösenden Dienste gilt statt der Namen', array( $x, $y ) );
$ok( null === ekg_ct_ausloeser( 'kinderkirche', null ) && array() === ekg_ct_angebote( array(), '', array( 'kinderkirche' => null, 'kirchencafe' => null ) ), 'unbekannte Dienste ändern nichts' );
foreach ( array( 'TAUFEN' => 1, 'TAUFEN: 2' => 1, 'TAUFEN2' => 1, "Joh 3,16\nTaufen möglich" => 1, 'evtl. Taufe(n)' => 1, 'Keine Taufen' => 0, 'KEINE  TAUFE' => 0, 'Taufe entfällt' => 0, 'Taufe nicht möglich' => 0, 'Täufer' => 0, 'Taufbecken putzen' => 0 ) as $t => $soll ) { $ok( (bool) $soll === ekg_ct_notiz_lesen( $t )['ekg_taufe'], "Taufe erkannt: $t" ); }
foreach ( array( 'ABENDMAHL' => 1, 'mit Heiligem Abendmahl' => 1, 'Abendmahlsgottesdienst' => 1, 'kein  Abendmahl' => 0, 'KEIN heiliges Abendmahl' => 0, 'Ohne Abendmahl' => 0, 'Abendmahl entfällt' => 0, 'Abendmahl: nein' => 0, 'keine Taufe, aber Abendmahl' => 1 ) as $t => $soll ) { $ok( (bool) $soll === ekg_ct_notiz_lesen( $t )['ekg_abendmahl'], "Abendmahl erkannt: $t" ); }
$mn = array( 1 => 'Predigt', 30 => 'Orgel', 31 => 'Organist/in', 32 => 'Musikalische Leitung', 33 => 'Musiker 1', 34 => 'Musiker 2', 36 => 'Technik' );
$ok( array( array( 30, 31 ), array( 32, 33, 34 ) ) === array_map( static fn( $a ) => ekg_ct_ausloeser( $a, $mn ), array( 'orgel', 'musikteam' ) ), 'Orgel und Musikteam am Namen erkannt' );
$mu = static fn( array $dienste, string $notiz = '' ) => array_values( ekg_ct_angebote( array( 'note' => $notiz, 'eventServices' => $dienste ), 'Gottesdienst', array( 'orgel' => array( 30 ), 'musikteam' => array( 32, 33, 34 ) ) ) );
$x = array( $mu( array( $di( 30, 'Olaf Orgel' ), $di( 33, null ) ) ), $mu( array( $di( 30, 'KEINE Orgel' ), $di( 33, 'KEIN' ), $di( 34, null, 5 ) ) ), $mu( array( $di( 30, '?' ), $di( 32, 'Mia Musik' ) ) ), $mu( array( $di( 30, 'Olaf Orgel' ) ), 'ohne Orgel' ), $mu( array() ) );
$ok( $x === array( array( true, false ), array( false, true ), array( false, true ), array( false, false ), array( false, false ) ), 'Orgel und Musikteam nur mit eingetragener Person', $x );
$wn = array( 30 => 'Orgel', 33 => 'Musiker', 50 => 'Kirchenchor', 51 => 'Posaunenchor', 52 => 'Violine 1', 53 => 'Violine 2', 54 => 'Chorleitung' ); $ok( array( 50, 51, 52, 53 ) === ekg_ct_ausloeser( 'musik', $wn ), 'Chöre und Instrumente am Namen erkannt', ekg_ct_ausloeser( 'musik', $wn ) );
$wm = static fn( array $dienste, string $notiz = '' ) => ekg_ct_angebote( array( 'note' => $notiz, 'eventServices' => $dienste ), 'Gottesdienst', array( 'musik' => array( 50, 51, 52, 53, 99 ), 'namen' => $wn ) )['ekg_musik'];
$x = array( $wm( array( $di( 50, 'Kurt Chorleiter' ), $di( 52, 'Vera' ), $di( 53, 'Viola' ), $di( 99, 'X' ) ) ), $wm( array( $di( 50, 'KEIN Chor' ), $di( 51, null ) ) ), $wm( array( $di( 50, 'Kurt' ), $di( 51, 'Paul' ) ), 'ohne Kirchenchor' ) );
$ok( array( 'Kirchenchor, Violine', '', 'Posaunenchor' ) === $x, 'weitere Musik mit dem Namen des Dienstes, nicht der Person', $x );

/* Gottesdienst-Texte */
$texte_vorher = get_option( 'ekg_gottesdiensttexte' ); $ok( ! empty( $texte_vorher['taufe_titel'] ) && str_contains( $texte_vorher['ankommen_titel'], '{ankommen}' ), 'Startwerte der Gottesdienst-Texte übernommen', $texte_vorher );
$gd = static function ( string $beginn, array $meta = array(), string $text = '' ): int {
	$id = wp_insert_post( array( 'post_type' => 'veranstaltung', 'post_status' => 'publish', 'post_title' => 'Gottesdienst', 'post_content' => $text ) ); wp_set_object_terms( $id, 'gottesdienst', 'terminart' );
	foreach ( array( 'ekg_beginn' => $beginn ) + $meta as $k => $w ) { update_post_meta( $id, $k, $w ); } return $id;
};
$seite = static function ( int $id ): string { $GLOBALS['wp_query'] = $GLOBALS['wp_the_query'] = new WP_Query( array( 'p' => $id, 'post_type' => 'veranstaltung' ) ); the_post(); $h = apply_filters( 'the_content', get_the_content() ); wp_reset_query(); return html_entity_decode( $h, ENT_QUOTES, 'UTF-8' ); };
$so = (int) wp_date( 'Y' ) + 1; $so = date_create_immutable( $so . '-06-01', wp_timezone() )->modify( 'next sunday' ); $so_text = $so->format( 'Y-m-d' ) . 'T10:00'; $mo_text = $so->modify( '+1 day' )->format( 'Y-m-d' ) . 'T19:00';
$g = array(
	$gd( $so_text, array( 'ekg_taufe' => true, 'ekg_kinderkirche' => true, 'ekg_kirchencafe' => true, 'ekg_ankommen' => true ) ), $gd( $mo_text ), $gd( $so_text ), $gd( $mo_text, array( 'ekg_ankommen' => true ) ),
	$gd( $so_text, array( 'ekg_taufe' => true, 'ekg_ankommen' => true ), 'Im Gottesdienst werden sieben Jugendliche getauft.' ), $gd( '2020-06-07T10:00', array( 'ekg_taufe' => true ) ), $gd( $so_text, array( 'ekg_taufe' => true, 'ekg_abgesagt' => true ) ),
	$gd( $so_text, array( 'ekg_abendmahl' => true, 'ekg_prediger' => 'Max Muster', 'ekg_orgel' => true, 'ekg_musikteam' => true, 'ekg_musik' => 'Kirchenchor, Violine' ) ), $gd( $so_text, array( 'ekg_abendmahl' => true, 'ekg_prediger' => 'Max Muster', 'ekg_musikteam' => true ), 'Wir feiern Abendmahl im Kreis.' ),
	$gd( $so_text, array( 'ekg_prediger' => 'Erika Beispiel', 'ekg_prediger_zeigen' => '', 'ekg_orgel' => true, 'ekg_orgel_name' => 'Olga Orgelspiel' ) ), $gd( $so_text, array( 'ekg_orgel_name' => 'Olga Orgelspiel' ) ),
);
$h = $seite( $g[0] ); $ok( str_contains( $h, 'Ankommen ab 9.45 Uhr' ) && str_contains( $h, 'Kinderkirche' ) && str_contains( $h, 'Kirchencafé' ) && str_contains( $h, 'Möglichkeit zur Taufe' ) && str_contains( $h, 'mailto:buero@example.org' ) && ! str_contains( $h, '{' ), 'alle vier Texte mit Uhrzeit und Kontakt', $h );
$a = ekg_gottesdienst_angaben( $g[0] ); $ok( 'ab 9.45 Uhr' === $a['Ankommen'] && 'möglich' === $a['Taufe'] && ! isset( $a['Wir feiern'] ), 'Kasten: Ankommen und „Taufe: möglich“', $a );
$ok( '' === trim( $seite( $g[1] ) ) && ! str_contains( $seite( $g[2] ), 'Ankommen' ) && str_contains( $seite( $g[3] ), 'Ankommen ab 18.45 Uhr' ), 'Ankommen nur wo eingeschaltet, Uhrzeit aus dem Beginn' );
$h = $seite( $g[4] ); $a = ekg_gottesdienst_angaben( $g[4] ); $ok( ! str_contains( $h, 'Möglichkeit' ) && str_contains( $h, 'Ankommen' ) && 'Taufe' === ( $a['Wir feiern'] ?? '' ), 'eigener Text zur Taufe hat Vorrang', array( $h, $a ) );
$ok( ! str_contains( $seite( $g[5] ), 'kasten' ) && ! str_contains( $seite( $g[6] ), 'kasten' ), 'nicht bei vergangenen und abgesagten Gottesdiensten' );
$ok( str_contains( $seite( $g[7] ), $texte_vorher['abendmahl_titel'] ) && ! str_contains( $seite( $g[8] ), 'gottesdienst-texte' ), 'Text zum Abendmahl, eigener Text hat Vorrang' );
$a = array_map( 'ekg_gottesdienst_angaben', array_slice( $g, 7 ) ); $ok( 'Max Muster' === $a[0]['Predigt'] && 'mit Orgel, Musikteam, Kirchenchor und Violine' === $a[0]['Musik'] && 'mit Musikteam' === $a[1]['Musik'] && ! isset( $a[2]['Predigt'] ) && 'mit Orgel' === $a[2]['Musik'] && ! isset( $a[3]['Musik'] ), 'Namen bei Predigt und Orgel abschaltbar, ohne Orgel kein Name', $a );
$ok( str_contains( ekg_termin_kurztext( ekg_termin_einzeln( $g[7] ) ), 'Predigt: Max Muster, mit Orgel, Musikteam, Kirchenchor und Violine' ), 'dieselben Angaben in den Listen' );
update_option( 'ekg_gottesdiensttexte', array() ); $ok( '' === trim( $seite( $g[0] ) ) && 'Taufe' === ekg_gottesdienst_angaben( $g[0] )['Wir feiern'], 'ohne Texte bleibt alles wie bisher' ); update_option( 'ekg_gottesdiensttexte', $texte_vorher );
foreach ( $g as $id ) { wp_delete_post( $id, true ); }

/* ChurchTools-Abgleich gegen den nachgebauten Server */
$zustand = static fn( string $z ) => file_put_contents( '/tmp/ekg-mock-zustand', $z );
$ct = static function ( int $id ) { $p = get_posts( array( 'post_type' => 'veranstaltung', 'post_status' => 'any', 'meta_key' => 'ekg_ct_id', 'meta_value' => (string) $id ) ); return $p[0] ?? null; };
$zustand( '' ); wp_set_current_user( 1 );
$e = ekg_ct_abgleichen();
$ok( 5 === $e['gesamt'] && 0 === $e['neu'] && null === $ct( 900 ), 'zweiter Lauf legt nichts doppelt an, interne Sitzung bleibt draußen', $e );
$p = $ct( 102 );
$ok( '2026-12-27T10:00' === get_post_meta( $p->ID, 'ekg_beginn', true ) && get_post_meta( $p->ID, 'ekg_abendmahl', true ), 'Ortszeit und Abendmahl', get_post_meta( $p->ID ) );
$ok( '2027-07-04T10:00' === get_post_meta( $ct( 104 )->ID, 'ekg_beginn', true ), 'Sommerzeit' );
$ok( '' === get_post_meta( $ct( 103 )->ID, 'ekg_prediger', true ), 'nicht zugesagter Prediger bleibt weg' );
global $wpdb;
$ok( ! $wpdb->get_var( "SELECT COUNT(*) FROM $wpdb->postmeta WHERE meta_value LIKE '%Schlüssel bei%' OR meta_value LIKE '%Olaf Orgel%'" ), 'Notiz und Organist werden nirgends gespeichert' );
update_post_meta( $p->ID, 'ekg_prediger', 'Von Hand geändert' );
update_post_meta( $p->ID, 'ekg_beginn', '2030-01-01T10:00' ); wp_update_post( array( 'ID' => $p->ID, 'post_title' => 'Anders' ) );
$ok( '2026-12-27T10:00' === get_post_meta( $p->ID, 'ekg_beginn', true ) && 'Gottesdienst' === get_post( $p->ID )->post_title, 'Titel und Zeit gesperrt' );
$m = static fn( string $k ) => get_post_meta( $ct( 104 )->ID, $k, true ); $ok( $m( 'ekg_kirchencafe' ) && $m( 'ekg_ankommen' ) && ! $m( 'ekg_kinderkirche' ) && ! $wpdb->get_var( "SELECT COUNT(*) FROM $wpdb->postmeta WHERE meta_value LIKE '%Carla Kaffee%' OR meta_value LIKE '%Mia Musikus%' OR meta_value LIKE '%Kurt Chorleiter%'" ) && 'Kirchenchor' === $m( 'ekg_musik' ) && 'Olga Orgelspiel' === $m( 'ekg_orgel_name' ) && 'mit Orgel (Olga Orgelspiel), Musikteam und Kirchenchor' === ekg_gottesdienst_musik( $ct( 104 )->ID ) && $m( 'ekg_orgel' ) && $m( 'ekg_musikteam' ), 'Dienstplan übernommen, Namen nur von Predigt und Orgel' );
$zustand( 'geaendert' ); $mails = array(); $e = ekg_ct_abgleichen();
$ok( 'Gottesdienst mit Chor' === get_post( $p->ID )->post_title && '2026-12-27T11:00' === get_post_meta( $p->ID, 'ekg_beginn', true ), 'Änderung übernommen', $e );
$ok( 'Von Hand geändert' === get_post_meta( $p->ID, 'ekg_prediger', true ) && 'Johannes 3,16' === get_post_meta( $p->ID, 'ekg_bibelstelle', true ), 'Handänderung bleibt, anderes Feld wird erneuert' );
$ok( 'draft' === $ct( 105 )->post_status && 1 === count( $mails ), 'entfallener Gottesdienst wird Entwurf, Mail geht hinaus', array( $ct( 105 )->post_status, count( $mails ) ) );
$zustand( 'leer' ); $e = ekg_ct_abgleichen();
$ok( 0 === $e['entfernt'] && $e['hinweis'], 'leere Antwort entfernt nichts', $e );
$zustand( 'aus' ); $ok( is_wp_error( ekg_ct_abgleichen() ) && 'publish' === get_post_status( $p->ID ), 'Ausfall von ChurchTools ändert nichts' );
$zustand( 'rechte' ); $r = wp_list_pluck( ekg_ct_pruefen(), 1 ); $ok( str_contains( implode( $r ), 'create bookings' ), 'Schreibrechte werden gemeldet', $r );
$zustand( '' ); $r = wp_list_pluck( ekg_ct_pruefen(), 1 ); $ok( str_contains( implode( $r ), 'keine Schreibrechte' ), 'nur Lesen erkannt', $r );
delete_post_meta( $p->ID, 'ekg_prediger' ); ekg_ct_im_abgleich( true ); update_post_meta( $p->ID, 'ekg_prediger', 'Neue Predigerin' ); ekg_ct_im_abgleich( false ); ekg_ct_abgleichen();
$ok( 'publish' === $ct( 105 )->post_status && 'Max Muster' === get_post_meta( $p->ID, 'ekg_prediger', true ), 'wieder eingetragener Gottesdienst kommt zurück', array( $ct( 105 )->post_status, get_post_meta( $p->ID, 'ekg_prediger', true ) ) );
$ok( ! file_exists( '/tmp/ekg-mock-schreibversuch' ), 'nur lesende Anfragen an ChurchTools' );
$opt = get_option( 'ekg_churchtools' ); $ok( ! str_contains( wp_json_encode( $opt ), 'testtoken' ), 'Token liegt verschlüsselt' );

/* Räume und Geräte: Nur Ressourcen der Art „Raum“ kommen in die Raumliste */
$raumname = static fn( string $n ) => get_terms( array( 'taxonomy' => 'raum', 'name' => $n, 'hide_empty' => false ) )[0] ?? null;
$zustand( 'ohne-arten' ); $e = ekg_ct_raeume_abgleichen(); $beamer = $raumname( 'Beamer ausleihen' );
$ok( $beamer && 0 === $e['geraete'], 'Ohne Liste der Arten gelten alle Ressourcen als Räume', $e );
$zustand( '' ); $traeger = wp_insert_post( array( 'post_type' => 'veranstaltung', 'post_status' => 'draft', 'post_title' => 'Beamer-Test' ) ); wp_set_object_terms( $traeger, $beamer->term_id, 'raum' );
$e = ekg_ct_raeume_abgleichen(); $ok( 1 === $e['geraete'] && 0 === $e['entfernt'] && $raumname( 'Beamer ausleihen' ), 'Gerät an einem Termin bleibt', $e );
wp_delete_post( $traeger, true ); $e = ekg_ct_raeume_abgleichen();
$ok( 1 === $e['entfernt'] && ! $raumname( 'Beamer ausleihen' ) && $raumname( 'Clubraum' ) && $raumname( 'Beamer-Raum' ), 'Unbenutztes Gerät verschwindet, Räume bleiben', $e );
$opt = get_option( 'ekg_churchtools' ); update_option( 'ekg_churchtools', array( 'raumarten' => '1,2' ) + $opt ); $e = ekg_ct_raeume_abgleichen();
$ok( 0 === $e['geraete'] && $raumname( 'Beamer ausleihen' ), 'Eigene Auswahl der Arten gilt', $e );
update_option( 'ekg_churchtools', $opt ); ekg_ct_raeume_abgleichen(); ekg_ct_pruefen(); $ok( array( 1 => 'Raum', 2 => 'Gerät' ) === ekg_ct_auswahl()['raumarten'], 'Prüfen lädt die Arten für die Auswahl' );

/* Raumprüfung */
$saal = get_terms( array( 'taxonomy' => 'raum', 'name' => 'Gemeindesaal', 'hide_empty' => false ) )[0]->term_id; $kirche = get_term_by( 'slug', 'christuskirche', 'raum' )->term_id;
$raum = static function ( array $w ) { $r = new WP_REST_Request( 'POST', '/ekg/v1/raumpruefung' ); $r->set_body_params( $w ); return rest_do_request( $r )->get_data(); };
$a = $raum( array( 'raeume' => array( $saal ), 'beginn' => '2027-01-20T20:00', 'ende' => '2027-01-20T21:00' ) );
$ok( 'warning' === $a['quellen'][0]['status'] && 1 === count( $a['quellen'][0]['konflikte'] ) && ! str_contains( wp_json_encode( $a ), 'GEHEIM' ), 'belegter Saal, ohne Titel', $a );
$a = $raum( array( 'raeume' => array( $saal ), 'beginn' => '2027-01-27T19:00', 'ende' => '2027-01-27T21:00' ) );
$ok( 'success' === $a['quellen'][0]['status'] && str_ends_with( $a['quellen'][0]['link'], '/?q=churchresource' ), 'abgelehnte Buchung zählt nicht, freier Saal mit Link', $a );
$a = $raum( array( 'raeume' => array( $kirche ), 'beginn' => '2027-01-06T19:30', 'ende' => '2027-01-06T20:00' ) );
$ok( 1 <= count( $a['konflikte'] ), 'Konflikt mit Termin der Website', $a );
wp_set_current_user( 0 ); $ok( 401 === ( $raum( array() )['data']['status'] ?? 0 ), 'Raumprüfung nur angemeldet' ); wp_set_current_user( 1 );

/* Mails */
$mails = array(); wp_mail( 'x@example.org', 'Test', "Hallo\n\nhttps://example.org/a?b=1&c=2" );
$m = $mails[0]; $ok( str_contains( $m['html'], 'ekg-rahmen' ) && 1 === $m['bilder'] && str_contains( $m['text'], 'Hallo' ) && ! str_contains( $m['text'], '<' ), 'Mailrahmen mit Logo und Textfassung', $m['text'] );
file_put_contents( '/tmp/mail.html', str_replace( 'cid:ekg-logo', 'data:image/png;base64,' . base64_encode( file_get_contents( ekg_mail_logo() ) ), $m['html'] ) );
$mails = array(); ekg_kontakt_senden( 'gemeindebuero', array( 'name' => "Eva\r\nBcc: boese@example.org", 'mail' => 'eva@example.org', 'betreff' => '<b>x</b>', 'nachricht' => '<script>alert(1)</script>' ) );
$m = $mails[0]; $ok( array( 'buero@example.org' ) === $m['an'] && array( 'pfarrer@example.org' ) === $m['cc'] && array( 'eva@example.org' ) === $m['antwort'] && ! str_contains( $m['html'], '<script>' ), 'Gemeindebüro mit Kopie an den Pfarrer', $m );
$mails = array(); ekg_kontakt_senden( 'pfarrer', array( 'name' => 'Eva', 'mail' => 'eva@example.org', 'betreff' => '', 'nachricht' => 'Hallo' ) );
$ok( 1 === count( $mails ) && array( 'pfarrer@example.org' ) === $mails[0]['an'] && ! $mails[0]['cc'], 'Auswahl Pfarrer: nur an den Pfarrer, keine Kopie', $mails );
$ok( str_ends_with( ekg_kontakt_url( 'pfarrer' ), '/kontakt/?an=pfarrer#formular-gemeinde' ) && str_ends_with( ekg_kontakt_url( 'hirtenweg' ), '/kita-hirtenweg/kontakt/#formular-hirtenweg' ), 'Links öffnen das passende Formular mit Vorauswahl', ekg_kontakt_url( 'pfarrer' ) );
$abschicken = static function ( string $formular, $an ): ?array {
	$_SERVER['REQUEST_METHOD'] = 'POST'; $_SERVER['REMOTE_ADDR'] = '192.0.2.' . wp_rand( 1, 250 );
	$_POST = array( 'ekg_kontakt' => $formular, 'ekg_an' => $an, 'ekg_name' => 'Eva', 'ekg_mail' => 'eva@example.org', 'ekg_nachricht' => 'Hallo zusammen', 'ekg_einwilligung' => '1', 'ekg_siegel' => ekg_kontakt_siegel( time() - 60, $formular ) );
	$ziel  = null; unset( $GLOBALS['ekg_kontakt_stand'] );
	$abfang = static function ( $kurz, array $m ) use ( &$ziel ) { $ziel = array( $m['to'], implode( ' ', preg_grep( '/^Cc:/', (array) $m['headers'] ) ) ); return false; };
	add_filter( 'pre_wp_mail', $abfang, 1, 2 ); ekg_kontakt_annehmen(); remove_filter( 'pre_wp_mail', $abfang, 1 );
	$_POST = array(); $_SERVER['REQUEST_METHOD'] = 'GET';
	return $ziel;
};
$ok( array( array( 'pfarrer@example.org' ), '' ) === $abschicken( 'gemeinde', 'pfarrer' ) && array( array( 'buero@example.org' ), 'Cc: pfarrer@example.org' ) === $abschicken( 'gemeinde', 'gemeindebuero' ), 'abgeschicktes Formular geht an die gewählte Stelle' );
$admins = get_users( array( 'role' => 'administrator', 'fields' => 'user_email' ) ); $zweiter = wp_insert_user( array( 'user_login' => 'admin-zwei', 'user_pass' => wp_generate_password(), 'user_email' => 'admin-zwei@example.org', 'role' => 'administrator' ) );
$keiner = wp_insert_user( array( 'user_login' => 'kein-admin', 'user_pass' => wp_generate_password(), 'user_email' => 'kein-admin@example.org', 'role' => 'ekg_redaktion' ) );
$an_admins = $abschicken( 'gemeinde', 'homepage' ); sort( $an_admins[0] ); $soll = array( ...$admins, 'admin-zwei@example.org' ); sort( $soll );
$ok( array( $soll, '' ) === $an_admins, 'Rückmeldung zur Website geht an alle Administratoren und sonst niemanden', $an_admins );
$vorher = get_option( 'ekg_kontakt' ); update_option( 'ekg_kontakt', array( 'homepage' => array( 'mail' => 'website@example.org' ) ) + $vorher );
$ok( array( array( 'website@example.org' ), '' ) === $abschicken( 'gemeinde', 'homepage' ), 'eingetragene Adresse ersetzt die Administratoren' );
update_option( 'ekg_kontakt', $vorher ); wp_delete_user( $zweiter ); wp_delete_user( $keiner );
$ok( null === $abschicken( 'gemeinde', '' ) && null === $abschicken( 'gemeinde', 'hirtenweg' ) && null === $abschicken( 'gemeinde', array( 'pfarrer' ) ) && isset( $GLOBALS['ekg_kontakt_stand']['fehler']['an'] ), 'ohne gültige Auswahl kein Versand' );
unset( $GLOBALS['ekg_kontakt_stand'] );
$mails = array(); ekg_kontakt_senden( 'hirtenweg', array( 'name' => 'Eva', 'mail' => 'eva@example.org', 'betreff' => '', 'nachricht' => 'Hallo' ) );
$ok( array( 'hirtenweg@example.org' ) === $mails[0]['an'] && ! $mails[0]['cc'], 'Kita-Formular nur an die Leitung' );
$ok( ! ekg_kontakt_senden( 'horber-wald', array( 'name' => 'Eva', 'mail' => 'eva@example.org', 'betreff' => '', 'nachricht' => 'Hallo' ) ), 'ohne Empfängeradresse kein Versand' );

/* Terminarten */
wp_insert_term( 'Aktion', 'terminart', array( 'slug' => 'aktion' ) ); $id = wp_insert_post( array( 'post_type' => 'veranstaltung', 'post_status' => 'draft', 'post_title' => 'Arttest' ) ); wp_set_object_terms( $id, 'aktion', 'terminart' );
$g = get_term_by( 'slug', 'gruppe', 'terminart' ); wp_update_term( $g->term_id, 'terminart', array( 'name' => 'Gruppe' ) ); $k = get_term_by( 'slug', 'konzert', 'terminart' ); wp_update_term( $k->term_id, 'terminart', array( 'name' => 'Eigener Name' ) );
ekg_terminarten_umstellen(); clean_term_cache( array( $g->term_id, $k->term_id ), 'terminart' );
$ok( ! term_exists( 'aktion', 'terminart' ) && array( 'veranstaltung', 'Feste & Veranstaltungen' ) === ekg_terminart( $id ), 'Aktion geht in Feste & Veranstaltungen auf', ekg_terminart( $id ) );
$ok( 'Gruppen &amp; Treffpunkte' === get_term( $g->term_id )->name && 'Eigener Name' === get_term( $k->term_id )->name, 'alte Namen werden umgestellt, eigene bleiben', get_term( $k->term_id )->name );
wp_update_term( $k->term_id, 'terminart', array( 'name' => 'Musik & Konzerte' ) ); wp_set_object_terms( $id, array( 'veranstaltung', 'konzert' ), 'terminart' );
$ok( 'konzert' === ekg_terminart( $id )[0], 'bei mehreren Arten entscheidet die feste Reihenfolge' ); wp_delete_post( $id, true );

/* Öffnungszeiten und Jahreslosung */
$a = ekg_ausnahmen_pruefen( array( array( 'von' => '2027-08-02', 'bis' => '2027-08-20' ), array( 'von' => '2027-05-07', 'art' => 'anders', 'zeiten' => '9 bis 10 Uhr', 'ab' => '2027-05-01' ) ) );
$ok( 0 === count( ekg_ausnahmen_sichtbar( $a, '2027-04-30' ) ) && 1 === count( ekg_ausnahmen_sichtbar( $a, '2027-05-07' ) ) && 0 === count( ekg_ausnahmen_sichtbar( $a, '2027-05-08' ) ) && 1 === count( ekg_ausnahmen_sichtbar( $a, '2027-07-19' ) ), 'Ausnahmen erscheinen und verschwinden rechtzeitig' );
$ok( 2026 === (int) get_post_meta( ekg_jahreslosung_aktuell()->ID, 'ekg_jahr', true ) || (int) wp_date( 'Y' ) > 2026, 'Jahreslosung des laufenden Jahres' );

/* Rollen und Freigabe */
$nutzer = array();
foreach ( array( 'red_kg' => array( 'ekg_redaktion', array( 'kirchengemeinde' ) ), 'red_kita' => array( 'ekg_redaktion', array( 'hirtenweg' ) ), 'frei_kg' => array( 'ekg_freigabe', array( 'kirchengemeinde' ) ), 'frei_kita' => array( 'ekg_freigabe', array( 'hirtenweg' ) ) ) as $name => [ $rolle, $ber ] ) {
	$id = username_exists( $name ) ?: wp_insert_user( array( 'user_login' => $name, 'user_pass' => 'test-' . $name, 'user_email' => $name . '@example.org', 'role' => $rolle ) );
	get_userdata( $id )->set_role( $rolle ); update_user_meta( $id, 'ekg_bereiche', $ber ); $nutzer[ $name ] = $id;
}
$rest = static function ( string $wer, string $weg, array $w ) use ( $nutzer ) { wp_set_current_user( $nutzer[ $wer ] ); $r = new WP_REST_Request( 'POST', $weg ); $r->set_body_params( $w ); $a = rest_do_request( $r ); return array( $a->get_status(), $a->get_data() ); };
$t_kita = get_term_by( 'slug', 'hirtenweg', 'bereich' )->term_id; $t_kg = get_term_by( 'slug', 'kirchengemeinde', 'bereich' )->term_id;
$mails = array(); [ $s, $d ] = $rest( 'red_kita', '/wp/v2/veranstaltung', array( 'title' => 'Kita-Termin', 'status' => 'pending', 'bereich' => array( $t_kita ), 'meta' => array( 'ekg_beginn' => '2027-02-02T10:00' ) ) );
$ok( 201 === $s && array( 'frei_kita@example.org' ) === array_merge( ...array_column( $mails, 'an' ) ), 'Einreichen meldet nur der zuständigen Freigabe', array( $s, array_column( $mails, 'an' ) ) );
$neu = $d['id'] ?? 0;
[ $s ] = $rest( 'red_kita', '/wp/v2/veranstaltung/' . $neu, array( 'status' => 'publish' ) ); $ok( 403 === $s, 'Redaktion kann nicht veröffentlichen', $s );
[ $s ] = $rest( 'red_kg', '/wp/v2/veranstaltung/' . $neu, array( 'title' => 'x' ) ); $ok( 403 === $s, 'fremder Bereich gesperrt', $s );
[ $s ] = $rest( 'frei_kg', '/wp/v2/veranstaltung/' . $neu, array( 'status' => 'publish' ) ); $ok( 403 === $s, 'fremde Freigabe gesperrt', $s );
[ $s ] = $rest( 'red_kita', '/wp/v2/posts', array( 'title' => 'x', 'status' => 'pending', 'bereich' => array( $t_kg ) ) ); $ok( 403 === $s, 'fremden Bereich wählen gesperrt', $s );
$mails = array(); [ $s ] = $rest( 'frei_kita', '/wp/v2/veranstaltung/' . $neu, array( 'status' => 'publish' ) );
$ok( 200 === $s && array( 'red_kita@example.org' ) === ( $mails[0]['an'] ?? null ), 'Freigabe veröffentlicht und meldet zurück', array( $s, $mails[0]['an'] ?? null ) );
$ok( 1 === count( ekg_termine_liste( array( 'id' => $neu ) ) ), 'neuer Termin steht im Kalender' );

/* Bildnachweis */
$bild = get_posts( array( 'post_type' => 'attachment', 'numberposts' => 1, 'meta_query' => array( array( 'key' => 'ekg_copyright', 'value' => '', 'compare' => '!=' ) ) ) )[0]->ID; $alt = get_post_meta( $bild, 'ekg_copyright', true ); delete_post_meta( $bild, 'ekg_copyright' );
[ $s, $d ] = $rest( 'frei_kita', '/wp/v2/veranstaltung/' . $neu, array( 'featured_media' => $bild ) ); $ok( 400 === $s && 'ekg_copyright_fehlt' === $d['code'], 'ohne Copyright keine Veröffentlichung', $d['code'] ?? $s );
$ok( str_contains( $d['message'] ?? '', '“ (Beitragsbild).' ), 'Meldung nennt das Beitragsbild', $d['message'] ?? '' );
$im_text = '<!-- wp:image {"id":' . $bild . '} --><figure class="wp-block-image"><img src="x.jpg" alt=""/></figure><!-- /wp:image -->';
$gut = (int) wp_insert_attachment( array( 'post_title' => 'Bild mit Copyright', 'post_mime_type' => 'image/jpeg', 'post_status' => 'inherit' ), 'mit-copyright.jpg' ); update_post_meta( $gut, 'ekg_copyright', 'Beispiel' );
[ $s, $d ] = $rest( 'frei_kita', '/wp/v2/veranstaltung/' . $neu, array( 'featured_media' => $gut, 'content' => $im_text ) );
$ok( 400 === $s && str_contains( $d['message'], '“ (Bild im Text).' ) && ! str_contains( $d['message'], 'Bild mit Copyright' ), 'neues Beitragsbild mit Copyright: Meldung nennt nur das Bild im Text', $d['message'] ?? $s );
[ $s ] = $rest( 'frei_kita', '/wp/v2/veranstaltung/' . $neu, array( 'featured_media' => $gut, 'content' => '' ) ); $ok( 200 === $s, 'ohne das Bild im Text lässt sich speichern', $s );
update_post_meta( $gut, 'ekg_copyright_url', 'https://example.org/foto' ); $ok( str_contains( ekg_bildnachweis_html( $gut ), ">©\u{00A0}Beispiel</a></small>" ) && 'Beispiel' === get_post_meta( $gut, 'ekg_copyright', true ), 'Zeichen © vor dem Nachweis, Eingabe unverändert', ekg_bildnachweis_html( $gut ) );
foreach ( array( '© Beispiel', '(C) Beispiel', 'Copyright Beispiel', 'Aquarell von Beispiel © Verlag', 'KI-generiert', 'Beispiel, CC0', 'gemeinfrei', '' ) as $t ) { $ok( $t === ekg_copyright_text( $t ), 'kein zusätzliches ©: ' . $t, ekg_copyright_text( $t ) ); }
foreach ( array( 'Foto: Beispiel', 'Kirche', 'Canva', 'Beispiel, CC BY-SA 3.0' ) as $t ) { $ok( "©\u{00A0}" . $t === ekg_copyright_text( $t ), '© davor: ' . $t, ekg_copyright_text( $t ) ); }
wp_delete_attachment( $gut, true );
update_post_meta( $bild, 'ekg_copyright', $alt );
[ $s ] = $rest( 'frei_kita', '/wp/v2/veranstaltung/' . $neu, array( 'featured_media' => $bild ) ); $ok( 200 === $s, 'mit Copyright geht es', $s );

/* Kopieren */
wp_set_current_user( 1 ); $k = ekg_kopieren( $p->ID ); $ok( 'draft' === get_post_status( $k ) && ! get_post_meta( $k, 'ekg_ct_id', true ) && ! get_post_meta( $k, '_ekg_ct_zuletzt', true ), 'Kopie ohne ChurchTools-Verbindung', get_post_meta( $k ) );
$k2 = ekg_kopieren( $neu, 'post' ); $ok( 'post' === get_post_type( $k2 ) && (int) get_post_meta( $k2, '_thumbnail_id', true ) === $bild && 'hirtenweg' === ekg_bereiche_des_inhalts( $k2 )[0], 'Nachricht aus Termin' );
foreach ( array( $k, $k2, $neu ) as $i ) { wp_delete_post( $i, true ); }

/* Bereiche: standardmäßig getrennt, Ausnahmen je Inhalt */
wp_set_current_user( 1 );
$mach = static function ( string $typ, string $titel, string $ber, array $auch = array() ): int {
	$id = wp_insert_post( array( 'post_type' => $typ, 'post_status' => 'publish', 'post_title' => $titel, 'post_content' => 'x' ) );
	wp_set_object_terms( $id, $ber, 'bereich' ); update_post_meta( $id, 'ekg_beginn', wp_date( 'Y-m-d', strtotime( '+3 days' ) ) . 'T10:00' ); wp_set_object_terms( $id, 'veranstaltung', 'terminart' );
	update_post_meta( $id, 'veranstaltung' === $typ ? 'ekg_besonders' : 'ekg_hervorheben_bis', 'veranstaltung' === $typ ? true : '2099-01-01' );
	foreach ( $auch as $a ) { add_post_meta( $id, 'ekg_auch_in', $a ); }
	return $id;
};
$wo = array(); $test = array();
foreach ( array( 'post' => 'NTest', 'veranstaltung' => 'TTest' ) as $typ => $x ) {
	$test[] = $mach( $typ, "$x-KG", 'kirchengemeinde' ); $test[] = $mach( $typ, "$x-HW", 'hirtenweg' ); $test[] = $mach( $typ, "$x-KGplus", 'kirchengemeinde', array( 'hirtenweg' ) ); $test[] = $mach( $typ, "$x-HWplus", 'hirtenweg', array( 'kirchengemeinde', 'horber-wald' ) );
}
ekg_termine_liste();   // vorgemerkte Termine jetzt berechnen, sonst erst am Ende dieses Laufs
$seite = static fn( string $pfad ): string => wp_remote_retrieve_body( wp_remote_get( home_url( $pfad ) ) );
$monat = '?ansicht=monat&monat=' . wp_date( 'Y-m', strtotime( '+3 days' ) );
$kg = array( 'KG', 'KGplus', 'HWplus' ); $hw = array( 'HW', 'KGplus', 'HWplus' ); $ho = array( 'HWplus' );
foreach ( array(
	'/termine/' => array( 'TTest', $kg ), '/termine/' . $monat => array( 'TTest', $kg ), '/termine.ics' => array( 'TTest', $kg ), '/aktuelles/' => array( 'NTest', $kg ), '/feed/' => array( 'NTest', $kg ),
	'/kita-hirtenweg/aktuelles/' => array( '[NT]Test', $hw ), '/kita-hirtenweg/aktuelles/' . $monat => array( 'TTest', $hw ), '/kita-hirtenweg/' => array( '[NT]Test', $hw ), '/termine.ics?bereich=hirtenweg' => array( 'TTest', $hw ),
	'/kiga-horber-wald/aktuelles/' => array( '[NT]Test', $ho ), '/kiga-horber-wald/' => array( '[NT]Test', $ho ), '/termine.ics?bereich=horber-wald' => array( 'TTest', $ho ),
) as $pfad => [ $muster, $soll ] ) {
	preg_match_all( "/$muster-(\w+)/", $seite( $pfad ), $t ); $ist = array_values( array_unique( $t[1] ) ); sort( $ist ); sort( $soll );
	$ok( $ist === $soll, "Bereiche auf $pfad", $ist );
}
preg_match_all( '/[NT]Test-(\w+)/', $seite( '/' ), $t ); $ok( $t[1] && ! in_array( 'HW', $t[1], true ), 'Startseite ohne reine Kita-Inhalte', array_unique( $t[1] ) );
$hl = array_merge( wp_list_pluck( ekg_highlights( 50 ), 'post_title' ), array_map( static fn( $t ) => get_the_title( $t['id'] ), ekg_besondere_termine( 'kirchengemeinde', 50 ) ) ); $ok( in_array( 'TTest-HWplus', $hl, true ) && in_array( 'NTest-HWplus', $hl, true ) && ! in_array( 'TTest-HW', $hl, true ) && ! in_array( 'NTest-HW', $hl, true ), 'Highlights nach Bereich', $hl );
/* Startseite: besondere Veranstaltungen, jede Serie einmal, nichts doppelt */
$titel_in = static fn( string $html, string $klasse ): array => preg_match( '/<section class="[^"]*' . $klasse . '.*?<\/section>/s', $html, $x ) && preg_match_all( '/<h3><a[^>]*>([^<]+)/', $x[0], $y ) ? $y[1] : array();
$spaet = $mach( 'veranstaltung', 'Spaeter-Besonders', 'kirchengemeinde' ); $normal = $mach( 'veranstaltung', 'Spaeter-Normal', 'kirchengemeinde' ); $abges = $mach( 'veranstaltung', 'Spaeter-Abgesagt', 'kirchengemeinde' ); $vorbei = $mach( 'veranstaltung', 'Vorbei-Besonders', 'kirchengemeinde' ); $serie = $mach( 'veranstaltung', 'Serie-Einmal', 'kirchengemeinde' );
foreach ( array( $spaet, $normal, $abges ) as $i ) { update_post_meta( $i, 'ekg_beginn', wp_date( 'Y-m-d', strtotime( '+200 days' ) ) . 'T10:00' ); }
update_post_meta( $vorbei, 'ekg_beginn', '2020-01-01T10:00' ); delete_post_meta( $normal, 'ekg_besonders' ); delete_post_meta( $serie, 'ekg_besonders' ); update_post_meta( $abges, 'ekg_abgesagt', true ); update_post_meta( $serie, 'ekg_serie', 'FREQ=DAILY' );
ekg_termine_liste();
$bes = array_column( ekg_besondere_termine( 'kirchengemeinde', 50 ), 'id' );
$ok( in_array( $spaet, $bes, true ) && ! array_intersect( array( $normal, $abges, $vorbei ), $bes ), 'Besondere Veranstaltungen: spätere ja, normale, abgesagte und vergangene nein', $bes );
$html = $seite( '/' ); $next = $titel_in( $html, 'naechstes' ); $vor = $titel_in( $html, 'vormerken' );
$ok( 1 === count( array_keys( $next, 'Serie-Einmal', true ) ), 'Serie steht nur einmal in den nächsten Terminen', $next );
$oben = preg_match( '/<div class="fensterbereich">.*?<\/main>/s', $html, $x ) && preg_match_all( '/scheibe hl gleich.*?<h2><a[^>]*>([^<]+)/s', $x[0], $y ) ? $y[1] : array();
$soll = array_map( static fn( $t ) => get_the_title( $t['id'] ), ekg_besondere_termine( 'kirchengemeinde', 3 ) );
$ok( 3 === count( $oben ) && $oben === $soll, 'Fenster zeigt die nächsten drei besonderen Veranstaltungen', array( $oben, $soll ) );
$ok( (bool) array_intersect( $oben, $next ), 'Veranstaltungen aus dem Fenster stehen auch in den nächsten Terminen', array( $oben, $next ) );
$ok( $next && ! str_contains( $html, 'Besondere Veranstaltung</p>' ) && str_contains( $seite( '/termine/' ), '<p class="sr-only">Besondere Veranstaltung</p>' ), 'Hinweis „Besondere Veranstaltung“ nur im Kalender und nur für Vorleseprogramme' );
$ok( ! preg_match( '/scheibe hl gleich(?:(?!willkommen).)*class="wann"/s', $html ), 'Karten im Fenster ohne Zeile mit Wochentag und Raum' );
$ok( ! array_intersect( $oben, $vor ), '„Darauf freuen wir uns“ wiederholt das Fenster nicht', array( $oben, $vor ) );
$ok( $vor && ! array_intersect( $vor, $next ) && count( $vor ) === count( array_unique( $vor ) ), '„Darauf freuen wir uns“ wiederholt nichts', array( $next, $vor ) );
/* Abgesagte Termine: nicht auf der Startseite, im Kalender nur auf Wunsch */
update_post_meta( $abges, 'ekg_beginn', wp_date( 'Y-m-d' ) . 'T23:58' ); delete_post_meta( $abges, 'ekg_besonders' ); wp_update_post( array( 'ID' => $abges, 'post_title' => 'Abend/Abgesagt' ) ); ekg_termine_liste();
$ok( ! str_contains( $seite( '/' ), 'Abgesagt' ), 'Startseite ohne abgesagte Termine' );
$k = $seite( '/termine/' ); $k1 = $seite( '/termine/?abgesagt=1' );
$ok( ! str_contains( $k, 'Abgesagt</a>' ) && preg_match( '/stand-abgesagt">\d+ abgesagter? Termin/', $k ) && str_contains( $k, 'abgesagt=1#kalender' ), 'Kalender nennt abgesagte Termine nur in einer Zeile' );
$ok( str_contains( $k, 'Alle Termine der Kirchengemeinde im eigenen Kalender' ), 'Abo im Hauptkalender gilt für die Kirchengemeinde' );
$ok( str_contains( $k1, 'Abend/<wbr>Abgesagt</a>' ) && str_contains( $k1, 'mit angezeigt' ) && str_contains( $k1, 'name="abgesagt" value="1"' ), 'Abgesagte Termine lassen sich einblenden' );
$km = $seite( '/termine/?ansicht=monat' ); $ok( ! str_contains( $km, 'Abgesagt</a>' ) && str_contains( $seite( '/termine/?ansicht=monat&abgesagt=1' ), 'Abgesagt</a>' ), 'Monatsblatt ebenso' );
$zahl_k = static fn( string $h ): int => preg_match( '/<span class="sr-only">(\d+) Termine?\b/', $h, $x ) ? (int) $x[1] : -1; preg_match( '/stand-abgesagt">(\d+)/', $k, $x ); $ok( $zahl_k( $k ) + (int) $x[1] === $zahl_k( $k1 ), 'Anzahl der Termine passt zur Auswahl' );
foreach ( array( $spaet, $normal, $abges, $vorbei, $serie ) as $i ) { wp_delete_post( $i, true ); }
$ok( ! str_contains( $seite( '/kiga-horber-wald/aktuelles/' ), 'art=gottesdienst' ), 'Kita-Kalender ohne leeren Filter Gottesdienst' );
[ $s, $d ] = $rest( 'red_kita', '/wp/v2/posts', array( 'title' => 'x', 'status' => 'draft', 'bereich' => array( $t_kita ), 'meta' => array( 'ekg_auch_in' => array( 'kirchengemeinde' ) ) ) );
$ok( 201 === $s && array( 'kirchengemeinde' ) === get_post_meta( $d['id'], 'ekg_auch_in' ), 'Kita kann zusätzlich in der Gemeinde anzeigen', $s ); $test[] = $d['id'] ?? 0;
[ $s ] = $rest( 'red_kg', '/wp/v2/posts/' . $d['id'], array( 'title' => 'y' ) ); $ok( 403 === $s, 'zusätzliche Anzeige gibt keine Rechte', $s );
[ $s ] = $rest( 'red_kita', '/wp/v2/posts/' . $d['id'], array( 'bereich' => array( $t_kita, $t_kg ) ) ); $ok( 400 === $s, 'nur ein Bereich je Inhalt', $s );
[ $s ] = $rest( 'red_kita', '/wp/v2/posts/' . $d['id'], array( 'meta' => array( 'ekg_auch_in' => array() ) ) ); $ok( 200 === $s && ! get_post_meta( $d['id'], 'ekg_auch_in' ), 'Ausnahme lässt sich zurücknehmen', $s );
wp_set_current_user( 1 ); foreach ( array_filter( $test ) as $i ) { wp_delete_post( $i, true ); }

/* Öffentliche Schnittstelle, Personen, iCal */
wp_set_current_user( 0 );
$j = wp_json_encode( rest_do_request( new WP_REST_Request( 'GET', '/wp/v2/veranstaltung' ) )->get_data() ) . wp_json_encode( rest_do_request( new WP_REST_Request( 'GET', '/wp/v2/person' ) )->get_data() );
$ok( ! str_contains( $j, 'privat@example.org' ) && ! str_contains( $j, 'ekg_ct_' ), 'Schnittstelle verrät keine Adressen und keine ChurchTools-Angaben' );
$h = wp_remote_retrieve_body( wp_remote_get( home_url( '/ueber-uns/kirchengemeinderat/' ) ) );
$ok( 1 >= substr_count( $h, 'mailto:privat' ) && ! str_contains( $h, 'privat@example.org' ) || 1 === substr_count( html_entity_decode( $h ), 'privat@example.org' ) / 2, 'Mailadresse nur bei der Person mit Einwilligung', substr_count( html_entity_decode( $h ), 'privat@example.org' ) );
$i = wp_remote_retrieve_body( wp_remote_get( home_url( '/termine.ics' ) ) );
$ok( str_starts_with( $i, 'BEGIN:VCALENDAR' ) && substr_count( $i, 'BEGIN:VEVENT' ) === substr_count( $i, 'END:VEVENT' ) && ! preg_grep( '/^.{76,}$/', explode( "\r\n", $i ) ), 'Kalenderdatei gültig' );

/* Benannte Öffnungszeiten und Jahresübersicht */
$z = ekg_zeiten_pruefen( array( 1 => array( array( '07:15', '13:30', '' ), array( '', '', 'leer' ) ), 2 => array( array( '07:15', '14:15', 'mit Mittagessen' ), array( '07:15', '13:15', 'ohne <b>Mittagessen</b>' ) ) ) );
$ok( array( 1 => array( array( '07:15', '13:30' ) ), 2 => array( array( '07:15', '14:15', 'mit Mittagessen' ), array( '07:15', '13:15', 'ohne Mittagessen' ) ) ) === $z, 'Zeiten mit und ohne Bezeichnung', $z );
$ok( '9.00 bis 12.00 und 15.00 bis 17.00&nbsp;Uhr' === ekg_spannen_html( array( array( '09:00', '12:00' ), array( '15:00', '17:00' ) ) ) && 2 === substr_count( ekg_spannen_html( $z[2] ), 'class="benannt"' ), 'Anzeige der Zeiten' );
$ho_id = get_term_by( 'slug', 'horber-wald', 'bereich' )->term_id; $alt = get_term_meta( $ho_id, 'ekg_ausnahmen', true );
$a = static fn( string $v, string $b, string $art = 'geschlossen' ) => array( 'von' => $v, 'bis' => $b, 'art' => $art, 'zeiten' => '', 'text' => '', 'ab' => $v );
$heute = static fn() => '2026-12-25'; add_filter( 'ekg_heute', $heute, 99 );
update_term_meta( $ho_id, 'ekg_ausnahmen', array( $a( '2026-08-03', '2026-08-21' ), $a( '2026-12-23', '2027-01-08' ) ) );
$x = ekg_schliesszeiten( 'horber-wald' ); $ok( array( 2026 ) === array_keys( $x ) && 2 === count( $x[2026] ), 'Jahreswechsel allein zeigt das neue Jahr nicht', $x );
update_term_meta( $ho_id, 'ekg_ausnahmen', array( $a( '2025-08-03', '2025-08-21' ), $a( '2026-12-23', '2027-01-08' ), $a( '2027-05-07', '2027-05-07' ), $a( '2028-01-07', '2028-01-07' ) ) );
$x = ekg_schliesszeiten( 'horber-wald' ); $ok( array( 2026, 2027 ) === array_keys( $x ) && 1 === count( $x[2026] ) && 2 === count( $x[2027] ), 'Folgejahr mit eigenen Einträgen, unabhängig vom Ankündigungstag', $x );
remove_filter( 'ekg_heute', $heute, 99 ); $alt ? update_term_meta( $ho_id, 'ekg_ausnahmen', $alt ) : delete_term_meta( $ho_id, 'ekg_ausnahmen' );

/* Gemeinde-Plugin */
$ok( array() === ekg_gemeinde_pruefen( ekg_gemeinde() ), 'Angaben im Gemeinde-Plugin sind gültig', ekg_gemeinde_pruefen( ekg_gemeinde() ) );
$ok( 3 === count( ekg_gemeinde_pruefen( array( 'churchtools' => array( 'token' => 'x' ), 'menue' => array( 'fehlt' ), 'bereiche' => array( array( 'slug' => 'a', 'name' => 'A', 'zeiten' => array( 'montag' => array( array( 'von' => '7' ) ) ) ) ) ) ) ), 'Fehler im Gemeinde-Plugin werden erkannt' );
$g = ekg_startzeiten( ekg_gemeinde()['gemeindebuero'] );
$ok( array( 2, 4, 5 ) === array_keys( $g ) && array( array( '08:00', '12:00' ), array( '16:00', '18:00' ) ) === $g[2] && 1 === count( ekg_gemeinde_pruefen( array( 'gemeindebuero' => array( 'zeiten' => array( 'dienstags' => array() ) ) ) ) ), 'Startzeiten des Gemeindebüros', $g );
$ok( '„api“' === ekg_ct_benutzername( array( 'id' => 5, 'firstName' => 'api', 'lastName' => '', 'cmsUserId' => 'api' ) ) && '„Web Seite“ (Anmeldename „web“)' === ekg_ct_benutzername( array( 'id' => 5, 'firstName' => 'Web', 'lastName' => 'Seite', 'cmsUserId' => 'web' ) ) && 'Nummer 5' === ekg_ct_benutzername( array( 'id' => 5 ) ), 'Name des ChurchTools-Benutzers' );
$x = ekg_ct_pruefen(); $ok( 'success' === $x[0][0] && str_contains( $x[0][1], '„api“' ), 'Verbindungsprüfung nennt den Benutzer', $x );
$felder = static function () { ob_start(); ekg_ct_feld_kalender( 2 ); ekg_ct_feld_dienste( array( 1, 54 ) ); return ob_get_clean(); };
$x = $felder(); $ok( 1 === preg_match( '~value="2"\s+selected~', $x ) && 10 === substr_count( $x, 'checked=' ) && str_contains( $x, 'Programm' ) && str_contains( $x, 'Nummer 54' ) && ! str_contains( $x, '<b>Musik' ), 'Kalender und Dienste zur Auswahl, Gespeichertes vorgewählt', $x );
delete_option( 'ekg_ct_auswahl' ); $zustand( 'ohne-dienste' ); $r = implode( ' ', wp_list_pluck( ekg_ct_pruefen(), 1 ) ); $x = $felder(); $zustand( '' );
$ok( str_contains( $r, 'Die Dienste ließen sich nicht laden' ) && str_contains( $x, '<select' ) && str_contains( $x, 'value="1,54"' ), 'Fehlt das Recht für Dienste, bleiben die Nummern', $r );
$zustand( 'aus' ); ekg_ct_auswahl_laden(); $zustand( '' ); $ok( 3 === count( ekg_ct_auswahl()['kalender'] ), 'Ausfall löscht die Auswahl nicht' ); ekg_ct_auswahl_laden();
$ok( array( 1, 54 ) === ekg_ct_nummern( '1, 54,x' ) && array( 1, 54 ) === ekg_ct_nummern( array( '1', '54', '1' ) ), 'Dienstnummern aus Text und Kästchen' );

/* Blockauswahl im Editor */
$alt = get_option( 'ekg_bloecke' ); delete_option( 'ekg_bloecke' );
$bn = ekg_bloecke_erlaubt( 'post', false ); $bs = ekg_bloecke_erlaubt( 'page', false );
$ok( ! array_diff( preg_grep( '~^ekg/~', $bn ), array( 'ekg/spendenknopf', 'ekg/video', 'ekg/infobox', 'ekg/zeitleiste', 'ekg/zeitleiste-eintrag', 'ekg/diagramm' ) ) && ! array_diff( array( 'core/paragraph', 'core/list-item', 'core/button' ), $bn ) && ! in_array( 'core/embed', $bn, true ) && in_array( 'ekg/oeffnungszeiten', $bs, true ) && in_array( 'core/column', $bs, true ), 'Blöcke für Nachrichten und Seiten', $bn );
$ok( ! array_intersect( array( 'ekg/kopf', 'ekg/fuss', 'ekg/termin-kopf', 'ekg/person-kopf' ), ekg_bloecke_erlaubt( 'page', true ) ) && in_array( 'core/query', ekg_bloecke_erlaubt( 'page', true ), true ), 'Vorlagenblöcke auf Seiten auch für Administratoren nicht' );
update_option( 'ekg_bloecke', array( 'post' => array( 'an' => array( 'core/columns' ), 'aus' => array( 'core/audio' ) ) ) ); $bn = ekg_bloecke_erlaubt( 'post', false );
$ok( in_array( 'core/column', $bn, true ) && ! in_array( 'core/audio', $bn, true ) && in_array( 'core/audio', ekg_bloecke_erlaubt( 'person', false ), true ), 'Abweichungen gelten je Inhaltsart' );
$ok( true === apply_filters( 'allowed_block_types_all', true, new WP_Block_Editor_Context( array( 'name' => 'core/edit-site' ) ) ), 'Website-Editor bleibt vollständig' );
$ok( 1 === count( ekg_gemeinde_pruefen( array( 'bloecke' => array( 'post' => array( 'an' => array( 'core/columns' ) ), 'gibtsnicht' => array( 'an' => array( 'x' ) ) ) ) ) ), 'Blockauswahl im Gemeinde-Plugin wird geprüft' );
false === $alt ? delete_option( 'ekg_bloecke' ) : update_option( 'ekg_bloecke', $alt );

/* Links zu den zugeordneten Seiten */
$block = static fn( int $id ) => ( new WP_Block( array( 'blockName' => 'ekg/zugehoerige-seiten', 'attrs' => array() ), array( 'postId' => $id ) ) )->render();
$neu = static fn( string $typ, string $titel, string $status = 'publish' ) => wp_insert_post( array( 'post_type' => $typ, 'post_title' => $titel, 'post_status' => $status ) );
$nz = $neu( 'post', 'Prüfnachricht' ); $s1 = $neu( 'page', 'Prüfseite A & B' ); $s2 = $neu( 'page', 'Prüfseite zwei' ); $s3 = $neu( 'page', 'Prüfentwurf', 'draft' );
$ok( '' === $block( $nz ), 'Ohne Zuordnung kein Kasten' );
foreach ( array( $s3, $s2, $s1, $s2, 99999999 ) as $s ) { add_post_meta( $nz, 'ekg_seite', $s ); }
$x = $block( $nz ); $ok( array( $s2, $s1 ) === wp_list_pluck( ekg_seiten_zu( $nz ), 'ID' ) && 2 === substr_count( $x, '<a ' ) && str_contains( $x, esc_url( get_permalink( $s1 ) ) ) && ! str_contains( $x, 'Prüfentwurf' ), 'Knopf je veröffentlichter Seite, keine doppelt', $x );
$ok( 1 === preg_match( '~A (&amp;|&#038;) B<~', $x ), 'Sonderzeichen im Seitentitel', $x );
wp_trash_post( $s1 ); wp_trash_post( $s2 ); $ok( '' === $block( $nz ), 'Gelöschte Seiten erscheinen nicht' );
foreach ( array( $nz, $s1, $s2, $s3 ) as $s ) { wp_delete_post( $s, true ); }

/* Icon im Browser-Tab */
$alt = (int) get_option( 'site_icon' ); $merker = get_option( 'ekg_startwerte' ); $neu_starten = static function ( int $icon ) use ( $merker ): int { $m = $merker; unset( $m['icon'], $m['stand'] ); update_option( 'ekg_startwerte', $m ); update_option( 'site_icon', $icon ); ekg_startwerte_uebernehmen(); return (int) get_option( 'site_icon' ); };
$i1 = $neu_starten( 0 );
$ok( $i1 && 'Icon' === get_the_title( $i1 ) && str_contains( (string) get_site_icon_url( 32 ), '32x32' ) && str_contains( (string) get_site_icon_url( 180 ), '180x180' ), 'Icon aus dem Gemeinde-Plugin samt Größen', get_site_icon_url( 32 ) );
$ok( ekg_logo_id() === $neu_starten( ekg_logo_id() ), 'Ein schon gewähltes Icon bleibt' );
ekg_icon_setzen( 0 ); $m = get_option( 'ekg_startwerte' ); unset( $m['stand'] ); update_option( 'ekg_startwerte', $m ); ekg_startwerte_uebernehmen(); $ok( ! get_option( 'site_icon' ), 'Ein entferntes Icon kommt nicht zurück' );
wp_delete_attachment( $i1, true ); update_option( 'ekg_startwerte', $merker ); update_option( 'site_icon', $alt );

/* Zeile „Bereiche“ über Terminen und Beiträgen */
$alt = $GLOBALS['wp_query']; $uri = $_SERVER['REQUEST_URI'] ?? ''; $_SERVER['REQUEST_URI'] = '/wp-admin/edit.php?post_type=veranstaltung&s=Beispiel&bereich=hirtenweg&paged=2';
$GLOBALS['wp_query'] = new WP_Query( array( 'post_type' => 'veranstaltung', 's' => 'Beispiel', 'bereich' => 'hirtenweg' ) ); $x = ekg_bereich_zeile();
$ok( 1 === substr_count( $x, 'aria-current' ) && preg_match( '/aria-current="page">[^<]*Hirtenweg <span class="count">\(' . $GLOBALS['wp_query']->found_posts . '\)/', $x ) && str_contains( $x, 's=Beispiel&#038;bereich=kirchengemeinde' ) && ! str_contains( $x, 'paged' ), 'Zeile „Bereiche“ zählt wie die Liste und behält die Suche', $x );
$GLOBALS['wp_query'] = $alt; $_SERVER['REQUEST_URI'] = $uri;

/* Teams der weiteren Bereiche */
$weg = array(); $kita = array_key_first( ekg_weitere_bereiche() );
$gruppe = static function ( string $name, string $reihe = '' ) use ( &$weg ): int { $t = wp_insert_term( $name, 'funktion' )['term_id']; '' === $reihe || update_term_meta( $t, 'ekg_reihe', $reihe ); $weg[] = static fn() => wp_delete_term( $t, 'funktion' ); return $t; };
$person = static function ( string $name, string $bereich, array $gruppen, array $meta = array() ) use ( &$weg ): int { $id = wp_insert_post( array( 'post_type' => 'person', 'post_status' => 'publish', 'post_title' => $name, 'meta_input' => $meta ) ); wp_set_object_terms( $id, $bereich, 'bereich' ); wp_set_object_terms( $id, $gruppen, 'funktion' ); $weg[] = static fn() => wp_delete_post( $id, true ); return $id; };
$konto = static function ( string $rolle ) use ( &$weg, $kita ): int { $id = wp_insert_user( array( 'user_login' => 'pruef-' . $rolle, 'user_pass' => wp_generate_password(), 'role' => $rolle ) ); update_user_meta( $id, 'ekg_bereiche', array( $kita ) ); $weg[] = static fn() => wp_delete_user( $id ); return $id; };
$ga = $gruppe( 'Prüfgruppe Zebra' ); $gb = $gruppe( 'Prüfgruppe Affe' ); $gc = $gruppe( 'Prüfgruppe Vorn', '1' );
$p1 = $person( 'Prüfperson Eins', $kita, array( $ga, $gc ) ); $p2 = $person( 'Prüfperson Zwei', $kita, array( $gb ), array( 'ekg_mail' => 'pruef@example.org', 'ekg_mail_zeigen' => true ) ); $p3 = $person( 'Prüfperson Drei', EKG_HAUPTBEREICH, array( $gb ) );
$x = do_blocks( '<!-- wp:ekg/personen {"bereich":"' . $kita . '"} /-->' );
$ok( strpos( $x, 'Prüfgruppe Vorn' ) < strpos( $x, 'Prüfgruppe Zebra' ) && strpos( $x, 'Prüfgruppe Zebra' ) < strpos( $x, 'Prüfgruppe Affe' ) && 2 === substr_count( $x, 'Prüfperson Eins' ) && ! str_contains( $x, 'Prüfperson Drei' ), 'Gruppen nach Zahl, dann nach Anlage; Person in zwei Gruppen', $x );
$ok( 1 === substr_count( $x, '<a class="btn"' ) && str_contains( $x, esc_url( ekg_kontakt_url( $kita ) ) ) && ! str_contains( $x, 'pruef@example.org' ), 'Kita-Team: ein Knopf an die Kita, Mail nur mit Einwilligung', $x );
$ok( $kita === ekg_person_empfaenger( $p1 ) && 'gemeindebuero' === ekg_person_empfaenger( $p3 ), 'Empfänger passt zum Bereich' );
update_post_meta( $p1, 'ekg_kontakt_empfaenger', 'gemeindebuero' ); $ok( $kita === ekg_person_empfaenger( $p1 ), 'Auch der alte Vorgabewert führt zur Kita' );
$kf = $konto( 'ekg_freigabe' ); $kr = $konto( 'ekg_redaktion' );
$ok( user_can( $kf, 'edit_post', $p1 ) && user_can( $kf, 'publish_post', $p1 ) && ! user_can( $kf, 'edit_post', $p3 ) && ! user_can( $kr, 'publish_post', $p1 ), 'Kita-Konto ändert nur Personen der eigenen Kita' );
$ok( user_can( $kf, 'edit_term', $ga ) && ! user_can( $kf, 'edit_term', $gb ) && ! user_can( $kf, 'delete_term', $ga ) && user_can( $kf, get_taxonomy( 'funktion' )->cap->edit_terms ) && ! user_can( $kr, get_taxonomy( 'funktion' )->cap->edit_terms ), 'Freigabe legt Gruppen an und ändert keine, die andere Bereiche nutzen' );
add_post_meta( $p1, 'ekg_leitet', $ga ); update_post_meta( $p1, 'ekg_aufgabe', 'Leitung' ); $person( 'Aaron Prüf', $kita, array( $ga ), array( 'ekg_aufgabe' => 'Erzieher' ) );
$x = do_blocks( '<!-- wp:ekg/personen {"bereich":"' . $kita . '"} /-->' ); $z = strstr( strstr( $x, 'Prüfgruppe Zebra' ), 'Prüfgruppe Affe', true );
$ok( strpos( $z, 'Prüfperson Eins' ) < strpos( $z, 'Aaron Prüf' ) && str_contains( $z, '<p class="aufgabe">Gruppenleitung</p>' ) && str_contains( $z, 'Erzieher' ) && 1 === substr_count( $x, 'Gruppenleitung' ) && str_contains( $x, '<p class="aufgabe">Leitung</p>' ), 'Gruppenleitung steht nur in ihrer Gruppe und dort zuerst', $x );
$ok( 'Gruppenleitung' === ekg_person_aufgabe( $p1, $ga ) && 'Leitung' === ekg_person_aufgabe( $p1, $gc ), 'Aufgabe je Gruppe' );
/* Von Hand gewählte Reihenfolge, je Gruppe und Bereich */
$folge = static fn( int $g, string $b ): array => wp_list_pluck( ekg_personen_der_gruppe( get_term( $g ), $b ), 'post_title' );
$pz = $person( 'Zoe Prüf', $kita, array( $ga, $gc ) ); $feld = ekg_personen_reihe_feld( $kita );
$ok( array( 'Prüfperson Eins', 'Aaron Prüf', 'Zoe Prüf' ) === $folge( $ga, $kita ), 'Ohne Sortierung von Hand: Leitung, dann Alphabet', $folge( $ga, $kita ) );
update_term_meta( $ga, $feld, array( $pz, 999999, $p1 ) );
$ok( array( 'Zoe Prüf', 'Prüfperson Eins', 'Aaron Prüf' ) === $folge( $ga, $kita ), 'Von Hand sortiert, Leitung darf hinten stehen, Übrige folgen am Ende', $folge( $ga, $kita ) );
$ok( array( 'Prüfperson Eins', 'Zoe Prüf' ) === $folge( $gc, $kita ), 'Andere Gruppe derselben Personen bleibt, wie sie war', $folge( $gc, $kita ) );
$x = do_blocks( '<!-- wp:ekg/personen {"bereich":"' . $kita . '"} /-->' ); $z = strstr( strstr( $x, 'Prüfgruppe Zebra' ), 'Prüfgruppe Affe', true );
$ok( strpos( $z, 'Zoe Prüf' ) < strpos( $z, 'Prüfperson Eins' ) && strpos( $z, 'Prüfperson Eins' ) < strpos( $z, 'Aaron Prüf' ), 'Website zeigt die Reihenfolge von Hand', $z );
wp_set_current_user( $kf ); $j = ekg_personenreihe_gruppen(); $w = ekg_personenreihe_wahl( EKG_HAUPTBEREICH . ':' . $gb, $j ); wp_set_current_user( 0 );
$ok( array( $kita ) === array_keys( $j ) && null === $w && in_array( $ga, wp_list_pluck( $j[ $kita ], 'term_id' ), true ), 'Kita-Konto sortiert nur Gruppen der eigenen Kita', array_keys( $j ) );
delete_term_meta( $ga, $feld );
$andere = array_keys( ekg_weitere_bereiche() )[1] ?? EKG_HAUPTBEREICH; update_term_meta( $gc, 'ekg_bereich', $andere );
$j = ekg_funktionen_je_bereich(); $ok( in_array( $gc, $j[ $andere ], true ) && ! in_array( $gc, $j['-'], true ) && in_array( $ga, $j['-'], true ), 'Filter „Bereiche“ ordnet Funktionen wie die Spalte zu', $j );
$ok( $andere === ekg_funktion_bereich( $gc ) && ! user_can( $kf, 'edit_term', $gc ) && user_can( $kf, 'edit_term', $ga ), 'Gruppe einer anderen Einrichtung bleibt für das Kita-Konto gesperrt' );
wp_set_current_user( $kf ); $_POST['ekg_bereich'] = $andere; $gd = $gruppe( 'Prüfgruppe Neu' ); unset( $_POST['ekg_bereich'] ); wp_set_current_user( 0 );
$ok( $kita === ekg_funktion_bereich( $gd ), 'Neue Gruppe eines Kita-Kontos gehört zu seiner Kita' );
$ok( 1 === count( ekg_gemeinde_pruefen( array( 'funktionen' => array( array( 'slug' => 'a', 'name' => 'A', 'bereich' => 'gibtsnicht' ) ) ) ) ), 'Unbekannter Bereich einer Gruppe wird erkannt' );

/* Karten zur Anfahrt */
$ok( array( 48.68, 9.27 ) === ekg_kartenpunkt( '48.68, 9.27' ) && array( 48.68, 9.27 ) === ekg_kartenpunkt( '48,68 9,27' ) && array( 48.68, 9.27 ) === ekg_kartenpunkt( '48.68,9.27' )
	&& array( 48.68, 9.27 ) === ekg_kartenpunkt( 'https://www.openstreetmap.org/?mlat=48.68&mlon=9.27#map=18/48.1/9.1' ) && array( 48.1, 9.1 ) === ekg_kartenpunkt( 'https://www.openstreetmap.org/#map=18/48.1/9.1' )
	&& array( 48.68, 9.27 ) === ekg_kartenpunkt( 'https://www.openstreetmap.org/search?lat=48.68&lon=9.27#map=18/48.1/9.1' ) && null === ekg_kartenpunkt( '' ) && null === ekg_kartenpunkt( 'Hirtenweg 5' ) && null === ekg_kartenpunkt( '98.1, 9.1' ) && null === ekg_kartenpunkt( '48,68' ), 'Kartenpunkt aus Zahlen und Links' );
$kid = ekg_bereich_daten( $kita )['id']; $alt_meta = array();
foreach ( array( 'strasse' => 'Prüfweg 1', 'plz' => '12345', 'ort' => 'Prüfstadt', 'kartenpunkt' => '50.5, 8.25' ) as $k => $w ) { $alt_meta[ $k ] = get_term_meta( $kid, "ekg_$k", true ); update_term_meta( $kid, "ekg_$k", $w ); }
$x = do_blocks( '<!-- wp:ekg/karte {"bereich":"' . $kita . '"} /-->' );
$ok( str_contains( $x, 'Prüfweg 1, 12345 Prüfstadt' ) && str_contains( $x, 'marker=50.50000%2C8.25000' ) && ! str_contains( $x, '<iframe' ), 'Karte einer Kita zeigt deren Adresse und lädt nichts von selbst', $x );
$x = do_blocks( '<!-- wp:ekg/karte {"bereich":"' . $kita . '","adresse":"Anderswo 2"} /-->' );
$ok( str_contains( $x, 'Anderswo 2' ) && ! str_contains( $x, 'data-ekg-karte' ), 'Andere Adresse bekommt nicht den Punkt der Kita', $x );
foreach ( $alt_meta as $k => $w ) { update_term_meta( $kid, "ekg_$k", $w ); }
$ks = get_page_by_path( trim( ekg_bereich_daten( $kita )['startseite'], '/' ) . '/kontakt' ); $vorher = $ks->post_content; $merk = get_option( 'ekg_anfahrt', array() );
$alt_inhalt = str_replace( EKG_ANFAHRT, '', ekg_struktur_seiten()[ get_page_uri( $ks ) ][2] );
$setzen = static function ( string $inhalt ) use ( $ks ): string { wp_update_post( wp_slash( array( 'ID' => $ks->ID, 'post_content' => $inhalt ) ) ); delete_option( 'ekg_anfahrt' ); ekg_anfahrt_nachtragen(); return get_post( $ks->ID )->post_content; };
$ok( $alt_inhalt . EKG_ANFAHRT === $setzen( $alt_inhalt ), 'Unberührte Kontaktseite einer Kita bekommt die Karte' );
$x = $alt_inhalt . '<!-- wp:paragraph --><p>Eigener Satz</p><!-- /wp:paragraph -->'; $ok( $x === $setzen( $x ), 'Bearbeitete Kontaktseite bleibt unverändert' );
wp_update_post( wp_slash( array( 'ID' => $ks->ID, 'post_content' => $alt_inhalt ) ) ); ekg_anfahrt_nachtragen(); $ok( $alt_inhalt === get_post( $ks->ID )->post_content, 'Eine wieder entfernte Karte kommt nicht zurück' );
wp_update_post( wp_slash( array( 'ID' => $ks->ID, 'post_content' => $vorher ) ) ); update_option( 'ekg_anfahrt', $merk );
$ok( 1 === count( ekg_gemeinde_pruefen( array( 'gemeinde' => array( 'kartenpunkt' => 'dort drüben' ) ) ) ), 'Unlesbarer Kartenpunkt im Gemeinde-Plugin wird erkannt' );

/* Logo einer Kita */
$merk = get_term_meta( $kid, 'ekg_logo', true ); update_term_meta( $kid, 'ekg_logo', 0 );
$ok( '' === ekg_bereich_logo_html( $kita ) && '' === ekg_bereich_logo_html( EKG_HAUPTBEREICH ), 'Ohne Logo und bei der Kirchengemeinde bleibt das Logo eines Bereichs leer' );
$lb = (int) get_posts( array( 'post_type' => 'attachment', 'post_mime_type' => 'image', 'post_status' => 'inherit', 'numberposts' => 1, 'fields' => 'ids' ) )[0];
$ok( $lb === ekg_bild_nach_dateiname( basename( (string) get_post_meta( $lb, '_wp_attached_file', true ) ) ) && 0 === ekg_bild_nach_dateiname( 'gibt-es-nicht.png' ), 'Startwert findet ein Bild der Mediathek nach dem Dateinamen' );
update_term_meta( $kid, 'ekg_logo', $lb ); $x = do_blocks( '<!-- wp:ekg/kita-kacheln /-->' );
$ok( 1 === preg_match( '~<div class="kachel-logo"><img[^>]+alt=""[^>]*></div><h3>~', $x ), 'Kachel zeigt das Logo über dem Namen', $x );
$ok( (bool) array_filter( ekg_bild_verwendung( $lb ), static fn( $v ) => str_starts_with( $v['titel'], 'Logo „' ) ), 'Mediathek nennt das Logo der Kita als Verwendung' );
'' === $merk ? delete_term_meta( $kid, 'ekg_logo' ) : update_term_meta( $kid, 'ekg_logo', $merk );

/* Link auf den Kacheln der Kitas */
$kd = ekg_bereich_daten( $kita ); $standard = array( 'text' => 'Anmeldung & Kontakt', 'url' => home_url( $kd['startseite'] . 'kontakt/' ) ); $merk = array();
foreach ( array( 'ekg_kachel_text', 'ekg_kachel_seite' ) as $k ) { $merk[ $k ] = get_term_meta( $kid, $k, true ); delete_term_meta( $kid, $k ); }
$ok( $standard === ekg_kachel_link( $kd ), 'Kachel ohne Eingabe führt wie bisher zur Kontaktseite' );
update_term_meta( $kid, 'ekg_kachel_text', 'Platz <anfragen>' );
$ok( array( 'text' => 'Platz <anfragen>' ) + $standard === ekg_kachel_link( $kd ), 'Eigener Linktext ohne Seite führt zur Kontaktseite' );
$zs = wp_insert_post( array( 'post_type' => 'page', 'post_status' => 'publish', 'post_title' => 'Prüfziel' ) );
update_term_meta( $kid, 'ekg_kachel_seite', $zs ); $x = do_blocks( '<!-- wp:ekg/kita-kacheln /-->' );
$ok( str_contains( $x, '<a href="' . esc_url( get_permalink( $zs ) ) . '">Platz &lt;anfragen&gt;<span' ), 'Kachel zeigt eigenen Text und führt zur gewählten Seite', $x );
delete_term_meta( $kid, 'ekg_kachel_text' ); $ok( 'Prüfziel' === ekg_kachel_link( $kd )['text'], 'Ohne Linktext steht der Titel der gewählten Seite da' );
update_term_meta( $kid, 'ekg_kachel_text', 'Prüftext' ); wp_update_post( array( 'ID' => $zs, 'post_status' => 'draft' ) );
$ok( $standard === ekg_kachel_link( $kd ) && str_contains( ekg_kachel_felder( $kd ), 'Prüfziel (nicht öffentlich)' ), 'Nicht öffentliche Zielseite: Standardlink, Hinweis in der Verwaltung' );
wp_delete_post( $zs, true ); foreach ( $merk as $k => $w ) { '' === $w ? delete_term_meta( $kid, $k ) : update_term_meta( $kid, $k, $w ); }
/* „Start“ im Hauptmenü */
$hm = (int) get_nav_menu_locations()[ EKG_HAUPTBEREICH ]; $sf = (int) get_option( 'page_on_front' );
$punkte = static fn(): array => wp_list_pluck( wp_get_nav_menu_items( $hm ), 'title', 'ID' );
$sp = static fn(): array => array_keys( array_filter( wp_get_nav_menu_items( $hm ), static fn( $p ) => (int) $p->object_id === $sf ) );
$x = $punkte(); $ok( 'Start' === reset( $x ) && 1 === count( $sp() ) && untrailingslashit( ekg_menue( EKG_HAUPTBEREICH )[0]['url'] ) === home_url(), 'Das Hauptmenü beginnt mit „Start“', array_values( $x ) );
wp_delete_post( (int) array_key_first( $x ), true ); $ohne = $punkte(); ekg_menue_start_ergaenzen();
$ok( $ohne === $punkte(), 'Entferntes „Start“ kommt nicht wieder' );
delete_option( 'ekg_menue_start' ); ekg_menue_start_ergaenzen(); $x = $punkte();
$ok( 'Start' === reset( $x ) && array_slice( $x, 1, null, true ) === $ohne, 'Bestehendes Menü: „Start“ kommt nach vorn, der Rest bleibt', array_values( $x ) );
delete_option( 'ekg_menue_start' ); ekg_menue_start_ergaenzen(); $ok( $x === $punkte(), 'Führt schon ein Punkt zur Startseite, kommt kein zweiter dazu' );

array_map( static fn( $w ) => $w(), array_reverse( $weg ) );

echo $f ? "$f von $n Prüfungen fehlgeschlagen\n" : "alle $n Prüfungen bestanden\n";
exit( $f ? 1 : 0 );
