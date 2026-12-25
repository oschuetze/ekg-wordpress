<?php
/** Block „Die Losungen“. Name, Reihenfolge, Copyright und Links sind durch die Nutzungsbedingungen vorgegeben. */
defined( 'ABSPATH' ) || exit;

/** Einleitungen wie „/Jesus spricht:/“ stehen in der Datei zwischen Schrägstrichen und werden kursiv gesetzt. Der Text selbst bleibt unverändert. */
function ekg_losung_text( string $text ): string {
	return preg_replace( '~(?<![\w<])/([^/]+)/~u', '<em>$1</em>', esc_html( $text ) );
}

function ekg_losung_html( string $datum ): string {
	$l = ekg_losung( $datum );
	if ( ! $l ) {
		return '';
	}
	$vers = static fn( string $name, string $text, string $stelle ): string => '<blockquote><h3>' . $name . '</h3><p>' . ekg_losung_text( $text ) . '</p><cite>' . esc_html( $stelle ) . '</cite></blockquote>';
	return '<h2>Die Losungen</h2><p class="tag"><time datetime="' . esc_attr( $datum ) . '">' . esc_html( ekg_datum_text( $datum, 'l, j. F Y' ) ) . '</time>' . ( $l['tag'] ? ' · ' . esc_html( $l['tag'] ) : '' ) . '</p>'
		. '<div class="verse">' . $vers( 'Losung', $l['losung'], $l['losung_stelle'] ) . $vers( 'Lehrtext', $l['lehrtext'], $l['lehrtext_stelle'] ) . '</div>'
		. '<p class="rechte">© <a href="https://www.herrnhuter.de" rel="noopener">Evangelische Brüder-Unität – Herrnhuter Brüdergemeine</a>. Weitere Informationen: <a href="https://www.losungen.de" rel="noopener">www.losungen.de</a>. Bibeltexte: Lutherbibel, © Deutsche Bibelgesellschaft, Stuttgart.</p>';
}

add_action( 'init', static function (): void {
	wp_register_style( 'ekg-losungen', plugins_url( 'assets/losungen.css', __DIR__ ), array(), EKG_LOSUNGEN_VERSION );
	ekg_block( 'tageslosung', 'Die Losungen (Tageslosung)', 'Losung und Lehrtext des heutigen Tages. Fehlt der Jahrgang, bleibt der Block unsichtbar.', 'book-alt', array(),
		static function (): string {
			$html = ekg_losung_html( ekg_heute() );
			if ( ! $html ) {
				return ekg_leerhinweis( 'Die Losungen für heute fehlen. Bitte unter Gemeinde > Losungen nachsehen.' );
			}
			wp_enqueue_style( 'ekg-losungen' );
			return '<section ' . get_block_wrapper_attributes( array( 'class' => 'tageslosung', 'aria-label' => 'Die Losungen' ) ) . '>' . $html . '</section>';
		}
	);
} );
