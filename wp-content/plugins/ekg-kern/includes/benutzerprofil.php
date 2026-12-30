<?php
/**
 * Aufgeräumtes Benutzerprofil: Felder, die hier niemand braucht, sind ausgeblendet.
 *
 * Sie bleiben im Formular und werden beim Speichern unverändert mitgeschickt. So gehen vorhandene Angaben nicht verloren.
 */
defined( 'ABSPATH' ) || exit;

function ekg_profil_aufraeumen(): void {
	echo '<style>.user-syntax-highlighting-wrap,.user-admin-color-wrap,.user-comment-shortcuts-wrap,.user-url-wrap,.user-language-wrap,'
		. 'h2:has(+ .form-table .user-description-wrap),.form-table:has(.user-description-wrap){display:none}'
		// Ohne HTTPS stünde dort nur der Hinweis, dass Anwendungspasswörter nicht gehen.
		. ( wp_is_application_passwords_supported() ? '' : '#application-passwords-section{display:none}' ) . '</style>';
}
add_action( 'admin_head-profile.php', 'ekg_profil_aufraeumen' );
add_action( 'admin_head-user-edit.php', 'ekg_profil_aufraeumen' );
/** „Benutzer hinzufügen“ hat für die Zeilen keine eigenen Klassen. */
add_action( 'admin_head-user-new.php', static function (): void {
	echo '<style>.form-field:has(#url),.user-language-wrap{display:none}</style>';
} );

/**
 * Verwaltung, Anmeldeseite und Mails an Konten sind immer deutsch. Ist die Website selbst auf eine deutsche Fassung gestellt,
 * zum Beispiel „Deutsch (Sie)“, gilt diese.
 *
 * Eine früher gewählte Sprache bleibt in der Datenbank stehen, sie wird nur nicht mehr gelesen und nicht mehr überschrieben.
 */
function ekg_sprache(): string {
	$website = get_locale();
	return str_starts_with( $website, 'de' ) ? $website : 'de_DE';
}
add_filter( 'get_user_metadata', static fn( $wert, $id, $feld ) => 'locale' === $feld ? array( ekg_sprache() ) : $wert, 10, 3 );
foreach ( array( 'add_user_metadata', 'update_user_metadata' ) as $ekg_haken ) {
	add_filter( $ekg_haken, static fn( $wert, $id, $feld ) => 'locale' === $feld ? true : $wert, 10, 3 );
}
unset( $ekg_haken );

/** Anmeldeseite: keine Auswahl, und weder ein alter Link noch ein alter Cookie stellt um. Vor WP_Locale_Switcher (10), damit switch_to_locale() weiter geht. */
add_filter( 'login_display_language_dropdown', '__return_false' );
add_filter( 'determine_locale', static fn( $sprache ) => 'wp-login.php' === ( $GLOBALS['pagenow'] ?? '' ) ? ekg_sprache() : $sprache, 5 );

/**
 * Anwendungspasswörter umgehen Zwei-Faktor-Anmeldungen und werden nicht gebraucht, die Verbindung mit Claude hat ein eigenes Verfahren.
 * Wer schon welche hat, sieht den Abschnitt weiter, um sie zu widerrufen. Bis dahin funktionieren sie.
 */
add_filter( 'wp_is_application_passwords_available_for_user', static fn( bool $an, WP_User $person ): bool => $an && WP_Application_Passwords::get_user_application_passwords( $person->ID ), 10, 2 );
