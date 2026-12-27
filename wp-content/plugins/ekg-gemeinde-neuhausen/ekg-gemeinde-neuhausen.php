<?php
/**
 * Plugin Name:       EKG Gemeinde Neuhausen
 * Description:       Startwerte der Ev. Kirchengemeinde Neuhausen a.d.F. für „EKG Kern“: Name, Logo, soziale Medien, Kitas, Gottesdienstformen, Räume, ChurchTools-Nummern, Spendenkonto, YouTube-Kanal, Seiten und Menü, dazu Impressum und Datenschutzerklärung. Änderungen in WordPress haben Vorrang.
 * Version:           1.10.0
 * Requires at least: 7.0
 * Requires PHP:      8.1
 * Author:            Ev. Kirchengemeinde Neuhausen a.d.F.
 * License:           GPL-2.0-or-later
 * Update URI:        https://github.com/oschuetze/ekg-wordpress
 *
 * Alle Angaben stehen in gemeinde.json, längere Texte als Blöcke in seiten/NAME.html, der Aufbau ist in AGENTS.md beschrieben.
 */

defined( 'ABSPATH' ) || exit;

add_filter( 'ekg_gemeinde', static function ( array $d ): array {
	static $eigene = null;
	if ( null === $eigene ) {
		$eigene = json_decode( (string) file_get_contents( __DIR__ . '/gemeinde.json' ), true );
		$eigene = is_array( $eigene ) ? $eigene + array( 'logo' => __DIR__ . '/logo.png', 'icon' => __DIR__ . '/icon.png' ) : array();
	}
	return array_merge( $d, $eigene );
} );

/**
 * Texte ganzer Seiten: seiten/impressum.html füllt die Seite /impressum/.
 * EKG Kern (ab 0.10.0) trägt jeden Text genau einmal ein, und nur, wenn auf der Seite noch der unberührte Platzhalter steht.
 */
add_filter( 'ekg_bausteine', static function ( array $b ): array {
	foreach ( array( 'impressum' => 'Impressum', 'datenschutz' => 'Datenschutz' ) as $pfad => $titel ) {
		$datei = __DIR__ . '/seiten/' . $pfad . '.html';
		if ( is_readable( $datei ) ) {
			$b[ 'gemeinde-' . $pfad ] = array( 'seite' => array( 'pfad' => $pfad, 'titel' => $titel, 'text' => '', 'inhalt' => trim( (string) file_get_contents( $datei ) ) ) );
		}
	}
	return $b;
} );
