<?php
/** Kasten „Anmeldungen“ auf dem Dashboard: nur Zahlen, keine Namen, und nur für Termine, deren Anmeldungen die Person sehen darf. Braucht EKG Kern ab 0.26.0. */
defined( 'ABSPATH' ) || exit;

add_filter( 'ekg_dashboard', static fn( array $k ): array => $k + array(
	'anmeldungen' => array( 'titel' => 'Anmeldungen', 'darf' => current_user_can( 'edit_posts' ), 'inhalt' => 'ekg_kasten_anmeldungen', 'spalte' => 'side' ),
) );

/** Laufende und bald öffnende Anmeldungen, die mit dem nächsten Anmeldeschluss zuerst. @return array<array{id:int, lage:string, schluss:string, stand:array, konfig:array}> */
function ekg_anm_laufende(): array {
	$liste = array();
	foreach ( ekg_anm_meine_termine() as $id ) {
		if ( ! ekg_anm_darf( $id ) || 'publish' !== get_post_status( $id ) ) {
			continue;
		}
		$k     = ekg_anm_konfig( $id );
		$stand = ekg_anm_stand( $id );
		$lage  = ekg_anm_lage( $id, $k, $stand );
		if ( in_array( $lage, array( 'offen', 'warteliste', 'voll', 'noch_nicht' ), true ) ) {
			$liste[] = array( 'id' => $id, 'lage' => $lage, 'schluss' => ekg_anm_schluss( $id, $k ), 'stand' => $stand, 'konfig' => $k );
		}
	}
	usort( $liste, static fn( array $a, array $b ): int => ( $a['schluss'] ?: '9999' ) <=> ( $b['schluss'] ?: '9999' ) );
	return $liste;
}

function ekg_kasten_anmeldungen(): void {
	$alle  = ekg_anm_laufende();
	$liste = array();
	foreach ( array_slice( $alle, 0, 8 ) as [ 'id' => $id, 'schluss' => $schluss, 'stand' => $s, 'konfig' => $k ] ) {
		$wann    = $schluss ? ekg_datum_text( $schluss ) . ', ' . ekg_uhr( substr( $schluss, 11, 5 ) ) . "\u{a0}Uhr" : '';
		$liste[] = array(
			'titel'  => ekg_anm_titel( $id ),
			'link'   => ekg_anm_admin_url( $id ),
			'zeilen' => array(
				( $k['plaetze'] ? $s['angemeldet'] . ' von ' . $k['plaetze'] . ' Plätzen belegt' : $s['angemeldet'] . ' angemeldet, Plätze unbegrenzt' ) . ( $s['warteliste'] ? ', ' . $s['warteliste'] . ' auf der Warteliste' : '' ),
				'Stand: ' . ekg_anm_lage_kurz( $id, $k, $s ),
				$wann ? 'Anmeldeschluss: ' . $wann : 'Ohne Anmeldeschluss',
			),
		);
	}
	$n = count( $alle );
	ekg_kasten_liste( $liste, 'Zurzeit läuft keine Anmeldung, für die Sie eingetragen sind.', array( ( $n > 8 ? 'Alle ' . $n . ' laufenden Anmeldungen' : 'Alle Anmeldungen' ) => admin_url( 'admin.php?page=ekg-anmeldungen' ) ) );
}
