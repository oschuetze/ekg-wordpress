<?php
/**
 * Listen und Rechte.
 *
 * - Schreiben und versenden dürfen nur die Personen, die bei der Liste eingetragen sind, auch die Administration nicht automatisch.
 * - Ohne zuständige Person ist eine Liste aus, auch wenn der Haken gesetzt ist (zum Beispiel nach dem Löschen eines Kontos).
 * - Abonnenten sehen die Zuständigen und wer die Listen verwaltet, in der Voreinstellung die Administration.
 */
defined( 'ABSPATH' ) || exit;

const EKG_NL_LISTEN = 'ekg_newsletter_listen';

function ekg_nl_vorgabe(): array {
	return array( 'name' => '', 'text' => '', 'aktiv' => false, 'personen' => array(), 'absender_name' => '', 'absender_mail' => '', 'antwort' => '' );
}

/** Kürzel => Angaben der Liste. @return array<string, array> */
function ekg_nl_listen(): array {
	return array_map( static fn( $l ): array => (array) $l + ekg_nl_vorgabe(), (array) get_option( EKG_NL_LISTEN, array() ) );
}

/** Zuständige, die es noch gibt und die schreiben dürfen. @return int[] */
function ekg_nl_zustaendige( array $liste ): array {
	return array_values( array_filter( array_map( 'intval', $liste['personen'] ), static fn( int $id ): bool => user_can( $id, 'edit_posts' ) ) );
}

function ekg_nl_ist_aktiv( array $liste ): bool {
	return $liste['aktiv'] && ekg_nl_zustaendige( $liste );
}

/** Listen, die man abonnieren kann. */
function ekg_nl_offene_listen(): array {
	return array_filter( ekg_nl_listen(), 'ekg_nl_ist_aktiv' );
}

/** Darf diese Person für die Liste schreiben und versenden? */
function ekg_nl_darf( string $liste, int $person = 0 ): bool {
	$person = $person ?: get_current_user_id();
	return $person && in_array( $person, ekg_nl_zustaendige( ekg_nl_listen()[ $liste ] ?? ekg_nl_vorgabe() ), true );
}

/** Darf Listen anlegen, Zuständige eintragen und Adressen verwalten. Festgelegt unter Gemeinde > Rollen & Rechte, vor EKG Kern 0.20.0 nur Administratoren. */
function ekg_nl_verwaltet( int $person = 0 ): bool {
	return user_can( $person ?: get_current_user_id(), function_exists( 'ekg_abschnitt_recht' ) ? ekg_abschnitt_recht( 'newsletter' ) : 'manage_options' );
}

add_filter( 'ekg_abschnitte', static fn( array $a ): array => $a + array( 'newsletter' => array( 'name' => 'Newsletter-Listen', 'text' => 'Listen anlegen, Zuständige eintragen, Adressen der Abonnenten verwalten. Schreiben dürfen trotzdem nur die Zuständigen.', 'seite' => 'ekg-newsletter-listen', 'menue' => 'ekg-newsletter' ) ) );

function ekg_nl_darf_abos( string $liste ): bool {
	return isset( ekg_nl_listen()[ $liste ] ) && ( ekg_nl_darf( $liste ) || ekg_nl_verwaltet() );
}

/** Rechte entstehen allein aus der Zuständigkeit. „ekg_newsletter“ öffnet das Menü. */
add_filter( 'user_has_cap', static function ( array $hat, array $verlangt, array $args, WP_User $person ): array {
	$meine = array_filter( $verlangt, static fn( $r ): bool => 'ekg_newsletter' === $r || str_ends_with( (string) $r, '_ekg_ausgaben' ) );
	if ( ! $meine ) {
		return $hat;
	}
	$zustaendig = ! empty( $hat['edit_posts'] ) && array_filter( ekg_nl_listen(), static fn( array $l ): bool => in_array( $person->ID, array_map( 'intval', $l['personen'] ), true ) );
	foreach ( $meine as $recht ) {
		$hat[ $recht ] = $zustaendig || ( 'ekg_newsletter' === $recht && ekg_nl_verwaltet( $person->ID ) );
	}
	return $hat;
}, 10, 4 );

/** Ausgaben fremder Listen bleiben zu. Verschickte lassen sich nicht mehr ändern, sonst stimmte die Ablage nicht mit den Mails überein. */
add_filter( 'map_meta_cap', static function ( array $rechte, string $recht, int $person, array $args ): array {
	if ( ! in_array( $recht, array( 'edit_post', 'delete_post', 'read_post', 'publish_post' ), true ) || empty( $args[0] ) ) {
		return $rechte;
	}
	$post = get_post( $args[0] );
	$post = $post && 'revision' === $post->post_type ? get_post( $post->post_parent ) : $post;
	if ( ! $post || 'ekg_ausgabe' !== $post->post_type ) {
		return $rechte;
	}
	$stand    = ekg_nl_stand( $post->ID )['stand'];
	$gesperrt = ( 'edit_post' === $recht && in_array( $stand, array( 'laeuft', 'fertig' ), true ) ) || ( 'delete_post' === $recht && 'laeuft' === $stand );
	return $gesperrt || ! ekg_nl_darf( ekg_nl_liste_von( $post->ID ), $person ) ? array( 'do_not_allow' ) : $rechte;
}, 10, 4 );

/** Liest die Eingaben für eine Liste. $fehler sammelt Hinweise. */
function ekg_nl_liste_lesen( array $p, array &$fehler ): array {
	$text = static fn( string $f ): string => trim( sanitize_text_field( is_string( $p[ $f ] ?? null ) ? $p[ $f ] : '' ) );
	$l    = array(
		'name'          => $text( 'name' ),
		'text'          => trim( sanitize_textarea_field( is_string( $p['text'] ?? null ) ? $p['text'] : '' ) ),
		'aktiv'         => ! empty( $p['aktiv'] ),
		'personen'      => array_values( array_unique( array_filter( array_map( 'intval', (array) ( $p['personen'] ?? array() ) ), static fn( int $id ): bool => user_can( $id, 'edit_posts' ) ) ) ),
		'absender_name' => $text( 'absender_name' ),
		'absender_mail' => $text( 'absender_mail' ),
		'antwort'       => $text( 'antwort' ),
	);
	foreach ( array( 'absender_mail' => 'Absenderadresse', 'antwort' => 'Antwortadresse' ) as $feld => $name ) {
		if ( $l[ $feld ] && ! is_email( $l[ $feld ] ) ) {
			$l[ $feld ] = '';
			$fehler[]   = 'Die ' . $name . ' war ungültig und wurde weggelassen.';
		}
	}
	if ( '' === $l['name'] ) {
		$fehler[] = 'Bitte einen Namen eintragen.';
	}
	if ( $l['aktiv'] && ! $l['personen'] ) {
		$l['aktiv'] = false;
		$fehler[]   = 'Die Liste ist noch aus: Zum Einschalten muss mindestens eine Person zuständig sein.';
	}
	return $l;
}

/** Sobald die erste Liste offen ist, entstehen einmalig die Seite „Newsletter“ und ihr Menüpunkt. */
add_filter( 'ekg_bausteine', static function ( array $b ): array {
	if ( ekg_nl_offene_listen() ) {
		$b['newsletter'] = array(
			'seite' => array( 'pfad' => 'newsletter', 'titel' => 'Newsletter', 'text' => 'Neuigkeiten direkt in Ihr Postfach.', 'inhalt' => '<!-- wp:ekg/newsletter /-->' ),
			'menue' => array( 'unter' => '/termine/', 'ziel' => '/newsletter/', 'titel' => 'Newsletter' ),
		);
	}
	return $b;
} );
