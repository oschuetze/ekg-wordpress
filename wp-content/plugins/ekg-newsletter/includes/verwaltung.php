<?php
/** Verwaltung: Ausgaben, Vorschau und Versand, Abonnenten, Listen. */
defined( 'ABSPATH' ) || exit;

add_action( 'ekg_rechte_hinweise', static function (): void {
	echo '<p style="max-width:1000px"><strong>Newsletter:</strong> Schreiben und versenden können nur die Personen, die bei der <a href="' . esc_url( ekg_nl_url( '-listen' ) ) . '">Liste</a> als zuständig eingetragen sind. Das können mehrere sein.</p>';
} );

add_action( 'admin_menu', static function (): void {
	add_menu_page( 'Newsletter', 'Newsletter', 'ekg_newsletter', 'ekg-newsletter', 'ekg_nl_seite', 'dashicons-email-alt', 28 );
	add_submenu_page( 'ekg-newsletter', 'Newsletter', 'Ausgaben', 'ekg_newsletter', 'ekg-newsletter', 'ekg_nl_seite' );
	add_submenu_page( 'ekg-newsletter', 'Abonnenten', 'Abonnenten', 'ekg_newsletter', 'ekg-newsletter-abos', 'ekg_nl_abos_seite' );
	add_submenu_page( 'ekg-newsletter', 'Listen', 'Listen', function_exists( 'ekg_abschnitt_recht' ) ? ekg_abschnitt_recht( 'newsletter' ) : 'manage_options', 'ekg-newsletter-listen', 'ekg_nl_listen_seite' );
} );

add_filter( 'ekg_hinweistexte', static fn( array $t ): array => $t + array(
	'nl_unterwegs'       => 'Die Ausgabe ist unterwegs.',
	'nl_geplant'         => 'Der Versand ist geplant.',
	'nl_planung_weg'     => 'Der geplante Versand ist aufgehoben.',
	'nl_test'            => 'Die Testmail ist verschickt. Bitte sehen Sie in das Postfach.',
	'nl_test_fehler'     => 'Die Testmail konnte nicht verschickt werden. Bitte prüfen Sie Adresse, Inhalt und die Einstellungen unter Gemeinde > Formulare & Mail.',
	'nl_fehlt_fehler'    => 'Nicht verschickt. Bitte beachten Sie die Hinweise unten.',
	'nl_zeit_fehler'     => 'Bitte wählen Sie einen Zeitpunkt in der Zukunft.',
	'nl_geloescht'       => 'Die Adresse ist gelöscht.',
	'nl_liste_weg'       => 'Die Liste und ihre Daten sind gelöscht.',
	'nl_eingabe_fehler'  => 'Gespeichert, aber bitte prüfen Sie die Hinweise unten.',
	'nl_zustimmung_fehler' => 'Nichts übernommen. Bitte Adressen einfügen und die Zustimmung bestätigen.',
	'nl_uebernommen'     => 'Übernommen: ' . (int) ( $_GET['neu'] ?? 0 ) . ' neue Adressen, ' . (int) ( $_GET['alt'] ?? 0 ) . ' standen schon auf der Liste.',
) );

function ekg_nl_url( string $seite = '', array $dazu = array() ): string {
	return add_query_arg( array( 'page' => 'ekg-newsletter' . $seite ) + $dazu, admin_url( 'admin.php' ) );
}

/** Beginn eines Formulars für admin-post.php mit Nonce. */
function ekg_nl_form( string $aktion, array $felder, string $attribute = '' ): string {
	$html = '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"' . $attribute . '><input type="hidden" name="action" value="ekg_nl_' . esc_attr( $aktion ) . '">' . wp_nonce_field( 'ekg_nl_' . $aktion, '_wpnonce', true, false );
	foreach ( $felder as $name => $wert ) {
		$html .= '<input type="hidden" name="' . esc_attr( $name ) . '" value="' . esc_attr( (string) $wert ) . '">';
	}
	return $html;
}

function ekg_nl_stand_text( int $id ): string {
	$s = ekg_nl_stand( $id );
	if ( 'laeuft' === $s['stand'] ) {
		$z = ekg_nl_zahlen( $id );
		return 'wird verschickt: ' . $z['gesendet'] . ' von ' . array_sum( $z );
	}
	return match ( $s['stand'] ) {
		'geplant' => 'geplant für ' . ekg_nl_zeit( $s['zeit'] ),
		'fertig'  => 'verschickt am ' . ekg_nl_zeit( $s['ende'] ) . ' an ' . $s['gesendet'] . ( $s['fehler'] ? ', ' . $s['fehler'] . ' gescheitert' : '' ),
		default   => $s['problem'] ? 'Entwurf, Versand gescheitert' : 'Entwurf',
	};
}

/* ---------- Ausgaben ---------- */

function ekg_nl_seite(): void {
	$id = (int) ( $_GET['ausgabe'] ?? 0 );
	if ( $id ) {
		ekg_nl_versand_seite( $id );
		return;
	}
	if ( ! empty( $_GET['aus'] ) ) {
		ekg_nl_aus_seite( (int) $_GET['aus'] );
		return;
	}
	echo '<div class="wrap"><h1>Newsletter</h1>';
	ekg_admin_hinweis();
	$listen = ekg_nl_listen();
	$meine  = array_filter( $listen, static fn( $slug ): bool => ekg_nl_darf( (string) $slug ), ARRAY_FILTER_USE_KEY );
	if ( ! $meine ) {
		echo '<p>' . ( $listen ? 'Sie sind für keine Liste zuständig. Schreiben und versenden können nur die Personen, die unter „Listen“ eingetragen sind.' : 'Es gibt noch keine Liste.' ) . '</p>';
		if ( ekg_nl_verwaltet() ) {
			echo '<p><a class="button button-primary" href="' . esc_url( ekg_nl_url( '-listen' ) ) . '">' . ( $listen ? 'Listen ansehen' : 'Erste Liste anlegen' ) . '</a></p>';
		}
	}
	foreach ( $meine as $slug => $l ) {
		$slug = (string) $slug;
		echo '<h2>' . esc_html( $l['name'] ) . '</h2><p><a href="' . esc_url( ekg_nl_url( '-abos', array( 'liste' => $slug ) ) ) . '">' . (int) ekg_nl_anzahl( $slug ) . ' Abonnenten</a>' . ( ekg_nl_ist_aktiv( $l ) ? '' : ', <strong>die Liste ist ausgeschaltet</strong>' ) . '</p>';
		echo ekg_nl_form( 'neu', array( 'liste' => $slug ) ) . '<button class="button button-primary">Neue Ausgabe schreiben</button></form>';
		$ausgaben = get_posts( array( 'post_type' => 'ekg_ausgabe', 'post_status' => 'private', 'numberposts' => 100, 'meta_key' => EKG_NL_LISTE, 'meta_value' => $slug ) );
		if ( ! $ausgaben ) {
			continue;
		}
		echo '<table class="widefat striped" style="margin-top:1rem"><thead><tr><th>Betreff</th><th>Stand</th><th></th></tr></thead><tbody>';
		foreach ( $ausgaben as $a ) {
			$stand  = ekg_nl_stand( $a->ID )['stand'];
			$offen  = in_array( $stand, array( '', 'geplant' ), true );
			$ansehen = ekg_nl_url( '', array( 'ausgabe' => $a->ID ) );
			printf( '<tr><td><strong><a href="%s">%s</a></strong></td><td>%s</td><td><div style="display:flex;flex-wrap:wrap;gap:.3rem .9rem;align-items:center">%s<a href="%s">%s</a>%s%s</div></td></tr>',
				esc_url( $offen ? get_edit_post_link( $a->ID, 'raw' ) : $ansehen ), esc_html( ekg_nl_betreff( $a ) ?: '(ohne Betreff)' ), esc_html( ekg_nl_stand_text( $a->ID ) ),
				$offen ? '<a href="' . esc_url( get_edit_post_link( $a->ID, 'raw' ) ) . '">Bearbeiten</a>' : '',
				esc_url( $ansehen ), $offen ? 'Vorschau und Versand' : 'Ansehen',
				ekg_nl_form( 'neu', array( 'liste' => $slug, 'vorlage' => $a->ID ) ) . '<button class="button-link">Als Vorlage nehmen</button></form>',
				'laeuft' === $stand ? '' : '<a class="submitdelete" style="color:#b32d2e" href="' . esc_url( (string) get_delete_post_link( $a->ID ) ) . '">In den Papierkorb</a>' );
		}
		echo '</tbody></table>';
	}
	if ( $meine ) {
		echo '<p style="margin-top:1.5rem"><a href="' . esc_url( admin_url( 'edit.php?post_type=ekg_ausgabe&post_status=trash' ) ) . '">Papierkorb</a></p>';
	}
	echo '</div>';
}

/** Tag und Uhrzeit für den geplanten Versand. Die Uhrzeit steht in Auswahllisten, weil ein Zeitfeld des Browsers je nach dessen Sprache AM/PM zeigt. */
function ekg_nl_zeitfeld( int $zeit ): string {
	$auswahl = static function ( string $name, string $text, array $werte, string $aktuell ): string {
		$html = '<select id="nl-' . $name . '" name="' . $name . '" aria-label="' . $text . '">';
		foreach ( $werte as $w ) {
			$html .= '<option' . selected( $w, $aktuell, false ) . '>' . $w . '</option>';
		}
		return $html . '</select>';
	};
	$zwei    = static fn( int $z ): string => sprintf( '%02d', $z );
	$minute  = $zeit ? wp_date( 'i', $zeit ) : '00';
	// Früher geplante Ausgaben können eine Minute außerhalb der Fünferschritte haben, sie bleibt erhalten.
	$minuten = array_unique( array_merge( array_map( $zwei, range( 0, 55, 5 ) ), array( $minute ) ) );
	sort( $minuten, SORT_STRING );
	return '<label for="nl-tag">Oder später, am</label> <input type="date" id="nl-tag" name="tag" required min="' . esc_attr( wp_date( 'Y-m-d' ) ) . '" value="' . esc_attr( $zeit ? wp_date( 'Y-m-d', $zeit ) : '' ) . '"> um '
		. $auswahl( 'stunde', 'Stunde', array_map( $zwei, range( 0, 23 ) ), $zeit ? wp_date( 'H', $zeit ) : '09' ) . ' : ' . $auswahl( 'minute', 'Minute', $minuten, $minute ) . ' Uhr';
}

function ekg_nl_versand_seite( int $id ): void {
	$liste = ekg_nl_liste_von( $id );
	if ( 'ekg_ausgabe' !== get_post_type( $id ) || 'private' !== get_post_status( $id ) || ! ekg_nl_darf( $liste ) ) {
		wp_die( 'Diese Ausgabe gibt es nicht, oder Sie sind für die Liste nicht zuständig.' );
	}
	$post  = get_post( $id );
	$l     = ekg_nl_listen()[ $liste ];
	$s     = ekg_nl_stand( $id );
	$offen = in_array( $s['stand'], array( '', 'geplant' ), true );
	$zahl  = ekg_nl_anzahl( $liste );
	echo '<div class="wrap"><h1>' . esc_html( ekg_nl_betreff( $post ) ?: '(ohne Betreff)' ) . '</h1><p>' . esc_html( $l['name'] ) . ' &middot; <a href="' . esc_url( ekg_nl_url() ) . '">Alle Ausgaben</a>' . ( $offen ? ' &middot; <a href="' . esc_url( get_edit_post_link( $id, 'raw' ) ) . '">Bearbeiten</a>' : '' ) . '</p>';
	ekg_admin_hinweis();
	if ( $offen ) {
		$fehlt = ekg_nl_fehlt( $id );
		if ( $s['problem'] ) {
			echo '<div class="notice notice-error"><p>' . esc_html( $s['problem'] ) . '</p></div>';
		}
		echo '<h2>1. Testmail</h2>' . ekg_nl_form( 'test', array( 'ausgabe' => $id ) ) . '<p><label for="nl-test">Testmail an</label> <input type="email" class="regular-text" id="nl-test" name="an" required value="' . esc_attr( wp_get_current_user()->user_email ) . '"> <button class="button">Testmail senden</button></p></form>';
		echo '<h2>2. Verschicken</h2>';
		if ( $fehlt ) {
			echo '<div class="notice notice-warning inline"><p>Noch nicht bereit:</p><ul style="list-style:disc;padding-left:1.5rem"><li>' . implode( '</li><li>', array_map( 'esc_html', $fehlt ) ) . '</li></ul></div>';
		} elseif ( 'geplant' === $s['stand'] ) {
			echo '<p>Geplant für <strong>' . esc_html( ekg_nl_zeit( $s['zeit'] ) ) . '</strong>, zurzeit an ' . (int) $zahl . ' Abonnenten. Bis dahin lässt sich die Ausgabe noch ändern.</p>' . ekg_nl_form( 'planung_weg', array( 'ausgabe' => $id ) ) . '<p><button class="button">Planung aufheben</button></p></form>';
		}
		if ( ! $fehlt ) {
			$frage = 'Jetzt an ' . $zahl . ' ' . ( 1 === $zahl ? 'Person' : 'Personen' ) . ' verschicken? Das lässt sich nicht zurückholen.';
			echo ekg_nl_form( 'senden', array( 'ausgabe' => $id ), ' data-frage="' . esc_attr( $frage ) . '"' ) . '<p><button class="button button-primary">Jetzt an ' . (int) $zahl . ' ' . ( 1 === $zahl ? 'Person' : 'Personen' ) . ' verschicken</button></p></form>';
			echo ekg_nl_form( 'planen', array( 'ausgabe' => $id ) ) . '<p>' . ekg_nl_zeitfeld( 'geplant' === $s['stand'] ? $s['zeit'] : 0 ) . ' <button class="button">' . ( 'geplant' === $s['stand'] ? 'Zeitpunkt ändern' : 'Versand planen' ) . '</button></p><p class="description">Ein geplanter Versand beginnt beim ersten Aufruf der Website oder des Cronjobs nach diesem Zeitpunkt. Das kann später sein als eingestellt, wenn gerade niemand die Website besucht.</p></form>';
		}
	} elseif ( 'laeuft' === $s['stand'] ) {
		$z    = ekg_nl_zahlen( $id );
		$dann = (int) wp_next_scheduled( 'ekg_newsletter_weiter', array( $id ) );
		// Nur weiterklicken, wenn es gleich weitergeht. Sonst ist die Stundengrenze erreicht oder ein neuer Versuch kommt später.
		$bald = $dann <= time() + 65;
		echo '<div class="notice notice-info inline"><p><strong>' . (int) $z['gesendet'] . ' von ' . (int) array_sum( $z ) . ' verschickt.</strong> ' . ( $bald ? 'Lassen Sie diese Seite offen, dann geht es gleich weiter. Sonst folgt der Rest im Hintergrund.' : 'Weiter geht es frühestens am ' . esc_html( ekg_nl_zeit( $dann ) ) . ' von selbst: Entweder ist die Höchstzahl je Stunde erreicht, oder Mails gingen nicht hinaus und werden dann noch einmal versucht. Sie können die Seite schließen.' ) . '</p>'
			. ( $bald ? ekg_nl_form( 'paket', array( 'ausgabe' => $id ), ' data-weiter' ) . '<p><button class="button">Weiter senden</button></p></form>' : '' ) . '</div>';
	} else {
		echo '<p>Verschickt am ' . esc_html( ekg_nl_zeit( $s['ende'] ) ) . ' an <strong>' . (int) $s['gesendet'] . '</strong> ' . ( 1 === (int) $s['gesendet'] ? 'Person' : 'Personen' ) . '.</p>';
		$ids = $s['fehler'] ? $GLOBALS['wpdb']->get_col( $GLOBALS['wpdb']->prepare( 'SELECT abo FROM ' . ekg_nl_tabelle( 'post' ) . " WHERE ausgabe = %d AND stand = 'fehler'", $id ) ) : array();   // phpcs:ignore
		if ( $s['fehler'] ) {
			$namen = array_map( static fn( $nr ): string => ekg_nl_abo( (int) $nr )?->d['mail'] ?: 'nicht lesbar', $ids );
			echo '<div class="notice notice-warning inline"><p>' . (int) $s['fehler'] . ' Mails sind gescheitert oder wurden beim Senden unterbrochen' . ( $namen ? ': ' . esc_html( implode( ', ', $namen ) ) : '' ) . '. Unterbrochene können trotzdem angekommen sein.</p>' . ( $ids ? ekg_nl_form( 'wiederholen', array( 'ausgabe' => $id ) ) . '<p><button class="button">Noch einmal versuchen</button></p></form>' : '' ) . '</div>';
		}
	}
	$betreff = $offen ? ekg_nl_betreff( $post ) : $s['betreff'];
	$html    = ekg_nl_mail_html( $offen ? ekg_nl_inhalt( $post->post_content ) : $s['html'], $betreff, $liste );
	$html    = str_replace( 'cid:ekg-logo', ekg_logo_id() ? (string) wp_get_attachment_url( ekg_logo_id() ) : '', $html );
	echo '<h2>' . ( $offen ? '3. Vorschau' : 'So sah die Mail aus' ) . '</h2>';
	foreach ( array( 'Rechner' => 700, 'Handy' => 380 ) as $name => $breite ) {
		printf( '<details%s><summary style="cursor:pointer;margin:.6rem 0;font-weight:600">%s</summary><iframe title="Vorschau %s" sandbox="" srcdoc="%s" style="width:%dpx;max-width:100%%;height:640px;border:1px solid #c3c4c7;background:#fff"></iframe></details>', 'Rechner' === $name ? ' open' : '', $name, $name, esc_attr( $html ), $breite );
	}
	echo '</div>';
	wp_print_inline_script_tag( "( function () {
	document.querySelectorAll( 'form[data-frage]' ).forEach( ( f ) => f.addEventListener( 'submit', ( e ) => { if ( ! window.confirm( f.dataset.frage ) ) { e.preventDefault(); } } ) );
	const weiter = document.querySelector( 'form[data-weiter]' );
	if ( weiter ) { setTimeout( () => weiter.submit(), 2000 ); }
}() );" );
}

/** Kasten im Editor. */
add_action( 'add_meta_boxes_ekg_ausgabe', static function ( WP_Post $post ): void {
	add_meta_box( 'ekg-nl-versand', 'Versand', static function () use ( $post ): void {
		$l = ekg_nl_listen()[ ekg_nl_liste_von( $post->ID ) ] ?? ekg_nl_vorgabe();
		echo '<p>Liste: <strong>' . esc_html( $l['name'] ) . '</strong><br>Stand: ' . esc_html( ekg_nl_stand_text( $post->ID ) ) . '</p><p>Der Titel ist der Betreff der Mail. Speichern verschickt nichts.</p><p><a class="button" href="' . esc_url( ekg_nl_url( '', array( 'ausgabe' => $post->ID ) ) ) . '">Vorschau und Versand</a></p><p class="description">Bitte vorher speichern.</p>' . ekg_nl_quelle_html( $post->ID );
	}, 'ekg_ausgabe', 'side', 'high' );
} );

/** Nach dem Speichern steht über dem Text, wie es weitergeht. Der Kasten rechts ist verdeckt, solange ein Block ausgewählt ist. */
add_action( 'enqueue_block_editor_assets', static function (): void {
	if ( 'ekg_ausgabe' !== get_current_screen()?->post_type || ! get_the_ID() ) {
		return;
	}
	wp_add_inline_script( 'wp-edit-post', sprintf( "( function () {
	const { select, dispatch, subscribe } = wp.data;
	let speichert = false;
	subscribe( () => {
		const e = select( 'core/editor' ), jetzt = e.isSavingPost() && ! e.isAutosavingPost(), fertig = speichert && ! jetzt;
		speichert = jetzt;   // vor dem Hinweis, denn er löst dieses subscribe selbst wieder aus
		if ( fertig && e.didPostSaveRequestSucceed() ) {
			dispatch( 'core/notices' ).createInfoNotice( 'Gespeichert. Verschickt ist noch nichts.', { id: 'ekg-newsletter', actions: [ { label: 'Vorschau und Versand', url: %s } ] } );
		}
	} );
}() );", wp_json_encode( ekg_nl_url( '', array( 'ausgabe' => get_the_ID() ) ) ) ) );
} );

/* ---------- Aktionen ---------- */

/** Prüft Nonce und Zuständigkeit und liefert die Nummer der Ausgabe. */
function ekg_nl_aktion( string $aktion ): int {
	check_admin_referer( 'ekg_nl_' . $aktion );
	$id = (int) ( $_POST['ausgabe'] ?? 0 );
	if ( 'ekg_ausgabe' !== get_post_type( $id ) || ! ekg_nl_darf( ekg_nl_liste_von( $id ) ) ) {
		wp_die( 'Für diese Liste sind Sie nicht zuständig.' );
	}
	return $id;
}

function ekg_nl_zurueck( int $id, string $hinweis = '' ): void {
	wp_safe_redirect( ekg_nl_url( '', array_filter( array( 'ausgabe' => $id, 'ekg_hinweis' => $hinweis ) ) ) );
	exit;
}

add_action( 'admin_post_ekg_nl_neu', static function (): void {
	check_admin_referer( 'ekg_nl_neu' );
	$liste   = is_string( $_POST['liste'] ?? null ) ? sanitize_key( $_POST['liste'] ) : '';
	$vorlage = (int) ( $_POST['vorlage'] ?? 0 );
	if ( ! ekg_nl_darf( $liste ) || ( $vorlage && ekg_nl_liste_von( $vorlage ) !== $liste ) ) {
		wp_die( 'Für diese Liste sind Sie nicht zuständig.' );
	}
	wp_safe_redirect( admin_url( 'post.php?action=edit&post=' . ekg_nl_ausgabe_anlegen( $liste, $vorlage ) ) );
	exit;
} );

add_action( 'admin_post_ekg_nl_test', static function (): void {
	$id   = ekg_nl_aktion( 'test' );
	$an   = is_string( $_POST['an'] ?? null ) ? sanitize_email( wp_unslash( $_POST['an'] ) ) : '';
	$post = get_post( $id );
	$l    = ekg_nl_liste_von( $id );
	$gut  = is_email( $an ) && ekg_nl_senden( $l, $an, 'Test: ' . ekg_nl_betreff( $post ), ekg_nl_mail_html( ekg_nl_inhalt( $post->post_content ), ekg_nl_betreff( $post ), $l ), array( 'Content-Type: text/html; charset=UTF-8' ) );
	ekg_nl_zurueck( $id, $gut ? 'nl_test' : 'nl_test_fehler' );
} );

add_action( 'admin_post_ekg_nl_senden', static function (): void {
	$id = ekg_nl_aktion( 'senden' );
	if ( ekg_nl_starten( $id ) ) {
		ekg_nl_zurueck( $id, in_array( ekg_nl_stand( $id )['stand'], array( 'laeuft', 'fertig' ), true ) ? '' : 'nl_fehlt_fehler' );
	}
	ekg_nl_wecken( $id, time() + 60 );   // falls das Fenster gleich geschlossen wird
	ekg_nl_paket( $id, 15 );
	ekg_nl_zurueck( $id, 'nl_unterwegs' );
} );

add_action( 'admin_post_ekg_nl_paket', static function (): void {
	$id = ekg_nl_aktion( 'paket' );
	ekg_nl_paket( $id, 15 );
	ekg_nl_zurueck( $id );
} );

add_action( 'admin_post_ekg_nl_planen', static function (): void {
	$id   = ekg_nl_aktion( 'planen' );
	$teil = static fn( string $name ): string => is_string( $_POST[ $name ] ?? null ) ? $_POST[ $name ] : '';
	$zeit = date_create_immutable_from_format( '!Y-m-d H:i', $teil( 'tag' ) . ' ' . $teil( 'stunde' ) . ':' . $teil( 'minute' ), wp_timezone() );
	if ( ! $zeit || $zeit->getTimestamp() <= time() ) {
		ekg_nl_zurueck( $id, 'nl_zeit_fehler' );
	}
	ekg_nl_zurueck( $id, ekg_nl_planen( $id, $zeit->getTimestamp() ) ? 'nl_fehlt_fehler' : 'nl_geplant' );
} );

add_action( 'admin_post_ekg_nl_planung_weg', static function (): void {
	$id = ekg_nl_aktion( 'planung_weg' );
	ekg_nl_planung_aufheben( $id );
	ekg_nl_zurueck( $id, 'nl_planung_weg' );
} );

add_action( 'admin_post_ekg_nl_wiederholen', static function (): void {
	$id = ekg_nl_aktion( 'wiederholen' );
	ekg_nl_fehler_wiederholen( $id );
	ekg_nl_paket( $id, 15 );
	ekg_nl_zurueck( $id );
} );

/* ---------- Abonnenten ---------- */

function ekg_nl_abos_seite(): void {
	$listen = array_filter( ekg_nl_listen(), static fn( $slug ): bool => ekg_nl_darf_abos( (string) $slug ), ARRAY_FILTER_USE_KEY );
	echo '<div class="wrap"><h1>Abonnenten</h1>';
	ekg_admin_hinweis();
	if ( ! $listen ) {
		echo '<p>Es gibt noch keine Liste.</p></div>';
		return;
	}
	$liste = is_string( $_GET['liste'] ?? null ) ? sanitize_key( $_GET['liste'] ) : '';
	$liste = isset( $listen[ $liste ] ) ? $liste : (string) array_key_first( $listen );
	if ( count( $listen ) > 1 ) {
		echo '<nav class="nav-tab-wrapper">';
		foreach ( $listen as $slug => $l ) {
			printf( '<a class="nav-tab%s" href="%s">%s</a>', (string) $slug === $liste ? ' nav-tab-active' : '', esc_url( ekg_nl_url( '-abos', array( 'liste' => $slug ) ) ), esc_html( $l['name'] ) );
		}
		echo '</nav>';
	}
	$abos     = ekg_nl_abos( $liste );
	$aktiv    = count( array_filter( $abos, static fn( object $a ): bool => $a->aktiv ) );
	$unlesbar = count( array_filter( $abos, static fn( object $a ): bool => ! $a->lesbar ) );
	echo '<h2>' . esc_html( $listen[ $liste ]['name'] ) . '</h2><p><strong>' . (int) $aktiv . '</strong> bestätigt, ' . ( count( $abos ) - $aktiv ) . ' warten noch auf die Bestätigung. Unbestätigte löscht die Website nach ' . (int) EKG_NL_FRIST_TAGE . ' Tagen.</p>';
	if ( $unlesbar ) {
		echo '<div class="notice notice-error inline"><p>' . (int) $unlesbar . ' Adressen sind nicht lesbar. Das passiert, wenn die Sicherheitsschlüssel in der Datei wp-config.php geändert wurden. Mit den alten Schlüsseln sind sie wieder da.</p></div>';
	}
	if ( $abos ) {
		echo ekg_nl_form( 'csv', array( 'liste' => $liste ) ) . '<p><button class="button">Bestätigte als CSV-Datei herunterladen</button></p></form><table class="widefat striped"><thead><tr><th>E-Mail-Adresse</th><th>Stand</th><th>Herkunft</th><th></th></tr></thead><tbody>';
		foreach ( $abos as $a ) {
			$stand = $a->aktiv ? ( $a->d['bestaetigt'] ? 'bestätigt am ' . ekg_nl_zeit( (int) $a->d['bestaetigt'] ) : 'eingetragen am ' . ekg_nl_zeit( (int) $a->eingang ) ) : 'wartet seit ' . ekg_nl_zeit( (int) $a->eingang );
			printf( '<tr><td>%s</td><td>%s</td><td>%s</td><td>%s<button class="button-link" style="color:#b32d2e" aria-label="%s löschen">Löschen</button></form></td></tr>', esc_html( $a->d['mail'] ?: 'nicht lesbar' ), esc_html( $stand ), esc_html( $a->d['herkunft'] ), ekg_nl_form( 'abo_weg', array( 'abo' => $a->id ), ' data-frage="Diese Adresse von der Liste löschen?"' ), esc_attr( $a->d['mail'] ) );
		}
		echo '</tbody></table>';
	}
	if ( ekg_nl_verwaltet() ) {
		echo '<h2 style="margin-top:2rem">Bisherige Abonnenten übernehmen</h2><p>Für Personen, die den Newsletter schon bekommen, zum Beispiel über die alte Website. Alle anderen bestellen ihn selbst über das Formular.</p>' . ekg_nl_form( 'uebernehmen', array( 'liste' => $liste ) )
			. '<p><label for="nl-adressen">E-Mail-Adressen, durch Zeilen oder Kommas getrennt. Anderer Text dazwischen stört nicht.</label><br><textarea id="nl-adressen" name="adressen" rows="8" class="large-text" style="max-width:50rem" required></textarea></p><p><label for="nl-herkunft">Herkunft</label><br><input type="text" class="regular-text" id="nl-herkunft" name="herkunft" value="Übernahme aus der alten Website" required></p><p><label><input type="checkbox" name="zustimmung" value="1" required> Diese Personen haben dem Empfang zugestimmt und ihn nicht widerrufen.</label></p><p><button class="button">Adressen übernehmen</button></p></form>';
	}
	echo '</div>';
	wp_print_inline_script_tag( "document.querySelectorAll( 'form[data-frage]' ).forEach( ( f ) => f.addEventListener( 'submit', ( e ) => { if ( ! window.confirm( f.dataset.frage ) ) { e.preventDefault(); } } ) );" );
}

function ekg_nl_liste_aus_post( string $aktion, bool $nur_verwaltung = false ): string {
	check_admin_referer( 'ekg_nl_' . $aktion );
	$liste = is_string( $_POST['liste'] ?? null ) ? sanitize_key( $_POST['liste'] ) : '';
	if ( $nur_verwaltung ? ! ekg_nl_verwaltet() || ! isset( ekg_nl_listen()[ $liste ] ) : ! ekg_nl_darf_abos( $liste ) ) {
		wp_die( 'Dafür haben Sie keine Berechtigung.' );
	}
	return $liste;
}

add_action( 'admin_post_ekg_nl_abo_weg', static function (): void {
	check_admin_referer( 'ekg_nl_abo_weg' );
	$abo = ekg_nl_abo( (int) ( $_POST['abo'] ?? 0 ) );
	if ( $abo && ! ekg_nl_darf_abos( $abo->liste ) ) {
		wp_die( 'Dafür haben Sie keine Berechtigung.' );
	}
	if ( $abo ) {
		ekg_nl_loeschen( $abo->id );
	}
	ekg_zurueck( 'ekg-newsletter-abos', 'nl_geloescht', $abo ? '&liste=' . rawurlencode( $abo->liste ) : '' );
} );

add_action( 'admin_post_ekg_nl_uebernehmen', static function (): void {
	$liste    = ekg_nl_liste_aus_post( 'uebernehmen', true );
	$text     = static fn( string $f ): string => is_string( $_POST[ $f ] ?? null ) ? wp_unslash( $_POST[ $f ] ) : '';
	$adressen = ekg_nl_adressen_aus( $text( 'adressen' ) );
	if ( ! $adressen || empty( $_POST['zustimmung'] ) ) {
		ekg_zurueck( 'ekg-newsletter-abos', 'nl_zustimmung_fehler', '&liste=' . rawurlencode( $liste ) );
	}
	[ $neu, $alt ] = ekg_nl_uebernehmen( $liste, $adressen, mb_substr( sanitize_text_field( $text( 'herkunft' ) ), 0, 120 ) );
	ekg_zurueck( 'ekg-newsletter-abos', 'nl_uebernommen', '&liste=' . rawurlencode( $liste ) . "&neu=$neu&alt=$alt" );
} );

add_action( 'admin_post_ekg_nl_csv', static function (): void {
	$liste = ekg_nl_liste_aus_post( 'csv' );
	nocache_headers();
	header( 'Content-Type: text/csv; charset=UTF-8' );
	header( 'Content-Disposition: attachment; filename="newsletter-' . $liste . '.csv"' );
	$aus = fopen( 'php://output', 'w' );
	fwrite( $aus, "\xEF\xBB\xBF" );
	fputcsv( $aus, array( 'E-Mail-Adresse', 'Eingetragen am', 'Bestätigt am', 'Herkunft' ), ';', '"', '' );
	$sicher = static fn( string $w ): string => preg_match( '/^[=+\-@\t\r]/', $w ) ? "'" . $w : $w;   // sonst liest Excel es als Formel
	foreach ( ekg_nl_abos( $liste, true ) as $a ) {
		fputcsv( $aus, array_map( $sicher, array( $a->d['mail'], wp_date( 'd.m.Y H:i', (int) $a->eingang ), $a->d['bestaetigt'] ? wp_date( 'd.m.Y H:i', (int) $a->d['bestaetigt'] ) : '', $a->d['herkunft'] ) ), ';', '"', '' );
	}
	exit;
} );

/* ---------- Listen ---------- */

function ekg_nl_listen_seite(): void {
	echo '<div class="wrap"><h1>Listen</h1>';
	ekg_admin_hinweis();
	$hinweise = get_transient( 'ekg_nl_hinweise_' . get_current_user_id() );
	if ( is_array( $hinweise ) ) {
		delete_transient( 'ekg_nl_hinweise_' . get_current_user_id() );
		echo '<div class="notice notice-warning"><ul style="list-style:disc;padding-left:1.5rem"><li>' . implode( '</li><li>', array_map( 'esc_html', $hinweise ) ) . '</li></ul></div>';
	}
	echo '<p>Jede Liste ist ein eigener Newsletter. Schreiben und versenden können nur die Personen, die hier zuständig sind. Die erste eingeschaltete Liste legt die Seite „Newsletter“ mit dem Formular und den Menüpunkt dazu an.</p>';
	$personen = get_users( array( 'orderby' => 'display_name', 'capability' => array( 'edit_posts' ) ) );
	$listen   = ekg_nl_listen();
	foreach ( $listen + array( '' => ekg_nl_vorgabe() ) as $slug => $l ) {
		$slug = (string) $slug;
		$k    = 'nl-' . ( $slug ?: 'neu' );
		$zahl = $slug ? ekg_nl_anzahl( $slug ) : 0;
		echo '<details' . ( ! $slug && $listen ? '' : ' open' ) . ' style="margin:1rem 0;padding:.4rem 1.2rem 1rem;background:#fff;border:1px solid #c3c4c7;max-width:60rem"><summary style="cursor:pointer"><h2 style="display:inline-block;margin:.8rem 0">' . esc_html( $slug ? $l['name'] : 'Neue Liste' ) . '</h2>' . ( $slug ? ' ' . ( ekg_nl_ist_aktiv( $l ) ? 'eingeschaltet' : 'ausgeschaltet' ) . ', ' . (int) $zahl . ' Abonnenten' : '' ) . '</summary>';
		echo ekg_nl_form( 'liste', array( 'liste' => $slug ) ) . '<table class="form-table">';
		$feld = static function ( string $name, string $titel, string $hilfe, string $typ = 'text', string $platz = '' ) use ( $k, $l ): void {
			printf( '<tr><th><label for="%1$s-%2$s">%3$s</label></th><td><input type="%4$s" class="regular-text" id="%1$s-%2$s" name="l[%2$s]" value="%5$s" placeholder="%6$s"%7$s>%8$s</td></tr>', esc_attr( $k ), esc_attr( $name ), esc_html( $titel ), esc_attr( $typ ), esc_attr( $l[ $name ] ), esc_attr( $platz ), 'name' === $name ? ' required' : '', $hilfe ? '<p class="description">' . esc_html( $hilfe ) . '</p>' : '' );
		};
		$feld( 'name', 'Name', 'Steht im Formular und unten in jeder Mail.' );
		printf( '<tr><th><label for="%1$s-text">Beschreibung</label></th><td><textarea class="large-text" rows="3" id="%1$s-text" name="l[text]">%2$s</textarea><p class="description">Worum geht es, und wie oft kommt der Newsletter?</p></td></tr><tr><th>Zuständig</th><td><fieldset><legend class="screen-reader-text">Zuständig</legend>', esc_attr( $k ), esc_textarea( $l['text'] ) );
		foreach ( $personen as $u ) {
			printf( '<label style="display:block;margin-bottom:.3rem"><input type="checkbox" name="l[personen][]" value="%d"%s> %s</label>', $u->ID, checked( in_array( $u->ID, array_map( 'intval', $l['personen'] ), true ), true, false ), esc_html( $u->display_name ) );
		}
		echo '<p class="description">Mehrere sind möglich. Alle Angekreuzten schreiben und versenden gleichberechtigt. Zur Auswahl stehen Konten, die Beiträge schreiben dürfen.</p></fieldset></td></tr>';
		$feld( 'absender_name', 'Absendername', 'Leer: der Name aus Gemeinde > Formulare & Mail.' );
		$feld( 'absender_mail', 'Absenderadresse', 'Leer: die Adresse der Website. Eine andere muss es als Postfach bei der eigenen Domain geben, sonst landen die Mails im Spam.', 'email' );
		$feld( 'antwort', 'Antworten gehen an', 'Leer: an die Absenderadresse.', 'email' );
		printf( '<tr><th>Einschalten</th><td><label><input type="checkbox" name="l[aktiv]" value="1"%s> Der Newsletter lässt sich bestellen und verschicken</label></td></tr></table><p><button class="button button-primary">%s</button></p></form>', checked( $l['aktiv'], true, false ), $slug ? 'Speichern' : 'Liste anlegen' );
		if ( $slug ) {
			echo ekg_nl_form( 'liste_weg', array( 'liste' => $slug ), ' data-frage="' . esc_attr( '„' . $l['name'] . '“ mit allen Abonnenten (' . $zahl . ') und allen Ausgaben endgültig löschen?' ) . '"' ) . '<p><button class="button-link" style="color:#b32d2e">Liste mit Abonnenten und Ausgaben löschen</button></p></form>';
		}
		echo '</details>';
	}
	echo '<h2>Tempo</h2>' . ekg_nl_form( 'tempo', array() ) . '<p><label for="nl-tempo">Höchstens</label> <input type="number" min="1" max="5000" class="small-text" id="nl-tempo" name="pro_stunde" value="' . (int) ekg_nl_pro_stunde() . '"> Newsletter-Mails je Stunde <button class="button">Speichern</button></p><p class="description">Mailanbieter begrenzen, wie viele Mails ein Postfach je Stunde verschicken darf. Bei großen Listen geht der Rest in den nächsten Stunden hinaus.</p></form></div>';
	wp_print_inline_script_tag( "document.querySelectorAll( 'form[data-frage]' ).forEach( ( f ) => f.addEventListener( 'submit', ( e ) => { if ( ! window.confirm( f.dataset.frage ) ) { e.preventDefault(); } } ) );" );
}

add_action( 'admin_post_ekg_nl_liste', static function (): void {
	check_admin_referer( 'ekg_nl_liste' );
	if ( ! ekg_nl_verwaltet() ) {
		wp_die( 'Dafür haben Sie keine Berechtigung.' );
	}
	$listen = ekg_nl_listen();
	$slug   = is_string( $_POST['liste'] ?? null ) ? sanitize_key( $_POST['liste'] ) : '';
	$fehler = array();
	$neu    = ekg_nl_liste_lesen( (array) wp_unslash( $_POST['l'] ?? array() ), $fehler );
	if ( '' === $neu['name'] ) {
		$neu['name'] = $listen[ $slug ]['name'] ?? 'Newsletter';
	}
	if ( ! isset( $listen[ $slug ] ) ) {
		$basis = substr( sanitize_key( sanitize_title( $neu['name'] ) ), 0, 40 ) ?: 'newsletter';
		$basis = 'alle' === $basis || ctype_digit( $basis ) ? 'liste-' . $basis : $basis;
		for ( $slug = $basis, $i = 2; isset( $listen[ $slug ] ); ++$i ) {
			$slug = $basis . '-' . $i;
		}
	}
	$listen[ $slug ] = $neu;
	update_option( EKG_NL_LISTEN, $listen );
	if ( $fehler ) {
		set_transient( 'ekg_nl_hinweise_' . get_current_user_id(), $fehler, 300 );
	}
	ekg_zurueck( 'ekg-newsletter-listen', $fehler ? 'nl_eingabe_fehler' : 'gespeichert' );
} );

add_action( 'admin_post_ekg_nl_liste_weg', static function (): void {
	global $wpdb;
	$liste  = ekg_nl_liste_aus_post( 'liste_weg', true );
	$listen = ekg_nl_listen();
	foreach ( get_posts( array( 'post_type' => 'ekg_ausgabe', 'post_status' => array( 'private', 'trash' ), 'numberposts' => -1, 'fields' => 'ids', 'meta_key' => EKG_NL_LISTE, 'meta_value' => $liste ) ) as $id ) {
		wp_delete_post( $id, true );
	}
	$wpdb->delete( ekg_nl_tabelle(), array( 'liste' => $liste ) );
	unset( $listen[ $liste ] );
	update_option( EKG_NL_LISTEN, $listen );
	ekg_zurueck( 'ekg-newsletter-listen', 'nl_liste_weg' );
} );

add_action( 'admin_post_ekg_nl_tempo', static function (): void {
	check_admin_referer( 'ekg_nl_tempo' );
	if ( ! ekg_nl_verwaltet() ) {
		wp_die( 'Dafür haben Sie keine Berechtigung.' );
	}
	update_option( 'ekg_newsletter_pro_stunde', min( 5000, max( 1, (int) ( $_POST['pro_stunde'] ?? EKG_NL_PRO_STUNDE ) ) ), false );
	ekg_zurueck( 'ekg-newsletter-listen' );
} );
