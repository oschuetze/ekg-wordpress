<?php
/** Prüft ekg-push. Vorher starten: tests/mock-push.php. Dann wp eval-file tests/push.php, nur im Test-WordPress (löscht alle Geräte und Push-Nachrichten). */
$f = 0; $ok = static function ( $g, string $w, $i = '' ) use ( &$f ): void { if ( ! $g ) { ++$f; } echo $g ? 'ok     ' : 'FEHLER ', $w, $g ? '' : ' ' . wp_json_encode( $i, JSON_UNESCAPED_UNICODE ), "\n"; };
global $wpdb; $wpdb->query( 'DELETE FROM ' . ekg_push_tabelle( 'abos' ) ); $wpdb->query( 'DELETE FROM ' . ekg_push_tabelle( 'nachrichten' ) );
$wpdb->query( "DELETE FROM $wpdb->options WHERE option_name LIKE '%transient%ekg_push_%'" ); wp_cache_flush();
foreach ( get_posts( array( 'post_type' => array( 'post', 'veranstaltung' ), 'numberposts' => -1, 'post_status' => 'any', 's' => 'Push-Test' ) ) as $p ) { wp_delete_post( $p->ID, true ); }
$ablage = sys_get_temp_dir() . '/ekg-push.jsonl'; @unlink( $ablage );
$post_da = static fn(): array => array_map( static fn( $z ) => json_decode( $z, true ), is_file( $ablage ) ? file( $ablage, FILE_IGNORE_NEW_LINES ) : array() );
remove_all_filters( 'ekg_push_adresse_erlaubt' ); add_filter( 'pre_spawn_cron', '__return_true' ); add_filter( 'pre_http_request', static fn( $x, $a, $url ) => str_contains( $url, 'wp-cron.php' ) ? new WP_Error( 'aus' ) : $x, 10, 3 );
wp_set_current_user( 1 );

/* Beispiel aus RFC 8291, Anhang A: gleiche Schlüssel und gleiches Salz müssen Byte für Byte dasselbe ergeben. */
$punkt = ekg_push_unb64( 'BP4z9KsN6nGRTbVYI_c7VJSPQTBtkgcy27mlmlMoZIIgDll6e3vCYLocInmYWAmS6TlzAC8wEqKK6PBru3jl7A8' );
$der = hex2bin( '30770201010420' ) . ekg_push_unb64( 'yfWPiYE-n46HLnH0KqZOF1fJJU3MYrct3AELtAQ-oRw' ) . hex2bin( 'a00a06082a8648ce3d030107a144034200' ) . $punkt;
$geheim = openssl_pkey_get_private( "-----BEGIN EC PRIVATE KEY-----\n" . chunk_split( base64_encode( $der ), 64, "\n" ) . "-----END EC PRIVATE KEY-----\n" );
$c = ekg_push_verschluesseln( 'When I grow up, I want to be a watermelon', 'BCVxsr7N_eNgVRqvHtD0zTZsEc6-VV-JvLexhqUzORcxaOzi6-AYWXvTBHm4bjyPjs7Vd8pZGH6SRpkNtoIAiw4', 'BTBZMqHH6r4Tts7J_aSIgg', array( $geheim, $punkt ), ekg_push_unb64( 'DGv6ra1nlYgDCS1FRnbzlw' ) );
$ok( 'DGv6ra1nlYgDCS1FRnbzlwAAEABBBP4z9KsN6nGRTbVYI_c7VJSPQTBtkgcy27mlmlMoZIIgDll6e3vCYLocInmYWAmS6TlzAC8wEqKK6PBru3jl7A_yl95bQpu6cVPTpK4Mqgkf1CXztLVBSt2Ks3oZwbuwXPXLWyouBWLVWGNWQexSgSxsj_Qulcy4a-fN' === ekg_push_b64( $c ), 'Verschlüsselung wie im Beispiel des Standards', ekg_push_b64( $c ) );
$ok( '' === ekg_push_verschluesseln( 'x', ekg_push_b64( "\x04" . str_repeat( 'a', 64 ) ), ekg_push_b64( str_repeat( 'a', 16 ) ) ), 'ungültiger Schlüssel eines Geräts wird abgelehnt' );

/* Ausweis: hundertmal, weil führende Nullen in der Unterschrift selten sind. */
$s = ekg_push_schluessel(); $gut = 0; $pub = ekg_push_oeffentlich( ekg_push_unb64( $s['oeffentlich'] ) );
$zahl = static function ( string $z ): string { $z = ltrim( $z, "\0" ); $z = '' === $z || ord( $z[0] ) > 127 ? "\0" . $z : $z; return "\x02" . chr( strlen( $z ) ) . $z; };
for ( $i = 0; $i < 600; $i++ ) { preg_match( '/^vapid t=(.+)\.(.+)\.(.+), k=(.+)$/', ekg_push_ausweis( 'https://fcm.googleapis.com/fcm/send/x', $s ), $t ); $u = ekg_push_unb64( $t[3] ); $d = $zahl( substr( $u, 0, 32 ) ) . $zahl( substr( $u, 32 ) ); $gut += (int) ( 64 === strlen( $u ) && 1 === openssl_verify( "$t[1].$t[2]", "\x30" . chr( strlen( $d ) ) . $d, $pub, OPENSSL_ALGO_SHA256 ) ); }
$ok( 600 === $gut, 'Ausweis: 600 Unterschriften gültig', $gut ); $j = json_decode( ekg_push_unb64( $t[2] ), true ); $ok( 'https://fcm.googleapis.com' === $j['aud'] && $j['exp'] < time() + DAY_IN_SECONDS && str_starts_with( $j['sub'], 'https://' ), 'Ausweis: Empfänger, Ablauf, Absender', $j );
$ok( ! str_contains( (string) get_option( 'ekg_push_schluessel' )['geheim'], 'PRIVATE' ), 'geheimer Schlüssel liegt verschlüsselt in der Datenbank' );

foreach ( array( 'https://fcm.googleapis.com/fcm/send/a' => true, 'https://updates.push.services.mozilla.com/wpush/v2/a' => true, 'https://web.push.apple.com/a' => true, 'https://wns2-by3p.notify.windows.com/w/?token=a' => true, 'http://fcm.googleapis.com/a' => false, 'https://fcm.googleapis.com:8443/a' => false, 'https://x@fcm.googleapis.com/a' => false, 'https://fcm.googleapis.com.example.org/a' => false, 'https://evilpush.apple.com/a' => false, 'https://localhost/a' => false, 'https://127.0.0.1/a' => false ) as $u => $soll ) { $ok( $soll === ekg_push_dienst_erlaubt( $u ), ( $soll ? 'erlaubt: ' : 'abgelehnt: ' ) . $u ); }

/* Geräte */
if ( ! term_exists( 'kita-push', 'bereich' ) ) { wp_insert_term( 'Kita Push-Test', 'bereich', array( 'slug' => 'kita-push' ) ); }
$rufen = static function ( string $weg, array $d, string $m = 'POST' ) { $r = new WP_REST_Request( $m, '/ekg-push/v1' . $weg ); 'GET' === $m ? $r->set_query_params( $d ) : $r->set_body_params( $d ); $a = rest_do_request( $r ); return array( $a->get_status(), $a->get_data() ); };
$geraet = static function ( string $pfad, array $b ): array { $p = ekg_push_schluesselpaar(); return array( 'adresse' => 'http://localhost:9200/' . $pfad, 'p256dh' => ekg_push_b64( $p[1] ), 'auth' => ekg_push_b64( random_bytes( 16 ) ), 'bereiche' => $b ); };
$ok( 400 === $rufen( '/geraet', $geraet( 'x', array( 'kirchengemeinde' ) ) )[0] && ! $post_da(), 'fremde Adresse: abgelehnt, nichts verschickt' );
add_filter( 'ekg_push_adresse_erlaubt', static fn( $e, $u ) => $e || str_starts_with( $u, 'http://localhost:9200/' ), 10, 2 );
$g = $geraet( 'ok/1', array( 'kirchengemeinde', 'gibtsnicht' ) ); $r = $rufen( '/geraet', $g );
$ok( 200 === $r[0] && array( 'kirchengemeinde' ) === $r[1]['bereiche'], 'Gerät angemeldet, unbekannter Bereich fällt weg', $r );
$p = $post_da(); $ok( 1 === count( $p ) && 'aes128gcm' === $p[0]['kopf']['content-encoding'] && 'high' === $p[0]['kopf']['urgency'] && '172800' === $p[0]['kopf']['ttl'], 'Begrüßung verschickt', $p );
$ok( 400 === $rufen( '/geraet', $geraet( 'ok/2', array() ) )[0], 'ohne Bereich abgelehnt' ); $ok( 502 === $rufen( '/geraet', $geraet( '410/x', array( 'kirchengemeinde' ) ) )[0] && 1 === ekg_push_anzahl(), 'erfundene Adresse wird nicht gespeichert' );
$rufen( '/geraet', array( 'bereiche' => array( 'kita-push' ) ) + $g ); $ok( array( 'an' => true, 'bereiche' => array( 'kita-push' ) ) === $rufen( '/geraet/stand', array( 'adresse' => $g['adresse'] ) )[1] && 1 === ekg_push_anzahl(), 'Auswahl geändert, kein zweiter Eintrag' );
$g2 = $geraet( 'ok/neu', array() ); $rufen( '/geraet', array( 'bisher' => $g['adresse'] ) + $g2 ); $ok( ! ekg_push_abo( $g['adresse'] ) && ',kita-push,' === ekg_push_abo( $g2['adresse'] )->bereiche, 'neue Adresse des Browsers übernimmt die Auswahl' );
$rufen( '/geraet/aus', array( 'adresse' => $g2['adresse'] ) ); $ok( 0 === ekg_push_anzahl(), 'ausgeschaltet: Eintrag gelöscht' );
$m = rest_do_request( new WP_REST_Request( 'GET', '/ekg-push/v1/manifest' ) ); $ok( 'standalone' === $m->get_data()['display'] && $m->get_data()['name'], 'Angaben für den Startbildschirm', $m->get_data() );

/* Versand */
foreach ( range( 1, 120 ) as $i ) { $x = $geraet( "ok/k$i", array() ); ekg_push_abo_speichern( $x['adresse'], $x['p256dh'], $x['auth'], array( 'kirchengemeinde' ) ); }
foreach ( array( '410/a', '503/a' ) as $a ) { $x = $geraet( $a, array() ); ekg_push_abo_speichern( $x['adresse'], $x['p256dh'], $x['auth'], array( 'kirchengemeinde' ) ); }
foreach ( array( 'ok/kita1', 'ok/kita2' ) as $a ) { $x = $geraet( $a, array() ); ekg_push_abo_speichern( $x['adresse'], $x['p256dh'], $x['auth'], array( 'kita-push' ) ); }
$anlegen = static function ( string $titel, array $push, array $mehr = array() ): int { $id = wp_insert_post( $mehr + array( 'post_type' => 'post', 'post_status' => 'draft', 'post_title' => $titel, 'post_content' => '<!-- wp:paragraph --><p>Erster Satz &amp; mehr.</p><!-- /wp:paragraph --><!-- wp:paragraph --><p>Zweiter Satz.</p><!-- /wp:paragraph -->' ) ); wp_set_object_terms( $id, 'kirchengemeinde', 'bereich' ); update_post_meta( $id, 'ekg_push', $push ); return $id; };
@unlink( $ablage ); $a = $anlegen( 'Push-Test aus', array( 'an' => false ) ); wp_publish_post( $a ); $ok( ! ekg_push_nachrichten( $a ), 'ohne Häkchen geht nichts hinaus' ); wp_delete_post( $a, true );
$a = $anlegen( 'Push-Test „eins“', array( 'an' => true ) ); $ok( ! ekg_push_nachrichten( $a ), 'Entwurf: noch nichts' ); wp_update_post( array( 'ID' => $a, 'post_status' => 'publish' ) );
$n = ekg_push_nachrichten( $a ); $ok( 1 === count( $n ) && 'Push-Test „eins“' === $n[0]->titel && 'Erster Satz & mehr. Zweiter Satz.' === $n[0]->text && wp_next_scheduled( 'ekg_push_weiter' ), 'veröffentlicht: vorgemerkt mit Titel und Textanfang', $n );
$start = microtime( true ); do_action( 'ekg_push_weiter' ); $dauer = microtime( true ) - $start; $n = ekg_push_nachrichten( $a )[0];
$ok( '121' === $n->gesendet && '1' === $n->weg && '0' === $n->fehler && '1' === $n->fertig, 'an 121 Geräte, eines abgemeldet, kurzer Ausfall wiederholt', $n ); $ok( ! ekg_push_abo( 'http://localhost:9200/410/a' ), 'abgemeldetes Gerät gelöscht' ); $ok( $dauer < 20, 'Dauer ' . round( $dauer, 1 ) . ' s' );
$pf = array_column( $post_da(), 'pfad' ); $ok( ! preg_grep( '/kita/', $pf ) && 123 === count( $pf ) && 122 === count( array_unique( $pf ) ), 'Kita-Geräte bekommen nichts, sonst jedes einmal', count( $pf ) ); $ok( ! wp_next_scheduled( 'ekg_push_weiter' ), 'danach kein Auftrag mehr offen' );
wp_update_post( array( 'ID' => $a, 'post_content' => 'Neu' ) ); wp_update_post( array( 'ID' => $a, 'post_status' => 'draft' ) ); wp_update_post( array( 'ID' => $a, 'post_status' => 'publish' ) ); $ok( 1 === count( ekg_push_nachrichten( $a ) ), 'Ändern und neu veröffentlichen schickt nichts noch einmal' );
$ok( 200 === $rufen( "/inhalt/$a", array() )[0] && 409 === $rufen( "/inhalt/$a", array() )[0], 'weitere Nachricht auf Knopfdruck, doppelter Klick abgefangen' ); $r = $rufen( "/inhalt/$a", array(), 'GET' )[1]; $ok( $r['nachrichten'][0]['fertig'] && 2 === count( $r['nachrichten'] ) && str_contains( $r['nachrichten'][0]['stand'], 'an 121 Geräte verschickt' ), 'offener Editor treibt den Versand an', $r );
$b = $anlegen( 'Push-Test geplant', array( 'an' => true, 'titel' => 'Eigener Titel', 'text' => 'Eigener <b>Text</b>' ), array( 'post_status' => 'future', 'post_date' => wp_date( 'Y-m-d H:i:s', time() + 3600 ) ) ); add_post_meta( $b, 'ekg_auch_in', 'kita-push' ); $ok( ! ekg_push_nachrichten( $b ), 'geplant: noch nichts' );
wp_publish_post( $b ); $n = ekg_push_nachrichten( $b )[0]; $ok( 'Eigener Titel' === $n->titel && 'Eigener Text' === $n->text && ',kirchengemeinde,kita-push,' === $n->bereiche, 'geplante Veröffentlichung: eigener Text, auch an die Kita', $n );
wp_update_post( array( 'ID' => $b, 'post_status' => 'draft' ) ); @unlink( $ablage ); do_action( 'ekg_push_weiter' ); $ok( ! $post_da() && '1' === ekg_push_nachrichten( $b )[0]->fertig, 'vor dem Versand zurückgezogen: niemand bekommt etwas' );
$c = $anlegen( 'Push-Test geheim', array( 'an' => true ), array( 'post_password' => 'x' ) ); wp_publish_post( $c ); $ok( ! ekg_push_nachrichten( $c ), 'mit Passwort geschützt: keine Nachricht' );
$tag = wp_date( 'Y-m-d', time() + 9 * DAY_IN_SECONDS ); $d = $anlegen( 'Push-Test Konzert', array( 'an' => true ), array( 'post_type' => 'veranstaltung' ) ); update_post_meta( $d, 'ekg_beginn', $tag . 'T19:30' ); $n = ekg_push_nachricht( get_post( $d ) );
$ok( str_starts_with( $n['text'], ekg_datum_text( $tag, 'l, j. F' ) . ', 19.30 Uhr. Erster Satz' ), 'Termin beginnt mit Tag und Uhrzeit', $n ); update_post_meta( $d, 'ekg_abgesagt', 1 ); $ok( 'Abgesagt: Push-Test Konzert' === ekg_push_nachricht( get_post( $d ) )['titel'], 'abgesagter Termin' );
$roh = imagecreatetruecolor( 1400, 700 ); $datei = wp_upload_dir()['path'] . '/push-test.jpg'; imagejpeg( $roh, $datei ); require_once ABSPATH . 'wp-admin/includes/image.php'; $bild = wp_insert_attachment( array( 'post_mime_type' => 'image/jpeg', 'post_title' => 'Push-Test Bild', 'post_status' => 'inherit' ), $datei ); wp_update_attachment_metadata( $bild, wp_generate_attachment_metadata( $bild, $datei ) ); set_post_thumbnail( $d, $bild );
$ok( '' === ekg_push_nachricht( get_post( $d ) )['bild'], 'Bild ohne Copyright geht nicht mit' ); update_post_meta( $bild, 'ekg_copyright', 'Beispiel' ); $ok( str_contains( ekg_push_nachricht( get_post( $d ) )['bild'], 'push-test-1024x512.jpg' ), 'Beitragsbild geht mit', ekg_push_nachricht( get_post( $d ) ) ); update_post_meta( $d, 'ekg_push', array( 'bild' => -1 ) ); $ok( '' === ekg_push_nachricht( get_post( $d ) )['bild'], '„Ohne Bild“ gilt' );

/* Rechte */
wp_set_current_user( 0 ); $ok( 401 === $rufen( "/inhalt/$a", array() )[0] && 401 === $rufen( "/inhalt/$a", array(), 'GET' )[0], 'ohne Anmeldung kein Versand' );
$u = get_user_by( 'login', 'push-red' ) ?: get_userdata( wp_insert_user( array( 'user_login' => 'push-red', 'user_pass' => wp_generate_password(), 'role' => 'ekg_redaktion' ) ) ); wp_set_current_user( $u->ID ); $ok( 403 === $rufen( "/inhalt/$a", array() )[0], 'Redaktion ohne Freigabe-Recht kann nicht senden' );
$u->set_role( 'ekg_freigabe' ); update_user_meta( $u->ID, 'ekg_bereiche', array( 'kita-push' ) ); wp_set_current_user( 0 ); wp_set_current_user( $u->ID ); $ok( 403 === $rufen( "/inhalt/$a", array() )[0], 'Freigabe der Kita kann nicht für die Gemeinde senden' );
wp_set_current_user( 1 );

/* Schlüssel nicht mehr lesbar */
$alt = get_option( 'ekg_push_schluessel' ); update_option( 'ekg_push_schluessel', array( 'geheim' => 'v1:kaputt' ) + $alt ); $ok( str_contains( ekg_push_block(), 'zurzeit nicht möglich' ) && false === $rufen( "/inhalt/$a", array(), 'GET' )[1]['bereit'], 'unlesbarer Schlüssel: Hinweis statt Absturz' ); update_option( 'ekg_push_schluessel', $alt );
foreach ( array( $a, $b, $c, $d ) as $x ) { wp_delete_post( $x, true ); } wp_delete_attachment( $bild, true ); wp_delete_user( $u->ID ); wp_delete_term( get_term_by( 'slug', 'kita-push', 'bereich' )->term_id, 'bereich' ); $wpdb->query( 'DELETE FROM ' . ekg_push_tabelle( 'abos' ) ); $wpdb->query( 'DELETE FROM ' . ekg_push_tabelle( 'nachrichten' ) );
echo $f ? "\n$f FEHLER\n" : "\nAlles in Ordnung.\n";
