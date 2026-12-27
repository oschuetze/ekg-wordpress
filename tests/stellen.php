<?php
/** „Sichtbar bis“ in allen Listen, Kategorie „Stellenangebot“, Streifen auf der Startseite. Nach demo.php: wp eval-file tests/stellen.php (Webserver muss laufen). Räumt hinter sich auf. */
$n = $f = 0;
$ok = static function ( bool $gut, string $was, $ist = null ) use ( &$n, &$f ): void { ++$n; if ( ! $gut ) { ++$f; echo 'FEHLER ', $was, null === $ist ? '' : ' | ist: ' . wp_json_encode( $ist, JSON_UNESCAPED_UNICODE ), "\n"; } };
wp_set_current_user( 1 );
$kat = (int) get_option( 'ekg_stellen' )['kategorie']; $seite = get_page_by_path( 'ueber-uns/stellenangebote' )->ID; $weg = array();
$tag = static fn( int $t ): string => wp_date( 'Y-m-d', time() + $t * DAY_IN_SECONDS );
$neu = static function ( string $titel, string $bis = '', bool $stelle = true, string $bereich = 'kirchengemeinde', array $mehr = array() ) use ( &$weg, $kat ): int {
	$id = wp_insert_post( $mehr + array( 'post_title' => $titel, 'post_status' => 'publish', 'post_content' => 'x', 'post_category' => $stelle ? array( $kat ) : array() ) ); $weg[] = $id;
	wp_set_object_terms( $id, $bereich, 'bereich' ); if ( '' !== $bis ) { update_post_meta( $id, 'ekg_sichtbar_bis', $bis ); }
	return $id;
};
$block = static fn( string $name, array $a = array(), int $id = 0 ): string => ( new WP_Block( array( 'blockName' => 'ekg/' . $name, 'attrs' => $a, 'innerBlocks' => array(), 'innerHTML' => '', 'innerContent' => array() ), $id ? array( 'postId' => $id, 'postType' => get_post_type( $id ) ) : array() ) )->render();
$hol = static fn( string $url ): string => html_entity_decode( (string) wp_remote_retrieve_body( wp_remote_get( $url, array( 'timeout' => 30 ) ) ), ENT_QUOTES | ENT_HTML5, 'UTF-8' );
$ids = static fn(): array => wp_list_pluck( ekg_offene_stellen(), 'ID' );

/* Kategorie */
$ok( 'stellenangebot' === get_term( $kat )->slug, 'Kategorie ist da' );
$ok( ! $ids() && '' === $block( 'offene-stellen' ), 'ohne offene Stelle kein Streifen', $ids() );
$ohne   = $neu( 'STELLE ohne Datum' );
$heute  = $neu( 'STELLE heute', $tag( 0 ) );
$vorbei = $neu( 'STELLE vorbei', $tag( -1 ) );
$kita   = $neu( 'STELLE Kita', '', true, 'hirtenweg' );
$auch   = $neu( 'STELLE Kita geteilt', '', true, 'hirtenweg' ); add_post_meta( $auch, 'ekg_auch_in', 'kirchengemeinde' );
$neu( 'STELLE Entwurf', '', true, 'kirchengemeinde', array( 'post_status' => 'draft' ) );
$ist = $ids(); $soll = array( $ohne, $heute, $auch ); sort( $ist ); sort( $soll );
$ok( $soll === $ist, 'offen: ohne Datum, bis heute und aus der Kita geteilt', array( $soll, $ist ) );
$h = $block( 'offene-stellen' );
$ok( str_contains( $h, 'STELLE ohne Datum' ) && ! str_contains( $h, 'vorbei' ) && str_contains( $h, 'href="' . get_permalink( $seite ) . '">Alle Stellenangebote' ), 'Streifen mit Links', $h );
$h = $block( 'themenliste', array(), $seite );
$ok( str_contains( $h, 'Offene Stellen' ) && 1 === substr_count( $h, 'STELLE ohne Datum' ) && ! str_contains( $h, 'vorbei' ), 'Seite Stellenangebote ohne „Gehört zu Seite“', $h );
add_post_meta( $ohne, 'ekg_seite', $seite ); $ok( 1 === substr_count( $block( 'themenliste', array(), $seite ), 'STELLE ohne Datum' ), 'zusätzlich zugeordnet: trotzdem nur einmal' );
$ok( ! str_contains( $block( 'themenliste', array(), get_page_by_path( 'ueber-uns' )->ID ), 'Offene Stellen' ), 'auf anderen Seiten nicht' );
wp_update_term( $kat, 'category', array( 'name' => 'Jobs', 'slug' => 'jobs' ) ); $ok( 3 === count( $ids() ), 'Kategorie darf umbenannt werden' ); wp_update_term( $kat, 'category', array( 'name' => 'Stellenangebot', 'slug' => 'stellenangebot' ) );

/* „Sichtbar bis“ bei gewöhnlichen Nachrichten */
$alt = $neu( 'MARKT vorbei', $tag( -1 ), false ); $jetzt = $neu( 'MARKT aktuell', $tag( 1 ), false );
foreach ( array( $alt, $jetzt ) as $id ) { add_post_meta( $id, 'ekg_seite', $seite ); update_post_meta( $id, 'ekg_hervorheben_bis', $tag( 5 ) ); }
$liste = wp_list_pluck( ekg_nachrichten_zu( $seite, 50 ), 'ID' ); $ok( in_array( $jetzt, $liste, true ) && ! in_array( $alt, $liste, true ), 'zugeordnete Seite', $liste );
$liste = wp_list_pluck( ekg_highlights( 50 ), 'ID' ); $ok( in_array( $jetzt, $liste, true ) && ! in_array( $alt, $liste, true ), 'Hervorgehobenes', $liste );
foreach ( array( '/' => 'Startseite', '/aktuelles/' => 'Aktuelles', '/feed/' => 'Feed', '/' . wp_date( 'Y' ) . '/' => 'Jahresarchiv' ) as $url => $was ) { $h = $hol( home_url( $url ) ); $ok( str_contains( $h, 'MARKT aktuell' ) && ! str_contains( $h, 'MARKT vorbei' ), $was, strlen( $h ) ); }
$ok( str_contains( $hol( home_url( '/?s=MARKT' ) ), 'MARKT vorbei' ), 'die Suche findet sie noch' );
$h = $hol( get_permalink( $alt ) ); $ok( str_contains( $h, 'MARKT vorbei' ) && str_contains( $h, 'nicht mehr aktuell' ), 'direkter Link mit Hinweis' );
$ok( ! str_contains( $hol( get_permalink( $jetzt ) ), 'nicht mehr aktuell' ), 'aktuelle Nachricht ohne Hinweis' );
$ok( isset( apply_filters( 'display_post_states', array(), get_post( $alt ) )['ekg_abgelaufen'] ), 'Kennzeichen in der Verwaltung' );
update_post_meta( $jetzt, 'ekg_sichtbar_bis', 'Unsinn' ); $ok( '' === get_post_meta( $jetzt, 'ekg_sichtbar_bis', true ), 'ungültiges Datum wird leer' );
$ok( 'Sichtbar bis' === ekg_feldnamen()['ekg_sichtbar_bis'][0], 'Name in der Freigabe' );

foreach ( $weg as $id ) { wp_delete_post( $id, true ); }
echo $f ? "$f von $n Prüfungen gescheitert\n" : "alle $n Prüfungen bestanden\n";
