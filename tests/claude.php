<?php
/**
 * EKG Claude im Test-WordPress: wp eval-file tests/claude.php. Braucht die Beispieldaten aus demo.php, räumt hinter sich auf.
 * Prüft Anmeldung, Protokoll, was Claude lesen darf, und dass jeder Vorschlag unter „Zur Freigabe“ landet.
 */
$n = $f = 0;
$ok = static function ( bool $gut, string $was, $info = '' ) use ( &$n, &$f ): void { ++$n; if ( ! $gut ) { ++$f; echo 'FEHLER ', $was, ' ', is_string( $info ) ? $info : wp_json_encode( $info, JSON_UNESCAPED_UNICODE ), "\n"; } };
$mails = array();
add_filter( 'pre_wp_mail', static function ( $x, $m ) use ( &$mails ) { $mails[] = $m; return true; }, 10, 2 );
require_once ABSPATH . 'wp-admin/includes/user.php';
delete_option( 'ekg_rechte' );
$person = static function ( string $name, string $rolle, array $bereiche = array() ): int {
	$id = username_exists( $name ) ?: wp_insert_user( array( 'user_login' => $name, 'user_pass' => 'test-' . $name, 'user_email' => $name . '@example.org', 'role' => $rolle ) );
	get_userdata( $id )->set_role( $rolle ); update_user_meta( $id, 'ekg_bereiche', $bereiche );
	return $id;
};
$admin = $person( 'claude-admin', 'administrator' );
$frei  = $person( 'claude-frei', 'ekg_freigabe' );
$kita  = $person( 'claude-kita', 'ekg_freigabe', array( array_key_first( ekg_weitere_bereiche() ) ) );
$red   = $person( 'claude-red', 'ekg_redaktion' );
$weg   = array();

/* Anmeldung */
$r = static function ( string $weg, array $koerper, bool $json = false ): WP_REST_Response {
	$q = new WP_REST_Request( 'POST', '/ekg-claude/v1/' . $weg );
	if ( $json ) { $q->set_header( 'content-type', 'application/json' ); $q->set_body( wp_json_encode( $koerper ) ); } else { $q->set_body_params( $koerper ); }
	return rest_do_request( $q );
};
$rueck = EKG_CLAUDE_RUECKADRESSEN[0];
$ok( 201 === $r( 'registrieren', array( 'redirect_uris' => array( $rueck ) ), true )->get_status(), 'Claude darf sich registrieren' );
$ok( 400 === $r( 'registrieren', array( 'redirect_uris' => array( $rueck, 'https://example.org/' ) ), true )->get_status() && 400 === $r( 'registrieren', array(), true )->get_status(), 'fremde Rückadressen nicht' );
$pruefer = str_repeat( 'a', 43 );
$code    = static function ( int $wer ) use ( $pruefer, $rueck ): string {
	$c = bin2hex( random_bytes( 32 ) );
	set_transient( 'ekg_claude_code_' . hash( 'sha256', $c ), array( 'person' => $wer, 'programm' => 'claude', 'rueck' => $rueck, 'pruefwert' => rtrim( strtr( base64_encode( hash( 'sha256', $pruefer, true ) ), '+/', '-_' ), '=' ) ), 300 );
	return $c;
};
$holen = static fn( string $c, array $anders = array() ): WP_REST_Response => $r( 'schluessel', $anders + array( 'grant_type' => 'authorization_code', 'client_id' => 'claude', 'redirect_uri' => $rueck, 'code' => $c, 'code_verifier' => $pruefer, 'resource' => ekg_claude_adresse() ) );
$ok( 'invalid_grant' === $holen( $code( $frei ), array( 'code_verifier' => str_repeat( 'b', 43 ) ) )->get_data()['error'], 'falscher PKCE-Wert' );
$ok( 'invalid_grant' === $holen( $code( $frei ), array( 'redirect_uri' => EKG_CLAUDE_RUECKADRESSEN[1] ) )->get_data()['error'], 'andere Rückadresse' );
$ok( 'invalid_target' === $holen( $code( $frei ), array( 'resource' => 'https://example.org/mcp' ) )->get_data()['error'], 'anderer Dienst' );
$ok( 401 === $holen( $code( $frei ), array( 'client_id' => 'https://claude.ai.example.org/x' ) )->get_status(), 'fremdes Programm' );
$ok( 'invalid_grant' === $holen( $code( $red ) )->get_data()['error'], 'Redaktion darf in der Vorgabe nicht verbinden' );
$c  = $code( $frei );
$s1 = $holen( $c )->get_data();
$ok( ! empty( $s1['access_token'] ) && 'invalid_grant' === $holen( $c )->get_data()['error'], 'Code gilt genau einmal' );
$ok( $frei === ekg_claude_person( $s1['access_token'] ) && 0 === ekg_claude_person( $s1['refresh_token'] ) && 0 === ekg_claude_person( str_replace( '.', '.0', $s1['access_token'] ) ), 'nur der Zugriffsschlüssel öffnet' );
$ok( ! str_contains( wp_json_encode( get_user_meta( $frei ) ), explode( '.', $s1['access_token'] )[2] ), 'Schlüssel stehen nicht im Klartext in der Datenbank' );
$neu = static fn( string $t ): array => $r( 'schluessel', array( 'grant_type' => 'refresh_token', 'client_id' => 'claude', 'refresh_token' => $t ) )->get_data();
$s2  = $neu( $s1['refresh_token'] );
$ok( ! empty( $s2['access_token'] ) && 0 === ekg_claude_person( $s1['access_token'] ) && $frei === ekg_claude_person( $s2['access_token'] ), 'Erneuern ersetzt die alten Schlüssel' );
$s3  = $neu( $s1['refresh_token'] );
$ok( ! empty( $s3['access_token'] ), 'verlorene Antwort: der letzte Schlüssel gilt kurz weiter' );
$kennung = explode( '.', $s3['access_token'] )[1];
$v = get_user_meta( $frei, EKG_CLAUDE_FELD . $kennung, true ); $v['zuletzt'] -= 300; update_user_meta( $frei, EKG_CLAUDE_FELD . $kennung, $v );
$ok( 'invalid_grant' === $neu( $s2['refresh_token'] )['error'] && 0 === ekg_claude_person( $s3['access_token'] ), 'alter Schlüssel taucht später auf: Verbindung endet' );
$s = $holen( $code( $frei ) )->get_data();
$kennung = explode( '.', $s['access_token'] )[1];
$v = get_user_meta( $frei, EKG_CLAUDE_FELD . $kennung, true ); update_user_meta( $frei, EKG_CLAUDE_FELD . $kennung, array( 'zugriff_bis' => time() - 1 ) + $v );
$ok( 0 === ekg_claude_person( $s['access_token'] ), 'Zugriff läuft ab' );
update_user_meta( $frei, EKG_CLAUDE_FELD . $kennung, $v );
ekg_rechte_speichern( array( 'claude' => array() ) );
$ok( 0 === ekg_claude_person( $s['access_token'] ), 'Recht entzogen: Zugriff endet sofort' );
delete_option( 'ekg_rechte' );
$ok( $frei === ekg_claude_person( $s['access_token'] ), 'Recht wieder da' );
wp_set_password( 'neu-' . wp_rand(), $frei );
$ok( 0 === ekg_claude_person( $s['access_token'] ) && ! ekg_claude_verbindungen( $frei ), 'neues Passwort trennt' );

/* Protokoll */
$token = array();
foreach ( array( 'admin' => $admin, 'frei' => $frei, 'kita' => $kita ) as $k => $id ) { $token[ $k ] = $holen( $code( $id ) )->get_data()['access_token']; }
$mcp = static function ( string $wer, string $methode, array $p = array(), array $kopf = array(), $id = 1 ) use ( $token ): WP_REST_Response {
	$q = new WP_REST_Request( 'POST', '/ekg-claude/v1/mcp' );
	$q->set_header( 'content-type', 'application/json' );
	if ( isset( $token[ $wer ] ) ) { $q->set_header( 'authorization', 'Bearer ' . $token[ $wer ] ); }
	foreach ( $kopf as $k => $w ) { $q->set_header( $k, $w ); }
	$q->set_body( wp_json_encode( array_filter( array( 'jsonrpc' => '2.0', 'id' => $id, 'method' => $methode ), static fn( $x ) => null !== $x ) + array( 'params' => (object) $p ) ) );
	return rest_do_request( $q );
};
$a = $mcp( '', 'initialize' );
$ok( 401 === $a->get_status() && str_contains( $a->get_headers()['WWW-Authenticate'], 'resource_metadata=' ) && ! str_contains( $a->get_headers()['WWW-Authenticate'], 'invalid_token' ), 'ohne Anmeldung 401 mit Wegweiser' );
$ok( str_contains( $mcp( '', 'initialize', array(), array( 'authorization' => 'Bearer x' ) )->get_headers()['WWW-Authenticate'], 'invalid_token' ), 'falscher Schlüssel' );
$ok( 403 === $mcp( 'frei', 'tools/list', array(), array( 'origin' => 'https://example.org' ) )->get_status(), 'fremde Herkunft' );
$ok( '2025-06-18' === $mcp( 'frei', 'initialize', array( 'protocolVersion' => '2025-06-18' ) )->get_data()['result']['protocolVersion'] && '2025-11-25' === $mcp( 'frei', 'initialize', array( 'protocolVersion' => '1999-01-01' ) )->get_data()['result']['protocolVersion'], 'ältere Fassungen mit initialize' );
$ok( 202 === $mcp( 'frei', 'notifications/initialized', array(), array(), null )->get_status(), 'Benachrichtigung' );
$ok( -32601 === $mcp( 'frei', 'gibt/es/nicht' )->get_data()['error']['code'] && -32602 === $mcp( 'frei', 'tools/call', array( 'name' => 'nichts' ) )->get_data()['error']['code'], 'unbekannte Methoden und Werkzeuge' );
$ok( 6 === count( $mcp( 'frei', 'tools/list' )->get_data()['result']['tools'] ), 'sechs Werkzeuge' );
$form = static function ( $s, string $wo ) use ( &$form ): array { // Claude lehnt ein Werkzeug ab, dessen „required“ keine Liste vorhandener Angaben ist.
	$s = (array) $s; $e = (array) ( $s['properties'] ?? array() ); $f = array();
	if ( isset( $s['required'] ) && ( ! is_array( $s['required'] ) || array_diff( $s['required'], array_keys( $e ) ) ) ) { $f[] = $wo; }
	foreach ( $e + ( isset( $s['items'] ) ? array( 'items' => $s['items'] ) : array() ) as $k => $u ) { $f = array_merge( $f, $form( $u, "$wo/$k" ) ); }
	return $f;
};
$falsch = array(); foreach ( $mcp( 'frei', 'tools/list' )->get_data()['result']['tools'] as $w ) { $falsch = array_merge( $falsch, $form( $w['inputSchema'], $w['name'] ) ); }
$ok( ! $falsch, 'Beschreibung der Werkzeuge ist gültig', $falsch );
$luecke = static fn( string $t ): string => ekg_claude_luecke( new WP_Post( (object) array( 'post_content' => $t ) ) ); $platz = '<p><span class="platzhalter">fehlt</span></p>';
$ok( array( 'ohne eigenen Text', 'noch leer', 'einzelne Angaben fehlen', '' ) === array( $luecke( '' ), $luecke( $platz ), $luecke( '<p>Text</p>' . $platz ), $luecke( '<p>Text</p>' ) ), 'leer, unvollständig und fertig unterschieden' );
$meta = array( '_meta' => array( 'io.modelcontextprotocol/protocolVersion' => '2026-07-28' ) );
$a    = $mcp( 'frei', 'server/discover', $meta, array( 'mcp-protocol-version' => '2026-07-28', 'mcp-method' => 'server/discover' ) )->get_data()['result'] ?? array();
$ok( 'complete' === ( $a['resultType'] ?? '' ) && in_array( '2026-07-28', $a['supportedVersions'], true ), 'neue Fassung: server/discover', $a );
$a = $mcp( 'frei', 'tools/list', $meta, array( 'mcp-protocol-version' => '2026-07-28', 'mcp-method' => 'tools/call' ) );
$ok( 400 === $a->get_status() && -32020 === $a->get_data()['error']['code'], 'neue Fassung: Kopfzeile passt nicht zum Inhalt' );
$a = $mcp( 'frei', 'tools/list', array( '_meta' => array( 'io.modelcontextprotocol/protocolVersion' => '2099-01-01' ) ) );
$ok( 400 === $a->get_status() && -32022 === $a->get_data()['error']['code'], 'unbekannte Fassung' );
$ok( ! array_filter( array( '/wp/v2/users/me', '/wp/v2/settings' ), static function ( $weg ) use ( $token ) { wp_set_current_user( 0 ); $q = new WP_REST_Request( 'GET', $weg ); $q->set_header( 'authorization', 'Bearer ' . $token['admin'] ); return 401 !== rest_do_request( $q )->get_status(); } ), 'der Schlüssel öffnet nichts anderes' );

/* Lesen */
$ruf = static function ( string $wer, string $name, array $angaben = array() ) use ( $mcp ): array {
	$e = $mcp( $wer, 'tools/call', array( 'name' => $name, 'arguments' => (object) $angaben ) )->get_data()['result'];
	return array( ! $e['isError'], $e['content'][0]['text'] );
};
$p = static function ( array $a, array $meta = array(), string $bereich = EKG_HAUPTBEREICH ) use ( &$weg ): int {
	$id = wp_insert_post( wp_slash( $a + array( 'post_type' => 'page', 'post_status' => 'publish', 'post_author' => 1 ) ) ); wp_set_object_terms( $id, $bereich, 'bereich' );
	foreach ( $meta as $k => $w ) { update_post_meta( $id, $k, $w ); }
	return $weg[] = $id;
};
wp_set_current_user( $admin );
$bild  = (int) get_posts( array( 'post_type' => 'attachment', 'numberposts' => 1, 'fields' => 'ids', 'meta_key' => 'ekg_copyright' ) )[0];
$burl  = wp_get_attachment_url( $bild );
$bblock = '<!-- wp:image {"id":' . $bild . ',"sizeSlug":"full"} -->' . "\n" . '<figure class="wp-block-image size-full"><img src="' . $burl . '" alt="" class="wp-image-' . $bild . '"/></figure>' . "\n<!-- /wp:image -->";
$rahmen = "<!-- wp:html -->\n<iframe src=\"https://example.org/x\"></iframe>\n<!-- /wp:html -->";
$text  = "<!-- wp:paragraph -->\n<p>Zupfinstrumente am Dienstag.</p>\n<!-- /wp:paragraph -->\n\n$bblock\n\n$rahmen\n\n<!-- wp:ekg/themenliste {\"termine\":3} /-->";
$seite = ekg_ohne_kses( static fn() => $p( array( 'post_title' => 'Zupfkreis', 'post_content' => $text, 'post_excerpt' => 'Wir zupfen.' ) ) );
$unter = $p( array( 'post_title' => 'Zupfkreis Anfänger', 'post_parent' => $seite, 'post_content' => '<!-- wp:paragraph --><p>Siehe <a href="' . get_permalink( $seite ) . '">Zupfkreis</a></p><!-- /wp:paragraph -->' ) );
$nachr = $p( array( 'post_type' => 'post', 'post_title' => 'Zupfkreis sucht Leute', 'post_content' => 'Zupfkreis' ), array( 'ekg_seite' => $seite ) );
$zu    = $p( array( 'post_title' => 'Zupfkreis geheim', 'post_password' => 'x', 'post_content' => 'Geheimwort' ) );
$entw  = $p( array( 'post_title' => 'Zupfkreis Entwurf fremd', 'post_status' => 'draft' ) );
$verb  = $p( array( 'post_type' => 'veranstaltung', 'post_title' => 'Zupfkreis verborgen' ), array( 'ekg_beginn' => '2030-01-01T10:00', 'ekg_ausgeblendet' => true ) );
$pers  = $p( array( 'post_type' => 'person', 'post_title' => 'Zupfkreis Person' ) );
$eig   = $p( array( 'post_title' => 'Zupfkreis Entwurf eigen', 'post_status' => 'draft', 'post_author' => $frei ) );
[ $g, $t ] = $ruf( 'frei', 'website_ueberblick' );
$ok( $g && str_contains( $t, "[$seite] Zupfkreis" ) && str_contains( $t, "  - [$unter]" ) && str_contains( $t, "[$eig]" ) && ! preg_match( "/\[($zu|$entw|$verb|$pers)\]/", $t ), 'Überblick: Seitenbaum, Eigenes, nichts Verborgenes' );
[ $g, $t ] = $ruf( 'frei', 'inhalte_suchen', array( 'suche' => 'Zupfkreis' ) );
$ok( $g && 4 === substr_count( $t, "\n- " ) + 1 && ! preg_match( "/\[($zu|$entw|$verb|$pers)\]/", $t ), 'Suche: vier Treffer, nichts Verborgenes', $t );
$ok( 'Nichts gefunden.' === $ruf( 'frei', 'inhalte_suchen', array( 'suche' => 'Geheimwort' ) )[1], 'Passwortgeschütztes ist nicht zu finden' );
foreach ( array( $zu, $entw, $verb, $pers, $bild, 999999 ) as $id ) { $ok( ! $ruf( 'admin', 'inhalt_lesen', array( 'id' => $id ) )[0], "nicht lesbar, auch nicht für die Administration: $id" ); }
$lesen = static function ( string $wer, int $id ) use ( $ruf ): array { $t = $ruf( $wer, 'inhalt_lesen', array( 'id' => $id ) )[1]; return array( $t, preg_match( '/^stand: (\w+)$/m', $t, $x ) ? $x[1] : '' ); };
[ $t, $stand ] = $lesen( 'frei', $seite );
$ok( $stand && str_contains( $t, $text ) && str_contains( $t, "## Unterseiten\n- [$unter]" ) && str_contains( $t, "## Nachrichten zu dieser Seite\n- [$nachr]" ) && str_contains( $t, "## Hierher verlinken\n- [$unter]" ), 'Lesen mit Zusammenhängen', $t );
$ok( $ruf( 'frei', 'termine_lesen', array( 'von' => '2026-12-01', 'bis' => '2027-12-31' ) )[0] && ! $ruf( 'frei', 'termine_lesen', array( 'von' => 'morgen' ) )[0], 'Termine lesen' );

/* Ändern */
$vor = static fn( string $wer, array $a ): array => $ruf( $wer, 'aenderung_vorschlagen', $a + array( 'notiz' => 'Testnotiz' ) );
$ok( ! $vor( 'frei', array( 'id' => $seite, 'stand' => 'falsch', 'titel' => 'Neu' ) )[0], 'ohne gültigen Stand nicht' );
$ok( ! $vor( 'kita', array( 'id' => $seite, 'stand' => $lesen( 'kita', $seite )[1], 'titel' => 'Neu' ) )[0], 'nicht in fremden Bereichen' );
$ok( ! $vor( 'frei', array( 'id' => $seite, 'stand' => $stand, 'inhalt' => $text ) )[0] && ! ekg_offene_aenderung( $seite ), 'gleicher Text ist keine Änderung' );
foreach ( array( '<p>x</p><img src="https://example.org/a.jpg">', '<p>x <img src="https://example.org/a.jpg"></p>', '<script>alert(1)</script>', '<div>x</div>', "<!-- wp:image {\"id\":999} --><figure></figure><!-- /wp:image -->", '<!-- wp:core/embed {"url":"https://example.org"} /-->', '<!-- wp:gibt/esnicht /-->', '<!-- wp:html --><b>x</b><!-- /wp:html -->', '<!-- wp:paragraph {"align":"center"} --><p>a<iframe src="https://example.org/x"></iframe><iframe src="https://example.org/y"></iframe></p><!-- /wp:paragraph -->' ) as $boese ) {
	$ok( ! $vor( 'admin', array( 'id' => $seite, 'stand' => $stand, 'inhalt' => $boese ) )[0], 'abgelehnt, auch für die Administration: ' . $boese );
}
$ok( ! ekg_offene_aenderung( $seite ), 'nach Ablehnung bleibt nichts liegen' );
$mails = array();
[ $g, $t ] = $vor( 'admin', array( 'id' => $seite, 'stand' => $stand, 'ersetzungen' => array( array( 'alt' => 'am Dienstag', 'neu' => 'am „Mittwoch“ \\ 5 & mehr' ) ) ) );
$k = ekg_offene_aenderung( $seite );
$ok( $g && $k && 'pending' === $k->post_status && get_post( $seite )->post_content === $text, 'Administration: Vorschlag wartet, online bleibt die alte Fassung', $t );
$ok( $k && str_contains( $k->post_content, 'am „Mittwoch“ \\ 5 &amp; mehr' ) && str_contains( $k->post_content, $bblock ) && str_contains( $k->post_content, $rahmen ) && str_contains( $k->post_content, '<!-- wp:ekg/themenliste {"termine":3} /-->' ), 'alles andere ist unverändert', $k->post_content ?? '' );
$ok( array( 'post:post_content' ) === array_keys( ekg_aenderung_unterschiede( $k->ID ) ), 'nur der Text gilt als geändert' );
$ok( 1 <= count( $mails ) && in_array( 'claude-frei@example.org', array_map( static fn( $m ) => $m['to'], $mails ), true ) && str_starts_with( $mails[0]['subject'], 'Zur Freigabe' ), 'Mail an die Zuständigen' );
wp_set_current_user( $frei );
$e = array_values( array_filter( ekg_freigaben(), static fn( $x ) => $x['id'] === $k->ID ) );
$ok( $e && str_contains( $e[0]['hinweis'], 'Mit Claude verfasst: Testnotiz' ), 'Liste „Zur Freigabe“ nennt Claude und die Notiz' );
[ $t, $stand2 ] = $lesen( 'frei', $seite );
$ok( ! str_contains( $t, 'Mittwoch' ) && str_contains( $t, 'Jemand anderes' ) && ! $vor( 'frei', array( 'id' => $seite, 'stand' => $stand2, 'titel' => 'Neu' ) )[0], 'fremder Vorschlag wird nicht gezeigt und nicht überschrieben' );
[ $t, $stand2 ] = $lesen( 'admin', $seite );
$ok( str_contains( $t, 'Mittwoch' ), 'der eigene Vorschlag lässt sich weiterbearbeiten' );
update_post_meta( $k->ID, '_edit_lock', time() . ':' . $admin );
$ok( ! $vor( 'admin', array( 'id' => $seite, 'stand' => $stand2, 'auszug' => 'Kurz.' ) )[0], 'nicht, solange er im Editor offen ist' );
delete_post_meta( $k->ID, '_edit_lock' );
$mails = array();
$ok( $vor( 'admin', array( 'id' => $seite, 'stand' => $stand2, 'auszug' => 'Kurz.', 'titel' => 'Zupfkreis neu' ) )[0] && ekg_offene_aenderung( $seite )->ID === $k->ID && ! $mails, 'Ergänzung im selben Vorschlag, ohne weitere Mail' );
wp_set_current_user( $frei );
$ok( ekg_aenderung_uebernehmen( $k->ID ) && 'Zupfkreis neu' === get_post( $seite )->post_title && str_contains( get_post( $seite )->post_content, 'Mittwoch' ) && 'Kurz.' === get_post( $seite )->post_excerpt && ! metadata_exists( 'post', $seite, '_ekg_claude' ), 'Freigeben übernimmt alles' );
wp_delete_post( $k->ID, true );
[ , $stand ] = $lesen( 'frei', $eig );
$ok( $vor( 'frei', array( 'id' => $eig, 'stand' => $stand, 'inhalt' => '<p>Jetzt mit Text</p>' ) )[0] && 'pending' === get_post_status( $eig ), 'eigener Entwurf wird eingereicht, nicht veröffentlicht' );
$ohne = wp_insert_attachment( array( 'post_title' => 'Ohne', 'post_mime_type' => 'image/jpeg' ), 'claude-ohne.jpg' );
update_post_meta( $unter, '_thumbnail_id', $ohne );
[ $g, $t ] = $vor( 'frei', array( 'id' => $unter, 'stand' => $lesen( 'frei', $unter )[1], 'titel' => 'Neu' ) );
$ok( ! $g && str_contains( $t, 'Copyright' ) && ! ekg_offene_aenderung( $unter ), 'fehlendes Copyright wird genannt', $t );
wp_delete_attachment( $ohne, true );

/* Anlegen */
$anl = static function ( string $wer, array $a ) use ( $ruf, &$weg ): array { [ $g, $t ] = $ruf( $wer, 'inhalt_anlegen', $a + array( 'notiz' => 'Testnotiz' ) ); $id = preg_match( '/als \[(\d+)\]/', $t, $x ) ? (int) $x[1] : 0; if ( $id ) { $weg[] = $id; } return array( $g, $t, $id ); };
$html = '<h1>Groß</h1>Lose <strong>Worte</strong><p style="color:red" onclick="x()">Mit <a href="javascript:alert(1)" onclick="y()">Link</a> &amp; <em>Betonung</em></p><h3>Klein</h3><ul><li>Eins<ul><li>Eins a</li></ul></li><li><p>Zwei</p></li></ul><ol><li>Drei</li></ol><blockquote><p>Zitat</p></blockquote><table><tr><th>Tag</th><th>Zeit</th></tr><tr><td>Mo</td><td>10</td></tr></table><hr>';
$mails = array();
[ $g, $t, $id ] = $anl( 'admin', array( 'art' => 'nachricht', 'titel' => 'Zupf & Klang', 'inhalt' => $html, 'auszug' => 'Kurz', 'gehoert_zu_seiten' => array( $seite ) ) );
$neu_p = get_post( $id );
$ok( $g && 'pending' === $neu_p->post_status && $admin === (int) $neu_p->post_author && array( (string) $seite ) === get_post_meta( $id, 'ekg_seite' ), 'neue Nachricht wartet auf Freigabe', $t );
$ok( ! preg_match( '/javascript|onclick|style=|<h1|wp:freeform/', $neu_p->post_content ) && ! array_diff( array( 'core/heading', 'core/paragraph', 'core/list', 'core/quote', 'core/table', 'core/separator' ), ekg_claude_blocknamen( parse_blocks( $neu_p->post_content ) ) ), 'daraus werden saubere Blöcke', $neu_p->post_content );
$ok( ! $anl( 'admin', array( 'art' => 'nachricht', 'titel' => 'Zupf & Klang', 'inhalt' => '<p>x</p>' ) )[0], 'kein doppelter Entwurf' );
$ok( ! $anl( 'kita', array( 'art' => 'nachricht', 'titel' => 'Fremd', 'inhalt' => '<p>x</p>', 'bereich' => EKG_HAUPTBEREICH ) )[0], 'nicht in fremden Bereichen anlegen' );
[ , , $id ] = $anl( 'kita', array( 'art' => 'nachricht', 'titel' => 'Zupf Kita', 'inhalt' => '<p>x</p>' ) );
$ok( array( array_key_first( ekg_weitere_bereiche() ) ) === ekg_bereiche_des_inhalts( $id ), 'Vorgabe ist der eigene Bereich' );
[ $g, $t, $id ] = $anl( 'frei', array( 'art' => 'seite', 'titel' => 'Zupf Unterseite', 'inhalt' => '<p>x</p>', 'uebergeordnete_seite' => $seite ) );
$ok( $g && $seite === get_post( $id )->post_parent && 'pending' === get_post_status( $id ), 'neue Unterseite', $t );
$ok( ! $anl( 'frei', array( 'art' => 'termin', 'titel' => 'Zupf ohne Zeit', 'inhalt' => '<p>x</p>' ) )[0] && ! $anl( 'frei', array( 'art' => 'termin', 'titel' => 'Zupf 30. Februar', 'inhalt' => '<p>x</p>', 'termin' => array( 'beginn' => '2027-02-30T10:00' ) ) )[0] && ! $anl( 'frei', array( 'art' => 'termin', 'titel' => 'Zupf rückwärts', 'inhalt' => '<p>x</p>', 'termin' => array( 'beginn' => '2027-02-20T10:00', 'ende' => '2027-02-20T09:00' ) ) )[0], 'Termine brauchen gültige Zeiten' );
$raum = (string) get_terms( array( 'taxonomy' => 'raum', 'hide_empty' => false, 'fields' => 'slugs' ) )[0];
$zeit = array( 'beginn' => '2027-02-20T10:00', 'ende' => '2027-02-20T11:00', 'raum' => $raum );
[ $g, $t, $id ] = $anl( 'frei', array( 'art' => 'termin', 'titel' => 'Zupf Konzert', 'inhalt' => '<p>x</p>', 'terminart' => 'konzert', 'termin' => $zeit ) );
$ok( $g && '2027-02-20T10:00' === get_post_meta( $id, 'ekg_beginn', true ) && has_term( $raum, 'raum', $id ) && has_term( 'konzert', 'terminart', $id ) && ! str_contains( $t, 'belegt' ), 'neuer Termin mit Zeit, Raum und Art', $t );
wp_set_current_user( $admin ); wp_publish_post( $id );
$ok( str_contains( $anl( 'frei', array( 'art' => 'termin', 'titel' => 'Zupf Doppelt', 'inhalt' => '<p>x</p>', 'termin' => $zeit ) )[1], 'belegt' ), 'belegter Raum wird gemeldet' );
[ $g, $t ] = $vor( 'frei', array( 'id' => $id, 'stand' => $lesen( 'frei', $id )[1], 'termin' => array( 'ort' => 'Rathausplatz', 'ende' => '2027-02-20T12:00' ) ) );
$ok( $g && '2027-02-20T11:00' === get_post_meta( $id, 'ekg_ende', true ) && '2027-02-20T12:00' === get_post_meta( ekg_offene_aenderung( $id )->ID, 'ekg_ende', true ) && ! has_term( '', 'raum', ekg_offene_aenderung( $id )->ID ) && has_term( $raum, 'raum', $id ), 'Zeit ändern nur als Vorschlag', $t );

/* Angaben */
$kita_b = array_key_first( ekg_weitere_bereiche() );
$aend   = static function ( string $wer, int $id, array $a ) use ( $vor, $lesen ): array { return $vor( $wer, array( 'id' => $id, 'stand' => $lesen( $wer, $id )[1] ) + $a ); };
$frei_g = static function ( int $id ) use ( $frei ): void { wp_set_current_user( $frei ); $k = ekg_offene_aenderung( $id ); if ( $k ) { ekg_aenderung_uebernehmen( $k->ID ); wp_delete_post( $k->ID, true ); } };
$kat    = (int) get_term_by( 'slug', 'stellenangebot', 'category' )->term_id;
$zweite = $p( array( 'post_title' => 'Zupfkreis zweite Seite' ) );
[ $g, $t ] = $aend( 'frei', $nachr, array( 'kategorien' => array( 'stellenangebot' ), 'sichtbar_bis' => '2030-03-31', 'hervorheben_bis' => '2030-02-01', 'gehoert_zu_seiten' => array( $seite, $zweite ), 'auch_in' => array( $kita_b ) ) );
$k = ekg_offene_aenderung( $nachr );
$ok( $g && $k && ! has_category( $kat, $nachr ) && has_category( $kat, $k->ID ) && '' === get_post_meta( $nachr, 'ekg_sichtbar_bis', true ), 'Angaben ohne Textänderung nur als Vorschlag', $t );
$ok( $k && array( 'meta:ekg_auch_in', 'meta:ekg_hervorheben_bis', 'meta:ekg_seite', 'meta:ekg_sichtbar_bis', 'tax:category' ) === ( static function ( $u ) { sort( $u ); return $u; } )( array_keys( ekg_aenderung_unterschiede( $k->ID ) ) ), 'nur die genannten Angaben gelten als geändert', $k ? array_keys( ekg_aenderung_unterschiede( $k->ID ) ) : '' );
$t = $lesen( 'frei', $nachr )[0];
$ok( str_contains( $t, '- kategorien: stellenangebot' ) && str_contains( $t, '- sichtbar_bis: 2030-03-31' ) && str_contains( $t, "$zweite (Zupfkreis zweite Seite)" ) && str_contains( $t, "- auch_in: $kita_b" ), 'Lesen zeigt die Angaben des Vorschlags', $t );
$ok( '' === ekg_angabe_lesbar( 'meta:ekg_sichtbar_bis', array() )[1] && str_contains( ekg_angabe_lesbar( 'meta:ekg_sichtbar_bis', array( '2030-03-31' ) )[1], '2030' ), 'leeres Datum bleibt im Vergleich leer', ekg_angabe_lesbar( 'meta:ekg_sichtbar_bis', array() ) );
$frei_g( $nachr );
$ok( array( $kat ) === wp_get_post_categories( $nachr ) && '2030-03-31' === get_post_meta( $nachr, 'ekg_sichtbar_bis', true ) && 2 === count( get_post_meta( $nachr, 'ekg_seite' ) ) && in_array( $nachr, wp_list_pluck( ekg_offene_stellen(), 'ID' ), true ), 'Freigeben übernimmt die Angaben, die Stelle erscheint im Streifen' );
$ok( ! $aend( 'frei', $nachr, array( 'kategorien' => array( 'stellenangebot' ), 'sichtbar_bis' => '2030-03-31' ) )[0] && ! ekg_offene_aenderung( $nachr ), 'gleiche Angaben sind keine Änderung' );
foreach ( array( 'unbekannte Kategorie' => array( 'kategorien' => array( 'gibt-es-nicht' ) ), 'Tag gibt es nicht' => array( 'sichtbar_bis' => '2030-02-30' ), 'geschützte Seite' => array( 'gehoert_zu_seiten' => array( $zu ) ), 'Nachricht statt Seite' => array( 'gehoert_zu_seiten' => array( $nachr ) ), 'falsche Art' => array( 'uebergeordnete_seite' => $seite ), 'Termin bei Nachricht' => array( 'termin' => array( 'ort' => 'x' ) ), 'ohne Bereich' => array( 'bereich' => '' ) ) as $was => $a ) { $ok( ! $aend( 'admin', $nachr, $a )[0] && ! ekg_offene_aenderung( $nachr ), "Angabe abgelehnt: $was" ); }
$ok( ! $aend( 'frei', $nachr, array( 'bereich' => $kita_b ) )[0], 'nicht in fremde Bereiche verschieben' );
$alt_stand = $lesen( 'frei', $nachr )[1]; update_post_meta( $nachr, 'ekg_sichtbar_bis', '2030-04-30' );
$ok( ! $vor( 'frei', array( 'id' => $nachr, 'stand' => $alt_stand, 'sichtbar_bis' => '' ) )[0], 'inzwischen geänderte Angaben werden nicht überschrieben' );
$ok( $aend( 'admin', $nachr, array( 'bereich' => $kita_b, 'kategorien' => array(), 'sichtbar_bis' => '', 'gehoert_zu_seiten' => array(), 'auch_in' => array() ) )[0], 'Angaben leeren und Bereich wechseln' );
$frei_g( $nachr );
$ok( array( $kita_b ) === ekg_bereiche_des_inhalts( $nachr ) && ! has_category( $kat, $nachr ) && '' === get_post_meta( $nachr, 'ekg_sichtbar_bis', true ) && ! array_filter( get_post_meta( $nachr, 'ekg_seite' ) ) && ! array_filter( get_post_meta( $nachr, 'ekg_auch_in' ) ), 'geleert und verschoben' );
$ok( ! $aend( 'admin', $seite, array( 'uebergeordnete_seite' => $unter ) )[0] && ! $aend( 'admin', $seite, array( 'uebergeordnete_seite' => $seite ) )[0] && ! $aend( 'admin', $unter, array( 'bereich' => $kita_b ) )[0], 'Seitenbaum bleibt stimmig' );
[ $g, $t ] = $aend( 'frei', $unter, array( 'uebergeordnete_seite' => $zweite, 'reihenfolge' => 7 ) );
$ok( $g && $seite === get_post( $unter )->post_parent, 'Seite verschieben nur als Vorschlag', $t );
$frei_g( $unter );
$ok( $zweite === get_post( $unter )->post_parent && 7 === get_post( $unter )->menu_order, 'nach der Freigabe verschoben' );
[ $g, $t ] = $aend( 'frei', $unter, array( 'uebergeordnete_seite' => 0 ) ); $frei_g( $unter );
$ok( $g && 0 === get_post( $unter )->post_parent, 'auf die oberste Ebene', $t );

/* Angaben zum Termin */
$tid = $p( array( 'post_type' => 'veranstaltung', 'post_title' => 'Zupf Treff' ), array( 'ekg_beginn' => '2030-01-08T19:00', 'ekg_ende' => '2030-01-08T20:00', 'ekg_ort' => 'Rathausplatz', 'ekg_strasse' => 'Marktweg 1', 'ekg_prediger' => 'Geheimname', 'ekg_prediger_zeigen' => false ) );
$t = $lesen( 'frei', $tid )[0];
$ok( ! str_contains( $t, 'Geheimname' ) && str_contains( $t, '- predigt: eingetragen' ) && str_contains( $t, '- namen_zeigen: nein' ), 'verborgene Namen liest Claude nicht', $t );
[ $g, $t ] = $aend( 'frei', $tid, array( 'terminart' => array( 'gruppe' ), 'termin' => array( 'wiederholung' => 'FREQ=WEEKLY;BYDAY=TU;UNTIL=20300212', 'faellt_aus' => array( '2030-01-22', '2030-01-15' ), 'ort' => 'Seewiese', 'stadt' => 'Musterstadt', 'besonders' => true, 'weitere_musik' => 'Violine', 'abendmahl' => true ) ) );
$ok( $g && str_contains( $t, 'jeden Dienstag' ) && '' === (string) get_post_meta( $tid, 'ekg_serie', true ), 'Wiederholung vorschlagen, Claude nennt die nächsten Tage', $t );
$frei_g( $tid ); $m = static fn( string $f ): string => (string) get_post_meta( $tid, $f, true );
$ok( 'FREQ=WEEKLY;BYDAY=TU;UNTIL=20300212' === $m( 'ekg_serie' ) && '2030-01-15,2030-01-22' === $m( 'ekg_serie_ausfall' ) && 'Seewiese' === $m( 'ekg_ort' ) && '' === $m( 'ekg_strasse' ) && 'Musterstadt' === $m( 'ekg_stadt' ) && '1' === $m( 'ekg_besonders' ) && '1' === $m( 'ekg_abendmahl' ) && 'Violine' === $m( 'ekg_musik' ) && 'Geheimname' === $m( 'ekg_prediger' ) && '' === $m( 'ekg_prediger_zeigen' ) && has_term( 'gruppe', 'terminart', $tid ), 'Freigeben übernimmt alle Angaben zum Termin', get_post_meta( $tid ) );
foreach ( array( 'FREQ=WEEKLY;BYSETPOS=1', 'jeden Dienstag', 'FREQ=WEEKLY;BYDAY=XX', 'FREQ=DAILY;UNTIL=20290101', 'FREQ=DAILY;COUNT=3;UNTIL=20300201' ) as $regel ) { $ok( ! $aend( 'frei', $tid, array( 'termin' => array( 'wiederholung' => $regel ) ) )[0], "Wiederholung abgelehnt: $regel" ); }
$ok( ! $aend( 'frei', $tid, array( 'termin' => array( 'faellt_aus' => array( '2030-02-30' ) ) ) )[0] && ! $aend( 'frei', $tid, array( 'termin' => array( 'raum' => array( $raum ), 'ort' => 'x' ) ) )[0], 'falscher Tag, Raum und Ort zugleich' );
[ $g, $t ] = $aend( 'frei', $tid, array( 'termin' => array( 'raum' => array( $raum ), 'wiederholung' => '', 'besonders' => false, 'ende' => '', 'abgesagt' => true ) ) ); $frei_g( $tid );
$ok( $g && has_term( $raum, 'raum', $tid ) && '' === $m( 'ekg_ort' ) . $m( 'ekg_stadt' ) . $m( 'ekg_serie' ) . $m( 'ekg_serie_ausfall' ) . $m( 'ekg_besonders' ) . $m( 'ekg_ende' ) && '1' === $m( 'ekg_abgesagt' ), 'Raum ersetzt Ort und Adresse, Leeren geht', $t );
$ct = (int) ( get_posts( array( 'post_type' => 'veranstaltung', 'numberposts' => 1, 'fields' => 'ids', 'meta_query' => array( array( 'key' => 'ekg_ct_id', 'value' => '', 'compare' => '!=' ) ) ) )[0] ?? 0 );
if ( $ct ) {
	$ok( ! $aend( 'frei', $ct, array( 'termin' => array( 'beginn' => '2030-01-01T10:00' ) ) )[0] && ! $aend( 'frei', $ct, array( 'termin' => array( 'wiederholung' => 'FREQ=DAILY' ) ) )[0] && ! ekg_offene_aenderung( $ct ), 'Zeiten aus ChurchTools bleiben gesperrt' );
	[ $g, $t ] = $aend( 'frei', $ct, array( 'termin' => array( 'weitere_musik' => 'Zupfkreis' ) ) );
	$k = ekg_offene_aenderung( $ct ); $ok( $g && $k && array( 'meta:ekg_musik' ) === array_keys( ekg_aenderung_unterschiede( $k->ID ) ), 'andere Angaben eines Gottesdienstes gehen', $t );
	if ( $k ) { wp_delete_post( $k->ID, true ); }
}
[ $g, $t, $aid ] = $anl( 'frei', array( 'art' => 'nachricht', 'titel' => 'Zupf Stelle', 'inhalt' => '<p>x</p>', 'kategorien' => array( 'stellenangebot' ), 'sichtbar_bis' => '2030-05-01' ) );
$ok( $g && has_category( $kat, $aid ) && '2030-05-01' === get_post_meta( $aid, 'ekg_sichtbar_bis', true ) && 'pending' === get_post_status( $aid ), 'neue Nachricht gleich mit Kategorie und Frist', $t );
[ $g, $t, $aid ] = $anl( 'frei', array( 'art' => 'termin', 'titel' => 'Zupf Reihe', 'inhalt' => '<p>x</p>', 'gottesdienstform' => array( 'taufe' ), 'termin' => array( 'beginn' => '2030-01-06T10:00', 'wiederholung' => 'FREQ=MONTHLY;BYDAY=1SU', 'namen_zeigen' => false, 'predigt' => 'Test' ) ) );
$ok( $g && 'FREQ=MONTHLY;BYDAY=1SU' === get_post_meta( $aid, 'ekg_serie', true ) && has_term( 'taufe', 'gottesdiensttyp', $aid ) && ! get_post_meta( $aid, 'ekg_prediger_zeigen', true ), 'neuer Termin mit Wiederholung', $t );

/* Startseiten-Boxen */
$ba  = array( 'art' => 'startbox', 'titel' => 'Zupf Box', 'inhalt' => '<p>Herzlich willkommen.</p>' );
$bs  = array( 'zeigen_bis' => '2030-01-06', 'gottesdienste_von' => '2030-01-01', 'gottesdienste_bis' => '2030-01-06' );
foreach ( array( 'ohne „zeigen_bis“' => array(), 'Tag gibt es nicht' => array( 'zeigen_bis' => '2030-02-30' ), 'Knopf ohne Ziel' => $bs + array( 'knopf_text' => 'Los' ), 'unerlaubtes Ziel' => $bs + array( 'knopf_text' => 'Los', 'knopf_ziel' => 'javascript:alert(1)' ), 'Ende vor Anfang' => $bs + array( 'zeigen_von' => '2030-02-01' ) ) as $was => $x ) { $ok( ! $anl( 'admin', $ba + array( 'startbox' => $x ) )[0], "Box abgelehnt: $was" ); }
$ok( ! $anl( 'kita', $ba + array( 'startbox' => $bs ) )[0] && ! $anl( 'admin', $ba + array( 'startbox' => $bs, 'auszug' => 'x' ) )[0] && ! $anl( 'admin', array( 'art' => 'nachricht', 'startbox' => $bs, 'titel' => 'Zupf Falsch' ) + $ba )[0], 'Box nicht für andere Bereiche, „startbox“ nur bei Boxen' );
[ $g, $t, $bid ] = $anl( 'frei', $ba + array( 'startbox' => $bs ) );
$ok( $g && 'pending' === get_post_status( $bid ) && 'ekg_startbox' === get_post_type( $bid ) && '2030-01-06' === get_post_meta( $bid, 'ekg_box_bis', true ) && '2030-01-01' === get_post_meta( $bid, 'ekg_box_gd_von', true ) && str_contains( $t, 'startbox=' . $bid ), 'neue Box wartet auf Freigabe', $t );
wp_set_current_user( $frei );
$ok( ! in_array( $bid, wp_list_pluck( ekg_startboxen(), 'ID' ), true ), 'eingereichte Box steht nicht auf der Startseite' );
wp_set_current_user( $admin ); wp_publish_post( $bid );
$ok( in_array( $bid, wp_list_pluck( ekg_startboxen(), 'ID' ), true ) && str_contains( $ruf( 'frei', 'website_ueberblick' )[1], "[$bid] Zupf Box" ) && ! str_contains( $ruf( 'kita', 'website_ueberblick' )[1], "[$bid]" ) && ! $ruf( 'kita', 'inhalt_lesen', array( 'id' => $bid ) )[0], 'freigegebene Box steht da, andere Bereiche lesen sie nicht' );
[ $t, $stand ] = $lesen( 'frei', $bid );
$ok( str_contains( $t, 'zeigen_bis: 2030-01-06' ), 'Lesen zeigt die Angaben', $t );
$ok( ! $vor( 'frei', array( 'id' => $bid, 'stand' => $stand, 'startbox' => array( 'zeigen_bis' => '' ) ) )[0] && ! ekg_offene_aenderung( $bid ), '„zeigen_bis“ lässt sich nicht leeren' );
[ $g, $t ] = $vor( 'frei', array( 'id' => $bid, 'stand' => $stand, 'startbox' => array( 'zeigen_bis' => '2030-01-10', 'gottesdienste_von' => '', 'gottesdienste_bis' => '' ) ) );
$k = ekg_offene_aenderung( $bid );
$ok( $g && $k && '2030-01-06' === get_post_meta( $bid, 'ekg_box_bis', true ) && '2030-01-10' === get_post_meta( $k->ID, 'ekg_box_bis', true ), 'Box ändern nur als Vorschlag', $t );
wp_set_current_user( $frei );
$ok( $k && ekg_aenderung_uebernehmen( $k->ID ) && '2030-01-10' === get_post_meta( $bid, 'ekg_box_bis', true ) && '' === (string) get_post_meta( $bid, 'ekg_box_gd_von', true ), 'Freigeben übernimmt die Angaben' );
if ( $k ) { wp_delete_post( $k->ID, true ); }
wp_delete_post( $bid, true );
/* Gemeindebriefe */
$pdf = wp_insert_attachment( array( 'post_title' => 'Zupf Heft', 'post_mime_type' => 'application/pdf' ), 'zupf-heft.pdf' );
$gid = $p( array( 'post_type' => 'gemeindebrief', 'post_title' => 'Zupf Gemeindebrief', 'post_content' => "<!-- wp:paragraph -->\n<p>Zupfen wir viel-Name leicht mehr.</p>\n<!-- /wp:paragraph -->" ), array( 'ekg_ausgabe' => '2097-12', 'ekg_heft' => '1/2098', 'ekg_pdf' => $pdf ) );
wp_set_object_terms( $gid, EKG_HAUPTBEREICH, 'bereich' );
$ok( str_contains( $ruf( 'frei', 'website_ueberblick' )[1], "[$gid] Zupf Gemeindebrief" ) && str_contains( $ruf( 'frei', 'inhalte_suchen', array( 'suche' => 'Zupfen', 'art' => 'gemeindebrief' ) )[1], "[$gid]" ), 'Gemeindebrief im Überblick und in der Suche' );
[ $t, $stand ] = $lesen( 'frei', $gid );
$ok( $stand && str_contains( $t, 'Ausgabe: 2097-12, Heft 1/2098. PDF: ' . wp_get_attachment_url( $pdf ) ) && ! str_contains( $t, '## Auszug' ), 'Gemeindebrief lesen, mit PDF', $t );
$besser = array( 'ersetzungen' => array( array( 'alt' => 'viel-Name leicht', 'neu' => 'vielleicht' ) ) );
$ok( ! $vor( 'kita', array( 'id' => $gid, 'stand' => $stand ) + $besser )[0] && ! $vor( 'frei', array( 'id' => $gid, 'stand' => $stand, 'auszug' => 'x' ) )[0] && ! $anl( 'admin', array( 'art' => 'gemeindebrief', 'titel' => 'Zupf Neu', 'inhalt' => '<p>x</p>' ) )[0] && ! ekg_offene_aenderung( $gid ), 'nicht aus anderen Bereichen, kein Auszug, keine neue Ausgabe' );
[ $g, $t ] = $vor( 'frei', array( 'id' => $gid, 'stand' => $stand ) + $besser );
$k = ekg_offene_aenderung( $gid );
$ok( $g && $k && 'pending' === $k->post_status && str_contains( $k->post_content, 'wir vielleicht mehr' ) && str_contains( get_post( $gid )->post_content, 'viel-Name' ) && array( 'post:post_content' ) === array_keys( ekg_aenderung_unterschiede( $k->ID ) ), 'Gemeindebrief ändern nur als Vorschlag', $t );
wp_set_current_user( $frei );
$ok( $k && ekg_aenderung_uebernehmen( $k->ID ) && str_contains( get_post( $gid )->post_content, 'wir vielleicht mehr' ) && '2097-12' === get_post_meta( $gid, 'ekg_ausgabe', true ) && $pdf === (int) get_post_meta( $gid, 'ekg_pdf', true ), 'Freigeben übernimmt den Text, Ausgabe und PDF bleiben' );
if ( $k ) { wp_delete_post( $k->ID, true ); }
$ok( ! $aend( 'frei', $gid, array( 'heft' => 'drei' ) )[0] && ! $aend( 'frei', $gid, array( 'ausgabe' => '' ) )[0] && $aend( 'frei', $gid, array( 'heft' => '2/2098', 'zeitraum' => 'Januar bis März' ) )[0], 'Heftnummer und Monate ändern' ); $frei_g( $gid );
$ok( '2/2098' === get_post_meta( $gid, 'ekg_heft', true ) && 'Januar bis März' === get_post_meta( $gid, 'ekg_zeitraum', true ), 'Freigeben übernimmt Heftnummer und Monate' );
wp_delete_post( $gid, true ); wp_delete_attachment( $pdf, true );

$ok( ! array_filter( $weg, static fn( $i ) => get_post( $i ) && 'publish' === get_post_status( $i ) && get_post_meta( $i, '_ekg_claude', true ) && $i !== $id ), 'nichts davon ist von selbst online gegangen' );

wp_set_current_user( $admin );
foreach ( $weg as $i ) { $o = ekg_offene_aenderung( $i ); if ( $o ) { wp_delete_post( $o->ID, true ); } wp_delete_post( $i, true ); }
foreach ( array( $admin, $frei, $kita, $red ) as $i ) { wp_delete_user( $i ); }
echo $n - $f, " von $n Prüfungen bestanden\n";
exit( $f ? 1 : 0 );
