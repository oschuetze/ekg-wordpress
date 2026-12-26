<?php
/**
 * Adressen der Räume, gepflegt unter Gemeinde > Räume & Adressen. ChurchTools liefert nur Raumnamen, Kalender und Google brauchen eine Adresse.
 * Ein Raum verweist auf die Adresse eines Bereichs oder hat eine eigene. Ohne Angabe gibt es keine Adresse, geraten wird nicht.
 */
defined( 'ABSPATH' ) || exit;

/** Eigene Adressfelder am Raum. Sie bleiben auch gespeichert, wenn gerade ein Bereich gewählt ist. */
function ekg_raum_adressfelder(): array {
	return array( 'strasse' => 'Straße und Hausnummer', 'plz' => 'PLZ', 'ort' => 'Ort' );
}

/** Bereiche zur Schnellauswahl. @return array<string,string> Kürzel => Name */
function ekg_raum_bereiche(): array {
	return array( EKG_HAUPTBEREICH => ekg_bereich_daten( EKG_HAUPTBEREICH )['name'] ) + ekg_weitere_bereiche();
}

/** Adresse in einer Zeile. */
function ekg_adresse_text( array $a ): string {
	return implode( ', ', array_filter( array( $a['strasse'], trim( $a['plz'] . ' ' . $a['ort'] ) ) ) );
}

/** Woher die Adresse kommt: leer, „frei“ oder „bereich:kuerzel“. Ein gelöschter Bereich zählt nicht mehr. */
function ekg_raum_quelle( $wert ): string {
	$wert = is_string( $wert ) ? $wert : '';
	return 'frei' === $wert || ( str_starts_with( $wert, 'bereich:' ) && isset( ekg_raum_bereiche()[ substr( $wert, 8 ) ] ) ) ? $wert : '';
}

/** Adresse eines Raums oder null, solange der Ort (Stadt) fehlt. @return array{strasse:string,plz:string,ort:string,bereich:string}|null */
function ekg_raum_adresse( int $raum ): ?array {
	$quelle = ekg_raum_quelle( get_term_meta( $raum, 'ekg_adresse', true ) );
	if ( '' === $quelle ) {
		return null;
	}
	$bereich = 'frei' === $quelle ? '' : substr( $quelle, 8 );
	$daten   = $bereich ? ekg_bereich_daten( $bereich ) : array();
	$adresse = array( 'bereich' => $bereich );
	foreach ( array_keys( ekg_raum_adressfelder() ) as $feld ) {
		$adresse[ $feld ] = trim( $bereich ? $daten[ $feld ] : (string) get_term_meta( $raum, 'ekg_' . $feld, true ) );
	}
	return '' === $adresse['ort'] ? null : $adresse;
}

/**
 * Wo ein Termin stattfindet. Was am Termin selbst steht, hat Vorrang vor dem Raum. Bei mehreren Räumen gilt die erste bekannte Adresse.
 *
 * @return array{name:string,strasse:string,plz:string,ort:string,bereich:string}
 */
function ekg_termin_adresse( int $id ): array {
	$m    = static fn( string $k ): string => trim( (string) get_post_meta( $id, $k, true ) );
	$frei = array( 'name' => ekg_termin_ort( $id ), 'strasse' => $m( 'ekg_strasse' ), 'plz' => $m( 'ekg_plz' ), 'ort' => $m( 'ekg_stadt' ), 'bereich' => '' );
	if ( '' !== $m( 'ekg_ort' ) || '' !== ekg_adresse_text( $frei ) ) {
		return $frei;
	}
	$raeume = get_the_terms( $id, 'raum' );
	foreach ( is_array( $raeume ) ? $raeume : array() as $r ) {
		$adresse = ekg_raum_adresse( $r->term_id );
		if ( $adresse ) {
			return $adresse + $frei;
		}
	}
	return $frei;
}

/* ---------- Gemeinde > Räume & Adressen ---------- */

add_action( 'admin_menu', static function (): void {
	add_submenu_page( 'ekg', 'Räume & Adressen', 'Räume & Adressen', function_exists( 'ekg_abschnitt_recht' ) ? ekg_abschnitt_recht( 'raeume' ) : 'manage_options', 'ekg-raeume', 'ekg_seite_raeume' );
}, 10 );

/** Wer darf hier hinein? Festgelegt unter Gemeinde > Rollen & Rechte. Vor EKG Kern 0.20.0 nur Administratoren. */
function ekg_raeume_darf(): bool {
	return current_user_can( function_exists( 'ekg_abschnitt_recht' ) ? ekg_abschnitt_recht( 'raeume' ) : 'manage_options' );
}

add_filter( 'ekg_abschnitte', static fn( array $a ): array => $a + array( 'raeume' => array( 'name' => 'Räume & Adressen', 'text' => 'An welcher Adresse ein Raum liegt.', 'seite' => 'ekg-raeume' ) ) );

add_filter( 'ekg_abkuerzungen', static function ( array $gruppen ): array {
	if ( ekg_raeume_darf() ) {
		$gruppen['Verwalten']['Räume & Adressen'] = admin_url( 'admin.php?page=ekg-raeume' );
	}
	return $gruppen;
} );

/** Auswahl der Adresse mit den Bereichen als Schnellauswahl. */
function ekg_raum_auswahl( string $name, string $wahl, string $beschriftung, string $leer, bool $mit_frei = true ): string {
	$html = '<select name="' . esc_attr( $name ) . '" aria-label="' . esc_attr( $beschriftung ) . '" style="max-width:100%"><option value="">' . esc_html( $leer ) . '</option>';
	foreach ( ekg_raum_bereiche() as $slug => $bereich ) {
		$adresse = ekg_adresse_text( ekg_bereich_daten( $slug ) );
		$html   .= '<option value="bereich:' . esc_attr( $slug ) . '" ' . selected( $wahl, 'bereich:' . $slug, false ) . '>' . esc_html( $bereich . ': ' . ( $adresse ?: 'noch keine Adresse eingetragen' ) ) . '</option>';
	}
	return $html . ( $mit_frei ? '<option value="frei" ' . selected( $wahl, 'frei', false ) . '>Andere Adresse eingeben …</option>' : '' ) . '</select>';
}

function ekg_seite_raeume(): void {
	echo '<div class="wrap"><h1>Räume &amp; Adressen</h1>';
	ekg_admin_hinweis();
	if ( ! ekg_raeume_darf() ) {
		echo '<p>Die Räume pflegt die Kirchengemeinde.</p></div>';
		return;
	}
	echo '<p style="max-width:760px">Hier legen Sie fest, an welcher Adresse ein Raum liegt. Die Adresse steht dann bei jedem Termin in diesem Raum, im Kalender-Abo und in den Angaben für Google. Bei einem Termin ohne Raum tragen Sie die Adresse direkt am Termin ein.</p>';
	$raeume = get_terms( array( 'taxonomy' => 'raum', 'hide_empty' => false ) );
	if ( ! is_array( $raeume ) || ! $raeume ) {
		echo '<p>Es gibt noch keine Räume. Sie kommen aus ChurchTools oder lassen sich unter Termine &gt; Räume anlegen.</p></div>';
		return;
	}
	echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="ekg_raeume">';
	wp_nonce_field( 'ekg_raeume' );
	echo '<table class="widefat striped" id="ekg-raeume" style="max-width:1000px"><thead><tr><th>Raum</th><th>Adresse</th></tr></thead><tbody>';
	$offen = 0;
	foreach ( $raeume as $r ) {
		$quelle = ekg_raum_quelle( get_term_meta( $r->term_id, 'ekg_adresse', true ) );
		$fehlt  = '';
		if ( '' === $quelle ) {
			++$offen;
		} elseif ( ! ekg_raum_adresse( $r->term_id ) ) {
			$fehlt = 'frei' === $quelle ? 'Bitte mindestens den Ort eintragen, sonst wird die Adresse nicht verwendet.' : 'Für diesen Bereich ist noch kein Ort eingetragen. Das geht unter Gemeinde > Öffnungszeiten & Kontakt.';
		}
		$name = 'raum[' . $r->term_id . ']';
		echo '<tr><td><strong>' . esc_html( $r->name ) . '</strong>' . ( get_term_meta( $r->term_id, 'ekg_ct_raum', true ) ? '<br><span class="description">aus ChurchTools</span>' : '' ) . '</td><td>' . ekg_raum_auswahl( $name . '[quelle]', $quelle, $r->name . ', Adresse', 'Noch keine Adresse' ) . '<div class="frei" style="margin-top:8px">';
		foreach ( ekg_raum_adressfelder() as $feld => $text ) {
			printf( '<label style="display:inline-block;margin:0 8px 6px 0">%s<br><input type="text" name="%s[%s]" value="%s" size="%d"></label>', esc_html( $text ), esc_attr( $name ), esc_attr( $feld ), esc_attr( (string) get_term_meta( $r->term_id, 'ekg_' . $feld, true ) ), 'plz' === $feld ? 7 : 28 );
		}
		echo '</div>' . ( $fehlt ? '<p style="color:#b32d2e;margin:4px 0 0">' . esc_html( $fehlt ) . '</p>' : '' ) . '</td></tr>';
	}
	echo '</tbody></table>';
	if ( $offen ) {
		echo '<p><label>Alle Räume, bei denen oben „Noch keine Adresse“ steht:<br>' . ekg_raum_auswahl( 'uebrige', '', 'Adresse für alle übrigen Räume', 'So lassen', false ) . '</label></p>';
	}
	submit_button( 'Speichern' );
	echo '</form><p class="description" style="max-width:760px">Ändert sich die Adresse eines Bereichs unter Gemeinde &gt; Öffnungszeiten &amp; Kontakt, gilt die neue Adresse von selbst auch für seine Räume.</p></div>';
	wp_print_inline_script_tag( "document.querySelectorAll( '#ekg-raeume tbody tr' ).forEach( ( zeile ) => {
	const wahl = zeile.querySelector( 'select' ), frei = zeile.querySelector( '.frei' );
	const zeigen = () => { frei.hidden = 'frei' !== wahl.value; };
	wahl.addEventListener( 'change', zeigen );
	zeigen();
} );" );
}

/** Speichert die Eingaben des Formulars. „Übrige“ gilt einmalig für alle Räume, die danach noch keine Adresse haben. */
function ekg_raeume_speichern( array $eingaben, string $uebrige = '' ): void {
	$uebrige = ekg_raum_quelle( $uebrige );
	foreach ( $eingaben as $id => $werte ) {
		$raum = get_term( (int) $id, 'raum' );
		if ( ! $raum instanceof WP_Term || ! is_array( $werte ) ) {
			continue;
		}
		update_term_meta( $raum->term_id, 'ekg_adresse', ekg_raum_quelle( $werte['quelle'] ?? '' ) ?: ( 'frei' === $uebrige ? '' : $uebrige ) );
		foreach ( array_keys( ekg_raum_adressfelder() ) as $feld ) {
			if ( is_string( $werte[ $feld ] ?? null ) ) {
				update_term_meta( $raum->term_id, 'ekg_' . $feld, wp_slash( sanitize_text_field( $werte[ $feld ] ) ) );
			}
		}
	}
}

add_action( 'admin_post_ekg_raeume', static function (): void {
	check_admin_referer( 'ekg_raeume' );
	if ( ! ekg_raeume_darf() ) {
		wp_die( 'Keine Berechtigung.' );
	}
	$uebrige = $_POST['uebrige'] ?? '';
	ekg_raeume_speichern( (array) wp_unslash( $_POST['raum'] ?? array() ), is_string( $uebrige ) ? sanitize_text_field( wp_unslash( $uebrige ) ) : '' );
	ekg_zurueck( 'ekg-raeume' );
} );
