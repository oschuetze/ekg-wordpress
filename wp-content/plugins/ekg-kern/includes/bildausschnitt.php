<?php
/**
 * Bildausschnitt auf der Website: Viele Flächen schneiden Bilder passend zu.
 * Bilder mit dem Haken „Nicht beschneiden“ erscheinen vollständig, alle anderen richten sich nach dem „Wichtigsten Bildbereich“.
 * Ausnahme: Hochkante Bilder mit Haken wären in den breiten Kacheln winzig. Dort schneidet das Theme sie zu, überall sonst bleiben sie ganz.
 * Das Theme gestaltet die Klassen „nicht-beschneiden“ und „hochkant“.
 */
defined( 'ABSPATH' ) || exit;

add_action( 'init', static function (): void {
	register_post_meta( 'attachment', 'ekg_nicht_beschneiden', array(
		'type' => 'boolean', 'single' => true, 'default' => false, 'show_in_rest' => true,
		'auth_callback' => static fn( $e, $k, $id ) => current_user_can( 'edit_post', $id ),
	) );
} );

/** Haken in der Mediathek und im Auswahlfenster, zwischen Copyright (Rang 10) und Bildbereich (Rang 20). */
add_filter( 'attachment_fields_to_edit', static function ( array $felder, WP_Post $bild ): array {
	if ( wp_attachment_is_image( $bild ) ) {
		$felder['ekg_nicht_beschneiden'] = array(
			'label' => 'Nicht beschneiden',
			'input' => 'html',
			// Das versteckte Feld meldet auch einen entfernten Haken.
			'html'  => sprintf( '<input type="hidden" name="attachments[%1$d][ekg_nicht_beschneiden]" value="0"><input type="checkbox" id="attachments-%1$d-ekg_nicht_beschneiden" name="attachments[%1$d][ekg_nicht_beschneiden]" value="1" %2$s>', $bild->ID, checked( (bool) get_post_meta( $bild->ID, 'ekg_nicht_beschneiden', true ), true, false ) ),
			'helps' => 'Für Bilder mit Schrift, Logos und Plakate: Die Website zeigt das ganze Bild. Nur in den Kacheln wird ein hochkantes Bild zugeschnitten, damit es dort nicht winzig ist.',
		);
	}
	return $felder;
}, 15, 2 );

add_filter( 'attachment_fields_to_save', static function ( array $post, array $eingabe ): array {
	if ( isset( $eingabe['ekg_nicht_beschneiden'] ) && wp_attachment_is_image( (int) $post['ID'] ) ) {
		if ( $eingabe['ekg_nicht_beschneiden'] ) {
			update_post_meta( $post['ID'], 'ekg_nicht_beschneiden', true );
		} else {
			delete_post_meta( $post['ID'], 'ekg_nicht_beschneiden' );
		}
	}
	return $post;
}, 10, 2 );

add_filter( 'wp_get_attachment_image_attributes', static function ( array $attribute, WP_Post $bild ): array {
	if ( is_admin() ) {
		return $attribute;
	}
	if ( get_post_meta( $bild->ID, 'ekg_nicht_beschneiden', true ) ) {
		$mass     = wp_get_attachment_metadata( $bild->ID );
		$hochkant = (int) ( $mass['height'] ?? 0 ) > 1.1 * (int) ( $mass['width'] ?? 0 );
		$attribute['class'] = trim( ( $attribute['class'] ?? '' ) . ' nicht-beschneiden' . ( $hochkant ? ' hochkant' : '' ) );
		if ( ! $hochkant ) {
			return $attribute;
		}
	}
	// Den Punkt setzt „EKG Social“ in der Mediathek. Ohne eigenen Punkt bleibt die Mitte, bei Plakaten der obere Rand mit Motiv oder Überschrift.
	$fokus = metadata_exists( 'post', $bild->ID, 'ekg_fokus' ) ? get_post_meta( $bild->ID, 'ekg_fokus', true ) : ( empty( $hochkant ) ? null : array( 'x' => 0.5, 'y' => 0 ) );
	if ( isset( $fokus['x'], $fokus['y'] ) ) {
		$prozent            = static fn( $wert ): string => round( max( 0, min( 1, (float) $wert ) ) * 100 ) . '%';
		$attribute['style'] = 'object-position:' . $prozent( $fokus['x'] ) . ' ' . $prozent( $fokus['y'] ) . ';' . ( $attribute['style'] ?? '' );
	}
	return $attribute;
}, 10, 2 );
