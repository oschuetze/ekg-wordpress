<?php
/** „Verwendet in“ in der Mediathek: Fundstellen, Rechte und Filter. Nach demo.php: wp eval-file tests/bildverwendung.php. Räumt hinter sich auf. */
$n = $f = 0;
$ok = static function ( bool $gut, string $was, $ist = null ) use ( &$n, &$f ): void { ++$n; if ( ! $gut ) { ++$f; echo 'FEHLER ', $was, null === $ist ? '' : ' | ist: ' . wp_json_encode( $ist, JSON_UNESCAPED_UNICODE ), "\n"; } };
wp_set_current_user( 1 );
$weg = $medien = array();
$datei = static function ( string $pfad, string $art = 'image/jpeg' ) use ( &$medien ): int {
	$id = wp_insert_attachment( array( 'post_title' => 'Test ' . $pfad, 'post_mime_type' => $art, 'post_status' => 'inherit' ), $pfad ); return $medien[] = $id;
};
$neu = static function ( string $inhalt, array $mehr = array(), array $meta = array() ) use ( &$weg ): int {
	$id = wp_insert_post( wp_slash( $mehr + array( 'post_title' => 'Test Verwendung', 'post_status' => 'publish', 'post_content' => $inhalt ) ) );
	foreach ( $meta as $k => $w ) { update_post_meta( $id, $k, $w ); }
	return $weg[] = $id;
};
$orte = static function ( int $id ): array { ekg_medien_verzeichnis( true ); return ekg_bild_verwendung( $id ); };
$url  = wp_get_upload_dir()['baseurl'] . '/';

/* Zuordnung von Dateinamen */
$pfade = array( '2020/01/a.jpg' => 1, '2020/01/b-scaled.jpg' => 2, '2020/01/c.pdf' => 3, '2020/01/d-300x200.jpg' => 4, '2020/01/d.jpg' => 5, '2020/01/übung.jpg' => 6 );
foreach ( array( 'a.jpg' => 1, 'a-300x200.jpg' => 1, 'b.jpg' => 2, 'b-1024x768.jpg' => 2, 'b-scaled.jpg' => 2, 'c-pdf.jpg' => 3, 'c-pdf-300x424.jpg' => 3, 'd-300x200.jpg' => 4, 'd-150x150.jpg' => 5, 'a-1.jpg' => 0, 'a.png' => 0 ) as $name => $soll ) {
	$ok( $soll === ekg_medium_zu_pfad( '2020/01/' . $name, $pfade ), "Datei $name", ekg_medium_zu_pfad( '2020/01/' . $name, $pfade ) );
}
$ok( array( 6 ) === ekg_medien_im_text( '<img src="' . $url . '2020/01/%C3%BCbung-300x200.jpg?x=1">', $pfade ), 'Umlaut in der Adresse' );
$ok( array( 1, 2 ) === ekg_medien_im_text( '<img srcset="' . $url . '2020/01/a-300x200.jpg 300w, ' . $url . '2020/01/b.jpg 1024w">', $pfade ), 'mehrere Größen' );

/* Fundstellen */
$b = $datei( '2020/01/test-verwendung.jpg' );
$ok( array() === $orte( $b ) && str_contains( get_compat_media_markup( $b )['item'], 'Keine Fundstelle' ), 'zunächst ohne Fundstelle' );
foreach ( array(
	'Bild-Block'    => '<!-- wp:image {"id":%d,"sizeSlug":"large"} --><figure class="wp-block-image"><img src="https://example.org/x.jpg"/></figure><!-- /wp:image -->',
	'Cover'         => '<!-- wp:group --><div><!-- wp:cover {"url":"x","id":%d,"style":{"a":{"b":1}}} --><div></div><!-- /wp:cover --></div><!-- /wp:group -->',
	'Medien + Text' => '<!-- wp:media-text {"mediaId":%d} --><div></div><!-- /wp:media-text -->',
	'Galerie alt'   => '[gallery ids="999999,%d"]',
	'Link'          => '<p><a href="' . $url . '2020/01/test-verwendung.jpg">Bild</a><!-- %d --></p>',
	'nur Pfad'      => '<p><img src="/wp-content/uploads/2020/01/test-verwendung-300x200.jpg"><!-- %d --></p>',
) as $was => $inhalt ) {
	$p = $neu( sprintf( $inhalt, $b ) ); $o = $orte( $b );
	$ok( 1 === count( $o ) && 'Test Verwendung' === $o[0]['titel'] && str_contains( $o[0]['art'], 'Im Text' ) && str_contains( $o[0]['url'], 'post=' . $p ), $was, $o );
	wp_delete_post( $p, true );
}
$p = $neu( '<!-- wp:paragraph --><p>Nummer ' . $b . ' "id":' . $b . '</p><!-- /wp:paragraph -->' );
$ok( array() === $orte( $b ), 'eine bloße Zahl ist keine Fundstelle', $orte( $b ) );

$entwurf = $neu( sprintf( '<!-- wp:image {"id":%d} --><figure></figure><!-- /wp:image -->', $b ), array( 'post_title' => 'Geheimer Entwurf', 'post_status' => 'draft' ), array( '_thumbnail_id' => $b ) );
$o = $orte( $b ); $ok( 1 === count( $o ) && str_contains( $o[0]['art'], 'Beitragsbild und Im Text' ) && str_contains( $o[0]['art'], 'Entwurf' ), 'Entwurf, zwei Stellen in einem Inhalt', $o );
wp_set_current_user( 0 ); $o = $orte( $b ); $ok( 1 === count( $o ) && ! str_contains( wp_json_encode( $o ), 'Geheim' ) && '' === $o[0]['url'], 'ohne Zugriff kein Titel und kein Link', $o ); wp_set_current_user( 1 );
wp_trash_post( $entwurf ); $o = $orte( $b ); $ok( 1 === count( $o ) && str_contains( $o[0]['art'], 'Papierkorb' ) && '' === $o[0]['url'], 'Papierkorb zählt noch', $o );
wp_delete_post( $entwurf, true );

/* Angaben anderer Plugins */
$pdf = $datei( '2020/01/test-heft.pdf', 'application/pdf' ); $heft = $neu( '', array( 'post_type' => 'gemeindebrief' ), array( 'ekg_pdf' => $pdf ) );
$o = $orte( $pdf ); $ok( 1 === count( $o ) && str_contains( $o[0]['art'], 'PDF der Ausgabe' ), 'PDF im Gemeindebrief', $o );
$ok( str_contains( get_compat_media_markup( $pdf )['item'], 'Test Verwendung' ), 'Anzeige auch bei PDFs' );
$neu( '', array(), array( 'ekg_push' => array( 'an' => true, 'titel' => '', 'text' => '', 'bild' => $b ) ) );
$o = $orte( $b ); $ok( 1 === count( $o ) && str_contains( $o[0]['art'], 'Push' ), 'Bild der Push-Nachricht', $o ); wp_delete_post( end( $weg ), true );
$neu( '', array(), array( 'ekg_social' => wp_json_encode( array( 'bild_id' => 0, 'bilder' => array( 'facebook' => 0, 'instagram' => $b ) ) ) ) );
$o = $orte( $b ); $ok( 1 === count( $o ) && str_contains( $o[0]['art'], 'Social Media' ), 'Bild je Kanal', $o ); wp_delete_post( end( $weg ), true );
$logo = ekg_logo_id(); $ok( in_array( 'Logo der Website', array_column( $orte( $logo ), 'titel' ), true ), 'Logo', $orte( $logo ) );

/* Viele Fundstellen */
for ( $i = 0; $i < 10; $i++ ) { $neu( '', array(), array( '_thumbnail_id' => $b ) ); }
$orte( $b ); $html = ekg_bild_verwendung_html( $b ); $ok( str_contains( $html, '2 weitere anzeigen' ) && 10 === substr_count( $html, '<li>' ), 'mehr als acht zum Aufklappen' );

/* Filter der Listenansicht */
$leer = $datei( '2020/01/test-leer.jpg' ); ekg_medien_verzeichnis( true );
set_current_screen( 'upload' ); $_GET['ekg_nicht_verwendet'] = '1';
$q = new WP_Query(); $GLOBALS['wp_the_query'] = $q; $ids = $q->query( array( 'post_type' => 'attachment', 'post_status' => 'inherit', 'posts_per_page' => -1, 'fields' => 'ids' ) );
$ok( in_array( $leer, $ids, true ) && ! array_intersect( array( $b, $pdf, $logo ), $ids ), 'Filter zeigt nur nicht verwendete', $ids );

foreach ( $weg as $id ) { wp_delete_post( $id, true ); }
foreach ( $medien as $id ) { wp_delete_attachment( $id, true ); }
echo $f ? "$f von $n Prüfungen fehlgeschlagen\n" : "Alle $n Prüfungen bestanden\n"; exit( $f ? 1 : 0 );
