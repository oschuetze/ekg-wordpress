<?php
/**
 * Wiederkehrende Texte auf der Seite eines Gottesdienstes: Ankommen, Kinderkirche, Kirchencafé, Abendmahl, Taufe.
 * Jeder Text steht einmal unter Gemeinde > Gottesdienst-Texte und wird beim Anzeigen eingesetzt, nie im Gottesdienst gespeichert.
 * So gilt eine Änderung sofort überall.
 */
defined( 'ABSPATH' ) || exit;

/** Feld => [Name, Hilfe, Art] */
function ekg_gdtexte_felder(): array {
	return array(
		'ankommen_titel'     => array( 'Überschrift', 'Leer = kein Hinweis auf der Website. {ankommen} wird durch die Uhrzeit ersetzt, zum Beispiel 9.45.', 'zeile' ),
		'ankommen_text'      => array( 'Text', '', 'text' ),
		'ankommen_minuten'   => array( 'Minuten vor Beginn', '', 'zahl' ),
		'kinderkirche_titel' => array( 'Überschrift', 'Leer = kein Hinweis auf der Website.', 'zeile' ),
		'kinderkirche_text'  => array( 'Text', '', 'text' ),
		'kirchencafe_titel'  => array( 'Überschrift', 'Leer = kein Hinweis auf der Website.', 'zeile' ),
		'kirchencafe_text'   => array( 'Text', '', 'text' ),
		'abendmahl_titel'    => array( 'Überschrift', 'Leer = kein Hinweis auf der Website.', 'zeile' ),
		'abendmahl_text'     => array( 'Text', '', 'text' ),
		'taufe_titel'        => array( 'Überschrift', 'Leer = kein Hinweis auf der Website.', 'zeile' ),
		'taufe_text'         => array( 'Text', '', 'text' ),
	);
}

add_filter( 'ekg_gemeinde_abschnitte', static fn( array $a ): array => array( 'gottesdiensttexte' => array_keys( ekg_gdtexte_felder() ) ) + $a );
add_action( 'init', static function (): void {
	if ( function_exists( 'ekg_abschnitt_startwerte' ) ) {
		ekg_abschnitt_startwerte( 'ekg_gottesdiensttexte', 'gottesdiensttexte', array_keys( ekg_gdtexte_felder() ) );
	}
}, 12 );

/** @return array<string,string> */
function ekg_gdtexte(): array {
	$d = array_map( 'strval', array_intersect_key( (array) get_option( 'ekg_gottesdiensttexte', array() ), ekg_gdtexte_felder() ) ) + array_fill_keys( array_keys( ekg_gdtexte_felder() ), '' );
	$d['ankommen_minuten'] = (string) ( min( 120, absint( $d['ankommen_minuten'] ) ) ?: 15 );
	return $d;
}

/**
 * Welche Hinweise gelten für diesen Gottesdienst? Nur eingerichtete, und nur, solange er bevorsteht und stattfindet.
 *
 * @return array<string,string> Schlüssel ankommen (mit Uhrzeit), kinderkirche, kirchencafe, abendmahl, taufe
 */
function ekg_gdtexte_fuer( int $id ): array {
	$m = static fn( string $k ) => get_post_meta( $id, $k, true );
	$t = has_term( 'gottesdienst', 'terminart', $id ) && ! $m( 'ekg_abgesagt' ) ? ekg_termin_einzeln( $id ) : null;
	if ( ! $t || $t['beginn'] <= wp_date( 'Y-m-d\TH:i' ) ) {
		return array();
	}
	$d      = ekg_gdtexte();
	$gilt   = array();
	$beginn = date_create_immutable( $t['beginn'], wp_timezone() );
	if ( $d['ankommen_titel'] && $m( 'ekg_ankommen' ) && ! $m( 'ekg_ganztags' ) ) {
		$gilt['ankommen'] = ekg_uhr( $beginn->modify( '-' . $d['ankommen_minuten'] . ' minutes' )->format( 'H:i' ) );
	}
	foreach ( array( 'kinderkirche', 'kirchencafe', 'abendmahl' ) as $was ) {
		if ( $d[ $was . '_titel' ] && $m( 'ekg_' . $was ) ) {
			$gilt[ $was ] = '1';
		}
	}
	// Steht im Text selbst etwas zur Taufe, gilt dieser Text. Vielleicht wird dort getauft und ist nicht nur möglich.
	if ( $d['taufe_titel'] && $m( 'ekg_taufe' ) && ! ekg_gdtexte_erwaehnt( 'taufe', (string) get_post_field( 'post_content', $id ) ) ) {
		$gilt['taufe'] = '1';
	}
	return $gilt;
}

/** Schreibt die Redaktion im Text schon selbst davon? */
function ekg_gdtexte_erwaehnt( string $was, string $text ): bool {
	$muster = array( 'ankommen' => '\bankommen', 'kinderkirche' => 'kinderkirche', 'kirchencafe' => 'kirchen?caf', 'abendmahl' => 'abendmahl', 'taufe' => '\b(?:ge)?tauf' );
	return (bool) preg_match( '/' . $muster[ $was ] . '/iu', wp_strip_all_tags( $text ) );
}

/** @param array<string,string> $gilt Ergebnis von ekg_gdtexte_fuer() */
function ekg_gdtexte_html( array $gilt ): string {
	$d       = ekg_gdtexte();
	$kontakt = ekg_bereich_daten( EKG_HAUPTBEREICH );
	$werte   = array( '{telefon}' => ekg_telefon_link( $kontakt['telefon'] ), '{mail}' => ekg_mail_link( $kontakt['mail'] ), '{ankommen}' => esc_html( $gilt['ankommen'] ?? '' ) );
	$html    = '';
	foreach ( array_keys( $gilt ) as $was ) {
		$text  = strtr( nl2br( esc_html( $d[ $was . '_text' ] ) ), $werte );
		$html .= '<p><strong>' . strtr( esc_html( $d[ $was . '_titel' ] ), $werte ) . '</strong>' . ( $text ? '<br>' . $text : '' ) . '</p>';
		$seite = 'taufe' === $was ? get_page_by_path( 'lebensfeste/taufe' ) : null;
		if ( $seite && 'publish' === $seite->post_status ) {
			$html .= '<p><a href="' . esc_url( get_permalink( $seite ) ) . '">Mehr zur Taufe</a></p>';
		}
	}
	return $html ? '<div class="kasten gottesdienst-texte">' . $html . '</div>' : '';
}

/** Hängt die Hinweise an den Text des Gottesdienstes. Was dort schon erwähnt ist, kommt nicht doppelt. */
add_filter( 'the_content', static function ( string $html ): string {
	$id = (int) get_the_ID();
	if ( ! is_singular( 'veranstaltung' ) || get_queried_object_id() !== $id || doing_filter( 'get_the_excerpt' ) || post_password_required( $id ) ) {
		return $html;
	}
	return $html . ekg_gdtexte_html( array_filter( ekg_gdtexte_fuer( $id ), static fn( $was ) => ! ekg_gdtexte_erwaehnt( $was, $html ), ARRAY_FILTER_USE_KEY ) );
}, 20 );

/* ---------- Gemeinde > Gottesdienst-Texte ---------- */

/** Wer darf hier hinein? Festgelegt unter Gemeinde > Rollen & Rechte. Vor EKG Kern 0.20.0 nur Administratoren. */
function ekg_gdtexte_recht(): string {
	return function_exists( 'ekg_abschnitt_recht' ) ? ekg_abschnitt_recht( 'gottesdiensttexte' ) : 'manage_options';
}

add_filter( 'ekg_abschnitte', static fn( array $a ): array => $a + array( 'gottesdiensttexte' => array( 'name' => 'Gottesdienst-Texte', 'text' => 'Hinweise zu Ankommen, Kinderkirche, Kirchencafé, Abendmahl und Taufe bei kommenden Gottesdiensten.', 'seite' => 'ekg-gottesdiensttexte' ) ) );

add_action( 'admin_menu', static function (): void {
	add_submenu_page( 'ekg', 'Gottesdienst-Texte', 'Gottesdienst-Texte', ekg_gdtexte_recht(), 'ekg-gottesdiensttexte', 'ekg_gdtexte_seite' );
}, 10 );

function ekg_gdtexte_seite(): void {
	$d          = ekg_gdtexte();
	$abschnitte = array(
		'ankommen'     => array( 'Ankommen', 'Erscheint, wenn am Gottesdienst „Ankommen vor Beginn“ an ist. Die Uhrzeit berechnet die Website aus dem Beginn. Bei Gottesdiensten aus ChurchTools ist es an, wenn dort das Kirchencafé eingeplant ist.' ),
		'kinderkirche' => array( 'Kinderkirche', 'Erscheint, wenn am Gottesdienst „Kinderkirche parallel“ an ist. Bei Gottesdiensten aus ChurchTools ist es an, wenn dort der Dienst eingeplant ist.' ),
		'kirchencafe'  => array( 'Kirchencafé', 'Erscheint, wenn am Gottesdienst „Kirchencafé im Anschluss“ an ist. Bei Gottesdiensten aus ChurchTools ist es an, wenn dort der Dienst eingeplant ist.' ),
		'abendmahl'    => array( 'Abendmahl', 'Erscheint, wenn am Gottesdienst „Abendmahl“ an ist. Bei Gottesdiensten aus ChurchTools reicht das Wort „Abendmahl“ im Titel oder in der Notiz. „Kein Abendmahl“ zählt nicht.' ),
		'taufe'        => array( 'Taufe', 'Erscheint, wenn am Gottesdienst „Taufe“ an ist. Bei Gottesdiensten aus ChurchTools reicht das Wort „Taufe“ oder „Taufen“ im Titel oder in der Notiz. Ist keine Taufe mehr möglich, schalten Sie „Taufe“ am Gottesdienst aus.' ),
	);
	echo '<div class="wrap"><h1>Gottesdienst-Texte</h1>';
	ekg_admin_hinweis();
	echo '<p style="max-width:760px">Diese Texte erscheinen von selbst auf den Seiten kommender Gottesdienste. Eine Änderung hier gilt sofort überall. Steht das Stichwort schon im Text eines Gottesdienstes, erscheint der Hinweis dort nicht zusätzlich.</p>';
	echo '<p style="max-width:760px">In den Texten werden {telefon} und {mail} durch die Angaben der Kirchengemeinde aus „Öffnungszeiten &amp; Kontakt“ ersetzt.</p>';
	echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="ekg_gdtexte">';
	wp_nonce_field( 'ekg_gdtexte' );
	foreach ( $abschnitte as $was => [ $titel, $hilfe ] ) {
		echo '<h2>' . esc_html( $titel ) . '</h2><p style="max-width:760px">' . esc_html( $hilfe ) . '</p><table class="form-table">';
		foreach ( ekg_gdtexte_felder() as $feld => [ $name, $tipp, $art ] ) {
			if ( ! str_starts_with( $feld, $was . '_' ) ) {
				continue;
			}
			$kopf = ' id="gd-' . esc_attr( $feld ) . '" name="gd[' . esc_attr( $feld ) . ']"';
			echo '<tr><th><label for="gd-' . esc_attr( $feld ) . '">' . esc_html( $name ) . '</label></th><td>';
			if ( 'text' === $art ) {
				echo '<textarea class="large-text" style="max-width:34rem" rows="3"' . $kopf . '>' . esc_textarea( $d[ $feld ] ) . '</textarea>';
			} elseif ( 'zahl' === $art ) {
				echo '<input type="number" min="1" max="120"' . $kopf . ' value="' . esc_attr( $d[ $feld ] ) . '">';
			} else {
				echo '<input type="text" class="regular-text" style="width:100%;max-width:34rem"' . $kopf . ' value="' . esc_attr( $d[ $feld ] ) . '">';
			}
			echo ( $tipp ? '<p class="description">' . esc_html( $tipp ) . '</p>' : '' ) . '</td></tr>';
		}
		echo '</table>';
	}
	submit_button( 'Speichern' );
	echo '</form></div>';
}

add_action( 'admin_post_ekg_gdtexte', static function (): void {
	check_admin_referer( 'ekg_gdtexte' );
	if ( ! current_user_can( ekg_gdtexte_recht() ) ) {
		wp_die( 'Keine Berechtigung.' );
	}
	$ein = (array) wp_unslash( $_POST['gd'] ?? array() );
	$neu = array();
	foreach ( array_keys( ekg_gdtexte_felder() ) as $feld ) {
		$neu[ $feld ] = trim( sanitize_textarea_field( is_string( $ein[ $feld ] ?? null ) ? $ein[ $feld ] : '' ) );
	}
	update_option( 'ekg_gottesdiensttexte', $neu, false );
	do_action( 'ekg_anzeige_geaendert' );
	ekg_zurueck( 'ekg-gottesdiensttexte' );
} );
