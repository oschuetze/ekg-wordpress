<?php
/** Block „Anmeldung“ auf der Terminseite: Formular, Annahme, Abmeldung über den persönlichen Link. */
defined( 'ABSPATH' ) || exit;

/** Text der Lage für Besucherinnen und Besucher, leer wenn das Formular offen ist. */
function ekg_anm_lage_text( int $termin, array $k, string $lage ): string {
	$wann = static fn( string $w ): string => ekg_datum_text( $w, 'l, j. F Y' ) . ', ' . ekg_uhr( substr( $w, 11, 5 ) ) . "\u{a0}Uhr";
	return match ( $lage ) {
		'abgesagt'   => 'Die Veranstaltung fällt aus, eine Anmeldung ist nicht mehr möglich.',
		'vorbei'     => 'Die Anmeldung ist geschlossen.',
		'aus'        => 'Die Anmeldung ist zurzeit nicht möglich.',
		'noch_nicht' => 'Die Anmeldung öffnet am ' . $wann( $k['beginn'] ) . '.',
		'voll'       => 'Alle Plätze sind vergeben' . ( 'aus' === $k['warteliste'] ? '.' : ', auch die Warteliste ist voll.' ),
		default      => '',
	};
}

/* ---------- Eingaben lesen ---------- */

/** Prüft eine Antwort. Gibt den gesäuberten Wert zurück, $fehler bekommt bei Bedarf einen Text. */
function ekg_anm_antwort( array $f, $roh, string $stichtag, string &$fehler ): string {
	$roh  = is_string( $roh ) ? $roh : '';
	$wert = 'mehrzeilig' === $f['art'] ? trim( sanitize_textarea_field( $roh ) ) : trim( sanitize_text_field( $roh ) );
	$wert = mb_substr( $wert, 0, 'mehrzeilig' === $f['art'] ? 2000 : 200 );
	if ( 'haken' === $f['art'] ) {
		$wert = '' !== $wert ? 'ja' : '';
	}
	if ( '' === $wert ) {
		$fehler = $f['pflicht'] ? ( 'haken' === $f['art'] ? 'Bitte bestätigen: ' : 'Bitte ausfüllen: ' ) . $f['name'] : '';
		return '';
	}
	switch ( $f['art'] ) {
		case 'mail':
			$fehler = is_email( $wert ) ? '' : $f['name'] . ': Bitte eine gültige E-Mail-Adresse angeben.';
			break;
		case 'telefon':
			$fehler = preg_match( '~^\+?[\d\s()/.-]{5,30}$~', $wert ) ? '' : $f['name'] . ': Bitte eine gültige Telefonnummer angeben.';
			break;
		case 'auswahl':
			$fehler = in_array( $wert, $f['optionen'], true ) ? '' : $f['name'] . ': Bitte eine der Antworten wählen.';
			break;
		case 'zahl':
			$grenze = ( null !== $f['min'] ? ' ab ' . $f['min'] : '' ) . ( null !== $f['max'] ? ' bis ' . $f['max'] : '' );
			$fehler = preg_match( '/^-?\d{1,9}$/', $wert ) && ( null === $f['min'] || (int) $wert >= $f['min'] ) && ( null === $f['max'] || (int) $wert <= $f['max'] ) ? '' : $f['name'] . ': Bitte eine ganze Zahl' . $grenze . ' angeben.';
			break;
		case 'datum':
		case 'geburtsdatum':
			// Ohne Datumsauswahl im Browser tippen viele 24.12.2016.
			$wert = preg_match( '/^(\d{1,2})\.(\d{1,2})\.(\d{4})$/', $wert, $t ) ? sprintf( '%s-%02d-%02d', $t[3], $t[2], $t[1] ) : $wert;
			if ( ! ekg_datum( $wert ) ) {
				$fehler = $f['name'] . ': Bitte ein gültiges Datum angeben, zum Beispiel 24.12.2016.';
			} elseif ( 'geburtsdatum' === $f['art'] ) {
				$alter  = $wert > ekg_heute() ? -1 : ( new DateTimeImmutable( $wert ) )->diff( new DateTimeImmutable( $stichtag ) )->y;
				$fehler = $alter < 0 ? $f['name'] . ': Das Datum liegt in der Zukunft.' : ( ( null !== $f['min'] && $alter < $f['min'] ) || ( null !== $f['max'] && $alter > $f['max'] ) ? $f['name'] . ': Die Veranstaltung ist für ein Alter ' . ekg_anm_alter_text( $f ) . '.' : '' );
			}
			break;
	}
	return $wert;
}

function ekg_anm_alter_text( array $f ): string {
	return match ( true ) {
		null !== $f['min'] && null !== $f['max'] => 'von ' . $f['min'] . ' bis ' . $f['max'] . ' Jahren',
		null !== $f['min']                       => 'ab ' . $f['min'] . ' Jahren',
		null !== $f['max']                       => 'bis ' . $f['max'] . ' Jahre',
		default                                  => '',
	};
}

function ekg_anm_name_pruefen( string $name, string $leer ): string {
	if ( mb_strlen( $name ) < 2 ) {
		return $leer;
	}
	return preg_match( '~https?:|www\.|//|[<>{}]|\.[a-z]{2,}/~i', $name ) || mb_strlen( $name ) > 80 ? 'Bitte nur den Namen eintragen, ohne Link oder Sonderzeichen.' : '';
}

/** Liest das Formular. Schlüssel der Fehler sind die Kennungen der Eingabefelder. */
function ekg_anm_eingaben( array $p, int $termin, array $k ): array {
	$stichtag = substr( ekg_anm_zeitraum( $termin )['beginn'], 0, 10 ) ?: ekg_heute();
	$w        = array( 'name' => trim( sanitize_text_field( is_string( $p['name'] ?? null ) ? $p['name'] : '' ) ), 'mail' => trim( sanitize_text_field( is_string( $p['mail'] ?? null ) ? $p['mail'] : '' ) ), 'felder' => array(), 'personen' => array() );
	$fehler   = array_filter( array( 'name' => ekg_anm_name_pruefen( $w['name'], 'Bitte geben Sie Ihren Namen an.' ), 'mail' => is_email( $w['mail'] ) ? '' : 'Bitte geben Sie eine gültige E-Mail-Adresse an.' ) );
	$lesen    = static function ( array $felder, $roh, string $vor, string $wem ) use ( $stichtag, &$fehler ): array {
		$aus = array();
		foreach ( $felder as $f ) {
			$text = '';
			$aus[ $f['key'] ] = ekg_anm_antwort( $f, is_array( $roh ) ? ( $roh[ $f['key'] ] ?? '' ) : '', $stichtag, $text );
			if ( $text ) {
				$fehler[ $vor . $f['key'] ] = $wem . $text;
			}
		}
		return $aus;
	};
	$je_person   = ekg_anm_felder( $k, 'person' );
	$roh         = is_array( $p['personen'] ?? null ) ? $p['personen'] : array();
	ksort( $roh );
	$roh         = array_slice( array_values( $roh ), 0, 'selbst' === $k['wer'] ? 1 : $k['max_personen'] );
	$nr          = 0;
	foreach ( $roh ?: array( array() ) as $i => $person ) {
		$person = is_array( $person ) ? $person : array();
		$name   = trim( sanitize_text_field( is_string( $person['name'] ?? null ) ? $person['name'] : '' ) );
		$leer   = '' === $name && ! array_filter( (array) ( $person['felder'] ?? array() ) );
		if ( $i > 0 && $leer ) {
			continue;   // ein ungenutzter Platz für eine weitere Person
		}
		$selbst = 'andere' !== $k['wer'] && 0 === $i;
		$wem    = 'selbst' === $k['wer'] || 1 === $k['max_personen'] ? '' : 'Person ' . ( $nr + 1 ) . ': ';
		if ( $selbst ) {
			$name = $w['name'];
		} elseif ( $f = ekg_anm_name_pruefen( $name, 'Bitte den Namen angeben.' ) ) {
			$fehler[ 'p' . $nr . '-name' ] = $wem . $f;
		}
		$w['personen'][] = array( 'name' => $name, 'felder' => $lesen( $je_person, $person['felder'] ?? array(), 'p' . $nr . '-', $wem ) );
		++$nr;
	}
	$w['felder'] = $lesen( ekg_anm_felder( $k, 'anmeldung' ), $p['felder'] ?? array(), 'f-', '' );
	if ( ekg_anm_gesundheit_felder( $k ) ) {
		$beantwortet = ekg_anm_gesundheit_beantwortet( $k, $w );
		if ( ! empty( $p['gesundheit'] ) ) {
			// Der Wortlaut gehört zum Nachweis, denn der Text in den Einstellungen kann sich später ändern.
			$w['gesundheit'] = array( 'text' => $k['einwilligung_gesundheit'], 'felder' => $beantwortet );
		} elseif ( $beantwortet ) {
			$fehler['gesundheit'] = 'Bitte willigen Sie in das Speichern der Gesundheitsangaben ein oder lassen Sie diese Felder leer.';
		}
	}
	if ( empty( $p['einwilligung'] ) ) {
		$fehler['einwilligung'] = 'Bitte bestätigen Sie den Hinweis zum Datenschutz.';
	}
	return array( $w, $fehler );
}

/* ---------- Annahme ---------- */

add_action( 'template_redirect', static function (): void {
	if ( ! is_singular( 'veranstaltung' ) ) {
		return;
	}
	$termin = (int) get_queried_object_id();
	if ( isset( $_GET['abmelden'] ) ) {
		// Der Link ist persönlich: nicht zwischenspeichern, nicht an andere Seiten weitergeben, nicht in Suchmaschinen.
		nocache_headers();
		header( 'Referrer-Policy: no-referrer' );
		header( 'X-Robots-Tag: noindex' );
	}
	if ( 'POST' !== ( $_SERVER['REQUEST_METHOD'] ?? '' ) ) {
		return;
	}
	if ( isset( $_POST['ekg_abmelden'] ) && is_string( $_POST['ekg_abmelden'] ) ) {
		ekg_anm_abmelden( $termin, $_POST['ekg_abmelden'] );
	} elseif ( isset( $_POST['ekg_anm'] ) && is_array( $_POST['ekg_anm'] ) ) {
		ekg_anm_annehmen( $termin, wp_unslash( $_POST ) );
	}
}, 5 );

function ekg_anm_weiter( int $termin, string $ergebnis ): void {
	wp_safe_redirect( add_query_arg( 'anmeldung', $ergebnis, get_permalink( $termin ) ) . '#anmeldung' );
	exit;
}

function ekg_anm_annehmen( int $termin, array $p ): void {
	$k = ekg_anm_konfig( $termin );
	if ( ! $k || 'publish' !== get_post_status( $termin ) || post_password_required( $termin ) ) {
		return;
	}
	[ $w, $fehler ] = ekg_anm_eingaben( $p['ekg_anm'], $termin, $k );
	if ( isset( $p['ekg_mehr'] ) ) {   // Knopf „Weitere Person“ ohne JavaScript
		$w['personen'][] = array( 'name' => '', 'felder' => array() );
		$w['personen']   = array_slice( $w['personen'], 0, $k['max_personen'] );
		$GLOBALS['ekg_anm_stand'] = array( 'werte' => $w, 'fehler' => array() );
		return;
	}
	if ( ! empty( $p['ekg_webseite'] ) ) {
		ekg_anm_weiter( $termin, 'ok' );   // verstecktes Feld ausgefüllt: ein Programm
	}
	$alter = ekg_kontakt_alter( is_string( $p['ekg_siegel'] ?? null ) ? $p['ekg_siegel'] : '', 'anmeldung-' . $termin );
	if ( ! $fehler && ( null === $alter || $alter > DAY_IN_SECONDS || $alter < EKG_KONTAKT_MINDESTZEIT ) ) {
		$fehler['allgemein'] = 'Das Formular war abgelaufen oder ging zu schnell hinaus. Bitte senden Sie es noch einmal ab.';
	}
	if ( ! $fehler && ekg_kontakt_grenze_erreicht( 'anm', 15 ) ) {
		$fehler['allgemein'] = 'Von Ihrem Anschluss kamen gerade viele Anmeldungen. Bitte versuchen Sie es in einer Stunde wieder.';
	}
	if ( ! $fehler ) {
		[ $lage, $id ] = ekg_anm_eintragen( $termin, $k, $w );
		if ( $id ) {
			$gut = ekg_anm_mail( $id, 'offen' === $lage ? 'bestaetigung' : 'warteliste' );
			ekg_anm_mail_team( $termin, 'offen' === $lage ? 'Neue Anmeldung' : 'Neuer Eintrag auf der Warteliste' );
			ekg_anm_weiter( $termin, ( 'offen' === $lage ? 'ok' : 'warteliste' ) . ( $gut ? '' : '-ohne-mail' ) );
		}
		$fehler['allgemein'] = match ( $lage ) {
			'doppelt' => 'Für diese Personen liegt mit dieser E-Mail-Adresse schon eine Anmeldung vor.',
			'belegt'  => 'Gerade melden sich sehr viele an. Ihre Anmeldung wurde noch nicht gespeichert, bitte senden Sie sie noch einmal ab.',
			default   => ekg_anm_lage_text( $termin, $k, $lage ),
		};
	}
	$GLOBALS['ekg_anm_stand'] = array( 'werte' => $w, 'fehler' => $fehler );
}

function ekg_anm_abmelden( int $termin, string $token ): void {
	$z = ekg_anm_nach_token( $token );
	if ( ! $z || $z->termin !== $termin || ! in_array( $z->status, array( 'angemeldet', 'warteliste' ), true ) || ekg_anm_zu_spaet( $termin ) ) {
		return;   // die Seite zeigt dann, warum
	}
	if ( ekg_anm_status_setzen( $z->id, 'abgemeldet', 'abgemeldet', 'selbst abgemeldet' ) ) {
		ekg_anm_mail_team( $termin, 'Abmeldung' );
		ekg_anm_weiter( $termin, 'abgemeldet' );
	}
}

/** Nach dem (letzten) Beginn kann sich niemand mehr abmelden. */
function ekg_anm_zu_spaet( int $termin ): bool {
	$letzter = ekg_anm_zeitraum( $termin )['letzter'];
	return $letzter && ekg_anm_jetzt() >= $letzter;
}

/* ---------- Ausgabe ---------- */

function ekg_anm_abmelden_html( int $termin, string $token ): string {
	$z = ekg_anm_nach_token( $token );
	if ( ! $z || $z->termin !== $termin ) {
		return '<p class="hinweis schlecht" role="alert">Dieser Link gilt nicht mehr. Vielleicht wurde die Anmeldung schon gelöscht.</p>';
	}
	if ( ! in_array( $z->status, array( 'angemeldet', 'warteliste' ), true ) ) {
		return '<p class="hinweis gut" role="status">Diese Anmeldung ist bereits ' . ( 'abgemeldet' === $z->status ? 'abgemeldet' : 'storniert' ) . '.</p>';
	}
	if ( ekg_anm_zu_spaet( $termin ) ) {
		return '<p class="hinweis schlecht" role="alert">Der Termin hat schon begonnen, eine Abmeldung ist hier nicht mehr möglich.</p>';
	}
	return '<p>' . ( 'warteliste' === $z->status ? 'Auf der Warteliste' : 'Angemeldet' ) . ': <strong>' . esc_html( implode( ', ', array_column( $z->d['personen'], 'name' ) ) ) . '</strong></p><p>Möchten Sie die ganze Anmeldung zurücknehmen? Ihr Platz geht dann an andere.</p>'
		. '<form method="post" action="' . esc_url( get_permalink( $termin ) ) . '#anmeldung"><input type="hidden" name="ekg_abmelden" value="' . esc_attr( $token ) . '"><p class="knopf"><button class="btn" type="submit">Jetzt abmelden</button></p></form><p><a href="' . esc_url( get_permalink( $termin ) ) . '">Nein, angemeldet bleiben</a></p>';
}

function ekg_anm_ergebnis_html( string $ergebnis ): string {
	$ohne  = str_ends_with( $ergebnis, '-ohne-mail' );
	$texte = array(
		'ok'         => array( 'Vielen Dank, Sie sind angemeldet.', 'Wir haben Ihnen eine Bestätigung per E-Mail geschickt. Darin steht auch, wie Sie sich wieder abmelden können.' ),
		'warteliste' => array( 'Sie stehen auf der Warteliste.', 'Wird ein Platz frei, schreiben wir Ihnen. Eine E-Mail mit den Angaben ist unterwegs.' ),
		'abgemeldet' => array( 'Sie sind abgemeldet.', 'Danke, dass Sie Bescheid gegeben haben.' ),
	);
	$t = $texte[ str_replace( '-ohne-mail', '', $ergebnis ) ] ?? null;
	return $t ? '<p class="hinweis ' . ( $ohne ? 'schlecht' : 'gut' ) . '" role="status"><strong>' . $t[0] . '</strong> ' . ( $ohne ? 'Die E-Mail dazu konnte nicht verschickt werden. Ihr Eintrag ist trotzdem gespeichert.' : $t[1] ) . '</p>' : '';
}

/** Ein Eingabefeld mit Beschriftung und Fehlertext. */
function ekg_anm_feld_html( array $f, string $id, string $name, string $wert, string $fehler ): string {
	$id    = 'anm-' . $id;
	$hilfe = 'geburtsdatum' === $f['art'] ? ekg_anm_alter_text( $f ) : '';
	$dazu  = trim( ( $hilfe ? $id . '-hilfe ' : '' ) . ( $fehler ? $id . '-fehler' : '' ) );
	$attr  = 'id="' . esc_attr( $id ) . '" name="' . esc_attr( $name ) . '"' . ( $f['pflicht'] ? ' required' : '' ) . ( ! empty( $f['auto'] ) ? ' autocomplete="' . $f['auto'] . '"' : '' ) . ( $fehler ? ' aria-invalid="true"' : '' ) . ( $dazu ? ' aria-describedby="' . esc_attr( $dazu ) . '"' : '' );
	$ende  = ( $fehler ? '<p class="fehler" id="' . esc_attr( $id ) . '-fehler">' . esc_html( $fehler ) . '</p>' : '' ) . '</div>';
	$titel = esc_html( $f['name'] ) . ( $f['pflicht'] ? '' : ' <span class="freiwillig">(freiwillig)</span>' );
	if ( 'haken' === $f['art'] ) {
		return '<div class="feld"><label class="haken"><input type="checkbox" ' . $attr . ' value="ja"' . checked( $wert, 'ja', false ) . '><span>' . $titel . '</span></label>' . $ende;
	}
	$html = '<div class="feld"><label for="' . esc_attr( $id ) . '">' . $titel . '</label>' . ( $hilfe ? '<p class="hilfe" id="' . esc_attr( $id ) . '-hilfe">' . esc_html( ucfirst( $hilfe ) ) . '</p>' : '' );
	if ( 'mehrzeilig' === $f['art'] ) {
		return $html . '<textarea ' . $attr . ' rows="4" maxlength="2000">' . esc_textarea( $wert ) . '</textarea>' . $ende;
	}
	if ( 'auswahl' === $f['art'] ) {
		$html .= '<select ' . $attr . '><option value="">Bitte wählen</option>';
		foreach ( $f['optionen'] as $o ) {
			$html .= '<option' . selected( $wert, $o, false ) . '>' . esc_html( $o ) . '</option>';
		}
		return $html . '</select>' . $ende;
	}
	$typ    = array( 'telefon' => 'tel', 'mail' => 'email', 'zahl' => 'number', 'datum' => 'date', 'geburtsdatum' => 'date' )[ $f['art'] ] ?? 'text';
	$grenze = 'zahl' === $f['art'] ? ( null !== $f['min'] ? ' min="' . (int) $f['min'] . '"' : '' ) . ( null !== $f['max'] ? ' max="' . (int) $f['max'] . '"' : '' ) : '';
	return $html . '<input type="' . $typ . '" ' . $attr . $grenze . ' maxlength="200" value="' . esc_attr( $wert ) . '">' . $ende;
}

function ekg_anm_person_html( array $k, string $nr, array $person, array $fehler ): string {
	$selbst = '0' === $nr && 'andere' !== $k['wer'];
	$felder = ekg_anm_felder( $k, 'person' );
	$html   = $selbst ? '' : ekg_anm_feld_html( array( 'name' => 'Vor- und Nachname', 'art' => 'text', 'pflicht' => true ), "p$nr-name", "ekg_anm[personen][$nr][name]", $person['name'] ?? '', $fehler[ "p$nr-name" ] ?? '' );
	foreach ( $felder as $f ) {
		$html .= ekg_anm_feld_html( $f, "p$nr-" . $f['key'], "ekg_anm[personen][$nr][felder][" . $f['key'] . ']', $person['felder'][ $f['key'] ] ?? '', $fehler[ "p$nr-" . $f['key'] ] ?? '' );
	}
	if ( 'selbst' === $k['wer'] ) {
		return $html;
	}
	if ( $selbst && ! $felder ) {
		return '';
	}
	$einzige = 'andere' === $k['wer'] && 1 === $k['max_personen'];
	$legende = $selbst ? 'Angaben zu Ihnen' : ( $einzige ? 'Wer nimmt teil?' : '<span data-legende>Person ' . ( is_numeric( $nr ) ? (int) $nr + 1 : '' ) . '</span>' );
	return '<fieldset class="person"' . ( $selbst ? '' : ' data-person' ) . '><legend>' . $legende . '</legend>' . $html . ( $selbst || '0' === $nr ? '' : '<p><button type="button" class="weg" data-weg hidden>Diese Person entfernen</button></p>' ) . '</fieldset>';
}

function ekg_anm_formular_html( int $termin, array $k, string $lage ): string {
	$stand  = $GLOBALS['ekg_anm_stand'] ?? array( 'werte' => array(), 'fehler' => array() );
	$w      = $stand['werte'] + array( 'name' => '', 'mail' => '', 'felder' => array(), 'personen' => array( array() ) );
	$fehler = $stand['fehler'];
	$html   = '';
	if ( $fehler ) {
		$liste = '';
		foreach ( array_diff_key( $fehler, array( 'allgemein' => 1 ) ) as $id => $text ) {
			$liste .= '<li><a href="#anm-' . esc_attr( $id ) . '">' . esc_html( $text ) . '</a></li>';
		}
		$html .= '<div class="hinweis schlecht" role="alert"><strong>' . esc_html( $fehler['allgemein'] ?? 'Bitte prüfen Sie diese Angaben:' ) . '</strong>' . ( $liste ? '<ul>' . $liste . '</ul>' : '' ) . '</div>';
	}
	$html .= '<form method="post" action="' . esc_url( get_permalink( $termin ) ) . '#anmeldung" class="kontaktformular anmeldeformular" novalidate>'
		. '<input type="hidden" name="ekg_siegel" value="' . esc_attr( ekg_kontakt_siegel( time(), 'anmeldung-' . $termin ) ) . '">'
		. ekg_anm_feld_html( array( 'name' => 'Ihr Vor- und Nachname', 'art' => 'text', 'pflicht' => true, 'auto' => 'name' ), 'name', 'ekg_anm[name]', $w['name'], $fehler['name'] ?? '' )
		. ekg_anm_feld_html( array( 'name' => 'Ihre E-Mail-Adresse', 'art' => 'mail', 'pflicht' => true, 'auto' => 'email' ), 'mail', 'ekg_anm[mail]', $w['mail'], $fehler['mail'] ?? '' );
	if ( 'andere' !== $k['wer'] ) {
		$html .= ekg_anm_person_html( $k, '0', $w['personen'][0] ?? array(), $fehler );
	}
	if ( 'selbst' !== $k['wer'] ) {
		$html .= '<div class="teilnehmende" data-max="' . (int) $k['max_personen'] . '">';
		foreach ( array_values( $w['personen'] ) as $i => $person ) {
			if ( $i > 0 || 'andere' === $k['wer'] ) {
				$html .= ekg_anm_person_html( $k, (string) $i, $person, $fehler );
			}
		}
		$html .= '</div>';
		if ( 'weitere' === $k['wer'] && ! ekg_anm_felder( $k, 'person' ) ) {
			// Die anmeldende Person ist die erste, auch wenn zu ihr keine Fragen kommen.
			$html .= '<input type="hidden" name="ekg_anm[personen][0][name]" value="">';
		}
		if ( $k['max_personen'] > 1 ) {
			$html .= '<div><button class="btn zweit klein" type="submit" name="ekg_mehr" value="1" formnovalidate data-mehr' . ( count( $w['personen'] ) >= $k['max_personen'] ? ' hidden' : '' ) . '>Weitere Person hinzufügen</button><p class="hilfe" aria-live="polite" data-voll' . ( count( $w['personen'] ) >= $k['max_personen'] ? '' : ' hidden' ) . '>Mehr als ' . (int) $k['max_personen'] . ' Personen sind je Anmeldung nicht möglich.</p></div><template data-vorlage>' . ekg_anm_person_html( $k, '__N__', array(), array() ) . '</template>';
		}
	}
	foreach ( ekg_anm_felder( $k, 'anmeldung' ) as $f ) {
		$html .= ekg_anm_feld_html( $f, 'f-' . $f['key'], 'ekg_anm[felder][' . $f['key'] . ']', $w['felder'][ $f['key'] ] ?? '', $fehler[ 'f-' . $f['key'] ] ?? '' );
	}
	if ( $gesund = ekg_anm_gesundheit_felder( $k ) ) {
		$html .= '<div class="feld"><label class="haken"><input type="checkbox" id="anm-gesundheit" name="ekg_anm[gesundheit]" value="1"' . checked( ! empty( $w['gesundheit'] ), true, false ) . ' aria-describedby="anm-gesundheit-hilfe' . ( isset( $fehler['gesundheit'] ) ? ' anm-gesundheit-fehler" aria-invalid="true' : '' ) . '"><span>' . nl2br( esc_html( $k['einwilligung_gesundheit'] ) ) . '</span></label><p class="hilfe" id="anm-gesundheit-hilfe">Nur nötig, wenn Sie hier etwas eintragen: ' . esc_html( implode( ', ', array_unique( array_column( $gesund, 'name' ) ) ) ) . '</p>' . ( isset( $fehler['gesundheit'] ) ? '<p class="fehler" id="anm-gesundheit-fehler">' . esc_html( $fehler['gesundheit'] ) . '</p>' : '' ) . '</div>';
	}
	return $html
		. '<div class="ekg-leer" aria-hidden="true"><label>Bitte leer lassen <input type="text" name="ekg_webseite" tabindex="-1" autocomplete="off"></label></div>'
		. '<div class="feld"><label class="haken"><input type="checkbox" id="anm-einwilligung" name="ekg_anm[einwilligung]" value="1" required' . ( isset( $fehler['einwilligung'] ) ? ' aria-invalid="true" aria-describedby="anm-einwilligung-fehler"' : '' ) . '><span>' . nl2br( esc_html( $k['einwilligung'] ) ) . ' Den <a href="' . esc_url( home_url( '/datenschutz/' ) ) . '">Hinweis zum Datenschutz</a> habe ich gelesen.</span></label>' . ( isset( $fehler['einwilligung'] ) ? '<p class="fehler" id="anm-einwilligung-fehler">' . esc_html( $fehler['einwilligung'] ) . '</p>' : '' ) . '</div>'
		. '<div><button class="btn" type="submit">' . ( 'warteliste' === $lage ? 'Auf die Warteliste setzen' : ( ekg_anm_preis_text( $k ) ? 'Kostenpflichtig anmelden' : 'Anmelden' ) ) . '</button></div></form>';
}

function ekg_anm_html( int $termin ): string {
	$k = ekg_anm_konfig( $termin );
	if ( ! $k ) {
		return '';
	}
	$ergebnis = isset( $_GET['anmeldung'] ) && is_string( $_GET['anmeldung'] ) && 'GET' === $_SERVER['REQUEST_METHOD'] ? ekg_anm_ergebnis_html( $_GET['anmeldung'] ) : '';
	if ( isset( $_GET['abmelden'] ) && is_string( $_GET['abmelden'] ) ) {
		return '<h2>Abmelden</h2>' . ekg_anm_abmelden_html( $termin, $_GET['abmelden'] );
	}
	$stand = ekg_anm_stand( $termin );
	$lage  = ekg_anm_lage( $termin, $k, $stand );
	$team  = ekg_anm_darf( $termin );
	if ( ! $ergebnis && ! $team && ( 'aus' === $lage || ( 'vorbei' === $lage && ! $k['aktiv'] ) ) ) {
		return '';
	}
	$html = '<h2>Anmeldung</h2>' . $ergebnis;
	if ( $team ) {
		$html .= '<p class="hinweis">' . ( 'aus' === $lage ? 'Nur Sie sehen diesen Kasten: Die Anmeldung ist noch nicht freigeschaltet. ' : 'Angemeldet: ' . $stand['angemeldet'] . ( $k['plaetze'] ? ' von ' . $k['plaetze'] : '' ) . ', Warteliste: ' . $stand['warteliste'] . '. ' ) . '<a href="' . esc_url( ekg_anm_admin_url( $termin ) ) . '">Anmeldungen ansehen</a></p>';
	}
	$text = ekg_anm_lage_text( $termin, $k, $lage );
	if ( $ergebnis && ! isset( $GLOBALS['ekg_anm_stand'] ) ) {
		return $html . ( 'offen' === $lage || 'warteliste' === $lage ? '<p><a href="' . esc_url( get_permalink( $termin ) ) . '#anmeldung">Noch jemanden anmelden</a></p>' : '' );
	}
	if ( $text && ! ( $team && 'aus' === $lage ) ) {
		return $html . '<p>' . esc_html( $text ) . '</p>';
	}
	$angaben = array();
	if ( 'warteliste' === $lage ) {
		$angaben[] = '<strong>Alle Plätze sind vergeben.</strong> Sie können sich auf die Warteliste setzen lassen. Wird ein Platz frei, schreiben wir Ihnen.';
	} elseif ( $k['plaetze'] && $k['frei_zeigen'] ) {
		$frei      = max( 0, $k['plaetze'] - $stand['angemeldet'] );
		$angaben[] = $frei . ' von ' . $k['plaetze'] . ' Plätzen ' . ( 1 === $frei ? 'ist' : 'sind' ) . ' noch frei.';
	}
	if ( $preis = ekg_anm_preis_text( $k ) ) {
		$angaben[] = 'Kosten: ' . esc_html( $preis ) . ', zahlbar per Überweisung. Die Kontodaten stehen in der E-Mail' . ( 'warteliste' === $lage ? ', sobald Sie einen Platz haben' : '' ) . '.';
	}
	if ( $k['ende'] ) {
		$angaben[] = 'Anmeldeschluss: ' . esc_html( ekg_datum_text( $k['ende'], 'l, j. F Y' ) . ', ' . ekg_uhr( substr( $k['ende'], 11, 5 ) ) ) . "\u{a0}Uhr.";
	}
	if ( get_post_meta( $termin, 'ekg_serie', true ) || get_post_meta( $termin, 'ekg_serie_zusatz', true ) ) {
		$angaben[] = 'Die Anmeldung gilt für alle Termine dieser Reihe.';
	}
	if ( $k['hinweis'] ) {
		$angaben[] = nl2br( esc_html( $k['hinweis'] ) );
	}
	if ( $k['kontakt'] ) {
		$angaben[] = 'Fragen? ' . make_clickable( esc_html( $k['kontakt'] ) );
	}
	return $html . ( $angaben ? '<p>' . implode( '</p><p>', $angaben ) . '</p>' : '' ) . ekg_anm_formular_html( $termin, $k, $lage );
}

add_action( 'init', static function (): void {
	wp_register_style( 'ekg-anmeldung', plugins_url( 'assets/formular.css', __DIR__ ), array(), EKG_ANMELDUNG_VERSION );
	wp_register_script( 'ekg-anmeldung', plugins_url( 'assets/formular.js', __DIR__ ), array(), EKG_ANMELDUNG_VERSION, array( 'in_footer' => true, 'strategy' => 'defer' ) );
	ekg_block( 'anmeldung', 'Anmeldung zum Termin', 'Formular auf der Terminseite. Eingerichtet wird es unter „Anmeldungen“.', 'clipboard', array(),
		static function ( array $a, string $i, $b ): string {
			$termin = ekg_block_inhalt( $b );
			if ( 'veranstaltung' !== get_post_type( $termin ) || post_password_required( $termin ) ) {
				return '';
			}
			$html = ekg_anm_html( $termin );
			if ( ! $html ) {
				return '';
			}
			wp_enqueue_style( 'ekg-anmeldung' );
			wp_enqueue_script( 'ekg-anmeldung' );
			return '<section ' . get_block_wrapper_attributes( array( 'id' => 'anmeldung', 'class' => 'kasten anmeldung' ) ) . '>' . $html . '</section>';
		},
		'vorlage'
	);
} );
