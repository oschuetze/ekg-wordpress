<?php
/** Erkennt Bibelstelle, Abendmahl, Taufe, Kinderkirche, Kirchencafé und Ankommen in Notiz und Diensten. Die Notiz selbst wird nicht gespeichert. */
defined( 'ABSPATH' ) || exit;

function ekg_ct_bibelstelle( string $text ): string {
	// Kürzel und volle Namen, Ausgabe immer mit vollem Namen.
	$buecher = array(
		'Mose' => 'Mose|Mos', 'Josua' => 'Josua|Jos', 'Richter' => 'Richter|Ri', 'Rut' => 'Ruth?', 'Samuel' => 'Samuel|Sam', 'Könige' => 'Könige?|Kön', 'Chronik' => 'Chronik|Chr',
		'Esra' => 'Esra', 'Nehemia' => 'Nehemia|Neh', 'Ester' => 'Esther?', 'Hiob' => 'Hiob|Hi', 'Psalm' => 'Psalm(?:en)?|Ps', 'Sprüche' => 'Sprüche|Spr', 'Prediger' => 'Prediger|Pred|Koh', 'Hoheslied' => 'Hoheslied|Hld',
		'Jesaja' => 'Jesaja|Jes', 'Jeremia' => 'Jeremia|Jer', 'Klagelieder' => 'Klagelieder|Klgl', 'Hesekiel' => 'Hesekiel|Hes|Ezechiel|Ez', 'Daniel' => 'Daniel|Dan', 'Hosea' => 'Hosea|Hos', 'Joel' => 'Joel', 'Amos' => 'Amos|Am',
		'Obadja' => 'Obadja|Obd', 'Jona' => 'Jona', 'Micha' => 'Micha|Mi', 'Nahum' => 'Nahum|Nah', 'Habakuk' => 'Habakuk|Hab', 'Zefanja' => 'Zefanja|Zef', 'Haggai' => 'Haggai|Hag', 'Sacharja' => 'Sacharja|Sach', 'Maleachi' => 'Maleachi|Mal',
		'Matthäus' => 'Matthäus|Matth?|Mt', 'Markus' => 'Markus|Mk', 'Lukas' => 'Lukas|Luk|Lk', 'Johannes' => 'Johannes|Joh', 'Apostelgeschichte' => 'Apostelgeschichte|Apg', 'Römer' => 'Römer|Röm', 'Korinther' => 'Korinther|Kor',
		'Galater' => 'Galater|Gal', 'Epheser' => 'Epheser|Eph', 'Philipper' => 'Philipper|Phil', 'Kolosser' => 'Kolosser|Kol', 'Thessalonicher' => 'Thessalonicher|Thess', 'Timotheus' => 'Timotheus|Tim', 'Titus' => 'Titus|Tit',
		'Philemon' => 'Philemon|Phlm', 'Petrus' => 'Petrus|Petr?', 'Hebräer' => 'Hebräer|Hebr', 'Jakobus' => 'Jakobus|Jak', 'Judas' => 'Judas|Jud', 'Offenbarung' => 'Offenbarung|Offb',
	);
	$nummeriert = array( 'Mose' => 5, 'Samuel' => 2, 'Könige' => 2, 'Chronik' => 2, 'Korinther' => 2, 'Thessalonicher' => 2, 'Timotheus' => 2, 'Petrus' => 2, 'Johannes' => 3 );
	$bester     = null;
	foreach ( $buecher as $name => $muster ) {
		$nr = isset( $nummeriert[ $name ] ) ? '(?:([1-' . $nummeriert[ $name ] . '])\.?\s*)' . ( 'Johannes' === $name ? '?' : '' ) : '()';
		// Kapitel mit Vers. Nur ein Kapitel ohne Vers gilt allein bei Psalmen, sonst wären es zu viele Fehltreffer.
		$vers = '(\d{1,3})\s*[,:]\s*(\d{1,3}[a-c]?(?:\s*[-–.+]\s*\d{1,3}[a-c]?)*)';
		$vers = 'Psalm' === $name ? '(\d{1,3})(?:\s*[,:]\s*(\d{1,3}[a-c]?(?:\s*[-–.+]\s*\d{1,3}[a-c]?)*))?' : $vers;
		if ( preg_match( '/(?<![\p{L}\d])' . $nr . '(?:' . $muster . ')\.?\s*' . $vers . '/u', $text, $t, PREG_OFFSET_CAPTURE ) && ( ! $bester || $t[0][1] < $bester[0] ) ) {
			$verse  = isset( $t[3] ) && $t[3][1] >= 0 ? ',' . str_replace( '–', '-', preg_replace( '/\s+/', '', $t[3][0] ) ) : '';
			$bester = array( $t[0][1], ( $t[1][0] ? $t[1][0] . '. ' : '' ) . $name . ' ' . $t[2][0] . $verse );
		}
	}
	return $bester[1] ?? '';
}

/** @return array{ekg_bibelstelle:string, ekg_abendmahl:bool, ekg_taufe:bool} */
function ekg_ct_notiz_lesen( string $notiz, string $titel = '' ): array {
	$text = html_entity_decode( wp_strip_all_tags( str_replace( array( '<br>', '<br/>', '<br />', '</p>' ), "\n", $notiz ) ), ENT_QUOTES | ENT_HTML5, 'UTF-8' );
	$alles = $text . "\n" . $titel;
	$ohne  = '(?<!kein )(?<!keine )(?<!ohne )';
	return array(
		'ekg_bibelstelle' => ekg_ct_bibelstelle( $text ),
		'ekg_abendmahl'   => (bool) preg_match( '/' . $ohne . '\b(?:heiliges )?abendmahl/iu', $alles ),
		'ekg_taufe'       => (bool) preg_match( '/' . $ohne . '\b(?:taufen?|taufgottesdienst|tauffest)\b/iu', $alles ),
	);
}

/** Kommt das Angebot im Text vor? null = nein, false = ausdrücklich keines. */
function ekg_ct_erwaehnt( string $text, string $muster ): ?bool {
	if ( preg_match( '/\b(?:keine?|ohne) ' . $muster . '/iu', $text ) ) {
		return false;
	}
	// „Krippenspiel der Kinderkirche“ ist kein Angebot neben dem Gottesdienst.
	return preg_match( '/(?<!der )\b' . $muster . '/iu', $text ) ? true : null;
}

/**
 * Ist einer dieser Dienste eingeplant? Es zählt der Platz im Dienstplan, auch ein noch unbesetzter.
 * Steht statt einer Person „KEINE …“ darin, fällt das Angebot aus. Namen werden weder gespeichert noch weitergegeben.
 *
 * @param int[] $nummern Auslösende Dienste
 */
function ekg_ct_dienst_geplant( array $ereignis, array $nummern ): ?bool {
	$geplant = null;
	foreach ( (array) ( $ereignis['eventServices'] ?? array() ) as $d ) {
		if ( ! in_array( (int) ( $d['serviceId'] ?? 0 ), $nummern, true ) ) {
			continue;
		}
		if ( empty( $d['personId'] ) && preg_match( '/\b(?:keine?r?|nicht|ohne|entfällt|fällt aus|ausfall)\b/iu', (string) ( $d['name'] ?? '' ) ) ) {
			return false;
		}
		$geplant = true;
	}
	return $geplant;
}

/**
 * Nummern der Dienste, die ein Angebot auslösen. Solange niemand ausgewählt hat, zählt der Name, zum Beispiel „Kinderkirche 1“.
 *
 * @param string                 $angebot kinderkirche oder kirchencafe
 * @param array<int,string>|null $namen   Dienste aus ChurchTools, null = unbekannt
 * @return int[]|null null = weder ausgewählt noch erkennbar
 */
function ekg_ct_ausloeser( string $angebot, ?array $namen ): ?array {
	$gewaehlt = EKG_CT_Api::optionen()[ 'dienste_' . $angebot ];
	if ( null !== $gewaehlt ) {
		return ekg_ct_nummern( $gewaehlt );
	}
	$muster = array( 'kinderkirche' => '/kinderkirche/iu', 'kirchencafe' => '/kirchen?-?caf/iu' )[ $angebot ];
	return null === $namen ? null : array_map( 'intval', array_keys( array_filter( $namen, static fn( $n ) => (bool) preg_match( $muster, (string) $n ) ) ) );
}

/**
 * Was gibt es rund um den Gottesdienst? „Keine …“ in der Notiz gilt zuerst, dann der Dienstplan, dann eine Erwähnung in Notiz oder Titel.
 * Zum Ankommen gibt es keinen eigenen Dienst: Der Kaffee dafür kommt vom Kirchencafé.
 *
 * @param array{kinderkirche:int[]|null, kirchencafe:int[]|null} $ausloeser Fehlt eine Angabe (null), bleibt dieses Angebot unverändert.
 * @return array{ekg_kinderkirche?:bool, ekg_kirchencafe?:bool, ekg_ankommen?:bool}
 */
function ekg_ct_angebote( array $ereignis, string $titel, array $ausloeser ): array {
	$text = html_entity_decode( wp_strip_all_tags( ( $ereignis['note'] ?? '' ) . "\n" . ( $ereignis['description'] ?? '' ) . "\n" . $titel ), ENT_QUOTES | ENT_HTML5, 'UTF-8' );
	$gibt = static function ( string $angebot, string $muster ) use ( $ereignis, $ausloeser, $text ): bool {
		$notiz = ekg_ct_erwaehnt( $text, $muster );
		return false === $notiz ? false : ( ekg_ct_dienst_geplant( $ereignis, $ausloeser[ $angebot ] ) ?? (bool) $notiz );
	};
	$felder = array();
	if ( null !== $ausloeser['kinderkirche'] ) {
		$felder['ekg_kinderkirche'] = $gibt( 'kinderkirche', 'kinderkirche' );
	}
	if ( null !== $ausloeser['kirchencafe'] ) {
		$felder['ekg_kirchencafe'] = $gibt( 'kirchencafe', 'kirchen?-?caf' );
		$felder['ekg_ankommen']    = ekg_ct_erwaehnt( $text, 'ankommen' ) ?? $felder['ekg_kirchencafe'];
	}
	return $felder;
}

/** Schlägt aus dem Titel die Gottesdienstform vor (Kürzel der Taxonomie). */
function ekg_ct_formen( string $titel ): array {
	$muster = array( 'im-gruenen' => 'im gr(?:ü|ue)nen', 'jugend' => 'jugend', 'kinderkirche' => 'kinderkirche', 'oekumenisch' => '(?:ö|oe)kum', 'senioren' => 'senioren', 'taufe' => '\btauf' );
	// Eigene Formen der Gemeinde: über „Erkennung im Titel“, sonst über den Namen.
	foreach ( get_terms( array( 'taxonomy' => 'gottesdiensttyp', 'hide_empty' => false ) ) as $t ) {
		$wort = trim( (string) get_term_meta( $t->term_id, 'ekg_erkennung', true ) );
		if ( $wort || ! isset( $muster[ $t->slug ] ) ) {
			$muster[ $t->slug ] = preg_quote( $wort ?: html_entity_decode( $t->name, ENT_QUOTES | ENT_HTML5, 'UTF-8' ), '/' );
		}
	}
	return array_keys( array_filter( $muster, static fn( $m ) => (bool) preg_match( '/' . $m . '/iu', $titel ) ) );
}

add_action( 'gottesdiensttyp_edit_form_fields', static function ( WP_Term $t ): void {
	wp_nonce_field( 'ekg_form', 'ekg_form_nonce' );
	printf( '<tr class="form-field"><th><label for="ekg-erkennung">Erkennung im Titel</label></th><td><input type="text" id="ekg-erkennung" name="ekg_erkennung" value="%s"><p class="description">Steht dieses Wort im Titel eines Gottesdienstes aus ChurchTools, bekommt er diese Form. Leer = der Name selbst.</p></td></tr>', esc_attr( (string) get_term_meta( $t->term_id, 'ekg_erkennung', true ) ) );
} );
add_action( 'edited_gottesdiensttyp', static function ( int $id ): void {
	if ( wp_verify_nonce( $_POST['ekg_form_nonce'] ?? '', 'ekg_form' ) ) {
		update_term_meta( $id, 'ekg_erkennung', sanitize_text_field( wp_unslash( $_POST['ekg_erkennung'] ?? '' ) ) );
	}
} );
