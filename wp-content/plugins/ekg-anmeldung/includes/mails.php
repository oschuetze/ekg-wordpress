<?php
/** Mails an Angemeldete und an das Team. Kopf und Fuß kommen aus dem Rahmen im Plugin EKG Kern. */
defined( 'ABSPATH' ) || exit;

function ekg_anm_mailtext( array $k, string $art ): array {
	$v = ekg_anm_mailarten()[ $art ];
	return array( $k['mails'][ $art ]['betreff'] ?? $v[1], $k['mails'][ $art ]['text'] ?? $v[2] );
}

function ekg_anm_platzhalter(): array {
	return array( 'name' => 'Name der anmeldenden Person', 'termin' => 'Titel des Termins', 'zeit' => 'Datum und Uhrzeit', 'ort' => 'Ort', 'personen' => 'alle angemeldeten Namen', 'betrag' => 'Betrag', 'zahlung' => 'Betrag, Konto und Verwendungszweck, ohne Kosten leer', 'abmeldelink' => 'persönlicher Link zum Abmelden', 'link' => 'Seite des Termins', 'kontakt' => 'Ansprechperson', 'gemeinde' => 'Name der Gemeinde' );
}

function ekg_anm_konto( array $k ): string {
	return $k['konto'] ?: ( function_exists( 'ekg_spenden_konto_text' ) ? ekg_spenden_konto_text() : '' );
}

function ekg_anm_titel( int $termin ): string {
	return html_entity_decode( get_the_title( $termin ), ENT_QUOTES | ENT_HTML5, 'UTF-8' );
}

function ekg_anm_zeittext( int $termin ): string {
	$z = ekg_anm_zeitraum( $termin );
	if ( ! $z['beginn'] ) {
		return '';
	}
	$wiederholung = ekg_termin_wiederholung( $termin );
	$ende         = $wiederholung ? '' : (string) get_post_meta( $termin, 'ekg_ende', true );
	return ( $wiederholung ? 'ab ' : '' ) . ekg_termin_zeit_lang( array( 'id' => $termin, 'beginn' => $z['beginn'], 'ende' => $ende ) ) . ( $wiederholung ? ', ' . $wiederholung : '' );
}

function ekg_anm_abmeldelink( object $z ): string {
	return add_query_arg( 'abmelden', $z->d['token'], get_permalink( $z->termin ) ) . '#anmeldung';
}

function ekg_anm_einsetzen( string $vorlage, object $z, array $k ): string {
	$titel   = ekg_anm_titel( $z->termin );
	$konto   = ekg_anm_konto( $k );
	$zahlung = $z->betrag && ! $z->bezahlt ? 'Bitte überweisen Sie ' . ekg_anm_euro( $z->betrag ) . ( $konto ? " auf dieses Konto:\n" . $konto : '.' ) . "\nVerwendungszweck: " . $titel . ', ' . $z->d['name'] : '';
	$text    = strtr( $vorlage, array(
		'{name}'        => $z->d['name'],
		'{termin}'      => $titel,
		'{zeit}'        => ekg_anm_zeittext( $z->termin ),
		'{ort}'         => ekg_termin_ort( $z->termin ),
		'{personen}'    => implode( ', ', array_column( $z->d['personen'], 'name' ) ) ?: $z->d['name'],
		'{betrag}'      => ekg_anm_euro( $z->betrag ),
		'{zahlung}'     => $zahlung,
		'{abmeldelink}' => ekg_anm_abmeldelink( $z ),
		'{link}'        => (string) get_permalink( $z->termin ),
		'{kontakt}'     => $k['kontakt'] ?: ( $k['antwort'] ?: (string) ekg_bereich_daten( EKG_HAUPTBEREICH )['mail'] ),
		'{gemeinde}'    => html_entity_decode( get_bloginfo( 'name' ), ENT_QUOTES | ENT_HTML5, 'UTF-8' ),
	) );
	return trim( preg_replace( "/\n{3,}/", "\n\n", $text ) );
}

/** Verschickt mit dem gewählten Absender. Er gilt nur für diese eine Mail. */
function ekg_anm_senden( array $k, string $an, string $betreff, string $text ): bool {
	$absender = ekg_anm_absender()[ $k['absender'] ] ?? null;
	$von      = static fn(): string => $absender['mail'];
	$name     = static fn(): string => $absender['name'];
	if ( $absender ) {
		add_filter( 'wp_mail_from', $von, 50 );
		add_filter( 'wp_mail_from_name', $name, 50 );
	}
	$ok = wp_mail( $an, trim( preg_replace( '/\s+/', ' ', $betreff ) ), $text, $k['antwort'] ? array( 'Reply-To: ' . $k['antwort'] ) : array() );
	remove_filter( 'wp_mail_from', $von, 50 );
	remove_filter( 'wp_mail_from_name', $name, 50 );
	return (bool) $ok;
}

/** Mail an eine angemeldete Person. Ein Fehlschlag steht im Verlauf, damit das Team ihn sieht. */
function ekg_anm_mail( int $id, string $art, string $betreff = '', string $text = '' ): bool {
	$z = ekg_anm_lesen( $id );
	$k = $z ? ekg_anm_konfig( $z->termin ) : null;
	if ( ! $k || ! is_email( $z->d['mail'] ) ) {
		return false;
	}
	if ( ! $text ) {
		[ $betreff, $text ] = ekg_anm_mailtext( $k, $art );
	}
	$ok = ekg_anm_senden( $k, $z->d['mail'], ekg_anm_einsetzen( $betreff, $z, $k ), ekg_anm_einsetzen( $text, $z, $k ) );
	if ( ! $ok ) {
		ekg_anm_aendern( $id, array(), array(), 'FEHLER: Mail „' . ( ekg_anm_mailarten()[ $art ][0] ?? 'Nachricht' ) . '“ wurde nicht verschickt' );
	}
	return $ok;
}

/** Das Team erfährt nur, dass etwas da ist. Namen stehen ausschließlich in der geschützten Liste. */
function ekg_anm_mail_team( int $termin, string $was ): void {
	$k = ekg_anm_konfig( $termin );
	if ( ! $k || ! $k['team_mail'] ) {
		return;
	}
	$s = ekg_anm_stand( $termin );
	ekg_anm_senden( array( 'antwort' => '' ) + $k, $k['team_mail'], $was . ': ' . ekg_anm_titel( $termin ), $was . ' für „' . ekg_anm_titel( $termin ) . "“.\n\nAngemeldet: " . $s['angemeldet'] . ( $k['plaetze'] ? ' von ' . $k['plaetze'] : '' ) . "\nWarteliste: " . $s['warteliste'] . "\n\nZur Liste (mit Anmeldung an der Website):\n" . ekg_anm_admin_url( $termin ) );
}

function ekg_anm_admin_url( int $termin, string $ansicht = 'liste' ): string {
	return admin_url( 'admin.php?page=ekg-anmeldungen&termin=' . $termin . ( 'liste' === $ansicht ? '' : '&ansicht=' . $ansicht ) );
}
