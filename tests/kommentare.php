<?php
/** Kommentare sind überall aus, Notizen im Editor gehen weiter. Nach demo.php: wp eval-file tests/kommentare.php (Webserver muss laufen). Räumt hinter sich auf. */
$n = $f = 0;
$ok = static function ( bool $gut, string $was, $ist = null ) use ( &$n, &$f ): void { ++$n; if ( ! $gut ) { ++$f; echo 'FEHLER ', $was, null === $ist ? '' : ' | ist: ' . wp_json_encode( $ist, JSON_UNESCAPED_UNICODE ), "\n"; } };
wp_set_current_user( 1 );
$vorher = (int) $GLOBALS['wpdb']->get_var( "SELECT COUNT(*) FROM {$GLOBALS['wpdb']->comments}" );
$weg = array();
foreach ( array( 'post', 'page', 'veranstaltung' ) as $typ ) { $weg[ $typ ] = wp_insert_post( array( 'post_type' => $typ, 'post_title' => 'Test Kommentare', 'post_content' => 'x', 'post_status' => 'publish', 'comment_status' => 'open', 'ping_status' => 'open' ) ); }
$weg['attachment'] = wp_insert_attachment( array( 'post_title' => 'Test Kommentare', 'post_mime_type' => 'image/jpeg', 'post_status' => 'inherit', 'comment_status' => 'open' ), '2026/12/kommentare.jpg' );
$hol = static function ( string $weg, array $mehr = array() ): array { $r = wp_remote_request( str_starts_with( $weg, 'http' ) ? $weg : home_url( $weg ), $mehr + array( 'redirection' => 0, 'timeout' => 30 ) ); return array( (int) wp_remote_retrieve_response_code( $r ), (string) wp_remote_retrieve_header( $r, 'location' ), (string) wp_remote_retrieve_body( $r ) ); };

$ok( ! array_filter( get_post_types(), static fn( $t ) => post_type_supports( $t, 'comments' ) || post_type_supports( $t, 'trackbacks' ) ), 'keine Inhaltsart unterstützt Kommentare' );
foreach ( $weg as $typ => $id ) {
	$ok( 'open' === get_post( $id )->comment_status, "$typ: gespeicherter Wert bleibt unverändert", get_post( $id )->comment_status );
	$ok( ! comments_open( $id ) && ! pings_open( $id ), "$typ: geschlossen" );
	$r = $hol( '/wp-comments-post.php', array( 'method' => 'POST', 'body' => array( 'comment_post_ID' => $id, 'comment' => 'Hallo ' . $typ, 'author' => 'Test', 'email' => 'test@example.org' ) ) );
	$ok( 403 === $r[0], "$typ: Absenden abgelehnt", array( $r[0], substr( wp_strip_all_tags( $r[2] ), 0, 200 ) ) );
}

/* Schnittstellen */
$r = $hol( rest_url( 'wp/v2/comments' ) ); $ok( 404 === $r[0], 'ohne Anmeldung keine Schnittstelle', $r[0] );
$rest = static function ( array $p ): int { $a = new WP_REST_Request( 'POST', '/wp/v2/comments' ); $a->set_body_params( $p ); return rest_do_request( $a )->get_status(); };
$s = $rest( array( 'post' => $weg['post'], 'content' => 'Kommentar' ) ); $ok( 403 === $s, 'auch angemeldet kein Kommentar', $s );
$s = $rest( array( 'post' => $weg['post'], 'content' => 'Notiz', 'type' => 'note' ) ); $ok( 201 === $s, 'Notiz im Editor geht', $s );
$r = $hol( '/xmlrpc.php', array( 'method' => 'POST', 'headers' => array( 'Content-Type' => 'text/xml' ), 'body' => '<?xml version="1.0"?><methodCall><methodName>system.listMethods</methodName><params></params></methodCall>' ) );
$ok( str_contains( $r[2], 'wp.getPosts' ) && ! str_contains( $r[2], 'pingback.ping' ) && ! str_contains( $r[2], 'wp.newComment' ), 'XML-RPC ohne Kommentare und Pingbacks', substr( $r[2], 0, 200 ) );

/* Feeds */
$r = $hol( '/comments/feed/' ); $ok( 301 === $r[0] && home_url( '/' ) === $r[1], 'Kommentar-Feed führt zur Startseite', array_slice( $r, 0, 2 ) );
$link = get_permalink( $weg['post'] ); $r = $hol( trailingslashit( $link ) . 'feed/' ); $ok( 301 === $r[0] && $link === $r[1], 'Feed einer Nachricht führt zur Nachricht', array_slice( $r, 0, 2 ) );
$r = $hol( '/feed/' ); $ok( 200 === $r[0] && str_contains( $r[2], '<rss' ), 'Feed der Nachrichten bleibt', $r[0] );
$r = $hol( $link ); $ok( 200 === $r[0] && ! str_contains( $r[2], 'comments/feed' ) && ! str_contains( $r[2], 'wp-comments-post' ), 'Seite ohne Formular und Verweis', $r[0] );

foreach ( $weg as $id ) { wp_delete_post( $id, true ); }
$nachher = (int) $GLOBALS['wpdb']->get_var( "SELECT COUNT(*) FROM {$GLOBALS['wpdb']->comments}" );
$ok( $vorher === $nachher, 'nichts gespeichert', array( $vorher, $nachher ) );
echo $f ? "$f von $n Prüfungen gescheitert\n" : "alle $n Prüfungen bestanden\n";
