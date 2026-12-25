<?php
/** Beispieldaten für den Test-WordPress: wp eval-file tests/demo.php. Nicht auf der echten Website ausführen. */
require_once ABSPATH . 'wp-admin/includes/image.php'; require_once ABSPATH . 'wp-admin/includes/file.php'; require_once ABSPATH . 'wp-admin/includes/media.php';
$fotos = '/mnt/project-files/entwurf-e3/prototypen/assets/fotos/';
$bild  = static function ( string $datei, string $titel, string $copyright, string $url ) use ( $fotos ): int {
	$tmp = wp_tempnam( $datei ); copy( $fotos . $datei, $tmp );
	$id  = media_handle_sideload( array( 'name' => $datei, 'tmp_name' => $tmp ), 0, $titel );
	update_post_meta( $id, 'ekg_copyright', $copyright ); update_post_meta( $id, 'ekg_copyright_url', $url );
	return $id;
};
$kranz = $bild( 'adventskranz.jpg', 'Adventskranz', 'Beispielfoto, Wikimedia Commons', 'https://commons.wikimedia.org/' );
$spiel = $bild( 'krippenspiel.jpg', 'Krippenspiel', 'Beispielfoto: Wesley Fryer, CC BY-SA 2.0', 'https://creativecommons.org/licenses/by-sa/2.0/' );
$ort   = $bild( 'neuhausen-fachwerk.jpg', 'Neuhausen', 'Foto: Giftzwerg 88, CC BY-SA 3.0', 'https://creativecommons.org/licenses/by-sa/3.0/' );
$termin = static function ( string $titel, string $auszug, array $meta, array $tax, int $foto = 0 ): int {
	$id = wp_insert_post( array( 'post_type' => 'veranstaltung', 'post_status' => 'publish', 'post_title' => $titel, 'post_excerpt' => $auszug, 'post_content' => '<!-- wp:paragraph --><p>' . $auszug . '</p><!-- /wp:paragraph -->' ) );
	foreach ( $meta as $k => $w ) { update_post_meta( $id, $k, $w ); }
	foreach ( $tax as $t => $s ) { wp_set_object_terms( $id, $s, $t ); }
	if ( $foto ) { set_post_thumbnail( $id, $foto ); }
	return $id;
};
$musik = get_page_by_path( 'gemeindeleben/musik' )->ID;
$ids = array(
	'gebet'  => $termin( 'Ökumenisches Friedensgebet', 'Vor oder in der Christuskirche.', array( 'ekg_beginn' => '2026-11-16T18:30', 'ekg_ende' => '2026-11-16T19:00', 'ekg_serie' => 'FREQ=WEEKLY;BYDAY=MO,WE', 'ekg_serie_ausfall' => '2026-12-28,2026-12-30' ), array( 'terminart' => 'gruppe', 'raum' => 'christuskirche' ) ),
	'kreis'  => $termin( 'Freundeskreis für Suchtkrankenhilfe', 'Selbsthilfegruppe für Betroffene und Angehörige.', array( 'ekg_beginn' => '2026-11-16T19:30', 'ekg_serie' => 'FREQ=WEEKLY;BYDAY=MO' ), array( 'terminart' => 'gruppe', 'raum' => 'clubraum' ) ),
	'bethel' => $termin( 'Kleidersammlung für Bethel', 'Gut erhaltene Kleidung und Wäsche im Gemeindezentrum.', array( 'ekg_beginn' => '2027-01-11T08:00', 'ekg_ende' => '2027-01-16T18:00' ), array( 'terminart' => 'veranstaltung' ) ),
	'konzert' => $termin( 'Beispielkonzert am Dreikönigstag', 'Beispiel für ein hervorgehobenes Konzert mit Foto.', array( 'ekg_beginn' => '2027-01-06T19:00', 'ekg_ende' => '2027-01-06T20:30', 'ekg_eintritt' => 'frei', 'ekg_besonders' => true, 'ekg_strasse' => 'Dietrich-Bonhoeffer-Straße 7', 'ekg_plz' => '73765', 'ekg_stadt' => 'Neuhausen auf den Fildern' ), array( 'terminart' => 'konzert', 'raum' => 'christuskirche' ), $kranz ),
	'markt'  => $termin( 'Beispiel: Führung durch Alt-Neuhausen', 'Beispieltermin mit Foto, der nicht besonders ist.', array( 'ekg_beginn' => '2027-01-09T14:00' ), array( 'terminart' => 'veranstaltung' ), $ort ),
	'spiel'  => $termin( 'Beispiel: Musical der Kinder', 'Beispiel für eine besondere Veranstaltung, die erst in einigen Wochen ist.', array( 'ekg_beginn' => '2027-02-21T16:00', 'ekg_ende' => '2027-02-21T17:30', 'ekg_besonders' => true ), array( 'terminart' => 'veranstaltung', 'raum' => 'christuskirche' ), $spiel ),
	'fest'   => $termin( 'Beispiel: Gemeindefest', 'Beispiel für eine besondere Veranstaltung ohne Foto.', array( 'ekg_beginn' => '2027-06-20T10:00', 'ekg_ende' => '2027-06-20T17:00', 'ekg_besonders' => true ), array( 'terminart' => 'veranstaltung', 'raum' => 'christuskirche' ) ),
	'kita'   => $termin( 'Beispiel: Elternabend', 'Beispieltermin nur für die Kita.', array( 'ekg_beginn' => '2027-01-19T19:30', 'ekg_ende' => '2027-01-19T21:00' ), array( 'terminart' => 'veranstaltung', 'bereich' => 'hirtenweg' ) ),
);
add_post_meta( $ids['konzert'], 'ekg_seite', $musik );
foreach ( array( array( 'Krippenspiel: Wer spielt mit?', 'Mitspieler von 4 bis 12 Jahren sind willkommen.', '2026-10-30', $spiel, 'kirchengemeinde' ), array( 'Kindersachenmarkt der Kindergärten', 'Horber Wald und Hirtenweg im Gemeindezentrum.', '2026-09-25', 0, 'kirchengemeinde' ), array( 'Erzieher/in gesucht', 'Für den dreigruppigen Evangelischen Kindergarten Hirtenweg.', '2026-07-16', 0, 'kirchengemeinde' ), array( 'Fotoausstellung eröffnet', 'Volles Haus zum Auftakt der Fotogruppe.', '2026-04-30', $ort, 'kirchengemeinde' ), array( 'Beispielnachricht der Kita', 'Diese Nachricht erscheint nur im Kita-Bereich.', '2026-12-01', 0, 'hirtenweg' ) ) as [ $t, $x, $d, $f, $b ] ) {
	$id = wp_insert_post( array( 'post_status' => 'publish', 'post_title' => $t, 'post_excerpt' => $x, 'post_content' => '<!-- wp:paragraph --><p>' . $x . '</p><!-- /wp:paragraph -->', 'post_date' => $d . ' 10:00:00' ) );
	wp_set_object_terms( $id, $b, 'bereich' ); if ( $f ) { set_post_thumbnail( $id, $f ); }
	if ( str_starts_with( $t, 'Erzieher' ) ) { update_post_meta( $id, 'ekg_hervorheben_bis', '2027-02-28' ); add_post_meta( $id, 'ekg_seite', get_page_by_path( 'ueber-uns/stellenangebote' )->ID ); }
}
foreach ( array( array( 2027, 'Fürchte dich nicht, denn ich bin mit dir; hab keine Angst, denn ich bin dein Gott!', 'Jesaja 41,10', '' ), array( 2026, 'Siehe, ich mache alles neu!', 'Offenbarung 21,5', '' ), array( 2025, 'Prüft alles und behaltet das Gute!', '1. Thessalonicher 5,21', 'Beispieltext für Gedanken.' ) ) as [ $j, $t, $s, $g ] ) {
	$id = wp_insert_post( array( 'post_type' => 'jahreslosung', 'post_status' => 'publish', 'post_title' => $t, 'post_name' => (string) $j . '-losung', 'post_content' => $g ) );
	update_post_meta( $id, 'ekg_jahr', $j ); update_post_meta( $id, 'ekg_stelle', $s ); if ( 2026 === $j ) { set_post_thumbnail( $id, $ort ); }
}
foreach ( array( array( 'Erika Beispiel', 'Vorsitz', 1, true ), array( 'Max Muster', 'Bauausschuss', 2, false ), array( 'Beate Beispiel', 'Jugend', 3, false ) ) as [ $n, $a, $o, $frei ] ) {
	$id = wp_insert_post( array( 'post_type' => 'person', 'post_status' => 'publish', 'post_title' => $n, 'menu_order' => $o ) );
	wp_set_object_terms( $id, 'kirchengemeinderat', 'funktion' ); update_post_meta( $id, 'ekg_aufgabe', $a ); update_post_meta( $id, 'ekg_mail', 'privat@example.org' ); update_post_meta( $id, 'ekg_mail_zeigen', true );
	if ( $frei ) { update_post_meta( $id, 'ekg_einwilligung', true ); }
}
$kg = ekg_bereich_daten( 'kirchengemeinde' )['id'];
foreach ( array( 'strasse' => 'Dietrich-Bonhoeffer-Straße 7', 'plz' => '73765', 'ort' => 'Neuhausen auf den Fildern', 'telefon' => '00000 000000', 'mail' => 'buero@example.org' ) as $k => $w ) { update_term_meta( $kg, "ekg_$k", $w ); }
update_term_meta( $kg, 'ekg_zeiten', ekg_zeiten_pruefen( array( 2 => array( array( '09:00', '12:00' ) ), 4 => array( array( '09:00', '12:00' ), array( '15:00', '17:00' ) ) ) ) );
update_term_meta( $kg, 'ekg_ausnahmen', ekg_ausnahmen_pruefen( array( array( 'von' => '2026-12-24', 'bis' => '2027-01-06', 'art' => 'geschlossen' ), array( 'von' => '2027-08-02', 'bis' => '2027-08-20' ) ) ) );
update_option( 'ekg_kontakt', array( 'gemeindebuero' => array( 'mail' => 'buero@example.org', 'hinweis' => 'Ihre Nachricht geht an das Gemeindebüro, der Pfarrer erhält eine Kopie.' ), 'pfarrer' => array( 'mail' => 'pfarrer@example.org', 'hinweis' => 'Ihre Nachricht geht nur an den Pfarrer.' ), 'hirtenweg' => array( 'mail' => 'hirtenweg@example.org' ) ) );
update_option( 'ekg_churchtools', array( 'url' => 'http://localhost:9100', 'token' => EKG_Krypt::verschluesseln( 'testtoken' ), 'kalender' => 2, 'dienste' => '1,54', 'monate' => 12, 'aktiv' => true ) );
$r = ekg_ct_raeume_abgleichen(); $e = ekg_ct_abgleichen();
echo wp_json_encode( array( $ids, $r, $e ), JSON_UNESCAPED_UNICODE ), "\n";
update_option( 'ekg_mail', array( 'absender_mail' => 'website@example.org' ) );
