<?php
defined( 'ABSPATH' ) || exit;

/**
 * Lädt die Seitenleiste „Teilen“ in den Block-Editor.
 */
final class EKG_Social_Editor {

	public static function init(): void {
		add_action( 'enqueue_block_editor_assets', array( __CLASS__, 'enqueue' ) );
	}

	public static function enqueue(): void {
		$screen = get_current_screen();
		if ( ! $screen || ! in_array( $screen->post_type, ekg_social_post_types(), true ) || ekg_social_arbeitskopie( (int) get_the_ID() ) ) {
			return;
		}
		wp_enqueue_script(
			'ekg-social-editor',
			EKG_SOCIAL_URL . 'assets/editor.js',
			array( 'wp-plugins', 'wp-editor', 'wp-edit-post', 'wp-element', 'wp-components', 'wp-data', 'wp-core-data', 'wp-api-fetch', 'wp-block-editor', 'wp-media-utils', 'wp-dom-ready', 'wp-hooks', 'wp-i18n' ),
			EKG_SOCIAL_VERSION,
			true
		);
		wp_enqueue_style( 'ekg-social-editor', EKG_SOCIAL_URL . 'assets/editor.css', array( 'wp-components' ), EKG_SOCIAL_VERSION );

		$formats = array();
		foreach ( EKG_Social_Images::formats() as $key => $f ) {
			$formats[ $key ] = array( 'breite' => $f[0], 'hoehe' => $f[1], 'label' => $f[2] );
		}
		wp_add_inline_script(
			'ekg-social-editor',
			'window.ekgSocial = ' . wp_json_encode(
				array(
					'status'        => EKG_Social_Settings::status(),
					'hashtags'      => EKG_Social_Settings::get( 'hashtags' ),
					'linkhinweis'   => EKG_Social_Settings::get( 'ig_linkhinweis' ),
					'formate'       => $formats,
					'einstellungen' => current_user_can( 'manage_options' ) ? EKG_Social_Settings::page_url() : '',
					'darfTeilen'    => current_user_can( 'publish_posts' ),
					'ki'            => EKG_Social_KI::bereit(),
					'kiEinrichten'  => ! EKG_Social_KI::bereit() && function_exists( 'ekg_ki_json' ) && current_user_can( 'manage_options' ) ? admin_url( 'admin.php?page=ekg-ki' ) : '',
					'canva'         => EKG_Social_Canva::configured(),
					'standardHintergrund' => (int) EKG_Social_Settings::get( 'ig_hintergrund' ),
					'beitrag'       => EKG_Social_Beitrag::TYP === $screen->post_type,
					'termin'        => ( $p = get_post() ) ? EKG_Social_Vorschlag::termin( $p ) : null,   // bei Serien der nächste Einzeltermin
					'uebersicht'    => ekg_social_darf( get_current_user_id() ) ? EKG_Social_Uebersicht::url() : '',
					'textImBild'    => EKG_Social_Instagram_Bild::verfuegbar(),
				)
			) . ';',
			'before'
		);
	}
}
