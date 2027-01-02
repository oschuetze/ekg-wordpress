<?php
/** Kirche und Personen auf der Startseite. Nach demo.php: wp eval-file tests/startfoto.php. Räumt hinter sich auf. */
$n = $f = 0;
$ok = static function ( bool $gut, string $was, $ist = null ) use ( &$n, &$f ): void { ++$n; if ( ! $gut ) { ++$f; echo 'FEHLER ', $was, null === $ist ? '' : ' | ist: ' . wp_json_encode( $ist, JSON_UNESCAPED_UNICODE ), "\n"; } };
wp_set_current_user( 1 );
$vorher = get_option( 'ekg_startfoto' ); delete_option( 'ekg_startfoto' );
$bilder = get_posts( array( 'post_type' => 'attachment', 'post_mime_type' => 'image/jpeg', 'numberposts' => 1, 'fields' => 'ids', 'meta_key' => 'ekg_copyright' ) ); $bild = $bilder[0];
$gruppe = wp_insert_term( 'Probeamt', 'funktion' )['term_id'];
$person = static function ( string $name, bool $foto, bool $frei, string $text = '' ) use ( $gruppe, $bild ): int {
	$id = wp_insert_post( array( 'post_type' => 'person', 'post_status' => 'publish', 'post_title' => $name, 'post_content' => $text ) );
	wp_set_object_terms( $id, 'kirchengemeinde', 'bereich' ); wp_set_object_terms( $id, $gruppe, 'funktion' );
	if ( $foto ) { set_post_thumbnail( $id, $bild ); } if ( $frei ) { update_post_meta( $id, 'ekg_einwilligung', true ); }
	return $id;
};
$mit = $person( 'Probe Mit & Foto', true, true, 'Text' ); $ohne = $person( 'Probe Ohnebild', false, true ); $geheim = $person( 'Probe Ungefragt', true, false );
$seite = get_page_by_path( 'kontakt' )->ID;
$setzen = static fn( array $w ) => update_option( 'ekg_startfoto', $w );

$ok( '' === ekg_startfoto_html(), 'ohne Auswahl unsichtbar' );
$setzen( array( 'funktion' => $gruppe ) ); $h = ekg_startfoto_html();
$ok( str_contains( $h, 'Probe Mit &amp; Foto' ) && str_contains( $h, get_permalink( $mit ) ), 'Person mit Foto und Link', $h );
$ok( ! str_contains( $h, 'Ohnebild' ) && ! str_contains( $h, 'Ungefragt' ), 'ohne Foto oder Einwilligung nicht', $h );
$ok( str_contains( $h, 'personen-1' ) && ! str_contains( $h, 'mit-kirche' ) && str_contains( $h, 'Herzlich willkommen' ), 'nur Personen', $h );
set_post_thumbnail( $ohne, $bild ); $ok( str_contains( ekg_startfoto_html(), 'personen-2' ), 'mit Foto kommt die Person von selbst dazu' );
$setzen( array( 'foto' => $bild, 'seite' => $seite, 'titel' => 'Probe <b>Titel' ) ); $h = ekg_startfoto_html();
$ok( str_contains( $h, 'personen-0 mit-kirche' ) && str_contains( $h, get_permalink( $seite ) ) && str_contains( $h, 'bildnachweis' ) && str_contains( $h, 'Probe &lt;b&gt;Titel' ), 'nur Kirche, Titel der Seite, Copyright', $h );
$ok( in_array( $bild, array_column( ekg_bild_einstellungen(), 'id' ), true ), 'Mediathek kennt die Verwendung' );
$setzen( array( 'foto' => 99999999, 'funktion' => 99999999, 'seite' => 99999999 ) ); $ok( '' === ekg_startfoto_html(), 'gelöschtes Foto und gelöschte Funktion stören nicht' );

foreach ( array( $mit, $ohne, $geheim ) as $id ) { wp_delete_post( $id, true ); } wp_delete_term( $gruppe, 'funktion' );
false === $vorher ? delete_option( 'ekg_startfoto' ) : update_option( 'ekg_startfoto', $vorher );
echo $f ? "$f von $n Prüfungen fehlgeschlagen\n" : "$n Prüfungen in Ordnung\n";
