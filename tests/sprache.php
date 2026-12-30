<?php
/** Verwaltung und Anmeldeseite sind fest deutsch, gespeicherte Sprachen bleiben unangetastet. wp eval-file tests/sprache.php (Webserver muss laufen). Räumt hinter sich auf. */
require_once ABSPATH . 'wp-admin/includes/user.php';
$n = $f = 0;
$ok = static function ( bool $gut, string $was, $ist = null ) use ( &$n, &$f ): void { ++$n; if ( ! $gut ) { ++$f; echo 'FEHLER ', $was, null === $ist ? '' : ' | ist: ' . wp_json_encode( $ist, JSON_UNESCAPED_UNICODE ), "\n"; } };
wp_set_current_user( 1 );
global $wpdb;
$roh = static fn( int $id ): array => $wpdb->get_col( $wpdb->prepare( "SELECT meta_value FROM $wpdb->usermeta WHERE user_id = %d AND meta_key = 'locale'", $id ) );
$neu = static fn( string $name ): int => wp_insert_user( array( 'user_login' => $name, 'user_pass' => 'Test-' . $name . '-9x', 'user_email' => $name . '@example.org', 'role' => 'administrator', 'locale' => 'en_US' ) );

/* Ein Konto, das vor dem Update Englisch gewählt hatte */
$alt = $neu( 'sprache-alt' );
$wpdb->delete( $wpdb->usermeta, array( 'user_id' => $alt, 'meta_key' => 'locale' ) );
$wpdb->insert( $wpdb->usermeta, array( 'user_id' => $alt, 'meta_key' => 'locale', 'meta_value' => 'en_US' ) );
clean_user_cache( $alt );
$ok( 'de_DE' === get_user_locale( $alt ), 'altes Konto ist deutsch', get_user_locale( $alt ) );
wp_update_user( array( 'ID' => $alt, 'first_name' => 'Test' ) );
$_POST = array( 'email' => 'sprache-alt@example.org', 'nickname' => 'Neu', 'locale' => 'de_DE', 'role' => 'administrator' );
edit_user( $alt );
$ok( 'Neu' === get_userdata( $alt )->nickname && array( 'en_US' ) === $roh( $alt ), 'Speichern lässt die alte Angabe stehen', $roh( $alt ) );

/* Neues Konto, Schnittstelle */
$id = $neu( 'sprache-neu' );
$ok( array() === $roh( $id ) && 'de_DE' === get_user_locale( $id ), 'neues Konto ist deutsch', array( $roh( $id ), get_user_locale( $id ) ) );
$a = new WP_REST_Request( 'POST', '/wp/v2/users/' . $id ); $a->set_body_params( array( 'locale' => 'en_US' ) ); $r = rest_do_request( $a );
$ok( 'de_DE' === get_user_locale( $id ), 'Schnittstelle ändert nichts', array( $r->get_status(), get_user_locale( $id ) ) );

/* Sprachfassung der Website */
$sie = static fn(): string => 'de_DE_formal'; add_filter( 'locale', $sie ); $ok( 'de_DE_formal' === get_user_locale( $id ), '„Deutsch (Sie)“ der Website gilt' ); remove_filter( 'locale', $sie );
$en = static fn(): string => 'en_US'; add_filter( 'locale', $en ); $ok( 'de_DE' === get_user_locale( $id ), 'sonst Deutsch' ); remove_filter( 'locale', $en );

/* Anmeldeseite und Verwaltung im Browser */
$hol = static fn( string $weg, string $cookie = '' ): string => (string) wp_remote_retrieve_body( wp_remote_get( site_url( $weg ), array( 'timeout' => 30, 'headers' => array( 'Cookie' => $cookie ) ) ) );
foreach ( array( 'einfach' => array( '/wp-login.php' ), 'mit altem Link' => array( '/wp-login.php?wp_lang=en_US' ), 'mit altem Cookie' => array( '/wp-login.php', 'wp_lang=en_US' ) ) as $was => $p ) {
	$h = $hol( ...$p ); $ok( str_contains( $h, 'lang="de' ) && str_contains( $h, 'Passwort vergessen?' ) && ! str_contains( $h, 'language-switcher-locales' ), "Anmeldeseite $was", substr( wp_strip_all_tags( $h ), 0, 200 ) );
}
$bis = time() + 600; $marke = WP_Session_Tokens::get_instance( $alt )->create( $bis );
$cookie = AUTH_COOKIE . '=' . wp_generate_auth_cookie( $alt, $bis, 'auth', $marke ) . '; ' . LOGGED_IN_COOKIE . '=' . wp_generate_auth_cookie( $alt, $bis, 'logged_in', $marke );
foreach ( array( '/wp-admin/profile.php', '/wp-admin/user-new.php', '/wp-admin/user-edit.php?user_id=' . $id ) as $weg ) {
	$h = $hol( $weg, $cookie ); $ok( str_contains( $h, 'lang="de' ) && preg_match( '/<style>[^<]*\.user-language-wrap[^<]*display:none/', $h ), "$weg deutsch und ohne Feld", substr( wp_strip_all_tags( $h ), 0, 200 ) );
}

foreach ( array( $alt, $id ) as $weg ) { wp_delete_user( $weg ); }
echo $f ? "$f von $n Prüfungen gescheitert\n" : "alle $n Prüfungen bestanden\n";
