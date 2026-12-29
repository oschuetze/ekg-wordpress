<?php
/**
 * Angaben, die zu einer bestimmten Gemeinde gehören: Name, Ort, Logo, weitere Bereiche und eigene Seiten.
 * Im Code stehen nur neutrale Vorgaben. Die Startwerte liefert ein eigenes Gemeinde-Plugin, geändert werden sie unter Gemeinde > Einrichtung.
 */
defined( 'ABSPATH' ) || exit;

function ekg_profil_felder(): array {
	return array(
		'name'          => array( 'Name der Gemeinde', 'Steht im Fuß und als Beschreibung am Logo. Leer = Titel der Website.' ),
		'kurzname'      => array( 'Kurzer Name', 'Steht unter dem Namen einer Kita. Leer = Name der Gemeinde.' ),
		'ortsname'      => array( 'Ort in der Begrüßung', 'Für „Neu in …?“ auf der Startseite. Leer = „Neu hier?“' ),
		'beschreibung'  => array( 'Beschreibung der Website', 'Ein bis zwei Sätze, höchstens 160 Zeichen. Google zeigt sie unter dem Treffer der Startseite, WhatsApp in der Vorschau. Leer = Untertitel der Website.' ),
		'kartenadresse' => array( 'Adresse für die Anfahrt', 'Leer = Anschrift aus Öffnungszeiten & Kontakt.' ),
		'kartenpunkt'   => array( 'Punkt auf der Karte', ekg_kartenpunkt_hilfe() ),
	);
}

function ekg_profil( string $feld ): string {
	$p    = (array) get_option( 'ekg_profil', array() );
	$wert = trim( (string) ( $p[ $feld ] ?? '' ) );
	if ( '' !== $wert ) {
		return $wert;
	}
	switch ( $feld ) {
		case 'name':
			return html_entity_decode( get_bloginfo( 'name' ), ENT_QUOTES | ENT_HTML5, 'UTF-8' );
		case 'kurzname':
			return ekg_profil( 'name' );
		case 'kartenadresse':
			$d = ekg_bereich_daten( EKG_HAUPTBEREICH );
			return implode( ', ', array_filter( array( $d['strasse'], trim( $d['plz'] . ' ' . $d['ort'] ) ) ) );
	}
	return '';
}

function ekg_logo_id(): int {
	$p = (array) get_option( 'ekg_profil', array() );
	return (int) ( $p['logo'] ?? 0 );
}

/** Logo der Gemeinde als Bild, ohne Logo der Name als Text. */
function ekg_logo_html( string $zusatz = '' ): string {
	$bild = ekg_logo_id() ? wp_get_attachment_image_src( ekg_logo_id(), 'full' ) : false;
	$name = ekg_profil( 'name' );
	if ( ! $bild ) {
		return '<strong class="logo-text">' . esc_html( $name ) . '</strong>';
	}
	$hoehe  = min( 90, (int) $bild[2] ?: 90 );
	$breite = $bild[2] ? (int) round( $bild[1] * $hoehe / $bild[2] ) : 278;
	return '<img src="' . esc_url( $bild[0] ) . '" width="' . $breite . '" height="' . $hoehe . '" alt="' . esc_attr( $name . $zusatz ) . '">';
}

/* ---------- Gemeinde-Plugin ---------- */

/**
 * Startwerte einer Gemeinde. Sie kommen aus einem eigenen kleinen Plugin über den Filter „ekg_gemeinde“.
 * Aufbau und Regeln stehen in dessen AGENTS.md. Ohne ein solches Plugin gelten neutrale Vorgaben.
 */
function ekg_gemeinde(): array {
	$d = apply_filters( 'ekg_gemeinde', array() );
	return is_array( $d ) ? $d : array();
}

/** Öffnungszeiten aus dem Gemeinde-Plugin in der Form, die ekg_zeiten() liefert. */
function ekg_startzeiten( array $angaben ): array {
	$text   = static fn( $w ): string => is_scalar( $w ) ? sanitize_text_field( (string) $w ) : '';
	$zeiten = array();
	foreach ( ekg_wochentage() as $tag => $tagname ) {
		foreach ( array_filter( (array) ( $angaben['zeiten'][ mb_strtolower( $tagname ) ] ?? array() ), 'is_array' ) as $z ) {
			$zeiten[ $tag ][] = array( $text( $z['von'] ?? '' ), $text( $z['bis'] ?? '' ), $text( $z['name'] ?? '' ) );
		}
	}
	return ekg_zeiten_pruefen( $zeiten );
}

/** @return string[] */
function ekg_startzeiten_pruefen( array $angaben, string $wo ): array {
	$fehler = array();
	$gut    = ekg_startzeiten( $angaben );
	foreach ( (array) ( $angaben['zeiten'] ?? array() ) as $tag => $spannen ) {
		$nr = array_search( $tag, array_map( 'mb_strtolower', ekg_wochentage() ), true );
		if ( ! $nr || count( $gut[ $nr ] ?? array() ) !== count( (array) $spannen ) ) {
			$fehler[] = $wo . ': Zeiten für „' . $tag . '“ brauchen „von“ und „bis“ als 07:15, der Tag heißt montag bis sonntag.';
		}
	}
	return $fehler;
}

/** Sucht Fehler in den Angaben eines Gemeinde-Plugins. @return string[] */
function ekg_gemeinde_pruefen( array $d ): array {
	$fehler  = array();
	$abschnitte = (array) apply_filters( 'ekg_gemeinde_abschnitte', array( 'spenden' => null, 'youtube' => null ) );   // Abschnitte der Zusatz-Plugins: Name => erlaubte Felder, null = Plugin nicht aktiv
	$bekannt = array( 'gemeinde', 'logo', 'icon', 'kanaele', 'gemeindebuero', 'bereiche', 'kontakt', 'terminarten', 'gottesdienstformen', 'raeume', 'funktionen', 'churchtools', 'seiten', 'menue', 'bloecke', ...array_keys( $abschnitte ) );
	foreach ( array_diff( array_keys( $d ), $bekannt ) as $k ) {
		$fehler[] = 'Unbekannter Abschnitt „' . $k . '“.';
	}
	$felder = array(
		'gemeinde'    => array_keys( ekg_profil_felder() ),
		'kanaele'     => array_keys( ekg_kanaele() ),
		'churchtools' => array( 'url', 'kalender', 'dienste', 'raum' ),
		'kontakt'     => array( 'gemeindebuero', 'pfarrer', 'homepage' ),
		'gemeindebuero' => array( 'zeiten', 'zeiten_text' ),
	) + array_filter( $abschnitte );
	foreach ( $felder as $abschnitt => $erlaubt ) {
		foreach ( array_diff( array_keys( (array) ( $d[ $abschnitt ] ?? array() ) ), $erlaubt ) as $k ) {
			$fehler[] = $abschnitt . ': unbekanntes Feld „' . $k . '“.' . ( preg_match( '/token|passw|smtp/i', (string) $k ) ? ' Zugangsdaten gehören nicht in das Gemeinde-Plugin.' : '' );
		}
	}
	foreach ( array( 'gemeinde' => (array) ( $d['gemeinde'] ?? array() ) ) + array_filter( (array) ( $d['bereiche'] ?? array() ), 'is_array' ) as $wo => $e ) {
		if ( ! empty( $e['kartenpunkt'] ) && ! ekg_kartenpunkt( $e['kartenpunkt'] ) ) {
			$fehler[] = ( 'gemeinde' === $wo ? 'gemeinde' : 'bereiche, „' . ( $e['slug'] ?? '' ) . '“' ) . ': „kartenpunkt“ braucht Breite und Länge, zum Beispiel 48.12345, 9.12345.';
		}
	}
	foreach ( array( 'bereiche', 'gottesdienstformen', 'raeume', 'funktionen' ) as $abschnitt ) {
		foreach ( (array) ( $d[ $abschnitt ] ?? array() ) as $i => $e ) {
			$slug = is_array( $e ) ? (string) ( $e['slug'] ?? '' ) : '';
			if ( '' === $slug || sanitize_title( $slug ) !== $slug || empty( $e['name'] ) ) {
				$fehler[] = $abschnitt . ', Eintrag ' . ( (int) $i + 1 ) . ': „slug“ (nur Kleinbuchstaben, Ziffern, Bindestriche) und „name“ sind nötig.';
			}
			if ( 'bereiche' === $abschnitt && is_array( $e ) ) {
				$fehler = array_merge( $fehler, ekg_startzeiten_pruefen( $e, 'bereiche, „' . $slug . '“' ) );
			}
			if ( 'funktionen' === $abschnitt && ! empty( $e['bereich'] ) && ! in_array( $e['bereich'], array_merge( array( EKG_HAUPTBEREICH ), array_column( (array) ( $d['bereiche'] ?? array() ), 'slug' ) ), true ) ) {
				$fehler[] = 'funktionen, „' . $slug . '“: Den Bereich „' . $e['bereich'] . '“ gibt es nicht.';
			}
			if ( 'bereiche' === $abschnitt && ! empty( $e['farben'] ) && ! isset( ekg_farbreihen()[ $e['farben'] ] ) ) {
				$fehler[] = 'bereiche, „' . $slug . '“: Farben gibt es als ' . implode( ', ', array_keys( ekg_farbreihen() ) ) . '.';
			}
		}
	}
	$fehler = array_merge( $fehler, ekg_startzeiten_pruefen( (array) ( $d['gemeindebuero'] ?? array() ), 'gemeindebuero' ) );
	if ( function_exists( 'ekg_terminarten' ) ) {
		foreach ( array_diff( array_keys( (array) ( $d['terminarten'] ?? array() ) ), array_keys( ekg_terminarten() ) ) as $k ) {
			$fehler[] = 'terminarten: „' . $k . '“ gibt es nicht. Umbenennen lassen sich nur ' . implode( ', ', array_keys( ekg_terminarten() ) ) . '.';
		}
	}
	foreach ( (array) ( $d['bloecke'] ?? array() ) as $typ => $angabe ) {
		$gut = ekg_bloecke_startwert( $angabe );
		if ( ! isset( ekg_bloecke_typen()[ $typ ] ) || ! is_array( $angabe ) || array_diff_key( $angabe, array( 'an' => 1, 'aus' => 1 ) ) || count( $angabe, COUNT_RECURSIVE ) !== count( $gut, COUNT_RECURSIVE ) ) {
			$fehler[] = 'bloecke: „' . $typ . '“ braucht Listen „an“ und „aus“ mit Blocknamen wie core/table. Der Schlüssel ist die Inhaltsart, zum Beispiel post, veranstaltung oder page.';
		}
	}
	if ( ! empty( $d['logo'] ) && ! is_readable( (string) $d['logo'] ) ) {
		$fehler[] = 'logo: Die Datei fehlt.';
	}
	$masse = empty( $d['icon'] ) ? array( 1, 1 ) : ( is_readable( (string) $d['icon'] ) ? wp_getimagesize( (string) $d['icon'] ) : false );
	if ( ! $masse || $masse[0] !== $masse[1] ) {
		$fehler[] = 'icon: Die Datei fehlt oder ist nicht quadratisch.';
	}
	$seiten = ekg_struktur_seiten();
	foreach ( array_keys( $seiten ) as $pfad ) {
		$ober = dirname( (string) $pfad );
		if ( '.' !== $ober && ! isset( $seiten[ $ober ] ) ) {
			$fehler[] = 'seiten: Zu „' . $pfad . '“ fehlt die übergeordnete Seite „' . $ober . '“.';
		}
	}
	foreach ( (array) ( $d['menue'] ?? array() ) as $punkt ) {
		foreach ( array_merge( array( $punkt ), (array) ( $punkt['unter'] ?? array() ) ) as $m ) {
			$ziel = is_array( $m ) ? (string) ( $m['ziel'] ?? '' ) : (string) $m;
			if ( ! isset( $seiten[ $ziel ] ) && ! preg_match( '~^(/|https?://)~', $ziel ) ) {
				$fehler[] = 'menue: Die Seite „' . $ziel . '“ gibt es nicht.';
			} elseif ( ! isset( $seiten[ $ziel ] ) && empty( $m['titel'] ) ) {
				$fehler[] = 'menue: „' . $ziel . '“ braucht einen „titel“.';
			}
		}
	}
	return $fehler;
}

/** Legt eine Bilddatei als Logo oder Icon in die Mediathek. */
function ekg_logo_ablegen( string $pfad, string $name = 'Logo' ): int {
	$typ = wp_check_filetype( $pfad, array( 'png' => 'image/png', 'jpg|jpeg' => 'image/jpeg', 'webp' => 'image/webp' ) );
	if ( ! $typ['type'] || ! is_readable( $pfad ) ) {
		return 0;
	}
	$datei = wp_upload_bits( strtolower( $name ) . '.' . $typ['ext'], null, file_get_contents( $pfad ) );
	if ( ! empty( $datei['error'] ) ) {
		return 0;
	}
	require_once ABSPATH . 'wp-admin/includes/image.php';
	$id = wp_insert_attachment( array( 'post_mime_type' => $typ['type'], 'post_title' => $name, 'post_status' => 'inherit' ), $datei['file'] );
	if ( ! $id || is_wp_error( $id ) ) {
		return 0;
	}
	wp_update_attachment_metadata( $id, wp_generate_attachment_metadata( $id, $datei['file'] ) );
	return $id;
}

/** Nummer eines Bildes der Mediathek nach seinem Dateinamen, 0 = nicht vorhanden. */
function ekg_bild_nach_dateiname( string $name ): int {
	foreach ( ekg_medien_pfade() as $pfad => $id ) {
		if ( basename( (string) $pfad ) === $name && wp_attachment_is_image( $id ) ) {
			return $id;
		}
	}
	return 0;
}

/** Setzt das Website-Icon von WordPress, also das Bild im Browser-Tab, und erzeugt die Größen, die Browser und Handys abrufen. */
function ekg_icon_setzen( int $id ): void {
	if ( ! $id || ! wp_attachment_is_image( $id ) ) {
		update_option( 'site_icon', 0 );
		return;
	}
	if ( $id !== (int) get_option( 'site_icon' ) ) {
		require_once ABSPATH . 'wp-admin/includes/image.php';
		require_once ABSPATH . 'wp-admin/includes/class-wp-site-icon.php';
		$groessen = array( new WP_Site_Icon(), 'additional_sizes' );
		add_filter( 'intermediate_image_sizes_advanced', $groessen );
		wp_update_attachment_metadata( $id, wp_generate_attachment_metadata( $id, (string) get_attached_file( $id ) ) );
		remove_filter( 'intermediate_image_sizes_advanced', $groessen );
		update_option( 'site_icon', $id );
	}
}

/**
 * Übernimmt die Startwerte in die Datenbank, jeden genau einmal (Option „ekg_startwerte“ merkt sich, welche schon da waren).
 * Danach gilt nur noch, was in WordPress steht: Geändertes, Geleertes und Gelöschtes kommt nicht zurück.
 *
 * Bis 0.7 standen die Angaben der ersten Gemeinde im Code. Fehlt die Option, ist das so ein Bestand:
 * Dann entstehen keine neuen Bereiche, Räume und Formen, denn was dort fehlt, wurde gelöscht.
 */
function ekg_startwerte_uebernehmen(): void {
	$d = ekg_gemeinde();
	if ( ! $d ) {
		return;
	}
	$merker  = get_option( 'ekg_startwerte' );
	$bestand = ! is_array( $merker );
	$da      = $bestand ? array() : $merker;
	$stand   = md5( wp_json_encode( array( $d, taxonomy_exists( 'raum' ), EKG_KERN_VERSION ) ) );
	if ( ( $da['stand'] ?? '' ) === $stand ) {
		return;
	}
	require_once ABSPATH . 'wp-admin/includes/class-wp-upgrader.php';
	if ( ! WP_Upgrader::create_lock( 'ekg_startwerte', MINUTE_IN_SECONDS ) ) {
		return;   // Ein anderer Aufruf ist gerade dabei.
	}
	$text  = static fn( $w ): string => is_scalar( $w ) ? sanitize_text_field( (string) $w ) : '';
	$liste = static fn( string $k ): array => array_filter( (array) ( $d[ $k ] ?? array() ), 'is_array' );
	/** Wahr, wenn dieser Startwert zum ersten Mal kommt. */
	$erstmals = static function ( string $k ) use ( &$da ): bool {
		$neu      = empty( $da[ $k ] );
		$da[ $k ] = 1;
		return $neu;
	};

	$profil = (array) get_option( 'ekg_profil', array() );
	foreach ( array_keys( ekg_profil_felder() ) as $feld ) {
		$wert = $text( $d['gemeinde'][ $feld ] ?? '' );
		if ( '' !== $wert && $erstmals( 'gemeinde.' . $feld ) && empty( $profil[ $feld ] ) ) {
			$profil[ $feld ] = $wert;
		}
	}
	if ( ! empty( $d['logo'] ) && empty( $da['logo'] ) ) {
		$profil['logo'] = ( $profil['logo'] ?? 0 ) ?: ekg_logo_ablegen( (string) $d['logo'] );
		$da['logo']     = $profil['logo'] ? 1 : 0;
	}
	update_option( 'ekg_profil', $profil );
	if ( ! empty( $d['icon'] ) && empty( $da['icon'] ) ) {
		if ( ! get_option( 'site_icon' ) ) {
			ekg_icon_setzen( ekg_logo_ablegen( (string) $d['icon'], 'Icon' ) );
		}
		$da['icon'] = get_option( 'site_icon' ) ? 1 : 0;
	}

	$adresse = array( 'strasse', 'plz', 'ort' );
	// Satz und Zeiten gehören zusammen: Wer schon Zeiten eingetragen hat, bekommt beides nicht.
	$zeiten_setzen = static function ( string $slug, int $id, array $angaben ) use ( $erstmals, $text ): void {
		$zeiten = ekg_startzeiten( $angaben );
		if ( $zeiten && $erstmals( 'bereich.' . $slug . '.zeiten' ) && ! ekg_zeiten( $slug ) ) {
			update_term_meta( $id, 'ekg_zeiten', $zeiten );
			update_term_meta( $id, 'ekg_zeiten_text', $text( $angaben['zeiten_text'] ?? '' ) );
		}
	};
	$haupt = get_term_by( 'slug', EKG_HAUPTBEREICH, 'bereich' );
	if ( $haupt ) {
		$zeiten_setzen( EKG_HAUPTBEREICH, $haupt->term_id, (array) ( $d['gemeindebuero'] ?? array() ) );
	}

	$kontakt = (array) get_option( 'ekg_kontakt', array() );
	$namen   = (array) ( $d['kontakt'] ?? array() );
	foreach ( $liste( 'bereiche' ) as $b ) {
		$slug = sanitize_title( $text( $b['slug'] ?? '' ) );
		if ( ! $slug || EKG_HAUPTBEREICH === $slug ) {
			continue;
		}
		if ( $erstmals( 'bereich.' . $slug ) && ! $bestand && ! term_exists( $slug, 'bereich' ) ) {
			wp_insert_term( $text( $b['name'] ?? '' ) ?: $slug, 'bereich', array( 'slug' => $slug ) );
		}
		$t = get_term_by( 'slug', $slug, 'bereich' );
		if ( ! $t ) {
			continue;
		}
		foreach ( array( 'startseite', 'farben' ) as $feld ) {
			$wert = $text( $b[ $feld ] ?? '' );
			if ( '' !== $wert && $erstmals( 'bereich.' . $slug . '.' . $feld ) && ! get_term_meta( $t->term_id, 'ekg_' . $feld, true ) ) {
				update_term_meta( $t->term_id, 'ekg_' . $feld, $wert );
			}
		}
		// Straße, PLZ und Ort gehören zusammen: Steht schon etwas davon in WordPress, kommt nichts dazu.
		$ohne_adresse = ! array_filter( $adresse, static fn( $feld ) => '' !== (string) get_term_meta( $t->term_id, 'ekg_' . $feld, true ) );
		foreach ( array( ...$adresse, 'kartenpunkt' ) as $feld ) {
			$wert = $text( $b[ $feld ] ?? '' );
			if ( '' !== $wert && $erstmals( 'bereich.' . $slug . '.' . $feld ) && ( 'kartenpunkt' === $feld ? ! get_term_meta( $t->term_id, 'ekg_kartenpunkt', true ) : $ohne_adresse ) ) {
				update_term_meta( $t->term_id, 'ekg_' . $feld, $wert );
			}
		}
		$zeiten_setzen( $slug, $t->term_id, $b );
		// Das Logo muss schon in der Mediathek liegen. Fehlt es dort noch, bleibt der Startwert offen.
		$datei = $text( $b['logo'] ?? '' );
		$logo  = '' !== $datei && empty( $da[ 'bereich.' . $slug . '.logo' ] ) ? ekg_bild_nach_dateiname( $datei ) : 0;
		if ( $logo && $erstmals( 'bereich.' . $slug . '.logo' ) && ! get_term_meta( $t->term_id, 'ekg_logo', true ) ) {
			update_term_meta( $t->term_id, 'ekg_logo', $logo );
		}
		$namen[ $slug ] = array( 'name' => $b['formular'] ?? '' );
	}
	foreach ( array_filter( $namen, 'is_array' ) as $slug => $e ) {
		foreach ( array( 'name', 'hinweis' ) as $feld ) {
			$wert = $text( $e[ $feld ] ?? '' );
			if ( '' !== $wert && $erstmals( 'kontakt.' . $slug . '.' . $feld ) && empty( $kontakt[ $slug ][ $feld ] ) ) {
				$kontakt[ $slug ][ $feld ] = $wert;
			}
		}
	}
	update_option( 'ekg_kontakt', $kontakt, false );

	$kanaele = (array) get_option( 'ekg_kanaele', array() );
	foreach ( array_keys( ekg_kanaele() ) as $slug ) {
		$wert = esc_url_raw( $text( $d['kanaele'][ $slug ] ?? '' ), array( 'https', 'http' ) );
		if ( $wert && $erstmals( 'kanaele.' . $slug ) && ( $bestand ? ! isset( $kanaele[ $slug ] ) : empty( $kanaele[ $slug ] ) ) ) {
			$kanaele[ $slug ] = $wert;
		}
	}
	update_option( 'ekg_kanaele', $kanaele );

	$reihen = array();
	$gehoert = array();
	foreach ( array( 'gottesdienstformen' => 'gottesdiensttyp', 'raeume' => 'raum', 'funktionen' => 'funktion' ) as $k => $tax ) {
		foreach ( taxonomy_exists( $tax ) ? $liste( $k ) : array() as $b ) {
			$slug = sanitize_title( $text( $b['slug'] ?? '' ) );
			if ( ! $slug ) {
				continue;
			}
			$neu = $erstmals( $tax . '.' . $slug );
			if ( ! empty( $b['reihe'] ) && 'funktion' === $tax ) {
				$reihen[ $slug ] = absint( $b['reihe'] );
			}
			if ( ! empty( $b['bereich'] ) && 'funktion' === $tax ) {
				$gehoert[ $slug ] = sanitize_title( $text( $b['bereich'] ) );
			}
			if ( ! $neu ) {
				continue;
			}
			if ( ! $bestand && ! term_exists( $slug, $tax ) ) {
				wp_insert_term( $text( $b['name'] ?? '' ) ?: $slug, $tax, array( 'slug' => $slug ) );
			}
			$t = get_term_by( 'slug', $slug, $tax );
			if ( $t && $text( $b['erkennung'] ?? '' ) && ! get_term_meta( $t->term_id, 'ekg_erkennung', true ) ) {
				update_term_meta( $t->term_id, 'ekg_erkennung', $text( $b['erkennung'] ) );
			}
		}
	}
	foreach ( $reihen as $slug => $reihe ) {
		$t = get_term_by( 'slug', $slug, 'funktion' );
		if ( $t && $erstmals( 'funktion.' . $slug . '.reihe' ) && '' === get_term_meta( $t->term_id, 'ekg_reihe', true ) ) {
			update_term_meta( $t->term_id, 'ekg_reihe', $reihe );
		}
	}
	foreach ( $gehoert as $slug => $bereich ) {
		$t = get_term_by( 'slug', $slug, 'funktion' );
		if ( ! $t || ! term_exists( $bereich, 'bereich' ) || ! $erstmals( 'funktion.' . $slug . '.bereich' ) || get_term_meta( $t->term_id, 'ekg_bereich', true ) ) {
			continue;
		}
		// Wird die Gruppe schon anderswo verwendet, bleibt sie für alle offen.
		$fremde = get_posts( array( 'post_type' => 'person', 'post_status' => 'any', 'numberposts' => 1, 'fields' => 'ids', 'tax_query' => array(
			array( 'taxonomy' => 'funktion', 'terms' => $t->term_id ),
			array( 'taxonomy' => 'bereich', 'field' => 'slug', 'terms' => $bereich, 'operator' => 'NOT IN' ),
		) ) );
		if ( ! $fremde ) {
			update_term_meta( $t->term_id, 'ekg_bereich', $bereich );
		}
	}
	foreach ( function_exists( 'ekg_terminarten' ) ? (array) ( $d['terminarten'] ?? array() ) : array() as $slug => $name ) {
		$t = get_term_by( 'slug', (string) $slug, 'terminart' );
		if ( $t && $text( $name ) && $erstmals( 'terminart.' . $slug ) && html_entity_decode( $t->name, ENT_QUOTES, 'UTF-8' ) === ( ekg_terminarten()[ $slug ] ?? '' ) ) {
			wp_update_term( $t->term_id, 'terminart', array( 'name' => $text( $name ), 'slug' => $slug ) );
		}
	}

	if ( false === get_option( 'ekg_bloecke' ) && ! empty( $d['bloecke'] ) && $erstmals( 'bloecke' ) ) {
		update_option( 'ekg_bloecke', array_filter( array_map( 'ekg_bloecke_startwert', (array) $d['bloecke'] ) ), false );
	}

	// Die Werte für ChurchTools liegen bereit, auch wenn das Plugin erst später dazukommt. Zugangsdaten werden hier nie übernommen.
	$ct = (array) get_option( 'ekg_churchtools', array() );
	foreach ( array( 'url', 'kalender', 'dienste', 'raum' ) as $feld ) {
		$wert = $text( $d['churchtools'][ $feld ] ?? '' );
		$wert = 'url' === $feld ? esc_url_raw( $wert, array( 'https' ) ) : ( 'kalender' === $feld ? absint( $wert ) : $wert );
		if ( $wert && $erstmals( 'churchtools.' . $feld ) && ( $bestand ? ! array_key_exists( $feld, $ct ) : empty( $ct[ $feld ] ) ) ) {
			$ct[ $feld ] = $wert;
		}
	}
	if ( $ct ) {
		update_option( 'ekg_churchtools', $ct, false );
	}

	$da['stand'] = $stand;
	update_option( 'ekg_startwerte', $da );
	WP_Upgrader::release_lock( 'ekg_startwerte' );
	do_action( 'ekg_anzeige_geaendert' );
}
add_action( 'init', 'ekg_startwerte_uebernehmen' );   // nach den Taxonomien, die mit Rang 9 entstehen

/** Bestand aus einer Fassung vor 0.8.0 ohne Gemeinde-Plugin: Name, Logo und Kanäle würden fehlen. */
add_action( 'admin_notices', static function (): void {
	if ( false === get_option( 'ekg_startwerte' ) && ! ekg_gemeinde() && current_user_can( 'manage_options' ) ) {
		echo '<div class="notice notice-error"><p><strong>EKG Kern:</strong> Seit Version 0.8.0 stehen Name, Logo und Kanäle der Gemeinde in einem eigenen Plugin. Bitte das Gemeinde-Plugin installieren und aktivieren, bevor unter „Gemeinde“ etwas gespeichert wird.</p></div>';
	}
} );

if ( defined( 'WP_CLI' ) && WP_CLI ) {
	WP_CLI::add_command( 'ekg gemeinde', static function (): void {
		$fehler = ekg_gemeinde() ? ekg_gemeinde_pruefen( ekg_gemeinde() ) : array( 'Kein Gemeinde-Plugin aktiv oder seine Datei gemeinde.json ist ungültig.' );
		foreach ( $fehler as $f ) {
			WP_CLI::warning( $f );
		}
		$fehler ? WP_CLI::error( count( $fehler ) . ' Fehler gefunden.' ) : WP_CLI::success( 'Die Angaben sind in Ordnung.' );
	} );
}

/* ---------- Gemeinde > Einrichtung ---------- */

function ekg_profil_formular(): void {
	$p = (array) get_option( 'ekg_profil', array() );
	wp_enqueue_media();
	echo '<h2>Angaben zur Gemeinde</h2><form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="ekg_profil">';
	wp_nonce_field( 'ekg_profil' );
	echo '<table class="form-table">';
	foreach ( ekg_profil_felder() as $feld => [ $name, $hilfe ] ) {
		printf( '<tr><th><label for="p-%1$s">%2$s</label></th><td><input type="text" class="regular-text" style="width:100%%;max-width:34rem" id="p-%1$s" name="profil[%1$s]" value="%3$s"><p class="description">%4$s</p></td></tr>', esc_attr( $feld ), esc_html( $name ), esc_attr( $p[ $feld ] ?? '' ), esc_html( 'kartenpunkt' === $feld ? ekg_kartenpunkt_hilfe( (string) ( $p[ $feld ] ?? '' ) ) : $hilfe ) );
	}
	$logo = ekg_logo_id() ? (string) wp_get_attachment_image_url( ekg_logo_id(), 'full' ) : '';
	echo '<tr><th>Logo</th><td><input type="hidden" id="p-logo" name="profil[logo]" value="' . esc_attr( (string) ekg_logo_id() ) . '"><img id="p-logo-bild" src="' . esc_url( $logo ) . '" alt="" style="max-width:278px;max-height:90px;background:#fff;padding:8px"' . ( $logo ? '' : ' hidden' ) . '><p><button type="button" class="button" id="p-logo-waehlen">Logo auswählen</button> <button type="button" class="button" id="p-logo-weg">Ohne Logo</button></p><p class="description">Steht im Kopf der Website und in allen Mails. Ohne Logo steht dort der Name.</p></td></tr>';
	$icon = (string) get_site_icon_url( 192 );
	echo '<tr><th>Icon im Browser-Tab</th><td><input type="hidden" id="p-icon" name="profil[icon]" value="' . esc_attr( (string) (int) get_option( 'site_icon' ) ) . '"><img id="p-icon-bild" src="' . esc_url( $icon ) . '" alt="" style="width:64px;height:64px;object-fit:contain;background:#fff;padding:8px"' . ( $icon ? '' : ' hidden' ) . '><p><button type="button" class="button" id="p-icon-waehlen">Icon auswählen</button> <button type="button" class="button" id="p-icon-weg">Ohne Icon</button></p><p class="description">Steht im Browser-Tab, bei Lesezeichen und auf dem Startbildschirm von Handys. Am besten ein quadratisches Bild mit 512 Pixeln. Ohne Icon erscheint das Zeichen von WordPress.</p></td></tr></table>';
	submit_button( 'Speichern' );
	echo '</form>';
	wp_print_inline_script_tag( "( function () {
	for ( const [ art, titel ] of [ [ 'logo', 'Logo auswählen' ], [ 'icon', 'Icon auswählen' ] ] ) {
		const feld = document.getElementById( 'p-' + art ), bild = document.getElementById( 'p-' + art + '-bild' );
		const setzen = ( id, url ) => { feld.value = id; bild.src = url; bild.hidden = ! url; };
		document.getElementById( 'p-' + art + '-weg' ).addEventListener( 'click', () => setzen( 0, '' ) );
		document.getElementById( 'p-' + art + '-waehlen' ).addEventListener( 'click', () => {
			const wahl = wp.media( { title: titel, library: { type: 'image' }, multiple: false } );
			wahl.on( 'select', () => { const b = wahl.state().get( 'selection' ).first().toJSON(); setzen( b.id, b.url ); } );
			wahl.open();
		} );
	}
}() );" );
	echo '<h2>Weitere Bereiche</h2><p>Kitas und andere Einrichtungen mit eigenem Menü, eigenen Farben und eigenem Kontaktformular: <a href="' . esc_url( admin_url( 'edit-tags.php?taxonomy=bereich' ) ) . '">Bereiche verwalten</a>. Farben und Kontaktdaten stehen danach unter „Öffnungszeiten &amp; Kontakt“.</p>';
	$d      = ekg_gemeinde();
	$fehler = $d ? ekg_gemeinde_pruefen( $d ) : array();
	echo '<h2>Gemeinde-Plugin</h2><p>' . ( $d ? 'Aktiv. Seine Startwerte sind übernommen. Was hier in WordPress geändert wird, hat immer Vorrang.' : 'Keins aktiv. Es liefert die Startwerte einer Gemeinde: Name, Logo, Icon, Kanäle, Bereiche, Gottesdienstformen, Räume, Seiten und Menü.' ) . '</p>';
	if ( $fehler ) {
		echo '<div class="notice notice-warning inline"><p>Diese Angaben im Gemeinde-Plugin sind fehlerhaft:</p><ul><li>' . implode( '</li><li>', array_map( 'esc_html', $fehler ) ) . '</li></ul></div>';
	}
}

add_action( 'admin_post_ekg_profil', static function (): void {
	check_admin_referer( 'ekg_profil' );
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( 'Keine Berechtigung.' );
	}
	$ein    = (array) ( wp_unslash( $_POST )['profil'] ?? array() );
	$profil = (array) get_option( 'ekg_profil', array() );
	foreach ( array_keys( ekg_profil_felder() ) as $feld ) {
		$profil[ $feld ] = sanitize_text_field( $ein[ $feld ] ?? '' );
	}
	$logo           = absint( $ein['logo'] ?? 0 );
	$profil['logo'] = $logo && wp_attachment_is_image( $logo ) ? $logo : 0;
	update_option( 'ekg_profil', $profil );
	if ( isset( $ein['icon'] ) ) {
		ekg_icon_setzen( absint( $ein['icon'] ) );
	}
	do_action( 'ekg_anzeige_geaendert' );
	ekg_zurueck( 'ekg-einrichtung' );
} );
