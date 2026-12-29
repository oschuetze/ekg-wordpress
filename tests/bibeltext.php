<?php
/** Bibelstellen lesen, Text der Lutherbibel 1912, eingefügter Text hat Vorrang. Aufruf: wp eval-file tests/bibeltext.php */
$f = 0; $ok = static function ( $gut, string $was, $ist = null ) use ( &$f ): void { if ( ! $gut ) { $f++; echo "FEHLER $was | ist: ", wp_json_encode( $ist, JSON_UNESCAPED_UNICODE ), "\n"; } else { echo "ok $was\n"; } };

foreach ( array(
	'1. Könige 8,22-28' => array( array( 11, 8, 22, 8, 28 ) ), '1.Kön 8, 22–28' => array( array( 11, 8, 22, 8, 28 ) ), 'Psalm 23' => array( array( 19, 23, 1, 23, 999 ) ), 'Joh 3,16' => array( array( 43, 3, 16, 3, 16 ) ), '1. Johannes 4,7-12' => array( array( 62, 4, 7, 4, 12 ) ),
	'Johannes 3,16.18-20' => array( array( 43, 3, 16, 3, 16 ), array( 43, 3, 18, 3, 20 ) ), 'Jesaja 52,13-53,12' => array( array( 23, 52, 13, 53, 12 ) ), 'Lukas 2,1-20; Jesaja 9,1-6' => array( array( 42, 2, 1, 2, 20 ), array( 23, 9, 1, 9, 6 ) ), 'Lk 2,1; 4,2' => array( array( 42, 2, 1, 2, 1 ), array( 42, 4, 2, 4, 2 ) ),
	'Markus 4:26-29' => array( array( 41, 4, 26, 4, 29 ) ), 'Römer 8,31b-39' => array( array( 45, 8, 31, 8, 39 ) ), 'Lukas 9,57-62(63)' => array( array( 42, 9, 57, 9, 62 ), array( 42, 9, 63, 9, 63 ) ), 'Matthäus 5,3f' => array( array( 40, 5, 3, 5, 4 ) ), 'Offenbarung 21,1-7' => array( array( 66, 21, 1, 21, 7 ) ),
	'Könige 8,22' => array(), '3. Könige 1,1' => array(), '4. Johannes 1,1' => array(), 'Mose 1,1' => array(), '2. Lukas 1,1' => array(), 'Thema: Hoffnung' => array(), 'Lukas' => array(), 'Lukas 5,9-3' => array(), '' => array(), 'Tobit 1,1' => array(), 'Lukas 2,1ff' => array(),
) as $stelle => $soll ) { $ist = ekg_bibelstelle_lesen( (string) $stelle ); $ok( $soll === $ist, "liest „{$stelle}“", $ist ); }

$b = 0; $verse = 0; for ( $i = 1; $i <= 66; $i++ ) { $z = file( WP_PLUGIN_DIR . sprintf( '/ekg-termine/luther1912/%02d.txt', $i ), FILE_IGNORE_NEW_LINES ); $b += $z ? 1 : 0; $verse += count( $z ); if ( preg_grep( '/^\d+,\d+ \S/', $z, PREG_GREP_INVERT ) ) { $ok( false, "Datei $i hat unklare Zeilen" ); } }
$ok( 66 === $b && 31171 === $verse, '66 Bücher vollständig', array( $b, $verse ) );
$h = ekg_bibel_1912( 'Johannes 3,16' ); $ok( str_starts_with( $h, '<p><sup>16</sup>Also hat Gott die Welt geliebt' ), 'ein Vers', $h );
$ok( 7 === substr_count( ekg_bibel_1912( '1. Könige 8,22-28' ), '<sup>' ) && 6 === substr_count( ekg_bibel_1912( 'Psalm 23' ), '<sup>' ), 'Abschnitt und ganzer Psalm' );
$h = ekg_bibel_1912( 'Jesaja 52,13-53,12' ); $ok( 15 === substr_count( $h, '<sup>' ) && str_contains( $h, '<sup>53,1</sup>' ), 'über die Kapitelgrenze', $h );
$h = ekg_bibel_1912( 'Lukas 2,1; 4,2' ); $ok( str_contains( $h, '<sup>2,1</sup>' ) && str_contains( $h, '<sup>4,2</sup>' ) && 2 === substr_count( $h, '<p>' ), 'zwei Stellen', $h );
$ok( '' === ekg_bibel_1912( 'Lukas 99,1' ) && '' === ekg_bibel_1912( 'Lukas 2,900' ) && '' === ekg_bibel_1912( 'Psalm 1; 119; 118' ), 'unbekannt oder zu lang: kein Text' );

$id = wp_insert_post( array( 'post_type' => 'veranstaltung', 'post_status' => 'publish', 'post_title' => 'Bibel-Probe' ) ); $ok( '' === ekg_bibeltext_html( $id ), 'ohne Bibelstelle nichts' );
update_post_meta( $id, 'ekg_bibelstelle', 'Psalm 23' ); $h = ekg_bibeltext_html( $id ); $ok( str_contains( $h, '<details' ) && str_contains( $h, 'mein Hirte' ) && str_contains( $h, 'Lutherbibel 1912' ) && ! str_contains( $h, '©' ), 'automatischer Text mit Quelle', $h );
update_post_meta( $id, 'ekg_bibeltext', wp_slash( "Erfundene Zeile \"eins\" <script>x</script>\n\nZeile zwei" ) ); $h = ekg_bibeltext_html( $id );
$ok( str_contains( $h, 'Erfundene Zeile' ) && str_contains( $h, '<p>Zeile zwei' ) && ! str_contains( $h, '<script' ) && ! str_contains( $h, 'mein Hirte' ) && str_contains( $h, '© 2016 Deutsche Bibelgesellschaft' ), 'eingefügter Text hat Vorrang, mit Copyright', $h );
$t = ekg_bibel_1912_text( '1. Könige 8,22-28' ); $ok( str_starts_with( $t, '22 Und ' ) && ! str_contains( $t, '<' ) && str_contains( ekg_bibel_1912_text( 'Lukas 2,1; 4,2' ), "\n\n4,2 " ), 'Text zum Vorausfüllen', $t );
$ok( '' === ekg_bibeltext_eigen( " $t\r\n", '1. Könige 8,22-28' ) && '' === ekg_bibeltext_eigen( $t, 'Psalm 23', '1. Könige 8,22-28' ) && 'Anderer Text' === ekg_bibeltext_eigen( ' Anderer Text', 'Psalm 23' ) && '' === ekg_bibeltext_eigen( '', '' ), 'unveränderter Text von 1912 zählt nicht als eigener' );
update_post_meta( $id, 'ekg_bibeltext', wp_slash( ekg_bibel_1912_text( 'Psalm 23' ) ) ); $h = ekg_bibeltext_html( $id ); $ok( str_contains( $h, 'Lutherbibel 1912' ) && ! str_contains( $h, '©' ), 'gespeicherter Text von 1912 bekommt kein falsches Copyright', $h );
$w = 'https://www.die-bibel.de/bibel/LU17/'; foreach ( array( '1. Könige 8,22-28' => array( '1KI.8.22-1KI.8.28' ), 'Psalm 23' => array( 'PSA.23' ), 'Joh 3,16' => array( 'JHN.3.16' ), 'Johannes 3,16.18-20' => array( 'JHN.3.16-JHN.3.20' ), 'Jesaja 52,13-53,12' => array( 'ISA.52.13-ISA.53.12' ), 'Lukas 2,1-20; Jesaja 9,1-6' => array( 'LUK.2.1-LUK.2.20', 'ISA.9.1-ISA.9.6' ), 'Offenbarung 21,1' => array( 'REV.21.1' ), 'Unklar' => array() ) as $s => $soll ) { $ist = ekg_bibel_2017_links( $s ); $ok( array_map( static fn( $x ) => $w . $x, $soll ) === $ist, "Link zu „{$s}“", $ist ); }
$a = rest_do_request( ( static function () { $r = new WP_REST_Request( 'GET', '/ekg/v1/bibeltext' ); $r->set_query_params( array( 'stelle' => 'Joh 3,16' ) ); return $r; } )() ); $ok( 200 === $a->get_status() && str_starts_with( $a->get_data()['text'], '16 Also hat Gott' ) && 1 === count( $a->get_data()['links'] ), 'Abruf für die Eingabefelder', $a->get_data() );
wp_delete_post( $id, true );
echo $f ? "$f FEHLER\n" : "alles in Ordnung\n";
