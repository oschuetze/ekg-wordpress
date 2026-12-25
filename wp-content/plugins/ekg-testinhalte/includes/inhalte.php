<?php
/** Die Beispiele selbst. Alle Tage zählen ab heute, damit immer etwas Kommendes dabei ist. */
defined( 'ABSPATH' ) || exit;

/** Trägt einen neuen Inhalt sofort ein, damit auch nach einem Abbruch alles wieder entfernt werden kann. */
function ekg_test_merken( int $id ): void {
	$o = (array) get_option( EKG_TEST_OPTION, array() ) + array( 'schluessel' => wp_generate_password( 20, false ), 'ids' => array() );
	update_post_meta( $id, EKG_TEST_MARKE, $o['schluessel'] );
	$o['ids'][] = $id;
	update_option( EKG_TEST_OPTION, $o, false );
}

function ekg_test_tag( string $wann, string $uhr = '' ): string {
	return wp_date( 'Y-m-d', strtotime( ekg_heute() . ' ' . $wann . ' 12:00 UTC' ) ) . ( $uhr ? 'T' . $uhr : '' );
}

/** @param string[] $absaetze Absätze, „## “ am Anfang macht eine Überschrift, „- “ eine Liste. Fertige Blöcke bleiben, wie sie sind. */
function ekg_test_text( array $absaetze ): string {
	$html = '';
	foreach ( $absaetze as $a ) {
		if ( str_starts_with( $a, '<!-- wp:' ) ) {
			$html .= $a;
		} elseif ( str_starts_with( $a, '## ' ) ) {
			$html .= '<!-- wp:heading --><h2 class="wp-block-heading">' . esc_html( substr( $a, 3 ) ) . '</h2><!-- /wp:heading -->';
		} elseif ( str_starts_with( $a, '- ' ) ) {
			$punkte = array_map( static fn( string $p ): string => '<!-- wp:list-item --><li>' . esc_html( $p ) . '</li><!-- /wp:list-item -->', explode( '|', substr( $a, 2 ) ) );
			$html  .= '<!-- wp:list --><ul class="wp-block-list">' . implode( '', $punkte ) . '</ul><!-- /wp:list -->';
		} else {
			$html .= '<!-- wp:paragraph --><p>' . esc_html( $a ) . '</p><!-- /wp:paragraph -->';
		}
	}
	return $html;
}

/**
 * @param array $e typ, titel, auszug, text, status, datum, bereich, auch_in, seiten, bild, meta, tax, reihe
 */
function ekg_test_inhalt( array $e ): int {
	$datum = $e['datum'] ?? '';
	$id    = wp_insert_post( wp_slash( array(
		'post_type'    => $e['typ'],
		'post_status'  => 'draft',
		'post_title'   => 'Test: ' . $e['titel'],
		'post_excerpt' => $e['auszug'] ?? '',
		'post_content' => ekg_test_text( $e['text'] ?? array() ),
		'post_author'  => get_current_user_id(),
		'menu_order'   => $e['reihe'] ?? 0,
	) ) );
	if ( ! $id ) {
		return 0;
	}
	ekg_test_merken( $id );
	foreach ( ( $e['tax'] ?? array() ) + ( isset( $e['bereich'] ) ? array( 'bereich' => $e['bereich'] ) : array() ) as $tax => $slug ) {
		// Nur vorhandene Begriffe verwenden, sonst blieben neue Begriffe nach dem Entfernen übrig.
		$slugs = taxonomy_exists( $tax ) ? array_filter( (array) $slug, static fn( $s ) => $s && term_exists( $s, $tax ) ) : array();
		if ( $slugs ) {
			wp_set_object_terms( $id, $slugs, $tax );
		}
	}
	foreach ( $e['meta'] ?? array() as $feld => $wert ) {
		update_post_meta( $id, $feld, wp_slash( $wert ) );
	}
	foreach ( $e['auch_in'] ?? array() as $slug ) {
		add_post_meta( $id, 'ekg_auch_in', $slug );
	}
	foreach ( $e['seiten'] ?? array() as $pfad ) {
		$seite = get_page_by_path( $pfad );
		if ( $seite ) {
			add_post_meta( $id, 'ekg_seite', $seite->ID );
		}
	}
	if ( ! empty( $e['bild'] ) ) {
		set_post_thumbnail( $id, $e['bild'] );
	}
	// Erst jetzt veröffentlichen, wenn Bereich und Felder stimmen.
	$status = $e['status'] ?? 'publish';
	if ( 'draft' !== $status ) {
		wp_update_post( array( 'ID' => $id, 'post_status' => $status, 'edit_date' => true ) + ( $datum ? array( 'post_date' => $datum . ' 10:00:00', 'post_date_gmt' => get_gmt_from_date( $datum . ' 10:00:00' ) ) : array() ) );
	}
	return $id;
}

/**
 * Beispielfotos im Ordner „bilder“: Bildbeschreibung, Copyright, Link zur Quelle. Alle sind frei lizenziert.
 * Die Fotos ohne Namen stammen von Seiten, die keine Urheber nennen (CC0). Personen sind nicht erkennbar.
 */
const EKG_TEST_FOTOS = array(
	'gitarre'      => array( 'Hände an einer Gitarre', 'Foto: StockSnap, CC0', 'https://stocksnap.io/license' ),
	'muffins'      => array( 'Zwei Muffins mit Heidelbeeren', 'Foto: PxHere, CC0', 'https://pxhere.com/en/photo/807578' ),
	'brotkorb'     => array( 'Brotkorb und Laterne auf einem Holztisch', 'Foto: PxHere, CC0', 'https://pxhere.com/en/photo/873821' ),
	'teddy'        => array( 'Teddybär mit Strohhut auf einer Wiese', 'Foto: PxHere, CC0', 'https://pxhere.com/en/photo/1074746' ),
	'teddys'       => array( 'Zwei Teddybären sitzen Arm in Arm auf einer Wiese', 'Foto: PxHere, CC0', 'https://pxhere.com/en/photo/630190' ),
	'spielplatz'   => array( 'Klettergerüst mit Rutschen', 'Foto: PxHere, CC0', 'https://pxhere.com/en/photo/620463' ),
	'wanderung'    => array( 'Herbstwald vor hohen Bergen', 'Foto: PxHere, CC0', 'https://pxhere.com/en/photo/892685' ),
	'berge'        => array( 'Berge im Abendlicht', 'Foto: PxHere, CC0', 'https://pxhere.com/en/photo/816613' ),
	'adventskranz' => array( 'Adventskranz mit brennenden Kerzen', 'Foto: Burkhard Mücke, CC BY 4.0, Ausschnitt', 'https://commons.wikimedia.org/wiki/File:2023_Adventskranz_6.jpg' ),
	'fachwerk'     => array( 'Fachwerkhäuser', 'Foto: Giftzwerg 88, CC BY-SA 3.0', 'https://commons.wikimedia.org/wiki/File:Ansichten_von_Neuhausen_auf_den_Fildern_10.jpg' ),
);

/** Legt ein Beispielfoto in die Mediathek, jedes nur einmal. */
function ekg_test_foto( string $name ): int {
	static $ids = array();
	if ( isset( $ids[ $name ] ) && get_post( $ids[ $name ] ) ) {
		return $ids[ $name ];
	}
	// Beim Ergänzen liegt das Foto oft schon von früher in der Mediathek.
	foreach ( ekg_test_ids() as $id ) {
		if ( preg_match( '/^testbild-' . $name . '(-\d+)?(-scaled)?\.jpg$/', basename( (string) get_post_meta( $id, '_wp_attached_file', true ) ) ) ) {
			return $ids[ $name ] = $id;
		}
	}
	[ $alt, $copyright, $link ] = EKG_TEST_FOTOS[ $name ];
	$ids[ $name ] = ekg_test_datei( $name, (string) file_get_contents( dirname( __DIR__ ) . '/bilder/' . $name . '.jpg' ), $copyright, $link, $alt );
	return $ids[ $name ];
}

/** Gezeichneter Umriss für die erfundenen Personen. Ein echtes Gesicht wäre hier falsch. */
function ekg_test_umriss(): int {
	if ( ! function_exists( 'imagecreatetruecolor' ) ) {
		return 0;
	}
	$bild = imagecreatetruecolor( 800, 800 );
	imagefill( $bild, 0, 0, imagecolorallocate( $bild, 223, 230, 234 ) );
	$farbe = imagecolorallocate( $bild, 111, 136, 150 );
	imagefilledellipse( $bild, 400, 320, 260, 300, $farbe );
	imagefilledellipse( $bild, 400, 830, 620, 640, $farbe );
	ob_start();
	imagejpeg( $bild, null, 85 );
	return ekg_test_datei( 'umriss', (string) ob_get_clean(), 'Testbild' );
}

function ekg_test_datei( string $name, string $inhalt, string $copyright, string $link = '', string $alt = '' ): int {
	$datei = '' === $inhalt ? array( 'error' => 'leer' ) : wp_upload_bits( 'testbild-' . $name . '.jpg', null, $inhalt );
	if ( ! empty( $datei['error'] ) ) {
		return 0;
	}
	require_once ABSPATH . 'wp-admin/includes/image.php';
	$id = wp_insert_attachment( array( 'post_mime_type' => 'image/jpeg', 'post_title' => 'Test: ' . ( $alt ?: ucfirst( $name ) ), 'post_status' => 'inherit' ), $datei['file'] );
	if ( ! $id || is_wp_error( $id ) ) {
		wp_delete_file( $datei['file'] );
		return 0;
	}
	ekg_test_merken( $id );
	update_post_meta( $id, 'ekg_copyright', $copyright );
	if ( $link ) {
		update_post_meta( $id, 'ekg_copyright_url', $link );
	}
	if ( $alt ) {
		update_post_meta( $id, '_wp_attachment_image_alt', $alt );
	}
	wp_update_attachment_metadata( $id, wp_generate_attachment_metadata( $id, $datei['file'] ) );
	return $id;
}

/**
 * Gruppen einer Einrichtung für das Beispielteam. Fehlen eigene, entstehen zwei Testgruppen, die das Entfernen wieder mitnimmt.
 *
 * @return WP_Term[]
 */
function ekg_test_gruppen( string $bereich ): array {
	if ( ! function_exists( 'ekg_funktion_bereich' ) ) {
		return array();   // EKG Kern vor 0.13.0
	}
	$gruppen = array_values( array_filter( ekg_funktionen( false ), static fn( WP_Term $t ): bool => $bereich === ekg_funktion_bereich( $t->term_id ) ) );
	foreach ( $gruppen ? array() : array( 'Sonne' => 20, 'Mond' => 30 ) as $name => $reihe ) {
		$neu = wp_insert_term( 'Test: Gruppe ' . $name, 'funktion', array( 'slug' => sanitize_title( 'test-' . $name . '-' . $bereich ) ) );
		if ( is_wp_error( $neu ) ) {
			continue;
		}
		update_term_meta( $neu['term_id'], EKG_TEST_MARKE, get_option( EKG_TEST_OPTION )['schluessel'] );
		update_term_meta( $neu['term_id'], 'ekg_bereich', $bereich );
		update_term_meta( $neu['term_id'], 'ekg_reihe', $reihe );
		$gruppen[] = get_term( $neu['term_id'], 'funktion' );
	}
	return array_slice( $gruppen, 0, 3 );
}

/** Beispiele, die ein Zusatz-Plugin brauchen: Schlüssel => [ Bezeichnung, Plugin, Plugin läuft, Funktion ]. */
function ekg_test_zusaetze(): array {
	return array(
		'anmeldung'  => array( 'Termin mit Anmeldung', 'EKG Anmeldungen', function_exists( 'ekg_anm_vorgabe' ) && post_type_exists( 'veranstaltung' ), 'ekg_test_anmeldung' ),
		'newsletter' => array( 'Newsletter', 'EKG Newsletter', function_exists( 'ekg_nl_vorgabe' ), 'ekg_test_newsletter' ),
	);
}

/** Zusätze, die in diesen Testinhalten noch fehlen, auch wenn ihr Plugin noch nicht läuft. */
function ekg_test_offen(): array {
	return array_diff_key( ekg_test_zusaetze(), array_flip( (array) ( ( (array) get_option( EKG_TEST_OPTION, array() ) )['zusatz'] ?? array() ) ) );
}

/** Legt fehlende Zusätze an, deren Plugin läuft. Vorhandene Testinhalte bleiben unberührt. @return int Zahl der neuen Inhalte */
function ekg_test_ergaenzen(): int {
	$vorher = ekg_test_ids();
	foreach ( ekg_test_offen() as $schluessel => [ , , $laeuft, $anlegen ] ) {
		if ( $laeuft ) {
			$o             = (array) get_option( EKG_TEST_OPTION, array() );
			$o['zusatz'][] = $schluessel;   // zuerst merken, damit nach einem Abbruch nichts doppelt entsteht
			update_option( EKG_TEST_OPTION, $o, false );
			$anlegen();
		}
	}
	$neu = array_diff( ekg_test_ids(), $vorher );
	array_map( 'ekg_test_abdruck_merken', $neu );
	return count( $neu );
}

function ekg_test_abdruck_merken( int $id ): void {
	update_post_meta( $id, EKG_TEST_MARKE . '_abdruck', ekg_test_abdruck( $id ) );
}

function ekg_test_anmeldung(): void {
	$feld = static fn( string $key, string $name, string $art, string $je, bool $pflicht, array $optionen = array() ): array => array( 'key' => $key, 'name' => $name, 'art' => $art, 'je' => $je, 'pflicht' => $pflicht, 'gesundheit' => false, 'optionen' => $optionen, 'min' => null, 'max' => null );
	ekg_test_inhalt( array(
		'typ'     => 'veranstaltung',
		'titel'   => 'Termin mit Anmeldung',
		'auszug'  => 'Ein Termin mit Anmeldeformular, drei Plätzen und Warteliste.',
		'bereich' => EKG_HAUPTBEREICH,
		'bild'    => ekg_test_foto( 'brotkorb' ),
		'text'    => array( 'Hier lässt sich die Anmeldung ausprobieren. Es gibt nur drei Plätze, damit die Warteliste schnell zu sehen ist.', 'Wer sich anmeldet, bekommt eine Mail mit einem Link zum Abmelden. Der Betrag ist ein Beispiel, bitte nichts überweisen.' ),
		'tax'     => array( 'terminart' => 'veranstaltung' ),
		'meta'    => array(
			'ekg_beginn'     => ekg_test_tag( '+25 days', '18:00' ),
			'ekg_ende'       => ekg_test_tag( '+25 days', '20:30' ),
			'ekg_ort'        => 'Beispielhaus',
			'_ekg_anmeldung' => array(
				'aktiv'        => true,
				'ende'         => ekg_test_tag( '+23 days', '18:00' ),
				'plaetze'      => 3,
				'wer'          => 'weitere',
				'max_personen' => 3,
				'preis'        => 500,
				'konto'        => 'Beispielkonto, bitte nichts überweisen.',
				'felder'       => array( $feld( 'ftessen', 'Essen', 'auswahl', 'person', true, array( 'mit Fleisch', 'vegetarisch' ) ), $feld( 'ftnotiz', 'Möchten Sie uns etwas mitteilen?', 'mehrzeilig', 'anmeldung', false ) ),
				'kontakt'      => 'Toni Muster, test@example.org',
				'personen'     => array( get_current_user_id() ),
			) + ekg_anm_vorgabe(),
		),
	) );
}

/** Eine Liste, ein Entwurf und eine eigene Seite zum Bestellen. Die echte Seite „Newsletter“ entsteht erst mit der ersten echten Liste. */
function ekg_test_newsletter(): void {
	$listen = ekg_nl_listen();
	for ( $slug = 'test-newsletter', $i = 2; isset( $listen[ $slug ] ); ++$i ) {
		$slug = 'test-newsletter-' . $i;
	}
	$o          = (array) get_option( EKG_TEST_OPTION, array() );
	$o['liste'] = $slug;
	update_option( EKG_TEST_OPTION, $o, false );
	$listen[ $slug ] = array( 'name' => 'Test: Newsletter', 'text' => 'Beispiel zum Ausprobieren. Hier kommt kein echter Newsletter.', 'aktiv' => true, 'personen' => array( get_current_user_id() ) ) + ekg_nl_vorgabe();
	update_option( 'ekg_newsletter_listen', $listen );

	$foto = ekg_test_foto( 'adventskranz' );
	$bild = $foto ? '<!-- wp:image {"id":' . $foto . ',"sizeSlug":"large"} --><figure class="wp-block-image size-large"><img src="' . esc_url( (string) wp_get_attachment_image_url( $foto, 'large' ) ) . '" alt="' . esc_attr( EKG_TEST_FOTOS['adventskranz'][0] ) . '" class="wp-image-' . $foto . '"/></figure><!-- /wp:image -->' : '';
	ekg_test_inhalt( array(
		'typ'    => 'ekg_ausgabe',
		'titel'  => 'Newsletter mit Bild und Knopf',
		'status' => 'private',
		'meta'   => array( '_ekg_nl_liste' => $slug ),
		'text'   => array_filter( array(
			'Liebe Leserinnen und Leser,',
			'dies ist ein Beispieltext. Er zeigt, wie ein Newsletter im Postfach aussieht.',
			$bild,
			'## Das steht an',
			'- Erster Termin|Zweiter Termin|Dritter Termin',
			'<!-- wp:buttons --><div class="wp-block-buttons"><!-- wp:button --><div class="wp-block-button"><a class="wp-block-button__link wp-element-button" href="' . esc_url( home_url( '/termine/' ) ) . '">Alle Termine ansehen</a></div><!-- /wp:button --></div><!-- /wp:buttons -->',
			'Herzliche Grüße',
		) ),
	) );
	ekg_test_inhalt( array( 'typ' => 'page', 'titel' => 'Newsletter bestellen', 'auszug' => 'Beispielseite mit dem Formular.', 'bereich' => EKG_HAUPTBEREICH, 'text' => array( '<!-- wp:ekg/newsletter {"liste":"' . $slug . '"} /-->' ) ) );
}

function ekg_test_anlegen(): int {
	$haupt = EKG_HAUPTBEREICH;
	$kopf  = ekg_test_umriss();
	$blind = 'Dies ist ein Beispieltext. Er zeigt, wie ein normaler Absatz auf der Website aussieht, wenn er über mehrere Zeilen läuft und jemand ihn am Handy oder am Rechner liest.';
	$lang  = array( $blind, '## Eine Zwischenüberschrift', 'Hier steht ein weiterer Absatz mit Beispieltext. Zwischenüberschriften gliedern längere Nachrichten.', '- Erster Punkt einer Liste|Zweiter Punkt|Dritter Punkt mit etwas mehr Text', '## Noch ein Abschnitt', $blind );

	/* Nachrichten */
	$post = static fn( array $e ): int => ekg_test_inhalt( $e + array( 'typ' => 'post', 'bereich' => $haupt, 'text' => array( $blind ) ) );
	$post( array( 'titel' => 'Nachricht mit Bild', 'auszug' => 'So sieht eine Nachricht mit Bild und längerem Text aus.', 'datum' => ekg_test_tag( '-1 day' ), 'bild' => ekg_test_foto( 'adventskranz' ), 'text' => $lang ) );
	$post( array( 'titel' => 'Kurze Nachricht ohne Bild', 'auszug' => 'Nur ein Satz und kein Bild.', 'datum' => ekg_test_tag( '-4 days' ) ) );
	$post( array( 'titel' => 'Hervorgehobene Nachricht', 'auszug' => 'Diese Nachricht steht zwei Wochen lang hervorgehoben auf der Startseite.', 'datum' => ekg_test_tag( '-8 days' ), 'meta' => array( 'ekg_hervorheben_bis' => ekg_test_tag( '+14 days' ) ) ) );
	$post( array( 'titel' => 'Nachricht mit einer besonders langen Überschrift, die auf kleinen Bildschirmen über mehrere Zeilen läuft', 'auszug' => 'Damit lässt sich prüfen, ob lange Überschriften gut umbrechen.', 'datum' => ekg_test_tag( '-15 days' ), 'bild' => ekg_test_foto( 'fachwerk' ) ) );
	$post( array( 'titel' => 'Nachricht zum Thema Musik', 'auszug' => 'Diese Nachricht gehört zur Seite „Musik“.', 'datum' => ekg_test_tag( '-30 days' ), 'seiten' => array( 'gemeindeleben/musik' ) ) );
	$post( array( 'titel' => 'Entwurf, noch nicht sichtbar', 'auszug' => 'Diesen Entwurf sehen nur Angemeldete.', 'status' => 'draft' ) );
	$post( array( 'titel' => 'Geplante Nachricht', 'auszug' => 'Diese Nachricht erscheint in 30 Tagen von selbst.', 'datum' => ekg_test_tag( '+30 days' ), 'status' => 'future' ) );

	/* Termine */
	if ( post_type_exists( 'veranstaltung' ) ) {
		// Aus ChurchTools können auch Geräte in der Liste stehen. Räume, die im Kalenderfilter stehen, sind sicher welche.
		$raeume = get_terms( array( 'taxonomy' => 'raum', 'hide_empty' => false ) );
		$raeume = array_column( array_filter( is_array( $raeume ) ? $raeume : array(), static fn( WP_Term $t ): bool => (bool) get_term_meta( $t->term_id, 'ekg_im_filter', true ) ), 'slug' );
		$termin = static fn( string $art, string $beginn, string $ende, array $e ): int => ekg_test_inhalt( array_replace_recursive( array( 'typ' => 'veranstaltung', 'bereich' => $haupt, 'text' => array( $blind ), 'tax' => array( 'terminart' => $art, 'raum' => $raeume[0] ?? '' ), 'meta' => array( 'ekg_beginn' => $beginn, 'ekg_ende' => $ende ) ), $e ) );
		$tag    = 'ekg_test_tag';
		if ( ! ekg_naechster_gottesdienst() ) {
			$termin( 'gottesdienst', $tag( 'next sunday', '10:00' ), $tag( 'next sunday', '11:00' ), array( 'titel' => 'Gottesdienst', 'auszug' => 'Beispiel, solange noch keine Gottesdienste aus ChurchTools da sind.', 'meta' => array( 'ekg_bibelstelle' => 'Psalm 23', 'ekg_prediger' => 'Kim Beispiel', 'ekg_abendmahl' => true ) ) );
		}
		$termin( 'gruppe', $tag( 'next tuesday', '19:30' ), $tag( 'next tuesday', '21:00' ), array( 'titel' => 'Wöchentliche Gruppe', 'auszug' => 'Ein Termin, der sich jeden Dienstag wiederholt. Der dritte Termin fällt aus.', 'seiten' => array( 'gemeindeleben/erwachsene' ), 'tax' => array( 'raum' => $raeume[1] ?? '' ), 'meta' => array( 'ekg_serie' => 'FREQ=WEEKLY;BYDAY=TU;UNTIL=' . str_replace( '-', '', $tag( '+120 days' ) ), 'ekg_serie_ausfall' => gmdate( 'Y-m-d', strtotime( $tag( 'next tuesday' ) . ' +14 days' ) ) ) ) );
		$termin( 'konzert', $tag( '+12 days', '19:00' ), $tag( '+12 days', '20:30' ), array( 'titel' => 'Konzert mit Bild', 'auszug' => 'Eine besondere Veranstaltung. Sie steht groß oben auf der Startseite.', 'bild' => ekg_test_foto( 'gitarre' ), 'seiten' => array( 'gemeindeleben/musik' ), 'meta' => array( 'ekg_besonders' => true, 'ekg_eintritt' => 'frei' ) ) );
		// Ohne „Besondere Veranstaltung“ und schon in drei Tagen, damit er sicher unter „Was als Nächstes kommt“ steht.
		$termin( 'veranstaltung', $tag( '+3 days', '13:00' ), $tag( '+3 days', '17:00' ), array( 'titel' => 'Ausflug mit Bild', 'auszug' => 'Ein gewöhnlicher Termin mit Bild. Er steht unter „Was als Nächstes kommt“.', 'bild' => ekg_test_foto( 'wanderung' ), 'tax' => array( 'raum' => '' ), 'meta' => array( 'ekg_ort' => 'Treffpunkt Beispielplatz' ) ) );
		$termin( 'veranstaltung', $tag( '+75 days', '10:00' ), $tag( '+75 days', '17:00' ), array( 'titel' => 'Fest in einigen Wochen', 'auszug' => 'Eine besondere Veranstaltung, die erst später ist und unter „Darauf freuen wir uns“ steht.', 'bild' => ekg_test_foto( 'muffins' ), 'meta' => array( 'ekg_besonders' => true ) ) );
		$termin( 'kinder-familie', $tag( '+5 days', '15:00' ), $tag( '+5 days', '16:30' ), array( 'titel' => 'Nachmittag für Familien', 'auszug' => 'Ein einzelner Termin ohne Bild.', 'seiten' => array( 'gemeindeleben/kinder-familien' ) ) );
		$termin( 'jugend', $tag( '+20 days', '18:00' ), $tag( '+22 days', '14:00' ), array( 'titel' => 'Wochenende für Jugendliche', 'auszug' => 'Ein Termin über mehrere Tage mit Eintritt und eigener Adresse.', 'seiten' => array( 'gemeindeleben/jugend' ), 'tax' => array( 'raum' => '' ), 'meta' => array( 'ekg_eintritt' => '45', 'ekg_ort' => 'Beispielhaus', 'ekg_strasse' => 'Musterweg 1', 'ekg_plz' => '00000', 'ekg_stadt' => 'Musterstadt' ) ) );
		$termin( 'gruppe', $tag( '+8 days', '14:30' ), $tag( '+8 days', '16:00' ), array( 'titel' => 'Abgesagter Termin', 'auszug' => 'Abgesagte Termine fehlen auf der Startseite und stehen im Kalender nur auf Wunsch.', 'meta' => array( 'ekg_abgesagt' => true ) ) );
	}

	/* Personen, alle erfunden */
	$person = static fn( string $name, string|array $funktion, string $aufgabe, array $e = array() ): int => ekg_test_inhalt( array_replace_recursive( array( 'typ' => 'person', 'titel' => $name, 'bereich' => $haupt, 'text' => array(), 'tax' => array( 'funktion' => $funktion ), 'meta' => array( 'ekg_aufgabe' => $aufgabe ) ), $e ) );
	$offen  = array( 'bild' => $kopf, 'meta' => array( 'ekg_einwilligung' => true, 'ekg_einwilligung_am' => ekg_heute(), 'ekg_telefon' => '00000 000000', 'ekg_telefon_zeigen' => true, 'ekg_mail' => 'test@example.org', 'ekg_mail_zeigen' => true ) );
	$person( 'Kim Beispiel', 'pfarramt', 'Pfarramt', $offen + array( 'reihe' => 1, 'auszug' => 'Mit Bild, Telefon und Mailadresse, weil die Einwilligung eingetragen ist.', 'text' => array( $blind ) ) );
	$person( 'Toni Muster', 'gemeindebuero', 'Gemeindebüro', array( 'reihe' => 2, 'auszug' => 'Ohne Einwilligung, deshalb nur mit Knopf zum Kontaktformular.' ) );
	$person( 'Alex Musterfrau', 'kirchengemeinderat', 'Vorsitz', $offen + array( 'reihe' => 3 ) );
	$person( 'Robin Mustermann', 'kirchengemeinderat', 'Bauausschuss', array( 'reihe' => 4 ) );
	$person( 'Sascha Probe', 'kirchengemeinderat', 'Jugend', array( 'reihe' => 5 ) );

	/* Jeder weitere Bereich, zum Beispiel die Kitas */
	$i = 0;
	foreach ( ekg_weitere_bereiche() as $slug => $name ) {
		$post( array( 'titel' => 'Nachricht aus: ' . $name, 'auszug' => 'Diese Nachricht steht nur in diesem Bereich.', 'datum' => ekg_test_tag( '-2 days' ), 'bereich' => $slug, 'bild' => ekg_test_foto( $i % 2 ? 'teddys' : 'teddy' ), 'text' => $lang ) );
		$post( array( 'titel' => 'Für alle aus: ' . $name, 'auszug' => 'Diese Nachricht steht zusätzlich bei der Kirchengemeinde.', 'datum' => ekg_test_tag( '-6 days' ), 'bereich' => $slug, 'auch_in' => array( $haupt ) ) );
		if ( isset( $termin ) ) {
			$termin( 'kinder-familie', ekg_test_tag( '+' . ( 9 + $i ) . ' days', '19:30' ), ekg_test_tag( '+' . ( 9 + $i ) . ' days', '21:00' ), array( 'titel' => 'Elternabend', 'auszug' => 'Dieser Termin steht nur in diesem Bereich.', 'bereich' => $slug, 'tax' => array( 'raum' => '' ) ) );
			$termin( 'kinder-familie', ekg_test_tag( '+' . ( 40 + $i ) . ' days', '14:00' ), ekg_test_tag( '+' . ( 40 + $i ) . ' days', '17:00' ), array( 'titel' => 'Fest', 'auszug' => 'Eine besondere Veranstaltung dieses Bereichs, zusätzlich bei der Kirchengemeinde.', 'bereich' => $slug, 'auch_in' => array( $haupt ), 'bild' => ekg_test_foto( $i % 2 ? 'brotkorb' : 'spielplatz' ), 'tax' => array( 'raum' => '' ), 'meta' => array( 'ekg_besonders' => true ) ) );
		}
		/* Team: eine Person leitet die Einrichtung und die erste Gruppe, jede weitere Gruppe hat eine eigene Leitung */
		$gruppen = ekg_test_gruppen( $slug );
		$namen   = array( array( 'Mika Beispiel', 'Noa Muster', 'Ela Probe', 'Sam Muster', 'Ida Beispiel', 'Jo Probe' ), array( 'Luca Beispiel', 'Jona Muster', 'Nils Probe', 'Lou Muster', 'Ben Beispiel', 'Pia Probe' ) )[ $i % 2 ];
		$leitet  = static fn( int $nr ): array => isset( $gruppen[ $nr ] ) ? array( 'ekg_leitet' => $gruppen[ $nr ]->term_id ) : array();
		$in      = static fn( int $nr ): string => $gruppen[ $nr ]->slug ?? 'kita-team';
		$team    = static fn( int $nr, array $funktion, string $aufgabe, array $e = array(), array $meta = array() ): int => $person( $namen[ $nr ], $funktion, $aufgabe, array_replace_recursive( $e, array( 'reihe' => $nr + 1, 'bereich' => $slug, 'meta' => $meta ) ) );
		$team( 0, $gruppen ? array( 'kita-leitung', $in( 0 ) ) : array( 'kita-leitung' ), 'Leitung', $offen, $leitet( 0 ) );
		$team( 1, array( $in( 0 ) ), 'Pädagogische Fachkraft' );
		if ( isset( $gruppen[1] ) ) {
			$team( 2, array( $in( 1 ) ), 'Stellvertretende Kita-Leitung', $offen, $leitet( 1 ) );
			$team( 3, array( $in( 1 ) ), 'Pädagogische Fachkraft' );
		}
		if ( isset( $gruppen[2] ) ) {
			$team( 4, array( $in( 2 ) ), '', array(), $leitet( 2 ) );
		}
		if ( term_exists( 'kita-fsj', 'funktion' ) ) {
			$team( 5, array( 'kita-fsj' ), '' );
		}
		++$i;
	}

	/* Jahreslosung nur, wenn noch keine da ist. Der echte Wortlaut kommt von der Gemeinde. */
	if ( post_type_exists( 'jahreslosung' ) && ! ekg_jahreslosung_aktuell() ) {
		ekg_test_inhalt( array( 'typ' => 'jahreslosung', 'titel' => 'Hier steht die Jahreslosung', 'text' => array( 'Beispieltext für die Gedanken zur Jahreslosung.' ), 'bild' => ekg_test_foto( 'berge' ), 'meta' => array( 'ekg_jahr' => (int) substr( ekg_heute(), 0, 4 ), 'ekg_stelle' => 'Bibelstelle' ) ) );
	}

	array_map( 'ekg_test_abdruck_merken', ekg_test_ids() );
	ekg_test_ergaenzen();
	return count( ekg_test_ids() );
}
