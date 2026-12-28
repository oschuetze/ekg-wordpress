<?php
/** Datums- und Zeitfelder in der Verwaltung und im Editor: TT.MM.JJJJ und 24 Stunden, unabhängig von der Sprache des Browsers. Gilt von selbst für die Felder aller Plugins. */

defined( 'ABSPATH' ) || exit;

add_action( 'admin_enqueue_scripts', static function (): void {
	wp_enqueue_style( 'ekg-datumsfeld', EKG_KERN_URL . 'assets/datumsfeld.css', array(), EKG_KERN_VERSION );
	wp_enqueue_script( 'ekg-datumsfeld', EKG_KERN_URL . 'assets/datumsfeld.js', array(), EKG_KERN_VERSION, true );
} );
