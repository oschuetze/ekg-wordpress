<?php
/** Tabelle der Einzeltermine und Abfragen darauf. Die Quelle bleiben die Felder am Termin. */
defined( 'ABSPATH' ) || exit;

function ekg_termine_tabelle(): string {
	return $GLOBALS['wpdb']->prefix . 'ekg_termine_daten';
}

function ekg_termine_tabelle_anlegen(): void {
	require_once ABSPATH . 'wp-admin/includes/upgrade.php';
	dbDelta( 'CREATE TABLE ' . ekg_termine_tabelle() . ' (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  post_id bigint(20) unsigned NOT NULL,
  beginn datetime NOT NULL,
  ende datetime NOT NULL,
  hat_ende tinyint(1) NOT NULL DEFAULT 0,
  PRIMARY KEY  (id),
  KEY post_id (post_id),
  KEY beginn (beginn),
  KEY ende (ende)
) ' . $GLOBALS['wpdb']->get_charset_collate() . ';' );
	update_option( 'ekg_termine_tabelle', EKG_TERMINE_VERSION );
}

function ekg_termine_horizont(): string {
	return wp_date( 'Y-m-d', strtotime( '+' . EKG_SERIE_MONATE . ' months' ) );
}

function ekg_termin_neu_berechnen( int $id ): void {
	global $wpdb;
	$tabelle = ekg_termine_tabelle();
	$wpdb->delete( $tabelle, array( 'post_id' => $id ), array( '%d' ) );
	if ( 'veranstaltung' !== get_post_type( $id ) ) {
		return;
	}
	$m        = static fn( string $k ): string => (string) get_post_meta( $id, $k, true );
	$einzeln  = ekg_serie_berechnen( $m( 'ekg_beginn' ), $m( 'ekg_ende' ), $m( 'ekg_serie' ), $m( 'ekg_serie_ausfall' ), $m( 'ekg_serie_zusatz' ), ekg_termine_horizont() );
	$ganztags = (bool) get_post_meta( $id, 'ekg_ganztags', true );
	foreach ( array_chunk( $einzeln, 200 ) as $paket ) {
		$werte = array();
		foreach ( $paket as $t ) {
			$beginn = str_replace( 'T', ' ', $t['beginn'] ) . ':00';
			// Ohne Ende gilt ein Termin eine Stunde lang als laufend, ganztägige bis Mitternacht.
			$ende    = $t['ende'] ? str_replace( 'T', ' ', $t['ende'] ) . ':00' : gmdate( 'Y-m-d H:i:s', strtotime( $beginn . ' UTC' ) + HOUR_IN_SECONDS );
			$ende    = $ganztags ? substr( $t['ende'] ?: $t['beginn'], 0, 10 ) . ' 23:59:00' : $ende;
			$werte[] = $wpdb->prepare( '(%d,%s,%s,%d)', $id, $beginn, $ende, $t['ende'] ? 1 : 0 );
		}
		$wpdb->query( "INSERT INTO $tabelle (post_id,beginn,ende,hat_ende) VALUES " . implode( ',', $werte ) ); // phpcs:ignore WordPress.DB.PreparedSQL
	}
}

function ekg_termine_alle_neu_berechnen( bool $nur_serien = false ): int {
	$abfrage = array( 'post_type' => 'veranstaltung', 'post_status' => 'any', 'numberposts' => -1, 'fields' => 'ids' );
	if ( $nur_serien ) {
		$abfrage['meta_query'] = array( array( 'key' => 'ekg_serie', 'value' => '', 'compare' => '!=' ) );
	}
	$ids = get_posts( $abfrage );
	array_map( 'ekg_termin_neu_berechnen', $ids );
	return count( $ids );
}

/** Merkt sich geänderte Termine und rechnet sie vor der nächsten Abfrage oder am Ende des Aufrufs neu. */
function ekg_termine_vormerken( ?int $id = null ): void {
	static $offen = array();
	if ( null !== $id ) {
		$offen[ $id ] = true;
		return;
	}
	$jetzt = array_keys( $offen );
	$offen = array();
	array_map( 'ekg_termin_neu_berechnen', $jetzt );
}
$ekg_bei_feldaenderung = static function ( $meta_id, $id, $schluessel ): void {
	if ( in_array( $schluessel, array( 'ekg_beginn', 'ekg_ende', 'ekg_ganztags', 'ekg_serie', 'ekg_serie_ausfall', 'ekg_serie_zusatz' ), true ) ) {
		ekg_termine_vormerken( (int) $id );
	}
};
add_action( 'added_post_meta', $ekg_bei_feldaenderung, 10, 3 );
add_action( 'updated_post_meta', $ekg_bei_feldaenderung, 10, 3 );
add_action( 'deleted_post_meta', $ekg_bei_feldaenderung, 10, 3 );
add_action( 'shutdown', static fn() => ekg_termine_vormerken(), 5 );
add_action( 'deleted_post', static function ( int $id ): void {
	$GLOBALS['wpdb']->delete( ekg_termine_tabelle(), array( 'post_id' => $id ), array( '%d' ) );
} );

/** Einmal am Tag rücken offene Serien weiter in die Zukunft. */
add_action( 'init', static function (): void {
	if ( ! wp_next_scheduled( 'ekg_serien_verlaengern' ) ) {
		wp_schedule_event( time() + 600, 'daily', 'ekg_serien_verlaengern' );
	}
	if ( is_admin() && EKG_TERMINE_VERSION !== get_option( 'ekg_termine_tabelle' ) ) {
		ekg_termine_tabelle_anlegen();
		ekg_terminarten_umstellen();
		ekg_termine_alle_neu_berechnen();
	}
} );
add_action( 'ekg_serien_verlaengern', static fn() => ekg_termine_alle_neu_berechnen( true ) );

/**
 * Listet Einzeltermine, nach Beginn sortiert.
 *
 * @param array $f von, bis (JJJJ-MM-TT oder mit Uhrzeit), anzahl, art, typ, raum, bereich, seite, suche, id, ausser (Nummer oder Liste),
 *                 besonders (nur besondere Veranstaltungen), abgesagt („ohne“ lässt abgesagte weg, „nur“ liefert nur sie), einmal (jede Serie nur mit ihrem nächsten Termin)
 * @return array<int, array{id:int, beginn:string, ende:string}>
 */
function ekg_termine_liste( array $f = array() ): array {
	global $wpdb;
	ekg_termine_vormerken();
	$t     = ekg_termine_tabelle();
	$jetzt = apply_filters( 'ekg_jetzt', wp_date( 'Y-m-d H:i:s' ) );
	$wo    = array( "p.post_type = 'veranstaltung'", "p.post_status = 'publish'" );
	$werte = array();

	$wo[]    = 'd.ende >= %s';
	$werte[] = isset( $f['von'] ) ? $f['von'] : $jetzt;
	if ( ! empty( $f['bis'] ) ) {
		$wo[]    = 'd.beginn <= %s';
		$werte[] = 10 === strlen( $f['bis'] ) ? $f['bis'] . ' 23:59:59' : $f['bis'];
	}
	if ( empty( $f['mit_ausgeblendeten'] ) ) {
		$wo[] = "NOT EXISTS (SELECT 1 FROM $wpdb->postmeta a WHERE a.post_id = p.ID AND a.meta_key = 'ekg_ausgeblendet' AND a.meta_value = '1')";
	}
	foreach ( array( 'art' => 'terminart', 'typ' => 'gottesdiensttyp', 'raum' => 'raum' ) as $schluessel => $tax ) {
		if ( ! empty( $f[ $schluessel ] ) ) {
			$slugs = (array) $f[ $schluessel ];
			$wo[]  = "EXISTS (SELECT 1 FROM $wpdb->term_relationships r JOIN $wpdb->term_taxonomy x ON x.term_taxonomy_id = r.term_taxonomy_id JOIN $wpdb->terms w ON w.term_id = x.term_id WHERE r.object_id = p.ID AND x.taxonomy = '$tax' AND w.slug IN (" . implode( ',', array_fill( 0, count( $slugs ), '%s' ) ) . '))';
			array_push( $werte, ...array_values( $slugs ) );
		}
	}
	if ( ! empty( $f['bereich'] ) ) {
		$wo[] = str_replace( '%', '%%', ekg_bereich_sql( $f['bereich'], 'p' ) );   // die ganze Abfrage läuft noch einmal durch prepare()
	}
	if ( ! empty( $f['seite'] ) ) {
		$wo[]    = "EXISTS (SELECT 1 FROM $wpdb->postmeta s WHERE s.post_id = p.ID AND s.meta_key = 'ekg_seite' AND s.meta_value = %s)";
		$werte[] = (string) (int) $f['seite'];
	}
	if ( ! empty( $f['suche'] ) ) {
		$wo[]    = '(p.post_title LIKE %s OR p.post_excerpt LIKE %s)';
		$muster  = '%' . $wpdb->esc_like( $f['suche'] ) . '%';
		array_push( $werte, $muster, $muster );
	}
	if ( ! empty( $f['id'] ) ) {
		$wo[]    = 'p.ID = %d';
		$werte[] = (int) $f['id'];
	}
	if ( ! empty( $f['ausser'] ) ) {
		$ausser = array_map( 'intval', (array) $f['ausser'] );
		$wo[]   = 'p.ID NOT IN (' . implode( ',', array_fill( 0, count( $ausser ), '%d' ) ) . ')';
		array_push( $werte, ...array_values( $ausser ) );
	}
	if ( ! empty( $f['besonders'] ) ) {
		$wo[] = "EXISTS (SELECT 1 FROM $wpdb->postmeta b WHERE b.post_id = p.ID AND b.meta_key = 'ekg_besonders' AND b.meta_value = '1')";
	}
	if ( in_array( $f['abgesagt'] ?? '', array( 'ohne', 'nur' ), true ) ) {
		$wo[] = ( 'ohne' === $f['abgesagt'] ? 'NOT ' : '' ) . "EXISTS (SELECT 1 FROM $wpdb->postmeta c WHERE c.post_id = p.ID AND c.meta_key = 'ekg_abgesagt' AND c.meta_value = '1')";
	}
	$anzahl  = max( 1, min( 2000, (int) ( $f['anzahl'] ?? 10 ) ) );
	$werte[] = empty( $f['einmal'] ) ? $anzahl : 2000;
	$zeilen  = $wpdb->get_results( $wpdb->prepare( // phpcs:ignore WordPress.DB.PreparedSQL
		"SELECT d.post_id, d.beginn, d.ende, d.hat_ende FROM $t d JOIN $wpdb->posts p ON p.ID = d.post_id WHERE " . implode( ' AND ', $wo ) . ' ORDER BY d.beginn, p.post_title, d.id LIMIT %d',
		$werte
	) );
	if ( ! empty( $f['einmal'] ) ) {
		$erste = array();
		foreach ( $zeilen as $z ) {
			$erste[ $z->post_id ] ??= $z;
		}
		$zeilen = array_slice( array_values( $erste ), 0, $anzahl );
	}
	_prime_post_caches( array_unique( array_map( 'intval', wp_list_pluck( $zeilen, 'post_id' ) ) ) );
	return array_map( static fn( $z ) => array(
		'id'     => (int) $z->post_id,
		'beginn' => str_replace( ' ', 'T', substr( $z->beginn, 0, 16 ) ),
		'ende'   => $z->hat_ende ? str_replace( ' ', 'T', substr( $z->ende, 0, 16 ) ) : '',
	), $zeilen );
}

/** Der Einzeltermin, der auf der Terminseite gezeigt wird: aus ?datum=…, sonst der nächste, sonst der letzte. */
function ekg_termin_einzeln( int $id ): ?array {
	$datum = ekg_datum( $_GET['datum'] ?? '' );
	$basis = array( 'id' => $id, 'mit_ausgeblendeten' => true );
	if ( $datum ) {
		$t = array_values( array_filter( ekg_termine_liste( $basis + array( 'von' => $datum, 'bis' => $datum, 'anzahl' => 5 ) ), static fn( $x ) => str_starts_with( $x['beginn'], $datum ) ) );
		if ( $t ) {
			return $t[0];
		}
	}
	$naechster = ekg_termine_liste( $basis + array( 'anzahl' => 1 ) );
	if ( $naechster ) {
		return $naechster[0];
	}
	$beginn = (string) get_post_meta( $id, 'ekg_beginn', true );
	$alle   = ekg_termine_liste( $basis + array( 'von' => '1970-01-01', 'anzahl' => 2000 ) );
	return $alle ? end( $alle ) : ( $beginn ? array( 'id' => $id, 'beginn' => $beginn, 'ende' => (string) get_post_meta( $id, 'ekg_ende', true ) ) : null );
}
