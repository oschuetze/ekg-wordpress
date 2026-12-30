<?php
/** Einstellungen und Zuständige. Lesen dürfen Anliegen nur die Personen, die dort eingetragen sind, auch Administratoren nicht von allein. */
defined( 'ABSPATH' ) || exit;

function ekg_ge_vorgabe(): array {
	return array(
		'an'         => false,
		'personen'   => array(),   // lesen und veröffentlichen, was die Gemeinde mitbeten darf
		'pfarrer'    => array(),   // lesen, was nur für die Seelsorge bestimmt ist
		'wer'        => 'der Pfarrer',
		'startseite' => true,
		'tage'       => 2,         // Werktage, in denen ein Anliegen gelesen wird
		'wochen'     => 4,         // danach wird es gelöscht
		'pro_stunde' => 40,        // Mails, viele Anbieter begrenzen sie
		'gebet'      => 'Gott, du kennst den Menschen hinter diesen Zeilen. Sei ihm nahe in dem, was schwer ist. Gib ihm Kraft für heute und Menschen, die ihn tragen. Amen.',
	);
}

/** Wer Vertrauliches liest, wie es mitten im Satz steht. */
const EKG_GE_WER = array( 'der Pfarrer', 'die Pfarrerin', 'das Pfarrteam', 'das Gemeindebüro' );

/** Die Auswahl, dazu eine früher gespeicherte Bezeichnung, die es nicht mehr gibt. So ändert ein Update keine Eingabe. */
function ekg_ge_wer_auswahl(): array {
	return array_values( array_unique( array_merge( EKG_GE_WER, array( (string) ekg_ge_o( 'wer' ) ) ) ) );
}

function ekg_ge_o( string $feld ) {
	return ( (array) get_option( 'ekg_gebet', array() ) + ekg_ge_vorgabe() )[ $feld ];
}

/** Welche Rollen als Zuständige zur Wahl stehen, legt die Seite „Rollen & Rechte“ fest. Lesen darf trotzdem nur, wer eingetragen ist. */
add_filter( 'ekg_abschnitte', static fn( array $a ): array => $a + array(
	'gebet'             => array( 'name' => 'Gebetsanliegen: Zuständige', 'text' => 'Wer diese Rolle hat, lässt sich in den Einstellungen der Gebetsanliegen bei „Wer liest und veröffentlicht?“ eintragen. Lesen kann nur, wer dort angekreuzt ist, auch bei Administratoren.', 'vorgabe' => array( 'ekg_freigabe' ), 'seite' => 'ekg-gebet-einstellungen', 'menue' => 'ekg-gebet' ),
	'gebet_vertraulich' => array( 'name' => 'Gebetsanliegen: Vertrauliches', 'text' => 'Dasselbe für „Wer liest Vertrauliches?“.', 'vorgabe' => array( 'ekg_freigabe' ), 'seite' => 'ekg-gebet-einstellungen', 'menue' => 'ekg-gebet' ),
) );

/** Darf diese Person nach ihrer Rolle eingetragen sein? */
function ekg_ge_waehlbar( int $person, string $art ): bool {
	return user_can( $person, 'edit_posts' ) && user_can( $person, ekg_abschnitt_recht( 'pfarrer' === $art ? 'gebet_vertraulich' : 'gebet' ) );
}

/** Prüft die Eingaben aus der Verwaltung. */
function ekg_ge_einstellungen_lesen( array $p ): array {
	$ids  = static function ( string $feld ) use ( $p ): array {   // Wer schon eingetragen ist, bleibt es, auch wenn die Rolle gerade nicht vorgesehen ist.
		$bisher = array_map( 'intval', (array) ekg_ge_o( $feld ) );
		return array_values( array_filter( array_unique( array_map( 'intval', (array) ( $p[ $feld ] ?? array() ) ) ), static fn( int $id ): bool => $id > 0 && ( ekg_ge_waehlbar( $id, $feld ) || ( in_array( $id, $bisher, true ) && user_can( $id, 'edit_posts' ) ) ) ) );
	};
	$zahl = static fn( string $k, int $von, int $bis ): int => min( $bis, max( $von, (int) ( $p[ $k ] ?? ekg_ge_vorgabe()[ $k ] ) ) );
	return array(
		'an'         => ! empty( $p['an'] ) && (bool) array_filter( $ids( 'personen' ), static fn( int $id ): bool => ekg_ge_waehlbar( $id, 'personen' ) ),
		'personen'   => $ids( 'personen' ),
		'pfarrer'    => $ids( 'pfarrer' ),
		'wer'        => in_array( $p['wer'] ?? '', ekg_ge_wer_auswahl(), true ) ? $p['wer'] : EKG_GE_WER[0],
		'startseite' => ! empty( $p['startseite'] ),
		'tage'       => $zahl( 'tage', 1, 10 ),
		'wochen'     => $zahl( 'wochen', 1, 12 ),
		'pro_stunde' => $zahl( 'pro_stunde', 1, 5000 ),
		'gebet'      => sanitize_textarea_field( is_string( $p['gebet'] ?? null ) ? $p['gebet'] : '' ),
	);
}

/** Zuständige mit vorhandenem Konto. @return WP_User[] */
function ekg_ge_zustaendige( string $art ): array {
	$ids = array_map( 'intval', (array) ekg_ge_o( 'pfarrer' === $art ? 'pfarrer' : 'personen' ) );
	return $ids ? array_filter( get_users( array( 'include' => $ids ) ), static fn( WP_User $u ): bool => ekg_ge_waehlbar( $u->ID, $art ) ) : array();
}

/** Angenommen wird nur etwas, wenn es auch jemand liest. */
function ekg_ge_offen(): bool {
	return ekg_ge_o( 'an' ) && ekg_ge_zustaendige( 'gemeinde' );
}

function ekg_ge_darf( string $art, int $person = 0 ): bool {
	$person = $person ?: get_current_user_id();
	return $person && in_array( $person, array_map( 'intval', (array) ekg_ge_o( 'pfarrer' === $art ? 'pfarrer' : 'personen' ) ), true ) && ekg_ge_waehlbar( $person, $art );
}

/** „ekg_gebet“ öffnet das Menü: für Zuständige und für die Administration, die nur die Einstellungen sieht. */
add_filter( 'user_has_cap', static function ( array $hat, array $verlangt, array $args, WP_User $person ): array {
	if ( in_array( 'ekg_gebet', $verlangt, true ) ) {
		$hat['ekg_gebet'] = ! empty( $hat['manage_options'] ) || ekg_ge_darf( 'gemeinde', $person->ID ) || ekg_ge_darf( 'pfarrer', $person->ID );
	}
	return $hat;
}, 10, 4 );

/* ---------- Formulierungen ---------- */

function ekg_ge_zahlwort( int $n ): string {
	return array( 2 => 'zwei', 'drei', 'vier', 'fünf', 'sechs', 'sieben', 'acht', 'neun', 'zehn', 'elf', 'zwölf' )[ $n ] ?? (string) $n;
}

function ekg_ge_wochen_text(): string {
	$n = (int) ekg_ge_o( 'wochen' );
	return 1 === $n ? 'einer Woche' : ekg_ge_zahlwort( $n ) . ' Wochen';
}

function ekg_ge_tage_text(): string {
	$n = (int) ekg_ge_o( 'tage' );
	return 1 === $n ? 'innerhalb eines Werktags' : 'innerhalb von ' . ekg_ge_zahlwort( $n ) . ' Werktagen';
}

/** „der Pfarrer“, am Satzanfang „Der Pfarrer“. */
function ekg_ge_wer( bool $anfang = false ): string {
	$wer = (string) ekg_ge_o( 'wer' );
	return $anfang ? mb_strtoupper( mb_substr( $wer, 0, 1 ) ) . mb_substr( $wer, 1 ) : $wer;
}

function ekg_ge_menge( int $n ): string {
	return 0 === $n ? 'Noch ganz neu. Beten Sie als Erste oder Erster mit.' : ( 1 === $n ? '1 Mensch hat mitgebetet' : $n . ' Menschen haben mitgebetet' );
}

function ekg_ge_vor( int $zeit ): string {
	$tage = (int) round( ( strtotime( wp_date( 'Y-m-d' ) . ' UTC' ) - strtotime( wp_date( 'Y-m-d', $zeit ) . ' UTC' ) ) / DAY_IN_SECONDS );
	return $tage < 1 ? 'Heute' : ( 1 === $tage ? 'Gestern' : "Vor $tage Tagen" );
}

/** „bis zu vier Wochen“ */
function ekg_ge_wochen_text_akk(): string {
	$n = (int) ekg_ge_o( 'wochen' );
	return 'bis zu ' . ( 1 === $n ? 'eine Woche' : ekg_ge_zahlwort( $n ) . ' Wochen' );
}
