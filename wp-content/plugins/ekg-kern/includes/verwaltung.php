<?php
/** Verwaltungsseiten unter „Gemeinde“ und Hilfen im Editor. */
defined( 'ABSPATH' ) || exit;

add_action( 'admin_menu', static function (): void {
	add_menu_page( 'Gemeinde', 'Gemeinde', 'ekg_gemeinde', 'ekg', 'ekg_seite_zeiten', 'dashicons-admin-home', 3 );
	add_submenu_page( 'ekg', 'Öffnungszeiten & Kontakt', 'Öffnungszeiten & Kontakt', 'ekg_zeiten_pflegen', 'ekg', 'ekg_seite_zeiten' );
	add_submenu_page( 'ekg', 'Formulare & Mail', 'Formulare & Mail', 'manage_options', 'ekg-mail', 'ekg_seite_mail' );
	add_submenu_page( 'ekg', 'Einrichtung', 'Einrichtung', 'manage_options', 'ekg-einrichtung', 'ekg_seite_einrichtung' );
}, 9 );

function ekg_admin_hinweis(): void {
	$texte = array( 'gespeichert' => 'Gespeichert.', 'test_ok' => 'Testmail verschickt. Bitte Posteingang prüfen.', 'test_fehler' => 'Die Testmail konnte nicht gesendet werden. Bitte die Zugangsdaten prüfen.', 'struktur' => 'Grundstruktur angelegt.' );
	$texte = (array) apply_filters( 'ekg_hinweistexte', $texte );
	$k     = sanitize_key( $_GET['ekg_hinweis'] ?? '' );
	if ( isset( $texte[ $k ] ) ) {
		printf( '<div class="notice notice-%s"><p>%s</p></div>', str_ends_with( $k, 'fehler' ) ? 'error' : 'success', esc_html( $texte[ $k ] ) );
	}
}

function ekg_zurueck( string $seite, string $hinweis = 'gespeichert', string $extra = '' ): void {
	wp_safe_redirect( admin_url( 'admin.php?page=' . $seite . '&ekg_hinweis=' . $hinweis . $extra ) );
	exit;
}

/* ---------- Öffnungszeiten & Kontakt ---------- */

/** Eine Zeitspanne eines Wochentags: Beginn, Ende und freie Bezeichnung. */
function ekg_spanne_zeile( string $tag, string $nr, string $name, array $s = array() ): string {
	return sprintf(
		'<div style="margin-bottom:6px"><input type="time" name="zeiten[%1$s][%2$s][0]" value="%4$s" aria-label="%3$s, von"> bis <input type="time" name="zeiten[%1$s][%2$s][1]" value="%5$s" aria-label="%3$s, bis"> <input type="text" name="zeiten[%1$s][%2$s][2]" value="%6$s" placeholder="Bezeichnung (freiwillig)" aria-label="%3$s, Bezeichnung"></div>',
		esc_attr( $tag ), esc_attr( $nr ), esc_attr( $name ), esc_attr( $s[0] ?? '' ), esc_attr( $s[1] ?? '' ), esc_attr( $s[2] ?? '' )
	);
}

/** Eine Zeile der Tabelle „Ausnahmen“. */
function ekg_ausnahme_zeile( string $nr, array $a = array() ): string {
	$a += array( 'von' => '', 'bis' => '', 'art' => 'geschlossen', 'zeiten' => '', 'text' => '', 'ab' => '' );
	return sprintf(
		'<tr><td><input type="date" name="aus[%1$s][von]" value="%2$s" aria-label="von"></td><td><input type="date" name="aus[%1$s][bis]" value="%3$s" aria-label="bis"></td><td><select name="aus[%1$s][art]" aria-label="Art"><option value="geschlossen">geschlossen</option><option value="anders" %4$s>geänderte Zeiten</option></select></td><td><input type="text" style="width:100%%;min-width:8rem" name="aus[%1$s][zeiten]" value="%5$s" placeholder="9 bis 11 Uhr" aria-label="Zeiten"></td><td><input type="text" style="width:100%%;min-width:9rem" name="aus[%1$s][text]" value="%6$s" placeholder="z. B. Sommerferien" aria-label="Hinweis"></td><td><input type="date" name="aus[%1$s][ab]" value="%7$s" aria-label="Ankündigen ab"></td></tr>',
		esc_attr( $nr ), esc_attr( $a['von'] ), esc_attr( $a['bis'] ), selected( $a['art'], 'anders', false ), esc_attr( $a['zeiten'] ), esc_attr( $a['text'] ), esc_attr( $a['ab'] )
	);
}

/** Abschnitt „Kachel in der Übersicht“: Linktext und Zielseite der Kachel eines weiteren Bereichs. */
function ekg_kachel_felder( array $daten ): string {
	$wahl    = (int) get_term_meta( $daten['id'], 'ekg_kachel_seite', true );
	$start   = get_page_by_path( trim( $daten['startseite'], '/' ) );
	$gruppen = array( $daten['name'] => '', 'Weitere Seiten' => '' );
	$dabei   = false;
	foreach ( get_pages( array( 'sort_column' => 'menu_order,post_title' ) ) as $s ) {
		$ahnen   = get_post_ancestors( $s );
		$eigene  = $start && ( $s->ID === $start->ID || in_array( $start->ID, $ahnen, true ) );
		$dabei   = $dabei || $s->ID === $wahl;
		$gruppen[ $eigene ? $daten['name'] : 'Weitere Seiten' ] .= sprintf( '<option value="%d" %s>%s</option>', $s->ID, selected( $wahl, $s->ID, false ), esc_html( str_repeat( '– ', count( $ahnen ) ) . wp_strip_all_tags( get_the_title( $s ) ) ) );
	}
	$html = '<h2>Kachel in der Übersicht</h2><p>So erscheint „' . esc_html( $daten['name'] ) . '“ auf der Seite mit allen Kitas. Der Name führt immer zur Startseite.</p><table class="form-table">';
	if ( $start && current_user_can( 'edit_post', $start->ID ) ) {
		$html .= '<tr><th>Satz unter dem Namen</th><td><a href="' . esc_url( (string) get_edit_post_link( $start->ID ) ) . '">Startseite bearbeiten</a><p class="description">Der Satz steht dort rechts unter „Auszug“.</p></td></tr>';
	}
	$html .= sprintf( '<tr><th><label for="ekg-kachel-text">Text des Links</label></th><td><input type="text" class="regular-text" id="ekg-kachel-text" name="kachel[text]" value="%s" placeholder="Anmeldung &amp; Kontakt"><p class="description">Leer: „Anmeldung &amp; Kontakt“ oder, wenn Sie unten eine Seite wählen, deren Titel.</p></td></tr>', esc_attr( (string) get_term_meta( $daten['id'], 'ekg_kachel_text', true ) ) );
	$html .= '<tr><th><label for="ekg-kachel-seite">Link führt zu</label></th><td><select id="ekg-kachel-seite" name="kachel[seite]" style="max-width:100%"><option value="0">Kontaktseite dieser Einrichtung (Standard)</option>';
	if ( $wahl && ! $dabei ) {
		$html .= '<option value="' . $wahl . '" selected>' . esc_html( ( get_post( $wahl ) ? wp_strip_all_tags( get_the_title( $wahl ) ) : 'Gelöschte Seite' ) . ' (nicht öffentlich)' ) . '</option>';
	}
	foreach ( array_filter( $gruppen ) as $name => $optionen ) {
		$html .= '<optgroup label="' . esc_attr( $name ) . '">' . $optionen . '</optgroup>';
	}
	return $html . '</select>' . ( $wahl && ! $dabei ? '<p class="description">Die gewählte Seite ist nicht öffentlich. Bis dahin steht auf der Kachel „Anmeldung &amp; Kontakt“.</p>' : '' ) . '</td></tr></table>';
}

/** Zeile „Logo“ in den Kontaktdaten eines weiteren Bereichs. */
function ekg_bereich_logo_feld( string $bereich ): string {
	wp_enqueue_media();
	$id  = ekg_bereich_logo_id( $bereich );
	$url = $id ? (string) wp_get_attachment_image_url( $id, 'medium_large' ) : '';
	return '<tr><th>Logo</th><td><input type="hidden" id="ekg-logo" name="logo" value="' . $id . '"><img id="ekg-logo-bild" src="' . esc_url( $url ) . '" alt="" style="max-width:350px;max-height:120px;background:#fff;padding:8px"' . ( $url ? '' : ' hidden' ) . '><p><button type="button" class="button" id="ekg-logo-waehlen">Logo auswählen</button> <button type="button" class="button" id="ekg-logo-weg">Ohne Logo</button></p><p class="description">Steht oben auf allen Seiten dieser Einrichtung und auf ihrer Kachel, auch auf der Startseite. Am besten ein Bild mit weißem oder durchsichtigem Hintergrund, mindestens 240 Pixel hoch.</p></td></tr>'
		. wp_get_inline_script_tag( "( function () {
	const feld = document.getElementById( 'ekg-logo' ), bild = document.getElementById( 'ekg-logo-bild' );
	const setzen = ( id, url ) => { feld.value = id; bild.src = url; bild.hidden = ! url; };
	document.getElementById( 'ekg-logo-weg' ).addEventListener( 'click', () => setzen( 0, '' ) );
	document.getElementById( 'ekg-logo-waehlen' ).addEventListener( 'click', () => {
		const wahl = wp.media( { title: 'Logo auswählen', library: { type: 'image' }, multiple: false } );
		wahl.on( 'select', () => { const b = wahl.state().get( 'selection' ).first().toJSON(); setzen( b.id, b.url ); } );
		wahl.open();
	} );
}() );" );
}

function ekg_seite_zeiten(): void {
	$erlaubt = ekg_bereiche_der_person( get_current_user_id() );
	$bereich = sanitize_title( $_GET['bereich'] ?? '' );
	$bereich = in_array( $bereich, $erlaubt, true ) ? $bereich : ( in_array( EKG_HAUPTBEREICH, $erlaubt, true ) ? EKG_HAUPTBEREICH : $erlaubt[0] );
	$daten   = ekg_bereich_daten( $bereich );
	$zeiten  = ekg_zeiten( $bereich );
	$aus     = ekg_ausnahmen( $bereich );
	echo '<div class="wrap"><h1>Öffnungszeiten &amp; Kontakt</h1>';
	ekg_admin_hinweis();
	echo '<nav class="nav-tab-wrapper">';
	foreach ( $erlaubt as $slug ) {
		printf( '<a class="nav-tab %s" href="%s">%s</a>', $slug === $bereich ? 'nav-tab-active' : '', esc_url( admin_url( 'admin.php?page=ekg&bereich=' . $slug ) ), esc_html( ekg_bereich_daten( $slug )['name'] ) );
	}
	echo '</nav><form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="ekg_zeiten"><input type="hidden" name="bereich" value="' . esc_attr( $bereich ) . '">';
	wp_nonce_field( 'ekg_zeiten_' . $bereich );

	echo '<h2>Reguläre Zeiten</h2><p>Leer lassen, wenn an dem Tag geschlossen ist. Eine Bezeichnung ist nur nötig, wenn an einem Tag verschiedene Zeiten gelten, zum Beispiel „mit Mittagessen“ und „ohne Mittagessen“. Zum Löschen die Uhrzeiten leeren.</p>';
	printf( '<p><label for="ekg-zeiten-text">Satz über den Zeiten (freiwillig)</label><br><input type="text" class="large-text" style="max-width:760px" id="ekg-zeiten-text" name="zeiten_text" value="%s" placeholder="z. B. Der Kindergarten ist folgendermaßen geöffnet:"></p>', esc_attr( (string) get_term_meta( $daten['id'], 'ekg_zeiten_text', true ) ) );
	echo '<table class="widefat striped" id="ekg-zeiten" style="max-width:760px"><thead><tr><th>Tag</th><th>Zeiten</th></tr></thead><tbody>';
	foreach ( ekg_wochentage() as $tag => $name ) {
		printf( '<tr data-tag="%d" data-name="%s"><td><strong>%s</strong></td><td><div class="spannen">', $tag, esc_attr( $name ), esc_html( $name ) );
		foreach ( array_merge( $zeiten[ $tag ] ?? array(), array( array() ) ) as $i => $s ) {
			echo ekg_spanne_zeile( (string) $tag, (string) $i, $name, $s );
		}
		echo '</div><button type="button" class="button button-small" data-tun="mehr" hidden>Weitere Zeit</button> ' . ( $tag > 1 ? '<button type="button" class="button button-small" data-tun="wie" hidden>Wie ' . esc_html( ekg_wochentage()[ $tag - 1 ] ) . '</button>' : '' ) . '</td></tr>';
	}
	echo '</tbody></table><template id="ekg-spanne-vorlage">' . ekg_spanne_zeile( 'TAG', 'NR', 'NAME' ) . '</template>';
	wp_print_inline_script_tag( "( function () {
	const tabelle = document.getElementById( 'ekg-zeiten' ), vorlage = document.getElementById( 'ekg-spanne-vorlage' ).innerHTML;
	let nr = 100;
	const neu = ( zeile ) => {
		const kasten = zeile.querySelector( '.spannen' );
		kasten.insertAdjacentHTML( 'beforeend', vorlage.replaceAll( 'TAG', zeile.dataset.tag ).replaceAll( 'NR', nr++ ).replaceAll( 'NAME', zeile.dataset.name ) );
		return kasten.lastElementChild;
	};
	tabelle.querySelectorAll( '[data-tun]' ).forEach( ( k ) => { k.hidden = false; } );
	tabelle.addEventListener( 'click', ( e ) => {
		const knopf = e.target.closest( '[data-tun]' );
		if ( ! knopf ) { return; }
		const zeile = knopf.closest( 'tr' );
		if ( 'mehr' === knopf.dataset.tun ) { neu( zeile ).querySelector( 'input' ).focus(); return; }
		zeile.querySelector( '.spannen' ).replaceChildren();
		zeile.previousElementSibling.querySelectorAll( '.spannen > div' ).forEach( ( alt ) => {
			const felder = neu( zeile ).querySelectorAll( 'input' );
			alt.querySelectorAll( 'input' ).forEach( ( f, i ) => { felder[ i ].value = f.value; } );
		} );
	} );
}() );" );
	echo '<h2>Ausnahmen</h2><p>Schließtage und geänderte Zeiten lassen sich lange im Voraus eintragen. Sie erscheinen ab dem Tag „Ankündigen ab“ (ohne Angabe zwei Wochen vorher) bei den Öffnungszeiten und verschwinden dort nach dem letzten Tag von selbst. In der Jahresübersicht der Schließzeiten stehen sie sofort. Zum Löschen „von“ leeren.</p>';
	echo '<table class="widefat striped" id="ekg-ausnahmen"><thead><tr><th>von</th><th>bis</th><th>Art</th><th>Zeiten (bei geänderten Zeiten)</th><th>Hinweis</th><th>Ankündigen ab</th></tr></thead><tbody>';
	foreach ( array_merge( $aus, array( array() ) ) as $i => $a ) {
		echo ekg_ausnahme_zeile( (string) $i, $a );
	}
	echo '</tbody></table><template id="ekg-ausnahme-vorlage">' . ekg_ausnahme_zeile( 'NR' ) . '</template>';
	echo '<p><button type="button" class="button" id="ekg-ausnahme-neu" hidden>Weitere Zeile</button> <span class="description">Sie können beliebig viele Ausnahmen eintragen. Nach dem Speichern steht unten immer eine leere Zeile bereit.</span></p>';
	wp_print_inline_script_tag( "( function () {
	const koerper = document.querySelector( '#ekg-ausnahmen tbody' );
	const vorlage = document.getElementById( 'ekg-ausnahme-vorlage' );
	const knopf = document.getElementById( 'ekg-ausnahme-neu' );
	let nr = koerper.rows.length;
	knopf.hidden = false;
	knopf.addEventListener( 'click', () => {
		koerper.insertAdjacentHTML( 'beforeend', vorlage.innerHTML.replaceAll( '[NR]', '[' + nr++ + ']' ) );
		koerper.lastElementChild.querySelector( 'input' ).focus();
	} );
}() );" );
	echo '<h2>Kontaktdaten</h2><table class="form-table">';
	foreach ( ekg_bereich_felder() as $feld => $name ) {
		if ( 'kartenpunkt' === $feld && EKG_HAUPTBEREICH === $bereich ) {
			continue;   // steht bei der Kirchengemeinde neben der Adresse für die Anfahrt unter Gemeinde > Einrichtung
		}
		$hilfe = 'kartenpunkt' === $feld ? '<p class="description">' . esc_html( ekg_kartenpunkt_hilfe( $daten[ $feld ] ) ) . '</p>' : '';
		printf( '<tr><th><label for="ekg-%1$s">%2$s</label></th><td><input type="text" class="regular-text" id="ekg-%1$s" name="kontakt[%1$s]" value="%3$s">%4$s</td></tr>', esc_attr( $feld ), esc_html( $name ), esc_attr( $daten[ $feld ] ), $hilfe );
	}
	if ( EKG_HAUPTBEREICH !== $bereich ) {
		$wahl = (string) get_term_meta( $daten['id'], 'ekg_farben', true );
		echo '<tr><th><label for="ekg-farben">Farben</label></th><td><select id="ekg-farben" name="farben"><option value="">automatisch</option>';
		foreach ( ekg_farbreihen() as $slug => $name ) {
			printf( '<option value="%s" %s>%s</option>', esc_attr( $slug ), selected( $wahl, $slug, false ), esc_html( $name ) );
		}
		echo '</select></td></tr>' . ekg_bereich_logo_feld( $bereich );
	}
	echo '</table>';
	if ( EKG_HAUPTBEREICH !== $bereich ) {
		echo ekg_kachel_felder( $daten );
	}
	if ( EKG_HAUPTBEREICH === $bereich ) {
		echo '<h2>Soziale Medien</h2><p>Die Links stehen im Fuß der Website. Ein leeres Feld blendet den Kanal aus.</p><table class="form-table">';
		foreach ( ekg_kanaele() as $slug => $k ) {
			printf( '<tr><th><label for="k-%1$s">%2$s</label></th><td><input type="url" class="regular-text" id="k-%1$s" name="kanaele[%1$s]" value="%3$s"></td></tr>', esc_attr( $slug ), esc_html( $k['name'] ), esc_attr( $k['url'] ) );
		}
		echo '</table>';
	}
	submit_button( 'Speichern' );
	echo '</form></div>';
}

add_action( 'admin_post_ekg_zeiten', static function (): void {
	$p       = wp_unslash( $_POST );
	$bereich = sanitize_title( $p['bereich'] ?? '' );
	check_admin_referer( 'ekg_zeiten_' . $bereich );
	if ( ! current_user_can( 'ekg_zeiten_pflegen' ) || ! in_array( $bereich, ekg_bereiche_der_person( get_current_user_id() ), true ) ) {
		wp_die( 'Für diesen Bereich haben Sie keine Berechtigung.' );
	}
	$id = ekg_bereich_daten( $bereich )['id'];
	update_term_meta( $id, 'ekg_zeiten', ekg_zeiten_pruefen( $p['zeiten'] ?? array() ) );
	update_term_meta( $id, 'ekg_zeiten_text', sanitize_text_field( $p['zeiten_text'] ?? '' ) );
	update_term_meta( $id, 'ekg_ausnahmen', ekg_ausnahmen_pruefen( $p['aus'] ?? array() ) );
	foreach ( array_keys( ekg_bereich_felder() ) as $feld ) {
		if ( 'kartenpunkt' === $feld && ! isset( $p['kontakt'][ $feld ] ) ) {
			continue;
		}
		$wert = $p['kontakt'][ $feld ] ?? '';
		update_term_meta( $id, 'ekg_' . $feld, 'mail' === $feld ? sanitize_email( $wert ) : sanitize_text_field( $wert ) );
	}
	if ( EKG_HAUPTBEREICH !== $bereich && isset( $p['farben'] ) ) {
		update_term_meta( $id, 'ekg_farben', isset( ekg_farbreihen()[ $p['farben'] ] ) ? $p['farben'] : '' );
	}
	if ( EKG_HAUPTBEREICH !== $bereich && isset( $p['logo'] ) ) {
		$logo = absint( $p['logo'] );
		update_term_meta( $id, 'ekg_logo', $logo && wp_attachment_is_image( $logo ) ? $logo : 0 );
	}
	if ( EKG_HAUPTBEREICH !== $bereich && isset( $p['kachel'] ) ) {
		$seite = absint( $p['kachel']['seite'] ?? 0 );
		update_term_meta( $id, 'ekg_kachel_text', sanitize_text_field( $p['kachel']['text'] ?? '' ) );
		// Eine früher gewählte, zurzeit nicht öffentliche Seite bleibt beim Speichern erhalten.
		if ( ! $seite || ( 'page' === get_post_type( $seite ) && 'publish' === get_post_status( $seite ) ) ) {
			update_term_meta( $id, 'ekg_kachel_seite', $seite );
		}
	}
	if ( EKG_HAUPTBEREICH === $bereich && isset( $p['kanaele'] ) ) {
		update_option( 'ekg_kanaele', array_map( static fn( $slug ) => esc_url_raw( trim( (string) ( $p['kanaele'][ $slug ] ?? '' ) ), array( 'https', 'http' ) ), array_combine( array_keys( ekg_kanaele() ), array_keys( ekg_kanaele() ) ) ) );
	}
	do_action( 'ekg_anzeige_geaendert' );
	ekg_zurueck( 'ekg', 'gespeichert', '&bereich=' . $bereich );
} );

/* ---------- Formulare & Mail ---------- */

function ekg_seite_mail(): void {
	$o = ekg_mail_optionen();
	echo '<div class="wrap"><h1>Formulare &amp; Mail</h1>';
	ekg_admin_hinweis();
	echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="ekg_mail">';
	wp_nonce_field( 'ekg_mail' );
	echo '<h2>Empfänger der Kontaktformulare</h2><table class="widefat striped" style="max-width:1200px"><thead><tr><th>Formular</th><th>Name im Formular</th><th>E-Mail-Adresse</th><th>Hinweis, wer die Nachricht bekommt</th></tr></thead><tbody>';
	$namen = array( 'gemeindebuero' => 'Gemeindebüro', 'pfarrer' => 'Pfarramt', 'homepage' => 'Rückmeldung zur Website' );
	foreach ( ekg_kontakt_empfaenger() as $slug => $e ) {
		$titel   = $namen[ $slug ] ?? ekg_bereich_daten( $slug )['name'];
		$hinweis = EKG_HAUPTBEREICH === $e['bereich'] ? sprintf( '<textarea rows="3" style="width:100%%;min-width:14rem" name="kontakt[%s][hinweis]" placeholder="%s" aria-label="%s, Hinweis">%s</textarea>', esc_attr( $slug ), esc_attr( ekg_kontakt_erlaeuterung( $slug ) ), esc_attr( $titel ), esc_textarea( $e['hinweis'] ) ) : '';
		$zusatz  = $e['kopie_an'] ? 'Kopie an: ' . ( $namen[ $e['kopie_an'] ] ?? $e['kopie_an'] ) : '';
		if ( 'homepage' === $slug ) {
			$zusatz = 'Ohne Adresse geht die Nachricht an alle Administratoren.' . ( is_email( $e['mail'] ) ? '' : ' Zurzeit: ' . ( implode( ', ', ekg_kontakt_adressen( $slug ) ) ?: 'niemand' ) );
		}
		printf(
			'<tr><td><strong>%2$s</strong>%3$s</td><td><input type="text" style="width:100%%;min-width:12rem" name="kontakt[%1$s][name]" value="%4$s" aria-label="%5$s, Name"></td><td><input type="email" style="width:100%%;min-width:12rem" name="kontakt[%1$s][mail]" value="%6$s" aria-label="%5$s, E-Mail"></td><td>%7$s</td></tr>',
			esc_attr( $slug ), esc_html( $titel ), $zusatz ? '<br><small>' . esc_html( $zusatz ) . '</small>' : '', esc_attr( $e['name'] ), esc_attr( $titel ), esc_attr( $e['mail'] ), $hinweis
		);
	}
	echo '</tbody></table><h2>Versand</h2><p>Bitte ein echtes Postfach der Gemeinde eintragen, sonst landen Mails leicht im Spam. Bei IONOS: Server <code>smtp.ionos.de</code>, Port 587. Das Passwort wird verschlüsselt gespeichert und hier nie angezeigt.</p><table class="form-table">';
	foreach ( array( 'absender_name' => 'Absendername', 'absender_mail' => 'Absenderadresse', 'smtp_host' => 'Mailserver', 'smtp_port' => 'Port', 'smtp_nutzer' => 'Benutzername' ) as $feld => $name ) {
		printf( '<tr><th><label for="%1$s">%2$s</label></th><td><input type="text" class="regular-text" style="width:100%%;max-width:34rem" id="%1$s" name="mail[%1$s]" value="%3$s"></td></tr>', esc_attr( $feld ), esc_html( $name ), esc_attr( (string) $o[ $feld ] ) );
	}
	printf( '<tr><th><label for="smtp_passwort">Passwort</label></th><td><input type="password" class="regular-text" id="smtp_passwort" name="mail[smtp_passwort]" autocomplete="new-password" placeholder="%s"></td></tr></table>', $o['smtp_passwort'] ? 'gespeichert, leer lassen zum Beibehalten' : '' );
	submit_button( 'Speichern', 'primary', 'speichern', false );
	echo ' ';
	submit_button( 'Speichern und Testmail an mich senden', 'secondary', 'testen', false );
	echo '</form></div>';
}

add_action( 'admin_post_ekg_mail', static function (): void {
	check_admin_referer( 'ekg_mail' );
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( 'Keine Berechtigung.' );
	}
	$p       = wp_unslash( $_POST );
	$kontakt = array();
	foreach ( array_keys( ekg_kontakt_empfaenger() ) as $slug ) {
		$kontakt[ $slug ] = array( 'name' => sanitize_text_field( $p['kontakt'][ $slug ]['name'] ?? '' ), 'mail' => sanitize_email( $p['kontakt'][ $slug ]['mail'] ?? '' ), 'hinweis' => sanitize_text_field( $p['kontakt'][ $slug ]['hinweis'] ?? '' ) );
	}
	update_option( 'ekg_kontakt', $kontakt, false );
	$alt = ekg_mail_optionen();
	$m   = (array) ( $p['mail'] ?? array() );
	update_option( 'ekg_mail', array(
		'absender_name' => sanitize_text_field( $m['absender_name'] ?? '' ),
		'absender_mail' => sanitize_email( $m['absender_mail'] ?? '' ),
		'smtp_host'     => sanitize_text_field( $m['smtp_host'] ?? '' ),
		'smtp_port'     => absint( $m['smtp_port'] ?? 587 ) ?: 587,
		'smtp_nutzer'   => sanitize_text_field( $m['smtp_nutzer'] ?? '' ),
		'smtp_passwort' => empty( $m['smtp_passwort'] ) ? $alt['smtp_passwort'] : EKG_Krypt::verschluesseln( $m['smtp_passwort'] ),
	), false );
	if ( isset( $p['testen'] ) ) {
		$ok = wp_mail( wp_get_current_user()->user_email, 'Testmail der Website', "Diese Mail zeigt den Rahmen, den alle Mails der Website haben.\n\nWenn sie angekommen ist, funktioniert der Versand." );
		ekg_zurueck( 'ekg-mail', $ok ? 'test_ok' : 'test_fehler' );
	}
	ekg_zurueck( 'ekg-mail' );
} );

/* ---------- Einrichtung ---------- */

function ekg_seite_einrichtung(): void {
	echo '<div class="wrap"><h1>Einrichtung</h1>';
	ekg_admin_hinweis();
	ekg_profil_formular();
	do_action( 'ekg_einrichtung' );   // Abschnitte anderer Plugins, zum Beispiel ein Link zu ihren Einstellungen
	echo '<h2>Seitenstruktur</h2><p>Legt die Seiten der Grundstruktur und für jeden Bereich ein Menü an. Vorhandene Seiten bleiben unverändert, der Knopf lässt sich gefahrlos mehrmals drücken.</p><form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="ekg_struktur">';
	wp_nonce_field( 'ekg_struktur' );
	submit_button( 'Seitenstruktur anlegen', 'secondary' );
	echo '</form><h2>Aktualisierungen</h2>' . ekg_update_hinweis() . '<h2>Zeitgesteuerte Aufgaben</h2>';
	$zuletzt = (int) get_option( 'ekg_herzschlag', 0 );
	echo '<p>Zuletzt gelaufen: <strong>' . ( $zuletzt ? esc_html( wp_date( 'j. F Y, H:i', $zuletzt ) ) . ' Uhr' : 'noch nie' ) . '</strong></p>';
	echo '<p>Cronjobs beim Webhoster sollen regelmäßig diese Adresse aufrufen: <code>' . esc_html( site_url( '/wp-cron.php' ) ) . '</code></p><p>Am besten stündlich. Geht das nicht, reichen vier tägliche Cronjobs: nachts, morgens, nachmittags und abends. Zusätzlich lösen Besuche auf der Website fällige Aufgaben aus.</p></div>';
}

add_action( 'admin_post_ekg_struktur', static function (): void {
	check_admin_referer( 'ekg_struktur' );
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( 'Keine Berechtigung.' );
	}
	ekg_struktur_anlegen();
	ekg_zurueck( 'ekg-einrichtung', 'struktur' );
} );

/* ---------- Zeitgesteuerte Aufgaben überwachen ---------- */

add_action( 'init', static function (): void {
	if ( ! wp_next_scheduled( 'ekg_herzschlag' ) ) {
		wp_schedule_event( time(), 'hourly', 'ekg_herzschlag' );
	}
} );
add_action( 'ekg_herzschlag', static fn() => update_option( 'ekg_herzschlag', time(), false ) );
add_action( 'admin_notices', static function (): void {
	// Ein Tag Frist: Bei vier täglichen Cronjobs mit ungenauer Uhrzeit liegen bis zu zwölf Stunden zwischen zwei Aufrufen.
	$zuletzt = (int) get_option( 'ekg_herzschlag', 0 );
	if ( $zuletzt && $zuletzt < time() - DAY_IN_SECONDS && current_user_can( 'manage_options' ) ) {
		echo '<div class="notice notice-warning"><p><strong>Zeitgesteuerte Aufgaben stehen seit über einem Tag.</strong> Der Abgleich mit ChurchTools läuft dann nicht. Bitte den Cronjob beim Webhoster prüfen (Gemeinde &rarr; Einrichtung).</p></div>';
	}
} );

/* ---------- Editor ---------- */

add_action( 'enqueue_block_editor_assets', static function (): void {
	$typ = get_current_screen()->post_type ?? '';
	if ( ! $typ ) {
		return;
	}
	$id = get_the_ID();
	wp_enqueue_script( 'ekg-kern-editor', EKG_KERN_URL . 'assets/editor.js', array( 'wp-plugins', 'wp-editor', 'wp-element', 'wp-components', 'wp-data', 'wp-core-data', 'wp-hooks', 'wp-compose', 'wp-notices', 'wp-block-editor', 'wp-html-entities', 'wp-api-fetch' ), EKG_KERN_VERSION, true );
	wp_add_inline_script( 'ekg-kern-editor', 'window.ekgKern = ' . wp_json_encode( array(
		'typ'           => $typ,
		'verknuepfbar'  => in_array( $typ, ekg_verknuepfbare_typen(), true ),
		'teilbar'       => in_array( $typ, ekg_teilbare_typen(), true ),
		'bereiche'      => array_map( static fn( $t ) => array( 'id' => $t->term_id, 'slug' => $t->slug, 'name' => $t->name, 'eigener' => ekg_darf_bereich( get_current_user_id(), array( $t->slug ) ) ), get_terms( array( 'taxonomy' => 'bereich', 'hide_empty' => false, 'orderby' => 'term_id' ) ) ),
		'standard'      => ekg_standardbereich( get_current_user_id() ),
		'funktionen'    => 'person' === $typ ? array_map( static fn( WP_Term $t ): array => array( 'id' => $t->term_id, 'name' => html_entity_decode( $t->name, ENT_QUOTES, 'UTF-8' ), 'bereich' => ekg_funktion_bereich( $t->term_id ) ), ekg_funktionen( false ) ) : array(),
		'funktionenUrl' => 'person' === $typ && current_user_can( 'publish_posts' ) ? admin_url( 'edit-tags.php?taxonomy=funktion&post_type=person' ) : '',
		'ablaufend'     => 'post' === $typ,
		'hervorhebbar'  => in_array( $typ, ekg_hervorhebbare_typen(), true ),
		'kopierUrl'     => $id && in_array( $typ, ekg_kopierbar(), true ) && ! ekg_aenderung_original( $id ) ? html_entity_decode( ekg_kopier_url( $id ) ) : '',
		'nachrichtUrl'  => $id && 'veranstaltung' === $typ ? html_entity_decode( ekg_kopier_url( $id, 'post' ) ) : '',
		'startboxProbe' => $id && EKG_STARTBOX === $typ ? ekg_startbox_probe_url( $id ) : '',
		'aenderung'     => ekg_aenderung_editor( (int) $id ),
		'vorschau'      => $id && is_post_type_viewable( $typ ) ? array( 'id' => $id, 'tage' => EKG_VORSCHAU_TAGE ) + ( ekg_vorschau_link( $id ) ?? array( 'url' => '', 'bis' => '' ) ) : null,
		'empfaenger'    => array_map( static fn( $s, $e ) => array( 'value' => $s, 'label' => $e['name'] ), array_keys( ekg_kontakt_empfaenger() ), ekg_kontakt_empfaenger() ),
	) ) . ';', 'before' );
} );
