<?php
/** Passwortabfrage geschützter Seiten im Aufbau der übrigen Formulare. WordPress setzt den Knopf als <input>, der sonst wie ein zweites Eingabefeld aussieht. */
defined( 'ABSPATH' ) || exit;

add_filter( 'the_password_form', static function ( string $html, $post = null, string $falsch = '' ): string {
	if ( ! $post instanceof WP_Post ) {
		return $html;
	}
	$id     = 'pwbox-' . $post->ID;
	$fehler = '' !== $falsch;
	return '<form action="' . esc_url( site_url( 'wp-login.php?action=postpass', 'login_post' ) ) . '" class="post-password-form kasten" method="post">'
		. '<p>Dieser Inhalt ist geschützt. Bitte geben Sie das Passwort ein, um ihn zu lesen.</p>'
		. '<div class="feld passwort-zeile"><label for="' . $id . '">Passwort</label>'
		. '<input type="hidden" name="redirect_to" value="' . esc_attr( get_permalink( $post ) ) . '">'
		. '<input type="password" id="' . $id . '" name="post_password" required spellcheck="false" maxlength="255"' . ( $fehler ? ' aria-invalid="true" aria-describedby="' . $id . '-fehler"' : '' ) . '>'
		. '<button class="btn" type="submit" name="Submit">Inhalt anzeigen</button></div>'
		. ( $fehler ? '<p class="fehler" id="' . $id . '-fehler" role="alert">Das Passwort stimmt nicht. Bitte versuchen Sie es noch einmal.</p>' : '' )
		. '</form>';
}, 10, 3 );
