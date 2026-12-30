<?php
/** Verwaltung: Anliegen lesen und veröffentlichen, Einstellungen. */
defined( 'ABSPATH' ) || exit;

add_action( 'admin_menu', static function (): void {
	$n = count( ekg_ge_wartende( ekg_ge_darf( 'gemeinde' ), ekg_ge_darf( 'pfarrer' ) ) );
	add_menu_page( 'Gebetsanliegen', 'Gebetsanliegen' . ( $n ? ' <span class="awaiting-mod">' . $n . '</span>' : '' ), 'ekg_gebet', 'ekg-gebet', 'ekg_ge_seite_pruefen', 'dashicons-heart', 29 );
	add_submenu_page( 'ekg-gebet', 'Gebetsanliegen', 'Lesen', 'ekg_gebet', 'ekg-gebet', 'ekg_ge_seite_pruefen' );
	add_submenu_page( 'ekg-gebet', 'Einstellungen für Gebetsanliegen', 'Einstellungen', 'manage_options', 'ekg-gebet-einstellungen', 'ekg_ge_seite_einstellungen' );
} );

add_filter( 'ekg_hinweistexte', static fn( array $t ): array => $t + array(
	'ge_online'      => 'Veröffentlicht. Wer es gewünscht hat, bekommt jetzt eine Nachricht.',
	'ge_dank'        => 'Die Nachricht steht jetzt unter dem Anliegen.',
	'ge_abgelehnt'   => 'Nicht veröffentlicht. Der Absender sieht auf seiner Seite einen freundlichen Hinweis.',
	'ge_gelesen'     => 'Als gelesen markiert. Der Absender sieht das auf seiner Seite.',
	'ge_geaendert'   => 'Die Änderung ist gespeichert und online.',
	'ge_weg'         => 'Gelöscht.',
	'ge_leer_fehler' => 'Der Text ist leer oder zu lang. Es ist nichts veröffentlicht.',
	'ge_fort_fehler' => 'Dieses Anliegen gibt es nicht mehr, oder jemand hat es gerade schon gelesen.',
	'ge_personen_fehler' => 'Gespeichert, aber ausgeschaltet. Zum Einschalten muss mindestens eine Person ausgewählt sein, die Anliegen liest.',
) );

add_action( 'ekg_rechte_hinweise', static function (): void {
	echo '<p style="max-width:1000px"><strong>Gebetsanliegen:</strong> Lesen und veröffentlichen können nur die Personen, die unter <a href="' . esc_url( admin_url( 'admin.php?page=ekg-gebet-einstellungen' ) ) . '">Gebetsanliegen > Einstellungen</a> eingetragen sind.</p>';
} );

/** In der Liste „Zur Freigabe“ steht nur, dass etwas wartet, nie der Text. */
add_filter( 'ekg_freigaben', static function ( array $liste ): array {
	foreach ( ekg_ge_wartende( ekg_ge_darf( 'gemeinde' ), ekg_ge_darf( 'pfarrer' ) ) as $a ) {
		$liste[] = array( 'titel' => 'sichtbar' === $a->stand ? 'Nachricht an die Mitbetenden' : 'Gebetsanliegen', 'art' => 'Gebetsanliegen', 'seit' => $a->eingang, 'link' => admin_url( 'admin.php?page=ekg-gebet#anliegen-' . $a->id ), 'hinweis' => 'pfarrer' === $a->art ? 'Vertraulich, nur zum Lesen' : '' );
	}
	return $liste;
} );

/* ---------- Lesen und veröffentlichen ---------- */

function ekg_ge_admin_form( object $a, string $inhalt ): string {
	return '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="ekg_gebet"><input type="hidden" name="anliegen" value="' . $a->id . '">' . wp_nonce_field( 'ekg_gebet_' . $a->id, '_wpnonce', true, false ) . $inhalt . '</form>';
}

function ekg_ge_admin_knopf( string $tun, string $text, string $klasse = '', string $frage = '' ): string {
	return '<button class="button ' . $klasse . '" name="tun" value="' . $tun . '"' . ( $frage ? ' onclick="return confirm(\'' . esc_js( $frage ) . '\')"' : '' ) . '>' . esc_html( $text ) . '</button> ';
}

function ekg_ge_admin_feld( object $a, string $text, string $titel, int $laenge ): string {
	return '<p><label for="ge-text-' . $a->id . '"><strong>' . esc_html( $titel ) . '</strong></label><textarea id="ge-text-' . $a->id . '" name="text" rows="6" class="large-text" maxlength="' . $laenge . '">' . esc_textarea( $text ) . '</textarea></p>';
}

function ekg_ge_seite_pruefen(): void {
	$gemeinde = ekg_ge_darf( 'gemeinde' );
	$pfarrer  = ekg_ge_darf( 'pfarrer' );
	echo '<div class="wrap ekg-ge"><h1>Gebetsanliegen</h1>';
	ekg_admin_hinweis();
	echo '<style>.ekg-ge .karte{max-width:1100px;margin:1rem 0;padding:1rem 1.2rem;background:#fff;border:1px solid #c3c4c7;display:grid;grid-template-columns:repeat(auto-fit,minmax(min(100%,22rem),1fr));gap:.6rem 2rem}.ekg-ge .karte>.voll{grid-column:1/-1}.ekg-ge blockquote{margin:.5rem 0;font-size:15px;line-height:1.5;overflow-wrap:anywhere}.ekg-ge .marke{display:inline-block;background:#f5edf3;color:#591855;padding:.15rem .6rem;font-weight:600}.ekg-ge summary{cursor:pointer;color:#2271b1}.ekg-ge textarea{font-size:15px;line-height:1.5}</style>';
	if ( ! $gemeinde && ! $pfarrer ) {
		echo '<p style="max-width:700px">Anliegen lesen nur die Personen, die in den <a href="' . esc_url( admin_url( 'admin.php?page=ekg-gebet-einstellungen' ) ) . '">Einstellungen</a> eingetragen sind.' . ( ekg_ge_offen() ? '' : ' Zurzeit ist die Seite „Füreinander beten“ ausgeschaltet.' ) . '</p></div>';
		return;
	}
	$wartend = ekg_ge_wartende( $gemeinde, $pfarrer );
	echo '<p>' . ( $wartend ? 'Das Älteste steht oben. Auf der Website ist zugesagt: Anliegen werden ' . esc_html( ekg_ge_tage_text() ) . ' gelesen.' : '<strong>Alles gelesen.</strong> Zurzeit wartet kein Anliegen.' ) . '</p>';
	foreach ( $wartend as $a ) {
		$dank = 'sichtbar' === $a->stand;
		echo '<section class="karte" id="anliegen-' . $a->id . '"><div class="voll"><span class="marke">' . esc_html( $dank ? 'Nachricht an die Mitbetenden' : ( 'pfarrer' === $a->art ? 'Vertraulich, nicht für die Website' : 'Für die Gemeinde' ) ) . '</span> ' . ( $dank ? '' : esc_html( ekg_zeitpunkt( $a->eingang ) ) ) . '</div>';
		if ( ! $a->lesbar ) {
			echo '<div class="voll"><p>Dieser Text lässt sich nicht mehr entschlüsseln, weil die Schlüssel in wp-config.php geändert wurden.</p>' . ekg_ge_admin_form( $a, ekg_ge_admin_knopf( 'loeschen', 'Löschen' ) ) . '</div></section>';
			continue;
		}
		echo '<div><h2>So kam es an</h2><blockquote>' . nl2br( esc_html( $dank ? $a->d['dank'] : $a->d['text'] ) ) . '</blockquote><p class="description">' . ( $dank ? 'Zum Anliegen: ' . esc_html( wp_trim_words( $a->d['text'], 14 ) ) : 'Name: ' . esc_html( $a->d['name'] ?: 'nicht angegeben' ) . ( $a->d['kontakt'] ? '<br><strong>Wünscht eine Antwort: ' . esc_html( $a->d['kontakt'] ) . '</strong>' : '' ) ) . '</p></div><div>';
		if ( 'pfarrer' === $a->art ) {
			echo '<p>Dieses Anliegen kann nicht veröffentlicht werden. Es wird am ' . esc_html( wp_date( 'j. F Y', $a->bis ) ) . ' gelöscht.</p>' . ekg_ge_admin_form( $a, ekg_ge_admin_knopf( 'gelesen', 'Als gelesen markieren', 'button-primary' ) );
		} elseif ( $dank ) {
			echo ekg_ge_admin_form( $a, ekg_ge_admin_feld( $a, $a->d['dank'], 'So erscheint es auf der Website', EKG_GE_LAENGE_DANK ) . ekg_ge_admin_knopf( 'dank', 'Veröffentlichen', 'button-primary' ) . ekg_ge_admin_knopf( 'dank_nein', 'Nicht veröffentlichen' ) );
		} else {
			echo ekg_ge_admin_form( $a, ekg_ge_admin_feld( $a, $a->d['text'], 'So erscheint es auf der Website', EKG_GE_LAENGE ) . '<p class="description">Bitte Namen, Orte und Einzelheiten herausnehmen, an denen man jemanden erkennt. Die ursprüngliche Fassung wird beim Veröffentlichen gelöscht.</p><p>' . ekg_ge_admin_knopf( 'online', 'Veröffentlichen', 'button-primary' ) . ekg_ge_admin_knopf( 'ablehnen', 'Nicht veröffentlichen' ) . '</p>' );
		}
		echo '</div></section>';
	}
	if ( $gemeinde ) {
		$online = ekg_ge_sichtbare();
		echo '<h2>Auf der Website (' . count( $online ) . ')</h2>' . ( $online ? '' : '<p>Zurzeit steht dort kein Anliegen.</p>' );
		foreach ( $online as $a ) {
			echo '<section class="karte"><div class="voll"><blockquote>' . nl2br( esc_html( $a->d['text'] ) ) . '</blockquote>' . ( 'sichtbar' === $a->dank ? '<p>Nachricht vom Absender: ' . esc_html( $a->d['dank'] ) . '</p>' : '' )
				. '<p class="description">' . esc_html( $a->gebete ? ekg_ge_menge( $a->gebete ) : 'Bisher hat niemand mitgebetet' ) . '. ' . ( $a->d['name'] ? 'Name: ' . esc_html( $a->d['name'] ) . '. ' : '' ) . 'Wird am ' . esc_html( wp_date( 'j. F Y', $a->bis ) ) . ' gelöscht.</p><details><summary>Ändern oder herunternehmen</summary>'
				. ekg_ge_admin_form( $a, ekg_ge_admin_feld( $a, $a->d['text'], 'Text auf der Website', EKG_GE_LAENGE ) . ekg_ge_admin_knopf( 'aendern', 'Änderung speichern', 'button-primary' ) . ekg_ge_admin_knopf( 'ablehnen', 'Von der Website nehmen' ) . ( 'sichtbar' === $a->dank ? ekg_ge_admin_knopf( 'dank_nein', 'Nachricht vom Absender entfernen' ) : '' ) ) . '</details></div></section>';
		}
	}
	if ( $pfarrer ) {
		global $wpdb;
		$gelesen = array_map( 'ekg_ge_auspacken', $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM ' . ekg_ge_tabelle() . " WHERE art = 'pfarrer' AND stand = 'gelesen' AND bis > %d ORDER BY id DESC", time() ) ) );   // phpcs:ignore
		echo $gelesen ? '<h2>Vertraulich, schon gelesen</h2>' : '';
		foreach ( $gelesen as $a ) {
			echo '<section class="karte"><div class="voll"><details><summary>Vom ' . esc_html( ekg_zeitpunkt( $a->eingang ) ) . '</summary><blockquote>' . nl2br( esc_html( $a->d['text'] ) ) . '</blockquote><p class="description">Name: ' . esc_html( $a->d['name'] ?: 'nicht angegeben' ) . ( $a->d['kontakt'] ? '<br>Wünscht eine Antwort: ' . esc_html( $a->d['kontakt'] ) : '' ) . '<br>Wird am ' . esc_html( wp_date( 'j. F Y', $a->bis ) ) . ' gelöscht.</p>' . ekg_ge_admin_form( $a, ekg_ge_admin_knopf( 'loeschen', 'Jetzt löschen', '', 'Dieses Anliegen jetzt löschen?' ) ) . '</details></div></section>';
		}
	}
	echo '</div>';
}

/** Führt eine Entscheidung aus. @return string Kürzel des Hinweises */
function ekg_ge_entscheiden( int $id, string $tun, string $text ): string {
	$a = ekg_ge_anliegen( $id );
	if ( ! $a || ! ekg_ge_darf( $a->art ) ) {
		return 'ge_fort_fehler';
	}
	$text   = trim( str_replace( "\r\n", "\n", sanitize_textarea_field( $text ) ) );
	$gut    = static fn( int $max ): bool => mb_strlen( $text ) > 1 && mb_strlen( $text ) <= $max;
	$wartet = 'wartet' === $a->stand;
	$da     = 'sichtbar' === $a->stand;
	if ( 'pfarrer' === $a->art ) {
		if ( 'gelesen' === $tun && $wartet ) {
			ekg_ge_aendern( $a, array( 'stand' => 'gelesen' ) );
			return 'ge_gelesen';
		}
	} elseif ( 'online' === $tun && $wartet ) {
		if ( ! $gut( EKG_GE_LAENGE ) ) {
			return 'ge_leer_fehler';
		}
		ekg_ge_veroeffentlichen( $a, $text );
		return 'ge_online';
	} elseif ( 'aendern' === $tun && $da ) {
		if ( ! $gut( EKG_GE_LAENGE ) ) {
			return 'ge_leer_fehler';
		}
		ekg_ge_aendern( $a, array(), array( 'text' => $text ) );
		return 'ge_geaendert';
	} elseif ( 'ablehnen' === $tun && ( $wartet || $da ) ) {
		ekg_ge_aendern( $a, array( 'stand' => 'abgelehnt' ), array( 'mail' => '', 'mail_ok' => false, 'token' => '' ) );   // Rückmeldungen gibt es dann keine mehr.
		return 'ge_abgelehnt';
	} elseif ( 'dank' === $tun && $da && 'wartet' === $a->dank ) {
		if ( ! $gut( EKG_GE_LAENGE_DANK ) ) {
			return 'ge_leer_fehler';
		}
		ekg_ge_aendern( $a, array( 'dank' => 'sichtbar' ), array( 'dank' => $text ) );
		return 'ge_dank';
	} elseif ( 'dank_nein' === $tun && $da && '' !== $a->dank ) {
		ekg_ge_aendern( $a, array( 'dank' => 'abgelehnt' ), array( 'dank' => '' ) );
		return 'ge_abgelehnt';
	}
	if ( 'loeschen' === $tun && ( ! $a->lesbar || 'gelesen' === $a->stand ) ) {
		ekg_ge_loeschen( $id );
		return 'ge_weg';
	}
	return 'ge_fort_fehler';
}

add_action( 'admin_post_ekg_gebet', static function (): void {
	$id = (int) ( $_POST['anliegen'] ?? 0 );
	check_admin_referer( 'ekg_gebet_' . $id );
	$p = wp_unslash( $_POST );
	ekg_zurueck( 'ekg-gebet', ekg_ge_entscheiden( $id, sanitize_key( $p['tun'] ?? '' ), is_string( $p['text'] ?? null ) ? $p['text'] : '' ) );
} );

/* ---------- Einstellungen ---------- */

function ekg_ge_seite_einstellungen(): void {
	$leute = get_users( array( 'capability' => 'edit_posts', 'orderby' => 'display_name' ) );
	$wahl  = static function ( string $feld ) use ( $leute ): string {
		$html = '';
		$drin = array_map( 'intval', (array) ekg_ge_o( $feld ) );
		foreach ( $leute as $u ) {
			$darf = ekg_ge_waehlbar( $u->ID, $feld );
			if ( ! $darf && ! in_array( $u->ID, $drin, true ) ) {
				continue;
			}
			$html .= '<label style="display:block;margin:.25rem 0"><input type="checkbox" name="' . $feld . '[]" value="' . (int) $u->ID . '"' . checked( in_array( $u->ID, $drin, true ), true, false ) . '> ' . esc_html( $u->display_name ) . ( $darf ? '' : ' <strong>(liest zurzeit nicht, die Rolle oder der Bereich ist nicht vorgesehen)</strong>' ) . '</label>';
		}
		return '<fieldset><legend class="screen-reader-text">Personen</legend>' . $html . '</fieldset>';
	};
	$rolle = ' Welche Rollen hier zur Wahl stehen, legen Sie unter <a href="' . esc_url( admin_url( 'admin.php?page=ekg-rechte' ) ) . '">Rollen &amp; Rechte</a> fest.';
	$zahl  = static fn( string $feld, int $bis ): string => '<input type="number" min="1" max="' . $bis . '" class="small-text" id="ge-' . $feld . '" name="' . $feld . '" value="' . (int) ekg_ge_o( $feld ) . '">';
	$zeile = static fn( string $titel, string $feld, string $html, string $text ): string => '<tr><th scope="row">' . ( $feld ? '<label for="ge-' . $feld . '">' . $titel . '</label>' : $titel ) . '</th><td>' . $html . '<p class="description">' . $text . '</p></td></tr>';
	echo '<div class="wrap" style="max-width:1000px"><h1>Einstellungen für Gebetsanliegen</h1>';
	ekg_admin_hinweis();
	if ( ! ekg_ge_offen() ) {
		echo '<div class="notice notice-info inline"><p><strong>Zurzeit ausgeschaltet.</strong> Klären Sie vor dem Einschalten bitte: Wer liest die Anliegen und vertritt sich im Urlaub? Was tun diese Personen, wenn jemand in Not schreibt? Hat die Stelle für den Datenschutz zugestimmt, und steht der Abschnitt dazu in der Datenschutzerklärung?</p></div>';
	} else {
		echo '<p>Eingeschaltet: <a href="' . esc_url( ekg_ge_seite() ) . '">Seite „Füreinander beten“ ansehen</a>. Nachricht bei neuen Anliegen bekommen ' . (int) ekg_ge_abo_anzahl( 'mail' ) . ' Personen per Mail und ' . (int) ekg_ge_abo_anzahl( 'push' ) . ' Geräte per Push.</p>';
	}
	echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="ekg_gebet_einstellungen">';
	wp_nonce_field( 'ekg_gebet_einstellungen' );
	echo '<table class="form-table"><tbody>'
		. $zeile( 'Füreinander beten', '', '<label><input type="checkbox" name="an" value="1"' . checked( (bool) ekg_ge_o( 'an' ), true, false ) . '> eingeschaltet</label>', 'Beim ersten Einschalten entstehen die Seite „Füreinander beten“ und ein Menüpunkt unter „Lebensfeste &amp; Hilfe“, falls es diesen Punkt im Hauptmenü gibt. Ausschalten nimmt alle Anliegen sofort von der Website, gelöscht wird dabei nichts.' )
		. $zeile( 'Startseite', '', '<label><input type="checkbox" name="startseite" value="1"' . checked( (bool) ekg_ge_o( 'startseite' ), true, false ) . '> auf der Startseite der Website zeigen</label>', 'Ein Streifen unter den Losungen lädt zum Mitbeten ein und nennt die Zahl der Anliegen, nie ihren Text. Er erscheint nur, solange „Füreinander beten“ eingeschaltet ist.' )
		. $zeile( 'Wer liest und veröffentlicht?', '', $wahl( 'personen' ), 'Am besten zwei Personen, die zur Verschwiegenheit verpflichtet sind. Nur sie sehen die Anliegen, auch Administratoren sonst nicht. Bei jedem neuen Anliegen bekommen sie eine Mail ohne den Text.' . $rolle )
		. $zeile( 'Wer liest Vertrauliches?', '', $wahl( 'pfarrer' ), 'Für Anliegen, die nicht auf die Website sollen. Ist niemand ausgewählt, gibt es diese Möglichkeit im Formular nicht.' . $rolle )
		. $zeile( 'Bezeichnung im Formular', 'wer', '<select id="ge-wer" name="wer">' . implode( '', array_map( static fn( string $w ): string => '<option' . selected( $w, ekg_ge_o( 'wer' ), false ) . '>' . esc_html( $w ) . '</option>', ekg_ge_wer_auswahl() ) ) . '</select>', 'Im Formular steht dann zum Beispiel „Nur ' . esc_html( ekg_ge_wer() ) . '“.' )
		. $zeile( 'Gelesen innerhalb von', 'tage', $zahl( 'tage', 10 ) . ' Werktagen', 'Diese Zusage steht neben dem Formular. Danach kommt an Werktagen täglich eine Erinnerung.' )
		. $zeile( 'Gelöscht nach', 'wochen', $zahl( 'wochen', 12 ) . ' Wochen', 'Gezählt wird ab dem Abschicken. Eine Änderung gilt nur für neue Anliegen.' )
		. $zeile( 'Gebet unter „Mir fehlen die Worte“', 'gebet', '<textarea id="ge-gebet" name="gebet" rows="4" class="large-text">' . esc_textarea( (string) ekg_ge_o( 'gebet' ) ) . '</textarea>', 'Leer lassen, wenn der Kasten nicht erscheinen soll.' )
		. $zeile( 'Mails je Stunde', 'pro_stunde', $zahl( 'pro_stunde', 5000 ), 'Viele Anbieter begrenzen, wie viele Mails hinausgehen dürfen. Mails des Newsletters zählen mit. Der Rest folgt in der nächsten Stunde.' )
		. '</tbody></table>';
	submit_button( 'Speichern' );
	echo '</form></div>';
}

add_action( 'admin_post_ekg_gebet_einstellungen', static function (): void {
	check_admin_referer( 'ekg_gebet_einstellungen' );
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( 'Keine Berechtigung.' );
	}
	$p = wp_unslash( $_POST );
	$o = ekg_ge_einstellungen_lesen( $p );
	update_option( 'ekg_gebet', $o );
	ekg_bausteine_einrichten();   // Seite und Menüpunkt beim ersten Einschalten
	ekg_zurueck( 'ekg-gebet-einstellungen', ! empty( $p['an'] ) && ! $o['an'] ? 'ge_personen_fehler' : 'gespeichert' );
} );
