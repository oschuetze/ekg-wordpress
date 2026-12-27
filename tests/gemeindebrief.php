<?php
/** Gemeindebrief: fester Bereich und Rechte. wp eval-file tests/gemeindebrief.php, nur im Test-WordPress. Räumt hinter sich auf. */
$fehler = 0;
$ok     = static function ( bool $gut, string $was, $info = '' ) use ( &$fehler ): void {
	$fehler += $gut ? 0 : 1;
	echo ( $gut ? 'ok ' : 'FEHLER ' ) . $was . ( $gut ? '' : ' ' . wp_json_encode( $info ) ) . "\n";
};
add_filter( 'pre_wp_mail', static function ( $n, array $m ) { $GLOBALS['ekg_post'][] = $m['to']; return true; }, 10, 2 );
$neu_da = ! term_exists( 'test-kita', 'bereich' );
$kita   = (int) ( $neu_da ? wp_insert_term( 'Test-Kita', 'bereich', array( 'slug' => 'test-kita' ) ) : get_term_by( 'slug', 'test-kita', 'bereich', ARRAY_A ) )['term_id'];
$person = static function ( string $name, string $rolle, string $bereich ): int {
	$id = wp_insert_user( array( 'user_login' => 'gb-' . $name, 'user_pass' => wp_generate_password(), 'user_email' => $name . '@example.org', 'role' => $rolle ) );
	update_user_meta( $id, 'ekg_bereiche', array( $bereich ) );
	return $id;
};
$gemeinde = $person( 'gemeinde', 'ekg_redaktion', EKG_HAUPTBEREICH );
$freigabe = $person( 'freigabe', 'ekg_freigabe', EKG_HAUPTBEREICH );
$fremd    = $person( 'kita', 'ekg_redaktion', 'test-kita' );
$kitafrei = $person( 'kitafrei', 'ekg_freigabe', 'test-kita' );
$rest     = static function ( int $wer, string $weg, array $werte ): WP_REST_Response {
	wp_set_current_user( $wer );
	$a = new WP_REST_Request( 'POST', '/wp/v2/gemeindebrief' . $weg );
	$a->set_body_params( $werte );
	return rest_do_request( $a );
};

$a  = $rest( $gemeinde, '', array( 'title' => 'Testausgabe', 'status' => 'draft' ) );
$id = (int) ( $a->get_data()['id'] ?? 0 );
$ok( 201 === $a->get_status() && array( EKG_HAUPTBEREICH ) === ekg_bereiche_des_inhalts( $id ), 'neue Ausgabe gehört der Kirchengemeinde', $a->get_data() );
$ok( user_can( $gemeinde, 'edit_post', $id ) && user_can( $freigabe, 'publish_post', $id ), 'Redaktion bearbeitet, Freigabe veröffentlicht' );
$ok( ! user_can( $fremd, 'edit_post', $id ) && ! user_can( $kitafrei, 'publish_post', $id ), 'Kita darf weder bearbeiten noch veröffentlichen' );
$b = $rest( $fremd, '', array( 'title' => 'Fremd', 'status' => 'draft' ) );
$ok( 403 === $b->get_status() && ! user_can( $fremd, 'ekg_gemeindebrief_anlegen' ) && user_can( $gemeinde, 'ekg_gemeindebrief_anlegen' ), 'Kita legt keine Ausgabe an', $b->get_data() );
$ok( user_can( $fremd, 'edit_posts' ) && user_can( $fremd, get_post_type_object( 'post' )->cap->create_posts ), 'Kita schreibt weiter Nachrichten' );

$admin = (int) get_users( array( 'role' => 'administrator', 'number' => 1, 'fields' => 'ID' ) )[0];
$c = $rest( $admin, '/' . $id, array( 'bereich' => array( $kita ) ) );
$ok( 200 === $c->get_status() && array( EKG_HAUPTBEREICH ) === ekg_bereiche_des_inhalts( $id ), 'anderer Bereich wird beim Speichern zurückgesetzt', ekg_bereiche_des_inhalts( $id ) );
wp_set_object_terms( $id, 'test-kita', 'bereich' );
$ok( array( 'test-kita' ) === ekg_bereiche_des_inhalts( $id ), 'Bestand bleibt bis zum nächsten Speichern' );
$rest( $admin, '/' . $id, array( 'title' => 'Testausgabe 2' ) );
$ok( array( EKG_HAUPTBEREICH ) === ekg_bereiche_des_inhalts( $id ), 'nach dem Speichern gehört auch sie der Kirchengemeinde' );

$GLOBALS['ekg_post'] = array();
wp_set_object_terms( $id, 'test-kita', 'bereich' );
wp_set_current_user( $admin );
wp_update_post( array( 'ID' => $id, 'post_status' => 'pending' ) );
$an = array_merge( ...array_map( static fn( $x ) => (array) $x, $GLOBALS['ekg_post'] ?: array( array() ) ) );
$ok( in_array( 'freigabe@example.org', $an, true ) && ! in_array( 'kitafrei@example.org', $an, true ), 'Mail zur Freigabe geht an die Kirchengemeinde', $an );
if ( function_exists( 'ekg_push_empfaenger' ) ) {
	$ok( array( EKG_HAUPTBEREICH ) === array_values( ekg_push_empfaenger( $id ) ), 'Push geht an die Kirchengemeinde', ekg_push_empfaenger( $id ) );
}
$spalten = apply_filters( 'manage_gemeindebrief_posts_columns', array( 'cb' => '', 'title' => 'Titel', 'taxonomy-bereich' => 'Bereiche', 'date' => 'Datum' ) );
$ok( array( 'cb', 'title', 'ekg_ausgabe', 'date' ) === array_keys( $spalten ), 'Liste ohne Spalte „Bereiche“', $spalten );

add_filter( 'ekg_gemeindebrief_bereich_waehlbar', '__return_true' );
$c = $rest( $admin, '/' . $id, array( 'status' => 'draft', 'bereich' => array( $kita ) ) );
$ok( array( 'test-kita' ) === ekg_bereiche_des_inhalts( $id ) && user_can( $fremd, 'ekg_gemeindebrief_anlegen' ), 'mit dem Filter bleibt der Bereich wählbar', array( ekg_bereiche_des_inhalts( $id ), user_can( $fremd, 'ekg_gemeindebrief_anlegen' ), $c->get_status(), $c->get_data()['message'] ?? '' ) );

// Heftnummer und Monate
$ok( array( '1/2027', '1/2027', '12/2030', '', '', '' ) === array_map( 'ekg_heft_saeubern', array( '1/27', ' 1 / 2027 ', '12/2030', '0/2027', 'Heft 1', '1/1999' ) ), 'Heftnummer wird vereinheitlicht' );
update_post_meta( $id, 'ekg_ausgabe', '2094-12' );
$ok( 2094 === ekg_gemeindebrief_jahr( $id ) && 'Dezember 2094' === ekg_gemeindebrief_bezeichnung( $id ), 'ohne Heftnummer zählt die Ausgabe', ekg_gemeindebrief_bezeichnung( $id ) );
$start = static fn( array $d ): array => array( 'gemeindebrief' => array( 'hefte' => array( '2094-12' => '1/2095 Dezember bis Februar' ) ) ) + $d;
add_filter( 'ekg_gemeinde', $start, 99 );
$merker = get_option( 'ekg_gemeindebrief_hefte', array() );
do_action( 'init' );
$ok( 2095 === ekg_gemeindebrief_jahr( $id ) && 'Heft 1/2095, Dezember bis Februar' === ekg_gemeindebrief_bezeichnung( $id ), 'Heftnummer aus dem Gemeinde-Plugin nachgetragen', ekg_gemeindebrief_bezeichnung( $id ) );
update_post_meta( $id, 'ekg_heft', '' );
do_action( 'init' );
$ok( 'Dezember 2094' === ekg_gemeindebrief_bezeichnung( $id ), 'geleerte Heftnummer kommt nicht zurück', ekg_gemeindebrief_bezeichnung( $id ) );
update_post_meta( $id, 'ekg_heft', '7/2095' );
delete_option( 'ekg_gemeindebrief_hefte' );
do_action( 'init' );
$ok( '7/2095' === get_post_meta( $id, 'ekg_heft', true ), 'eigene Heftnummer bleibt', get_post_meta( $id, 'ekg_heft', true ) );
remove_filter( 'ekg_gemeinde', $start, 99 );
update_option( 'ekg_gemeindebrief_hefte', $merker );

wp_delete_post( $id, true );
require_once ABSPATH . 'wp-admin/includes/user.php';
array_map( 'wp_delete_user', array( $gemeinde, $freigabe, $fremd, $kitafrei ) );
if ( $neu_da ) { wp_delete_term( $kita, 'bereich' ); }
echo $fehler ? "$fehler Fehler\n" : "alles in Ordnung\n";
