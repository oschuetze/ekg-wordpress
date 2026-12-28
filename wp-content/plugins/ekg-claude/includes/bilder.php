<?php
/**
 * Bilder der Mediathek: finden und ihre Angaben vorschlagen, auch für viele auf einmal. Hochladen, ersetzen oder löschen geht nicht.
 */
defined( 'ABSPATH' ) || exit;

/** Angabe für Claude => array( Spalte oder Feld am Bild, Bezeichnung ). */
const EKG_CLAUDE_BILD = array(
	'copyright'         => array( 'ekg_copyright', 'Copyright' ),
	'copyright_link'    => array( 'ekg_copyright_url', 'Copyright-Link' ),
	'alternativtext'    => array( '_wp_attachment_image_alt', 'Alternativtext' ),
	'titel'             => array( 'post_title', 'Titel' ),
	'beschriftung'      => array( 'post_excerpt', 'Beschriftung' ),
	'beschreibung'      => array( 'post_content', 'Beschreibung' ),
	'nicht_beschneiden' => array( 'ekg_nicht_beschneiden', 'Nicht beschneiden' ),
);

function ekg_claude_arten_bild(): array {
	return array( 'bild' => array(
		'name'      => 'Angaben am Bild',
		'felder'    => array_map( static fn( array $f ): string => $f[1], EKG_CLAUDE_BILD ),
		'darf'      => static fn( int $id ): bool => current_user_can( 'edit_post', $id ),
		'lesen'     => 'ekg_claude_bild_werte',
		'schreiben' => 'ekg_claude_bild_schreiben',
	) );
}

/** Jetzige Angaben eines Bildes, alle als Text. „Nicht beschneiden“ ist „ja“ oder leer. */
function ekg_claude_bild_werte( int $id ): array {
	$p = get_post( $id );
	$w = array();
	foreach ( EKG_CLAUDE_BILD as $angabe => [ $feld ] ) {
		$w[ $angabe ] = (string) ( str_starts_with( $feld, 'post_' ) ? $p->$feld : get_post_meta( $id, $feld, true ) );
	}
	$w['nicht_beschneiden'] = $w['nicht_beschneiden'] ? 'ja' : '';
	return $w;
}

function ekg_claude_bild_schreiben( int $id, array $neu ): string {
	$spalten = array();
	foreach ( $neu as $angabe => $wert ) {
		$feld = EKG_CLAUDE_BILD[ $angabe ][0];
		if ( str_starts_with( $feld, 'post_' ) ) {
			$spalten[ $feld ] = $wert;
		} elseif ( 'nicht_beschneiden' === $angabe ) {
			$wert ? update_post_meta( $id, $feld, true ) : delete_post_meta( $id, $feld );
		} else {
			update_post_meta( $id, $feld, wp_slash( $wert ) );
		}
	}
	$ergebnis = $spalten ? wp_update_post( wp_slash( array( 'ID' => $id ) + $spalten ), true ) : 0;
	return is_wp_error( $ergebnis ) ? 'Speichern ging nicht: ' . $ergebnis->get_error_message() : '';
}

/**
 * Wo steht das Bild? null, wenn Claude es nicht sehen soll: Es gehört nur zu Personen, zu Entwürfen anderer oder zu Inhalten mit
 * Passwort. Zählt auch der Inhalt, bei dem es hochgeladen wurde.
 *
 * @return string[]|null Inhalte, soweit Claude sie lesen kann
 */
function ekg_claude_bild_orte( WP_Post $bild ): ?array {
	static $einstellungen = null;
	$einstellungen ??= array_column( ekg_bild_einstellungen(), 'name', 'id' );
	$inhalte = array_filter( array_map( static fn( int $id ): ?WP_Post => $id ? get_post( $id ) : null, array_unique( array( (int) $bild->post_parent, ...array_keys( ekg_medien_verzeichnis()[ $bild->ID ] ?? array() ) ) ) ), static fn( ?WP_Post $p ): bool => $p && $p->ID !== $bild->ID );
	$offen   = array_filter( $inhalte, 'ekg_claude_bildort_offen' );
	if ( $inhalte && ! $offen && ! isset( $einstellungen[ $bild->ID ] ) ) {
		return null;
	}
	$orte = array_map( 'ekg_claude_zeile', array_values( array_filter( $offen, 'ekg_claude_lesbar' ) ) );
	return isset( $einstellungen[ $bild->ID ] ) ? array( ...$orte, $einstellungen[ $bild->ID ] ) : $orte;
}

function ekg_claude_bildort_offen( WP_Post $p ): bool {
	return ekg_claude_lesbar( $p ) || ( 'person' !== $p->post_type && 'publish' === $p->post_status && '' === $p->post_password && ! get_post_meta( $p->ID, 'ekg_ausgeblendet', true ) );
}

function ekg_claude_werkzeuge_bilder(): array {
	$text = static fn( int $laenge, string $beschreibung ): array => array( 'type' => 'string', 'maxLength' => $laenge, 'description' => $beschreibung );
	return array(
		'bilder_suchen' => array(
			'titel'   => 'Bilder suchen',
			'text'    => 'Findet Bilder der Mediathek und zeigt ihre Angaben (Copyright, Alternativtext, Titel, Beschriftung) und wo sie verwendet werden. Ohne Angabe die neuesten zuerst, je 50.',
			'angaben' => array(
				'suche'                => $text( 200, 'Wörter in Titel, Dateiname, Alternativtext, Beschriftung oder Beschreibung, alle müssen vorkommen' ),
				'copyright'            => $text( 200, 'Nur Bilder, deren Copyright diesen Text enthält. Groß und klein ist egal.' ),
				'ohne_copyright'       => array( 'type' => 'boolean', 'description' => 'Nur Bilder, bei denen das Copyright fehlt' ),
				'ohne_alternativtext'  => array( 'type' => 'boolean', 'description' => 'Nur Bilder ohne Alternativtext' ),
				'seite'                => array( 'type' => 'integer', 'minimum' => 1 ),
			),
			'pflicht' => array(),
			'liest'   => true,
			'tun'     => 'ekg_claude_bilder_suchen',
		),
		'bilder_aendern' => array(
			'titel'   => 'Angaben an Bildern vorschlagen',
			'text'    => 'Schlägt neue Angaben für ein oder mehrere Bilder vor, bis zu 100 auf einmal. Sie gelten erst nach der Freigabe. Nur mitschicken, was sich ändert. Alternativtext und Beschriftung gelten für Beitragsbilder und für neu eingefügte Bilder. Bei Bildern, die schon im Text einer Seite stehen, gehören sie zur Seite und werden mit aenderung_vorschlagen geändert.',
			'angaben' => array(
				'bilder' => array( 'type' => 'array', 'minItems' => 1, 'maxItems' => 100, 'items' => array( 'type' => 'object', 'additionalProperties' => false, 'required' => array( 'id' ), 'properties' => array(
					'id'                => array( 'type' => 'integer', 'description' => 'Nummer aus bilder_suchen' ),
					'copyright'         => array( 'minLength' => 1 ) + $text( 300, 'Steht beim Bild. Nur eintragen, was die Person nennt oder was sicher belegt ist.' ),
					'copyright_link'    => $text( 500, 'Adresse, nur wenn die Lizenz einen Link verlangt. Leer = entfernen' ),
					'alternativtext'    => $text( 400, 'Was auf dem Bild zu sehen ist, für Menschen, die es nicht sehen' ),
					'titel'             => array( 'minLength' => 1 ) + $text( 200, 'Name in der Mediathek' ),
					'beschriftung'      => $text( 500, 'Bildunterschrift' ),
					'beschreibung'      => $text( 2000, 'Nur in der Mediathek' ),
					'nicht_beschneiden' => array( 'type' => 'boolean', 'description' => 'Ja bei Plakaten, Logos und Bildern mit Schrift' ),
				) ) ),
				'notiz'  => ekg_claude_notiz_schema(),
			),
			'pflicht' => array( 'bilder', 'notiz' ),
			'liest'   => false,
			'tun'     => 'ekg_claude_bilder_aendern',
		),
	);
}

function ekg_claude_bilder_suchen( array $a ): string {
	$hat     = static fn( string $text, string $wort ): bool => '' === $wort || false !== mb_stripos( $text, $wort );
	$woerter = preg_split( '/\s+/u', trim( $a['suche'] ?? '' ) );
	$treffer = array();
	$zu      = 0;
	foreach ( get_posts( array( 'post_type' => 'attachment', 'post_status' => 'inherit', 'post_mime_type' => 'image', 'numberposts' => -1 ) ) as $p ) {
		$w     = ekg_claude_bild_werte( $p->ID );
		$datei = wp_basename( (string) get_attached_file( $p->ID ) );
		$alles = implode( ' ', array( $w['titel'], $datei, $w['alternativtext'], $w['beschriftung'], $w['beschreibung'] ) );
		if ( ( ! empty( $a['ohne_copyright'] ) && ! ekg_copyright_fehlt( $p->ID ) ) || ( ! empty( $a['ohne_alternativtext'] ) && '' !== trim( $w['alternativtext'] ) ) || ! $hat( $w['copyright'], trim( $a['copyright'] ?? '' ) ) || array_filter( $woerter, static fn( string $wort ): bool => ! $hat( $alles, $wort ) ) ) {
			continue;
		}
		$orte = ekg_claude_bild_orte( $p );
		if ( null === $orte ) {
			++$zu;
			continue;
		}
		$treffer[] = array( $p, $w, $datei, $orte );
	}
	$offen = array();
	foreach ( ekg_claude_vorschlaege( 'bild' ) as $v ) {
		$offen += $v['ziele'];
	}
	$seite = $a['seite'] ?? 1;
	$z     = array( count( $treffer ) . ( 1 === count( $treffer ) ? ' Bild.' : ' Bilder.' ) . ( $zu ? " Dazu $zu, die nur bei Personen oder in nicht öffentlichen Inhalten stehen und hier nicht erscheinen." : '' ) );
	foreach ( array_slice( $treffer, 50 * ( $seite - 1 ), 50 ) as [ $p, $w, $datei, $orte ] ) {
		$zeile = "- [{$p->ID}] {$w['titel']} ($datei)";
		foreach ( $w as $angabe => $wert ) {
			if ( 'titel' !== $angabe && ( '' !== $wert || in_array( $angabe, array( 'copyright', 'alternativtext' ), true ) ) ) {
				$zeile .= "\n  " . $angabe . ': ' . ( '' === $wert ? 'fehlt' : $wert );
			}
		}
		$zeile .= $orte ? "\n  Verwendet in: " . implode( '; ', $orte ) : '';
		foreach ( $offen[ $p->ID ]['neu'] ?? array() as $angabe => $wert ) {
			$zeile .= "\n  Offener Vorschlag, $angabe: " . ( '' === $wert ? 'leer' : $wert );
		}
		$z[] = $zeile;
	}
	return implode( "\n", $z ) . ( count( $treffer ) > 50 * $seite ? "\n\nWeitere mit seite=" . ( $seite + 1 ) . '.' : '' );
}

function ekg_claude_bilder_aendern( array $a ): string {
	$neu = array();
	foreach ( $a['bilder'] as $b ) {
		$id = $b['id'];
		$p  = get_post( $id );
		if ( ! $p || ! wp_attachment_is_image( $p ) || null === ekg_claude_bild_orte( $p ) ) {
			throw new EKG_Claude_Fehler( "Ein Bild $id gibt es nicht, oder es ist nicht öffentlich." );
		}
		if ( ! current_user_can( 'edit_post', $id ) ) {
			throw new EKG_Claude_Fehler( "Das Bild $id darf die verbundene Person nicht ändern." );
		}
		unset( $b['id'] );
		if ( ! $b || isset( $neu[ $id ] ) ) {
			throw new EKG_Claude_Fehler( $b ? "Das Bild $id steht zweimal in der Liste." : "Zum Bild $id fehlt, was sich ändern soll." );
		}
		foreach ( $b as $angabe => $wert ) {
			$b[ $angabe ] = trim( match ( $angabe ) {
				'nicht_beschneiden'            => $wert ? 'ja' : '',
				'copyright_link'               => esc_url_raw( trim( $wert ), array( 'http', 'https' ) ),
				'beschriftung', 'beschreibung' => sanitize_textarea_field( $wert ),
				default                        => sanitize_text_field( $wert ),
			} );
			if ( '' === $b[ $angabe ] && ( in_array( $angabe, array( 'copyright', 'titel' ), true ) || ( 'copyright_link' === $angabe && '' !== trim( $wert ) ) ) ) {
				throw new EKG_Claude_Fehler( "Beim Bild $id ist „{$angabe}“ leer oder ungültig." );
			}
		}
		$neu[ $id ] = $b;
	}
	[ $vorschlag, $ziele ] = ekg_claude_vorschlagen( 'bild', $neu, $a['notiz'] );
	if ( ! $vorschlag ) {
		return 'Der frühere Vorschlag ist zurückgenommen, es bleibt alles, wie es ist.';
	}
	$gleich = array_diff( array_keys( $neu ), $ziele );
	return 'Eingereicht: Angaben für ' . ( 1 === count( $ziele ) ? 'ein Bild stehen' : count( $ziele ) . ' Bilder stehen' ) . ' unter „Zur Freigabe“ und gelten erst danach.' . ( $gleich ? ' Ohne Änderung, weil es schon so dasteht: ' . implode( ', ', $gleich ) . '.' : '' )
		. "\nPrüfen und freigeben: " . ekg_claude_vorschlag_url( $vorschlag ) . "\nDer Link braucht eine Anmeldung an der Website.";
}
