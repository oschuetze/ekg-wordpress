<?php
defined( 'ABSPATH' ) || exit;

/**
 * Vorschlagstexte auf dem Server. Geplante Beiträge entstehen ohne offenen Editor,
 * deshalb gelten hier dieselben Regeln wie in assets/editor.js (vorlagen(), effektiv).
 * Leere Felder in „ekg_social“ bedeuten: Vorschlag verwenden, und zwar mit dem Stand beim Senden.
 */
final class EKG_Social_Vorschlag {

	/** HTML in Klartext, gekürzt am Wortende. */
	public static function klartext( string $html, int $max = 0 ): string {
		$t = trim( preg_replace( '/\s+/u', ' ', html_entity_decode( strip_tags( $html ), ENT_QUOTES | ENT_HTML5, 'UTF-8' ) ) );
		return $max && mb_strlen( $t ) > $max ? preg_replace( '/\s+\S*$/u', '', mb_substr( $t, 0, $max ) ) . ' …' : $t;
	}

	/** HTML in Klartext, Absätze und Zeilenumbrüche bleiben. */
	public static function absaetze( string $html ): string {
		$html = preg_replace( '/\s*\n\s*/', ' ', $html );
		$html = preg_replace( array( '#<br\s*/?>#i', '#</li>#i', '#</(p|h[1-6]|ul|ol|blockquote)>#i' ), array( "\n", "\n", "\n\n" ), $html );
		$t    = html_entity_decode( strip_tags( $html ), ENT_QUOTES | ENT_HTML5, 'UTF-8' );
		return trim( preg_replace( array( '/[^\S\n]+/u', '/ *\n */', '/\n{3,}/' ), array( ' ', "\n", "\n\n" ), $t ) );
	}

	/** Beginn, Ende und Ort eines Termins. Bei Serien zählt der nächste Einzeltermin. */
	public static function termin( WP_Post $post ): array {
		$m = static fn( string $k ): string => (string) get_post_meta( $post->ID, $k, true );
		$t = array( 'beginn' => $m( 'ekg_beginn' ), 'ende' => $m( 'ekg_ende' ), 'ort' => $m( 'ekg_ort' ) );
		if ( $t['beginn'] && ( $m( 'ekg_serie' ) || $m( 'ekg_serie_zusatz' ) ) && function_exists( 'ekg_termin_einzeln' ) ) {
			$naechster   = ekg_termin_einzeln( $post->ID );
			$t['beginn'] = $naechster['beginn'] ?? $t['beginn'];
			$t['ende']   = $naechster ? $naechster['ende'] : $t['ende'];
		}
		return $t;
	}

	private static function zeit( string $beginn, string $trenner ): string {
		$d = $beginn ? date_create_immutable( $beginn, wp_timezone() ) : false;
		return $d ? wp_date( 'l, j. F', $d->getTimestamp() ) . $trenner . wp_date( 'H:i', $d->getTimestamp() ) . ' Uhr' : '';
	}

	/** Adresse, zu der ein Beitrag führt. Social-Media-Beiträge haben keine eigene Seite, höchstens einen Link. */
	public static function link( WP_Post $post ): string {
		return EKG_Social_Beitrag::TYP === $post->post_type ? (string) get_post_meta( $post->ID, EKG_Social_Beitrag::LINK, true ) : (string) get_permalink( $post );
	}

	/** @return array{facebook: string, instagram: string, google: string} */
	public static function texte( WP_Post $post ): array {
		$hashtags = (string) EKG_Social_Settings::get( 'hashtags' );
		$hinweis  = (string) EKG_Social_Settings::get( 'ig_linkhinweis' );
		$link     = self::link( $post );
		$titel    = $post->post_title;
		if ( EKG_Social_Beitrag::TYP === $post->post_type ) {
			$text = self::absaetze( $post->post_content ) ?: $titel;
			return array(
				'facebook'  => trim( $text . ( $link ? "\n\nMehr dazu: " . $link : '' ) ),
				'instagram' => trim( $text . ( $link && $hinweis ? "\n\n" . $hinweis : '' ) . ( $hashtags ? "\n\n" . $hashtags : '' ) ),
				'google'    => $text,
			);
		}
		$termin = self::termin( $post );
		$zeile  = self::zeit( $termin['beginn'], ', ' );
		$zeile .= $zeile && $termin['ort'] ? ' · ' . $termin['ort'] : '';
		$auszug = self::klartext( $post->post_excerpt ?: $post->post_content, 280 );
		$kopf   = $titel . "\n\n" . ( $zeile ? $zeile . "\n\n" : '' ) . ( $auszug ? $auszug . "\n\n" : '' );
		return array(
			'facebook'  => trim( $kopf . 'Mehr dazu: ' . $link ),
			'instagram' => trim( $kopf . $hinweis . ( $hashtags ? "\n\n" . $hashtags : '' ) ),
			'google'    => trim( $titel . "\n\n" . $auszug ),
		);
	}

	/** Gespeicherte Angaben, leere Felder mit Vorschlägen gefüllt. */
	public static function effektiv( WP_Post $post ): array {
		$d = json_decode( (string) get_post_meta( $post->ID, EKG_Social_Share::META, true ), true );
		$d = is_array( $d ) ? $d : array();
		foreach ( self::texte( $post ) as $kanal => $text ) {
			$d[ $kanal ]          = (array) ( $d[ $kanal ] ?? array() ) + array( 'aktiv' => true );
			$d[ $kanal ]['text']  = ( $d[ $kanal ]['text'] ?? '' ) ?: $text;
		}
		$t   = self::termin( $post );
		$ig  = &$d['instagram'];
		$ig['bild_titel'] = ( $ig['bild_titel'] ?? '' ) ?: $post->post_title;
		$ig['bild_zeile'] = ( $ig['bild_zeile'] ?? '' ) ?: self::zeit( $t['beginn'], ' · ' );
		$ig['bild_ort']   = ( $ig['bild_ort'] ?? '' ) ?: $t['ort'];
		$g   = &$d['google'];
		$g['typ']         = ( $g['typ'] ?? '' ) ?: ( $t['beginn'] ? 'EVENT' : 'STANDARD' );
		$g['event_titel'] = ( $g['event_titel'] ?? '' ) ?: mb_substr( $post->post_title, 0, 58 );
		$g['beginn']      = ( $g['beginn'] ?? '' ) ?: $t['beginn'];
		$g['ende']        = ( $g['ende'] ?? '' ) ?: $t['ende'];
		return EKG_Social_Share::sanitize( $d );
	}
}
