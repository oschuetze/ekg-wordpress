<?php
/**
 * Plugin Name:       EKG Social Media teilen
 * Description:       Teilt Beiträge, Seiten und Termine der Website auf Facebook, Instagram und im Google-Unternehmensprofil. Sofort oder zu einer geplanten Zeit, auch mit vorbereiteten Beiträgen nur für Social Media. Eigener Text pro Kanal, Bildzuschnitt per Fokuspunkt, kein Abo.
 * Version:           0.9.0
 * Requires at least: 6.5
 * Requires PHP:      8.1
 * Author:            Ev. Kirchengemeinde Neuhausen a.d.F.
 * License:           GPL-2.0-or-later
 * Update URI:        https://github.com/oschuetze/ekg-wordpress
 * Text Domain:       ekg-social
 */

defined( 'ABSPATH' ) || exit;

define( 'EKG_SOCIAL_VERSION', '0.9.0' );
define( 'EKG_SOCIAL_FILE', __FILE__ );
define( 'EKG_SOCIAL_DIR', plugin_dir_path( __FILE__ ) );
define( 'EKG_SOCIAL_URL', plugin_dir_url( __FILE__ ) );

require_once EKG_SOCIAL_DIR . 'includes/class-crypt.php';
require_once EKG_SOCIAL_DIR . 'includes/class-http.php';
require_once EKG_SOCIAL_DIR . 'includes/class-settings.php';
require_once EKG_SOCIAL_DIR . 'includes/class-meta.php';
require_once EKG_SOCIAL_DIR . 'includes/class-google.php';
require_once EKG_SOCIAL_DIR . 'includes/class-images.php';
require_once EKG_SOCIAL_DIR . 'includes/class-fokusfeld.php';
require_once EKG_SOCIAL_DIR . 'includes/class-canva.php';
require_once EKG_SOCIAL_DIR . 'includes/class-canva-bild.php';
require_once EKG_SOCIAL_DIR . 'includes/class-instagram-bild.php';
require_once EKG_SOCIAL_DIR . 'includes/class-formatfilter.php';
require_once EKG_SOCIAL_DIR . 'includes/class-share.php';
require_once EKG_SOCIAL_DIR . 'includes/class-vorschlag.php';
require_once EKG_SOCIAL_DIR . 'includes/class-beitrag.php';
require_once EKG_SOCIAL_DIR . 'includes/class-planung.php';
require_once EKG_SOCIAL_DIR . 'includes/class-ki.php';
require_once EKG_SOCIAL_DIR . 'includes/class-statistik.php';
require_once EKG_SOCIAL_DIR . 'includes/class-woche.php';
require_once EKG_SOCIAL_DIR . 'includes/class-linkseite.php';
require_once EKG_SOCIAL_DIR . 'includes/class-uebersicht.php';
require_once EKG_SOCIAL_DIR . 'includes/class-editor.php';

add_action( 'plugins_loaded', static function () {
	EKG_Social_Settings::init();
	EKG_Social_Images::init();
	EKG_Social_Fokusfeld::init();
	EKG_Social_Canva::init();
	EKG_Social_Canva_Bild::init();
	EKG_Social_Formatfilter::init();
	EKG_Social_Share::init();
	EKG_Social_Beitrag::init();
	EKG_Social_Planung::init();
	EKG_Social_KI::init();
	EKG_Social_Statistik::init();
	EKG_Social_Woche::init();
	EKG_Social_Linkseite::init();
	EKG_Social_Uebersicht::init();
	EKG_Social_Editor::init();
} );

/**
 * Inhaltstypen, in denen die Seitenleiste „Teilen“ erscheint.
 * Das Theme kann die Liste über den Filter erweitern.
 */
function ekg_social_post_types(): array {
	return apply_filters( 'ekg_social_post_types', array( 'post', 'page', 'veranstaltung', EKG_Social_Beitrag::TYP ) );
}

/** Mit EKG Kern ab 0.19: Arbeitskopie einer Änderung an Veröffentlichtem. Geteilt wird immer das Original. */
function ekg_social_arbeitskopie( int $id ): bool {
	return function_exists( 'ekg_aenderung_original' ) && ekg_aenderung_original( $id ) > 0;
}
