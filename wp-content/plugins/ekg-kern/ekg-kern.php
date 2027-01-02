<?php
/**
 * Plugin Name:       EKG Kern
 * Description:       Grundfunktionen der Gemeinde-Website: Bereiche (Kirchengemeinde und zum Beispiel Kitas), Personen, Öffnungszeiten, Jahreslosung, Kontaktformulare, Mailrahmen, Bildnachweise und Freigabe je Bereich.
 * Version:           0.48.1
 * Requires at least: 7.0
 * Requires PHP:      8.1
 * Author:            Ev. Kirchengemeinde Neuhausen a.d.F.
 * License:           GPL-2.0-or-later
 * Update URI:        https://github.com/oschuetze/ekg-wordpress
 * Text Domain:       ekg-kern
 */

defined( 'ABSPATH' ) || exit;

define( 'EKG_KERN_VERSION', '0.48.1' );
define( 'EKG_KERN_DIR', plugin_dir_path( __FILE__ ) );
define( 'EKG_KERN_URL', plugin_dir_url( __FILE__ ) );

require_once EKG_KERN_DIR . 'includes/hilfen.php';
require_once EKG_KERN_DIR . 'includes/blockauswahl.php';
require_once EKG_KERN_DIR . 'includes/class-krypt.php';
require_once EKG_KERN_DIR . 'includes/ki.php';
require_once EKG_KERN_DIR . 'includes/ki-verbrauch.php';
require_once EKG_KERN_DIR . 'includes/ki-wordpress.php';
require_once EKG_KERN_DIR . 'includes/bereiche.php';
require_once EKG_KERN_DIR . 'includes/profil.php';
require_once EKG_KERN_DIR . 'includes/oeffnungszeiten.php';
require_once EKG_KERN_DIR . 'includes/personen.php';
require_once EKG_KERN_DIR . 'includes/personenreihe.php';
require_once EKG_KERN_DIR . 'includes/jahreslosung.php';
require_once EKG_KERN_DIR . 'includes/bildnachweis.php';
require_once EKG_KERN_DIR . 'includes/bildausschnitt.php';
require_once EKG_KERN_DIR . 'includes/teaserbild.php';
require_once EKG_KERN_DIR . 'includes/webp.php';
require_once EKG_KERN_DIR . 'includes/bildverwendung.php';
require_once EKG_KERN_DIR . 'includes/mail.php';
require_once EKG_KERN_DIR . 'includes/kontakt.php';
require_once EKG_KERN_DIR . 'includes/redaktion.php';
require_once EKG_KERN_DIR . 'includes/rechte.php';
require_once EKG_KERN_DIR . 'includes/aenderungen.php';
require_once EKG_KERN_DIR . 'includes/freigabe.php';
require_once EKG_KERN_DIR . 'includes/vorschau.php';
require_once EKG_KERN_DIR . 'includes/inhalte.php';
require_once EKG_KERN_DIR . 'includes/stellen.php';
require_once EKG_KERN_DIR . 'includes/startbox.php';
require_once EKG_KERN_DIR . 'includes/startfoto.php';
require_once EKG_KERN_DIR . 'includes/inhaltsbloecke.php';
require_once EKG_KERN_DIR . 'includes/benutzerprofil.php';
require_once EKG_KERN_DIR . 'includes/kommentare.php';
require_once EKG_KERN_DIR . 'includes/bausteine.php';
require_once EKG_KERN_DIR . 'includes/einrichtung.php';
require_once EKG_KERN_DIR . 'includes/verwaltung.php';
require_once EKG_KERN_DIR . 'includes/abkuerzungen.php';
require_once EKG_KERN_DIR . 'includes/dashboard.php';
require_once EKG_KERN_DIR . 'includes/datumsfeld.php';
require_once EKG_KERN_DIR . 'includes/zwei-faktor.php';
require_once EKG_KERN_DIR . 'includes/suchmaschinen.php';
require_once EKG_KERN_DIR . 'includes/updates.php';

register_activation_hook( __FILE__, static function () {
	ekg_bereiche_registrieren();
	ekg_personen_registrieren();
	ekg_jahreslosung_registrieren();
	if ( ! term_exists( EKG_HAUPTBEREICH, 'bereich' ) ) {
		add_option( 'ekg_startwerte', array() );   // neue Installation, kein Bestand aus einer Fassung vor 0.8.0
	}
	ekg_bereiche_anlegen();
	ekg_rollen_anlegen();
	flush_rewrite_rules();
} );

register_deactivation_hook( __FILE__, static function () {
	wp_clear_scheduled_hook( 'ekg_herzschlag' );
	flush_rewrite_rules();
} );
