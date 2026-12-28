<?php
/**
 * Alles neben Titel, Text und Auszug: Kategorien, Bereich, Zuordnungen, Fristen und die Felder eines Termins.
 * Nur was es auf der Website schon gibt. Neue Kategorien, Räume oder Bereiche legt ein Mensch in der Verwaltung an.
 * Bilder, Anmeldeformular, Social Media und Push-Nachrichten hängen am Original und laufen über vorschlaege.php.
 */
defined( 'ABSPATH' ) || exit;

/** Angaben zu einem Termin für Claude => Feld in EKG Termine. */
const EKG_CLAUDE_TERMIN = array(
	'beginn'         => 'ekg_beginn',
	'ende'           => 'ekg_ende',
	'ganztags'       => 'ekg_ganztags',
	'ort'            => 'ekg_ort',
	'strasse'        => 'ekg_strasse',
	'plz'            => 'ekg_plz',
	'stadt'          => 'ekg_stadt',
	'eintritt'       => 'ekg_eintritt',
	'besonders'      => 'ekg_besonders',
	'abgesagt'       => 'ekg_abgesagt',
	'verborgen'      => 'ekg_ausgeblendet',
	'wiederholung'   => 'ekg_serie',
	'faellt_aus'     => 'ekg_serie_ausfall',
	'zusaetzlich_am' => 'ekg_serie_zusatz',
	'predigt'        => 'ekg_prediger',
	'orgel'          => 'ekg_orgel',
	'orgel_name'     => 'ekg_orgel_name',
	'namen_zeigen'   => 'ekg_prediger_zeigen',
	'musikteam'      => 'ekg_musikteam',
	'weitere_musik'  => 'ekg_musik',
	'bibelstelle'    => 'ekg_bibelstelle',
	'abendmahl'      => 'ekg_abendmahl',
	'taufe'          => 'ekg_taufe',
	'kinderkirche'   => 'ekg_kinderkirche',
	'kirchencafe'    => 'ekg_kirchencafe',
	'ankommen'       => 'ekg_ankommen',
);

/** Kürzel => Name aller Begriffe einer Taxonomie. */
function ekg_claude_begriffe( string $tax ): array {
	$t = taxonomy_exists( $tax ) ? get_terms( array( 'taxonomy' => $tax, 'hide_empty' => false ) ) : array();
	return is_array( $t ) ? array_map( static fn( $n ) => html_entity_decode( $n, ENT_QUOTES, 'UTF-8' ), wp_list_pluck( $t, 'name', 'slug' ) ) : array();
}

function ekg_claude_auswahl( array $namen, string $text ): array {
	return array( 'type' => 'string', 'enum' => array_map( 'strval', array_keys( $namen ) ), 'description' => $text . ' ' . implode( ', ', array_map( static fn( $k, $n ) => "$k = $n", array_keys( $namen ), $namen ) ) );
}

/** Mehrere Kürzel aus einer Auswahl. Die Liste ersetzt immer die bisherige. */
function ekg_claude_mehrfach( array $namen, string $text ): array {
	$eins = ekg_claude_auswahl( $namen, $text );
	return array( 'type' => 'array', 'maxItems' => 20, 'items' => array( 'type' => 'string', 'enum' => $eins['enum'] ), 'description' => $eins['description'] . '. Immer die ganze Liste, leer = keine' );
}

/**
 * Angaben, die es bei mehreren Arten von Inhalten gibt: Name => art (tax, meta oder spalte), ziel, typen, schema, pflicht.
 * Was die installierten Plugins nicht kennen, fehlt.
 */
function ekg_claude_angaben(): array {
	$tag   = array( 'type' => 'string', 'pattern' => '^(\d{4}-\d{2}-\d{2})?$' );
	$seite = array( 'type' => 'integer', 'minimum' => 0 );
	$f     = array(
		'bereich'              => array( 'tax', 'bereich', array( 'post', 'veranstaltung', 'page' ), ekg_claude_auswahl( ekg_bereich_namen(), 'Nachrichten, Termine und Seiten. Unterseiten haben den Bereich ihrer übergeordneten Seite und wechseln nicht von selbst mit.' ), true ),
		'auch_in'              => array( 'meta', 'ekg_auch_in', array( 'post', 'veranstaltung' ), ekg_claude_mehrfach( ekg_bereich_namen(), 'Nachrichten und Termine: weitere Bereiche, in denen der Inhalt zusätzlich erscheint.' ) ),
		'kategorien'           => array( 'tax', 'category', array( 'post' ), ekg_claude_mehrfach( ekg_claude_begriffe( 'category' ), 'Nachrichten:' ) ),
		'schlagwoerter'        => array( 'tax', 'post_tag', array( 'post' ), ekg_claude_mehrfach( ekg_claude_begriffe( 'post_tag' ), 'Nachrichten:' ) ),
		'gehoert_zu_seiten'    => array( 'meta', 'ekg_seite', array( 'post', 'veranstaltung' ), array( 'type' => 'array', 'maxItems' => 20, 'items' => array( 'type' => 'integer' ), 'description' => 'Nachrichten und Termine: Nummern der Seiten, auf denen sie zusätzlich erscheinen. Immer die ganze Liste, leer = keine' ) ),
		'sichtbar_bis'         => array( 'meta', 'ekg_sichtbar_bis', array( 'post' ), $tag + array( 'description' => 'Nachrichten: letzter Tag in Listen und auf der Startseite, JJJJ-MM-TT, leer = unbegrenzt' ) ),
		'hervorheben_bis'      => array( 'meta', 'ekg_hervorheben_bis', array( 'post', 'page' ), $tag + array( 'description' => 'Nachrichten und Seiten: bis zu diesem Tag auf der Startseite hervorheben, JJJJ-MM-TT, leer = nicht' ) ),
		'uebergeordnete_seite' => array( 'spalte', 'post_parent', array( 'page' ), $seite + array( 'description' => 'Seiten: Nummer der übergeordneten Seite, 0 = oberste Ebene. Bei einer vorhandenen Seite ändert sich dadurch ihre Adresse und die ihrer Unterseiten, Links darauf mitändern.' ) ),
		'reihenfolge'          => array( 'spalte', 'menu_order', array( 'page' ), $seite + array( 'maximum' => 9999, 'description' => 'Seiten: Platz unter den Nachbarseiten, die kleinste Zahl steht vorn' ) ),
		'terminart'            => array( 'tax', 'terminart', array( 'veranstaltung' ), ekg_claude_mehrfach( ekg_claude_begriffe( 'terminart' ), 'Termine, meist genau eine:' ) ),
		'gottesdienstform'     => array( 'tax', 'gottesdiensttyp', array( 'veranstaltung' ), ekg_claude_mehrfach( ekg_claude_begriffe( 'gottesdiensttyp' ), 'Gottesdienste:' ) ),
		'ausgabe'              => array( 'meta', 'ekg_ausgabe', array( 'gemeindebrief' ), array( 'type' => 'string', 'description' => 'Gemeindebriefe: Monat der Ausgabe, JJJJ-MM' ), true ),
		'heft'                 => array( 'meta', 'ekg_heft', array( 'gemeindebrief' ), array( 'type' => 'string', 'description' => 'Gemeindebriefe: Heftnummer wie 1/2027' ) ),
		'zeitraum'             => array( 'meta', 'ekg_zeitraum', array( 'gemeindebrief' ), array( 'type' => 'string', 'maxLength' => 100, 'description' => 'Gemeindebriefe: Monate, für die das Heft gilt, wie auf dem Umschlag' ) ),
	);
	$liste = array();
	foreach ( $f as $name => $x ) {
		[ $art, $ziel, $typen, $schema ] = $x;
		$typen = array_values( array_filter( array_intersect( $typen, ekg_claude_typen() ), static fn( string $typ ): bool => match ( $art ) {
			'tax'   => is_object_in_taxonomy( $typ, $ziel ),
			'meta'  => registered_meta_key_exists( 'post', $ziel, $typ ),
			default => true,
		} ) );
		if ( $typen && array() !== ( $schema['enum'] ?? $schema['items']['enum'] ?? null ) ) {
			$liste[ $name ] = array( 'art' => $art, 'ziel' => $ziel, 'typen' => $typen, 'schema' => $schema, 'pflicht' => $x[4] ?? false );
		}
	}
	return $liste;
}

/** Beschreibung von „termin“ für die Werkzeuge. */
function ekg_claude_termin_schema(): array {
	$zeit   = '\d{4}-\d{2}-\d{2}T\d{2}:\d{2}';
	$text   = static fn( int $laenge, string $was ): array => array( 'type' => 'string', 'maxLength' => $laenge, 'description' => $was );
	$ja     = static fn( string $was ): array => array( 'type' => 'boolean', 'description' => $was );
	$tage   = static fn( string $was ): array => array( 'type' => 'array', 'maxItems' => 100, 'items' => array( 'type' => 'string', 'pattern' => '^\d{4}-\d{2}-\d{2}$' ), 'description' => $was . ', JJJJ-MM-TT. Immer die ganze Liste, leer = keine' );
	$raeume = ekg_claude_begriffe( 'raum' );
	$felder = array(
		'beginn'         => array( 'type' => 'string', 'pattern' => "^$zeit$", 'description' => 'Ortszeit, JJJJ-MM-TTThh:mm. Bei Wiederholungen der erste Termin' ),
		'ende'           => array( 'type' => 'string', 'pattern' => "^($zeit)?$", 'description' => 'Wie beginn, leer = keine Angabe' ),
		'ganztags'       => $ja( 'Ohne Uhrzeit' ),
		'ort'            => $text( 150, 'Nur wenn es kein eigener Raum ist, zum Beispiel „Rathausplatz“. Ersetzt Raum und bisherige Adresse, deshalb strasse, plz und stadt gleich mit angeben, soweit bekannt.' ),
		'strasse'        => $text( 150, 'Straße und Hausnummer zu „ort“' ),
		'plz'            => $text( 10, 'Postleitzahl zu „ort“' ),
		'stadt'          => $text( 100, 'Stadt oder Gemeinde zu „ort“' ),
		'eintritt'       => $text( 50, 'Leer = keine Angabe, „frei“ oder der Betrag in Euro' ),
		'besonders'      => $ja( 'Besondere Veranstaltung: steht bis zum Ende hervorgehoben auf der Startseite' ),
		'abgesagt'       => $ja( 'Der ganze Termin ist abgesagt, bei Wiederholungen alle. Einzelne Tage gehören in faellt_aus.' ),
		'verborgen'      => $ja( 'Fehlt in Kalender, Listen und Abo. Nach der Freigabe kannst du den Termin nicht mehr lesen.' ),
		'wiederholung'   => $text( 200, 'Regel nach iCal (RRULE) mit FREQ (DAILY, WEEKLY, MONTHLY, YEARLY), INTERVAL, BYDAY, BYMONTHDAY und UNTIL=JJJJMMTT oder COUNT, zum Beispiel FREQ=WEEKLY;BYDAY=TU;UNTIL=20270720 oder FREQ=MONTHLY;BYDAY=1SU. Leer = keine Wiederholung' ),
		'faellt_aus'     => $tage( 'Tage, an denen eine Wiederholung ausfällt' ),
		'zusaetzlich_am' => $tage( 'Zusätzliche Tage außerhalb der Regel' ),
		'predigt'        => $text( 150, 'Wer predigt' ),
		'orgel'          => $ja( 'Mit Orgel' ),
		'orgel_name'     => $text( 150, 'Wer Orgel spielt, erscheint nur mit orgel' ),
		'namen_zeigen'   => $ja( 'Namen zu Predigt und Orgel auf der Website zeigen' ),
		'musikteam'      => $ja( 'Mit Musikteam' ),
		'weitere_musik'  => $text( 200, 'Mit Komma getrennt, zum Beispiel „Kirchenchor, Violine“' ),
		'bibelstelle'    => $text( 100, 'Zum Beispiel „1. Könige 8,22-28“' ),
		'abendmahl'      => $ja( 'Mit Abendmahl' ),
		'taufe'          => $ja( 'Mit Taufe' ),
		'kinderkirche'   => $ja( 'Kinderkirche parallel' ),
		'kirchencafe'    => $ja( 'Kirchencafé im Anschluss' ),
		'ankommen'       => $ja( 'Ankommen vor Beginn' ),
	);
	return array_intersect_key( $felder, ekg_claude_termin_felder() ) + ( $raeume ? array( 'raum' => ekg_claude_mehrfach( $raeume, 'Eigene Räume, ersetzt „ort“ und dessen Adresse:' ) ) : array() );
}

/** Die Angaben zu Terminen, die das installierte EKG Termine kennt. */
function ekg_claude_termin_felder(): array {
	return function_exists( 'ekg_termine_felder' ) ? array_intersect( EKG_CLAUDE_TERMIN, array_keys( ekg_termine_felder() ) ) : array();
}

/* ---------- Lesen ---------- */

/** @return string[] Werte einer Angabe, sortiert */
function ekg_claude_angabe_wert( int $id, array $f ): array {
	$w = match ( $f['art'] ) {
		'tax'   => wp_get_object_terms( $id, $f['ziel'], array( 'fields' => 'slugs' ) ),
		'meta'  => get_post_meta( $id, $f['ziel'] ),
		default => array( get_post( $id )->{$f['ziel']} ),
	};
	return ekg_claude_werteliste( is_array( $w ) ? $w : array() );
}

/** @return string[] */
function ekg_claude_werteliste( array $w ): array {
	$w = array_values( array_unique( array_filter( array_map( 'strval', $w ), 'strlen' ) ) );
	sort( $w, SORT_STRING );
	return $w;
}

/** Namen erscheinen nur, wenn sie auch auf der Website stehen. */
function ekg_claude_name_verborgen( int $id, string $angabe ): bool {
	return ( in_array( $angabe, array( 'predigt', 'orgel_name' ), true ) && ! get_post_meta( $id, 'ekg_prediger_zeigen', true ) )
		|| ( 'orgel_name' === $angabe && ! get_post_meta( $id, 'ekg_orgel', true ) );
}

/** Zeilen „Name: Wert“ in der Form, in der Claude sie auch einreicht. */
function ekg_claude_angaben_zeilen( WP_Post $p ): array {
	$z = array();
	foreach ( ekg_claude_angaben() as $name => $f ) {
		if ( ! in_array( $p->post_type, $f['typen'], true ) ) {
			continue;
		}
		$werte = ekg_claude_angabe_wert( $p->ID, $f );
		if ( 'gehoert_zu_seiten' === $name || ( 'uebergeordnete_seite' === $name && array( '0' ) !== $werte ) ) {
			$werte = array_map( static function ( string $id ): string {
				$s = get_post( (int) $id );
				return $id . ' (' . ( $s && ekg_claude_lesbar( $s ) ? ekg_claude_titel( $s ) : 'nicht öffentlich' ) . ')';
			}, $werte );
		}
		$z[] = "- $name: " . ( implode( ', ', $werte ) ?: 'leer' );
	}
	if ( 'veranstaltung' !== $p->post_type ) {
		return $z;
	}
	$z[]    = '- termin, was hier fehlt, ist leer oder nein:';
	$raeume = ekg_claude_angabe_wert( $p->ID, array( 'art' => 'tax', 'ziel' => 'raum' ) );
	if ( $raeume ) {
		$z[] = '  - raum: ' . implode( ', ', $raeume );
	}
	foreach ( ekg_claude_termin_felder() as $angabe => $feld ) {
		$wert = (string) get_post_meta( $p->ID, $feld, true );
		$ja   = 'boolean' === ekg_termine_felder()[ $feld ][0];
		if ( 'namen_zeigen' === $angabe ? '' === $wert : '' !== $wert ) {
			$z[] = "  - $angabe: " . ( ekg_claude_name_verborgen( $p->ID, $angabe ) ? 'eingetragen, steht aber nicht auf der Website' : ( $ja ? ( $wert ? 'ja' : 'nein' ) : $wert ) );
		}
	}
	return $z;
}

/* ---------- Prüfen ---------- */

/**
 * Prüft die allgemeinen Angaben und liefert nur, was sich ändert.
 *
 * @param int $id       Fassung, die geändert wird, 0 bei neuen Inhalten.
 * @param int $original Nummer des Inhalts auf der Website, 0 bei neuen.
 * @return array<string, string[]>
 */
function ekg_claude_angaben_pruefen( array $a, string $typ, int $id, int $original ): array {
	$neu = array();
	foreach ( ekg_claude_angaben() as $name => $f ) {
		if ( ! array_key_exists( $name, $a ) ) {
			continue;
		}
		if ( ! in_array( $typ, $f['typen'], true ) ) {
			if ( ! empty( $a[ $name ] ) ) {
				throw new EKG_Claude_Fehler( "„{$name}“ gibt es bei dieser Art von Inhalt nicht." );
			}
			continue;
		}
		$alt   = $id ? ekg_claude_angabe_wert( $id, $f ) : array();
		$werte = ekg_claude_werteliste( (array) $a[ $name ] );
		if ( 'meta' === $f['art'] ) {
			foreach ( $werte as $i => $wert ) {
				$werte[ $i ] = (string) sanitize_meta( $f['ziel'], $wert, 'post', $typ );
				if ( '' === $werte[ $i ] ) {
					throw new EKG_Claude_Fehler( "„{$name}“ ist nicht gültig: $wert" );
				}
			}
			$werte = ekg_claude_werteliste( $werte );
		}
		if ( ! $werte && $f['pflicht'] ) {
			throw new EKG_Claude_Fehler( "„{$name}“ darf nicht leer sein." );
		}
		if ( in_array( $name, array( 'gehoert_zu_seiten', 'uebergeordnete_seite' ), true ) ) {
			foreach ( array_diff( $werte, $alt, 'uebergeordnete_seite' === $name ? array( '0' ) : array() ) as $seite ) {
				$s = ekg_claude_inhalt( (int) $seite );
				if ( 'page' !== $s->post_type || 'publish' !== $s->post_status ) {
					throw new EKG_Claude_Fehler( "[$seite] ist keine veröffentlichte Seite." );
				}
			}
		}
		if ( $werte !== $alt ) {
			$neu[ $name ] = $werte;
		}
	}

	$bereich = $neu['bereich'][0] ?? ( $id ? ekg_bereich_von( $id ) : EKG_HAUPTBEREICH );
	if ( isset( $neu['bereich'] ) && ! ekg_darf_bereich( get_current_user_id(), array( $bereich ) ) ) {
		throw new EKG_Claude_Fehler( 'Für den Bereich ' . ekg_claude_bereichname( $bereich ) . ' ist die verbundene Person nicht zuständig.' );
	}
	if ( 'page' === $typ && ( isset( $neu['bereich'] ) || isset( $neu['uebergeordnete_seite'] ) ) ) {
		$eltern = (int) ( $neu['uebergeordnete_seite'][0] ?? ( $id ? get_post( $id )->post_parent : 0 ) );
		if ( $eltern && $original && ( $eltern === $original || in_array( $original, get_post_ancestors( $eltern ), true ) ) ) {
			throw new EKG_Claude_Fehler( 'Eine Seite kann nicht unter sich selbst oder einer ihrer Unterseiten stehen.' );
		}
		if ( $eltern && $bereich !== ekg_bereich_von( $eltern ) ) {
			throw new EKG_Claude_Fehler( 'Eine Unterseite gehört zum Bereich der übergeordneten Seite: ' . ekg_claude_bereichname( ekg_bereich_von( $eltern ) ) . '. Bitte „bereich“ passend mit angeben.' );
		}
	}
	return $neu;
}

/** Prüft eine Wiederholung. Was die Website nicht rechnen kann, wird abgelehnt statt still weggelassen. */
function ekg_claude_serie_pruefen( string $regel, string $beginn ): string {
	if ( '' === trim( $regel ) ) {
		return '';
	}
	$teile = static function ( string $r ): array {
		$liste = array();
		foreach ( array_filter( explode( ';', strtoupper( (string) preg_replace( '/^RRULE:|\s+/i', '', $r ) ) ) ) as $teil ) {
			[ $k, $w ] = array_pad( explode( '=', $teil, 2 ), 2, '' );
			$w         = 'UNTIL' === $k ? substr( $w, 0, 8 ) : str_replace( '+', '', $w );
			$w         = explode( ',', $w );
			sort( $w );
			$liste[ $k ] = $w;
		}
		foreach ( array( 'INTERVAL' => '1', 'WKST' => 'MO' ) as $k => $vorgabe ) {
			if ( array( $vorgabe ) === ( $liste[ $k ] ?? null ) ) {
				unset( $liste[ $k ] );
			}
		}
		ksort( $liste );
		return $liste;
	};
	$sauber = ekg_serie_saeubern( $regel );
	if ( '' === $sauber || $teile( $sauber ) !== $teile( $regel ) ) {
		throw new EKG_Claude_Fehler( 'Diese „wiederholung“ kann die Website nicht berechnen. Möglich sind FREQ, INTERVAL, BYDAY, BYMONTHDAY und entweder UNTIL=JJJJMMTT oder COUNT.' );
	}
	$bis = ekg_serie_lesen( $sauber )['until'];
	if ( $bis && $bis < substr( $beginn, 0, 10 ) ) {
		throw new EKG_Claude_Fehler( 'Die Wiederholung endet vor dem ersten Termin.' );
	}
	return $sauber;
}

/**
 * Prüft Angaben zum Termin und liefert nur, was sich ändert.
 *
 * @param int $id Fassung, die geändert wird, 0 bei neuen Terminen.
 * @return array{meta:array<string,string|bool>, raum:string[]|null}
 */
function ekg_claude_termin_pruefen( array $t, int $id ): array {
	foreach ( array( 'beginn', 'ende' ) as $k ) {
		if ( ! empty( $t[ $k ] ) && ( '' === ekg_datum( substr( $t[ $k ], 0, 10 ) ) || substr( $t[ $k ], 11 ) > '23:59' || substr( $t[ $k ], 14 ) > '59' ) ) {
			throw new EKG_Claude_Fehler( "Das Datum oder die Uhrzeit bei „{$k}“ gibt es nicht." );
		}
	}
	foreach ( array( 'faellt_aus', 'zusaetzlich_am' ) as $k ) {
		if ( isset( $t[ $k ] ) ) {
			$t[ $k ] = ekg_claude_werteliste( $t[ $k ] );
			if ( array_filter( $t[ $k ], static fn( string $tag ): bool => '' === ekg_datum( $tag ) ) ) {
				throw new EKG_Claude_Fehler( "Einen Tag bei „{$k}“ gibt es nicht." );
			}
			$t[ $k ] = implode( ',', $t[ $k ] );
		}
	}
	$felder  = ekg_claude_termin_felder();
	$adresse = array( 'ort', 'strasse', 'plz', 'stadt' );
	$ort     = array_filter( array_intersect_key( $t, array_flip( $adresse ) ), static fn( string $w ): bool => '' !== trim( $w ) );
	if ( $ort && ! empty( $t['raum'] ) ) {
		throw new EKG_Claude_Fehler( 'Bitte entweder „raum“ oder „ort“ mit Adresse angeben.' );
	}
	// Eigener Raum und freier Ort schließen sich aus, sonst hätte der alte Ort Vorrang. Ein neuer Ort hat nicht die Adresse des alten.
	$anderer_ort = isset( $ort['ort'] ) && trim( $ort['ort'] ) !== ( $id ? (string) get_post_meta( $id, 'ekg_ort', true ) : '' );
	if ( ! empty( $t['raum'] ) || $anderer_ort ) {
		$t += array_fill_keys( $adresse, '' );
	}
	if ( $ort ) {
		$t['raum'] = array();
	}

	$wert = static fn( string $k ): string => (string) ( $t[ $k ] ?? ( $id ? get_post_meta( $id, $felder[ $k ], true ) : '' ) );
	if ( '' === $wert( 'beginn' ) ) {
		throw new EKG_Claude_Fehler( 'Ein Termin braucht „termin“ mit „beginn“.' );
	}
	if ( '' !== $wert( 'ende' ) && $wert( 'ende' ) <= $wert( 'beginn' ) ) {
		throw new EKG_Claude_Fehler( 'Das Ende liegt nicht nach dem Beginn. Wird der Beginn verschoben, bitte auch das Ende angeben.' );
	}
	if ( isset( $t['wiederholung'] ) ) {
		$t['wiederholung'] = ekg_claude_serie_pruefen( $t['wiederholung'], $wert( 'beginn' ) );
		if ( '' === $t['wiederholung'] ) {
			$t += array( 'faellt_aus' => '' );
		}
	}
	if ( ! empty( $t['faellt_aus'] ) && '' === $wert( 'wiederholung' ) && '' === $wert( 'zusaetzlich_am' ) ) {
		throw new EKG_Claude_Fehler( '„faellt_aus“ gibt es nur bei Terminen mit Wiederholung. Einen einzelnen Termin mit „abgesagt“ absagen.' );
	}

	$meta = array();
	foreach ( array_intersect_key( $felder, $t ) as $k => $feld ) {
		$neu = is_bool( $t[ $k ] ) ? $t[ $k ] : sanitize_text_field( $t[ $k ] );
		$alt = $id ? get_post_meta( $id, $feld, true ) : ekg_termine_felder()[ $feld ][1];
		if ( (string) $neu !== (string) $alt ) {
			$meta[ $feld ] = $neu;
		}
	}
	$raum = isset( $t['raum'] ) ? ekg_claude_werteliste( $t['raum'] ) : null;
	return array( 'meta' => $meta, 'raum' => null !== $raum && $raum !== ( $id ? ekg_claude_angabe_wert( $id, array( 'art' => 'tax', 'ziel' => 'raum' ) ) : array() ) ? $raum : null );
}

/* ---------- Schreiben ---------- */

/** Angaben, die in der Tabelle der Inhalte selbst stehen: Spalte => Zahl. */
function ekg_claude_angaben_spalten( array $neu ): array {
	$spalten = array();
	foreach ( array_intersect_key( ekg_claude_angaben(), $neu ) as $name => $f ) {
		if ( 'spalte' === $f['art'] ) {
			$spalten[ $f['ziel'] ] = (int) $neu[ $name ][0];
		}
	}
	return $spalten;
}

/** Schreibt Zuordnungen und Felder, die Spalten gehen mit dem Text zusammen. */
function ekg_claude_angaben_schreiben( int $id, array $neu ): void {
	foreach ( array_intersect_key( ekg_claude_angaben(), $neu ) as $name => $f ) {
		if ( 'tax' === $f['art'] ) {
			wp_set_object_terms( $id, $neu[ $name ], $f['ziel'] );
		} elseif ( 'meta' === $f['art'] ) {
			delete_post_meta( $id, $f['ziel'] );
			foreach ( $neu[ $name ] as $wert ) {
				add_post_meta( $id, $f['ziel'], wp_slash( $wert ) );
			}
		}
	}
}

function ekg_claude_termin_schreiben( int $id, array $felder ): void {
	foreach ( $felder['meta'] as $feld => $wert ) {
		update_post_meta( $id, $feld, wp_slash( $wert ) );
	}
	if ( null !== $felder['raum'] ) {
		wp_set_object_terms( $id, $felder['raum'], 'raum' );
	}
}

/** Meldet die nächsten Tage einer Wiederholung und Überschneidungen im Raum. */
function ekg_claude_termin_hinweis( int $id ): string {
	if ( 'veranstaltung' !== get_post_type( $id ) ) {
		return '';
	}
	$raeume  = wp_get_object_terms( $id, 'raum', array( 'fields' => 'ids' ) );
	$r       = new WP_REST_Request( 'POST', '/ekg/v1/raumpruefung' );
	$koerper = array( 'post' => $id, 'raeume' => is_array( $raeume ) ? $raeume : array() );
	foreach ( array( 'beginn', 'ende', 'serie', 'serie_ausfall' => 'ausfall', 'serie_zusatz' => 'zusatz' ) as $feld => $name ) {
		$koerper[ $name ] = (string) get_post_meta( $id, 'ekg_' . ( is_string( $feld ) ? $feld : $name ), true );
	}
	$r->set_body_params( $koerper );
	$d = (array) rest_do_request( $r )->get_data();
	return ( empty( $d['serie'] ) ? '' : "\nDer Termin findet " . $d['serie'] . ' statt. Die nächsten Tage: ' . ( implode( ', ', $d['naechste'] ) ?: 'keine' ) . '. Bitte mit der Person abgleichen.' )
		. ( empty( $d['konflikte'] ) ? '' : "\nAchtung, der Raum ist zu dieser Zeit schon belegt: " . implode( '; ', array_column( $d['konflikte'], 'text' ) ) . '. Bitte der Person sagen.' );
}
