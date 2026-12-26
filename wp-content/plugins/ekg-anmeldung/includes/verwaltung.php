<?php
/** Verwaltung: Übersicht der Termine mit Anmeldung, Liste je Termin, Aktionen, Nachricht an alle, CSV und Druck. */
defined( 'ABSPATH' ) || exit;

add_action( 'ekg_rechte_hinweise', static function (): void {
	echo '<p style="max-width:1000px"><strong>Anmeldungen zu Terminen:</strong> Die Daten der Angemeldeten sehen nur Administratoren und die Personen, die beim Termin eingetragen sind. Das können mehrere sein.</p>';
} );

add_action( 'admin_menu', static function (): void {
	add_menu_page( 'Anmeldungen', 'Anmeldungen', 'edit_posts', 'ekg-anmeldungen', 'ekg_anm_seite', 'dashicons-clipboard', 27 );
	add_submenu_page( 'ekg-anmeldungen', 'Anmeldungen', 'Termine', 'edit_posts', 'ekg-anmeldungen', 'ekg_anm_seite' );
	add_submenu_page( 'ekg-anmeldungen', 'Vorlagen', 'Vorlagen', 'edit_posts', 'ekg-anmeldung-vorlagen', 'ekg_anm_vorlagen_seite' );
	add_submenu_page( 'ekg-anmeldungen', 'Absender', 'Absender', function_exists( 'ekg_abschnitt_recht' ) ? ekg_abschnitt_recht( 'absender' ) : 'manage_options', 'ekg-anmeldung-absender', 'ekg_anm_absender_seite' );
} );

add_action( 'admin_enqueue_scripts', static function ( string $seite ): void {
	if ( str_contains( $seite, 'ekg-anmeldung' ) ) {
		wp_enqueue_style( 'ekg-anmeldung-verwaltung', plugins_url( 'assets/verwaltung.css', __DIR__ ), array(), EKG_ANMELDUNG_VERSION );
		wp_enqueue_script( 'ekg-anmeldung-verwaltung', plugins_url( 'assets/verwaltung.js', __DIR__ ), array(), EKG_ANMELDUNG_VERSION, true );
	}
} );

add_filter( 'ekg_hinweistexte', static fn( array $t ): array => $t + array(
	'anm_erledigt'        => 'Erledigt.',
	'anm_unveraendert_fehler' => 'Nichts geändert. Vielleicht hatte die Anmeldung den Status schon.',
	'anm_vorgemerkt'      => 'Die Nachricht ist unterwegs. Sie geht in Paketen zu je ' . EKG_ANM_PAKET . ' hinaus.',
	'anm_laeuft_fehler'   => 'Es wird noch eine andere Nachricht verschickt. Bitte warten Sie, bis sie fertig ist.',
	'anm_leer_fehler'     => 'Nicht verschickt: Betreff, Text oder Empfänger fehlen.',
	'anm_vorlage'         => 'Die Vorlage ist gespeichert.',
	'anm_vorlage_weg'     => 'Die Vorlage ist gelöscht.',
	'anm_eingabe_fehler'  => 'Gespeichert, aber bitte prüfen Sie die Hinweise unten.',
	'anm_absender_fehler' => 'Gespeichert. Einträge ohne gültige E-Mail-Adresse wurden weggelassen.',
) );

/** Lage in wenigen Worten, für Listen und den Kasten im Editor. */
function ekg_anm_lage_kurz( int $termin, array $k, array $stand ): string {
	return array( 'abgesagt' => 'Termin abgesagt', 'vorbei' => 'geschlossen', 'aus' => 'nicht freigeschaltet', 'noch_nicht' => 'öffnet am ' . ekg_datum_text( $k['beginn'] ?: 'now', 'j. M' ), 'offen' => 'offen', 'warteliste' => 'voll, Warteliste offen', 'voll' => 'voll' )[ ekg_anm_lage( $termin, $k, $stand ) ];
}

function ekg_anm_seite(): void {
	$termin = (int) ( $_GET['termin'] ?? 0 );
	if ( ! $termin ) {
		ekg_anm_uebersicht();
		return;
	}
	if ( 'einrichten' === ( $_GET['ansicht'] ?? '' ) || ! ekg_anm_konfig( $termin ) ) {
		if ( ! ekg_anm_darf_einrichten( $termin ) ) {
			wp_die( 'Diese Anmeldung können Sie nicht einrichten. Zugriff geben die eingetragenen Personen oder die Administration.' );
		}
		ekg_anm_einrichten_seite( $termin );
		return;
	}
	if ( ! ekg_anm_darf( $termin ) ) {
		wp_die( 'Für diese Anmeldungen haben Sie keinen Zugriff. Zugriff geben die eingetragenen Personen oder die Administration.' );
	}
	'nachricht' === ( $_GET['ansicht'] ?? '' ) ? ekg_anm_nachricht_seite( $termin ) : ekg_anm_liste_seite( $termin );
}

/** Termine mit Anmeldung, auf die diese Person Zugriff hat oder die sie einrichten darf. */
function ekg_anm_meine_termine(): array {
	$ids = get_posts( array( 'post_type' => 'veranstaltung', 'post_status' => array( 'publish', 'future', 'draft', 'pending', 'private' ), 'numberposts' => -1, 'fields' => 'ids', 'meta_key' => EKG_ANM_META ) );
	return array_values( array_filter( $ids, static fn( int $id ): bool => ekg_anm_darf( $id ) || ekg_anm_darf_einrichten( $id ) ) );
}

function ekg_anm_uebersicht(): void {
	$zeilen = array();
	foreach ( ekg_anm_meine_termine() as $id ) {
		$zeilen[] = array( $id, ekg_anm_zeitraum( $id ) );
	}
	$jetzt = ekg_anm_jetzt();
	$alt   = static fn( array $z ): bool => $z[1]['ende'] && $z[1]['ende'] < $jetzt;
	usort( $zeilen, static fn( array $a, array $b ): int => array( $alt( $a ), $alt( $a ) ? $b[1]['beginn'] : $a[1]['beginn'] ) <=> array( $alt( $b ), $alt( $a ) ? $a[1]['beginn'] : $b[1]['beginn'] ) );
	echo '<div class="wrap"><h1>Anmeldungen</h1>';
	ekg_admin_hinweis();
	$waehlbar = array_filter( ekg_termine_liste( array( 'einmal' => true, 'anzahl' => 300, 'mit_ausgeblendeten' => true ) ), static fn( array $t ): bool => ! ekg_anm_konfig( $t['id'] ) && ekg_anm_darf_einrichten( $t['id'] ) );
	echo '<p>Eine Anmeldung gehört immer zu einem Termin. Bei Entwürfen finden Sie sie rechts im Kasten „Anmeldung“.</p>';
	if ( $waehlbar ) {
		echo '<form method="get"><input type="hidden" name="page" value="ekg-anmeldungen"><input type="hidden" name="ansicht" value="einrichten"><label for="anm-termin">Anmeldung einrichten für</label> <select id="anm-termin" name="termin">';
		foreach ( $waehlbar as $t ) {
			printf( '<option value="%d">%s: %s</option>', $t['id'], esc_html( ekg_datum_text( $t['beginn'], 'j. M Y' ) ), esc_html( ekg_anm_titel( $t['id'] ) ) );
		}
		echo '</select> <button class="button">Weiter</button></form>';
	}
	if ( ! $zeilen ) {
		echo '<p>Noch gibt es keine Anmeldung.</p></div>';
		return;
	}
	$mit_bereich = function_exists( 'ekg_bereich_zeile_html' ) && ekg_weitere_bereiche();   // ab EKG Kern 0.17.0
	if ( $mit_bereich ) {
		$von    = array_map( static fn( array $z ): string => ekg_bereich_von( $z[0] ), $zeilen );
		$anzahl = array_count_values( $von );
		$wahl   = isset( $_GET['bereich'] ) && is_string( $_GET['bereich'] ) ? sanitize_title( wp_unslash( $_GET['bereich'] ) ) : '';
		$wahl   = isset( ekg_bereich_namen()[ $wahl ] ) ? $wahl : '';
		$punkte = array( '' => array( 'Alle', count( $zeilen ) ) );
		foreach ( ekg_bereich_namen() as $slug => $name ) {
			$punkte[ $slug ] = array( $name, $anzahl[ $slug ] ?? 0 );
		}
		echo '<div style="margin-top:1.2rem">' . ekg_bereich_zeile_html( $punkte, $wahl, 'bereich' ) . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput
		$zeilen = array_filter( $zeilen, static fn( array $z, int $i ): bool => ! $wahl || $von[ $i ] === $wahl, ARRAY_FILTER_USE_BOTH );
		if ( ! $zeilen ) {
			echo '<p>In diesem Bereich gibt es noch keine Anmeldung.</p></div>';
			return;
		}
	}
	echo '<table class="widefat striped ekg-anm-tabelle" style="margin-top:' . ( $mit_bereich ? '.4rem' : '1.2rem' ) . '"><thead><tr><th>Termin</th>' . ( $mit_bereich ? '<th>Bereiche</th>' : '' ) . '<th>Beginn</th><th>Lage</th><th>Angemeldet</th><th>Warteliste</th><th></th></tr></thead><tbody>';
	foreach ( $zeilen as [ $id, $z ] ) {
		$k     = ekg_anm_konfig( $id );
		$s     = ekg_anm_stand( $id );
		$archiv = get_post_meta( $id, '_ekg_anm_statistik', true );
		$darf  = ekg_anm_darf( $id );
		$zahl  = $archiv && ! $s['angemeldet'] ? $archiv['personen'] . ' (gelöscht)' : $s['angemeldet'] . ( $k['plaetze'] ? ' von ' . $k['plaetze'] : '' );
		printf( '<tr><td><strong>%s</strong></td>%s<td>%s</td><td>%s</td><td>%s</td><td>%s</td><td>%s</td></tr>',
			$darf ? '<a href="' . esc_url( ekg_anm_admin_url( $id ) ) . '">' . esc_html( ekg_anm_titel( $id ) ) . '</a>' : esc_html( ekg_anm_titel( $id ) ),
			$mit_bereich ? '<td>' . esc_html( ekg_bereich_namen()[ ekg_bereich_von( $id ) ] ?? '' ) . '</td>' : '',
			esc_html( $z['beginn'] ? ekg_datum_text( $z['beginn'], 'j. M Y' ) : 'ohne Datum' ), esc_html( ekg_anm_lage_kurz( $id, $k, $s ) ), esc_html( $zahl ), esc_html( (string) ( $archiv && ! $s['warteliste'] ? $archiv['warteliste'] : $s['warteliste'] ) ),
			ekg_anm_darf_einrichten( $id ) ? '<a href="' . esc_url( ekg_anm_admin_url( $id, 'einrichten' ) ) . '">Einrichten</a>' : '' );
	}
	echo '</tbody></table></div>';
}

/* ---------- Liste ---------- */

function ekg_anm_wert_text( array $f, string $wert ): string {
	return in_array( $f['art'], array( 'datum', 'geburtsdatum' ), true ) && ekg_datum( $wert ) ? ekg_datum_text( $wert, 'd.m.Y' ) : $wert;
}

function ekg_anm_kopf( int $termin, string $aktiv ): void {
	echo '<div class="wrap ekg-anm"><h1>' . esc_html( ekg_anm_titel( $termin ) ) . '</h1><p class="ekg-anm-zeit">' . esc_html( ekg_anm_zeittext( $termin ) ) . '</p><nav class="nav-tab-wrapper ekg-nicht-drucken">';
	foreach ( array( 'liste' => 'Anmeldungen', 'nachricht' => 'Nachricht schreiben', 'einrichten' => 'Einrichten' ) as $a => $name ) {
		if ( 'einrichten' === $a ? ekg_anm_darf_einrichten( $termin ) : ekg_anm_darf( $termin ) && ekg_anm_konfig( $termin ) ) {
			printf( '<a class="nav-tab%s" href="%s"%s>%s</a>', $a === $aktiv ? ' nav-tab-active' : '', esc_url( ekg_anm_admin_url( $termin, $a ) ), $a === $aktiv ? ' aria-current="page"' : '', esc_html( $name ) );
		}
	}
	echo '<a class="nav-tab" href="' . esc_url( get_permalink( $termin ) ) . '#anmeldung">Terminseite ansehen</a></nav>';
	ekg_admin_hinweis();
}

function ekg_anm_liste_seite( int $termin ): void {
	$k     = ekg_anm_konfig( $termin );
	$alle  = ekg_anm_liste( $termin );
	$stand = ekg_anm_stand( $termin );
	ekg_anm_kopf( $termin, 'liste' );
	$post = get_post_meta( $termin, EKG_ANM_POST, true );
	if ( ! empty( $post['offen'] ) ) {
		$n = count( $post['offen'] );
		echo '<div class="notice notice-info"><p>Nachricht „' . esc_html( $post['betreff'] ) . '“: ' . (int) $post['gesendet'] . ' verschickt, noch ' . (int) $n . ' offen. Lassen Sie die Seite offen, dann geht es gleich weiter. Sonst folgt der Rest im Hintergrund.</p><form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" data-weiter><input type="hidden" name="action" value="ekg_anm_paket"><input type="hidden" name="termin" value="' . (int) $termin . '">';
		wp_nonce_field( 'ekg_anm_' . $termin );
		echo '<p><button class="button">Nächstes Paket senden</button></p></form></div>';
	} elseif ( ! empty( $post['fehler'] ) ) {
		echo '<div class="notice notice-warning"><p>Die letzte Nachricht konnte an ' . (int) $post['fehler'] . ' Personen nicht verschickt werden. Bei ihnen steht es im Verlauf.</p></div>';
	}
	if ( get_post_meta( $termin, 'ekg_abgesagt', true ) && $stand['anmeldungen'] ) {
		echo '<div class="notice notice-warning ekg-nicht-drucken"><p>Der Termin ist abgesagt. Die Angemeldeten bekommen davon nicht von selbst eine Mail. <a href="' . esc_url( ekg_anm_admin_url( $termin, 'nachricht' ) . '&art=absage' ) . '">Absage an alle vorbereiten</a></p></div>';
	}
	$offen = 0;
	foreach ( $alle as $z ) {
		$offen += 'angemeldet' === $z->status && ! $z->bezahlt ? $z->betrag : 0;
	}
	echo '<p class="ekg-anm-zahlen"><strong>' . (int) $stand['angemeldet'] . ( $k['plaetze'] ? ' von ' . (int) $k['plaetze'] . ' Plätzen' : ' Personen' ) . ' belegt</strong>' . ( $k['plaetze'] && $stand['angemeldet'] > $k['plaetze'] ? ' (überbucht)' : '' ) . ', Warteliste: ' . (int) $stand['warteliste'] . ( $offen ? ', noch nicht bezahlt: ' . esc_html( ekg_anm_euro( $offen ) ) : '' ) . '. Anmeldung: ' . esc_html( ekg_anm_lage_kurz( $termin, $k, $stand ) ) . '.</p>';
	if ( ! $alle ) {
		echo '<p>Noch hat sich niemand angemeldet.</p></div>';
		return;
	}
	echo '<p class="ekg-nicht-drucken"><a class="button" href="' . esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=ekg_anm_csv&termin=' . $termin ), 'ekg_anm_' . $termin ) ) . '">Als Tabelle herunterladen (CSV)</a> <button class="button" type="button" data-drucken>Drucken</button></p>';
	foreach ( ekg_anm_statusnamen() as $status => $name ) {
		$teil = array_values( array_filter( $alle, static fn( $z ): bool => $z->status === $status ) );
		if ( ! $teil ) {
			continue;
		}
		$weg = in_array( $status, array( 'storniert', 'abgemeldet' ), true );
		echo $weg ? '<details class="ekg-nicht-drucken"><summary><h2>' . esc_html( $name ) . ' (' . count( $teil ) . ')</h2></summary>' : '<h2>' . esc_html( $name ) . '</h2>';
		echo '<table class="widefat striped ekg-anm-tabelle"><thead><tr><th>Nr.</th><th>Angemeldet von</th><th>Teilnehmende und Angaben</th>' . ( $k['preis'] || $k['preis_weitere'] ? '<th>Betrag</th>' : '' ) . '<th class="ekg-nicht-drucken">Bearbeiten</th></tr></thead><tbody>';
		foreach ( $teil as $nr => $z ) {
			ekg_anm_zeile( $z, $nr + 1, $k, $stand );
		}
		echo '</tbody></table>' . ( $weg ? '</details>' : '' );
	}
	$z = ekg_anm_zeitraum( $termin );
	echo '<p class="ekg-nicht-drucken">' . ( $z['ende'] ? 'Die Warteliste und stornierte Anmeldungen werden mit dem Ende des Termins gelöscht, alle übrigen ' . (int) $k['loeschen_wochen'] . ' Wochen danach.' : 'Diese Reihe hat kein Ende. Anmeldungen werden ein Jahr nach ihrem Eingang gelöscht.' ) . '</p></div>';
}

function ekg_anm_zeile( object $z, int $nr, array $k, array $stand ): void {
	$felder = static function ( array $liste, array $werte ): string {
		$aus = '';
		foreach ( $liste as $f ) {
			$w    = (string) ( $werte[ $f['key'] ] ?? '' );
			$aus .= '' === $w ? '' : '<br><span class="ekg-anm-frage">' . esc_html( $f['name'] ) . ':</span> ' . nl2br( esc_html( ekg_anm_wert_text( $f, $w ) ) );
		}
		return $aus;
	};
	echo '<tr><td>' . (int) $nr . '</td><td><strong>' . esc_html( $z->d['name'] ) . '</strong><br>' . ( $z->d['mail'] ? '<a href="' . esc_url( 'mailto:' . $z->d['mail'] ) . '">' . esc_html( $z->d['mail'] ) . '</a><br>' : '' ) . esc_html( ekg_datum_text( $z->eingang, 'j. M Y' ) . ', ' . ekg_uhr( substr( $z->eingang, 11, 5 ) ) ) . ' Uhr' . $felder( ekg_anm_felder( $k, 'anmeldung', true ), $z->d['felder'] ) . '</td><td>';
	if ( ! $z->lesbar ) {
		echo 'Die Angaben lassen sich nicht entschlüsseln. Das passiert, wenn die Schlüssel in der wp-config.php geändert wurden.';
	}
	foreach ( $z->d['personen'] as $p ) {
		echo '<div class="ekg-anm-person"><strong>' . esc_html( $p['name'] ) . '</strong>' . $felder( ekg_anm_felder( $k, 'person', true ), $p['felder'] ) . '</div>';   // phpcs:ignore
	}
	$gesund = ! empty( $z->d['gesundheit'] ) || ekg_anm_gesundheit_beantwortet( $k, $z->d );
	if ( $gesund ) {
		echo '<p class="ekg-anm-notiz">Gesundheitsangaben: ' . ( empty( $z->d['gesundheit'] ) ? '<strong>keine Einwilligung gespeichert</strong>' : 'Einwilligung liegt vor' ) . '</p>';
	}
	if ( $z->d['verlauf'] && str_starts_with( (string) end( $z->d['verlauf'] )[1], 'FEHLER' ) ) {
		echo '<p class="ekg-anm-notiz"><strong>Die letzte E-Mail an diese Person wurde nicht verschickt.</strong></p>';
	}
	echo $z->d['notiz'] ? '<p class="ekg-anm-notiz">Notiz: ' . nl2br( esc_html( $z->d['notiz'] ) ) . '</p>' : '';
	echo '</td>';
	if ( $k['preis'] || $k['preis_weitere'] ) {
		echo '<td>' . esc_html( ekg_anm_euro( $z->betrag ) ) . '<br>' . ( $z->betrag ? ( $z->bezahlt ? 'bezahlt' : 'offen' ) : '' ) . '</td>';
	}
	echo '<td class="ekg-nicht-drucken"><details><summary>Bearbeiten</summary><form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="ekg_anm_aktion"><input type="hidden" name="id" value="' . (int) $z->id . '">';
	wp_nonce_field( 'ekg_anm_aktion_' . $z->id );
	$knopf   = static fn( string $was, string $text, string $frage = '' ): string => '<button class="button" name="was" value="' . $was . '"' . ( $frage ? ' data-frage="' . esc_attr( $frage ) . '"' : '' ) . '>' . $text . '</button> ';
	$zu_viel = $k['plaetze'] && $stand['angemeldet'] + $z->anzahl > $k['plaetze'];
	echo '<p>';
	if ( 'angemeldet' !== $z->status ) {
		echo $knopf( 'zulassen', 'Platz geben', $zu_viel ? 'Damit sind ' . ( $stand['angemeldet'] + $z->anzahl ) . ' von ' . $k['plaetze'] . ' Plätzen belegt, der Termin ist dann überbucht. Trotzdem zulassen?' : '' );   // phpcs:ignore
	}
	if ( 'warteliste' !== $z->status ) {
		echo $knopf( 'warteliste', 'Auf die Warteliste' );   // phpcs:ignore
	}
	if ( in_array( $z->status, array( 'angemeldet', 'warteliste' ), true ) ) {
		echo $knopf( 'stornieren', 'Stornieren', 'Diese Anmeldung stornieren?' );   // phpcs:ignore
	}
	echo '</p><p><label><input type="checkbox" name="mail" value="1" checked> Die Person per E-Mail benachrichtigen</label></p>';
	if ( $zu_viel && 'angemeldet' !== $z->status ) {
		echo '<p>Achtung: Mit „Platz geben“ ist der Termin überbucht. Das ist erlaubt.</p>';
	}
	if ( $z->betrag ) {
		echo '<p>' . $knopf( 'bezahlt', $z->bezahlt ? 'Doch nicht bezahlt' : 'Als bezahlt markieren' ) . '</p>';   // phpcs:ignore
	}
	if ( $gesund ) {
		echo '<p>' . $knopf( 'gesundheit', 'Gesundheitsangaben löschen', 'Die Gesundheitsangaben dieser Anmeldung löschen? Das lässt sich nicht rückgängig machen, die Anmeldung bleibt bestehen.' ) . '<br>Zum Beispiel, wenn die Einwilligung widerrufen wird.</p>';   // phpcs:ignore
	}
	echo '<p><label for="n-' . (int) $z->id . '">Notiz (sieht nur das Team)</label><textarea id="n-' . (int) $z->id . '" name="notiz" rows="2">' . esc_textarea( $z->d['notiz'] ) . '</textarea>' . $knopf( 'notiz', 'Notiz speichern' ) . '</p><p>Verlauf:<br>';   // phpcs:ignore
	foreach ( $z->d['verlauf'] as [ $wann, $was ] ) {
		echo esc_html( ekg_datum_text( $wann, 'j. M' ) . ', ' . ekg_uhr( substr( $wann, 11, 5 ) ) . ' Uhr: ' . $was ) . '<br>';
	}
	echo '</p>' . ( in_array( $z->status, array( 'storniert', 'abgemeldet' ), true ) ? '<p>' . $knopf( 'loeschen', 'Endgültig löschen', 'Alle Angaben dieser Anmeldung löschen? Das lässt sich nicht rückgängig machen.' ) . '</p>' : '' ) . '</form></details></td></tr>';   // phpcs:ignore
}

add_action( 'admin_post_ekg_anm_aktion', static function (): void {
	$id = (int) ( $_POST['id'] ?? 0 );
	check_admin_referer( 'ekg_anm_aktion_' . $id );
	$z = ekg_anm_lesen( $id );
	if ( ! $z || ! ekg_anm_darf( $z->termin ) ) {
		wp_die( 'Für diese Anmeldung haben Sie keinen Zugriff, oder sie wurde schon gelöscht.' );
	}
	$mail = ! empty( $_POST['mail'] );
	$wer  = wp_get_current_user()->display_name;
	$ok   = true;
	switch ( $_POST['was'] ?? '' ) {
		case 'zulassen':
			$ok = ekg_anm_status_setzen( $id, 'angemeldet', $mail ? 'nachgerueckt' : '', 'Platz gegeben von ' . $wer );
			break;
		case 'warteliste':
			$ok = ekg_anm_status_setzen( $id, 'warteliste', $mail ? 'verschoben' : '', 'auf die Warteliste gesetzt von ' . $wer );
			break;
		case 'stornieren':
			$ok = ekg_anm_status_setzen( $id, 'storniert', $mail ? 'storniert' : '', 'storniert von ' . $wer );
			break;
		case 'bezahlt':
			ekg_anm_aendern( $id, array( 'bezahlt' => $z->bezahlt ? 0 : 1 ), array(), ( $z->bezahlt ? 'als offen markiert von ' : 'als bezahlt markiert von ' ) . $wer );
			break;
		case 'notiz':
			ekg_anm_aendern( $id, array(), array( 'notiz' => mb_substr( trim( sanitize_textarea_field( wp_unslash( (string) ( $_POST['notiz'] ?? '' ) ) ) ), 0, 2000 ) ) );
			break;
		case 'gesundheit':
			$ok = ekg_anm_gesundheit_loeschen( $id, 'Gesundheitsangaben gelöscht von ' . $wer );
			break;
		case 'loeschen':
			$ok = in_array( $z->status, array( 'storniert', 'abgemeldet' ), true ) && $GLOBALS['wpdb']->delete( ekg_anm_tabelle(), array( 'id' => $id ) );
			break;
		default:
			$ok = false;
	}
	ekg_zurueck( 'ekg-anmeldungen', $ok ? 'anm_erledigt' : 'anm_unveraendert_fehler', '&termin=' . $z->termin );
} );

/* ---------- Nachricht an alle ---------- */

function ekg_anm_empfaenger_ids( int $termin, string $wen ): array {
	$status = array( 'angemeldet' => array( 'angemeldet' ), 'warteliste' => array( 'warteliste' ), 'alle' => array( 'angemeldet', 'warteliste' ) )[ $wen ] ?? array();
	return $status ? array_column( ekg_anm_liste( $termin, $status ), 'id' ) : array();
}

function ekg_anm_nachricht_seite( int $termin ): void {
	$k      = ekg_anm_konfig( $termin );
	$absage = 'absage' === ( $_GET['art'] ?? '' );
	[ $betreff, $text ] = $absage ? ekg_anm_mailtext( $k, 'absage' ) : array( '{termin}', "Guten Tag {name},\n\n\n\nHerzliche Grüße\n{gemeinde}" );
	ekg_anm_kopf( $termin, 'nachricht' );
	echo '<p>Alle bekommen eine eigene Mail, niemand sieht die Adressen der anderen.' . ( $absage ? '' : ' <a href="' . esc_url( ekg_anm_admin_url( $termin, 'nachricht' ) . '&art=absage' ) . '">Text für eine Absage einsetzen</a>' ) . '</p><form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="ekg_anm_nachricht"><input type="hidden" name="termin" value="' . (int) $termin . '">';
	wp_nonce_field( 'ekg_anm_' . $termin );
	echo '<fieldset><legend><strong>An wen?</strong></legend>';
	foreach ( array( 'angemeldet' => 'Alle Angemeldeten', 'warteliste' => 'Alle auf der Warteliste', 'alle' => 'Angemeldete und Warteliste' ) as $wen => $name ) {
		$n = count( ekg_anm_empfaenger_ids( $termin, $wen ) );
		printf( '<p><label><input type="radio" name="wen" value="%s" required%s%s> %s (%d %s)</label></p>', esc_attr( $wen ), checked( $wen, $absage ? 'alle' : '', false ), disabled( $n, 0, false ), esc_html( $name ), (int) $n, 1 === $n ? 'Mail' : 'Mails' );
	}
	echo '</fieldset><p><label for="m-betreff"><strong>Betreff</strong></label><br><input type="text" class="large-text" id="m-betreff" name="betreff" required value="' . esc_attr( $betreff ) . '"></p><p><label for="m-text"><strong>Text</strong></label><br><textarea class="large-text" id="m-text" name="text" rows="14" required>' . esc_textarea( $text ) . '</textarea></p>';
	ekg_anm_platzhalter_hilfe();
	echo '<p><button class="button button-primary" data-frage="Diese Nachricht jetzt verschicken?">Nachricht verschicken</button></p></form></div>';
}

function ekg_anm_platzhalter_hilfe(): void {
	echo '<details class="ekg-anm-hilfe"><summary>Platzhalter, die beim Verschicken ersetzt werden</summary><dl>';
	foreach ( ekg_anm_platzhalter() as $p => $text ) {
		echo '<dt><code>{' . esc_html( $p ) . '}</code></dt><dd>' . esc_html( $text ) . '</dd>';
	}
	echo '</dl></details>';
}

function ekg_anm_termin_pruefen(): int {
	$termin = (int) ( $_REQUEST['termin'] ?? 0 );
	check_admin_referer( 'ekg_anm_' . $termin );
	if ( ! ekg_anm_konfig( $termin ) || ! ekg_anm_darf( $termin ) ) {
		wp_die( 'Für diese Anmeldungen haben Sie keinen Zugriff.' );
	}
	return $termin;
}

add_action( 'admin_post_ekg_anm_nachricht', static function (): void {
	$termin  = ekg_anm_termin_pruefen();
	$p       = wp_unslash( $_POST );
	$betreff = trim( sanitize_text_field( (string) ( $p['betreff'] ?? '' ) ) );
	$text    = trim( sanitize_textarea_field( (string) ( $p['text'] ?? '' ) ) );
	$ids     = ekg_anm_empfaenger_ids( $termin, (string) ( $p['wen'] ?? '' ) );
	if ( ! $betreff || ! $text || ! $ids ) {
		ekg_zurueck( 'ekg-anmeldungen', 'anm_leer_fehler', '&termin=' . $termin . '&ansicht=nachricht' );
	}
	if ( ! ekg_anm_post_vormerken( $termin, $betreff, $text, $ids ) ) {
		ekg_zurueck( 'ekg-anmeldungen', 'anm_laeuft_fehler', '&termin=' . $termin );
	}
	ekg_anm_post_weiter( $termin );
	ekg_zurueck( 'ekg-anmeldungen', 'anm_vorgemerkt', '&termin=' . $termin );
} );

add_action( 'admin_post_ekg_anm_paket', static function (): void {
	$termin = ekg_anm_termin_pruefen();
	ekg_anm_post_weiter( $termin );
	ekg_zurueck( 'ekg-anmeldungen', 'anm_vorgemerkt', '&termin=' . $termin );
} );

/* ---------- CSV ---------- */

/** Schützt davor, dass eine Tabellenkalkulation eine Eingabe als Formel ausführt. */
function ekg_anm_csv_zelle( string $wert ): string {
	return preg_match( '/^[=+\-@\t\r]/', $wert ) ? "'" . $wert : $wert;
}

/** Eine Zeile je Person, damit sich die Tabelle direkt als Teilnahmeliste eignet. */
function ekg_anm_csv( int $termin ): string {
	$k      = ekg_anm_konfig( $termin );
	$je_anm = ekg_anm_felder( $k, 'anmeldung', true );
	$je_p   = ekg_anm_felder( $k, 'person', true );
	$zeilen = array( array_merge( array( 'Anmeldung', 'Status', 'Eingang', 'Name', 'Angemeldet von', 'E-Mail' ), array_column( $je_p, 'name' ), array_column( $je_anm, 'name' ), array( 'Betrag der Anmeldung', 'Bezahlt', 'Notiz' ) ) );
	foreach ( ekg_anm_liste( $termin ) as $z ) {
		foreach ( $z->d['personen'] ?: array( array( 'name' => $z->d['name'], 'felder' => array() ) ) as $i => $p ) {
			$wert     = static fn( array $f, array $w ): string => ekg_anm_wert_text( $f, (string) ( $w[ $f['key'] ] ?? '' ) );
			$zeilen[] = array_merge(
				array( (string) $z->id, ekg_anm_statusnamen()[ $z->status ], ekg_datum_text( $z->eingang, 'd.m.Y' ) . ' ' . substr( $z->eingang, 11, 5 ), $p['name'], $z->d['name'], $z->d['mail'] ),
				array_map( static fn( array $f ): string => $wert( $f, $p['felder'] ), $je_p ),
				array_map( static fn( array $f ): string => $wert( $f, $z->d['felder'] ), $je_anm ),
				array( 0 === $i ? number_format( $z->betrag / 100, 2, ',', '' ) : '', $z->betrag ? ( $z->bezahlt ? 'ja' : 'nein' ) : '', $z->d['notiz'] )
			);
		}
	}
	$datei = fopen( 'php://temp', 'r+' );
	foreach ( $zeilen as $zeile ) {
		fputcsv( $datei, array_map( 'ekg_anm_csv_zelle', $zeile ), ';', '"', '' );
	}
	rewind( $datei );
	return "\xEF\xBB\xBF" . stream_get_contents( $datei );
}

add_action( 'admin_post_ekg_anm_csv', static function (): void {
	$termin = ekg_anm_termin_pruefen();
	nocache_headers();
	header( 'Content-Type: text/csv; charset=UTF-8' );
	header( 'Content-Disposition: attachment; filename="anmeldungen-' . sanitize_title( ekg_anm_titel( $termin ) ) . '.csv"' );
	echo ekg_anm_csv( $termin );   // phpcs:ignore
	exit;
} );

/* ---------- Kasten im Editor und Abkürzungen ---------- */

add_action( 'enqueue_block_editor_assets', static function (): void {
	if ( 'veranstaltung' !== ( get_current_screen()->post_type ?? '' ) ) {
		return;
	}
	$id = (int) get_the_ID();
	$k  = $id ? ekg_anm_konfig( $id ) : null;
	$s  = $k ? ekg_anm_stand( $id ) : null;
	wp_enqueue_script( 'ekg-anmeldung-editor', plugins_url( 'assets/editor.js', __DIR__ ), array( 'wp-plugins', 'wp-editor', 'wp-element', 'wp-components', 'wp-data' ), EKG_ANMELDUNG_VERSION, true );
	wp_add_inline_script( 'ekg-anmeldung-editor', 'window.ekgAnmeldung = ' . wp_json_encode( array(
		'url'        => admin_url( 'admin.php?page=ekg-anmeldungen&termin=' ),
		'text'       => $k ? 'Anmeldung: ' . ekg_anm_lage_kurz( $id, $k, $s ) . '. Angemeldet: ' . $s['angemeldet'] . ( $k['plaetze'] ? ' von ' . $k['plaetze'] : '' ) . ', Warteliste: ' . $s['warteliste'] . '.' : '',
		'liste'      => (bool) $k && ekg_anm_darf( $id ),
		'einrichten' => ! $k || ekg_anm_darf_einrichten( $id ),
	) ) . ';', 'before' );
} );

add_filter( 'ekg_abkuerzungen', static function ( array $a ): array {
	if ( current_user_can( 'edit_posts' ) ) {
		$a['Ansehen & ändern']['Anmeldungen'] = admin_url( 'admin.php?page=ekg-anmeldungen' );
	}
	return $a;
} );
