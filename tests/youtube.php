<?php
/** Prüft ekg-youtube gegen ein nachgebautes YouTube. wp eval-file tests/youtube.php, nur im Test-WordPress. */
$f = 0; $ok = static function ( $g, string $w, $i = '' ) use ( &$f ): void { if ( ! $g ) { ++$f; } echo $g ? 'ok     ' : 'FEHLER ', $w, $g ? '' : ' ' . wp_json_encode( $i, JSON_UNESCAPED_UNICODE ), "\n"; };
foreach ( get_posts( array( 'post_type' => 'veranstaltung', 'numberposts' => -1, 'post_status' => 'any', 's' => 'YT-Test' ) ) as $v ) { wp_delete_post( $v->ID, true ); }
foreach ( get_posts( array( 'post_type' => 'ekg_video', 'numberposts' => -1, 'post_status' => 'any' ) ) as $v ) { ekg_video_loeschen( $v->ID ); }
$gd = static function ( string $titel, string $beginn ): int { $id = wp_insert_post( array( 'post_type' => 'veranstaltung', 'post_status' => 'publish', 'post_title' => $titel ) ); update_post_meta( $id, 'ekg_beginn', $beginn ); wp_set_object_terms( $id, 'gottesdienst', 'terminart' ); return $id; };
$a = $gd( 'YT-Test Sonntag', '2026-11-08T10:00' ); $b = $gd( 'YT-Test Ostern früh', '2026-04-05T06:00' ); $c = $gd( 'YT-Test Ostern', '2026-04-05T10:00' );
foreach ( array( 'Predigt 14.05.2026 - 1. Könige 8, 22-28' => array( '2026-05-14', '' ), 'Gottesdienst 6. April 2026, 10.30 Uhr' => array( '2026-04-06', '10:30' ), 'Predigt 1.2.26' => array( '2026-02-01', '' ), 'Online Weihnachtsgottesdienst 24 12 2026 Neuhausen' => array( '2026-12-24', '' ), 'Predigt 31.02.2026' => array( '', '' ), 'Jugendvideo 2026' => array( '', '' ), '05.04.2026 um 10 Uhr' => array( '2026-04-05', '10:00' ) ) as $t => $soll ) { $ok( $soll === ekg_video_datum( $t ), 'Datum in „' . $t . '“', ekg_video_datum( $t ) ); }
$videos = array( 'aaaaaaaaaa1' => 'Predigt 08.11.2026 - Micha 4', 'aaaaaaaaaa2' => 'Osterpredigt 05.04.2026, 10 Uhr', 'aaaaaaaaaa3' => 'Jugend & Musik' ); $weg = array(); $stoerung = false; $plan = array();
$mock = static function ( $x, $arg, $url ) use ( &$videos, &$weg, &$stoerung, &$plan ) {
	$r = static fn( $t, $c = 200 ) => array( 'headers' => array(), 'body' => $t, 'response' => array( 'code' => $c, 'message' => '' ), 'cookies' => array(), 'filename' => null );
	if ( str_contains( $url, 'i.ytimg.com' ) ) { return str_contains( $url, 'maxres' ) ? $r( '', 404 ) : $r( file_get_contents( '/mnt/project-files/entwurf-e3/prototypen/assets/fotos/adventskranz.jpg' ) ); }
	if ( $stoerung ) { return $r( '{"error":{"message":"Quota <b>x</b>"}}', 503 ); }
	if ( str_contains( $url, 'feeds/videos.xml' ) ) { $e = ''; foreach ( $videos as $id => $t ) { $e .= '<entry><yt:videoId>' . $id . '</yt:videoId><title>' . esc_html( $t ) . '</title><published>2026-11-0' . ( substr( $id, -1 ) ) . 'T12:00:00+00:00</published></entry>'; } return $r( '<?xml version="1.0"?><feed xmlns:yt="http://www.youtube.com/xml/schemas/2015" xmlns="http://www.w3.org/2005/Atom">' . $e . '</feed>' ); }
	if ( str_contains( $url, 'oembed' ) ) { foreach ( $weg as $id ) { if ( str_contains( $url, $id ) ) { return $r( 'Not Found', 404 ); } } return $r( '{"title":"Neuer Titel"}' ); }
	if ( str_contains( $url, 'playlistItems' ) ) { $plan[] = $url; return $r( wp_json_encode( array( 'items' => array_map( static fn( $i ) => array( 'contentDetails' => array( 'videoId' => $i ) ), array_keys( $videos ) ) ) ) ); }
	if ( str_contains( $url, 'v3/videos' ) ) { return $r( wp_json_encode( array( 'items' => array_map( static fn( $i, $t ) => array( 'id' => $i, 'snippet' => array( 'title' => $t, 'publishedAt' => '2026-11-01T10:00:00Z', 'liveBroadcastContent' => 'Geplant' === $t ? 'upcoming' : 'none' ), 'status' => array( 'privacyStatus' => 'Privat' === $t ? 'private' : 'public' ) ), array_keys( $videos ), $videos ) ) ) ); }
	return $x;
};
add_filter( 'pre_http_request', $mock, 10, 3 );
$o = get_option( 'ekg_youtube' ); $ok( 'UCgc7PtX5kUHSvxPEo-YSyfg' === $o['kanal'], 'Kanal kommt aus dem Gemeinde-Plugin', $o ); update_option( 'ekg_youtube', array( 'schluessel' => '' ) + $o );
$n = ekg_youtube_abrufen(); $ok( 3 === $n, 'Feed ohne Schlüssel: drei neue Videos', $n );
$v = static fn( $id ) => array_map( static fn( $k ) => get_post_meta( ekg_video_finden( $id ), $k, true ), array( 'ekg_termin', 'ekg_termin_datum', 'ekg_zuordnung' ) );
$ok( array( (string) $a, '2026-11-08', 'auto' ) === $v( 'aaaaaaaaaa1' ), 'ein Gottesdienst: automatisch', $v( 'aaaaaaaaaa1' ) );
$ok( array( (string) $c, '2026-04-05', 'vorschlag' ) === $v( 'aaaaaaaaaa2' ), 'mehrere: Vorschlag nach Uhrzeit', $v( 'aaaaaaaaaa2' ) );
$ok( '' === $v( 'aaaaaaaaaa3' )[2] && 'Jugend &amp; Musik' === get_the_title( ekg_video_finden( 'aaaaaaaaaa3' ) ) || 'Jugend &#038; Musik' === get_the_title( ekg_video_finden( 'aaaaaaaaaa3' ) ), 'ohne Datum nur in der Liste', get_the_title( ekg_video_finden( 'aaaaaaaaaa3' ) ) );
$ok( 1 === count( ekg_videos_offen() ) && ! ekg_videos_zum_termin( $c, '2026-04-05' ), 'Vorschlag ist noch nicht öffentlich' );
$link = static function (): string { ob_start(); ekg_youtube_tabelle( array( get_post( ekg_video_finden( 'aaaaaaaaaa2' ) ) ) ); return (string) ob_get_clean(); };
$ok( ! str_contains( $link(), 'Gottesdienst ansehen' ), 'Verwaltung: Vorschlag ohne Link zum Gottesdienst' );
ekg_video_verknuepfen( ekg_video_finden( 'aaaaaaaaaa2' ), $b, '2026-04-05', 'hand' ); $videos['aaaaaaaaaa2'] = 'Osterpredigt 05.04.2026, 10 Uhr neu'; ekg_youtube_abrufen();
$ok( array( (string) $b, '2026-04-05', 'hand' ) === $v( 'aaaaaaaaaa2' ) && 1 === count( ekg_videos_zum_termin( $b, '2026-04-05' ) ), 'Handarbeit bleibt nach neuem Titel', $v( 'aaaaaaaaaa2' ) );
$ok( str_contains( $link(), 'href="' . esc_url( get_permalink( $b ) ) . '"' ) && str_contains( $link(), 'Gottesdienst ansehen' ), 'Verwaltung: Link zum zugeordneten Gottesdienst' );
$ok( 0 === ekg_youtube_abrufen(), 'zweiter Abruf legt nichts doppelt an' ); $ok( is_file( ekg_video_bildpfad( 'aaaaaaaaaa1' ) ), 'Vorschaubild liegt auf dem eigenen Server' );
unset( $videos['aaaaaaaaaa3'], $videos['aaaaaaaaaa1'] ); $weg = array( 'aaaaaaaaaa3' ); foreach ( array( 'aaaaaaaaaa1', 'aaaaaaaaaa3' ) as $i ) { update_post_meta( ekg_video_finden( $i ), 'ekg_yt_stand', time() - 21 * DAY_IN_SECONDS ); }
ekg_youtube_abrufen(); $ok( ! ekg_video_finden( 'aaaaaaaaaa3' ) && ! is_file( ekg_video_bildpfad( 'aaaaaaaaaa3' ) ) && 'Neuer Titel' === get_the_title( ekg_video_finden( 'aaaaaaaaaa1' ) ), 'ohne Schlüssel: Gelöschtes verschwindet, Altes wird aufgefrischt' );
$videos = array( 'aaaaaaaaaa1' => 'Predigt 08.11.2026 - Micha 4', 'aaaaaaaaaa4' => 'Geplant', 'aaaaaaaaaa5' => 'Privat', 'aaaaaaaaaa6' => 'Alt 1.1.2020' );
update_option( 'ekg_youtube', array( 'schluessel' => EKG_Krypt::verschluesseln( 'geheim123' ) ) + $o ); ekg_youtube_abrufen( true );
$ok( ekg_video_finden( 'aaaaaaaaaa6' ) && ! ekg_video_finden( 'aaaaaaaaaa4' ) && ! ekg_video_finden( 'aaaaaaaaaa5' ) && ! ekg_video_finden( 'aaaaaaaaaa2' ), 'mit Schlüssel: alle öffentlichen, Fehlendes verschwindet' );
$ok( str_contains( $plan[0], 'playlistId=UUgc7PtX5kUHSvxPEo-YSyfg' ), 'Liste der Uploads', $plan[0] );
$stoerung = true; $e = ekg_youtube_abrufen( true ); $ok( is_wp_error( $e ) && ekg_video_finden( 'aaaaaaaaaa6' ) && ! str_contains( $e->get_error_message(), 'geheim' ), 'Störung löscht nichts und verrät keinen Schlüssel', is_wp_error( $e ) ? $e->get_error_message() : $e );
foreach ( array( 'https://youtu.be/aaaaaaaaaa1?t=3', 'https://www.youtube.com/watch?x=1&v=aaaaaaaaaa1', 'https://www.youtube.com/live/aaaaaaaaaa1', 'aaaaaaaaaa1' ) as $u ) { $ok( 'aaaaaaaaaa1' === ekg_youtube_id_aus( $u ), 'ID aus ' . $u ); } $ok( '' === ekg_youtube_id_aus( 'https://evil.example/' ), 'fremde Adresse abgelehnt' );
/* Bestand für die Ansicht */
$stoerung = false; update_option( 'ekg_youtube', array( 'schluessel' => '' ) + $o ); $videos = array( 'aaaaaaaaaa1' => 'Predigt 08.11.2026 - Micha 4, 1-5 - Schwerter zu Pflugscharen', 'aaaaaaaaaa2' => 'Osterpredigt 05.04.2026, 10 Uhr', 'aaaaaaaaaa3' => 'Jugend & Musik: Rückblick auf die Freizeit' ); ekg_youtube_abrufen();
echo $f ? "$f FEHLER\n" : "alles in Ordnung\n"; echo get_permalink( $a ), "\n"; exit( $f ? 1 : 0 );
