<?php
/** WebP-Fassungen von PNG-Bildern: anlegen, ausgeben, erneuern, löschen. wp eval-file tests/webp.php. Räumt hinter sich auf. */
$n = $f = 0;
$ok = static function ( bool $gut, string $was, $ist = null ) use ( &$n, &$f ): void { ++$n; if ( ! $gut ) { ++$f; echo 'FEHLER ', $was, null === $ist ? '' : ' | ist: ' . wp_json_encode( $ist, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ), "\n"; } };
require_once ABSPATH . 'wp-admin/includes/image.php'; require_once ABSPATH . 'wp-admin/includes/file.php'; require_once ABSPATH . 'wp-admin/includes/media.php';
$weg = array();
$hoch = static function ( string $name, callable $malen, bool $farbtabelle = false, string $einschub = '' ) use ( &$weg ): int {
	$g = $farbtabelle ? imagecreate( 1700, 900 ) : imagecreatetruecolor( 1700, 900 ); $malen( $g ); $t = wp_tempnam( $name ); str_ends_with( $name, '.png' ) ? imagepng( $g, $t ) : imagejpeg( $g, $t );
	if ( $einschub ) { $d = file_get_contents( $t ); file_put_contents( $t, substr( $d, 0, 33 ) . pack( 'N', 8 ) . $einschub . pack( 'NN', 1, 0 ) . pack( 'N', crc32( $einschub . pack( 'NN', 1, 0 ) ) ) . substr( $d, 33 ) ); }
	$id = media_handle_sideload( array( 'name' => $name, 'tmp_name' => $t ), 0, 'Test WebP' ); return $weg[] = is_wp_error( $id ) ? wp_die( $id ) : $id;
};
$bunt = static function ( $g ): void { imagealphablending( $g, false ); imagesavealpha( $g, true ); for ( $x = 0; $x < 1700; $x += 2 ) { for ( $y = 0; $y < 900; $y += 2 ) { imagefilledrectangle( $g, $x, $y, $x + 1, $y + 1, imagecolorallocatealpha( $g, (int) ( $x / 8 + ( $x * $y ) % 23 ), (int) ( $y / 4 ) % 256, 90 + ( $x ^ $y ) % 31, 0 ) ); } } imagefilledrectangle( $g, 0, 0, 200, 200, imagecolorallocatealpha( $g, 0, 0, 0, 127 ) ); };
$dateien = static fn( int $id ): array => array_map( 'basename', glob( ekg_webp_ordner()[0] . "/$id-*" ) ?: array() );
$plan = static function (): void { wp_clear_scheduled_hook( EKG_WEBP_HAKEN ); }; $plan();

$b = $hoch( 'webp-test.png', $bunt ); $original = get_attached_file( $b ); $summe = md5_file( $original );
$ok( (bool) wp_next_scheduled( EKG_WEBP_HAKEN ), 'nach dem Hochladen eingeplant' );
$vorher = wp_get_attachment_image( $b, 'large' ); $ok( ! str_contains( $vorher, '.webp' ), 'vorher PNG' );
$plan(); do_action( EKG_WEBP_HAKEN );
$w = get_post_meta( $b, EKG_WEBP_META, true ); $gross = count( array_unique( array_column( wp_get_attachment_metadata( $b )['sizes'], 'file' ) ) ) + 1;
$ok( count( $w['dateien'] ) === $gross && count( $dateien( $b ) ) === $gross, 'eine Fassung je Größe', $w );
$ok( md5_file( $original ) === $summe, 'Original unverändert' );
$e = ekg_webp_ordner()[0] . '/' . $w['dateien'][ wp_basename( $original ) ]; $ok( filesize( $e ) < filesize( $original ) * 0.7, 'deutlich kleiner', array( filesize( $original ), filesize( $e ) ) );
$ok( array_slice( getimagesize( $e ), 0, 2 ) === array( 1700, 900 ) && 'image/webp' === wp_get_image_mime( $e ), 'gleiche Maße' );
$g = imagecreatefromwebp( $e ); $ok( ( imagecolorat( $g, 50, 50 ) >> 24 & 127 ) > 120 && ( imagecolorat( $g, 900, 500 ) >> 24 & 127 ) < 5, 'durchsichtige Stellen bleiben' );

$nach = wp_get_attachment_image( $b, 'large' ); $ok( ! str_contains( $nach, '.png' ) && substr_count( $nach, '.webp' ) === substr_count( $vorher, '.png' ), 'src und srcset getauscht', $nach );
$ok( preg_replace( '/ (src|srcset)="[^"]*"/', '', $nach ) === preg_replace( '/ (src|srcset)="[^"]*"/', '', $vorher ), 'sonst bleibt alles gleich' );
preg_match_all( '#https?://[^ "]+\.webp#', $nach, $t ); $ok( $t[0] && ! array_filter( $t[0], static fn( $u ) => ! is_file( str_replace( ekg_webp_ordner()[1], ekg_webp_ordner()[0], $u ) ) ), 'alle Dateien vorhanden' );
$url = wp_get_attachment_image_url( $b, 'large' ); $ok( str_ends_with( $url, '.png' ), 'Adresse für Mails und Social Media bleibt PNG', $url );
$text = '<figure class="wp-block-image size-large"><a href="' . wp_get_attachment_url( $b ) . '"><img src="' . $url . '" alt="A &amp; B" class="wp-image-' . $b . '"/></a></figure>';
$aus = wp_filter_content_tags( $text ); $ok( 1 === substr_count( $aus, '.png' ) && str_contains( $aus, 'A &amp; B' ) && substr_count( $aus, '.webp' ) > 2, 'Bild im Text getauscht, Link zum Original bleibt', $aus );
set_current_screen( 'upload' ); $ok( ! str_contains( wp_get_attachment_image( $b, 'large' ), '.webp' ), 'Verwaltung zeigt PNG' ); unset( $GLOBALS['current_screen'] );
add_filter( 'wp_doing_cron', '__return_true' ); $ok( ! str_contains( wp_filter_content_tags( $text ), '.webp' ), 'Hintergrundlauf (Newsletter) bekommt PNG' ); remove_filter( 'wp_doing_cron', '__return_true' );

/* Bearbeitet: alte Fassungen gelten nicht mehr */
wp_update_attachment_metadata( $b, wp_get_attachment_metadata( $b ) ); $ok( ! str_contains( wp_get_attachment_image( $b, 'large' ), '.webp' ) && wp_next_scheduled( EKG_WEBP_HAKEN ), 'nach dem Bearbeiten zuerst PNG, neu eingeplant' );
do_action( EKG_WEBP_HAKEN ); $ok( str_contains( wp_get_attachment_image( $b, 'large' ), '.webp' ) && count( $dateien( $b ) ) === $gross, 'danach wieder WebP, nichts bleibt liegen' );

/* Sonderfälle */
$p = $hoch( 'webp-farbtabelle.png', static function ( $g ): void { for ( $i = 0; $i < 200; $i++ ) { $c[] = imagecolorallocate( $g, $i, 255 - $i, ( $i * 7 ) % 256 ); } for ( $x = 0; $x < 1700; $x += 3 ) { for ( $y = 0; $y < 900; $y += 3 ) { imagefilledrectangle( $g, $x, $y, $x + 2, $y + 2, $c[ ( $x * 13 + $y * $y ) % 200 ] ); } } }, true );
$a = $hoch( 'webp-bewegt.png', $bunt, false, 'acTL' ); $j = $hoch( 'webp-foto.jpg', $bunt ); do_action( EKG_WEBP_HAKEN );
$ok( is_array( get_post_meta( $p, EKG_WEBP_META, true ) ) && ! array_filter( $dateien( $p ), static fn( $d ) => ! filesize( ekg_webp_ordner()[0] . '/' . $d ) ), 'Farbtabelle: keine leere Datei', $dateien( $p ) );
$ok( array() === $dateien( $a ), 'bewegtes PNG bleibt' ); $ok( array() === $dateien( $j ) && ! metadata_exists( 'post', $j, EKG_WEBP_META ), 'JPEG bleibt' );
$ok( ! get_posts( array( 'post_type' => 'attachment', 'post_status' => 'any', 'post_mime_type' => 'image/png', 'fields' => 'ids', 'meta_query' => array( array( 'key' => EKG_WEBP_META, 'compare' => 'NOT EXISTS' ) ) ) ) , 'alle PNG der Mediathek sind erledigt' );
foreach ( $weg as $id ) { wp_delete_attachment( $id, true ); $ok( array() === $dateien( $id ), 'mit dem Bild gelöscht' ); } $plan();
echo $f ? "$f von $n FEHLER\n" : "$n Prüfungen in Ordnung\n";
