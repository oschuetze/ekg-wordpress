<?php
/**
 * Aufgeräumtes Benutzerprofil: Felder, die hier niemand braucht, sind ausgeblendet.
 *
 * Sie bleiben im Formular und werden beim Speichern unverändert mitgeschickt. So gehen vorhandene Angaben nicht verloren.
 */
defined( 'ABSPATH' ) || exit;

function ekg_profil_aufraeumen(): void {
	echo '<style>.user-syntax-highlighting-wrap,.user-admin-color-wrap,.user-comment-shortcuts-wrap,.user-url-wrap,'
		. 'h2:has(+ .form-table .user-description-wrap),.form-table:has(.user-description-wrap){display:none}'
		// Ohne HTTPS stünde dort nur der Hinweis, dass Anwendungspasswörter nicht gehen.
		. ( wp_is_application_passwords_supported() ? '' : '#application-passwords-section{display:none}' ) . '</style>';
}
add_action( 'admin_head-profile.php', 'ekg_profil_aufraeumen' );
add_action( 'admin_head-user-edit.php', 'ekg_profil_aufraeumen' );
/** „Benutzer hinzufügen“ hat für die Zeilen keine eigenen Klassen. */
add_action( 'admin_head-user-new.php', static function (): void {
	echo '<style>.form-field:has(#url){display:none}</style>';
} );

/**
 * Anwendungspasswörter umgehen Zwei-Faktor-Anmeldungen und werden nicht gebraucht, die Verbindung mit Claude hat ein eigenes Verfahren.
 * Wer schon welche hat, sieht den Abschnitt weiter, um sie zu widerrufen. Bis dahin funktionieren sie.
 */
add_filter( 'wp_is_application_passwords_available_for_user', static fn( bool $an, WP_User $person ): bool => $an && WP_Application_Passwords::get_user_application_passwords( $person->ID ), 10, 2 );
