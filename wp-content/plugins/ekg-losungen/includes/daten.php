<?php
/** Jahrgänge lesen, prüfen, speichern und holen. Ein Jahrgang ist eine Option: MM-TT => [Losung, Stelle, Lehrtext, Stelle, Name des Tages]. */
defined( 'ABSPATH' ) || exit;

/** Nach den Nutzungsbedingungen dürfen nur Vorjahr, laufendes und folgendes Jahr bereitstehen. */
function ekg_losungen_jahre(): array {
	$jahr = (int) substr( ekg_heute(), 0, 4 );
	return array( $jahr - 1, $jahr, $jahr + 1 );
}

function ekg_losungen_jahrgang( int $jahr ): array {
	$d = get_option( 'ekg_losungen_' . $jahr, array() );
	return is_array( $d ) ? $d : array();
}

/** Losung eines Tages, null, wenn der Jahrgang fehlt. */
function ekg_losung( string $datum ): ?array {
	$t = ekg_losungen_jahrgang( (int) substr( $datum, 0, 4 ) )[ substr( $datum, 5 ) ] ?? null;
	return $t ? array_combine( array( 'losung', 'losung_stelle', 'lehrtext', 'lehrtext_stelle', 'tag' ), $t ) : null;
}

/** Holt die XML-Datei aus dem ZIP von losungen.de. Eine XML-Datei wird unverändert zurückgegeben. */
function ekg_losungen_entpacken( string $pfad ): string|WP_Error {
	$anfang = (string) file_get_contents( $pfad, false, null, 0, 4 );
	if ( "PK\x03\x04" !== $anfang ) {
		return (string) file_get_contents( $pfad, false, null, 0, 5 * MB_IN_BYTES );
	}
	if ( ! class_exists( 'ZipArchive' ) ) {
		return new WP_Error( 'ekg_losungen_zip', 'Der Server kann ZIP-Dateien nicht öffnen. Bitte die ZIP-Datei am Rechner entpacken und die XML-Datei hochladen.' );
	}
	$zip = new ZipArchive();
	if ( true !== $zip->open( $pfad ) ) {
		return new WP_Error( 'ekg_losungen_zip', 'Die ZIP-Datei ist beschädigt.' );
	}
	$inhalt = '';
	for ( $i = 0; $i < $zip->numFiles; $i++ ) {
		$e = $zip->statIndex( $i );
		if ( preg_match( '/\.xml$/i', $e['name'] ) && ! str_contains( $e['name'], '__MACOSX' ) && $e['size'] < 5 * MB_IN_BYTES ) {
			$inhalt = (string) $zip->getFromIndex( $i );
			break;
		}
	}
	$zip->close();
	return '' !== $inhalt ? $inhalt : new WP_Error( 'ekg_losungen_zip', 'In der ZIP-Datei ist keine XML-Datei. Bitte auf losungen.de das Format „XML“ herunterladen.' );
}

/** Liest einen Jahrgang aus dem XML von losungen.de und prüft, ob jeder Tag vollständig ist. @return array{jahr:int, tage:array}|WP_Error */
function ekg_losungen_lesen( string $xml ): array|WP_Error {
	$vorher = libxml_use_internal_errors( true );
	$baum   = str_contains( $xml, '<!DOCTYPE' ) || str_contains( $xml, '<!ENTITY' ) ? false : simplexml_load_string( $xml, 'SimpleXMLElement', LIBXML_NONET );
	libxml_clear_errors();
	libxml_use_internal_errors( $vorher );
	if ( ! $baum || ! isset( $baum->Losungen ) ) {
		return new WP_Error( 'ekg_losungen_format', 'Das ist keine Losungen-Datei im Format XML von losungen.de.' );
	}
	$jahre = array();
	$tage  = array();
	foreach ( $baum->Losungen as $z ) {
		$datum = ekg_datum( substr( trim( (string) $z->Datum ), 0, 10 ) );
		$texte = array_map( static fn( $w ) => trim( wp_check_invalid_utf8( (string) $w ) ), array( $z->Losungstext, $z->Losungsvers, $z->Lehrtext, $z->Lehrtextvers ) );
		if ( $datum && ! in_array( '', $texte, true ) ) {
			$jahre[ (int) substr( $datum, 0, 4 ) ] = true;
			$tage[ substr( $datum, 5 ) ]           = array( ...$texte, trim( (string) $z->Sonntag ) );
		}
	}
	if ( 1 !== count( $jahre ) ) {
		return new WP_Error( 'ekg_losungen_jahr', $jahre ? 'Die Datei enthält mehrere Jahre.' : 'In der Datei stehen keine vollständigen Tage.' );
	}
	$jahr  = array_key_first( $jahre );
	$fehlt = array();
	for ( $t = new DateTimeImmutable( $jahr . '-01-01' ); (int) $t->format( 'Y' ) === $jahr; $t = $t->modify( '+1 day' ) ) {
		if ( ! isset( $tage[ $t->format( 'm-d' ) ] ) ) {
			$fehlt[] = $t->format( 'j.n.' );
		}
	}
	if ( $fehlt ) {
		return new WP_Error( 'ekg_losungen_luecken', sprintf( 'Im Jahrgang %d fehlen %d Tage: %s', $jahr, count( $fehlt ), implode( ', ', array_slice( $fehlt, 0, 8 ) ) . ( count( $fehlt ) > 8 ? ' …' : '' ) ) );
	}
	ksort( $tage );
	return array( 'jahr' => $jahr, 'tage' => $tage );
}

/** @return int|WP_Error Jahr des gespeicherten Jahrgangs */
function ekg_losungen_uebernehmen( string $pfad ): int|WP_Error {
	$xml = ekg_losungen_entpacken( $pfad );
	$d   = is_wp_error( $xml ) ? $xml : ekg_losungen_lesen( $xml );
	if ( is_wp_error( $d ) ) {
		return $d;
	}
	if ( ! in_array( $d['jahr'], ekg_losungen_jahre(), true ) ) {
		return new WP_Error( 'ekg_losungen_jahr', sprintf( 'Der Jahrgang %d darf nach den Nutzungsbedingungen nicht verwendet werden. Erlaubt sind %s.', $d['jahr'], implode( ', ', ekg_losungen_jahre() ) ) );
	}
	update_option( 'ekg_losungen_' . $d['jahr'], $d['tage'], false );
	do_action( 'ekg_anzeige_geaendert' );
	return $d['jahr'];
}

/** Holt einen Jahrgang direkt von losungen.de. */
function ekg_losungen_holen( int $jahr ): int|WP_Error {
	require_once ABSPATH . 'wp-admin/includes/file.php';
	$url   = sprintf( (string) apply_filters( 'ekg_losungen_adresse', 'https://www.losungen.de/fileadmin/media-losungen/download/Losung_%d_XML.zip' ), $jahr );
	$datei = download_url( $url, 30 );
	if ( is_wp_error( $datei ) ) {
		return new WP_Error( 'ekg_losungen_netz', 'Der Jahrgang ' . $jahr . ' ließ sich nicht von losungen.de laden (' . $datei->get_error_message() . '). Bitte die Datei im Browser herunterladen und unten hochladen.' );
	}
	$e = ekg_losungen_uebernehmen( $datei );
	wp_delete_file( $datei );
	return ! is_wp_error( $e ) && $e !== $jahr ? new WP_Error( 'ekg_losungen_jahr', 'losungen.de lieferte einen anderen Jahrgang als ' . $jahr . '.' ) : $e;
}

/** Diese Jahrgänge braucht die Website jetzt: das laufende Jahr und ab November das nächste. */
function ekg_losungen_fehlend(): array {
	$heute = ekg_heute();
	$jahre = array( (int) substr( $heute, 0, 4 ) );
	if ( (int) substr( $heute, 5, 2 ) >= 11 ) {
		$jahre[] = $jahre[0] + 1;
	}
	return array_values( array_filter( $jahre, static fn( $j ) => ! ekg_losungen_jahrgang( $j ) ) );
}

/** Täglich: Fehlendes holen, Altes löschen, bei Misserfolg höchstens einmal pro Woche erinnern. */
function ekg_losungen_taeglich(): void {
	foreach ( range( ekg_losungen_jahre()[0] - 5, ekg_losungen_jahre()[0] - 1 ) as $alt ) {
		delete_option( 'ekg_losungen_' . $alt );
	}
	$fehler = array();
	foreach ( ekg_losungen_fehlend() as $jahr ) {
		$e = ekg_losungen_holen( $jahr );
		if ( is_wp_error( $e ) ) {
			$fehler[ $jahr ] = $e->get_error_message();
		}
	}
	update_option( 'ekg_losungen_fehler', $fehler, false );
	$heute    = ekg_heute();
	$dringend = isset( $fehler[ (int) substr( $heute, 0, 4 ) ] ) || substr( $heute, 5, 2 ) === '12';
	$zuletzt  = (string) get_option( 'ekg_losungen_erinnert', '' );
	if ( $fehler && $dringend && ( ! $zuletzt || strtotime( $heute ) - strtotime( $zuletzt ) >= WEEK_IN_SECONDS ) ) {
		update_option( 'ekg_losungen_erinnert', $heute, false );
		wp_mail( get_option( 'ekg_losungen_mail' ) ?: get_option( 'admin_email' ), 'Tageslosungen ' . implode( ' und ', array_keys( $fehler ) ) . ' fehlen noch',
			"Die Website konnte die Losungen nicht selbst laden. Bitte einmal von Hand hochladen, das dauert wenige Minuten:\n\n1. Auf https://www.losungen.de/download das Format „XML“ für " . implode( ' und ', array_keys( $fehler ) ) . " herunterladen.\n2. Die ZIP-Datei hier hochladen: " . admin_url( 'admin.php?page=ekg-losungen' ) . "\n\nMeldung: " . implode( ' ', $fehler ) );
	}
}
add_action( 'ekg_losungen_taeglich', 'ekg_losungen_taeglich' );
add_action( 'init', static function (): void {
	if ( ! wp_next_scheduled( 'ekg_losungen_taeglich' ) ) {
		wp_schedule_event( time(), 'daily', 'ekg_losungen_taeglich' );
	}
} );
