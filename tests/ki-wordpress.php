<?php
/** KI-Hilfen im Editor: das WordPress-Plugin „AI“ mit dem Zugang der Gemeinde, Cloudflare ist nachgebaut. Braucht das Plugin „AI“ (wp plugin install ai --activate). wp eval-file tests/ki-wordpress.php, nur im Test-WordPress. */
$f = 0; $ok = static function ( $g, string $w, $i = '' ) use ( &$f ): void { if ( ! $g ) { ++$f; } echo $g ? 'ok     ' : 'FEHLER ', $w, $g ? '' : ' ' . wp_json_encode( $i, JSON_UNESCAPED_UNICODE ), "\n"; };
$hilfen = array( 'title-generation', 'excerpt-generation', 'summarization' );
if ( ! defined( 'WPAI_VERSION' ) ) { exit( "Das Plugin „AI“ fehlt.\n" ); }
if ( ! wp_has_ability( 'ai/title-generation' ) ) {   // Die Funktionen melden sich beim Laden an, deshalb einschalten und neu starten
	foreach ( $hilfen as $h ) { update_option( "wpai_feature_{$h}_enabled", true ); }
	exit( "Titel, Auszug und Zusammenfassung sind jetzt eingeschaltet. Bitte noch einmal starten.\n" );
}
$alt = array(); foreach ( array( 'ekg_ki', 'ekg_ki_verbrauch' ) as $o ) { $alt[ $o ] = get_option( $o ); delete_option( $o ); }
$z = array( 'ki' => 'gut', 'anfragen' => array() );
add_filter( 'pre_wp_mail', '__return_true' );
add_filter( 'pre_http_request', static function ( $x, $arg, $url ) use ( &$z ) {
	$r = static fn( $d, $c = 200 ) => array( 'headers' => array(), 'body' => wp_json_encode( $d ), 'response' => array( 'code' => $c, 'message' => '' ), 'cookies' => array(), 'filename' => null );
	$z['anfragen'][] = array( 'url' => $url, 'kopf' => $arg['headers'] ?? array(), 'd' => json_decode( (string) $arg['body'], true ) );
	return 'leer' === $z['ki'] ? $r( array( 'errors' => array( array( 'code' => 4006, 'message' => 'daily free allocation' ) ) ), 429 ) : $r( array( 'result' => array( 'response' => 'Kleidersammlung für Bethel', 'usage' => array( 'prompt_tokens' => 1000, 'completion_tokens' => 1000 ) ) ) );
}, 10, 3 );
$admin = get_users( array( 'role' => 'administrator', 'number' => 1 ) )[0]->ID; wp_set_current_user( $admin );
$id = wp_insert_post( array( 'post_title' => 'KI-Test', 'post_author' => $admin, 'post_content' => '<!-- wp:paragraph --><p>' . str_repeat( 'Vom 11. bis 16. Januar sammeln wir Kleider für Bethel. ', 8 ) . '</p><!-- /wp:paragraph -->' ) );
$los = static fn( string $n, array $e = array() ) => wp_get_ability( 'ai/' . $n )->execute( array( 'context' => (string) $id ) + $e );

/* Ohne Zugang */
$ok( ! WordPress\AI\has_ai_credentials() && is_wp_error( $los( 'title-generation' ) ) && ! $z['anfragen'], 'ohne Zugang: nicht verfügbar, keine Anfrage' );

/* Mit Zugang */
update_option( 'ekg_ki', array( 'konto' => str_repeat( 'a', 32 ), 'token' => EKG_Krypt::verschluesseln( 'geheim' ) ) );
$ok( WordPress\AI\has_ai_credentials() && WordPress\AI\has_valid_ai_credentials() && ! $z['anfragen'], 'mit Zugang: verfügbar, ohne dafür etwas zu senden' );
$k = wp_get_connector( 'ekg-cloudflare' ); $ok( $k && 'none' === $k['authentication']['method'], 'Konnektor ist da und verlangt keinen eigenen Schlüssel', $k );
$ok( ! str_contains( (string) wp_json_encode( $k ), 'geheim' ), 'Token steht nicht beim Konnektor' );
$an = static fn( $x ): bool => (bool) apply_filters( 'wpai_is_ekg-cloudflare_connector_configured', $x ); $ok( $an( false ), 'KI-Status auf dem Dashboard: Cloudflare gilt als verbunden' );
$t = $los( 'title-generation' ); $a = $z['anfragen'][0] ?? array();
$ok( array( 'title' => 'Kleidersammlung für Bethel' ) === $t, 'Titel', $t );
$ok( 1 === count( $z['anfragen'] ) && str_ends_with( $a['url'], '/accounts/' . str_repeat( 'a', 32 ) . '/ai/run/' . EKG_KI_TEXT ) && 'Bearer geheim' === $a['kopf']['Authorization'], 'eine Anfrage mit dem Zugang der Gemeinde', $a );
[ $vorgabe, $text ] = array_column( $a['d']['messages'], 'content' );
$ok( str_contains( $vorgabe, 'evangelischen Kirchengemeinde' ) && str_contains( $vorgabe, '60 Zeichen' ), 'deutsche Regeln stehen in der Vorgabe', $vorgabe );
$ok( str_contains( $text, 'sammeln wir Kleider' ) && ! str_contains( $text, 'Author' ), 'Text wird gesendet, der Name der schreibenden Person nicht', $text );
$e = $los( 'excerpt-generation' ); $s = $los( 'summarization', array( 'length' => 'short' ) );
$ok( 'Kleidersammlung für Bethel' === $e && $e === $s && str_contains( $z['anfragen'][1]['d']['messages'][0]['content'], '30 Wörter' ), 'Auszug und Zusammenfassung', array( $e, $s ) );
$v = ekg_ki_stand(); $ok( 3 === ekg_ki_verbrauch()['tage'][ gmdate( 'Y-m-d' ) ]['anfragen'] && abs( $v['neuronen'] - 3 * 36.364 ) < 0.01, 'der Verbrauch wird mitgezählt', $v );
$b = wp_ai_client_prompt( 'Ein Garten' ); $ok( ! $b->is_supported_for_image_generation(), 'keine Bilder über diesen Weg' );

/* Fehler */
$z['ki'] = 'leer'; $t = $los( 'title-generation' );
$ok( is_wp_error( $t ) && str_contains( $t->get_error_message(), 'Tageskontingent' ) && ekg_ki_stand()['leer'], 'Kontingent leer: verständliche Meldung, und die Warnung weiß Bescheid', $t );

/* Rechte und Blöcke */
$red = wp_insert_user( array( 'user_login' => 'ki-test-redaktion', 'user_pass' => wp_generate_password(), 'role' => 'ekg_redaktion' ) ); wp_set_current_user( $red );
$ok( true === wp_get_ability( 'ai/title-generation' )->check_permissions( array( 'context' => (string) $id ) ), 'Redaktion darf die Hilfen benutzen' );
$ok( in_array( 'core/group', ekg_bloecke_erlaubt( 'post', false ), true ), 'Zusammenfassung lässt sich bei Nachrichten einfügen' );
update_option( 'wpai_feature_summarization_enabled', false ); $ok( ! in_array( 'core/group', ekg_bloecke_erlaubt( 'post', false ), true ), 'ausgeschaltet: Auswahl der Blöcke wie bisher' ); update_option( 'wpai_feature_summarization_enabled', true );
wp_set_current_user( 0 ); $ok( true !== wp_get_ability( 'ai/title-generation' )->check_permissions( array( 'context' => (string) $id ) ), 'ohne Anmeldung nicht' );

require_once ABSPATH . 'wp-admin/includes/user.php'; wp_delete_user( $red ); wp_delete_post( $id, true );
foreach ( $alt as $o => $w ) { false === $w ? delete_option( $o ) : update_option( $o, $w, false ); }
echo $f ? "$f Fehler\n" : "Alles in Ordnung\n";
