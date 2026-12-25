<?php
/**
 * Prüft alle Plugins und das Theme und packt sie für eine Veröffentlichung.
 *
 *   php werkzeuge/pakete.php ZIEL [ALTE-VERSIONEN.JSON] [STAND]
 *
 * ZIEL bekommt je Paket eine ZIP, dazu versionen.json (liest EKG Kern, siehe includes/updates.php) und neu.md mit den Änderungen
 * gegenüber der alten Liste. neu.md ist leer, wenn es nichts zu veröffentlichen gibt. Bricht ab, wenn ein geändertes Paket keine
 * höhere Version oder keinen Eintrag in AENDERUNGEN.md hat.
 */
$wurzel = dirname( __DIR__ );
$ziel   = $argv[1] ?? exit( "Aufruf: php werkzeuge/pakete.php ZIEL [ALTE-VERSIONEN.JSON] [STAND]\n" );
$alt    = is_file( $argv[2] ?? '' ) ? json_decode( file_get_contents( $argv[2] ), true, 512, JSON_THROW_ON_ERROR )['pakete'] : array();
$stand  = $argv[3] ?? 'test';
$fehler = array();
is_dir( $ziel ) || mkdir( $ziel, 0777, true );

/* AENDERUNGEN.md: „## paket 1.2.3“, darunter Punkte mit „- “. */
$aenderungen = array();
$aktuell     = null;
foreach ( file( $wurzel . '/AENDERUNGEN.md', FILE_IGNORE_NEW_LINES ) as $zeile ) {
	if ( preg_match( '/^## (\S+) (\S+)$/', $zeile, $t ) ) {
		$aktuell = array( $t[1], $t[2] );
	} elseif ( $aktuell && str_starts_with( $zeile, '- ' ) ) {
		$aenderungen[ $aktuell[0] ][ $aktuell[1] ][] = substr( $zeile, 2 );
	}
}

$pakete = array();
$neu    = '';
foreach ( glob( $wurzel . '/wp-content/{plugins,themes}/*', GLOB_BRACE | GLOB_ONLYDIR ) as $ordner ) {
	$slug  = basename( $ordner );
	$typ   = 'plugins' === basename( dirname( $ordner ) ) ? 'plugin' : 'theme';
	$haupt = file_get_contents( $ordner . ( 'plugin' === $typ ? "/$slug.php" : '/style.css' ) );
	$kopf  = static fn( string $feld ): string => preg_match( '/^[ \t*]*' . preg_quote( $feld, '/' ) . ':[ \t]*(.+)$/m', $haupt, $t ) ? trim( $t[1] ) : '';

	$dateien = array();
	foreach ( new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $ordner, FilesystemIterator::SKIP_DOTS ) ) as $datei ) {
		$dateien[ $slug . '/' . substr( $datei->getPathname(), strlen( $ordner ) + 1 ) ] = $datei->getPathname();
	}
	ksort( $dateien, SORT_STRING );
	$summen = '';
	foreach ( $dateien as $name => $pfad ) {
		$summen .= $name . ' ' . hash_file( 'sha256', $pfad ) . "\n";
	}

	$version = $kopf( 'Version' );
	$paket   = array(
		'typ'       => $typ,
		'name'      => $kopf( 'plugin' === $typ ? 'Plugin Name' : 'Theme Name' ),
		'version'   => $version,
		'wordpress' => $kopf( 'Requires at least' ),
		'php'       => $kopf( 'Requires PHP' ),
		'getestet'  => trim( file_get_contents( __DIR__ . '/getestet-bis.txt' ) ),
		'inhalt'    => hash( 'sha256', $summen ),
		'neu'       => array_slice( $aenderungen[ $slug ] ?? array(), 0, 5, true ),
	);
	if ( ! preg_match( '/^\d+(\.\d+)*$/', $version ) ) {
		$fehler[] = "$slug: Version fehlt oder ist ungültig.";
	}
	if ( preg_match( "/_VERSION'?(?:,| =) '([^']+)'/", $haupt, $t ) && $t[1] !== $version ) {
		$fehler[] = "$slug: Im Kopf steht Version $version, in der Konstante {$t[1]}.";
	}
	if ( '' === $kopf( 'Update URI' ) ) {
		$fehler[] = "$slug: Die Zeile „Update URI“ fehlt.";
	}
	$vorher = $alt[ $slug ] ?? null;
	if ( ! $vorher || $vorher['inhalt'] !== $paket['inhalt'] ) {
		if ( $vorher && ! version_compare( $version, $vorher['version'], '>' ) ) {
			$fehler[] = "$slug: geändert, aber die Version ist nicht höher als {$vorher['version']}.";
		}
		if ( empty( $aenderungen[ $slug ][ $version ] ) ) {
			$fehler[] = "$slug: In AENDERUNGEN.md fehlt „## $slug $version“.";
		}
		$neu .= "### {$paket['name']} $version\n\n- " . implode( "\n- ", $aenderungen[ $slug ][ $version ] ?? array() ) . "\n\n";
	}

	$zip = new ZipArchive();
	$zip->open( "$ziel/$slug.zip", ZipArchive::CREATE | ZipArchive::OVERWRITE );
	foreach ( $dateien as $name => $pfad ) {
		$zip->addFile( $pfad, $name );
	}
	$zip->close() || $fehler[] = "$slug: ZIP ließ sich nicht schreiben.";
	$pakete[ $slug ] = $paket;
}

if ( $fehler ) {
	fwrite( STDERR, implode( "\n", $fehler ) . "\n" );
	exit( 1 );
}
file_put_contents( "$ziel/versionen.json", json_encode( array( 'stand' => $stand, 'pakete' => $pakete ), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR ) . "\n" );
file_put_contents( "$ziel/neu.md", $neu );
echo '' === $neu ? "Nichts Neues gegenüber der letzten Veröffentlichung.\n" : $neu;
