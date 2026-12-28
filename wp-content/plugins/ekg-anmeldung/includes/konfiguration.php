<?php
/**
 * Einstellungen einer Anmeldung. Jeder Termin hat seine eigene Kopie (Meta _ekg_anmeldung).
 * Vorlagen sind benannte Einstellungen, die sich jedes Jahr wieder verwenden lassen (Option ekg_anmeldung_vorlagen).
 */
defined( 'ABSPATH' ) || exit;

const EKG_ANM_META     = '_ekg_anmeldung';
const EKG_ANM_VORLAGEN = 'ekg_anmeldung_vorlagen';
const EKG_ANM_ABSENDER = 'ekg_anmeldung_absender';

function ekg_anm_jetzt(): string {
	return str_replace( ' ', 'T', substr( (string) apply_filters( 'ekg_jetzt', wp_date( 'Y-m-d H:i:s' ) ), 0, 16 ) );
}

function ekg_anm_feldarten(): array {
	return array( 'text' => 'Kurzer Text', 'mehrzeilig' => 'Längerer Text', 'telefon' => 'Telefon', 'mail' => 'E-Mail', 'zahl' => 'Zahl', 'datum' => 'Datum', 'geburtsdatum' => 'Geburtsdatum', 'auswahl' => 'Auswahl', 'haken' => 'Ankreuzfeld' );
}

/** Mails mit Vorgabetext. Leere Texte in der Konfiguration bedeuten: Vorgabe verwenden. */
function ekg_anm_mailarten(): array {
	$gruss = "\n\nBei Fragen hilft Ihnen: {kontakt}\n\nHerzliche Grüße\n{gemeinde}";
	return array(
		'bestaetigung' => array( 'Anmeldung bestätigt', 'Anmeldung bestätigt: {termin}', "Guten Tag {name},\n\nIhre Anmeldung ist angekommen und der Platz ist sicher.\n\n{termin}\n{zeit}\n{ort}\n\nAngemeldet: {personen}\n\n{zahlung}\n\nSie können doch nicht? Dann melden Sie sich bitte hier ab, damit andere nachrücken können:\n{abmeldelink}" . $gruss ),
		'warteliste'   => array( 'Auf der Warteliste', 'Warteliste: {termin}', "Guten Tag {name},\n\nzurzeit sind alle Plätze vergeben. Ihre Anmeldung steht auf der Warteliste. Wird ein Platz frei, schreiben wir Ihnen.\n\n{termin}\n{zeit}\n{ort}\n\nAuf der Warteliste: {personen}\n\nSie möchten nicht mehr warten? Hier streichen Sie den Eintrag:\n{abmeldelink}" . $gruss ),
		'nachgerueckt' => array( 'Nachgerückt', 'Sie haben einen Platz: {termin}', "Guten Tag {name},\n\nein Platz ist frei geworden und Sie sind nachgerückt.\n\n{termin}\n{zeit}\n{ort}\n\nAngemeldet: {personen}\n\n{zahlung}\n\nSie können doch nicht? Dann melden Sie sich bitte hier ab:\n{abmeldelink}" . $gruss ),
		'verschoben'   => array( 'Auf die Warteliste verschoben', 'Warteliste: {termin}', "Guten Tag {name},\n\nwir mussten Ihre Anmeldung auf die Warteliste setzen. Wird ein Platz frei, melden wir uns bei Ihnen.\n\n{termin}\n{zeit}\n\nBetroffen: {personen}" . $gruss ),
		'storniert'    => array( 'Vom Team storniert', 'Anmeldung storniert: {termin}', "Guten Tag {name},\n\nIhre Anmeldung wurde storniert.\n\n{termin}\n{zeit}\n\nBetroffen: {personen}" . $gruss ),
		'abgemeldet'   => array( 'Selbst abgemeldet', 'Abmeldung bestätigt: {termin}', "Guten Tag {name},\n\nSie sind abgemeldet. Danke, dass Sie Bescheid gegeben haben.\n\n{termin}\n{zeit}\n\nAbgemeldet: {personen}" . $gruss ),
		'erinnerung'   => array( 'Erinnerung', 'Erinnerung: {termin}', "Guten Tag {name},\n\nbald ist es so weit, wir freuen uns auf Sie.\n\n{termin}\n{zeit}\n{ort}\n\nAngemeldet: {personen}\n\nSie können doch nicht? Dann melden Sie sich bitte hier ab:\n{abmeldelink}" . $gruss ),
		'absage'       => array( 'Absage der Veranstaltung', 'Fällt aus: {termin}', "Guten Tag {name},\n\nleider müssen wir absagen:\n\n{termin}\n{zeit}\n\nBetroffen ist Ihre Anmeldung für: {personen}" . $gruss ),
	);
}

function ekg_anm_vorgabe(): array {
	return array(
		'aktiv'           => false,
		'beginn'          => '',
		'ende'            => '',
		'plaetze'         => 0,              // 0 = unbegrenzt
		'frei_zeigen'     => true,
		'wer'             => 'selbst',       // selbst | weitere | andere
		'max_personen'    => 5,
		'preis'           => 0,              // Cent
		'preis_weitere'   => null,           // null = wie die erste Person
		'konto'           => '',
		'warteliste'      => 'unbegrenzt',   // aus | begrenzt | unbegrenzt
		'warteliste_max'  => 10,
		'nachruecken'     => 'auto',         // auto | hand
		'felder'          => array(),
		'hinweis'         => '',
		'einwilligung'    => 'Meine Angaben werden für diese Veranstaltung verschlüsselt gespeichert und danach gelöscht.',
		'einwilligung_gesundheit' => 'Ich willige ausdrücklich ein, dass die Gesundheitsangaben, die ich hier eintrage, für diese Veranstaltung gespeichert und danach gelöscht werden. Bei Angaben zu anderen Personen bin ich sorgeberechtigt oder habe deren Einverständnis. Ich kann die Einwilligung jederzeit widerrufen, dann werden diese Angaben gelöscht.',
		'absender'        => '',
		'antwort'         => '',
		'kontakt'         => '',
		'team_mail'       => '',
		'personen'        => array(),
		'erinnern_tage'   => 0,
		'loeschen_wochen' => 4,
		'mails'           => array(),
	);
}

/** Einstellungen eines Termins, null ohne Anmeldung. */
function ekg_anm_konfig( int $termin ): ?array {
	$k = get_post_meta( $termin, EKG_ANM_META, true );
	return is_array( $k ) && 'veranstaltung' === get_post_type( $termin ) ? array_merge( ekg_anm_vorgabe(), $k ) : null;
}

function ekg_anm_vorlagen(): array {
	return array_filter( (array) get_option( EKG_ANM_VORLAGEN, array() ), 'is_array' );
}

/** Absender, die Administratoren freigegeben haben: Schlüssel => [name, mail]. */
function ekg_anm_absender(): array {
	return array_filter( (array) get_option( EKG_ANM_ABSENDER, array() ), static fn( $a ): bool => is_array( $a ) && is_email( $a['mail'] ?? '' ) );
}

/** „12,50“ oder „12.50“ wird zu 1250. null bei Unsinn. */
function ekg_anm_cent( string $wert ): ?int {
	$wert = trim( str_replace( array( '€', 'Euro', ' ' ), '', $wert ) );
	return preg_match( '/^(\d{1,5})(?:[.,](\d{1,2}))?$/', $wert, $t ) ? (int) $t[1] * 100 + (int) str_pad( $t[2] ?? '', 2, '0' ) : null;
}
function ekg_anm_euro( int $cent ): string {
	return number_format_i18n( $cent / 100, 2 ) . "\u{a0}Euro";
}

function ekg_anm_betrag( array $k, int $anzahl ): int {
	return $anzahl < 1 ? 0 : $k['preis'] + ( $anzahl - 1 ) * ( $k['preis_weitere'] ?? $k['preis'] );
}

function ekg_anm_preis_text( array $k ): string {
	if ( ! $k['preis'] && ! $k['preis_weitere'] ) {
		return '';
	}
	if ( 'selbst' === $k['wer'] || null === $k['preis_weitere'] || $k['preis_weitere'] === $k['preis'] ) {
		return ekg_anm_euro( $k['preis'] ) . ( 'selbst' === $k['wer'] ? '' : ' pro Person' );
	}
	return ekg_anm_euro( $k['preis'] ) . ', jede weitere Person ' . ( $k['preis_weitere'] ? ekg_anm_euro( $k['preis_weitere'] ) : 'kostenlos' );
}

/** Felder, die im Formular stehen. Entfernte Felder mit alten Antworten bleiben nur für die Liste erhalten. */
function ekg_anm_felder( array $k, string $je = '', bool $auch_alte = false ): array {
	return array_values( array_filter( $k['felder'], static fn( array $f ): bool => ( '' === $je || $f['je'] === $je ) && ( $auch_alte || empty( $f['weg'] ) ) ) );
}

function ekg_anm_wert_text( array $f, string $wert ): string {
	return in_array( $f['art'], array( 'datum', 'geburtsdatum' ), true ) && ekg_datum( $wert ) ? ekg_datum_text( $wert, 'd.m.Y' ) : $wert;
}

/** Fragen nach der Gesundheit. Sie sind immer freiwillig und brauchen eine eigene ausdrückliche Einwilligung. */
function ekg_anm_gesundheit_felder( array $k, bool $auch_alte = false ): array {
	return array_values( array_filter( ekg_anm_felder( $k, '', $auch_alte ), static fn( array $f ): bool => ! empty( $f['gesundheit'] ) ) );
}

/** Schlüssel der Gesundheitsfragen, die in einer Anmeldung beantwortet sind. */
function ekg_anm_gesundheit_beantwortet( array $k, array $d ): array {
	$antworten = array_merge( array( $d['felder'] ?? array() ), array_column( $d['personen'] ?? array(), 'felder' ) );
	return array_values( array_filter( array_column( ekg_anm_gesundheit_felder( $k, true ), 'key' ), static function ( string $key ) use ( $antworten ): bool {
		foreach ( $antworten as $a ) {
			if ( '' !== (string) ( $a[ $key ] ?? '' ) ) {
				return true;
			}
		}
		return false;
	} ) );
}

/** Liest Einstellungen aus einem Formular. $alt liefert die Schlüssel der bisherigen Felder. */
function ekg_anm_konfig_lesen( array $ein, array $alt, bool $hat_anmeldungen, array &$fehler ): array {
	$text  = static fn( string $n ): string => trim( sanitize_text_field( is_string( $ein[ $n ] ?? null ) ? $ein[ $n ] : '' ) );
	$lang  = static fn( $w ): string => trim( sanitize_textarea_field( is_string( $w ) ? $w : '' ) );
	$zahl  = static fn( string $n, int $von, int $bis ): int => max( $von, min( $bis, (int) $text( $n ) ) );
	$eins  = static fn( string $n, array $erlaubt ): string => in_array( $text( $n ), $erlaubt, true ) ? $text( $n ) : $erlaubt[0];
	$zeit  = static function ( string $n ) use ( $text, &$fehler ): string {
		$w = $text( $n );
		if ( '' !== $w && ! ( preg_match( '/^(\d{4})-(\d\d)-(\d\d)T([01]\d|2[0-3]):[0-5]\d$/', $w, $t ) && checkdate( (int) $t[2], (int) $t[3], (int) $t[1] ) ) ) {
			$fehler[] = 'Ein Zeitpunkt ist ungültig und wurde nicht übernommen.';
			return '';
		}
		return $w;
	};
	$mail  = static function ( string $n, string $name ) use ( $text, &$fehler ): string {
		$w = $text( $n );
		if ( '' !== $w && ! is_email( $w ) ) {
			$fehler[] = $name . ': Die Adresse ist ungültig und wurde nicht übernommen.';
			return '';
		}
		return $w;
	};
	$preis = static function ( string $n ) use ( $text, &$fehler ): ?int {
		$w = $text( $n );
		$c = '' === $w ? null : ekg_anm_cent( $w );
		if ( '' !== $w && null === $c ) {
			$fehler[] = 'Ein Preis ist ungültig. Bitte so schreiben: 12,50';
		}
		return $c;
	};
	$k = array(
		'aktiv'           => ! empty( $ein['aktiv'] ),
		'beginn'          => $zeit( 'beginn' ),
		'ende'            => $zeit( 'ende' ),
		'plaetze'         => $zahl( 'plaetze', 0, 9999 ),
		'frei_zeigen'     => ! empty( $ein['frei_zeigen'] ),
		'wer'             => $eins( 'wer', array( 'selbst', 'weitere', 'andere' ) ),
		'max_personen'    => $zahl( 'max_personen', 1, 30 ),
		'preis'           => $preis( 'preis' ) ?? 0,
		'preis_weitere'   => $preis( 'preis_weitere' ),
		'konto'           => $lang( $ein['konto'] ?? '' ),
		'warteliste'      => $eins( 'warteliste', array( 'aus', 'begrenzt', 'unbegrenzt' ) ),
		'warteliste_max'  => $zahl( 'warteliste_max', 1, 9999 ),
		'nachruecken'     => $eins( 'nachruecken', array( 'auto', 'hand' ) ),
		'hinweis'         => $lang( $ein['hinweis'] ?? '' ),
		'einwilligung'    => $lang( $ein['einwilligung'] ?? '' ) ?: ekg_anm_vorgabe()['einwilligung'],
		'einwilligung_gesundheit' => $lang( $ein['einwilligung_gesundheit'] ?? '' ) ?: ekg_anm_vorgabe()['einwilligung_gesundheit'],
		'absender'        => isset( ekg_anm_absender()[ $text( 'absender' ) ] ) ? $text( 'absender' ) : '',
		'antwort'         => $mail( 'antwort', 'Antworten an' ),
		'kontakt'         => $text( 'kontakt' ),
		'team_mail'       => $mail( 'team_mail', 'Nachricht an das Team' ),
		'personen'        => array_values( array_filter( array_map( 'intval', (array) ( $ein['personen'] ?? array() ) ), static fn( int $id ): bool => (bool) get_userdata( $id ) ) ),
		'erinnern_tage'   => $zahl( 'erinnern_tage', 0, 30 ),
		'loeschen_wochen' => $zahl( 'loeschen_wochen', 0, 52 ),
		'felder'          => array(),
		'mails'           => array(),
	);
	if ( $k['beginn'] && $k['ende'] && $k['ende'] <= $k['beginn'] ) {
		$fehler[] = 'Das Ende der Anmeldung liegt vor dem Beginn. Bitte prüfen.';
	}
	$bekannt = array_column( $alt['felder'] ?? array(), null, 'key' );
	foreach ( (array) ( $ein['felder'] ?? array() ) as $f ) {
		if ( ! is_array( $f ) || '' === ( $name = trim( sanitize_text_field( (string) ( $f['name'] ?? '' ) ) ) ) ) {
			continue;
		}
		$key  = sanitize_key( $f['key'] ?? '' );
		$key  = isset( $bekannt[ $key ] ) ? $key : 'f' . strtolower( wp_generate_password( 6, false ) );
		$art  = isset( ekg_anm_feldarten()[ $f['art'] ?? '' ] ) ? $f['art'] : 'text';
		$opt  = 'auswahl' === $art ? array_values( array_unique( array_filter( array_map( 'trim', preg_split( '/[\n;]+/', $lang( $f['optionen'] ?? '' ) ) ), 'strlen' ) ) ) : array();
		$grenze = static fn( string $n ): ?int => in_array( $art, array( 'zahl', 'geburtsdatum' ), true ) && is_numeric( $f[ $n ] ?? '' ) ? (int) $f[ $n ] : null;
		if ( 'auswahl' === $art && count( $opt ) < 2 ) {
			$fehler[] = 'Das Feld „' . $name . '“ braucht mindestens zwei Antworten zur Auswahl.';
		}
		$gesund = ! empty( $f['gesundheit'] );
		$k['felder'][] = array( 'key' => $key, 'name' => $name, 'art' => $art, 'je' => 'person' === ( $f['je'] ?? '' ) ? 'person' : 'anmeldung', 'pflicht' => ! empty( $f['pflicht'] ) && ! $gesund, 'gesundheit' => $gesund, 'optionen' => $opt, 'min' => $grenze( 'min' ), 'max' => $grenze( 'max' ) );
	}
	if ( $hat_anmeldungen ) {
		foreach ( array_diff_key( $bekannt, array_column( $k['felder'], null, 'key' ) ) as $f ) {
			$k['felder'][] = array( 'weg' => true ) + $f;
		}
	}
	foreach ( ekg_anm_mailarten() as $art => [ , $betreff, $vorgabe ] ) {
		$b = $lang( $ein['mails'][ $art ]['betreff'] ?? '' );
		$t = str_replace( "\r", '', $lang( $ein['mails'][ $art ]['text'] ?? '' ) );
		if ( ( $b && $b !== $betreff ) || ( $t && $t !== $vorgabe ) ) {
			$k['mails'][ $art ] = array( 'betreff' => $b ?: $betreff, 'text' => $t ?: $vorgabe );
		}
	}
	return $k;
}

/** Aus einer Vorlage (oder einem kopierten Termin) wird eine frische Einstellung ohne Zeitraum, noch nicht freigeschaltet. */
function ekg_anm_frisch( array $k ): array {
	$k['felder'] = ekg_anm_felder( array_merge( ekg_anm_vorgabe(), $k ) );
	return array_merge( ekg_anm_vorgabe(), $k, array( 'aktiv' => false, 'beginn' => '', 'ende' => '' ) );
}

/** Beim Kopieren eines Termins kommt die Einstellung mit, die Anmeldungen nicht. */
add_action( 'ekg_kopiert', static function ( int $neu, int $alt ): void {
	$k = ekg_anm_konfig( $alt );
	if ( $k && 'veranstaltung' === get_post_type( $neu ) ) {
		update_post_meta( $neu, EKG_ANM_META, wp_slash( ekg_anm_frisch( $k ) ) );
	}
}, 10, 2 );

/* ---------- Rechte ---------- */

/** Anmeldungen sehen nur Administratoren und die Personen, die beim Termin eingetragen sind. */
function ekg_anm_darf( int $termin, int $person = 0 ): bool {
	$person = $person ?: get_current_user_id();
	$k      = ekg_anm_konfig( $termin );
	return $person && ( user_can( $person, 'manage_options' ) || ( $k && in_array( $person, $k['personen'], true ) && user_can( $person, 'edit_posts' ) ) );
}

/** Einrichten darf auch, wer den Termin bearbeiten kann, solange noch niemand angemeldet ist. Sonst könnte sich jede Person selbst Zugriff geben. */
function ekg_anm_darf_einrichten( int $termin ): bool {
	return 'veranstaltung' === get_post_type( $termin ) && ( ekg_anm_darf( $termin ) || ( current_user_can( 'edit_post', $termin ) && ! ekg_anm_vorhanden( $termin ) ) );
}

/** Wer darf Absender festlegen? Festgelegt unter Gemeinde > Rollen & Rechte. Vor EKG Kern 0.20.0 nur Administratoren. */
function ekg_anm_darf_absender(): bool {
	return current_user_can( function_exists( 'ekg_abschnitt_recht' ) ? ekg_abschnitt_recht( 'absender' ) : 'manage_options' );
}

add_filter( 'ekg_abschnitte', static fn( array $a ): array => $a + array( 'absender' => array( 'name' => 'Absender für Anmeldungen', 'text' => 'Mailadressen, die bei Anmeldungen als Absender zur Wahl stehen.', 'seite' => 'ekg-anmeldung-absender', 'menue' => 'ekg-anmeldungen' ) ) );
