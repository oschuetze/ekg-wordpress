<?php
/**
 * Gemeinde > Rollen & Rechte: Welche Rolle darf welchen Abschnitt der Verwaltung benutzen?
 *
 * - Ein Plugin meldet seinen Abschnitt über den Filter „ekg_abschnitte“ an und prüft ihn mit ekg_darf_abschnitt().
 * - Administratoren dürfen immer alles. Gespeichert wird nur, was sie auf der Seite festlegen, sonst gilt die Vorgabe des Abschnitts.
 * - Zugangsdaten, Mailversand, Benutzer und diese Seite sind nicht wählbar: Wer sie ändern kann, käme an alle anderen Rechte.
 */
defined( 'ABSPATH' ) || exit;

/** Rollen, deren Rechte sich einstellen lassen. */
function ekg_rechte_rollen(): array {
	return array( 'ekg_redaktion' => 'Redaktion', 'ekg_freigabe' => 'Freigabe' );
}

/**
 * Wählbare Abschnitte.
 *
 * name, text: Beschriftung und Erläuterung. vorgabe: Rollen, die ihn ohne eigene Festlegung benutzen dürfen.
 * je_bereich: Jede Person pflegt darin nur ihre Bereiche. Sonst gilt er für die ganze Website und nur für Personen mit dem Hauptbereich.
 * seite: Adresse der Seite in der Verwaltung. menue: Menü, unter dem sie steht.
 *
 * @return array<string, array{name:string, text:string, vorgabe:string[], je_bereich:bool, seite:string, menue:string}>
 */
function ekg_abschnitte(): array {
	$abschnitte = apply_filters( 'ekg_abschnitte', array(
		'zeiten'  => array( 'name' => 'Öffnungszeiten & Kontakt', 'text' => 'Zeiten, Schließtage und Kontaktdaten der eigenen Bereiche. Bei der Kirchengemeinde auch soziale Medien und die dringende Meldung.', 'vorgabe' => array( 'ekg_freigabe' ), 'je_bereich' => true, 'seite' => 'ekg' ),
		'bloecke' => array( 'name' => 'Blöcke im Editor', 'text' => 'Welche Bausteine der Editor zum Einfügen anbietet.', 'seite' => 'ekg-bloecke' ),
	) );
	return array_map( static fn( $a ): array => (array) $a + array( 'name' => '', 'text' => '', 'vorgabe' => array(), 'je_bereich' => false, 'seite' => '', 'menue' => 'ekg' ), (array) $abschnitte );
}

/** Name des WordPress-Rechts zu einem Abschnitt. Die Öffnungszeiten behalten ihren Namen aus früheren Fassungen. */
function ekg_abschnitt_recht( string $abschnitt ): string {
	return 'zeiten' === $abschnitt ? 'ekg_zeiten_pflegen' : 'ekg_recht_' . $abschnitt;
}

function ekg_darf_abschnitt( string $abschnitt ): bool {
	return current_user_can( ekg_abschnitt_recht( $abschnitt ) );
}

/** Rollen, die einen Abschnitt benutzen dürfen, ohne die Administration. @return string[] */
function ekg_abschnitt_rollen( string $abschnitt ): array {
	$a = ekg_abschnitte()[ $abschnitt ] ?? null;
	if ( ! $a ) {
		return array();
	}
	$gewaehlt = (array) get_option( 'ekg_rechte', array() );
	return array_values( array_intersect( array_keys( ekg_rechte_rollen() ), (array) ( $gewaehlt[ $abschnitt ] ?? $a['vorgabe'] ) ) );
}

function ekg_abschnitt_erlaubt( string $abschnitt, WP_User $person ): bool {
	$a = ekg_abschnitte()[ $abschnitt ] ?? null;
	return $a && array_intersect( $person->roles, ekg_abschnitt_rollen( $abschnitt ) )
		&& ( $a['je_bereich'] || in_array( EKG_HAUPTBEREICH, ekg_bereiche_der_person( $person->ID ), true ) );
}

/** Die Rechte entstehen aus der Festlegung. „ekg_gemeinde“ öffnet das Menü „Gemeinde“. */
add_filter( 'user_has_cap', static function ( array $hat, array $verlangt, array $args, WP_User $person ): array {
	foreach ( $verlangt as $recht ) {
		$recht     = (string) $recht;
		$abschnitt = 'ekg_zeiten_pflegen' === $recht ? 'zeiten' : ( str_starts_with( $recht, 'ekg_recht_' ) ? substr( $recht, 10 ) : '' );
		if ( '' === $abschnitt && 'ekg_gemeinde' !== $recht ) {
			continue;
		}
		if ( ! empty( $hat['manage_options'] ) ) {
			$hat[ $recht ] = true;
		} elseif ( 'ekg_gemeinde' === $recht ) {
			$im_menue      = array_filter( ekg_abschnitte(), static fn( array $a ): bool => 'ekg' === $a['menue'] );
			$hat[ $recht ] = ! empty( $hat['ekg_zeiten_pflegen'] ) && ! ekg_ist_beschraenkt( $person->ID )
				|| array_filter( array_keys( $im_menue ), static fn( $k ): bool => ekg_abschnitt_erlaubt( (string) $k, $person ) );
		} elseif ( 'zeiten' !== $abschnitt || ekg_ist_beschraenkt( $person->ID ) ) {   // Andere Rollen behalten das Recht, das ihnen früher eingetragen wurde.
			$hat[ $recht ] = ekg_abschnitt_erlaubt( $abschnitt, $person );
		}
	}
	return $hat;
}, 10, 4 );

/** Übernimmt die Auswahl. Abschnitte gerade abgeschalteter Plugins behalten ihre Festlegung. @param mixed $eingabe Abschnitt => Rollen */
function ekg_rechte_speichern( $eingabe ): void {
	$eingabe = is_array( $eingabe ) ? $eingabe : array();
	$rechte  = (array) get_option( 'ekg_rechte', array() );
	foreach ( array_keys( ekg_abschnitte() ) as $k ) {
		$rechte[ $k ] = array_values( array_intersect( array_keys( ekg_rechte_rollen() ), (array) ( $eingabe[ $k ] ?? array() ) ) );
	}
	update_option( 'ekg_rechte', $rechte );
}

/* ---------- Rollen, die WordPress mitbringt ---------- */

/** Diese Rollen kennen weder Bereiche noch Freigabe. Eine Gemeinde, die sie braucht, leert die Liste über den Filter. */
function ekg_wp_rollen(): array {
	return (array) apply_filters( 'ekg_wp_rollen_entfernen', array( 'editor', 'author', 'contributor', 'subscriber' ) );
}

/** Entfernt sie, sobald sie niemand mehr hat. Sonst verlöre die Person mit dem Update ihren Zugang. */
function ekg_wp_rollen_aufraeumen(): void {
	foreach ( ekg_wp_rollen() as $rolle ) {
		if ( wp_roles()->is_role( $rolle ) && ! get_users( array( 'role' => $rolle, 'number' => 1, 'fields' => 'ID' ) ) ) {
			remove_role( $rolle );
		}
	}
	if ( ! wp_roles()->is_role( (string) get_option( 'default_role' ) ) && wp_roles()->is_role( 'ekg_redaktion' ) ) {
		update_option( 'default_role', 'ekg_redaktion' );   // Vorauswahl unter Benutzer > Neu hinzufügen
	}
}
add_action( 'admin_init', static function (): void {
	if ( ! wp_doing_ajax() && current_user_can( 'manage_options' ) ) {
		ekg_wp_rollen_aufraeumen();
	}
} );

/** Wer sich selbst registriert, falls das eingeschaltet ist, bekommt nie von allein eine Rolle mit Zugriff auf Inhalte. */
add_filter( 'option_default_role', static fn( $rolle ) => ! is_admin() && isset( ekg_rechte_rollen()[ $rolle ] ) && get_option( 'users_can_register' ) ? '' : $rolle );

/* ---------- Gemeinde > Rollen & Rechte ---------- */

add_action( 'admin_menu', static function (): void {
	add_submenu_page( 'ekg', 'Rollen & Rechte', 'Rollen & Rechte', 'manage_options', 'ekg-rechte', 'ekg_seite_rechte' );
}, 20 );

/** Ohne Öffnungszeiten ergänzt WordPress einen Eintrag „Gemeinde“, der ins Leere führt. Ohne ihn öffnet das Menü den ersten erlaubten Abschnitt. */
add_action( 'admin_menu', static function (): void {
	if ( ! ekg_darf_abschnitt( 'zeiten' ) ) {
		remove_submenu_page( 'ekg', 'ekg' );
	}
}, 999 );

/** Was fest geregelt ist, zum Nachlesen: Name, Erläuterung, Redaktion, Freigabe. */
function ekg_rechte_fest(): array {
	$fest = array(
		array( 'Inhalte anlegen und ändern', 'Nachrichten, Termine, Seiten, Personen und Dateien der eigenen Bereiche. Was die Redaktion ändert, geht erst nach der Freigabe online.', true, true ),
		array( 'Freigeben und veröffentlichen', 'Auch auf Social Media teilen und Push-Nachrichten verschicken.', false, true ),
	);
	$fest[] = array( 'Formulare & Mail, ChurchTools, Zugänge zu Social Media', 'Hier stehen Passwörter und Zugangsdaten.', false, false );
	$fest[] = array( 'Einrichtung, Bereiche, Hauptmenü und Design', 'Grundlegender Aufbau der Website.', false, false );
	$fest[] = array( 'Benutzer, Rollen & Rechte, Plugins und Updates', 'Wer das darf, kann sich alle anderen Rechte selbst geben.', false, false );
	return $fest;
}

function ekg_seite_rechte(): void {
	$rollen = ekg_rechte_rollen();
	$anzahl = count_users()['avail_roles'];
	$kopf   = '<thead><tr><th scope="col">Abschnitt</th>';
	foreach ( $rollen + array( 'administrator' => 'Administrator' ) as $rolle => $name ) {
		$n     = (int) ( $anzahl[ $rolle ] ?? 0 );
		$kopf .= '<th scope="col" style="width:9rem;text-align:center">' . esc_html( $name ) . '<br><a href="' . esc_url( admin_url( 'users.php?role=' . $rolle ) ) . '" style="font-weight:400">' . ( 1 === $n ? '1 Person' : (int) $n . ' Personen' ) . '</a></th>';
	}
	$kopf .= '</tr></thead>';
	$fest  = static fn( bool $ja ): string => '<td style="text-align:center">' . ( $ja ? '<span aria-hidden="true">✓</span><span class="screen-reader-text">ja</span>' : '<span aria-hidden="true">–</span><span class="screen-reader-text">nein</span>' ) . '</td>';
	$erste = static fn( string $name, string $text ): string => '<th scope="row"><strong>' . $name . '</strong><p class="description" style="margin:.2em 0 0;font-weight:400">' . esc_html( $text ) . '</p></th>';

	echo '<div class="wrap"><h1>Rollen &amp; Rechte</h1>';
	ekg_admin_hinweis();
	echo '<p style="max-width:1000px">Hier legen Sie fest, welche Rolle welchen Abschnitt der Verwaltung benutzen darf. Die Rolle einer Person und ihre Bereiche wählen Sie unter <a href="' . esc_url( admin_url( 'users.php' ) ) . '">Benutzer</a>.</p>';

	$rest = array_filter( ekg_wp_rollen(), static fn( $r ): bool => wp_roles()->is_role( $r ) );
	$noch = $rest ? get_users( array( 'role__in' => $rest ) ) : array();
	if ( $noch ) {
		echo '<div class="notice notice-warning inline" style="max-width:1000px"><p><strong>Bitte umstellen:</strong> Diese Personen haben noch eine Rolle, die WordPress mitbringt. Sie gilt für alle Bereiche und zum Teil ohne Freigabe. Wählen Sie im Profil „Redaktion“, „Freigabe“ oder „Administrator“. Danach verschwindet die alte Rolle von selbst aus der Auswahl.</p><ul style="list-style:disc;padding-left:1.5em">';
		foreach ( $noch as $u ) {
			$namen = array_map( static fn( string $r ): string => translate_user_role( wp_roles()->role_names[ $r ] ?? $r ), array_intersect( $u->roles, $rest ) );
			echo '<li><a href="' . esc_url( get_edit_user_link( $u->ID ) ) . '">' . esc_html( $u->display_name ) . '</a> (' . esc_html( implode( ', ', $namen ) ) . ')</li>';
		}
		echo '</ul></div>';
	}

	echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="ekg_rechte">';
	wp_nonce_field( 'ekg_rechte' );
	echo '<h2>Einstellbar</h2><table class="widefat striped" id="ekg-rechte" style="max-width:1000px">' . $kopf . '<tbody>';
	foreach ( ekg_abschnitte() as $k => $a ) {
		$name = esc_html( $a['name'] );
		echo '<tr>' . $erste( $a['seite'] ? '<a href="' . esc_url( admin_url( 'admin.php?page=' . $a['seite'] ) ) . '">' . $name . '</a>' : $name, $a['text'] );
		foreach ( $rollen as $rolle => $rollenname ) {
			printf( '<td style="text-align:center"><input type="checkbox" name="rechte[%s][]" value="%s" aria-label="%s" %s></td>', esc_attr( $k ), esc_attr( $rolle ), esc_attr( $a['name'] . ' für ' . $rollenname ), checked( in_array( $rolle, ekg_abschnitt_rollen( (string) $k ), true ), true, false ) );
		}
		echo $fest( true ) . '</tr>';
	}
	echo '</tbody></table><p class="description" style="max-width:1000px">Abschnitte ohne Trennung nach Bereichen gelten für die ganze Website. Sie sehen nur Personen, in deren Profil der Bereich „' . esc_html( ekg_bereich_daten( EKG_HAUPTBEREICH )['name'] ) . '“ gewählt ist oder gar keiner. Administratoren dürfen immer alles.</p><p>';
	submit_button( 'Speichern', 'primary', 'speichern', false );
	echo ' ';
	submit_button( 'Auf Voreinstellung zurücksetzen', 'secondary', 'zuruecksetzen', false );
	echo '</p></form>';

	echo '<h2>Fest geregelt</h2><table class="widefat striped" style="max-width:1000px">' . $kopf . '<tbody>';
	foreach ( ekg_rechte_fest() as [ $name, $text, $redaktion, $freigabe ] ) {
		echo '<tr>' . $erste( esc_html( $name ), $text ) . $fest( $redaktion ) . $fest( $freigabe ) . $fest( true ) . '</tr>';
	}
	echo '</tbody></table>';
	do_action( 'ekg_rechte_hinweise' );   // Regeln anderer Plugins, die nicht an einer Rolle hängen
	echo '</div>';
}

add_action( 'admin_post_ekg_rechte', static function (): void {
	check_admin_referer( 'ekg_rechte' );
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( 'Keine Berechtigung.' );
	}
	if ( isset( $_POST['zuruecksetzen'] ) ) {
		delete_option( 'ekg_rechte' );
	} else {
		ekg_rechte_speichern( wp_unslash( $_POST['rechte'] ?? array() ) );
	}
	ekg_zurueck( 'ekg-rechte' );
} );
