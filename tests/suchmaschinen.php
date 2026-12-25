<?php
/** Prüft Titel, Kurzbeschreibung, Vorschau beim Teilen und schema.org im Quelltext: wp eval-file tests/suchmaschinen.php. Braucht die Beispieldaten aus demo.php und einen laufenden Webserver. */
$n = $f = 0;
$ok = static function ( bool $gut, string $was, $ist = null ) use ( &$n, &$f ): void {
	++$n; if ( ! $gut ) { ++$f; echo 'FEHLER ', $was, null === $ist ? '' : ' | ist: ' . wp_json_encode( $ist, JSON_UNESCAPED_UNICODE ), "\n"; }
};
$seite = static function ( string $pfad ): array {
	$html = wp_remote_retrieve_body( wp_remote_get( home_url( $pfad ), array( 'timeout' => 30 ) ) );
	$x    = array( 'titel' => preg_match( '~<title>(.*?)</title>~s', $html, $t ) ? html_entity_decode( $t[1] ) : '', 'schema' => array() );
	preg_match_all( '~<meta (?:name|property)="((?:og|twitter):[^"]+|description)" content="([^"]*)"~', $html, $t, PREG_SET_ORDER );
	foreach ( $t as $m ) { $x[ $m[1] ] = isset( $x[ $m[1] ] ) ? 'DOPPELT' : html_entity_decode( $m[2] ); }
	preg_match_all( '~<script type="application/ld\+json">(.*?)</script>~s', $html, $t );
	foreach ( $t[1] as $j ) { $d = json_decode( $j, true ); $x['schema'] = array_merge( $x['schema'], $d['@graph'] ?? array( $d ) ); }
	return $x;
};
$id   = static fn( string $pfad, string $typ ): int => get_page_by_path( $pfad, OBJECT, $typ )->ID;
$pfad = static fn( int $id ): string => wp_make_link_relative( get_permalink( $id ) );

/* Startseite */
$profil = get_option( 'ekg_profil' );
update_option( 'ekg_profil', array( 'beschreibung' => 'Prüfsatz "mit" <Zeichen> & mehr' ) + (array) $profil );
$x = $seite( '/' );
$ok( 'Prüfsatz "mit" & mehr' === ( $x['description'] ?? '' ) && $x['og:description'] === $x['description'], 'Beschreibung aus der Einrichtung', $x );
update_option( 'ekg_profil', $profil );
$typen = array_column( $x['schema'], null, '@type' );
$ok( isset( $typen['Organization']['address'], $typen['LocalBusiness']['address'] ), 'Gemeinde und Gemeindebüro', $x['schema'] );
$ok( ! str_contains( wp_json_encode( $x['schema'] ), '@example.org' ), 'keine Mailadresse in den Angaben' );
$ok( in_array( array( '@type' => 'OpeningHoursSpecification', 'dayOfWeek' => array( 'Tuesday', 'Thursday' ), 'opens' => '09:00', 'closes' => '12:00' ), $typen['LocalBusiness']['openingHoursSpecification'] ?? array(), true ), 'Öffnungszeiten', $typen['LocalBusiness'] ?? null );

/* Öffnungszeiten: Überschneidungen und Schließtage */
$kg  = ekg_bereich_daten( EKG_HAUPTBEREICH )['id'];
$alt = array( ekg_zeiten( EKG_HAUPTBEREICH ), ekg_ausnahmen( EKG_HAUPTBEREICH ) );
update_term_meta( $kg, 'ekg_zeiten', array( 1 => array( array( '07:30', '14:00', 'mit Mittagessen' ), array( '07:30', '12:30', 'ohne' ), array( '15:00', '16:00' ) ) ) );
$frueher = wp_date( 'Y-m-d', strtotime( '-1 day' ) ); $spaeter = wp_date( 'Y-m-d', strtotime( '+5 days' ) );
update_term_meta( $kg, 'ekg_ausnahmen', array( array( 'von' => $frueher, 'bis' => $spaeter, 'art' => 'geschlossen', 'zeiten' => '', 'text' => '', 'ab' => $frueher ), array( 'von' => '2099-01-01', 'bis' => '2099-01-02', 'art' => 'geschlossen', 'zeiten' => '', 'text' => '', 'ab' => '2098-12-01' ) ) );
$z = ekg_schema_zeiten( EKG_HAUPTBEREICH );
$ok( 3 === count( $z ) && array( '07:30', '14:00' ) === array( $z[0]['opens'], $z[0]['closes'] ) && '15:00' === $z[1]['opens'], 'überschneidende Zeiten werden eine Spanne', $z );
$ok( '00:00' === ( $z[2]['closes'] ?? '' ) && $spaeter === $z[2]['validThrough'], 'nur angekündigte Schließtage', $z );
update_term_meta( $kg, 'ekg_zeiten', $alt[0] ); update_term_meta( $kg, 'ekg_ausnahmen', $alt[1] );

/* Weitere Bereiche: nur auf ihrer Startseite */
$kita = array_key_first( ekg_weitere_bereiche() ); $start = ekg_bereich_daten( $kita )['startseite'];
$x = $seite( $start );
$ok( array( 'LocalBusiness' ) === array_column( $x['schema'], '@type' ) && ekg_weitere_bereiche()[ $kita ] === $x['schema'][0]['name'], 'Angaben der Kita', $x['schema'] );
$ok( array() === $seite( $start . 'aktuelles/' )['schema'], 'Unterseite der Kita ohne Angaben' );

/* Termine */
$konzert = $id( 'beispielkonzert-am-dreikoenigstag', 'veranstaltung' );
update_post_meta( $konzert, 'ekg_ort', 'Christuskirche' );
$x = $seite( $pfad( $konzert ) );
delete_post_meta( $konzert, 'ekg_ort' );
$ok( str_contains( $x['titel'], 'Dreikönigstag, 6. Januar 2027' ), 'Datum im Titel', $x['titel'] );
$ok( str_starts_with( $x['description'] ?? '', 'Mittwoch, 6. Januar 2027, 19.00 bis 20.30' ), 'Zeit in der Beschreibung', $x );
$ok( 'summary_large_image' === $x['twitter:card'] && 200 === wp_remote_retrieve_response_code( wp_remote_get( $x['og:image'] ) ), 'Vorschaubild ist abrufbar', $x );
$ok( array( 'Event' ) === array_column( $x['schema'], '@type' ), 'Event-Angaben bleiben, nichts doppelt', $x['schema'] );
$serie = $pfad( $id( 'oekumenisches-friedensgebet', 'veranstaltung' ) );
$x = $seite( $serie );
$ok( str_contains( $x['titel'], 'Friedensgebet, jeden Montag und Mittwoch' ) && ! preg_match( '/20\d\d/', $x['titel'] . $x['description'] ), 'Serie nennt den Rhythmus', $x );
$x = $seite( $serie . '?datum=2027-01-11' );
$ok( str_contains( $x['titel'], 'Friedensgebet, 11. Januar 2027' ) && str_ends_with( $x['og:url'], '?datum=2027-01-11' ), 'Gewählter Tag einer Serie', $x );
$ok( str_contains( $seite( $serie . '?datum=2027-01-12' )['titel'], 'jeden Montag' ), 'Tag ohne Termin' );

/* Seiten und Personen */
$bild = (int) get_post_thumbnail_id( $konzert );
$lang = '<!-- wp:heading --><h2>Überschrift</h2><!-- /wp:heading --><!-- wp:paragraph --><p>Erster Satz.</p><!-- /wp:paragraph --><!-- wp:ekg/kontaktformular /--><!-- wp:paragraph --><p>' . str_repeat( 'Größe zählt ', 40 ) . '</p><!-- /wp:paragraph -->';
$neu  = static fn( array $p ): int => wp_insert_post( $p + array( 'post_type' => 'page', 'post_status' => 'publish', 'post_title' => 'Prüfseite' ) );
$a = $neu( array( 'post_content' => $lang ) ); $b = $neu( array( 'post_content' => EKG_PLATZHALTER ) ); $c = $neu( array( 'post_content' => $lang, 'post_excerpt' => 'Geheimer Auszug', 'post_password' => 'x' ) ); set_post_thumbnail( $c, $bild );
$x = $seite( $pfad( $a ) )['description'] ?? '';
$ok( str_starts_with( $x, 'Erster Satz. Größe' ) && mb_strlen( $x ) <= 160 && str_ends_with( $x, ' …' ), 'Anfang des Textes, am Wortende gekürzt', $x );
$ok( ! isset( $seite( $pfad( $b ) )['description'] ), 'Platzhalter wird keine Beschreibung' );
$x = $seite( $pfad( $c ) );
$ok( ! str_contains( wp_json_encode( $x ), 'Geheimer' ) && 'summary' === $x['twitter:card'], 'Geschützte Seite verrät nichts', $x );
$p = get_posts( array( 'post_type' => 'person', 'numberposts' => 1 ) )[0]; $vorher = get_post_thumbnail_id( $p ); set_post_thumbnail( $p, $bild );
$x = $seite( $pfad( $p->ID ) );
$ok( 'summary' === ( $x['twitter:card'] ?? '' ) && ! isset( $x['description'] ), 'Kein Porträt als Vorschaubild', $x );
$vorher ? set_post_thumbnail( $p, $vorher ) : delete_post_thumbnail( $p );
array_map( static fn( $i ) => wp_delete_post( $i, true ), array( $a, $b, $c ) );
$x = $seite( '/gibtsnichtt/' ); $ok( ! isset( $x['og:title'] ) && ! isset( $x['description'] ), 'Fehlerseite ohne Angaben', $x );

echo $f ? "$f von $n Prüfungen fehlgeschlagen\n" : "alle $n Prüfungen bestanden\n";
exit( $f ? 1 : 0 );
