<?php
/** Rollen und Rechte im Test-WordPress: wp eval-file tests/rechte.php. Setzt die Festlegung unter Gemeinde > Rollen & Rechte zurück. */
$n = $f = 0;
$ok = static function ( bool $gut, string $was ) use ( &$n, &$f ): void { ++$n; if ( ! $gut ) { ++$f; echo 'FEHLER ', $was, "\n"; } };
$person = static function ( string $name, string $rolle, array $bereiche = array() ): int {
	$id = username_exists( $name ) ?: wp_insert_user( array( 'user_login' => $name, 'user_pass' => 'test-' . $name, 'user_email' => $name . '@example.org', 'role' => $rolle ) );
	get_userdata( $id )->set_role( $rolle ); update_user_meta( $id, 'ekg_bereiche', $bereiche );
	return $id;
};
require_once ABSPATH . 'wp-admin/includes/user.php';
require_once ABSPATH . 'wp-admin/includes/schema.php';
delete_option( 'ekg_rechte' );
$admin = (int) get_users( array( 'role' => 'administrator', 'number' => 1, 'fields' => 'ID' ) )[0];
$frei  = $person( 'rechte-freigabe', 'ekg_freigabe' );
$kita  = $person( 'rechte-kita', 'ekg_freigabe', array( 'hirtenweg' ) );
$red   = $person( 'rechte-redaktion', 'ekg_redaktion' );
$darf  = static fn( int $id, string $a ): bool => user_can( $id, ekg_abschnitt_recht( $a ) );

/* Vorgabe */
$nur_admin = array( 'raeume', 'youtube', 'losungen', 'push', 'spenden', 'bloecke', 'newsletter', 'absender' );
$ok( ! array_diff( $nur_admin, array_keys( ekg_abschnitte() ) ), 'alle Abschnitte angemeldet' );
foreach ( $nur_admin as $a ) {
	$ok( $darf( $admin, $a ) && ! $darf( $frei, $a ) && ! $darf( $red, $a ), "$a: in der Vorgabe nur Administratoren" );
}
$ok( $darf( $frei, 'zeiten' ) && $darf( $kita, 'zeiten' ) && $darf( $admin, 'zeiten' ) && ! $darf( $red, 'zeiten' ), 'Öffnungszeiten: Freigabe, nicht Redaktion' );
$ok( user_can( $frei, 'ekg_gemeinde' ) && ! user_can( $red, 'ekg_gemeinde' ), 'Menü „Gemeinde“ nur mit mindestens einem Abschnitt' );
// So stand die Rolle vor 0.20.0 in der Datenbank.
get_role( 'ekg_freigabe' )->add_cap( 'ekg_zeiten_pflegen' );

/* Festlegen */
ekg_rechte_speichern( array( 'youtube' => array( 'ekg_freigabe', 'administrator', 'quatsch' ), 'losungen' => array( 'ekg_redaktion' ), 'newsletter' => array( 'ekg_freigabe' ), 'unbekannt' => array( 'ekg_redaktion' ) ) );
$ok( array( 'ekg_freigabe' ) === get_option( 'ekg_rechte' )['youtube'] && ! isset( get_option( 'ekg_rechte' )['unbekannt'] ), 'nur bekannte Rollen und Abschnitte' );
$ok( $darf( $frei, 'youtube' ) && ! $darf( $red, 'youtube' ), 'YouTube für die Freigabe' );
$ok( ! $darf( $kita, 'youtube' ), 'Abschnitt der ganzen Website nicht für reine Kita-Konten' );
$ok( $darf( $red, 'losungen' ) && ! $darf( $frei, 'losungen' ) && user_can( $red, 'ekg_gemeinde' ), 'Losungen nur für die Redaktion' );
$ok( ! $darf( $frei, 'zeiten' ) && ! $darf( $red, 'zeiten' ), 'Öffnungszeiten entzogen, auch wenn das Recht noch in der Rolle steht' );
$ok( $darf( $admin, 'zeiten' ) && $darf( $admin, 'youtube' ), 'Administratoren behalten alles' );
$ok( ! user_can( $frei, 'manage_options' ) && ! user_can( $frei, 'ekg_recht_unbekannt' ) && ! user_can( $red, 'publish_posts' ), 'sonst kommt nichts dazu' );
$ok( user_can( $frei, 'ekg_newsletter' ) && ekg_nl_verwaltet( $frei ) && ! ekg_nl_verwaltet( $red ), 'Newsletter-Listen für die Freigabe' );
wp_set_current_user( $frei );
$ok( ekg_youtube_darf() && ! ekg_losungen_darf() && ! ekg_raeume_darf() && ! ekg_push_darf_verwalten() && ! ekg_spenden_darf() && ! ekg_anm_darf_absender(), 'Plugins prüfen dieselbe Festlegung' );
$ok( ! isset( ekg_abkuerzungen()['Verwalten']['Losungen'] ) && isset( ekg_abkuerzungen()['Ansehen & ändern']['Videos'] ), 'Kasten „Für Mitarbeitende“ folgt der Festlegung' );
wp_set_current_user( $admin );
$ok( isset( ekg_abkuerzungen()['Verwalten']['Rollen & Rechte'] ), 'Link für Administratoren' );

/* Ein abgeschaltetes Plugin verliert seine Festlegung nicht */
$weg = static function ( array $a ): array { unset( $a['youtube'] ); return $a; };
add_filter( 'ekg_abschnitte', $weg, 99 );
ekg_rechte_speichern( array( 'zeiten' => array( 'ekg_freigabe' ) ) );
$ok( ! $darf( $frei, 'youtube' ), 'nicht angemeldeter Abschnitt ist zu' );
remove_filter( 'ekg_abschnitte', $weg, 99 );
$ok( $darf( $frei, 'youtube' ) && $darf( $frei, 'zeiten' ), 'Festlegung bleibt erhalten' );

/* Rollen von WordPress */
$alt = $person( 'rechte-alt', 'subscriber' );
populate_roles();
get_userdata( $alt )->set_role( 'editor' );
update_option( 'default_role', 'subscriber' );
ekg_wp_rollen_aufraeumen();
$ok( null !== get_role( 'editor' ) && user_can( $alt, 'edit_posts' ), 'Rolle bleibt, solange sie jemand hat' );
$andere = array_diff( array( 'author', 'contributor', 'subscriber' ), array_merge( ...array_column( array_map( static fn( $u ) => array( 'r' => $u->roles ), get_users() ), 'r' ) ) );
$ok( ! array_filter( $andere, 'get_role' ), 'unbenutzte Rollen sind weg' );
get_userdata( $alt )->set_role( 'ekg_redaktion' );
ekg_wp_rollen_aufraeumen();
$ok( null === get_role( 'editor' ) && get_role( 'administrator' ) && get_role( 'ekg_redaktion' ) && get_role( 'ekg_freigabe' ), 'nach dem Umstellen ist auch „Redakteur“ weg' );
if ( ! get_role( 'subscriber' ) ) {
	$ok( 'ekg_redaktion' === get_option( 'default_role' ), 'Vorauswahl für neue Konten' );
	update_option( 'users_can_register', 1 );
	$ok( '' === get_option( 'default_role' ), 'Selbst registrierte Konten bekommen keine Rolle' );
	update_option( 'users_can_register', 0 );
}

delete_option( 'ekg_rechte' );
foreach ( array( $frei, $kita, $red, $alt ) as $id ) { wp_delete_user( $id ); }
echo $n - $f, " von $n Prüfungen bestanden\n";
exit( $f ? 1 : 0 );
