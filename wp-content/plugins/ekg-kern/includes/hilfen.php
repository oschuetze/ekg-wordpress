<?php
defined( 'ABSPATH' ) || exit;

/** Heutiges Datum in deutscher Zeit (JJJJ-MM-TT). Der Filter hilft beim Testen. */
function ekg_heute(): string {
	return (string) apply_filters( 'ekg_heute', wp_date( 'Y-m-d' ) );
}

/** @return string[] Mailadressen aller Konten mit der Rolle Administrator */
function ekg_admin_mails(): array {
	return array_values( array_unique( array_filter( get_users( array( 'role' => 'administrator', 'fields' => 'user_email' ) ), 'is_email' ) ) );
}

/** Prüft ein Datum im Format JJJJ-MM-TT, leerer Text bei ungültigem Wert. */
function ekg_datum( $wert ): string {
	$wert = is_string( $wert ) ? trim( $wert ) : '';
	$d    = date_create_immutable_from_format( '!Y-m-d', $wert );
	return $d && $d->format( 'Y-m-d' ) === $wert ? $wert : '';
}

/** Gibt ein gespeichertes Ortszeit-Datum auf Deutsch aus, ohne es in eine andere Zeitzone zu verschieben. */
function ekg_datum_text( string $wert, string $format = 'j. F Y' ): string {
	$d = date_create_immutable( $wert, wp_timezone() );
	return $d ? wp_date( $format, $d->getTimestamp() ) : '';
}

function ekg_uhr( string $zeit ): string {
	return preg_match( '/^(\d{1,2}):(\d{2})$/', $zeit, $t ) ? (int) $t[1] . '.' . $t[2] : $zeit;
}

/** Link mit Mailadresse. Die Adresse wird im Quelltext verschleiert, damit Spam-Sammler sie nicht finden. */
function ekg_mail_link( string $mail, string $text = '' ): string {
	if ( ! is_email( $mail ) ) {
		return '';
	}
	$text = '' === $text ? antispambot( $mail ) : esc_html( $text );
	return '<a href="' . antispambot( 'mailto:' . $mail ) . '">' . $text . '</a>';
}

function ekg_telefon_link( string $telefon ): string {
	$ziffern = preg_replace( '/[^\d+]/', '', $telefon );
	return '' === $ziffern ? '' : '<a href="tel:' . esc_attr( $ziffern ) . '">' . esc_html( $telefon ) . '</a>';
}

/**
 * Registriert einen Block, der auf dem Server ausgegeben wird. WordPress baut die Einstellungen
 * in der Seitenleiste selbst aus den Attributen (Unterstützung „autoRegister“, ab Version 7.0).
 *
 * $ort sagt, wo der Editor den Block voreingestellt anbietet: „seite“ nur auf Seiten, „ueberall“ auch bei Nachrichten,
 * Terminen und Personen, „vorlage“ nur im Website-Editor. Siehe blockauswahl.php.
 */
function ekg_block( string $name, string $titel, string $beschreibung, string $icon, array $attribute, callable $ausgabe, string $ort = 'seite' ): void {
	ekg_block_ort( $ort, 'ekg/' . $name );
	register_block_type(
		'ekg/' . $name,
		array(
			'api_version'     => 3,
			'title'           => $titel,
			'description'     => $beschreibung,
			'icon'            => $icon,
			'category'        => 'ekg',
			'attributes'      => $attribute,
			'supports'        => array( 'autoRegister' => true, 'html' => false ),
			'uses_context'    => array( 'postId', 'postType' ),
			'render_callback' => $ausgabe,
		)
	);
}

add_filter( 'block_categories_all', static function ( array $kategorien ): array {
	array_unshift( $kategorien, array( 'slug' => 'ekg', 'title' => 'Kirchengemeinde' ) );
	return $kategorien;
} );

/** Läuft der Block gerade als Vorschau im Editor? Dann dürfen leere Blöcke einen Hinweis zeigen. */
function ekg_ist_vorschau(): bool {
	return defined( 'REST_REQUEST' ) && REST_REQUEST && current_user_can( 'edit_posts' );
}

function ekg_leerhinweis( string $text ): string {
	return ekg_ist_vorschau() ? '<p class="platzhalter">' . esc_html( $text ) . '</p>' : '';
}

/** Der Inhalt, zu dem ein Block gehört: aus dem Block-Kontext, sonst die aufgerufene Seite. */
function ekg_block_inhalt( $block ): int {
	if ( $block instanceof WP_Block && ! empty( $block->context['postId'] ) ) {
		return (int) $block->context['postId'];
	}
	return is_singular() ? (int) get_queried_object_id() : (int) get_the_ID();
}
