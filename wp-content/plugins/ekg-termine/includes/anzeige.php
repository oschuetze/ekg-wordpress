<?php
/** Blöcke für Termine: Kalender, Listen, nächster Gottesdienst, Kopf der Terminseite. */
defined( 'ABSPATH' ) || exit;

function ekg_termin_url( array $t ): string {
	$url = get_permalink( $t['id'] );
	return get_post_meta( $t['id'], 'ekg_serie', true ) || get_post_meta( $t['id'], 'ekg_serie_zusatz', true ) ? add_query_arg( 'datum', substr( $t['beginn'], 0, 10 ), $url ) : $url;
}

/** Ort als Text: freier Ort, sonst die gewählten Räume. */
function ekg_termin_ort( int $id ): string {
	$ort = (string) get_post_meta( $id, 'ekg_ort', true );
	if ( '' !== $ort ) {
		return $ort;
	}
	$raeume = get_the_terms( $id, 'raum' );
	return is_array( $raeume ) ? implode( ', ', wp_list_pluck( $raeume, 'name' ) ) : '';
}

function ekg_termin_ist_mehrtaegig( array $t ): bool {
	return $t['ende'] && substr( $t['ende'], 0, 10 ) !== substr( $t['beginn'], 0, 10 );
}

function ekg_termin_uhr( array $t ): string {
	if ( get_post_meta( $t['id'], 'ekg_abgesagt', true ) ) {
		return 'fällt aus';
	}
	if ( ekg_termin_ist_mehrtaegig( $t ) ) {
		return 'bis ' . ekg_datum_text( $t['ende'], 'j. M' );
	}
	return get_post_meta( $t['id'], 'ekg_ganztags', true ) ? 'ganztägig' : ekg_uhr( substr( $t['beginn'], 11, 5 ) ) . "\u{a0}Uhr";
}

/** Wiederholung als Text, z. B. „jeden Montag und Mittwoch“. */
function ekg_termin_wiederholung( int $id ): string {
	return ekg_serie_text( (string) get_post_meta( $id, 'ekg_serie', true ), (string) get_post_meta( $id, 'ekg_beginn', true ) );
}

/** Farbklasse und sichtbarer Name der Terminart, damit die Farbe nie allein für etwas steht. */
function ekg_termin_art_html( int $id ): string {
	$name = ekg_terminart( $id )[1];
	return $name ? '<p class="artname">' . esc_html( $name ) . '</p>' : '';
}
function ekg_termin_klasse( int $id, string $klasse = '' ): string {
	$art = ekg_terminart( $id )[0];
	return trim( $klasse . ( $art ? ' art-' . $art : '' ) . ( get_post_meta( $id, 'ekg_besonders', true ) ? ' besonders' : '' ) . ( get_post_thumbnail_id( $id ) ? ' mit-foto' : '' ) . ( get_post_meta( $id, 'ekg_abgesagt', true ) ? ' abgesagt' : '' ) );
}

/** Datum und Uhrzeit ausgeschrieben, für die Terminseite. */
function ekg_termin_zeit_lang( array $t ): string {
	$ganztags = get_post_meta( $t['id'], 'ekg_ganztags', true );
	$uhr      = static fn( string $w ): string => $ganztags ? '' : ', ' . ekg_uhr( substr( $w, 11, 5 ) ) . "\u{a0}Uhr";
	if ( ekg_termin_ist_mehrtaegig( $t ) ) {
		return ekg_datum_text( $t['beginn'], 'l, j. F Y' ) . $uhr( $t['beginn'] ) . ' bis ' . ekg_datum_text( $t['ende'], 'l, j. F Y' ) . $uhr( $t['ende'] );
	}
	$text = ekg_datum_text( $t['beginn'], 'l, j. F Y' );
	if ( $ganztags ) {
		return $text;
	}
	return $text . ', ' . ekg_uhr( substr( $t['beginn'], 11, 5 ) ) . ( $t['ende'] ? ' bis ' . ekg_uhr( substr( $t['ende'], 11, 5 ) ) : '' ) . "\u{a0}Uhr";
}

function ekg_termin_kurztext( array $t ): string {
	$teile = array();
	$ort   = ekg_termin_ort( $t['id'] );
	if ( $ort ) {
		$teile[] = $ort;
	}
	$prediger = (string) get_post_meta( $t['id'], 'ekg_prediger', true );
	if ( $prediger && get_post_meta( $t['id'], 'ekg_prediger_zeigen', true ) ) {
		$teile[] = 'Predigt: ' . $prediger;
	}
	$teile[] = ekg_gottesdienst_musik( $t['id'] );
	$teile   = array_filter( $teile );
	$auszug = has_excerpt( $t['id'] ) ? get_the_excerpt( $t['id'] ) : '';
	return implode( ', ', $teile ) . ( $teile && $auszug ? '. ' : '' ) . $auszug;
}

/** Datum als ruhige Zahl mit Wochentag und Monat. Vorleseprogramme bekommen das volle Datum. */
function ekg_termin_datum( array $t ): string {
	return '<div class="datum"><span aria-hidden="true">' . esc_html( ekg_datum_text( $t['beginn'], 'D' ) ) . '</span><b aria-hidden="true">' . esc_html( ekg_datum_text( $t['beginn'], 'j' ) ) . '</b><span aria-hidden="true">' . esc_html( ekg_datum_text( $t['beginn'], 'M' ) ) . '</span><span class="sr-only">' . esc_html( ekg_datum_text( $t['beginn'], 'l, j. F Y' ) ) . '</span></div>';
}

/** Titel für die Ausgabe. Nach einem Schrägstrich darf die Zeile umbrechen, sonst reißt „Altjahrsabend/Silvester“ mitten im Wort. */
function ekg_titel_html( int $id ): string {
	return preg_replace( '~(?<=\pL)/(?=\pL)~u', '/<wbr>', esc_html( html_entity_decode( get_the_title( $id ), ENT_QUOTES | ENT_HTML5, 'UTF-8' ) ) );
}

function ekg_termin_titel( array $t ): string {
	return '<h3><a href="' . esc_url( ekg_termin_url( $t ) ) . '">' . ekg_titel_html( $t['id'] ) . '</a></h3>';
}

/** Zeile in einfachen Terminlisten. */
function ekg_termin_zeile( array $t ): string {
	return '<li>' . ekg_termin_datum( $t ) . '<div>' . ekg_termin_titel( $t ) . '<p>' . esc_html( ekg_termin_kurztext( $t ) ) . '</p></div><span class="uhr">' . esc_html( ekg_termin_uhr( $t ) ) . '</span></li>';
}

/** Zeile im Kalender, mit Foto, wenn es eines gibt. Besondere Veranstaltungen sind farbig hinterlegt, das Wort dazu hören nur Vorleseprogramme. */
function ekg_termin_eintrag( array $t ): string {
	$bild     = get_post_thumbnail_id( $t['id'] );
	$besonder = get_post_meta( $t['id'], 'ekg_besonders', true );
	return '<li class="' . esc_attr( ekg_termin_klasse( $t['id'] ) ) . '">' . ekg_termin_datum( $t ) . '<div>' . ekg_termin_art_html( $t['id'] ) . ( $besonder ? '<p class="sr-only">Besondere Veranstaltung</p>' : '' ) . ekg_termin_titel( $t ) . '<p>' . esc_html( ekg_termin_kurztext( $t ) ) . '</p></div>'
		. '<span class="uhr">' . esc_html( ekg_termin_uhr( $t ) ) . '</span>' . ( $bild ? '<div class="foto">' . (string) apply_filters( 'ekg_teaserbild', wp_get_attachment_image( $bild, 'medium', false, array( 'alt' => '' ) ), (int) $bild ) . ekg_bildnachweis_html( $bild ) . '</div>' : '' ) . '</li>';
}

/** Breites oder quadratisches Foto? Hochkant gilt ab demselben Maß wie in EKG Kern (bildausschnitt.php). */
function ekg_termin_foto_quer( int $id ): bool {
	$bild = get_post_thumbnail_id( $id );
	$mass = $bild ? (array) apply_filters( 'ekg_teaser_masse', wp_get_attachment_metadata( $bild ), $bild ) : array();
	return $bild && (int) ( $mass['height'] ?? 0 ) <= 1.1 * (int) ( $mass['width'] ?? 0 );
}

/** Eine Terminscheibe: großes Datum, Titel, Uhrzeit und Ort, mit Foto, wenn es eines gibt. */
function ekg_termin_scheibe( array $t, string $klasse ): string {
	$bild  = get_post_thumbnail_id( $t['id'] );
	$ort   = ekg_termin_ort( $t['id'] );
	$serie = ekg_termin_wiederholung( $t['id'] );
	return '<li class="' . esc_attr( ekg_termin_klasse( $t['id'], $klasse ) . ( ekg_termin_foto_quer( $t['id'] ) ? ' foto-quer' : '' ) ) . '">'
		. '<div class="tag" aria-hidden="true"><b>' . esc_html( ekg_datum_text( $t['beginn'], 'j' ) ) . '</b><span>' . esc_html( ekg_datum_text( $t['beginn'], 'l' ) ) . '</span><span>' . esc_html( ekg_datum_text( $t['beginn'], 'F' ) ) . '</span></div>'
		. '<div class="was">' . ekg_termin_art_html( $t['id'] ) . ekg_termin_titel( $t ) . '<p><span class="sr-only">' . esc_html( ekg_datum_text( $t['beginn'], 'l, j. F Y' ) ) . ', </span>' . esc_html( ekg_termin_uhr( $t ) . ( $ort ? ', ' . $ort : '' ) ) . '</p>' . ( $serie ? '<p class="serie">' . esc_html( $serie ) . '</p>' : '' ) . '</div>'
		. ( $bild ? '<div class="foto">' . (string) apply_filters( 'ekg_teaserbild', wp_get_attachment_image( $bild, 'large', false, array( 'alt' => '', 'sizes' => '(max-width:900px) 50vw, 320px' ) ), (int) $bild ) . ekg_bildnachweis_html( $bild ) . '</div>' : '' ) . '</li>';
}

/**
 * Verteilt Termine auf Reihen zu je drei Scheiben (b3 bis b12 = Breite in Zwölfteln). Termine mit Foto und besondere bekommen den meisten Platz.
 * Das einzige Foto einer Reihe steht wie unter „Aktuelles“ groß über zwei Zeilen („turm“), die beiden anderen Termine untereinander daneben, wenn es breit ist. Zwei breite Fotos teilen sich eine Zeile zur Hälfte („halb“).
 * Auf dem Handy stehen zwei Scheiben nebeneinander; „ganz“ füllt dort die Zeile.
 */
function ekg_termin_scheiben( array $termine ): string {
	$mit_foto = static fn( array $t ): bool => (bool) has_post_thumbnail( $t['id'] );
	$gewicht  = static fn( array $t ): int => 2 * (int) $mit_foto( $t ) + (int) (bool) get_post_meta( $t['id'], 'ekg_besonders', true );
	$klassen  = array();
	foreach ( array_chunk( $termine, 3, true ) as $nr => $reihe ) {
		$breiten = array( 1 => array( 12 ), 2 => array( 7, 5 ), 3 => count( array_filter( $reihe, $mit_foto ) ) > 1 ? array( 4, 4, 4 ) : array( 5, 4, 3 ) )[ count( $reihe ) ];
		$quer    = array_keys( array_filter( $reihe, static fn( array $t ): bool => ekg_termin_foto_quer( $t['id'] ) ) );
		if ( 3 === count( $reihe ) && 1 === count( $quer ) && 1 === count( array_filter( $reihe, $mit_foto ) ) ) {
			$seite = array_key_first( $reihe ) === $quer[0] ? ' links' : ' rechts';   // so bleibt die Reihenfolge nach Datum lesbar
			foreach ( $reihe as $i => $t ) {
				$klassen[ $i ] = $i === $quer[0] ? 'b7 turm' . $seite : 'b5 neben' . $seite;
			}
			continue;
		}
		$halb  = 2 === count( $reihe ) && 2 === count( $quer ) ? ' halb' : '';
		$folge = array_keys( $reihe );
		if ( $nr % 2 ) {
			$folge = array_reverse( $folge );   // jede zweite Reihe spiegelt die Breiten, damit die Fugen versetzt sind
		}
		usort( $folge, static fn( $a, $b ) => $gewicht( $reihe[ $b ] ) <=> $gewicht( $reihe[ $a ] ) );
		foreach ( $folge as $platz => $i ) {
			$klassen[ $i ] = 'b' . $breiten[ $platz ] . $halb;
		}
	}
	$letzter = count( $termine ) - 1;
	for ( $i = 0; $i <= $letzter; $i++ ) {
		if ( $mit_foto( $termine[ $i ] ) || $i === $letzter || $mit_foto( $termine[ $i + 1 ] ) ) {
			$klassen[ $i ] .= ' ganz';
		} else {
			++$i;   // dieser und der nächste teilen sich eine Zeile
		}
	}
	$html = '';
	foreach ( $termine as $i => $t ) {
		$html .= ekg_termin_scheibe( $t, $klassen[ $i ] );
	}
	return '<ul class="glas">' . $html . '</ul>';
}

/** Merkt sich, welche Termine „Was als Nächstes kommt“ schon zeigt. */
function ekg_termine_gezeigt( array $ids = array() ): array {
	static $alle = array();
	$alle = array_merge( $alle, $ids );
	return $alle;
}

/** Kommende besondere Veranstaltungen, auch wenn sie erst in Wochen sind. Abgesagte fehlen. */
function ekg_besondere_termine( string $bereich, int $anzahl, array $ausser = array() ): array {
	return ekg_termine_liste( array( 'bereich' => $bereich, 'besonders' => true, 'abgesagt' => 'ohne', 'einmal' => true, 'ausser' => $ausser, 'anzahl' => $anzahl ) );
}

/** Karte unter „Darauf freuen wir uns“: Foto mit Datum, darunter der Text. Ohne Foto steht der Titel groß in der Farbfläche. */
function ekg_termin_karte( array $t ): string {
	$bild = get_post_thumbnail_id( $t['id'] );
	$ort  = ekg_termin_ort( $t['id'] );
	return '<li class="' . esc_attr( ekg_termin_klasse( $t['id'] ) ) . '"><div class="bild">' . ( $bild ? (string) apply_filters( 'ekg_teaserbild', wp_get_attachment_image( $bild, 'large', false, array( 'alt' => '', 'sizes' => '(max-width:900px) 100vw, 400px' ) ), (int) $bild ) . ekg_bildnachweis_html( $bild ) : '' )
		. '<p class="tag" aria-hidden="true"><b>' . esc_html( ekg_datum_text( $t['beginn'], 'j' ) ) . '</b><span>' . esc_html( ekg_datum_text( $t['beginn'], 'F' ) ) . '</span></p>' . ( $bild ? '' : ekg_termin_titel( $t ) ) . '</div>'
		. '<div class="was">' . ekg_termin_art_html( $t['id'] ) . ( $bild ? ekg_termin_titel( $t ) : '' ) . '<p class="wann">' . esc_html( ekg_termin_zeit_lang( $t ) . ( $ort ? ', ' . $ort : '' ) ) . '</p>' . ( has_excerpt( $t['id'] ) ? '<p>' . esc_html( wp_trim_words( get_the_excerpt( $t['id'] ), 20, ' …' ) ) . '</p>' : '' ) . '</div></li>';
}

/* ---------- Kalender ---------- */

/** Liest die Filter aus der Adresse. Nur bekannte Begriffe werden übernommen. */
function ekg_kalender_filter(): array {
	$f = array();
	foreach ( array( 'art' => 'terminart', 'typ' => 'gottesdiensttyp', 'raum' => 'raum' ) as $k => $tax ) {
		$wert    = is_string( $_GET[ $k ] ?? null ) ? sanitize_title( wp_unslash( $_GET[ $k ] ) ) : '';
		$f[ $k ] = $wert && term_exists( $wert, $tax ) ? $wert : '';
	}
	if ( $f['art'] && 'gottesdienst' !== $f['art'] ) {
		$f['typ'] = '';   // Gottesdienstformen gibt es nur bei Gottesdiensten
	}
	$f['suche']   = is_string( $_GET['suche'] ?? null ) ? mb_substr( sanitize_text_field( wp_unslash( $_GET['suche'] ) ), 0, 80 ) : '';
	$f['ansicht'] = 'monat' === ( $_GET['ansicht'] ?? '' ) ? 'monat' : 'liste';
	$monat        = $_GET['monat'] ?? '';
	$f['monat']   = is_string( $monat ) && preg_match( '/^20\d\d-(0[1-9]|1[0-2])$/', $monat ) ? $monat : substr( ekg_heute(), 0, 7 );
	$f['ab']      = ekg_datum( $_GET['ab'] ?? '' );
	$f['abgesagt'] = '1' === ( $_GET['abgesagt'] ?? '' ) ? '1' : '';   // Abgesagte Termine erscheinen nur auf Wunsch
	return $f;
}

function ekg_kalender_url( array $f, array $neu = array() ): string {
	$f = array_merge( $f, $neu );
	if ( 'liste' === $f['ansicht'] ) {
		unset( $f['ansicht'], $f['monat'] );
	} else {
		unset( $f['ab'] );
	}
	$basis = is_singular() ? get_permalink( get_queried_object_id() ) : get_post_type_archive_link( 'veranstaltung' );
	return add_query_arg( array_map( 'rawurlencode', array_filter( $f ) ), $basis ) . '#kalender';
}

/** Begriffe, zu denen es im Bereich kommende Termine gibt. Andere Filter führten nur ins Leere. */
function ekg_kalender_begriffe( string $tax, string $bereich, string $art = '' ): array {
	static $ids = array();
	$ids[ "$bereich|$art" ] ??= array_values( array_unique( array_column( ekg_termine_liste( array_filter( array( 'bereich' => $bereich, 'art' => $art ) ) + array( 'anzahl' => 2000 ) ), 'id' ) ) );
	return $ids[ "$bereich|$art" ] ? get_terms( array( 'taxonomy' => $tax, 'object_ids' => $ids[ "$bereich|$art" ] ) ) : array();
}

function ekg_kalender_auswahl( string $name, string $label, string $tax, string $wert, string $bereich, string $art ): string {
	$html = '';
	foreach ( ekg_kalender_begriffe( $tax, $bereich, $art ) as $t ) {
		if ( 'raum' === $tax && ! get_term_meta( $t->term_id, 'ekg_im_filter', true ) ) {
			continue;
		}
		$html .= '<option value="' . esc_attr( $t->slug ) . '"' . selected( $wert, $t->slug, false ) . '>' . esc_html( $t->name ) . '</option>';
	}
	return $html ? '<label>' . $label . '<select name="' . $name . '"><option value="">alle</option>' . $html . '</select></label>' : '';
}

function ekg_kalender_liste( array $f, array $abfrage ): string {
	$anzahl  = 40;
	$termine = ekg_termine_liste( $abfrage + array( 'anzahl' => $anzahl + 1 ) + ( $f['ab'] ? array( 'von' => $f['ab'] ) : array() ) );
	if ( ! $termine ) {
		return '<p class="leer" role="status">Zu dieser Auswahl gibt es zurzeit keine Termine. <a href="' . esc_url( ekg_kalender_url( array( 'ansicht' => 'liste', 'abgesagt' => $f['abgesagt'] ) ) ) . '">Alle Termine zeigen</a></p>';
	}
	$mehr = '';
	if ( count( $termine ) > $anzahl ) {
		// Die nächste Seite beginnt mit einem vollen Tag, damit kein Termin verloren geht.
		$naechster = substr( $termine[ $anzahl ]['beginn'], 0, 10 );
		$vorige    = array_filter( array_slice( $termine, 0, $anzahl ), static fn( $t ) => substr( $t['beginn'], 0, 10 ) < $naechster );
		$termine   = $vorige ?: array_slice( $termine, 0, $anzahl );
		$mehr      = '<a class="btn" href="' . esc_url( ekg_kalender_url( $f, array( 'ab' => $naechster ) ) ) . '">Spätere Termine →</a>';
	}
	$html  = ekg_kalender_blaettern( $f, $abfrage, '' );
	$ab    = $f['ab'] ?: ekg_heute();
	$monat = '';
	foreach ( $termine as $t ) {
		// Laufende mehrtägige Termine stehen im aktuellen Monat, nicht im Monat ihres Beginns.
		$m = substr( max( $t['beginn'], $ab ), 0, 7 );
		if ( $m !== $monat ) {
			$html .= ( $monat ? '</ul></section>' : '' ) . '<section class="monat"><h2>' . esc_html( ekg_datum_text( $m . '-01', 'F Y' ) ) . '</h2><ul class="terminliste">';
			$monat = $m;
		}
		$html .= ekg_termin_eintrag( $t );
	}
	return $html . '</ul></section>' . ekg_kalender_blaettern( $f, $abfrage, $mehr );
}

/** Links zum Blättern. Nach „Spätere Termine“ führen „Frühere Termine“ und „Ab heute“ zurück. */
function ekg_kalender_blaettern( array $f, array $abfrage, string $mehr ): string {
	$html = '';
	if ( $f['ab'] > ekg_heute() ) {
		$vortag = date_create_immutable( $f['ab'] )->modify( '-1 day' )->format( 'Y-m-d' );
		$davor  = array_values( array_filter( ekg_termine_liste( $abfrage + array( 'bis' => $vortag, 'anzahl' => 2000 ) ), static fn( $t ) => $t['beginn'] < $f['ab'] ) );
		// Die Seite davor beginnt wie jede Seite mit einem vollen Tag.
		$tag  = count( $davor ) > 40 ? substr( $davor[ count( $davor ) - 40 ]['beginn'], 0, 10 ) : '';
		$html = ( $tag > ekg_heute() ? '<a class="btn zweit" href="' . esc_url( ekg_kalender_url( $f, array( 'ab' => $tag ) ) ) . '">← Frühere Termine</a>' : '' )
			. '<a class="btn zweit" href="' . esc_url( ekg_kalender_url( $f, array( 'ab' => '' ) ) ) . '">' . ( $tag > ekg_heute() ? 'Ab heute' : '← Ab heute' ) . '</a>';
	}
	return $html . $mehr ? '<p class="weiter">' . $html . $mehr . '</p>' : '';
}

/** Zeile über der Liste: aktive Filter und der Weg zurück. Die Anzahl der Termine hören nur Vorleseprogramme. */
function ekg_kalender_stand( array $f, array $abfrage ): string {
	$monat = 'monat' === $f['ansicht'];
	$zeit  = $monat ? array( 'von' => $f['monat'] . '-01', 'bis' => date_create_immutable( $f['monat'] . '-01' )->format( 'Y-m-t' ) ) : ( $f['ab'] ? array( 'von' => $f['ab'] ) : array() );
	$n     = count( ekg_termine_liste( $abfrage + $zeit + array( 'anzahl' => 2000 ) ) );
	$weg   = count( ekg_termine_liste( array( 'abgesagt' => 'nur' ) + $abfrage + $zeit + array( 'anzahl' => 2000 ) ) );
	$aktiv = array();
	foreach ( array( 'art' => 'terminart', 'typ' => 'gottesdiensttyp', 'raum' => 'raum' ) as $k => $tax ) {
		if ( $f[ $k ] ) {
			$aktiv[] = html_entity_decode( get_term_by( 'slug', $f[ $k ], $tax )->name, ENT_QUOTES, 'UTF-8' );
		}
	}
	if ( $f['suche'] ) {
		$aktiv[] = '„' . $f['suche'] . '“';
	}
	$sichtbar = implode( ', ', array_filter( array( ! $monat && $f['ab'] ? 'Ab ' . ekg_datum_text( $f['ab'] ) : '', $aktiv ? 'Auswahl: ' . implode( ', ', $aktiv ) : '' ) ) );
	return '<p class="stand"><span role="status"><span class="sr-only">' . ( 1 === $n ? '1 Termin' : $n . ' Termine' ) . ( $monat ? ' im ' . esc_html( ekg_datum_text( $f['monat'] . '-01', 'F Y' ) ) : '' ) . '. </span>' . esc_html( $sichtbar ) . '</span>'
		. ( $aktiv ? ' <a href="' . esc_url( ekg_kalender_url( array( 'ansicht' => $f['ansicht'], 'monat' => $f['monat'], 'abgesagt' => $f['abgesagt'] ) ) ) . '">Filter zurücksetzen</a>' : '' ) . '</p>'
		. ( $weg ? '<p class="stand-abgesagt">' . ( 1 === $weg ? '1 abgesagter Termin' : $weg . ' abgesagte Termine' ) . ( $f['abgesagt'] ? ( 1 === $weg ? ' wird' : ' werden' ) . ' mit angezeigt' : '' ) . ' <a href="' . esc_url( ekg_kalender_url( $f, array( 'abgesagt' => $f['abgesagt'] ? '' : '1' ) ) ) . '">' . ( $f['abgesagt'] ? 'ausblenden' : 'anzeigen' ) . '<span class="sr-only">: abgesagte Termine</span></a></p>' : '' );
}

function ekg_kalender_monat( array $f, array $abfrage ): string {
	$erster  = date_create_immutable( $f['monat'] . '-01' );
	$letzter = $erster->format( 'Y-m-t' );
	$termine = ekg_termine_liste( $abfrage + array( 'von' => $f['monat'] . '-01', 'bis' => $letzter, 'anzahl' => 500 ) );
	$tage    = array();
	foreach ( $termine as $t ) {
		$bis = min( substr( $t['ende'] ?: $t['beginn'], 0, 10 ), $letzter );
		for ( $d = max( substr( $t['beginn'], 0, 10 ), $f['monat'] . '-01' ); $d <= $bis; $d = date_create_immutable( $d )->modify( '+1 day' )->format( 'Y-m-d' ) ) {
			$tage[ $d ][] = $t;
		}
	}
	$name  = ekg_datum_text( $f['monat'] . '-01', 'F Y' );
	$html  = '<div class="monat-nav"><a href="' . esc_url( ekg_kalender_url( $f, array( 'monat' => $erster->modify( '-1 month' )->format( 'Y-m' ) ) ) ) . '">← Vorheriger Monat</a><h2 role="status">' . esc_html( $name ) . '</h2><a href="' . esc_url( ekg_kalender_url( $f, array( 'monat' => $erster->modify( '+1 month' )->format( 'Y-m' ) ) ) ) . '">Nächster Monat →</a></div>';
	$html .= '<table class="monatsblatt"><caption class="sr-only">Termine im ' . esc_html( $name ) . '</caption><thead><tr>';
	foreach ( ekg_wochentage() as $wt ) {
		$html .= '<th scope="col"><abbr title="' . $wt . '">' . substr( $wt, 0, 2 ) . '</abbr></th>';
	}
	$html .= '</tr></thead><tbody><tr>' . str_repeat( '<td class="fremd"></td>', (int) $erster->format( 'N' ) - 1 );
	for ( $n = 1; $n <= (int) $erster->format( 't' ); $n++ ) {
		$tag   = sprintf( '%s-%02d', $f['monat'], $n );
		$wt    = (int) date_create_immutable( $tag )->format( 'N' );
		$html .= ( 1 === $wt && $n > 1 ? '</tr><tr>' : '' ) . '<td class="' . ( $tag === ekg_heute() ? 'heute' : '' ) . ( empty( $tage[ $tag ] ) ? ' ohne' : '' ) . '"><span class="nr">' . $n . '<span class="wt" aria-hidden="true"> ' . esc_html( ekg_wochentage()[ $wt ] ) . '</span></span>';
		if ( ! empty( $tage[ $tag ] ) ) {
			$html .= '<ul>';
			foreach ( $tage[ $tag ] as $t ) {
				$besonder = get_post_meta( $t['id'], 'ekg_besonders', true );
				$html    .= '<li class="' . esc_attr( ekg_termin_klasse( $t['id'] ) ) . '"><a href="' . esc_url( ekg_termin_url( $t ) ) . '"><span>' . esc_html( ekg_termin_uhr( $t ) ) . '</span> ' . ( $besonder ? '<span class="sr-only">Besondere Veranstaltung: </span>' : '' ) . ekg_titel_html( $t['id'] ) . '</a></li>';
			}
			$html .= '</ul>';
		}
		$html .= '</td>';
	}
	$rest = ( 7 - (int) date_create_immutable( $letzter )->format( 'N' ) ) % 7;
	return $html . str_repeat( '<td class="fremd"></td>', $rest ) . '</tr></tbody></table>';
}

function ekg_kalender_html( string $bereich ): string {
	$f       = ekg_kalender_filter();
	$abfrage = array_filter( array( 'art' => $f['art'], 'typ' => $f['typ'], 'raum' => $f['raum'], 'suche' => $f['suche'], 'bereich' => $bereich, 'abgesagt' => $f['abgesagt'] ? '' : 'ohne' ) );
	$html    = '<nav class="filter" aria-label="Termine nach Art">';
	$arten   = array( '' => 'Alle' );
	$da      = wp_list_pluck( ekg_kalender_begriffe( 'terminart', $bereich ), 'name', 'slug' );
	$arten  += array_merge( array_intersect_key( ekg_terminarten(), $da ), $da );   // feste Reihenfolge, eigene Arten dahinter
	foreach ( $arten as $slug => $name ) {
		// „Alle“ hebt jeden Filter auf. Eine Art behält Raum und Gottesdienstform nur, wenn sie dazu passen.
		$weg = array( 'art' => $slug, 'ab' => '' );
		if ( '' === $slug ) {
			$weg += array( 'typ' => '', 'raum' => '', 'suche' => '' );
		} else {
			$weg += 'gottesdienst' === $slug ? array() : array( 'typ' => '' );
			$weg += $f['raum'] && ! in_array( $f['raum'], wp_list_pluck( ekg_kalender_begriffe( 'raum', $bereich, $slug ), 'slug' ), true ) ? array( 'raum' => '' ) : array();
		}
		$html .= '<a' . ( $slug ? ' class="art-' . esc_attr( $slug ) . '"' : '' ) . ' href="' . esc_url( ekg_kalender_url( $f, $weg ) ) . '"' . ( $slug === $f['art'] ? ' aria-current="true"' : '' ) . '>' . esc_html( html_entity_decode( $name, ENT_QUOTES, 'UTF-8' ) ) . '</a>';
	}
	$html .= '</nav><form class="filterform" method="get" action="' . esc_url( is_singular() ? get_permalink( get_queried_object_id() ) : get_post_type_archive_link( 'veranstaltung' ) ) . '#kalender">';
	$html .= $f['abgesagt'] ? '<input type="hidden" name="abgesagt" value="1">' : '';
	$html .= $f['art'] ? '<input type="hidden" name="art" value="' . esc_attr( $f['art'] ) . '">' : '';
	$html .= 'monat' === $f['ansicht'] ? '<input type="hidden" name="ansicht" value="monat"><input type="hidden" name="monat" value="' . esc_attr( $f['monat'] ) . '">' : '';
	$html .= ( in_array( $f['art'], array( '', 'gottesdienst' ), true ) ? ekg_kalender_auswahl( 'typ', 'Gottesdienstform', 'gottesdiensttyp', $f['typ'], $bereich, $f['art'] ) : '' ) . ekg_kalender_auswahl( 'raum', 'Raum', 'raum', $f['raum'], $bereich, $f['art'] );
	$html .= '<label>Suchwort<input type="search" name="suche" value="' . esc_attr( $f['suche'] ) . '"></label><button class="btn" type="submit">Filtern</button></form>';
	$html .= '<p class="ansicht">Ansicht: ' . ( 'liste' === $f['ansicht'] ? '<strong>Liste</strong> · <a href="' . esc_url( ekg_kalender_url( $f, array( 'ansicht' => 'monat' ) ) ) . '">Monat</a>' : '<a href="' . esc_url( ekg_kalender_url( $f, array( 'ansicht' => 'liste' ) ) ) . '">Liste</a> · <strong>Monat</strong>' ) . '</p>' . ekg_kalender_stand( $f, $abfrage );
	return $html . ( 'monat' === $f['ansicht'] ? ekg_kalender_monat( $f, $abfrage ) : ekg_kalender_liste( $f, $abfrage ) );
}

/** Großer Tag wie auf den Terminscheiben, daneben Wochentag und Monat, darunter die Uhrzeit. */
function ekg_termin_grosser_tag( array $t ): string {
	return '<p class="tag"><b aria-hidden="true">' . esc_html( ekg_datum_text( $t['beginn'], 'j' ) ) . '</b><span aria-hidden="true">' . esc_html( ekg_datum_text( $t['beginn'], 'l' ) ) . '</span><span aria-hidden="true">' . esc_html( ekg_datum_text( $t['beginn'], 'F' ) ) . '</span><span class="sr-only">' . esc_html( ekg_datum_text( $t['beginn'], 'l, j. F' ) ) . '</span></p><p class="uhr">' . esc_html( ekg_termin_uhr( $t ) ) . '</p>';
}

function ekg_naechster_gottesdienst( string $bereich = EKG_HAUPTBEREICH ): ?array {
	return ekg_termine_liste( array( 'art' => 'gottesdienst', 'bereich' => $bereich, 'abgesagt' => 'ohne', 'anzahl' => 1 ) )[0] ?? null;
}

/** „mit Orgel (Vorname Nachname), Musikteam und Kirchenchor“, leer ohne Angabe. Nur an der Orgel steht ein Name. */
function ekg_gottesdienst_musik( int $id ): string {
	$name  = get_post_meta( $id, 'ekg_prediger_zeigen', true ) ? trim( (string) get_post_meta( $id, 'ekg_orgel_name', true ) ) : '';
	$musik = array_filter( array( get_post_meta( $id, 'ekg_orgel', true ) ? 'Orgel' . ( $name ? ' (' . $name . ')' : '' ) : '', get_post_meta( $id, 'ekg_musikteam', true ) ? 'Musikteam' : '' ) );
	$musik = array_values( array_unique( array_merge( $musik, array_filter( array_map( 'trim', explode( ',', (string) get_post_meta( $id, 'ekg_musik', true ) ) ) ) ) ) );
	$letzte = array_pop( $musik );
	return $letzte ? 'mit ' . ( $musik ? implode( ', ', $musik ) . ' und ' : '' ) . $letzte : '';
}

/** Zusatzangaben eines Gottesdienstes als Liste: Ankommen, Predigt, Musik, Bibelstelle, Abendmahl, Taufe, Kinderkirche, Kirchencafé. */
function ekg_gottesdienst_angaben( int $id ): array {
	$m        = static fn( string $k ) => get_post_meta( $id, $k, true );
	$liste    = array();
	$hinweise = ekg_gdtexte_fuer( $id );
	if ( isset( $hinweise['ankommen'] ) ) {
		$liste['Ankommen'] = 'ab ' . esc_html( $hinweise['ankommen'] ) . ' Uhr';
	}
	if ( $m( 'ekg_prediger' ) && $m( 'ekg_prediger_zeigen' ) ) {
		$liste['Predigt'] = esc_html( $m( 'ekg_prediger' ) );
	}
	if ( $m( 'ekg_bibelstelle' ) ) {
		// bibleserver.com erwartet „1.Mose8,22“. Es ist nur ein Link, beim Seitenaufruf wird nichts geladen.
		$ziel                  = 'https://www.bibleserver.com/LUT/' . rawurlencode( str_replace( ' ', '', $m( 'ekg_bibelstelle' ) ) );
		$liste['Bibelstelle'] = '<a href="' . esc_url( $ziel ) . '" rel="noopener">' . esc_html( $m( 'ekg_bibelstelle' ) ) . '</a>';
	}
	$musik = ekg_gottesdienst_musik( $id );
	if ( $musik ) {
		$liste['Musik'] = esc_html( $musik );
	}
	$zusatz = array_filter( array( $m( 'ekg_abendmahl' ) ? 'Abendmahl' : '', $m( 'ekg_taufe' ) && ! isset( $hinweise['taufe'] ) ? 'Taufe' : '' ) );
	if ( $zusatz ) {
		$liste['Wir feiern'] = implode( ' und ', $zusatz );
	}
	if ( isset( $hinweise['taufe'] ) ) {
		$liste['Taufe'] = 'möglich';   // Der Schalter heißt hier noch nicht, dass eine Taufe gefeiert wird.
	}
	if ( isset( $hinweise['kinderkirche'] ) ) {
		$liste['Kinderkirche'] = 'parallel zum Gottesdienst';
	}
	if ( isset( $hinweise['kirchencafe'] ) ) {
		$liste['Kirchencafé'] = 'im Anschluss';
	}
	return $liste;
}

add_action( 'init', static function (): void {
	$arten = array_merge( array( '' ), array_keys( ekg_terminarten() ) );

	ekg_block( 'kalender', 'Kalender', 'Alle Termine als Liste oder Monatsblatt, mit Filtern.', 'calendar-alt', array( 'bereich' => ekg_bereich_attribut_schema() ),
		static fn( array $a, string $i, $b ): string => '<div ' . get_block_wrapper_attributes( array( 'class' => 'ekg-kalender', 'id' => 'kalender' ) ) . '>' . ekg_kalender_html( ekg_bereich_attribut( $a, $b ) ) . '</div>'
	);

	ekg_block( 'terminliste', 'Terminliste', 'Die nächsten Termine, auf Wunsch nur eine Art.', 'list-view',
		array(
			'art'     => array( 'type' => 'string', 'label' => 'Terminart', 'enum' => $arten, 'default' => '' ),
			'typ'     => array( 'type' => 'string', 'label' => 'Gottesdienstform (Kürzel)', 'default' => '' ),
			'anzahl'  => array( 'type' => 'integer', 'label' => 'Anzahl', 'default' => 5 ),
			'ohne_naechsten' => array( 'type' => 'boolean', 'label' => 'Den nächsten Gottesdienst weglassen (steht schon darüber)', 'default' => false ),
			'bereich' => ekg_bereich_attribut_schema(),
		),
		static function ( array $a, string $i, $b ): string {
			$anzahl  = max( 1, min( 50, $a['anzahl'] ) );
			$termine = ekg_termine_liste( array_filter( array( 'art' => $a['art'], 'typ' => sanitize_title( $a['typ'] ) ) ) + array( 'bereich' => ekg_bereich_attribut( $a, $b ) ) + array( 'anzahl' => $anzahl + 1 ) );
			if ( $a['ohne_naechsten'] ) {
				$naechster = ekg_naechster_gottesdienst();
				$termine   = array_filter( $termine, static fn( $t ) => $t !== $naechster );
			}
			$termine = array_slice( $termine, 0, $anzahl );
			return $termine ? '<div ' . get_block_wrapper_attributes() . '><ul class="terminliste">' . implode( '', array_map( 'ekg_termin_zeile', $termine ) ) . '</ul></div>' : '<p>Zurzeit sind keine Termine eingetragen.</p>';
		}
	);

	ekg_block( 'terminleiste', 'Was als Nächstes kommt', 'Die nächsten Termine als farbige Scheiben wie auf der Startseite. Jede Terminserie erscheint nur einmal, abgesagte Termine fehlen.', 'list-view',
		array( 'anzahl' => array( 'type' => 'integer', 'label' => 'Anzahl', 'default' => 6 ), 'bereich' => ekg_bereich_attribut_schema() ),
		static function ( array $a, string $i, $b ): string {
			// Besondere Veranstaltungen aus dem Fenster stehen hier noch einmal, nur der nächste Gottesdienst nicht.
			$oben    = array_intersect( ekg_im_fenster(), array( ekg_naechster_gottesdienst()['id'] ?? 0 ) );
			$termine = ekg_termine_liste( array( 'bereich' => ekg_bereich_attribut( $a, $b ), 'einmal' => true, 'abgesagt' => 'ohne', 'ausser' => $oben, 'anzahl' => max( 1, min( 20, $a['anzahl'] ) ) ) );
			if ( ! $termine ) {
				return ekg_leerhinweis( 'Keine kommenden Termine.' );
			}
			ekg_termine_gezeigt( array_column( $termine, 'id' ) );
			$alle = EKG_HAUPTBEREICH === ekg_bereich_attribut( $a, $b ) ? get_post_type_archive_link( 'veranstaltung' ) : home_url( ekg_bereich_daten( ekg_bereich_attribut( $a, $b ) )['startseite'] . 'aktuelles/' );
			return '<section ' . get_block_wrapper_attributes( array( 'class' => 'naechstes glasrahmen' ) ) . ' aria-labelledby="t-h"><div class="leiste-kopf"><h2 class="titel" id="t-h">Was als Nächstes kommt</h2><a href="' . esc_url( $alle ) . '">Alle Termine im Kalender →</a></div>' . ekg_termin_scheiben( $termine ) . '</section>';
		}
	);

	ekg_block( 'besondere-termine', 'Darauf freuen wir uns', 'Besondere Veranstaltungen, auch wenn sie erst später stattfinden. Was oben auf der Seite schon steht, wird hier nicht wiederholt.', 'star-filled',
		array( 'anzahl' => array( 'type' => 'integer', 'label' => 'Anzahl', 'default' => 3 ), 'bereich' => ekg_bereich_attribut_schema() ),
		static function ( array $a, string $i, $b ): string {
			$termine = ekg_besondere_termine( ekg_bereich_attribut( $a, $b ), max( 1, min( 12, $a['anzahl'] ) ), array_merge( ekg_im_fenster(), ekg_termine_gezeigt() ) );
			if ( ! $termine ) {
				return ekg_leerhinweis( 'Darauf freuen wir uns: Hier erscheinen Termine mit dem Schalter „Besondere Veranstaltung“.' );
			}
			return '<section ' . get_block_wrapper_attributes( array( 'class' => 'vormerken glasrahmen' ) ) . ' aria-labelledby="v-h"><h2 class="titel" id="v-h">Darauf freuen wir uns</h2><ul class="karten k' . min( 3, count( $termine ) ) . '">' . implode( '', array_map( 'ekg_termin_karte', $termine ) ) . '</ul></section>';
		}
	);

	ekg_block( 'naechster-gottesdienst', 'Nächster Gottesdienst', 'Große Scheibe mit Uhrzeit, Predigt und Bibelstelle.', 'building', array(),
		static function (): string {
			$t = ekg_naechster_gottesdienst();
			if ( ! $t ) {
				return '<p>Zurzeit ist kein Gottesdienst eingetragen.</p>';
			}
			$html = '<div ' . get_block_wrapper_attributes( array( 'class' => 'gd-gross' ) ) . '><div><p class="kopf">Nächster Gottesdienst</p>' . ekg_termin_grosser_tag( $t ) . '</div><div><h2><a href="' . esc_url( ekg_termin_url( $t ) ) . '">' . ekg_titel_html( $t['id'] ) . '</a></h2><dl>';
			$ort  = ekg_termin_ort( $t['id'] );
			foreach ( ( $ort ? array( 'Ort' => esc_html( $ort ) ) : array() ) + ekg_gottesdienst_angaben( $t['id'] ) as $name => $wert ) {
				$html .= '<div><dt>' . $name . '</dt><dd>' . $wert . '</dd></div>';
			}
			return $html . '</dl></div></div>';
		}
	);

	ekg_block( 'termin-kopf', 'Termin: Zeit, Ort und Angaben', 'Kasten auf der Terminseite.', 'info', array(),
		static function ( array $a, string $i, $b ): string {
			$id = ekg_block_inhalt( $b );
			$t  = 'veranstaltung' === get_post_type( $id ) ? ekg_termin_einzeln( $id ) : null;
			if ( ! $t ) {
				return '';
			}
			$m      = static fn( string $k ) => get_post_meta( $id, $k, true );
			$wo     = ekg_termin_adresse( $id );
			$adr    = array_filter( array( $wo['strasse'], trim( $wo['plz'] . ' ' . $wo['ort'] ) ) );
			$zeilen = array( 'Wann' => esc_html( ekg_termin_zeit_lang( $t ) ) );
			if ( $m( 'ekg_serie' ) ) {
				$zeilen['Wiederholung'] = esc_html( ekg_serie_text( $m( 'ekg_serie' ), $m( 'ekg_beginn' ) ) );
			}
			$ort = $wo['name'];
			if ( $ort || $adr ) {
				$zeilen['Wo'] = implode( '<br>', array_map( 'esc_html', array_filter( array_merge( array( $ort ), $adr ) ) ) );
				// Zu Räumen an der Adresse der Gemeinde (und zu Räumen ohne Angabe) führt die eigene Anfahrtsseite, sonst die Adresse. Ein fremder Ort ohne Adresse bekommt keinen Link.
				$karte          = $adr && EKG_HAUPTBEREICH !== $wo['bereich'];
				$hin            = $karte ? 'https://www.openstreetmap.org/search?query=' . rawurlencode( implode( ', ', $adr ) ) : ( get_the_terms( $id, 'raum' ) && ! $m( 'ekg_ort' ) ? home_url( '/kontakt/#anfahrt' ) : '' );
				$zeilen['Wo'] .= $hin ? '<br><a class="anfahrt" href="' . esc_url( $hin ) . '"' . ( $karte ? ' rel="noopener"' : '' ) . '>' . ( $karte ? 'Karte bei OpenStreetMap' : 'Anfahrt' ) . '</a>' : '';
			}
			// Taufe, Kinderkirche und Kirchencafé stehen auf dieser Seite schon ausführlich im Text, siehe gottesdiensttexte.php.
			$zeilen += array_diff_key( ekg_gottesdienst_angaben( $id ), array( 'Taufe' => 1, 'Kinderkirche' => 1, 'Kirchencafé' => 1 ) );
			if ( $m( 'ekg_eintritt' ) ) {
				$betrag             = $m( 'ekg_eintritt' );
				$zeilen['Eintritt'] = esc_html( preg_match( '/^[\d.,]+$/', $betrag ) ? $betrag . ' €' : $betrag );
			}
			$html = '<div ' . get_block_wrapper_attributes( array( 'class' => 'kasten rose termin-kopf' ) ) . '>' . ( $m( 'ekg_abgesagt' ) ? '<p class="hinweis schlecht"><strong>Dieser Termin fällt aus.</strong></p>' : '' ) . '<dl>';
			foreach ( $zeilen as $name => $wert ) {
				$html .= '<div><dt>' . $name . '</dt><dd>' . $wert . '</dd></div>';
			}
			$html .= '</dl>' . ekg_bibeltext_html( $id ) . '<p><a class="btn" href="' . esc_url( add_query_arg( array( 'ekg_ical' => $id, 'datum' => substr( $t['beginn'], 0, 10 ) ), home_url( '/' ) ) ) . '">In meinen Kalender übernehmen</a></p>';
			$weitere = $m( 'ekg_serie' ) || $m( 'ekg_serie_zusatz' ) ? array_filter( ekg_termine_liste( array( 'id' => $id, 'anzahl' => 7, 'mit_ausgeblendeten' => true ) ), static fn( $x ) => $x['beginn'] !== $t['beginn'] ) : array();
			if ( $weitere ) {
				$html .= '<h2>Weitere Termine</h2><ul>';
				foreach ( array_slice( $weitere, 0, 6 ) as $x ) {
					$html .= '<li><a href="' . esc_url( ekg_termin_url( $x ) ) . '">' . esc_html( ekg_datum_text( $x['beginn'], 'l, j. F Y' ) ) . '</a></li>';
				}
				$html .= '</ul>';
			}
			return $html . '</div>';
		}, 'vorlage'
	);

	ekg_block( 'kalender-abo', 'Kalender abonnieren', 'Link zum Abonnieren in Handy, Outlook oder Google.', 'rss', array( 'bereich' => ekg_bereich_attribut_schema() ),
		static function ( array $a, string $i, $b ): string {
			$bereich = ekg_bereich_attribut( $a, $b );
			$haupt   = EKG_HAUPTBEREICH === $bereich;
			$url     = $haupt ? home_url( '/termine.ics' ) : add_query_arg( 'bereich', $bereich, home_url( '/termine.ics' ) );
			return '<div ' . get_block_wrapper_attributes( array( 'class' => 'kasten' ) ) . '><h2>Kalender abonnieren</h2><p>Alle Termine ' . ( $haupt ? 'der Kirchengemeinde' : 'des Bereichs „' . esc_html( ekg_bereich_daten( $bereich )['name'] ) . '“' ) . ' im eigenen Kalender, Änderungen kommen von selbst an.</p><p><a class="btn" href="' . esc_url( preg_replace( '/^https?/', 'webcal', $url ), array( 'webcal' ) ) . '">Kalender abonnieren</a></p>' . ( $haupt ? '<p><a href="' . esc_url( add_query_arg( 'art', 'gottesdienst', $url ) ) . '">Nur Gottesdienste</a></p>' : '' ) . '</div>';
		}
	);
} );

/* ---------- Terminliste in der Verwaltung ---------- */

add_filter( 'manage_veranstaltung_posts_columns', static function ( array $spalten ): array {
	$neu = array();
	foreach ( $spalten as $name => $titel ) {
		$neu[ $name ] = $titel;
		if ( 'title' === $name ) {
			$neu['ekg_wann'] = 'Nächster Termin';
		}
	}
	return $neu;
} );
add_action( 'manage_veranstaltung_posts_custom_column', static function ( string $spalte, int $id ): void {
	if ( 'ekg_wann' !== $spalte ) {
		return;
	}
	$beginn = (string) get_post_meta( $id, 'ekg_beginn', true );
	$t      = ekg_termin_einzeln( $id ) ?? ( $beginn ? array( 'id' => $id, 'beginn' => $beginn, 'ende' => '' ) : null );
	if ( ! $t ) {
		echo '—';
		return;
	}
	$regel = ekg_serie_text( (string) get_post_meta( $id, 'ekg_serie', true ), $beginn );
	echo esc_html( ekg_termin_zeit_lang( $t ) ) . ( $regel ? '<br><small>' . esc_html( $regel ) . '</small>' : '' ) . ( get_post_meta( $id, 'ekg_ct_id', true ) ? '<br><small>aus ChurchTools</small>' : '' );
}, 10, 2 );
