<?php
/** Einrichten einer Anmeldung, Vorlagen und Absender. Termin und Vorlage benutzen dasselbe Formular. */
defined( 'ABSPATH' ) || exit;

function ekg_anm_einrichten_seite( int $termin ): void {
	$k     = ekg_anm_konfig( $termin );
	$start = null === $k;
	ekg_anm_kopf( $termin, 'einrichten' );
	$meldungen = get_transient( 'ekg_anm_fehler_' . get_current_user_id() );
	if ( $meldungen ) {
		delete_transient( 'ekg_anm_fehler_' . get_current_user_id() );
		echo '<div class="notice notice-error"><ul>';
		foreach ( (array) $meldungen as $m ) {
			echo '<li>' . esc_html( $m ) . '</li>';
		}
		echo '</ul></div>';
	}
	if ( $start ) {
		$vorlagen = ekg_anm_vorlagen();
		$wahl     = sanitize_key( $_GET['vorlage'] ?? '' );
		if ( $vorlagen ) {
			echo '<form method="get" class="ekg-anm-vorlage"><input type="hidden" name="page" value="ekg-anmeldungen"><input type="hidden" name="ansicht" value="einrichten"><input type="hidden" name="termin" value="' . (int) $termin . '"><label for="v-wahl"><strong>Mit einer Vorlage beginnen</strong></label> <select id="v-wahl" name="vorlage"><option value="">ohne Vorlage</option>';
			foreach ( $vorlagen as $id => $v ) {
				printf( '<option value="%s"%s>%s</option>', esc_attr( $id ), selected( $wahl, $id, false ), esc_html( $v['name'] ) );
			}
			echo '</select> <button class="button">Einsetzen</button></form>';
		}
		$k = ekg_anm_frisch( $vorlagen[ $wahl ]['konfig'] ?? array() );
		if ( ! in_array( get_current_user_id(), $k['personen'], true ) ) {
			$k['personen'][] = get_current_user_id();
		}
	}
	echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="ekg-anm-form"><input type="hidden" name="action" value="ekg_anm_einrichten"><input type="hidden" name="termin" value="' . (int) $termin . '">';
	wp_nonce_field( 'ekg_anm_einrichten_' . $termin );
	ekg_anm_konfig_felder( $k, $termin );
	echo '<p class="submit"><button class="button button-primary" name="weiter" value="">Speichern</button></p><h2>Für das nächste Mal</h2><p>Speichert die Anmeldung und legt dieselben Einstellungen als Vorlage ab, ohne Zeitraum. Gibt es den Namen schon, wird die Vorlage ersetzt.</p><p><label for="v-name">Name der Vorlage</label> <input type="text" id="v-name" name="vorlage_name" list="v-namen" placeholder="z. B. Kinderbibelwoche"><datalist id="v-namen">';
	foreach ( ekg_anm_vorlagen() as $v ) {
		echo '<option value="' . esc_attr( $v['name'] ) . '">';
	}
	echo '</datalist> <button class="button" name="weiter" value="vorlage">Speichern und als Vorlage ablegen</button></p></form></div>';
}

function ekg_anm_konfig_felder( array $k, int $termin = 0 ): void {
	$zeile = static function ( string $id, string $name, string $feld, string $hilfe = '' ): void {
		echo '<tr><th scope="row"><label for="k-' . esc_attr( $id ) . '">' . esc_html( $name ) . '</label></th><td>' . $feld . ( $hilfe ? '<p class="description">' . esc_html( $hilfe ) . '</p>' : '' ) . '</td></tr>';   // phpcs:ignore
	};
	$ein   = static fn( string $n, string $typ, string $wert, string $extra = '' ): string => '<input type="' . $typ . '" id="k-' . $n . '" name="k[' . $n . ']" value="' . esc_attr( $wert ) . '" ' . $extra . '>';
	$haken = static fn( string $n, string $text, bool $an ): string => '<label><input type="checkbox" id="k-' . $n . '" name="k[' . $n . ']" value="1"' . checked( $an, true, false ) . '> ' . esc_html( $text ) . '</label>';
	$wahl  = static function ( string $n, array $optionen, string $wert ): string {
		$h = '<select id="k-' . $n . '" name="k[' . $n . ']">';
		foreach ( $optionen as $o => $t ) {
			$h .= '<option value="' . esc_attr( $o ) . '"' . selected( $wert, (string) $o, false ) . '>' . esc_html( $t ) . '</option>';
		}
		return $h . '</select>';
	};
	$geld  = static fn( ?int $c ): string => null === $c ? '' : number_format( $c / 100, 2, ',', '' );

	if ( $termin ) {
		echo '<h2>Zeitraum</h2><table class="form-table">';
		$zeile( 'aktiv', 'Freischalten', $haken( 'aktiv', 'Das Formular steht auf der Terminseite', $k['aktiv'] ), 'Sie selbst sehen das Formular schon vorher als Vorschau.' );
		$zeile( 'beginn', 'Anmeldung ab', $ein( 'beginn', 'datetime-local', $k['beginn'] ), 'Leer: ab sofort. Vorher steht auf der Seite, wann es losgeht.' );
		$zeile( 'ende', 'Anmeldung bis', $ein( 'ende', 'datetime-local', $k['ende'] ), 'Leer: bis der Termin beginnt.' );
		echo '</table>';
	}
	echo '<h2>Plätze und Personen</h2><table class="form-table">';
	$zeile( 'plaetze', 'Plätze', $ein( 'plaetze', 'number', (string) $k['plaetze'], 'min="0" max="9999" class="small-text"' ) . ' ' . $haken( 'frei_zeigen', 'Freie Plätze auf der Seite zeigen', $k['frei_zeigen'] ), '0 heißt unbegrenzt.' );
	$zeile( 'wer', 'Wer nimmt teil?', $wahl( 'wer', array( 'selbst' => 'nur die Person, die sich anmeldet', 'weitere' => 'die anmeldende Person und weitere', 'andere' => 'andere, zum Beispiel die Kinder' ), $k['wer'] ) );
	$zeile( 'max_personen', 'Höchstens je Anmeldung', $ein( 'max_personen', 'number', (string) $k['max_personen'], 'min="1" max="30" class="small-text"' ) . ' Personen', 'Eine Anmeldung wird nie aufgeteilt: Ist noch mindestens ein Platz frei, gilt sie für alle darin. Dadurch kann der Termin leicht überbucht sein.' );
	$zeile( 'warteliste', 'Warteliste', $wahl( 'warteliste', array( 'aus' => 'keine', 'begrenzt' => 'begrenzt', 'unbegrenzt' => 'unbegrenzt' ), $k['warteliste'] ) . ' <label>höchstens ' . $ein( 'warteliste_max', 'number', (string) $k['warteliste_max'], 'min="1" max="9999" class="small-text"' ) . ' Personen (wenn begrenzt)</label>' );
	$zeile( 'nachruecken', 'Nachrücken', $wahl( 'nachruecken', array( 'auto' => 'von selbst, in der Reihenfolge der Anmeldung', 'hand' => 'das Team entscheidet' ), $k['nachruecken'] ), 'Es zählt nur, wer sich zuerst angemeldet hat.' );
	echo '</table><h2>Kosten</h2><table class="form-table">';
	$zeile( 'preis', 'Preis', $ein( 'preis', 'text', $k['preis'] ? $geld( $k['preis'] ) : '', 'inputmode="decimal" class="small-text" style="width:6rem"' ) . ' Euro', 'Leer: kostenlos. Bezahlt wird immer per Überweisung.' );
	$zeile( 'preis_weitere', 'Jede weitere Person', $ein( 'preis_weitere', 'text', $geld( $k['preis_weitere'] ), 'inputmode="decimal" class="small-text" style="width:6rem"' ) . ' Euro', 'Leer: wie die erste Person.' );
	$konto = function_exists( 'ekg_spenden_konto_text' ) ? ekg_spenden_konto_text() : '';
	$zeile( 'konto', 'Konto', '<textarea id="k-konto" name="k[konto]" rows="4" class="regular-text">' . esc_textarea( $k['konto'] ) . '</textarea>', $konto ? 'Leer: das Konto der Gemeinde, ' . str_replace( "\n", ', ', $konto ) : 'Inhaber, Bank und IBAN. Steht in der Bestätigungsmail.' );
	echo '</table><h2>Fragen im Formular</h2><p>Name und E-Mail-Adresse werden immer abgefragt. Bitte nur ergänzen, was Sie wirklich brauchen.</p><p>Fragen nach Allergien, Unverträglichkeiten, Medikamenten, Krankheiten oder Behinderungen bitte als <strong>Gesundheitsangabe</strong> ankreuzen. Sie sind dann immer freiwillig, und das Formular verlangt eine eigene Einwilligung, sobald jemand etwas einträgt.</p><div class="ekg-anm-felder" data-felder>';
	foreach ( ekg_anm_felder( $k ) as $i => $f ) {
		echo ekg_anm_feld_zeile( (string) $i, $f );   // phpcs:ignore
	}
	echo '</div><template data-feldvorlage>' . ekg_anm_feld_zeile( '__N__', array( 'key' => '', 'name' => '', 'art' => 'text', 'je' => 'person', 'pflicht' => false, 'gesundheit' => false, 'optionen' => array(), 'min' => null, 'max' => null ) ) . '</template><p><button type="button" class="button" data-neues-feld>Frage hinzufügen</button></p>';   // phpcs:ignore
	echo '<h2>Texte und Zuständigkeit</h2><table class="form-table">';
	$zeile( 'hinweis', 'Hinweis über dem Formular', '<textarea id="k-hinweis" name="k[hinweis]" rows="3" class="large-text">' . esc_textarea( $k['hinweis'] ) . '</textarea>' );
	$zeile( 'einwilligung', 'Hinweis zum Datenschutz', '<textarea id="k-einwilligung" name="k[einwilligung]" rows="3" class="large-text">' . esc_textarea( $k['einwilligung'] ) . '</textarea>', 'Muss beim Anmelden angekreuzt werden. Der Link zur Datenschutzseite steht automatisch dahinter.' );
	$zeile( 'einwilligung_gesundheit', 'Einwilligung für Gesundheitsangaben', '<textarea id="k-einwilligung_gesundheit" name="k[einwilligung_gesundheit]" rows="4" class="large-text">' . esc_textarea( $k['einwilligung_gesundheit'] ) . '</textarea>', 'Erscheint nur, wenn oben eine Frage als Gesundheitsangabe angekreuzt ist. Leer: der vorgegebene Text.' );
	$zeile( 'kontakt', 'Ansprechperson', $ein( 'kontakt', 'text', $k['kontakt'], 'class="regular-text" placeholder="Name, Telefon oder E-Mail"' ), 'Steht auf der Seite und in den Mails.' );
	$absender = array( '' => ekg_mail_optionen()['absender_name'] . ' (Standard)' );
	foreach ( ekg_anm_absender() as $id => $a ) {
		$absender[ $id ] = $a['name'] . ' <' . $a['mail'] . '>';
	}
	$zeile( 'absender', 'Absender der Mails', $wahl( 'absender', $absender, $k['absender'] ), 'Weitere Absender trägt die Administration unter „Anmeldungen > Absender“ ein.' );
	$zeile( 'antwort', 'Antworten an', $ein( 'antwort', 'email', $k['antwort'], 'class="regular-text"' ), 'Hier landen Antworten auf die Mails.' );
	$zeile( 'team_mail', 'Nachricht an das Team', $ein( 'team_mail', 'email', $k['team_mail'], 'class="regular-text"' ), 'Bekommt bei jeder An- und Abmeldung eine kurze Mail mit Link zur Liste, ohne Namen und Angaben.' );
	$zeile( 'erinnern_tage', 'Erinnerung', $ein( 'erinnern_tage', 'number', (string) $k['erinnern_tage'], 'min="0" max="30" class="small-text"' ) . ' Tage vor dem Termin', '0 heißt keine Erinnerung.' );
	$zeile( 'loeschen_wochen', 'Löschen', $ein( 'loeschen_wochen', 'number', (string) $k['loeschen_wochen'], 'min="0" max="52" class="small-text"' ) . ' Wochen nach dem Termin', 'Danach bleibt nur die Zahl der Teilnehmenden. Die Warteliste wird schon mit dem Ende des Termins gelöscht.' );
	echo '<tr><th scope="row">Zugriff auf die Liste</th><td><fieldset><legend class="screen-reader-text">Zugriff auf die Liste</legend><div class="ekg-anm-personen">';
	foreach ( get_users( array( 'capability' => 'edit_posts', 'orderby' => 'display_name' ) ) as $u ) {
		printf( '<label><input type="checkbox" name="k[personen][]" value="%d"%s> %s</label>', (int) $u->ID, checked( in_array( $u->ID, $k['personen'], true ), true, false ), esc_html( $u->display_name ) );
	}
	echo '</div></fieldset><p class="description">Nur diese Personen und die Administration sehen, wer angemeldet ist.</p></td></tr></table><h2>Mails</h2><p>Kopf und Fuß der Mails sind auf der ganzen Website gleich. Hier ändern Sie den Text dazwischen. Leeren Sie ein Feld, gilt wieder der vorgegebene Text.</p>';
	ekg_anm_platzhalter_hilfe();
	foreach ( ekg_anm_mailarten() as $art => [ $name ] ) {
		[ $betreff, $text ] = ekg_anm_mailtext( $k, $art );
		printf( '<details class="ekg-anm-mail"><summary>%1$s%2$s</summary><p><label for="m-%3$s-b">Betreff</label><input type="text" class="large-text" id="m-%3$s-b" name="k[mails][%3$s][betreff]" value="%4$s"></p><p><label for="m-%3$s-t">Text</label><textarea class="large-text" rows="14" id="m-%3$s-t" name="k[mails][%3$s][text]">%5$s</textarea></p></details>', esc_html( $name ), isset( $k['mails'][ $art ] ) ? ' (geändert)' : '', esc_attr( $art ), esc_attr( $betreff ), esc_textarea( $text ) );
	}
}

function ekg_anm_feld_zeile( string $i, array $f ): string {
	$n   = "k[felder][$i]";
	$art = '';
	foreach ( ekg_anm_feldarten() as $a => $name ) {
		$art .= '<option value="' . $a . '"' . selected( $f['art'], $a, false ) . '>' . esc_html( $name ) . '</option>';
	}
	return '<fieldset data-feld><legend class="screen-reader-text">Frage</legend><input type="hidden" name="' . $n . '[key]" value="' . esc_attr( $f['key'] ) . '">'
		. '<label>Frage<input type="text" name="' . $n . '[name]" value="' . esc_attr( $f['name'] ) . '" placeholder="z. B. Allergien"></label>'
		. '<label>Art<select name="' . $n . '[art]" data-art>' . $art . '</select></label>'
		. '<label>Gilt<select name="' . $n . '[je]"><option value="person"' . selected( $f['je'], 'person', false ) . '>je Person</option><option value="anmeldung"' . selected( $f['je'], 'anmeldung', false ) . '>einmal je Anmeldung</option></select></label>'
		. '<label data-nur="auswahl">Antworten, eine je Zeile<textarea name="' . $n . '[optionen]" rows="3">' . esc_textarea( implode( "\n", $f['optionen'] ) ) . '</textarea></label>'
		. '<label data-nur="zahl geburtsdatum"><span data-min>Mindestens</span><input type="number" name="' . $n . '[min]" value="' . esc_attr( (string) $f['min'] ) . '"></label><label data-nur="zahl geburtsdatum"><span data-max>Höchstens</span><input type="number" name="' . $n . '[max]" value="' . esc_attr( (string) $f['max'] ) . '"></label>'
		. '<label class="pflicht"><input type="checkbox" name="' . $n . '[pflicht]" value="1"' . checked( $f['pflicht'], true, false ) . ' data-pflicht> Pflicht</label>'
		. '<label class="pflicht"><input type="checkbox" name="' . $n . '[gesundheit]" value="1"' . checked( ! empty( $f['gesundheit'] ), true, false ) . ' data-gesundheit> Gesundheitsangabe</label>'
		. '<button type="button" class="button-link button-link-delete" data-feld-weg>Entfernen</button></fieldset>';
}

function ekg_anm_vorlage_speichern( string $name, array $k, string $id = '' ): void {
	$alle = ekg_anm_vorlagen();
	foreach ( $id ? array() : $alle as $schluessel => $v ) {
		$id = mb_strtolower( $v['name'] ) === mb_strtolower( $name ) ? (string) $schluessel : $id;
	}
	$alle[ $id ?: 'v' . strtolower( wp_generate_password( 8, false ) ) ] = array( 'name' => $name, 'konfig' => ekg_anm_frisch( $k ) );
	uasort( $alle, static fn( array $a, array $b ): int => strnatcasecmp( $a['name'], $b['name'] ) );
	update_option( EKG_ANM_VORLAGEN, $alle, false );
}

add_action( 'admin_post_ekg_anm_einrichten', static function (): void {
	$termin = (int) ( $_POST['termin'] ?? 0 );
	check_admin_referer( 'ekg_anm_einrichten_' . $termin );
	if ( ! ekg_anm_darf_einrichten( $termin ) ) {
		wp_die( 'Diese Anmeldung können Sie nicht einrichten.' );
	}
	$p      = wp_unslash( $_POST );
	$fehler = array();
	$k      = ekg_anm_konfig_lesen( (array) ( $p['k'] ?? array() ), ekg_anm_konfig( $termin ) ?? array(), ekg_anm_vorhanden( $termin ), $fehler );
	if ( ! $k['personen'] && ! current_user_can( 'manage_options' ) ) {
		$k['personen'] = array( get_current_user_id() );
	}
	update_post_meta( $termin, EKG_ANM_META, wp_slash( $k ) );
	ekg_anm_plaetze_neu_verteilen( $termin );
	do_action( 'ekg_anzeige_geaendert' );
	$name = trim( sanitize_text_field( (string) ( $p['vorlage_name'] ?? '' ) ) );
	if ( 'vorlage' === ( $p['weiter'] ?? '' ) ) {
		$name ? ekg_anm_vorlage_speichern( $name, $k ) : $fehler[] = 'Die Vorlage wurde nicht gespeichert, es fehlt ihr Name.';
	}
	if ( $fehler ) {
		set_transient( 'ekg_anm_fehler_' . get_current_user_id(), array_unique( $fehler ), 5 * MINUTE_IN_SECONDS );
	}
	ekg_zurueck( 'ekg-anmeldungen', $fehler ? 'anm_eingabe_fehler' : ( 'vorlage' === ( $p['weiter'] ?? '' ) ? 'anm_vorlage' : 'gespeichert' ), '&termin=' . $termin . '&ansicht=einrichten' );
} );

/* ---------- Vorlagen ---------- */

function ekg_anm_vorlagen_seite(): void {
	$alle = ekg_anm_vorlagen();
	$id   = sanitize_key( $_GET['vorlage'] ?? '' );
	echo '<div class="wrap ekg-anm"><h1>Vorlagen für Anmeldungen</h1>';
	ekg_admin_hinweis();
	if ( isset( $alle[ $id ] ) || isset( $_GET['neu'] ) ) {
		$k = ekg_anm_frisch( $alle[ $id ]['konfig'] ?? array() );
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="ekg-anm-form"><input type="hidden" name="action" value="ekg_anm_vorlage"><input type="hidden" name="vorlage" value="' . esc_attr( isset( $alle[ $id ] ) ? $id : '' ) . '">';
		wp_nonce_field( 'ekg_anm_vorlage' );
		echo '<p><label for="v-name"><strong>Name der Vorlage</strong></label><br><input type="text" class="regular-text" id="v-name" name="name" required value="' . esc_attr( $alle[ $id ]['name'] ?? '' ) . '"></p><p>Änderungen gelten für neue Anmeldungen. Bereits eingerichtete Termine behalten ihre Einstellungen.</p>';
		ekg_anm_konfig_felder( $k );
		echo '<p class="submit"><button class="button button-primary">Vorlage speichern</button></p></form></div>';
		return;
	}
	echo '<p>Eine Vorlage enthält alles außer dem Zeitraum. Beim Einrichten einer Anmeldung lässt sie sich einsetzen und für den Termin anpassen.</p><p><a class="button button-primary" href="' . esc_url( admin_url( 'admin.php?page=ekg-anmeldung-vorlagen&neu=1' ) ) . '">Neue Vorlage</a></p>';
	if ( $alle ) {
		echo '<table class="widefat striped" style="max-width:44rem"><tbody>';
		foreach ( $alle as $id => $v ) {
			echo '<tr><td><strong><a href="' . esc_url( admin_url( 'admin.php?page=ekg-anmeldung-vorlagen&vorlage=' . $id ) ) . '">' . esc_html( $v['name'] ) . '</a></strong></td><td><form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="ekg_anm_vorlage_weg"><input type="hidden" name="vorlage" value="' . esc_attr( $id ) . '">';
			wp_nonce_field( 'ekg_anm_vorlage' );
			echo '<button class="button-link button-link-delete" data-frage="Diese Vorlage löschen? Eingerichtete Termine behalten ihre Einstellungen.">Löschen<span class="screen-reader-text"> ' . esc_html( $v['name'] ) . '</span></button></form></td></tr>';
		}
		echo '</tbody></table>';
	}
	echo '</div>';
}

function ekg_anm_vorlage_pruefen(): array {
	check_admin_referer( 'ekg_anm_vorlage' );
	if ( ! current_user_can( 'edit_posts' ) ) {
		wp_die( 'Keine Berechtigung.' );
	}
	return wp_unslash( $_POST );
}

add_action( 'admin_post_ekg_anm_vorlage', static function (): void {
	$p      = ekg_anm_vorlage_pruefen();
	$id     = sanitize_key( $p['vorlage'] ?? '' );
	$name   = trim( sanitize_text_field( (string) ( $p['name'] ?? '' ) ) ) ?: 'Ohne Namen';
	$fehler = array();
	$id     = isset( ekg_anm_vorlagen()[ $id ] ) ? $id : '';
	ekg_anm_vorlage_speichern( $name, ekg_anm_konfig_lesen( (array) ( $p['k'] ?? array() ), ekg_anm_vorlagen()[ $id ]['konfig'] ?? array(), false, $fehler ), $id );
	ekg_zurueck( 'ekg-anmeldung-vorlagen', 'anm_vorlage' );
} );

add_action( 'admin_post_ekg_anm_vorlage_weg', static function (): void {
	$p    = ekg_anm_vorlage_pruefen();
	$alle = ekg_anm_vorlagen();
	unset( $alle[ sanitize_key( $p['vorlage'] ?? '' ) ] );
	update_option( EKG_ANM_VORLAGEN, $alle, false );
	ekg_zurueck( 'ekg-anmeldung-vorlagen', 'anm_vorlage_weg' );
} );

/* ---------- Absender ---------- */

function ekg_anm_absender_seite(): void {
	echo '<div class="wrap"><h1>Absender für Anmeldungen</h1>';
	ekg_admin_hinweis();
	echo '<p>Diese Absender stehen beim Einrichten zur Auswahl. Der Mailserver verschickt nur Adressen, die dort eingerichtet sind, meist also Postfächer der eigenen Domain. Ohne Auswahl gilt der Absender aus „Gemeinde > Formulare &amp; Mail“.</p><form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="ekg_anm_absender">';
	wp_nonce_field( 'ekg_anm_absender' );
	echo '<table class="widefat" style="max-width:50rem"><thead><tr><th>Name</th><th>E-Mail-Adresse</th></tr></thead><tbody>';
	$zeilen = ekg_anm_absender() + array( 'neu1' => array( 'name' => '', 'mail' => '' ), 'neu2' => array( 'name' => '', 'mail' => '' ) );
	foreach ( $zeilen as $id => $a ) {
		printf( '<tr><td><input type="text" class="regular-text" name="a[%1$s][name]" value="%2$s" aria-label="Name"></td><td><input type="email" class="regular-text" name="a[%1$s][mail]" value="%3$s" aria-label="E-Mail-Adresse"></td></tr>', esc_attr( $id ), esc_attr( $a['name'] ), esc_attr( $a['mail'] ) );
	}
	echo '</tbody></table><p class="description">Zum Entfernen beide Felder leeren.</p><p class="submit"><button class="button button-primary">Speichern</button></p></form></div>';
}

add_action( 'admin_post_ekg_anm_absender', static function (): void {
	check_admin_referer( 'ekg_anm_absender' );
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( 'Keine Berechtigung.' );
	}
	$neu    = array();
	$fehler = false;
	foreach ( (array) ( wp_unslash( $_POST )['a'] ?? array() ) as $id => $a ) {
		$name = trim( sanitize_text_field( (string) ( $a['name'] ?? '' ) ) );
		$mail = trim( sanitize_text_field( (string) ( $a['mail'] ?? '' ) ) );
		if ( ! is_email( $mail ) ) {
			$fehler = $fehler || $name || $mail;
			continue;
		}
		$neu[ str_starts_with( (string) $id, 'neu' ) ? 'a' . strtolower( wp_generate_password( 6, false ) ) : sanitize_key( $id ) ] = array( 'name' => $name ?: get_bloginfo( 'name' ), 'mail' => $mail );
	}
	update_option( EKG_ANM_ABSENDER, $neu, false );
	ekg_zurueck( 'ekg-anmeldung-absender', $fehler ? 'anm_absender_fehler' : 'gespeichert' );
} );
