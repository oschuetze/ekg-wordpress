<?php
/**
 * Anmeldungen einrichten: Vorlagen anlegen und Termine damit verknüpfen. Freischalten muss immer ein Mensch.
 *
 * Wer sich angemeldet hat, ist hier tabu. Aus den Anmeldungen selbst kommen nur Summen aus ekg_anm_stand() und die Auskunft, ob es
 * welche gibt. Auch Mailadressen, Konto und die Personen mit Zugriff auf die Liste gibt dieses Plugin nicht an Claude weiter.
 */
defined( 'ABSPATH' ) || exit;

function ekg_claude_mit_anmeldung(): bool {
	return function_exists( 'ekg_anm_konfig_lesen' ) && function_exists( 'ekg_anm_stand' );
}

function ekg_claude_arten_anmeldung(): array {
	if ( ! ekg_claude_mit_anmeldung() ) {
		return array();
	}
	$zeigen = static fn( string $feld, $wert ): string => is_array( $wert ) ? implode( "\n", ekg_claude_konfig_zeilen( $wert, is_admin() ) ) : (string) $wert;
	return array(
		'vorlage'   => array(
			'name'      => 'Vorlage für Anmeldungen',
			'felder'    => array( 'name' => 'Name', 'einstellungen' => 'Einstellungen' ),
			'darf'      => static fn( int $id ): bool => current_user_can( 'edit_posts' ),
			'zeigen'    => $zeigen,
			'lesen'     => static fn( int $id ): array => array( 'name' => '', 'einstellungen' => null ),
			'schreiben' => static function ( int $id, array $neu ): string {
				if ( ekg_claude_vorlage( $neu['name'] ) ) {
					return 'Eine Vorlage „' . $neu['name'] . '“ gibt es inzwischen schon. Bitte den Vorschlag verwerfen oder die vorhandene Vorlage zuerst umbenennen.';
				}
				ekg_anm_vorlage_speichern( $neu['name'], $neu['einstellungen'] );
				return '';
			},
			'danach'    => 'Die Vorlage steht danach unter „Anmeldungen > Vorlagen“ und lässt sich dort anpassen.',
		),
		'anmeldung' => array(
			'name'      => 'Anmeldung zum Termin',
			'typen'     => array( 'veranstaltung' ),
			'felder'    => array( 'einstellungen' => 'Einstellungen' ),
			'darf'      => 'ekg_anm_darf_einrichten',
			'zeigen'    => $zeigen,
			'lesen'     => static fn( int $id ): array => array( 'einstellungen' => ekg_anm_konfig( $id ) ),
			'schreiben' => static function ( int $id, array $neu ): string {
				$fehler = ekg_claude_anmeldung_gesperrt( $id );
				if ( $fehler ) {
					return $fehler;
				}
				$k = array( 'aktiv' => false ) + $neu['einstellungen'];
				if ( ! $k['personen'] && ! current_user_can( 'manage_options' ) ) {
					$k['personen'] = array( get_current_user_id() );   // wie beim Einrichten von Hand: Jemand muss die Liste sehen
				}
				update_post_meta( $id, EKG_ANM_META, wp_slash( $k ) );
				return '';
			},
			'danach'    => 'Das Formular ist damit noch nicht auf der Website. Freischalten muss es ein Mensch, unter „Anmeldungen“ beim Termin.',
		),
	);
}

/** Läuft schon eine Anmeldung, ändert Claude daran nichts. */
function ekg_claude_anmeldung_gesperrt( int $termin ): string {
	$k = ekg_anm_konfig( $termin );
	return $k && ( $k['aktiv'] || ekg_anm_vorhanden( $termin ) ) ? 'Für diesen Termin läuft schon eine Anmeldung. Ihre Einstellungen ändert ein Mensch unter „Anmeldungen“.' : '';
}

/** Vorlage nach Name, ohne auf Groß und Klein zu achten. Auf Wunsch auch aus den eigenen offenen Vorschlägen. */
function ekg_claude_vorlage( string $name, bool $auch_offene = false ): ?array {
	$gleich = static fn( string $n ): bool => mb_strtolower( trim( $n ) ) === mb_strtolower( trim( $name ) );
	foreach ( ekg_anm_vorlagen() as $v ) {
		if ( $gleich( $v['name'] ) ) {
			return $v['konfig'];
		}
	}
	foreach ( $auch_offene ? ekg_claude_vorschlaege( 'vorlage' ) : array() as $v ) {
		if ( get_current_user_id() === $v['autor'] && $gleich( $v['ziele'][0]['neu']['name'] ) ) {
			return $v['ziele'][0]['neu']['einstellungen'];
		}
	}
	return null;
}

/** Einstellungen zum Lesen. $intern nur in der Verwaltung: Mailadressen, Konto und wer die Liste sieht. @return string[] */
function ekg_claude_konfig_zeilen( array $k, bool $intern ): array {
	$k     = array_merge( ekg_anm_vorgabe(), $k );
	$wann  = static fn( string $w ): string => ekg_datum_text( $w, 'j. F Y' ) . ', ' . ekg_uhr( substr( $w, 11, 5 ) ) . ' Uhr';
	$z     = array_filter( array(
		$k['beginn'] ? 'Anmeldung ab: ' . $wann( $k['beginn'] ) : '',
		$k['ende'] ? 'Anmeldung bis: ' . $wann( $k['ende'] ) : '',
		'Plätze: ' . ( $k['plaetze'] ?: 'unbegrenzt' ) . ( $k['plaetze'] ? ( $k['frei_zeigen'] ? ', freie Plätze stehen auf der Seite' : ', freie Plätze stehen nicht auf der Seite' ) : '' ),
		'Wer nimmt teil: ' . array( 'selbst' => 'nur die Person, die sich anmeldet', 'weitere' => 'die anmeldende Person und weitere', 'andere' => 'andere, zum Beispiel die Kinder' )[ $k['wer'] ] . ( 'selbst' === $k['wer'] ? '' : ', höchstens ' . $k['max_personen'] . ' je Anmeldung' ),
		'Warteliste: ' . array( 'aus' => 'keine', 'begrenzt' => 'höchstens ' . $k['warteliste_max'], 'unbegrenzt' => 'unbegrenzt' )[ $k['warteliste'] ] . ( 'aus' === $k['warteliste'] ? '' : ( 'auto' === $k['nachruecken'] ? ', rückt von selbst nach' : ', das Team lässt nachrücken' ) ),
		'Kosten: ' . ( ekg_anm_preis_text( $k ) ?: 'keine' ),
	) );
	foreach ( ekg_anm_felder( $k ) as $f ) {
		$z[] = 'Frage: ' . $f['name'] . ' (' . implode( ', ', array_filter( array(
			ekg_anm_feldarten()[ $f['art'] ],
			'person' === $f['je'] ? 'je Person' : 'einmal je Anmeldung',
			$f['pflicht'] ? 'Pflicht' : 'freiwillig',
			empty( $f['gesundheit'] ) ? '' : 'Gesundheitsangabe',
			$f['optionen'] ? 'Antworten: ' . implode( ' / ', $f['optionen'] ) : '',
			null === $f['min'] ? '' : 'mindestens ' . $f['min'],
			null === $f['max'] ? '' : 'höchstens ' . $f['max'],
		) ) ) . ')';
	}
	$z[] = 'Hinweis über dem Formular: ' . ( $k['hinweis'] ?: 'keiner' );
	$z[] = 'Erinnerung: ' . ( $k['erinnern_tage'] ? $k['erinnern_tage'] . ' Tage vorher' : 'keine' ) . '. Löschen: ' . $k['loeschen_wochen'] . ' Wochen nach dem Termin';
	foreach ( $k['mails'] as $art => $m ) {
		$z[] = 'Eigener Mailtext „' . ( ekg_anm_mailarten()[ $art ][0] ?? $art ) . '“: ' . $m['betreff'] . "\n" . $m['text'];
	}
	if ( $intern ) {
		$z[] = 'Ansprechperson: ' . ( $k['kontakt'] ?: 'keine' );
		$z[] = 'Zugriff auf die Liste: ' . ( implode( ', ', array_filter( array_map( static fn( int $id ): string => get_userdata( $id )->display_name ?? '', $k['personen'] ) ) ) ?: 'noch niemand eingetragen' );
		foreach ( array( 'konto' => 'Konto', 'antwort' => 'Antworten an', 'team_mail' => 'Nachricht an das Team' ) as $feld => $name ) {
			if ( $k[ $feld ] ) {
				$z[] = $name . ': ' . str_replace( "\n", ', ', $k[ $feld ] );
			}
		}
	}
	return array_values( $z );
}

/** Nur Zahlen, nie Namen oder Angaben. */
function ekg_claude_anmeldung_zahlen( int $termin ): string {
	$k = ekg_anm_konfig( $termin );
	$s = ekg_anm_stand( $termin );
	return array( 'aus' => 'nicht freigeschaltet', 'abgesagt' => 'Termin abgesagt', 'noch_nicht' => 'öffnet erst noch', 'vorbei' => 'geschlossen', 'offen' => 'offen', 'warteliste' => 'offen, nur noch Warteliste', 'voll' => 'voll' )[ ekg_anm_lage( $termin, $k, $s ) ]
		. ', ' . (int) $s['angemeldet'] . ( $k['plaetze'] ? ' von ' . $k['plaetze'] : '' ) . ' angemeldet' . ( $s['warteliste'] ? ', ' . (int) $s['warteliste'] . ' auf der Warteliste' : '' );
}

function ekg_claude_werkzeuge_anmeldung(): array {
	if ( ! ekg_claude_mit_anmeldung() ) {
		return array();
	}
	$zahl   = static fn( int $von, int $bis, string $text ): array => array( 'type' => 'integer', 'minimum' => $von, 'maximum' => $bis, 'description' => $text );
	$text   = static fn( int $laenge, string $was ): array => array( 'type' => 'string', 'maxLength' => $laenge, 'description' => $was );
	$zeit   = array( 'type' => 'string', 'pattern' => '^(\d{4}-\d{2}-\d{2}T\d{2}:\d{2})?$' );
	$gemein = array(
		'plaetze' => $zahl( 0, 9999, '0 = unbegrenzt' ),
		'preis'   => $text( 12, 'In Euro, zum Beispiel 12,50. Leer = kostenlos' ),
		'hinweis' => $text( 2000, 'Steht über dem Formular' ),
		'kontakt' => $text( 200, 'Ansprechperson, steht auf der Seite und in den Mails. Nur eintragen, was zur Veröffentlichung bestimmt ist' ),
	);
	$mails  = array_map( static fn( array $m ): array => array( 'type' => 'object', 'additionalProperties' => false, 'description' => 'Anlass: ' . $m[0], 'properties' => array( 'betreff' => array( 'type' => 'string', 'maxLength' => 200 ), 'text' => array( 'type' => 'string', 'maxLength' => 5000 ) ) ), ekg_anm_mailarten() );
	return array(
		'anmeldungen_ueberblick' => array(
			'titel'   => 'Anmeldungen: Vorlagen und Zahlen',
			'text'    => 'Alle Vorlagen für Anmeldeformulare mit ihren Einstellungen, dazu Termine mit Anmeldung und wie viele Personen angemeldet sind. Wer sich angemeldet hat und was dort angegeben wurde, ist nicht zugänglich.',
			'angaben' => array(),
			'pflicht' => array(),
			'liest'   => true,
			'tun'     => 'ekg_claude_anmeldungen',
		),
		'anmeldevorlage_anlegen' => array(
			'titel'   => 'Vorlage für Anmeldungen vorschlagen',
			'text'    => 'Schlägt eine neue Vorlage für ein Anmeldeformular vor. Name und E-Mail-Adresse fragt das Formular immer ab, sie gehören nicht in „fragen“. Nur fragen, was wirklich nötig ist. Konto, Absender, Mailadressen, Einwilligungstexte und wer die Liste sieht, trägt danach ein Mensch ein. Vorhandene Vorlagen ändert nur ein Mensch.',
			'angaben' => array(
				'name'            => array( 'type' => 'string', 'minLength' => 2, 'maxLength' => 100, 'description' => 'Name der neuen Vorlage' ),
				'wie'             => $text( 100, 'Name einer vorhandenen Vorlage, von der alles übernommen wird, was hier nicht angegeben ist' ),
				'fragen'          => array( 'type' => 'array', 'maxItems' => 30, 'description' => 'Alle Fragen in ihrer Reihenfolge. Ersetzt die Fragen aus „wie“', 'items' => array( 'type' => 'object', 'additionalProperties' => false, 'required' => array( 'name', 'art' ), 'properties' => array(
					'name'       => array( 'type' => 'string', 'minLength' => 1, 'maxLength' => 200, 'description' => 'Die Frage' ),
					'art'        => array( 'type' => 'string', 'enum' => array_keys( ekg_anm_feldarten() ) ),
					'je'         => array( 'type' => 'string', 'enum' => array( 'person', 'anmeldung' ), 'description' => 'je Person oder einmal je Anmeldung. Ohne Angabe: anmeldung' ),
					'pflicht'    => array( 'type' => 'boolean' ),
					'gesundheit' => array( 'type' => 'boolean', 'description' => 'Immer ja bei Allergien, Unverträglichkeiten, Medikamenten, Krankheiten und Behinderungen. Die Antwort ist dann freiwillig und braucht eine eigene Einwilligung.' ),
					'antworten'  => array( 'type' => 'array', 'maxItems' => 40, 'items' => array( 'type' => 'string', 'minLength' => 1, 'maxLength' => 200 ), 'description' => 'Nur bei art=auswahl, mindestens zwei' ),
					'min'        => array( 'type' => 'integer', 'description' => 'Nur bei Zahl (Wert) und Geburtsdatum (Alter)' ),
					'max'        => array( 'type' => 'integer' ),
				) ) ),
				'frei_zeigen'     => array( 'type' => 'boolean', 'description' => 'Freie Plätze auf der Seite zeigen' ),
				'wer'             => array( 'type' => 'string', 'enum' => array( 'selbst', 'weitere', 'andere' ), 'description' => 'selbst = nur die anmeldende Person, weitere = sie und weitere, andere = zum Beispiel die Kinder' ),
				'max_personen'    => $zahl( 1, 30, 'Höchstens je Anmeldung' ),
				'preis_weitere'   => $text( 12, 'In Euro für jede weitere Person. Leer = wie die erste' ),
				'warteliste'      => array( 'type' => 'string', 'enum' => array( 'aus', 'begrenzt', 'unbegrenzt' ) ),
				'warteliste_max'  => $zahl( 1, 9999, 'Nur bei „begrenzt“' ),
				'nachruecken'     => array( 'type' => 'string', 'enum' => array( 'auto', 'hand' ) ),
				'erinnern_tage'   => $zahl( 0, 30, 'Erinnerungsmail so viele Tage vorher, 0 = keine' ),
				'loeschen_wochen' => $zahl( 0, 52, 'Angaben so viele Wochen nach dem Termin löschen' ),
				'mails'           => array( 'type' => 'object', 'additionalProperties' => false, 'properties' => $mails, 'description' => 'Nur wenn ein Text vom üblichen abweichen soll. Platzhalter: {name} {termin} {zeit} {ort} {personen} {zahlung} {abmeldelink} {kontakt} {gemeinde}' ),
				'notiz'           => ekg_claude_notiz_schema(),
			) + $gemein,
			'pflicht' => array( 'name', 'notiz' ),
			'liest'   => false,
			'tun'     => 'ekg_claude_vorlage_anlegen',
		),
		'anmeldung_einrichten'   => array(
			'titel'   => 'Termin mit einer Anmeldevorlage verknüpfen',
			'text'    => 'Richtet bei einem Termin die Anmeldung nach einer Vorlage ein. Das Formular erscheint erst, wenn ein Mensch es freischaltet. Der Termin bekommt eine eigene Kopie der Vorlage, spätere Änderungen an der Vorlage wirken dort nicht. Läuft die Anmeldung schon, geht es nicht mehr.',
			'angaben' => array(
				'id'      => array( 'type' => 'integer', 'description' => 'Nummer des Termins, auch direkt nach inhalt_anlegen' ),
				'vorlage' => array( 'type' => 'string', 'minLength' => 1, 'maxLength' => 100, 'description' => 'Name aus anmeldungen_ueberblick, auch eine eben selbst vorgeschlagene' ),
				'beginn'  => $zeit + array( 'description' => 'Anmeldung ab, JJJJ-MM-TTThh:mm. Leer = sobald freigeschaltet' ),
				'ende'    => $zeit + array( 'description' => 'Anmeldung bis, JJJJ-MM-TTThh:mm. Leer = bis der Termin beginnt' ),
				'notiz'   => ekg_claude_notiz_schema(),
			) + array_map( static fn( array $s ): array => array( 'description' => 'Nur wenn anders als in der Vorlage. ' . $s['description'] ) + $s, $gemein ),
			'pflicht' => array( 'id', 'vorlage', 'notiz' ),
			'liest'   => false,
			'tun'     => 'ekg_claude_anmeldung_einrichten',
		),
	);
}

function ekg_claude_anmeldungen(): string {
	$z = array( '## Vorlagen' );
	foreach ( ekg_anm_vorlagen() as $v ) {
		$z[] = "\n### " . $v['name'] . "\n- " . implode( "\n- ", ekg_claude_konfig_zeilen( $v['konfig'], false ) );
	}
	foreach ( ekg_claude_vorschlaege( 'vorlage' ) as $v ) {
		if ( get_current_user_id() === $v['autor'] ) {
			$neu = $v['ziele'][0]['neu'];
			$z[] = "\n### " . $neu['name'] . " (eigener Vorschlag, wartet auf Freigabe)\n- " . implode( "\n- ", ekg_claude_konfig_zeilen( $neu['einstellungen'], false ) );
		}
	}
	if ( 1 === count( $z ) ) {
		$z[] = 'Noch keine.';
	}
	$z[]     = "\n## Termine mit Anmeldung";
	$termine = array_filter( get_posts( array( 'post_type' => 'veranstaltung', 'post_status' => array( 'publish', 'future', 'draft', 'pending' ), 'numberposts' => 60, 'meta_key' => 'ekg_beginn', 'orderby' => 'meta_value', 'order' => 'DESC', 'meta_query' => array( array( 'key' => EKG_ANM_META, 'compare' => 'EXISTS' ) ) ) ),
		static fn( WP_Post $p ): bool => ekg_claude_lesbar( $p ) && ! ekg_aenderung_original( $p->ID ) && current_user_can( 'edit_post', $p->ID ) && null !== ekg_anm_konfig( $p->ID ) );
	foreach ( $termine as $p ) {
		$z[] = '- ' . ekg_datum_text( (string) get_post_meta( $p->ID, 'ekg_beginn', true ) ) . ': ' . ekg_claude_zeile( $p, ekg_claude_anmeldung_zahlen( $p->ID ) );
	}
	return implode( "\n", $termine ? $z : array( ...$z, 'Keine.' ) );
}

/** Übernimmt Angaben von Claude in Einstellungen, geprüft mit denselben Regeln wie das Formular in der Verwaltung. */
function ekg_claude_konfig( array $k, array $a ): array {
	$ein = array_intersect_key( $a, array_flip( array( 'beginn', 'ende', 'plaetze', 'frei_zeigen', 'wer', 'max_personen', 'preis', 'preis_weitere', 'warteliste', 'warteliste_max', 'nachruecken', 'hinweis', 'kontakt', 'erinnern_tage', 'loeschen_wochen', 'mails' ) ) );
	$ein = array_map( static fn( $wert ) => is_int( $wert ) ? (string) $wert : $wert, $ein );
	if ( isset( $a['fragen'] ) ) {
		$ein['felder'] = array_map( static fn( array $f ): array => array( 'optionen' => implode( "\n", $f['antworten'] ?? array() ) ) + $f, $a['fragen'] );
	}
	$fehler  = array();
	$gelesen = ekg_anm_konfig_lesen( $ein, array(), false, $fehler );
	if ( $fehler ) {
		throw new EKG_Claude_Fehler( implode( ' ', array_unique( $fehler ) ) );
	}
	$neu          = array_intersect_key( $gelesen, $ein );
	$neu['mails'] = ( $neu['mails'] ?? array() ) + $k['mails'];
	return array_merge( $k, $neu );
}

function ekg_claude_vorlage_anlegen( array $a ): string {
	$name = trim( sanitize_text_field( $a['name'] ) );
	if ( '' === $name || ekg_claude_vorlage( $name ) ) {
		throw new EKG_Claude_Fehler( '' === $name ? 'Es fehlt der Name.' : "Eine Vorlage „{$name}“ gibt es schon. Bitte einen anderen Namen wählen, vorhandene Vorlagen ändert ein Mensch unter „Anmeldungen > Vorlagen“." );
	}
	$basis = isset( $a['wie'] ) && '' !== trim( $a['wie'] ) ? ekg_claude_vorlage( $a['wie'], true ) : array();
	if ( null === $basis ) {
		throw new EKG_Claude_Fehler( 'Die Vorlage aus „wie“ gibt es nicht. Vorhandene stehen in anmeldungen_ueberblick.' );
	}
	$k  = ekg_claude_konfig( ekg_anm_frisch( $basis ), $a );
	$alt = array_filter( ekg_claude_vorschlaege( 'vorlage' ), static fn( array $v ): bool => get_current_user_id() === $v['autor'] && mb_strtolower( $v['ziele'][0]['neu']['name'] ) === mb_strtolower( $name ) );
	[ $id ] = ekg_claude_vorschlagen( 'vorlage', array( 0 => array( 'name' => $name, 'einstellungen' => $k ) ), $a['notiz'] );
	foreach ( $alt as $v ) {
		wp_delete_post( $v['id'], true );
	}
	return "Eingereicht: Die Vorlage „{$name}“ steht unter „Zur Freigabe“. Mit anmeldung_einrichten lässt sie sich schon mit Terminen verknüpfen.\n- " . implode( "\n- ", ekg_claude_konfig_zeilen( $k, false ) )
		. "\nPrüfen und freigeben: " . ekg_claude_vorschlag_url( $id ) . "\nDer Link braucht eine Anmeldung an der Website.";
}

function ekg_claude_anmeldung_einrichten( array $a ): string {
	[ $p ] = ekg_claude_fassung( $a['id'] );
	if ( 'veranstaltung' !== $p->post_type ) {
		throw new EKG_Claude_Fehler( 'Eine Anmeldung gibt es nur bei Terminen.' );
	}
	$fehler = ekg_claude_anmeldung_gesperrt( $p->ID );
	if ( $fehler ) {
		throw new EKG_Claude_Fehler( $fehler );
	}
	$online = in_array( $p->post_status, array( 'publish', 'future' ), true );
	if ( ! $online && ekg_anm_konfig( $p->ID ) && empty( ( (array) get_post_meta( $p->ID, '_ekg_claude', true ) )['dazu']['anmeldung'] ) ) {
		throw new EKG_Claude_Fehler( 'An diesem Entwurf hat schon jemand die Anmeldung eingerichtet. Ihre Einstellungen ändert ein Mensch unter „Anmeldungen“.' );
	}
	$vorlage = ekg_claude_vorlage( $a['vorlage'], true );
	if ( null === $vorlage ) {
		throw new EKG_Claude_Fehler( 'Diese Vorlage gibt es nicht. Vorhandene stehen in anmeldungen_ueberblick, eine neue entsteht mit anmeldevorlage_anlegen.' );
	}
	$k = ekg_claude_konfig( ekg_anm_frisch( $vorlage ), $a );
	return ekg_claude_dazu( $p, 'anmeldung', array( 'einstellungen' => $k ), $a['notiz'] );
}
