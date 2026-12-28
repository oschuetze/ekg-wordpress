<?php
/**
 * Redaktion: Rollen „Redaktion“ und „Freigabe“, beschränkt auf Bereiche, Mails bei Einreichung,
 * Kopierknöpfe und „Nachricht aus Termin erzeugen“.
 */
defined( 'ABSPATH' ) || exit;

function ekg_rollen_anlegen(): void {
	$redaktion = array(
		'read'               => true,
		'upload_files'       => true,
		'edit_posts'         => true,
		'edit_others_posts'  => true,
		'delete_posts'       => true,
		'edit_pages'         => true,
		'edit_others_pages'  => true,
	);
	$freigabe  = $redaktion + array_fill_keys( array(
		'publish_posts', 'edit_published_posts', 'delete_published_posts', 'delete_others_posts', 'edit_private_posts', 'read_private_posts',
		'publish_pages', 'edit_published_pages', 'delete_pages', 'delete_published_pages', 'delete_others_pages', 'edit_private_pages', 'read_private_pages',
	), true );
	remove_role( 'ekg_redaktion' );
	remove_role( 'ekg_freigabe' );
	add_role( 'ekg_redaktion', 'Redaktion', $redaktion );
	add_role( 'ekg_freigabe', 'Freigabe', $freigabe );
}

/** Nur die beiden eigenen Rollen sind auf Bereiche beschränkt. */
function ekg_ist_beschraenkt( int $person ): bool {
	$u = get_userdata( $person );
	return $u && ! user_can( $u, 'manage_options' ) && (bool) array_intersect( array( 'ekg_redaktion', 'ekg_freigabe' ), $u->roles );
}

/** Bereiche einer Person. Ohne Angabe gilt die Kirchengemeinde. */
function ekg_bereiche_der_person( int $person ): array {
	if ( ! ekg_ist_beschraenkt( $person ) ) {
		$alle = get_terms( array( 'taxonomy' => 'bereich', 'hide_empty' => false, 'fields' => 'slugs' ) );
		return is_array( $alle ) ? $alle : array();
	}
	$b = array_filter( (array) get_user_meta( $person, 'ekg_bereiche', true ) );
	return $b ? array_values( $b ) : array( EKG_HAUPTBEREICH );
}

function ekg_darf_bereich( int $person, array $slugs ): bool {
	return ! ekg_ist_beschraenkt( $person ) || ! $slugs || array_intersect( $slugs, ekg_bereiche_der_person( $person ) );
}

function ekg_bereiche_des_inhalts( int $post_id ): array {
	$s = wp_get_post_terms( $post_id, 'bereich', array( 'fields' => 'slugs' ) );
	return is_array( $s ) ? $s : array();
}

/** Fremde Bereiche: weder bearbeiten noch löschen noch veröffentlichen. */
add_filter( 'map_meta_cap', static function ( array $rechte, string $recht, int $person, array $args ): array {
	if ( ! in_array( $recht, array( 'edit_post', 'delete_post', 'publish_post', 'edit_page', 'delete_page' ), true ) || empty( $args[0] ) ) {
		return $rechte;
	}
	$post = get_post( $args[0] );
	if ( ! $post || ! in_array( $post->post_type, ekg_bereich_typen(), true ) || ! ekg_ist_beschraenkt( $person ) ) {
		return $rechte;
	}
	return ekg_darf_bereich( $person, ekg_bereiche_des_inhalts( ekg_aenderung_original( $post->ID ) ?: $post->ID ) ) ? $rechte : array( 'do_not_allow' );
}, 10, 4 );

/** Beim Speichern im Editor zählt der gerade gewählte Bereich, nicht nur der bisherige. */
function ekg_bereich_beim_speichern( $daten, WP_REST_Request $anfrage ) {
	if ( is_wp_error( $daten ) || ! $anfrage->has_param( 'bereich' ) ) {
		return $daten;
	}
	$slugs = array_filter( array_map( static fn( $id ) => get_term( (int) $id, 'bereich' )->slug ?? '', (array) $anfrage['bereich'] ) );
	if ( count( $slugs ) > 1 && in_array( $daten->post_type ?? get_post_type( $daten->ID ?? 0 ), ekg_teilbare_typen(), true ) ) {
		return new WP_Error( 'ekg_bereich', 'Bitte genau einen Bereich wählen. Weitere Bereiche gehören unter „Zusätzlich anzeigen in“.', array( 'status' => 400 ) );
	}
	if ( ! ekg_darf_bereich( get_current_user_id(), $slugs ) ) {
		return new WP_Error( 'ekg_bereich', 'Für diesen Bereich haben Sie keine Berechtigung. Bitte wählen Sie Ihren eigenen Bereich.', array( 'status' => 403 ) );
	}
	return $daten;
}
add_action( 'init', static function (): void {
	foreach ( ekg_bereich_typen() as $typ ) {
		add_filter( 'rest_pre_insert_' . $typ, 'ekg_bereich_beim_speichern', 10, 2 );
	}
}, 20 );

/** Wer gibt für diese Bereiche frei? */
function ekg_freigebende( array $slugs ): array {
	$slugs    = $slugs ?: array( EKG_HAUPTBEREICH );
	$personen = get_users( array( 'role' => 'ekg_freigabe' ) );
	return array_values( array_filter( $personen, static fn( $u ) => (bool) array_intersect( $slugs, ekg_bereiche_der_person( $u->ID ) ) ) );
}

add_action( 'wp_after_insert_post', static function ( int $id, WP_Post $post, bool $update, ?WP_Post $vorher ): void {
	$alt = $vorher ? $vorher->post_status : '';
	if ( $post->post_status === $alt || ! in_array( $post->post_type, ekg_freigabe_typen(), true ) ) {
		return;
	}
	$titel = html_entity_decode( get_the_title( $post ), ENT_QUOTES, 'UTF-8' );
	$typ   = ekg_art_name( $post->post_type );
	if ( 'pending' === $post->post_status ) {
		$an    = wp_list_pluck( ekg_freigebende( ekg_freigabe_bereiche( $id ) ), 'user_email' ) ?: array( get_option( 'admin_email' ) );
		$autor = get_userdata( get_current_user_id() ?: (int) $post->post_author );
		$name  = $autor ? $autor->display_name : 'Jemand aus der Redaktion';
		$text  = ekg_aenderung_original( $id )
			? sprintf( "%s hat eine Änderung zur Freigabe eingereicht. Bis zur Freigabe bleibt die bisherige Fassung online.\n\n%s: %s\n\nÄnderung prüfen und freigeben:\n%s", $name, $typ, $titel, ekg_pruef_url( $id ) )
			: sprintf( "%s hat etwas zur Freigabe eingereicht.\n\n%s: %s\n\nPrüfen und veröffentlichen:\n%s", $name, $typ, $titel, admin_url( 'post.php?post=' . $id . '&action=edit' ) );
		$text .= "\n\nAlles, was auf Freigabe wartet:\n" . ekg_freigabe_url();
		foreach ( $an as $adresse ) {
			wp_mail( $adresse, 'Zur Freigabe: ' . $titel, $text );
		}
	} elseif ( 'publish' === $post->post_status && 'pending' === $alt && (int) $post->post_author !== get_current_user_id() ) {
		$autor = get_userdata( (int) $post->post_author );
		if ( $autor ) {
			wp_mail( $autor->user_email, 'Veröffentlicht: ' . $titel, sprintf( "Ihr Beitrag ist freigegeben und jetzt online.\n\n%s: %s\n%s", $typ, $titel, get_permalink( $post ) ) );
		}
	}
}, 20, 4 );

/** Bereiche am Benutzerkonto, nur für Administratoren. Ohne Konto (0) ist es das Formular für ein neues. */
function ekg_bereichsfeld( int $id, array $eigene ): void {
	if ( ! current_user_can( 'edit_users' ) ) {
		return;
	}
	echo '<h2>Bereiche</h2><table class="form-table"><tr><th>Zuständig für</th><td>';
	wp_nonce_field( 'ekg_bereiche_' . $id, 'ekg_bereiche_nonce' );
	foreach ( get_terms( array( 'taxonomy' => 'bereich', 'hide_empty' => false ) ) as $t ) {
		printf( '<label><input type="checkbox" name="ekg_bereiche[]" value="%s" %s> %s</label><br>', esc_attr( $t->slug ), checked( in_array( $t->slug, $eigene, true ), true, false ), esc_html( $t->name ) );
	}
	echo '<p class="description">Gilt für die Rollen „Redaktion“ und „Freigabe“. Ohne Auswahl gilt die Kirchengemeinde.</p></td></tr></table>';
}
function ekg_bereiche_aus_formular(): array {
	return array_map( 'sanitize_title', (array) wp_unslash( $_POST['ekg_bereiche'] ?? array() ) );
}
function ekg_profilfeld( WP_User $u ): void {
	ekg_bereichsfeld( $u->ID, array_filter( (array) get_user_meta( $u->ID, 'ekg_bereiche', true ) ) );
}
add_action( 'show_user_profile', 'ekg_profilfeld' );
add_action( 'edit_user_profile', 'ekg_profilfeld' );
// Lehnt WordPress das neue Konto ab (etwa wegen einer doppelten Mailadresse), bleibt die Auswahl stehen.
add_action( 'user_new_form', static fn() => ekg_bereichsfeld( 0, ekg_bereiche_aus_formular() ) );

function ekg_profilfeld_speichern( int $id, int $formular ): void {
	if ( current_user_can( 'edit_users' ) && wp_verify_nonce( $_POST['ekg_bereiche_nonce'] ?? '', 'ekg_bereiche_' . $formular ) ) {
		update_user_meta( $id, 'ekg_bereiche', ekg_bereiche_aus_formular() );
	}
}
add_action( 'personal_options_update', static fn( $id ) => ekg_profilfeld_speichern( (int) $id, (int) $id ) );
add_action( 'edit_user_profile_update', static fn( $id ) => ekg_profilfeld_speichern( (int) $id, (int) $id ) );
add_action( 'user_register', static fn( $id ) => ekg_profilfeld_speichern( (int) $id, 0 ) );

/* ---------- Kopieren ---------- */

function ekg_kopierbar(): array {
	return apply_filters( 'ekg_kopierbar', array( 'post', 'page', 'person', 'ekg_startbox' ) );
}

function ekg_kopier_url( int $id, string $als = '' ): string {
	return wp_nonce_url( admin_url( 'admin.php?action=ekg_kopieren&post=' . $id . ( $als ? '&als=' . $als : '' ) ), 'ekg_kopieren_' . $id );
}

/** Legt eine Kopie als Entwurf an. Verknüpfungen nach außen (ChurchTools, geteilte Posts) werden nicht kopiert. */
function ekg_kopieren( int $id, string $als = '' ): int {
	$post   = get_post( $id );
	$typ    = $als ?: $post->post_type;
	$wechsel = $typ !== $post->post_type;
	$neu    = wp_insert_post( wp_slash( array(
		'post_type'    => $typ,
		'post_status'  => 'draft',
		'post_title'   => $post->post_title . ( $wechsel ? '' : ' (Kopie)' ),
		'post_content' => $post->post_content,
		'post_excerpt' => $post->post_excerpt,
		'post_parent'  => $wechsel ? 0 : $post->post_parent,
		'menu_order'   => $post->menu_order,
		'post_author'  => get_current_user_id(),
	) ), true );
	if ( is_wp_error( $neu ) ) {
		return 0;
	}
	foreach ( get_object_taxonomies( $typ ) as $tax ) {
		if ( is_object_in_taxonomy( $post->post_type, $tax ) ) {
			wp_set_object_terms( $neu, wp_get_object_terms( $id, $tax, array( 'fields' => 'ids' ) ), $tax );
		}
	}
	$erlaubt = $wechsel ? array( '_thumbnail_id', 'ekg_seite', 'ekg_auch_in' ) : null;
	foreach ( get_post_meta( $id ) as $schluessel => $werte ) {
		$intern = str_starts_with( $schluessel, '_' ) && '_thumbnail_id' !== $schluessel;
		if ( $erlaubt ? ! in_array( $schluessel, $erlaubt, true ) : ( $intern || preg_match( '/^ekg_(ct_|social|einwilligung)/', $schluessel ) ) ) {
			continue;
		}
		delete_post_meta( $neu, $schluessel );
		foreach ( $werte as $wert ) {
			add_post_meta( $neu, $schluessel, wp_slash( maybe_unserialize( $wert ) ) );
		}
	}
	if ( $wechsel ) {
		update_post_meta( $neu, 'ekg_zu_termin', $id );
	}
	do_action( 'ekg_kopiert', $neu, $id );
	return $neu;
}

add_action( 'admin_action_ekg_kopieren', static function (): void {
	$id  = (int) ( $_GET['post'] ?? 0 );
	$als = 'post' === ( $_GET['als'] ?? '' ) ? 'post' : '';
	check_admin_referer( 'ekg_kopieren_' . $id );
	if ( ! $id || ! in_array( get_post_type( $id ), ekg_kopierbar(), true ) || ! current_user_can( 'edit_posts' ) || ! current_user_can( 'read_post', $id ) ) {
		wp_die( 'Diesen Inhalt können Sie nicht kopieren.' );
	}
	$neu = ekg_kopieren( $id, $als );
	wp_safe_redirect( $neu ? admin_url( 'post.php?action=edit&post=' . $neu ) : wp_get_referer() );
	exit;
} );

function ekg_kopier_links( array $links, WP_Post $post ): array {
	if ( in_array( $post->post_type, ekg_kopierbar(), true ) && current_user_can( 'edit_posts' ) ) {
		$links['ekg_kopieren'] = '<a href="' . esc_url( ekg_kopier_url( $post->ID ) ) . '">Kopieren</a>';
		if ( 'veranstaltung' === $post->post_type ) {
			$links['ekg_nachricht'] = '<a href="' . esc_url( ekg_kopier_url( $post->ID, 'post' ) ) . '">Nachricht daraus erzeugen</a>';
		}
	}
	return $links;
}
add_filter( 'post_row_actions', 'ekg_kopier_links', 10, 2 );
add_filter( 'page_row_actions', 'ekg_kopier_links', 10, 2 );
