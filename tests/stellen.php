<?php
/** Stellenanzeigen: „Stelle offen bis“, Streifen auf der Startseite, Seite „Stellenangebote“. Nach demo.php: wp eval-file tests/stellen.php. Räumt hinter sich auf. */
$n = $f = 0;
$ok = static function ( bool $gut, string $was, $ist = null ) use ( &$n, &$f ): void { ++$n; if ( ! $gut ) { ++$f; echo 'FEHLER ', $was, null === $ist ? '' : ' | ist: ' . wp_json_encode( $ist, JSON_UNESCAPED_UNICODE ), "\n"; } };
wp_set_current_user( 1 );
$seite = get_page_by_path( 'ueber-uns/stellenangebote' )->ID; $weg = array();
$tag = static fn( int $t ): string => wp_date( 'Y-m-d', time() + $t * DAY_IN_SECONDS );
$neu = static function ( string $titel, string $bis, string $bereich = 'kirchengemeinde', array $mehr = array(), bool $zu = true ) use ( &$weg, $seite ): int {
	$id = wp_insert_post( $mehr + array( 'post_title' => $titel, 'post_status' => 'publish', 'post_content' => 'x' ) ); $weg[] = $id;
	wp_set_object_terms( $id, $bereich, 'bereich' ); if ( $zu ) { add_post_meta( $id, 'ekg_seite', $seite ); } if ( '' !== $bis ) { update_post_meta( $id, 'ekg_offen_bis', $bis ); }
	return $id;
};
$ids = static fn(): array => wp_list_pluck( ekg_offene_stellen(), 'ID' );
$streifen = static fn(): string => render_block( array( 'blockName' => 'ekg/offene-stellen', 'attrs' => array(), 'innerBlocks' => array(), 'innerHTML' => '', 'innerContent' => array() ) );

$ok( ! $ids() && '' === $streifen(), 'ohne offene Stelle kein Streifen', $streifen() );
$ohne   = $neu( 'STELLE ohne Datum', '' );
$vorbei = $neu( 'STELLE vorbei', $tag( -1 ) );
$heute  = $neu( 'STELLE heute & mehr', $tag( 0 ) );
$frei   = $neu( 'STELLE frei', $tag( 30 ), 'kirchengemeinde', array(), false );
$kita   = $neu( 'STELLE Kita', $tag( 30 ), 'hirtenweg' );
$auch   = $neu( 'STELLE Kita geteilt', $tag( 30 ), 'hirtenweg' ); add_post_meta( $auch, 'ekg_auch_in', 'kirchengemeinde' );
$neu( 'STELLE Entwurf', $tag( 30 ), 'kirchengemeinde', array( 'post_status' => 'draft' ) );
$ist = $ids(); $soll = array( $heute, $frei, $auch ); sort( $ist ); sort( $soll );
$ok( $soll === $ist, 'nur offene, veröffentlichte und für die Kirchengemeinde sichtbare', array( $soll, $ist ) );
$h = $streifen();
$ok( str_contains( $h, 'STELLE heute &' ) && str_contains( $h, get_permalink( $heute ) ) && str_contains( $h, 'href="' . get_permalink( $seite ) . '">Alle Stellenangebote' ), 'Streifen mit Links', $h );
$ok( get_post( ekg_stellen_seite( array() ) )->ID === $seite, 'ohne Zuordnung die mitgelieferte Seite' );
$liste = wp_list_pluck( ekg_nachrichten_zu( $seite, 50 ), 'ID' );
$ok( in_array( $ohne, $liste, true ) && in_array( $heute, $liste, true ) && in_array( $kita, $liste, true ) && ! in_array( $vorbei, $liste, true ), 'Seite: ohne Datum und offen ja, vorbei nein', $liste );
$ok( 'publish' === get_post_status( $vorbei ), 'abgelaufene Anzeige bleibt veröffentlicht' );
update_post_meta( $heute, 'ekg_offen_bis', 'Unsinn' ); $ok( '' === get_post_meta( $heute, 'ekg_offen_bis', true ), 'ungültiges Datum wird leer' );
$ok( in_array( $heute, wp_list_pluck( ekg_nachrichten_zu( $seite, 50 ), 'ID' ), true ), 'geleertes Datum: Seite zeigt sie wieder' );
$ok( 'Stelle offen bis' === ekg_feldnamen()['ekg_offen_bis'][0], 'Name in der Freigabe' );

foreach ( $weg as $id ) { wp_delete_post( $id, true ); }
echo $f ? "$f von $n Prüfungen gescheitert\n" : "alle $n Prüfungen bestanden\n";
