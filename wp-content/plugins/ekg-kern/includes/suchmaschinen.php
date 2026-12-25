<?php
/**
 * Angaben für Suchmaschinen und für die Vorschau beim Teilen: Kurzbeschreibung, Vorschaubild und die Gemeinde mit Adresse und Öffnungszeiten.
 * Es steht nur etwas da, was auch auf der Website steht. Andere Plugins ergänzen eigene Inhalte über „ekg_beschreibung“, „ekg_teilen“ und „ekg_schema“.
 */
defined( 'ABSPATH' ) || exit;

/** Übernimmt schon ein bekanntes SEO-Plugin diese Angaben, bleibt EKG Kern still. Sonst stünde alles doppelt da. */
function ekg_suchangaben_aktiv(): bool {
	$fremd = defined( 'WPSEO_VERSION' ) || defined( 'RANK_MATH_VERSION' ) || defined( 'AIOSEO_VERSION' ) || defined( 'SEOPRESS_VERSION' );
	return (bool) apply_filters( 'ekg_suchangaben', ! $fremd );
}

/** Macht aus Inhalt reinen Text in einer Zeile und kürzt ihn am Wortende. */
function ekg_kurztext( string $html, int $laenge = 160 ): string {
	$text = html_entity_decode( wp_strip_all_tags( str_replace( '<', ' <', $html ) ), ENT_QUOTES | ENT_HTML5, 'UTF-8' );
	$text = trim( (string) preg_replace( array( '/[\s\x{a0}]+/u', '/ ([.,;:!?])/u' ), array( ' ', '$1' ), $text ) );
	if ( mb_strlen( $text ) <= $laenge ) {
		return $text;
	}
	$text = mb_substr( $text, 0, $laenge - 1 );
	return rtrim( (string) preg_replace( '/\s+\S*$/u', '', $text ), ' ,;:.–-' ) . ' …';
}

/** Text eines Inhalts: der Auszug, sonst der Anfang des Inhalts ohne Überschriften, Formulare, Listen von Terminen und Platzhalter. */
function ekg_inhalt_kurztext( WP_Post $p ): string {
	if ( post_password_required( $p ) ) {
		return '';
	}
	if ( '' !== trim( $p->post_excerpt ) ) {
		return ekg_kurztext( $p->post_excerpt );
	}
	$inhalt = excerpt_remove_blocks( strip_shortcodes( str_replace( EKG_PLATZHALTER, '', $p->post_content ) ) );
	return ekg_kurztext( (string) preg_replace( '~<(h[1-6]|figcaption)\b.*?</\1>~is', '', $inhalt ) );
}

/** Kurzbeschreibung der aufgerufenen Seite, leer wenn es nichts Sinnvolles gibt. Dann wählt Google selbst einen Satz aus. */
function ekg_beschreibung(): string {
	$text = '';
	$p    = get_queried_object();
	if ( is_front_page() ) {
		$text = ekg_profil( 'beschreibung' ) ?: get_bloginfo( 'description' ) ?: 'Gottesdienste, Termine und Neuigkeiten: ' . ekg_profil( 'name' );
	} elseif ( is_singular( 'jahreslosung' ) ) {
		$text = post_password_required( $p ) ? '' : get_the_title( $p ) . ' (' . get_post_meta( $p->ID, 'ekg_stelle', true ) . ')';
	} elseif ( is_singular() && ! is_singular( 'person' ) ) {
		$text = ekg_inhalt_kurztext( $p );
	} elseif ( ( is_home() || is_post_type_archive() ) && function_exists( 'ekg_titeldaten' ) ) {
		$text = (string) ekg_titeldaten()[1];
	}
	return ekg_kurztext( (string) apply_filters( 'ekg_beschreibung', $text ) );
}

/** Vorschaubild: das Beitragsbild, sonst das Website-Icon. Porträts von Personen werden nie zum Vorschaubild. */
function ekg_teilen_bild(): array {
	$id = is_singular() && ! is_singular( 'person' ) && ! post_password_required() ? (int) get_post_thumbnail_id( get_queried_object_id() ) : 0;
	if ( $id ) {
		// „EKG Social“ schneidet nach dem Fokuspunkt zu, damit in der Vorschau nichts Wichtiges fehlt.
		$zuschnitt = class_exists( 'EKG_Social_Images' ) ? EKG_Social_Images::crop( $id, 'facebook' ) : null;
		$bild      = is_array( $zuschnitt ) ? array( $zuschnitt['url'], $zuschnitt['breite'], $zuschnitt['hoehe'] ) : wp_get_attachment_image_src( $id, 'large' );
		if ( $bild ) {
			return array( 'url' => $bild[0], 'breite' => (int) $bild[1], 'hoehe' => (int) $bild[2], 'alt' => trim( (string) get_post_meta( $id, '_wp_attachment_image_alt', true ) ), 'gross' => true );
		}
	}
	$icon = (string) get_site_icon_url( 512 );
	return $icon ? array( 'url' => $icon, 'breite' => 512, 'hoehe' => 512, 'alt' => '', 'gross' => false ) : array();
}

/** Angaben für die Vorschau in WhatsApp, Facebook und anderen Diensten (Open Graph). */
function ekg_teilen_angaben(): array {
	if ( is_search() || is_404() || ! ( is_front_page() || is_singular() || is_home() || is_post_type_archive() ) ) {
		return array();
	}
	$teile = is_front_page() ? array() : (array) apply_filters( 'document_title_parts', array( 'title' => is_singular() ? get_the_title( get_queried_object_id() ) : ( is_home() ? get_the_title( (int) get_option( 'page_for_posts' ) ) : post_type_archive_title( '', false ) ) ) );
	$url   = is_front_page() ? home_url( '/' ) : ( is_singular() ? get_permalink( get_queried_object_id() ) : ( is_home() ? get_permalink( (int) get_option( 'page_for_posts' ) ) : get_post_type_archive_link( (string) get_query_var( 'post_type' ) ) ) );
	$bild  = ekg_teilen_bild();
	$name  = ekg_kurztext( get_bloginfo( 'name' ), 200 );
	$werte = array(
		'og:type'         => is_singular( 'post' ) ? 'article' : 'website',
		'og:locale'       => get_locale(),
		'og:site_name'    => $name,
		'og:title'        => ekg_kurztext( (string) ( $teile['title'] ?? '' ), 200 ) ?: $name,
		'og:description'  => ekg_beschreibung(),
		'og:url'          => (string) $url,
		'og:image'        => $bild['url'] ?? '',
		'og:image:width'  => $bild['breite'] ?? '',
		'og:image:height' => $bild['hoehe'] ?? '',
		'og:image:alt'    => $bild['alt'] ?? '',
		'twitter:card'    => empty( $bild['gross'] ) ? 'summary' : 'summary_large_image',
	);
	return array_filter( array_map( 'strval', (array) apply_filters( 'ekg_teilen', $werte ) ), 'strlen' );
}

/* ---------- Gemeinde und Bereiche für Suchmaschinen (schema.org) ---------- */

/** Wochenzeiten und angekündigte Schließtage. Benannte Zeiten, die sich überschneiden („mit Mittagessen“), werden zu einer Spanne. */
function ekg_schema_zeiten( string $bereich ): array {
	$gruppen = array();
	foreach ( ekg_zeiten( $bereich ) as $tag => $spannen ) {
		usort( $spannen, static fn( $x, $y ) => strcmp( $x[0], $y[0] ) );
		$ganz = array();
		foreach ( $spannen as $s ) {
			$letzte = array_key_last( $ganz );
			if ( null !== $letzte && $s[0] <= $ganz[ $letzte ][1] ) {
				$ganz[ $letzte ][1] = max( $ganz[ $letzte ][1], $s[1] );
			} else {
				$ganz[] = array( $s[0], $s[1] );
			}
		}
		foreach ( $ganz as $s ) {
			$gruppen[ $s[0] . '-' . $s[1] ][] = array( 1 => 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday' )[ $tag ];
		}
	}
	$liste = array();
	foreach ( $gruppen as $zeit => $tage ) {
		[ $von, $bis ] = explode( '-', $zeit );
		$liste[] = array( '@type' => 'OpeningHoursSpecification', 'dayOfWeek' => $tage, 'opens' => $von, 'closes' => $bis );
	}
	// Geänderte Zeiten sind freier Text und bleiben weg. Ganz geschlossen heißt bei Google: von 00:00 bis 00:00.
	foreach ( $liste ? ekg_ausnahmen_sichtbar( ekg_ausnahmen( $bereich ), ekg_heute() ) : array() as $a ) {
		if ( 'geschlossen' === $a['art'] ) {
			$liste[] = array( '@type' => 'OpeningHoursSpecification', 'opens' => '00:00', 'closes' => '00:00', 'validFrom' => $a['von'], 'validThrough' => $a['bis'] );
		}
	}
	return $liste;
}

/** Adresse und Telefon eines Bereichs. Die Mailadresse bleibt weg, sie ist auch sonst vor Spam-Sammlern verborgen. */
function ekg_schema_kontakt( string $bereich ): array {
	$d = ekg_bereich_daten( $bereich );
	if ( '' === $d['strasse'] || '' === $d['ort'] ) {
		return array_filter( array( 'telephone' => $d['telefon'] ) );
	}
	return array_filter( array(
		'address'   => array_filter( array( '@type' => 'PostalAddress', 'streetAddress' => $d['strasse'], 'postalCode' => $d['plz'], 'addressLocality' => $d['ort'], 'addressCountry' => 'DE' ) ),
		'telephone' => $d['telefon'],
	) );
}

/** Auf der Startseite die Gemeinde und ihr Büro, auf der Startseite eines weiteren Bereichs dessen Angaben. */
function ekg_schema(): array {
	$start    = home_url( '/' );
	$gemeinde = array( '@type' => 'Organization', '@id' => $start . '#gemeinde', 'name' => ekg_profil( 'name' ), 'url' => $start );
	$bereich  = ekg_bereich();
	$graph    = array();
	if ( is_front_page() ) {
		$logo    = ekg_logo_id() ? (string) wp_get_attachment_image_url( ekg_logo_id(), 'full' ) : '';
		$kanaele = array_values( array_filter( array_column( ekg_kanaele(), 'url' ) ) );
		$graph[] = $gemeinde + ekg_schema_kontakt( EKG_HAUPTBEREICH ) + array_filter( array( 'logo' => $logo, 'sameAs' => $kanaele ) );
		$ort     = array( 'name' => 'Gemeindebüro ' . ekg_profil( 'name' ), 'url' => $start );
		$bereich = EKG_HAUPTBEREICH;
	} elseif ( is_page() && EKG_HAUPTBEREICH !== $bereich && untrailingslashit( (string) get_permalink( get_queried_object_id() ) ) === untrailingslashit( home_url( ekg_bereich_daten( $bereich )['startseite'] ) ) ) {
		$ort = array( 'name' => ekg_kurztext( ekg_bereich_daten( $bereich )['name'], 200 ), 'url' => get_permalink( get_queried_object_id() ) );
	}
	if ( isset( $ort ) ) {
		$kontakt = ekg_schema_kontakt( $bereich );
		if ( isset( $kontakt['address'] ) ) {   // ohne Adresse wertet Google einen Ort nicht aus
			$graph[] = array( '@type' => 'LocalBusiness', '@id' => $ort['url'] . '#ort' ) + $ort + $kontakt
				+ array_filter( array( 'image' => (string) get_site_icon_url( 512 ), 'openingHoursSpecification' => ekg_schema_zeiten( $bereich ) ) )
				+ array( 'parentOrganization' => is_front_page() ? array( '@id' => $gemeinde['@id'] ) : $gemeinde );
		}
	}
	$graph = (array) apply_filters( 'ekg_schema', $graph );
	return $graph ? array( '@context' => 'https://schema.org', '@graph' => $graph ) : array();
}

add_action( 'wp_head', static function (): void {
	if ( ! ekg_suchangaben_aktiv() ) {
		return;
	}
	$teilen = ekg_teilen_angaben();
	if ( ! empty( $teilen['og:description'] ) ) {
		echo '<meta name="description" content="' . esc_attr( $teilen['og:description'] ) . '">' . "\n";
	}
	foreach ( $teilen as $name => $wert ) {
		echo '<meta ' . ( str_starts_with( $name, 'twitter:' ) ? 'name' : 'property' ) . '="' . esc_attr( $name ) . '" content="' . ( in_array( $name, array( 'og:url', 'og:image' ), true ) ? esc_url( $wert ) : esc_attr( $wert ) ) . '">' . "\n";
	}
	$schema = ekg_schema();
	if ( $schema ) {
		echo '<script type="application/ld+json">' . wp_json_encode( $schema, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG ) . "</script>\n";
	}
}, 5 );
