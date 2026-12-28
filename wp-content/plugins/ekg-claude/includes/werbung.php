<?php
/**
 * Push-Nachricht und Social-Media-Texte zu einem Inhalt vorbereiten. Senden, Einplanen und der Schalter „Beim Veröffentlichen senden“
 * bleiben bei einem Menschen: Dieses Plugin schreibt nur Texte und lässt alle anderen Angaben, wie sie sind.
 */
defined( 'ABSPATH' ) || exit;

/** Feld für Claude => array( Kanal, Angabe in EKG Social, Länge, Bezeichnung, Beschreibung ). */
const EKG_CLAUDE_SOCIAL = array(
	'facebook'             => array( 'facebook', 'text', 5000, 'Facebook', 'Ganzer Beitrag für Facebook. Den Link zum Inhalt selbst mit hineinschreiben.' ),
	'instagram'            => array( 'instagram', 'text', 2200, 'Instagram', 'Bildunterschrift für Instagram samt Hashtags. Links sind dort nicht anklickbar.' ),
	'instagram_bild_titel' => array( 'instagram', 'bild_titel', 120, 'Überschrift im Instagram-Bild', 'Kurz, steht groß im Bild' ),
	'instagram_bild_zeile' => array( 'instagram', 'bild_zeile', 80, 'Zeile im Instagram-Bild', 'Zum Beispiel Tag und Uhrzeit' ),
	'instagram_bild_ort'   => array( 'instagram', 'bild_ort', 80, 'Ort im Instagram-Bild', 'Zum Beispiel der Raum' ),
	'google'               => array( 'google', 'text', 1500, 'Google', 'Beitrag im Google-Unternehmensprofil, ohne Hashtags und Telefonnummern' ),
	'google_termin_titel'  => array( 'google', 'event_titel', 58, 'Titel des Termins bei Google', 'Nur bei Terminen' ),
);

function ekg_claude_arten_werbung(): array {
	$leer  = static fn( string $feld, $wert ): string => '' === $wert ? 'leer, es gilt der automatische Vorschlag aus dem Inhalt' : $wert;
	$darf  = static fn( int $id ): bool => current_user_can( 'edit_post', $id );
	$arten = array();
	if ( function_exists( 'ekg_push_angaben' ) ) {
		$arten['push'] = array(
			'name'      => 'Push-Nachricht',
			'typen'     => ekg_push_typen(),
			'felder'    => array( 'titel' => 'Überschrift', 'text' => 'Text' ),
			'darf'      => $darf,
			'zeigen'    => $leer,
			'lesen'     => static fn( int $id ): array => array_intersect_key( ekg_push_angaben( get_post_meta( $id, 'ekg_push', true ) ), array( 'titel' => 1, 'text' => 1 ) ),
			'schreiben' => static function ( int $id, array $neu ): string {
				update_post_meta( $id, 'ekg_push', wp_slash( $neu + ekg_push_angaben( get_post_meta( $id, 'ekg_push', true ) ) ) );
				return '';
			},
			'danach'    => 'Verschickt wird dadurch nichts. Senden muss sie ein Mensch, im Editor unter „Push-Nachricht“.',
		);
	}
	if ( class_exists( 'EKG_Social_Share' ) ) {
		$lesen = static function ( int $id ): array {
			$d = json_decode( (string) get_post_meta( $id, EKG_Social_Share::META, true ), true );
			return is_array( $d ) ? $d : array();
		};
		$arten['social'] = array(
			'name'      => 'Social-Media-Texte',
			'typen'     => ekg_social_post_types(),
			'felder'    => array_map( static fn( array $f ): string => $f[3], EKG_CLAUDE_SOCIAL ),
			'darf'      => $darf,
			'zeigen'    => $leer,
			'lesen'     => static fn( int $id ): array => array_map( static fn( array $f ): string => (string) ( $lesen( $id )[ $f[0] ][ $f[1] ] ?? '' ), EKG_CLAUDE_SOCIAL ),
			'schreiben' => static function ( int $id, array $neu ) use ( $lesen ): string {
				$d = $lesen( $id );
				foreach ( $neu as $feld => $wert ) {
					[ $kanal, $angabe ]     = EKG_CLAUDE_SOCIAL[ $feld ];
					$d[ $kanal ][ $angabe ] = $wert;
				}
				update_post_meta( $id, EKG_Social_Share::META, wp_slash( wp_json_encode( $d, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ) ) );
				return '';
			},
			'danach'    => 'Geteilt wird dadurch nichts. Teilen oder einplanen muss ein Mensch, im Editor unter „Teilen“. Ist der Inhalt dort schon eingeplant, geht er mit den neuen Texten hinaus.',
		);
	}
	return $arten;
}

function ekg_claude_werkzeuge_werbung(): array {
	$arten = ekg_claude_arten_werbung();
	$id    = array( 'type' => 'integer', 'description' => 'Nummer des Inhalts, auch direkt nach inhalt_anlegen' );
	$leer  = ' Leer = automatischer Vorschlag aus dem Inhalt.';
	$w     = array();
	if ( isset( $arten['push'] ) ) {
		$w['push_vorbereiten'] = array(
			'titel'   => 'Push-Nachricht vorbereiten',
			'text'    => 'Schreibt Überschrift und Text einer Push-Nachricht zu einer Nachricht, einem Termin, einer Seite oder einem Gemeindebrief. Verschickt wird nichts, das macht immer ein Mensch im Editor. Was schon da ist, steht in inhalt_lesen.',
			'angaben' => array(
				'id'    => $id,
				'titel' => array( 'type' => 'string', 'maxLength' => 80, 'description' => 'Höchstens 80 Zeichen, besser unter 50.' . $leer ),
				'text'  => array( 'type' => 'string', 'maxLength' => 200, 'description' => 'Höchstens 200 Zeichen. Viele Handys zeigen nur zwei Zeilen, das Wichtigste nach vorn.' . $leer ),
				'notiz' => ekg_claude_notiz_schema(),
			),
			'pflicht' => array( 'id', 'notiz' ),
			'liest'   => false,
			'tun'     => static fn( array $a ): string => ekg_claude_werbung( 'push', $a ),
		);
	}
	if ( isset( $arten['social'] ) ) {
		$w['social_media_vorbereiten'] = array(
			'titel'   => 'Social-Media-Texte vorbereiten',
			'text'    => 'Schreibt eigene Texte je Kanal zu einer Nachricht, einem Termin oder einer Seite. Nur mitschicken, was sich ändert. Geteilt oder eingeplant wird nichts, das macht immer ein Mensch im Editor. Was schon da ist, steht in inhalt_lesen.',
			'angaben' => array( 'id' => $id ) + array_map( static fn( array $f ): array => array( 'type' => 'string', 'maxLength' => $f[2], 'description' => $f[4] . '.' . $leer ), EKG_CLAUDE_SOCIAL ) + array( 'notiz' => ekg_claude_notiz_schema() ),
			'pflicht' => array( 'id', 'notiz' ),
			'liest'   => false,
			'tun'     => static fn( array $a ): string => ekg_claude_werbung( 'social', $a ),
		);
	}
	return $w;
}

function ekg_claude_werbung( string $art, array $a ): string {
	$x    = ekg_claude_arten()[ $art ];
	[ $p ] = ekg_claude_fassung( $a['id'] );   // bei einer Arbeitskopie zählt das Original
	if ( ! in_array( $p->post_type, $x['typen'], true ) ) {
		throw new EKG_Claude_Fehler( 'Bei dieser Art von Inhalt gibt es das nicht.' );
	}
	$werte = array();
	foreach ( array_intersect_key( $a, $x['felder'] ) as $feld => $wert ) {
		$werte[ $feld ] = trim( str_replace( "\r", '', in_array( $feld, array( 'facebook', 'instagram', 'google' ), true ) ? sanitize_textarea_field( $wert ) : sanitize_text_field( $wert ) ) );
	}
	if ( ! $werte ) {
		throw new EKG_Claude_Fehler( 'Es fehlt der Text. Möglich sind: ' . implode( ', ', array_keys( $x['felder'] ) ) . '.' );
	}
	return ekg_claude_dazu( $p, $art, $werte, $a['notiz'] );
}
