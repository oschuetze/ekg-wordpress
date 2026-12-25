<?php
/**
 * Merken und Entfernen. Auch uninstall.php lädt diese Datei, deshalb braucht sie nichts aus den anderen Plugins.
 *
 * Ein Inhalt gilt nur dann als Testinhalt, wenn seine Nummer in der Option steht UND er die Markierung mit dem Schlüssel dieses Laufs trägt.
 * Die Nummer allein reicht nicht, weil Datenbanken Nummern gelöschter Einträge neu vergeben können.
 */
defined( 'ABSPATH' ) || exit;

const EKG_TEST_OPTION = 'ekg_testinhalte';
const EKG_TEST_MARKE  = '_ekg_testinhalt';

/** @return int[] */
function ekg_test_ids(): array {
	$o = (array) get_option( EKG_TEST_OPTION, array() );
	return array_values( array_filter( array_map( 'intval', (array) ( $o['ids'] ?? array() ) ), static fn( int $id ): bool => get_post( $id ) && ! empty( $o['schluessel'] ) && get_post_meta( $id, EKG_TEST_MARKE, true ) === $o['schluessel'] ) );
}

/** Fingerabdruck dessen, was jemand im Editor ändern würde. */
function ekg_test_abdruck( int $id ): string {
	$p    = get_post( $id );
	$meta = array_filter( get_post_meta( $id ), static fn( string $k ): bool => str_starts_with( $k, 'ekg_' ) || in_array( $k, array( '_thumbnail_id', '_ekg_anmeldung' ), true ), ARRAY_FILTER_USE_KEY );
	$meta = array_filter( array_map( static fn( array $w ): array => array_values( array_filter( $w, static fn( $x ): bool => '' !== $x && '0' !== $x ) ), $meta ) );
	ksort( $meta );
	return md5( wp_json_encode( array( $p->post_title, $p->post_content, $p->post_excerpt, $meta ) ) );
}

function ekg_test_geaendert( int $id ): bool {
	$soll = get_post_meta( $id, EKG_TEST_MARKE . '_abdruck', true );
	return $soll && ekg_test_abdruck( $id ) !== $soll;
}

/** Steht das Bild noch in einem Inhalt, der bleibt? */
function ekg_test_bild_gebraucht( int $bild ): bool {
	global $wpdb;
	$datei = pathinfo( (string) get_post_meta( $bild, '_wp_attached_file', true ), PATHINFO_FILENAME );
	return (bool) $wpdb->get_var( $wpdb->prepare( "SELECT post_id FROM $wpdb->postmeta WHERE meta_key = '_thumbnail_id' AND meta_value = %s LIMIT 1", (string) $bild ) )
		|| ( $datei && $wpdb->get_var( $wpdb->prepare( "SELECT ID FROM $wpdb->posts WHERE post_type <> 'attachment' AND post_content LIKE %s LIMIT 1", '%' . $wpdb->esc_like( $datei ) . '%' ) ) );
}

/** Testgruppen löschen. Umbenannte und solche, in denen noch jemand steht, bleiben. */
function ekg_test_gruppen_entfernen(): void {
	$schluessel = (string) ( ( (array) get_option( EKG_TEST_OPTION, array() ) )['schluessel'] ?? '' );
	if ( ! $schluessel || ! taxonomy_exists( 'funktion' ) ) {
		return;
	}
	$gruppen = get_terms( array( 'taxonomy' => 'funktion', 'hide_empty' => false, 'meta_key' => EKG_TEST_MARKE, 'meta_value' => $schluessel ) );
	foreach ( is_array( $gruppen ) ? $gruppen : array() as $t ) {
		if ( str_starts_with( $t->name, 'Test: ' ) && ! get_objects_in_term( $t->term_id, 'funktion' ) ) {
			wp_delete_term( $t->term_id, 'funktion' );
		}
	}
}

/** Probeanmeldungen zu einem Testtermin löschen. Sie liegen in einer eigenen Tabelle von EKG Anmeldungen. */
function ekg_test_anmeldungen_entfernen( int $termin ): void {
	global $wpdb;
	$t = $wpdb->prefix . 'ekg_anmeldungen';
	if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $t ) ) ) === $t ) {
		$wpdb->delete( $t, array( 'termin' => $termin ) );
	}
}

/** Testliste samt Adressen löschen. Umbenannte Listen und solche mit übrigen Ausgaben bleiben. */
function ekg_test_liste_entfernen(): void {
	global $wpdb;
	$slug   = (string) ( ( (array) get_option( EKG_TEST_OPTION, array() ) )['liste'] ?? '' );
	$listen = (array) get_option( 'ekg_newsletter_listen', array() );
	if ( '' === $slug || ! str_starts_with( (string) ( $listen[ $slug ]['name'] ?? '' ), 'Test: ' )
		|| $wpdb->get_var( $wpdb->prepare( "SELECT post_id FROM $wpdb->postmeta WHERE meta_key = '_ekg_nl_liste' AND meta_value = %s LIMIT 1", $slug ) ) ) {
		return;
	}
	unset( $listen[ $slug ] );
	update_option( 'ekg_newsletter_listen', $listen );
	$t = $wpdb->prefix . 'ekg_newsletter_abos';
	if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $t ) ) ) === $t ) {
		$wpdb->delete( $t, array( 'liste' => $slug ) );
	}
}

/** @return array{entfernt:int, geblieben:int} */
function ekg_test_entfernen( bool $auch_geaenderte = false ): array {
	$n      = 0;
	$bilder = array();
	foreach ( ekg_test_ids() as $id ) {
		if ( 'attachment' === get_post_type( $id ) ) {
			$bilder[] = $id;   // Bilder zuletzt, dann steht fest, welche Inhalte bleiben
		} elseif ( $auch_geaenderte || ! ekg_test_geaendert( $id ) ) {
			$termin = 'veranstaltung' === get_post_type( $id );
			if ( wp_delete_post( $id, true ) ) {
				++$n;
				if ( $termin ) {
					ekg_test_anmeldungen_entfernen( $id );
				}
			}
		}
	}
	foreach ( $bilder as $id ) {
		if ( ( $auch_geaenderte || ! ekg_test_geaendert( $id ) ) && ! ekg_test_bild_gebraucht( $id ) ) {
			$n += wp_delete_attachment( $id, true ) ? 1 : 0;
		}
	}
	ekg_test_gruppen_entfernen();
	ekg_test_liste_entfernen();
	$rest = ekg_test_ids();
	if ( $rest ) {
		update_option( EKG_TEST_OPTION, array( 'ids' => $rest ) + (array) get_option( EKG_TEST_OPTION ), false );
	} else {
		delete_option( EKG_TEST_OPTION );
	}
	return array( 'entfernt' => $n, 'geblieben' => count( $rest ) );
}
