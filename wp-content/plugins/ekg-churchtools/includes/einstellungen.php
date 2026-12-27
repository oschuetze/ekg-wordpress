<?php
/** Einstellungen unter Gemeinde > ChurchTools, mit Prüfung der Rechte. */
defined( 'ABSPATH' ) || exit;

add_action( 'admin_menu', static function (): void {
	add_submenu_page( 'ekg', 'ChurchTools', 'ChurchTools', 'manage_options', 'ekg-churchtools', 'ekg_ct_seite' );
}, 11 );

/** Sucht in der Rechteliste nach allem, was über Lesen hinausgeht. */
function ekg_ct_schreibrechte( array $rechte, string $pfad = '' ): array {
	$treffer = array();
	foreach ( $rechte as $name => $wert ) {
		$name = (string) $name;
		if ( is_array( $wert ) && $wert && ! array_is_list( $wert ) ) {
			$treffer = array_merge( $treffer, ekg_ct_schreibrechte( $wert, $name ) );
		} elseif ( $wert && preg_match( '/\b(create|edit|delete|write|admin|administer|manage|invite|send|add|update)\b/i', $name ) ) {
			$treffer[] = ( $pfad ? $pfad . ': ' : '' ) . $name . ( is_array( $wert ) ? ' (' . count( $wert ) . ')' : '' );
		}
	}
	return $treffer;
}

/** Name aus der Antwort von whoami, mit dem Anmeldenamen in Klammern, wenn er anders lautet. */
function ekg_ct_benutzername( array $ich ): string {
	$name  = trim( ( $ich['firstName'] ?? '' ) . ' ' . ( $ich['lastName'] ?? '' ) );
	$login = trim( (string) ( $ich['cmsUserId'] ?? '' ) );
	if ( '' === $name ) {
		return '' !== $login ? '„' . $login . '“' : 'Nummer ' . (int) ( $ich['id'] ?? 0 );
	}
	return '„' . $name . '“' . ( '' !== $login && $login !== $name ? ' (Anmeldename „' . $login . '“)' : '' );
}

function ekg_ct_pruefen(): array {
	$zeilen = array();
	$ich    = EKG_CT_Api::get( '/api/whoami' );
	if ( is_wp_error( $ich ) ) {
		return array( array( 'error', $ich->get_error_message() ) );
	}
	$ich = (array) ( $ich['data'] ?? array() );
	// Zu einem ungültigen Token kann ChurchTools auch den anonymen Benutzer (Nummer kleiner als 1) melden.
	if ( (int) ( $ich['id'] ?? 0 ) < 1 ) {
		return array( array( 'error', 'Der Token gehört zu keinem ChurchTools-Benutzer. Bitte den Token prüfen.' ) );
	}
	$zeilen[] = array( 'success', 'Verbindung steht. Der Token gehört zum ChurchTools-Benutzer ' . ekg_ct_benutzername( $ich ) . '.' );
	$rechte   = EKG_CT_Api::get( '/api/permissions/global' );
	if ( is_wp_error( $rechte ) ) {
		$zeilen[] = array( 'warning', 'Die Rechte ließen sich nicht lesen: ' . $rechte->get_error_message() );
	} else {
		$zuviel   = ekg_ct_schreibrechte( (array) ( $rechte['data'] ?? array() ) );
		$zeilen[] = $zuviel
			? array( 'warning', 'Der Zugang darf mehr als lesen. Bitte in ChurchTools entfernen: ' . implode( ', ', $zuviel ) )
			: array( 'success', 'Der Zugang hat keine Schreibrechte.' );
	}
	$raeume   = EKG_CT_Api::liste( '/api/resources' );
	$zeilen[] = is_wp_error( $raeume ) ? array( 'error', 'Räume: ' . $raeume->get_error_message() ) : array( 'success', count( $raeume ) . ' Räume und Geräte sichtbar.' );
	return array_merge( $zeilen, ekg_ct_auswahl_laden() );
}

/** @param string|array $eingabe Nummern als Liste oder durch Komma getrennt. @return int[] */
function ekg_ct_nummern( $eingabe ): array {
	$teile = is_array( $eingabe ) ? array_filter( $eingabe, 'is_scalar' ) : explode( ',', (string) $eingabe );
	return array_values( array_unique( array_filter( array_map( 'absint', $teile ) ) ) );
}

/**
 * Namen der Kalender und Dienste aus dem letzten Prüfen, damit niemand Nummern suchen muss.
 *
 * @return array{url:string, kalender:array<int,string>, dienste:array<string,array<int,string>>, raumarten:array<int,string>} Dienste nach Dienstgruppe
 */
function ekg_ct_auswahl(): array {
	$leer = array( 'url' => EKG_CT_Api::optionen()['url'], 'kalender' => array(), 'dienste' => array(), 'raumarten' => array() );
	$a    = (array) get_option( 'ekg_ct_auswahl', array() );
	return ( $a['url'] ?? '' ) === $leer['url'] ? $a + $leer : $leer;
}

/** Liest Kalender und Dienste mit Namen. @return array<int, array{0:string,1:string}> Zeilen für den Bericht */
function ekg_ct_auswahl_laden(): array {
	$auswahl = ekg_ct_auswahl();
	$zeilen  = array();
	$namen   = static fn( array $liste ): array => array_filter( array_map( 'sanitize_text_field', array_column( array_filter( $liste, 'is_array' ), 'name', 'id' ) ) );
	$melden  = static function ( string $was, $antwort, string $recht ) use ( &$zeilen ): void {
		$fehlt    = ! is_wp_error( $antwort ) || 'ekg_ct_recht' === $antwort->get_error_code();
		$zeilen[] = array( 'warning', $was . ' ließen sich nicht laden. ' . ( $fehlt ? 'Dem ChurchTools-Benutzer fehlt vermutlich das Recht, ' . $recht . ' zu sehen.' : $antwort->get_error_message() ) );
	};

	$kalender = EKG_CT_Api::liste( '/api/calendars' );
	if ( is_wp_error( $kalender ) || ! $namen( $kalender ) ) {
		$melden( 'Die Kalender', $kalender, 'den Kalender mit den Gottesdiensten' );
	} else {
		$auswahl['kalender'] = $namen( $kalender );
		natcasesort( $auswahl['kalender'] );
	}

	$dienste = EKG_CT_Api::liste( '/api/services' );
	if ( is_wp_error( $dienste ) || ! $namen( $dienste ) ) {
		$melden( 'Die Dienste', $dienste, 'die Dienstgruppe mit der Predigt' );
	} else {
		$gruppen            = EKG_CT_Api::liste( '/api/servicegroups' );
		$gruppen            = is_wp_error( $gruppen ) ? array() : $namen( $gruppen );
		$auswahl['dienste'] = array();
		foreach ( $namen( $dienste ) as $id => $name ) {
			$gruppe = array_column( $dienste, 'serviceGroupId', 'id' )[ $id ] ?? 0;
			$auswahl['dienste'][ $gruppen[ $gruppe ] ?? 'Dienste' ][ $id ] = $name;
		}
	}
	$arten = ekg_ct_ressourcenarten();
	if ( ! is_wp_error( $arten ) ) {   // Fehlt die Liste, gelten alle Ressourcen als Räume. Dafür braucht es keine Warnung.
		$auswahl['raumarten'] = $arten;
	}
	update_option( 'ekg_ct_auswahl', $auswahl, false );
	if ( ! $zeilen ) {
		$zeilen[] = array( 'success', sprintf( '%d Kalender und %d Dienste geladen. Bitte unten auswählen und speichern.', count( $auswahl['kalender'] ), array_sum( array_map( 'count', $auswahl['dienste'] ) ) ) );
	}
	return $zeilen;
}

function ekg_ct_feld_kalender( int $gewaehlt ): void {
	$alle = ekg_ct_auswahl()['kalender'];
	if ( ! $alle ) {
		printf( '<tr><th><label for="ct-kal">Nummer des Kalenders mit den Gottesdiensten</label></th><td><input id="ct-kal" type="number" min="1" name="ct[kalender]" value="%s"><p class="description">Nach „Verbindung prüfen“ stehen hier die Kalender mit Namen zur Auswahl.</p></td></tr>', $gewaehlt ?: '' );
		return;
	}
	if ( $gewaehlt && ! isset( $alle[ $gewaehlt ] ) ) {
		$alle[ $gewaehlt ] = 'Nummer ' . $gewaehlt . ', für den ChurchTools-Benutzer nicht sichtbar';
	}
	echo '<tr><th><label for="ct-kal">Kalender mit den Gottesdiensten</label></th><td><select id="ct-kal" name="ct[kalender]"><option value="">Bitte wählen</option>';
	foreach ( $alle as $id => $name ) {
		printf( '<option value="%d" %s>%s</option>', (int) $id, selected( $gewaehlt, $id, false ), esc_html( $name ) );
	}
	echo '</select><p class="description">Nur aus diesem Kalender kommen Termine auf die Website.</p></td></tr>';
}

/** @return array<int,string> Geladene Dienste ohne die Gruppen, Nummer => Name */
function ekg_ct_auswahl_dienste(): array {
	$namen = array();
	foreach ( ekg_ct_auswahl()['dienste'] as $gruppe ) {
		$namen += $gruppe;
	}
	return $namen;
}

/**
 * Tabelle aller Dienste: Wer predigt, was löst welche Angabe am Gottesdienst aus?
 *
 * @param int[] $gewaehlt Predigtdienste
 */
function ekg_ct_feld_dienste( array $gewaehlt ): void {
	$gruppen = ekg_ct_auswahl()['dienste'];
	$hinweis = 'Nur aus den Diensten für Predigt und Orgel erscheinen Namen auf der Website, sobald die Person zugesagt hat. Alle anderen Namen bleiben intern.';
	if ( ! $gruppen ) {
		printf( '<tr><th><label for="ct-dienst">Nummern der Predigtdienste</label></th><td><input type="text" id="ct-dienst" name="ct[dienste]" value="%s"><p class="description">%s Nach „Verbindung prüfen“ stehen hier die Dienste mit Namen zur Auswahl, auch die für Musik, Kinderkirche und Kirchencafé.</p></td></tr>', esc_attr( implode( ',', $gewaehlt ) ), esc_html( $hinweis ) );
		return;
	}
	$namen   = ekg_ct_auswahl_dienste();
	$spalten = array( 'dienste' => array( 'Predigt', $gewaehlt ) );
	foreach ( ekg_ct_angebot_arten() as $was => [ $titel ] ) {
		$spalten[ 'dienste_' . $was ] = array( $titel, ekg_ct_ausloeser( $was, $namen ) );
	}
	foreach ( array_diff( array_merge( ...array_column( $spalten, 1 ) ), array_keys( $namen ) ) as $id ) {
		$gruppen['Für den ChurchTools-Benutzer nicht sichtbar'][ $id ] = 'Nummer ' . $id;
	}
	echo '<tr><th>Dienste</th><td><input type="hidden" name="ct[dienste_tabelle]" value="1"><ul class="ul-disc" style="margin-top:0;max-width:760px"><li><strong>Predigt und Orgel:</strong> ' . esc_html( $hinweis ) . '</li><li><strong>Musikteam:</strong> Ist in einem der angehakten Dienste jemand eingetragen, steht am Gottesdienst „mit Musikteam“, ohne Namen.</li><li><strong>Chor und weitere Musik:</strong> Ist jemand eingetragen, steht am Gottesdienst der Name des Dienstes, zum Beispiel „mit Kirchenchor“. Namen von Personen erscheinen nicht.</li><li><strong>Kinderkirche, Kirchencafé und Ankommen:</strong> Ist einer der angehakten Dienste eingeplant, erscheint der Hinweis am Gottesdienst. Auch noch unbesetzte Plätze zählen. Steht statt einer Person „KEINE“ darin, erscheint nichts.</li></ul>';
	echo '<table class="widefat striped" id="ct-dienste" style="max-width:960px"><thead><tr><th scope="col" style="padding:8px 10px">Dienst</th>';
	foreach ( $spalten as [ $titel ] ) {
		echo '<th scope="col" style="padding:8px 10px;text-align:center">' . esc_html( $titel ) . '</th>';
	}
	echo '</tr></thead>';
	foreach ( $gruppen as $gruppe => $dienste ) {
		echo '<tbody><tr><th scope="rowgroup" colspan="' . ( count( $spalten ) + 1 ) . '" style="padding:8px 10px"><strong>' . esc_html( $gruppe ) . '</strong></th></tr>';
		foreach ( $dienste as $id => $name ) {
			echo '<tr><td>' . esc_html( $name ) . '</td>';
			foreach ( $spalten as $feld => [ $titel, $an ] ) {
				printf( '<td style="text-align:center"><input type="checkbox" name="ct[%s][]" value="%d" aria-label="%s" %s></td>', esc_attr( $feld ), (int) $id, esc_attr( $name . ': ' . $titel ), checked( in_array( (int) $id, $an, true ), true, false ) );
			}
			echo '</tr>';
		}
		echo '</tbody>';
	}
	echo '</table><p class="description">Fehlt ein Dienst, darf der ChurchTools-Benutzer seine Dienstgruppe vermutlich nicht sehen. Die Texte stehen unter <a href="' . esc_url( admin_url( 'admin.php?page=ekg-gottesdiensttexte' ) ) . '">Gottesdienst-Texte</a>.</p></td></tr>';
}

/** Welche Ressourcenarten sind Räume? Erst nach „Verbindung prüfen“ bekannt. */
function ekg_ct_feld_raumarten(): void {
	$arten = ekg_ct_auswahl()['raumarten'];
	if ( ! $arten ) {
		return;
	}
	echo '<tr><th>Das sind Räume</th><td><fieldset><legend class="screen-reader-text">Arten, die als Räume gelten</legend>';
	foreach ( $arten as $id => $name ) {
		printf( '<div><label><input type="checkbox" name="ct[raumarten][]" value="%d" %s> %s</label></div>', (int) $id, checked( in_array( (int) $id, ekg_ct_raumarten( $arten ), true ), true, false ), esc_html( $name ) );
	}
	echo '</fieldset><p class="description">Nur angehakte Arten stehen bei Terminen als Raum zur Auswahl. Geräte wie Beamer bitte nicht anhaken. Beim nächsten Abgleich verschwinden sie aus der Raumliste, wenn kein Termin sie verwendet.</p></td></tr>';
}

function ekg_ct_seite(): void {
	$o     = EKG_CT_Api::optionen();
	$stand = (array) get_option( 'ekg_ct_stand', array() );
	echo '<div class="wrap"><h1>ChurchTools</h1>';
	ekg_admin_hinweis();
	$bericht = get_transient( 'ekg_ct_bericht_' . get_current_user_id() );
	if ( is_array( $bericht ) ) {
		delete_transient( 'ekg_ct_bericht_' . get_current_user_id() );
		foreach ( $bericht as [ $art, $text ] ) {
			printf( '<div class="notice notice-%s"><p>%s</p></div>', esc_attr( $art ), esc_html( $text ) );
		}
	}
	echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="ekg_ct">';
	wp_nonce_field( 'ekg_ct' );
	echo '<table class="form-table">';
	printf( '<tr><th><label for="ct-url">Adresse</label></th><td><input class="regular-text" id="ct-url" type="url" name="ct[url]" value="%s" placeholder="https://ihre-gemeinde.church.tools"></td></tr>', esc_attr( $o['url'] ) );
	printf( '<tr><th><label for="ct-token">Login-Token</label></th><td><input class="regular-text" id="ct-token" type="password" autocomplete="new-password" name="ct[token]" placeholder="%s"><p class="description">Token des ChurchTools-Benutzers, über den die Website liest. Am besten ein eigener Benutzer nur mit Leserechten. Einen Benutzernamen braucht es nicht, „Verbindung prüfen“ zeigt, wem der Token gehört. Er wird verschlüsselt gespeichert und nie wieder angezeigt. Bitte nicht per Mail oder Chat weitergeben.</p></td></tr>', $o['token'] ? 'gespeichert, leer lassen zum Beibehalten' : '' );
	ekg_ct_feld_kalender( (int) $o['kalender'] );
	ekg_ct_feld_dienste( ekg_ct_nummern( $o['dienste'] ) );
	ekg_ct_feld_raumarten();
	echo '<tr><th><label for="ct-raum">Raum für neue Gottesdienste</label></th><td>';
	wp_dropdown_categories( array( 'taxonomy' => 'raum', 'hide_empty' => false, 'name' => 'ct[raum]', 'id' => 'ct-raum', 'value_field' => 'slug', 'selected' => $o['raum'], 'show_option_none' => 'keiner', 'option_none_value' => '' ) );
	echo '<p class="description">Lässt sich danach an jedem Gottesdienst ändern.</p></td></tr>';
	printf( '<tr><th><label for="ct-monate">Monate im Voraus</label></th><td><input id="ct-monate" type="number" min="1" max="24" name="ct[monate]" value="%d"></td></tr>', (int) $o['monate'] );
	printf( '<tr><th>Abgleich</th><td><label><input type="checkbox" name="ct[aktiv]" value="1" %s> automatisch abgleichen</label><p class="description">Höchstens einmal pro Stunde, sobald ein Cronjob oder ein Besuch auf der Website die Aufgabe auslöst.</p></td></tr></table>', checked( $o['aktiv'], true, false ) );
	submit_button( 'Speichern', 'primary', 'speichern', false );
	echo ' ';
	submit_button( 'Speichern und Verbindung prüfen', 'secondary', 'pruefen', false );
	echo ' ';
	submit_button( 'Speichern und jetzt abgleichen', 'secondary', 'abgleichen', false );
	echo '</form>';
	if ( $stand ) {
		echo '<h2>Letzter Abgleich</h2><p>' . esc_html( wp_date( 'j. F Y, H:i', $stand['zeit'] ) ) . ' Uhr: ' . esc_html( $stand['fehler'] ? $stand['fehler'] . ' Der letzte Stand blieb stehen.' : ekg_ct_zusammenfassung( $stand ) ) . '</p>';
	}
	echo '</div>';
}

function ekg_ct_zusammenfassung( array $z ): string {
	$text = sprintf( '%d Gottesdienste gelesen, %d neu, %d geändert, %d von der Website genommen.', $z['gesamt'], $z['neu'], $z['geaendert'], $z['entfernt'] );
	return $text . ( $z['offen'] || $z['fehler'] ? ' ' . ( $z['offen'] + $z['fehler'] ) . ' folgen beim nächsten Lauf.' : '' ) . ( $z['hinweis'] ? ' ' . $z['hinweis'] : '' );
}

add_action( 'admin_post_ekg_ct', static function (): void {
	check_admin_referer( 'ekg_ct' );
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( 'Keine Berechtigung.' );
	}
	$p   = wp_unslash( $_POST );
	$ct  = (array) ( $p['ct'] ?? array() );
	$alt = EKG_CT_Api::optionen();
	$url = untrailingslashit( esc_url_raw( trim( $ct['url'] ?? '' ), array( 'https' ) ) );
	// Bei neuer Adresse muss der Token neu eingegeben werden, damit er nie an einen fremden Server geht.
	$token = ! empty( $ct['token'] ) ? EKG_Krypt::verschluesseln( trim( $ct['token'] ) ) : ( $url === $alt['url'] ? $alt['token'] : '' );
	// Stand die Tabelle noch nicht auf der Seite, bleibt es bei der früheren Auswahl oder der Erkennung am Namen.
	$auswahl = array();
	foreach ( array_keys( ekg_ct_angebot_arten() ) as $was ) {
		$auswahl[ 'dienste_' . $was ] = empty( $ct['dienste_tabelle'] ) ? $alt[ 'dienste_' . $was ] : implode( ',', ekg_ct_nummern( $ct[ 'dienste_' . $was ] ?? '' ) );
	}
	update_option( 'ekg_churchtools', array(
		'url'      => $url,
		'token'    => $token,
		'kalender' => absint( $ct['kalender'] ?? 0 ),
		'raum'     => sanitize_title( $ct['raum'] ?? '' ),
		'dienste'  => implode( ',', ekg_ct_nummern( $ct['dienste'] ?? '' ) ),
		// Solange die Arten noch nicht zur Auswahl standen, bleibt eine frühere Auswahl stehen.
		'raumarten' => ekg_ct_auswahl()['raumarten'] ? implode( ',', ekg_ct_nummern( $ct['raumarten'] ?? '' ) ) : $alt['raumarten'],
		'monate'   => max( 1, min( 24, absint( $ct['monate'] ?? 12 ) ) ),
		'aktiv'    => ! empty( $ct['aktiv'] ),
	) + $auswahl, false );
	$bericht = array();
	// Ein neuer Token wird immer gleich geprüft, damit Kalender und Dienste zur Auswahl stehen.
	if ( isset( $p['pruefen'] ) || ! empty( $ct['token'] ) ) {
		$bericht = ekg_ct_pruefen();
	}
	if ( isset( $p['abgleichen'] ) ) {
		foreach ( array( ekg_ct_raeume_abgleichen(), ekg_ct_abgleichen() ) as $i => $e ) {
			$bericht[] = is_wp_error( $e ) ? array( 'error', $e->get_error_message() ) : array( 'success', $i ? ekg_ct_zusammenfassung( $e ) : $e['neu'] . ' Räume neu, ' . $e['verbunden'] . ' verbunden.' . ( $e['geraete'] ? ' ' . $e['geraete'] . ' Geräte ausgelassen' . ( $e['entfernt'] ? ', davon ' . $e['entfernt'] . ' aus der Raumliste entfernt' : '' ) . '.' : '' ) );
		}
	}
	if ( $bericht ) {
		set_transient( 'ekg_ct_bericht_' . get_current_user_id(), $bericht, 5 * MINUTE_IN_SECONDS );
	}
	ekg_zurueck( 'ekg-churchtools' );
} );

add_action( 'admin_notices', static function (): void {
	$o     = EKG_CT_Api::optionen();
	$stand = (array) get_option( 'ekg_ct_stand', array() );
	if ( $o['aktiv'] && current_user_can( 'manage_options' ) && ! empty( $stand['zeit'] ) && ( $stand['erfolg'] ?? 0 ) < time() - DAY_IN_SECONDS ) {
		echo '<div class="notice notice-warning"><p><strong>ChurchTools-Abgleich:</strong> seit über einem Tag kein erfolgreicher Lauf. ' . esc_html( $stand['fehler'] ) . '</p></div>';
	}
} );

add_filter( 'ekg_abkuerzungen', static function ( array $gruppen ): array {
	if ( current_user_can( 'manage_options' ) ) {
		$gruppen['Verwalten']['ChurchTools-Abgleich'] = admin_url( 'admin.php?page=ekg-churchtools' );
	}
	return $gruppen;
} );
