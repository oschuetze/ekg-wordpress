<?php
/**
 * Was Claude einreichen kann. Alles bekommt den Status „Ausstehender Review“ und steht damit unter „Zur Freigabe“, auch wenn die
 * verbundene Person selbst veröffentlichen dürfte. Änderungen an Veröffentlichtem laufen über die Arbeitskopie von EKG Kern.
 */
defined( 'ABSPATH' ) || exit;

function ekg_claude_werkzeuge_schreiben(): array {
	$begriffe = static function ( string $tax ): array {
		$t = taxonomy_exists( $tax ) ? get_terms( array( 'taxonomy' => $tax, 'hide_empty' => false ) ) : array();
		return is_array( $t ) ? array_map( static fn( $n ) => html_entity_decode( $n, ENT_QUOTES, 'UTF-8' ), wp_list_pluck( $t, 'name', 'slug' ) ) : array();
	};
	$wahl   = static fn( array $namen, string $text ): array => array( 'type' => 'string', 'enum' => array_map( 'strval', array_keys( $namen ) ), 'description' => $text . ' ' . implode( ', ', array_map( static fn( $k, $n ) => "$k = $n", array_keys( $namen ), $namen ) ) );
	$titel  = array( 'type' => 'string', 'minLength' => 2, 'maxLength' => 200, 'description' => 'Titel ohne HTML' );
	$auszug = array( 'type' => 'string', 'maxLength' => 400, 'description' => 'Ein bis zwei Sätze für Kacheln, Listen und Suchmaschinen, ohne HTML' );
	$notiz  = array( 'type' => 'string', 'minLength' => 3, 'maxLength' => 500, 'description' => 'Kurz für die Person, die freigibt: was und warum, dazu offene Fragen und weitere betroffene Seiten.' );
	$inhalt = 'Einfaches HTML mit p, h2 bis h4, ul, ol, blockquote, table, hr und a, strong, em, br im Text. Der Titel gehört nicht hinein.';
	$zeit   = array( 'type' => 'string', 'pattern' => '^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}$' );
	$raeume = $begriffe( 'raum' );
	$termin = array(
		'beginn'   => $zeit + array( 'description' => 'Ortszeit, JJJJ-MM-TTThh:mm' ),
		'ende'     => $zeit,
		'ganztags' => array( 'type' => 'boolean' ),
	) + ( $raeume ? array( 'raum' => $wahl( $raeume, 'Eigener Raum:' ) ) : array() ) + array(
		'ort'      => array( 'type' => 'string', 'maxLength' => 150, 'description' => 'Nur wenn es kein eigener Raum ist, zum Beispiel „Rathausplatz“' ),
		'eintritt' => array( 'type' => 'string', 'maxLength' => 50, 'description' => 'Leer = keine Angabe, „frei“ oder der Betrag in Euro' ),
	);
	$tag    = array( 'type' => 'string', 'pattern' => '^(\d{4}-\d{2}-\d{2})?$' );
	$box    = array(
		'zeigen_von'        => $tag + array( 'description' => 'JJJJ-MM-TT, leer = sofort nach der Freigabe' ),
		'zeigen_bis'        => $tag + array( 'description' => 'JJJJ-MM-TT, letzter Tag auf der Startseite. Pflicht' ),
		'knopf_text'        => array( 'type' => 'string', 'maxLength' => 60 ),
		'knopf_ziel'        => array( 'type' => 'string', 'maxLength' => 500, 'description' => 'Adresse, nur zusammen mit knopf_text' ),
		'gottesdienste_von' => $tag + array( 'description' => 'JJJJ-MM-TT. Mit gottesdienste_bis listet die Box alle Gottesdienste dieser Tage selbst aus dem Kalender auf, sie gehören dann nicht in den Text.' ),
		'gottesdienste_bis' => $tag,
	);
	$mit_boxen    = isset( ekg_claude_typen()['startbox'] );
	$boxangaben   = static fn( string $text ): array => $mit_boxen ? array( 'startbox' => array( 'type' => 'object', 'properties' => $box, 'additionalProperties' => false, 'description' => $text ) ) : array();
	$mit_terminen = isset( ekg_claude_typen()['termin'] );
	$zusatz       = static fn( string $text ): array => array( 'termin' => array( 'type' => 'object', 'properties' => $termin, 'additionalProperties' => false, 'description' => $text ) );
	$w            = array(
		'aenderung_vorschlagen' => array(
			'titel'   => 'Änderung zur Freigabe einreichen',
			'text'    => 'Schlägt eine Änderung an einem vorhandenen Inhalt vor. Online bleibt die bisherige Fassung, bis jemand freigibt. Vorher inhalt_lesen aufrufen. Für einzelne Stellen „ersetzungen“ nutzen, nur für einen ganz neuen Text „inhalt“. Ein eigener offener Vorschlag wird dabei ergänzt.',
			'angaben' => array(
				'id'          => array( 'type' => 'integer' ),
				'stand'       => array( 'type' => 'string', 'description' => 'Der Wert „stand“ aus inhalt_lesen' ),
				'titel'       => $titel,
				'auszug'      => $auszug,
				'inhalt'      => array( 'type' => 'string', 'maxLength' => 200000, 'description' => 'Der ganze neue Text. ' . $inhalt . ' Bilder und andere Blöcke, die bleiben sollen, samt ihren Kommentaren <!-- wp:… --> unverändert übernehmen.' ),
				'ersetzungen' => array( 'type' => 'array', 'minItems' => 1, 'maxItems' => 40, 'description' => 'Einzelne Stellen im Text aus inhalt_lesen', 'items' => array( 'type' => 'object', 'additionalProperties' => false, 'required' => array( 'alt', 'neu' ), 'properties' => array(
					'alt' => array( 'type' => 'string', 'minLength' => 1, 'description' => 'Genau so im Text, dort nur einmal vorhanden' ),
					'neu' => array( 'type' => 'string' ),
				) ) ),
				'notiz'       => $notiz,
			) + ( $mit_terminen ? $zusatz( 'Nur bei Terminen ohne Wiederholung, nur was sich ändert' ) : array() ) + $boxangaben( 'Nur bei Startseiten-Boxen, nur was sich ändert. Leer = Angabe entfernen' ),
			'pflicht' => array( 'id', 'stand', 'notiz' ),
			'tun'     => 'ekg_claude_aendern',
		),
		'inhalt_anlegen'        => array(
			'titel'   => 'Neuen Inhalt zur Freigabe einreichen',
			'text'    => 'Legt eine neue Nachricht, einen Termin oder eine Seite an' . ( $mit_boxen ? ', dazu Startseiten-Boxen: kurze Kästen auf der Startseite für besondere Anlässe, die nach einem festen Tag von selbst verschwinden' : '' ) . '. Online geht alles erst nach der Freigabe. Vorher mit inhalte_suchen prüfen, ob es das schon gibt. Bilder und Wiederholungen ergänzt die Person im Editor. Eine neue Ausgabe des Gemeindebriefs entsteht nur dort, aus dem PDF.',
			'angaben' => array(
				'art'                => array( 'type' => 'string', 'enum' => array_keys( ekg_claude_typen_neu() ) ),
				'titel'              => $titel,
				'inhalt'             => array( 'type' => 'string', 'minLength' => 1, 'maxLength' => 200000, 'description' => $inhalt ),
				'auszug'             => $auszug,
				'bereich'            => $wahl( ekg_bereich_namen(), 'Ohne Angabe der Bereich der Person oder der übergeordneten Seite.' ),
				'gehoert_zu_seiten'  => array( 'type' => 'array', 'maxItems' => 5, 'items' => array( 'type' => 'integer' ), 'description' => 'Nur Nachrichten und Termine: Nummern der Seiten, auf denen sie zusätzlich erscheinen sollen' ),
				'uebergeordnete_seite' => array( 'type' => 'integer', 'description' => 'Nur Seiten' ),
				'notiz'              => $notiz,
			) + ( $mit_terminen ? $zusatz( 'Nur bei Terminen, dort ist „beginn“ Pflicht' ) + array( 'terminart' => $wahl( $begriffe( 'terminart' ), 'Nur bei Terminen:' ) ) : array() ) + $boxangaben( 'Nur bei Startseiten-Boxen, dort ist „zeigen_bis“ Pflicht' ),
			'pflicht' => array( 'art', 'titel', 'inhalt', 'notiz' ),
			'tun'     => 'ekg_claude_anlegen',
		),
	);
	return array_map( static fn( array $x ): array => $x + array( 'liest' => false ), $w );
}

/** Copyright ist beim Einreichen Pflicht, genau wie im Editor. */
function ekg_claude_copyright_pruefen( string $text, int $beitragsbild ): void {
	$fehlt = ekg_bilder_ohne_copyright( ekg_bilder_in( $text, $beitragsbild ) );
	if ( $fehlt ) {
		throw new EKG_Claude_Fehler( ekg_copyright_fehler( $fehlt, $text, $beitragsbild ) . ' Danach lässt sich der Vorschlag einreichen.' );
	}
}

/** Prüft Angaben zum Termin und liefert die Felder zum Speichern. @return array{meta:array<string,mixed>, raum:string|null} */
function ekg_claude_termin_pruefen( array $t, string $beginn, string $ende ): array {
	foreach ( array( 'beginn', 'ende' ) as $k ) {
		if ( isset( $t[ $k ] ) && ( '' === ekg_datum( substr( $t[ $k ], 0, 10 ) ) || substr( $t[ $k ], 11 ) > '23:59' || substr( $t[ $k ], 14 ) > '59' ) ) {
			throw new EKG_Claude_Fehler( "Das Datum oder die Uhrzeit bei „{$k}“ gibt es nicht." );
		}
	}
	$beginn = $t['beginn'] ?? $beginn;
	$ende   = $t['ende'] ?? $ende;
	if ( '' === $beginn ) {
		throw new EKG_Claude_Fehler( 'Ein Termin braucht „termin“ mit „beginn“.' );
	}
	if ( '' !== $ende && $ende <= $beginn ) {
		throw new EKG_Claude_Fehler( 'Das Ende liegt nicht nach dem Beginn. Wird der Beginn verschoben, bitte auch das Ende angeben.' );
	}
	$meta = array();
	foreach ( array( 'beginn', 'ende', 'ganztags', 'ort', 'eintritt' ) as $k ) {
		if ( isset( $t[ $k ] ) ) {
			$meta[ 'ekg_' . $k ] = is_string( $t[ $k ] ) ? sanitize_text_field( $t[ $k ] ) : $t[ $k ];
		}
	}
	if ( ! empty( $meta['ekg_ort'] ) && isset( $t['raum'] ) ) {
		throw new EKG_Claude_Fehler( 'Bitte entweder „raum“ oder „ort“ angeben.' );
	}
	return array( 'meta' => $meta, 'raum' => $t['raum'] ?? null );
}

/** Prüft Angaben zur Startseiten-Box mit denselben Regeln wie der Editor. @return array<string,string> Felder zum Speichern */
function ekg_claude_startbox_pruefen( array $b, int $id ): array {
	$meta = array();
	foreach ( array_intersect_key( EKG_CLAUDE_STARTBOX, $b ) as $angabe => $feld ) {
		$meta[ $feld ] = (string) ekg_startbox_felder()[ $feld ][1]( $b[ $angabe ] );
		if ( '' === $meta[ $feld ] && '' !== trim( $b[ $angabe ] ) ) {
			throw new EKG_Claude_Fehler( "„{$angabe}“ ist nicht gültig." );
		}
	}
	$anfrage = new WP_REST_Request();
	$anfrage->set_param( 'meta', $meta );
	$ergebnis = apply_filters( 'rest_pre_insert_' . EKG_STARTBOX, (object) array( 'ID' => $id, 'post_status' => 'pending' ), $anfrage );
	if ( is_wp_error( $ergebnis ) ) {
		throw new EKG_Claude_Fehler( $ergebnis->get_error_message() );
	}
	return $meta;
}

function ekg_claude_startbox_schreiben( int $id, array $meta ): void {
	foreach ( $meta as $feld => $wert ) {
		update_post_meta( $id, $feld, wp_slash( $wert ) );
	}
}

function ekg_claude_termin_schreiben( int $id, array $felder ): void {
	foreach ( $felder['meta'] as $feld => $wert ) {
		update_post_meta( $id, $feld, wp_slash( $wert ) );
	}
	if ( null !== $felder['raum'] ) {
		wp_set_object_terms( $id, $felder['raum'], 'raum' );
		// Eigener Raum und freier Ort schließen sich aus, sonst hätte der alte Ort Vorrang.
		foreach ( array( 'ekg_ort', 'ekg_strasse', 'ekg_plz', 'ekg_stadt' ) as $feld ) {
			update_post_meta( $id, $feld, '' );
		}
	} elseif ( ! empty( $felder['meta']['ekg_ort'] ) ) {
		wp_set_object_terms( $id, array(), 'raum' );
	}
}

/** Meldet Überschneidungen im Raum, auch aus ChurchTools. */
function ekg_claude_raum_hinweis( int $id ): string {
	$raeume = 'veranstaltung' === get_post_type( $id ) ? wp_get_object_terms( $id, 'raum', array( 'fields' => 'ids' ) ) : array();
	if ( ! $raeume || is_wp_error( $raeume ) ) {
		return '';
	}
	$r = new WP_REST_Request( 'POST', '/ekg/v1/raumpruefung' );
	$r->set_body_params( array( 'post' => $id, 'raeume' => $raeume, 'beginn' => (string) get_post_meta( $id, 'ekg_beginn', true ), 'ende' => (string) get_post_meta( $id, 'ekg_ende', true ) ) );
	$konflikte = rest_do_request( $r )->get_data()['konflikte'] ?? array();
	return $konflikte ? "\nAchtung, der Raum ist zu dieser Zeit schon belegt: " . implode( '; ', array_column( $konflikte, 'text' ) ) . '. Bitte der Person sagen.' : '';
}

/** Speichert und reicht ein. Unveränderte Teile des Textes bleiben auch dann erhalten, wenn die Person sie selbst nicht schreiben dürfte. */
function ekg_claude_einreichen( int $id, array $spalten, string $notiz ): void {
	update_post_meta( $id, '_ekg_claude', wp_slash( array( 'zeit' => time(), 'notiz' => sanitize_textarea_field( $notiz ) ) ) );
	$ergebnis = ekg_ohne_kses( static fn() => wp_update_post( wp_slash( array( 'ID' => $id, 'post_status' => 'pending' ) + $spalten ), true ) );
	if ( is_wp_error( $ergebnis ) ) {
		throw new EKG_Claude_Fehler( 'Speichern ging nicht: ' . $ergebnis->get_error_message() );
	}
}

/** Ist der Inhalt gerade im Editor offen, auch bei der verbundenen Person selbst? Beide Fassungen würden sich sonst überschreiben. */
function ekg_claude_offen_im_editor( int $id ): bool {
	return (int) get_post_meta( $id, '_edit_lock', true ) > time() - 150;
}

function ekg_claude_ersetzen( string $text, array $ersetzungen ): string {
	foreach ( $ersetzungen as $e ) {
		$n = substr_count( $text, $e['alt'] );
		if ( 1 !== $n ) {
			throw new EKG_Claude_Fehler( ( $n ? "Diese Stelle kommt $n-mal vor, bitte mehr Text davor oder danach mitnehmen: " : 'Diese Stelle steht nicht so im Text: ' ) . wp_html_excerpt( $e['alt'], 120, ' …' ) );
		}
		$text = str_replace( $e['alt'], $e['neu'], $text );
	}
	return $text;
}

function ekg_claude_aendern( array $a ): string {
	require_once ABSPATH . 'wp-admin/includes/post.php';   // wp_check_post_lock() für EKG Kern
	[ $p, $fassung ] = ekg_claude_fassung( $a['id'] );
	$online          = 'publish' === $p->post_status || 'future' === $p->post_status;
	if ( ! current_user_can( 'edit_post', $p->ID ) && ! ekg_darf_mit_freigabe_aendern( $p->ID ) ) {
		throw new EKG_Claude_Fehler( 'Für diesen Inhalt ist die verbundene Person nicht zuständig. Zuständig ist der Bereich ' . ekg_claude_bereichname( ekg_bereich_von( $p->ID ) ) . '.' );
	}
	$offen = $online ? ekg_offene_aenderung( $p->ID ) : null;
	if ( $offen && $offen->ID !== $fassung->ID && ( ! ekg_claude_ist_eigener( $offen ) || ekg_claude_offen_im_editor( $offen->ID ) ) && ( 'pending' === $offen->post_status || ekg_claude_offen_im_editor( $offen->ID ) || ekg_aenderung_unterschiede( $offen->ID ) ) ) {
		throw new EKG_Claude_Fehler( 'Dazu gibt es schon eine offene Änderung. Sie muss zuerst freigegeben oder verworfen werden: ' . ekg_pruef_url( $offen->ID ) );
	}
	if ( ( ! $online || $fassung !== $p ) && ekg_claude_offen_im_editor( $fassung->ID ) ) {
		throw new EKG_Claude_Fehler( 'Der Entwurf ist gerade im Editor geöffnet. Bitte dort speichern und schließen, nach etwa drei Minuten noch einmal versuchen.' );
	}
	if ( ! hash_equals( ekg_claude_stand( $fassung ), $a['stand'] ) ) {
		throw new EKG_Claude_Fehler( 'Der Text hat sich inzwischen geändert, oder „stand“ stimmt nicht. Bitte mit inhalt_lesen neu lesen.' );
	}
	if ( isset( $a['inhalt'], $a['ersetzungen'] ) ) {
		throw new EKG_Claude_Fehler( 'Bitte entweder „inhalt“ oder „ersetzungen“ angeben.' );
	}
	$aus_ct = (bool) get_post_meta( $p->ID, 'ekg_ct_id', true );
	if ( $aus_ct && ( isset( $a['titel'] ) || isset( $a['termin'] ) ) ) {
		throw new EKG_Claude_Fehler( 'Titel, Zeit und Ort dieses Termins kommen aus ChurchTools und werden dort geändert.' );
	}

	if ( isset( $a['auszug'] ) && 'gemeindebrief' === $p->post_type ) {
		throw new EKG_Claude_Fehler( 'Ein Gemeindebrief hat keinen Auszug, es erscheint der Anfang des Textes.' );
	}

	$spalten = array();
	if ( isset( $a['titel'] ) ) {
		$spalten['post_title'] = sanitize_text_field( $a['titel'] );
	}
	if ( isset( $a['auszug'] ) ) {
		$spalten['post_excerpt'] = sanitize_textarea_field( $a['auszug'] );
	}
	if ( isset( $a['inhalt'] ) || isset( $a['ersetzungen'] ) ) {
		$spalten['post_content'] = ekg_claude_bloecke( $a['inhalt'] ?? ekg_claude_ersetzen( $fassung->post_content, $a['ersetzungen'] ), $fassung->post_content, $p->post_type );
	}
	$spalten = array_filter( $spalten, static fn( string $wert, string $spalte ): bool => $wert !== $fassung->$spalte, ARRAY_FILTER_USE_BOTH );
	$felder  = null;
	if ( ! empty( $a['termin'] ) ) {
		if ( 'veranstaltung' !== $p->post_type || get_post_meta( $fassung->ID, 'ekg_serie', true ) ) {
			throw new EKG_Claude_Fehler( 'Zeit und Ort lassen sich nur bei Terminen ohne Wiederholung ändern. Wiederholungen bitte im Editor.' );
		}
		$felder = ekg_claude_termin_pruefen( $a['termin'], (string) get_post_meta( $fassung->ID, 'ekg_beginn', true ), (string) get_post_meta( $fassung->ID, 'ekg_ende', true ) );
	}
	$box = array();
	if ( ekg_claude_ist_startbox( $p ) ) {
		if ( isset( $a['auszug'] ) ) {
			throw new EKG_Claude_Fehler( 'Eine Startseiten-Box hat keinen Auszug.' );
		}
		$box = array_filter( ekg_claude_startbox_pruefen( $a['startbox'] ?? array(), $fassung->ID ), static fn( string $wert, string $feld ): bool => $wert !== (string) get_post_meta( $fassung->ID, $feld, true ), ARRAY_FILTER_USE_BOTH );
	} elseif ( ! empty( $a['startbox'] ) ) {
		throw new EKG_Claude_Fehler( '„startbox“ gibt es nur bei Startseiten-Boxen.' );
	}
	if ( ! $spalten && ! $felder && ! $box ) {
		throw new EKG_Claude_Fehler( 'Das ist schon der vorhandene Text, es gibt nichts zu ändern.' );
	}
	if ( isset( $spalten['post_content'] ) && '' === trim( $spalten['post_content'] ) ) {
		throw new EKG_Claude_Fehler( 'Der Text wäre danach leer.' );
	}
	ekg_claude_copyright_pruefen( $spalten['post_content'] ?? $fassung->post_content, (int) get_post_thumbnail_id( $fassung ) );

	$ziel = $fassung->ID;
	if ( $online && $fassung === $p ) {
		$ziel = ekg_aenderung_anlegen( $p->ID );
		if ( ! $ziel ) {
			throw new EKG_Claude_Fehler( 'Die Änderung ließ sich nicht anlegen. Bitte später noch einmal versuchen.' );
		}
	}
	if ( $felder ) {
		ekg_claude_termin_schreiben( $ziel, $felder );
	}
	ekg_claude_startbox_schreiben( $ziel, $box );
	ekg_claude_einreichen( $ziel, $spalten, $a['notiz'] );
	return 'Eingereicht: „' . ekg_claude_titel( get_post( $ziel ) ) . '“ steht jetzt unter „Zur Freigabe“.' . ( $online ? ' Online ist weiter die bisherige Fassung.' : ' Der Inhalt ist noch nicht online.' )
		. ekg_claude_links( $ziel ) . ekg_claude_raum_hinweis( $ziel );
}

function ekg_claude_links( int $id ): string {
	$vorschau = ekg_claude_ist_startbox( get_post( $id ) ) ? ekg_startbox_probe_url( $id ) : get_preview_post_link( $id );
	return "\nPrüfen und freigeben: " . ( ekg_aenderung_original( $id ) ? ekg_pruef_url( $id ) : admin_url( 'post.php?action=edit&post=' . $id ) ) . "\nVorschau: " . $vorschau . "\nBeide Links brauchen eine Anmeldung an der Website.";
}

function ekg_claude_anlegen( array $a ): string {
	$typ = ekg_claude_typen()[ $a['art'] ];
	$ich = get_current_user_id();
	$ist_box = 'ekg_startbox' === $typ;
	if ( ! current_user_can( get_post_type_object( $typ )->cap->edit_posts ) ) {
		throw new EKG_Claude_Fehler( 'Die verbundene Person darf das nicht anlegen.' );
	}
	foreach ( array( 'uebergeordnete_seite' => 'page' === $typ, 'gehoert_zu_seiten' => in_array( $typ, array( 'post', 'veranstaltung' ), true ), 'auszug' => ! $ist_box, 'startbox' => $ist_box, 'termin' => 'veranstaltung' === $typ, 'terminart' => 'veranstaltung' === $typ ) as $feld => $passt ) {
		if ( ! empty( $a[ $feld ] ) && ! $passt ) {
			throw new EKG_Claude_Fehler( "„{$feld}“ gibt es bei dieser Art von Inhalt nicht." );
		}
	}
	$eltern = $a['uebergeordnete_seite'] ?? 0;
	foreach ( array_merge( $eltern ? array( $eltern ) : array(), $a['gehoert_zu_seiten'] ?? array() ) as $seite ) {
		$s = ekg_claude_inhalt( $seite );
		if ( 'page' !== $s->post_type || 'publish' !== $s->post_status ) {
			throw new EKG_Claude_Fehler( "[$seite] ist keine veröffentlichte Seite." );
		}
	}
	if ( $ist_box && EKG_HAUPTBEREICH !== ( $a['bereich'] ?? EKG_HAUPTBEREICH ) ) {
		throw new EKG_Claude_Fehler( 'Startseiten-Boxen gehören immer zum Bereich ' . ekg_claude_bereichname( EKG_HAUPTBEREICH ) . '.' );
	}
	$bereich = $ist_box ? EKG_HAUPTBEREICH : $a['bereich'] ?? ( $eltern ? ekg_bereich_von( $eltern ) : ekg_standardbereich( $ich ) );
	if ( $eltern && $bereich !== ekg_bereich_von( $eltern ) ) {
		throw new EKG_Claude_Fehler( 'Eine Unterseite gehört zum Bereich der übergeordneten Seite: ' . ekg_claude_bereichname( ekg_bereich_von( $eltern ) ) . '.' );
	}
	if ( ! ekg_darf_bereich( $ich, array( $bereich ) ) ) {
		throw new EKG_Claude_Fehler( 'Für den Bereich ' . ekg_claude_bereichname( $bereich ) . ' ist die verbundene Person nicht zuständig.' );
	}
	$titel = sanitize_text_field( $a['titel'] );
	foreach ( ekg_claude_eigene() as $p ) {
		if ( $typ === $p->post_type && ! ekg_aenderung_original( $p->ID ) && ekg_claude_titel( $p ) === $titel ) {
			throw new EKG_Claude_Fehler( 'Einen eigenen Entwurf mit diesem Titel gibt es schon: ' . ekg_claude_zeile( $p ) . '. Zum Überarbeiten inhalt_lesen und aenderung_vorschlagen nutzen.' );
		}
	}
	$inhalt = ekg_claude_bloecke( $a['inhalt'], '', $typ );
	if ( '' === trim( $inhalt ) ) {
		throw new EKG_Claude_Fehler( 'Der Text ist leer.' );
	}
	$felder = 'veranstaltung' === $typ ? ekg_claude_termin_pruefen( $a['termin'] ?? array(), '', '' ) : null;
	$box    = $ist_box ? ekg_claude_startbox_pruefen( $a['startbox'] ?? array(), 0 ) : array();

	// Erst als Entwurf mit Bereich und Feldern, dann einreichen: Die Mail geht an die Zuständigen des Bereichs.
	$id = ekg_ohne_kses( static fn() => wp_insert_post( wp_slash( array(
		'post_type' => $typ, 'post_status' => 'draft', 'post_author' => $ich, 'post_title' => $titel, 'post_content' => $inhalt,
		'post_excerpt' => sanitize_textarea_field( $a['auszug'] ?? '' ), 'post_parent' => $eltern,
	) ), true ) );
	if ( is_wp_error( $id ) ) {
		throw new EKG_Claude_Fehler( 'Anlegen ging nicht: ' . $id->get_error_message() );
	}
	if ( ! $ist_box ) {
		wp_set_object_terms( $id, $bereich, 'bereich' );
	}
	ekg_claude_startbox_schreiben( $id, $box );
	foreach ( array_unique( $a['gehoert_zu_seiten'] ?? array() ) as $seite ) {
		add_post_meta( $id, 'ekg_seite', $seite );
	}
	if ( $felder ) {
		ekg_claude_termin_schreiben( $id, $felder );
		if ( ! empty( $a['terminart'] ) ) {
			wp_set_object_terms( $id, $a['terminart'], 'terminart' );
		}
	}
	ekg_claude_einreichen( $id, array(), $a['notiz'] );
	return 'Eingereicht: „' . $titel . '“ steht jetzt als [' . $id . '] unter „Zur Freigabe“ und ist noch nicht online.' . ekg_claude_links( $id ) . ekg_claude_raum_hinweis( $id );
}

/** Wer freigibt, sieht in der Liste, dass Claude beteiligt war, und die Notiz dazu. */
add_filter( 'ekg_freigaben', static function ( array $liste ): array {
	foreach ( $liste as &$e ) {
		$c = empty( $e['id'] ) ? null : get_post_meta( (int) $e['id'], '_ekg_claude', true );
		if ( is_array( $c ) ) {
			$e['hinweis'] = trim( ( $e['hinweis'] ?? '' ) . ' Mit Claude verfasst: ' . $c['notiz'] );
		}
	}
	return $liste;
} );
