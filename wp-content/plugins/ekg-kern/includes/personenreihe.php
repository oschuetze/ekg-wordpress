<?php
/**
 * Personen > Reihenfolge: Personen einer Gruppe mit der Maus oder den Pfeilen sortieren.
 * Gespeichert wird je Gruppe und Bereich an der Funktion, die Zahl bei der Person bleibt unverändert.
 */
defined( 'ABSPATH' ) || exit;

/** Gruppen, die dieses Konto sortieren darf: Bereich => Liste der Funktionen mit veröffentlichten Personen. */
function ekg_personenreihe_gruppen(): array {
	$liste = array();
	foreach ( array_intersect( array_keys( ekg_bereich_namen() ), ekg_bereiche_der_person( get_current_user_id() ) ) as $bereich ) {
		$liste[ $bereich ] = array_values( array_filter( ekg_funktionen(), static fn( WP_Term $t ): bool => (bool) ekg_personen_liste( $t->slug, $bereich ) ) );
	}
	return array_filter( $liste );
}

/** Auswahl in der Form „Bereich:Nummer“. Ohne gültige Angabe null. @return array{0:string,1:WP_Term}|null */
function ekg_personenreihe_wahl( $eingabe, array $gruppen ): ?array {
	[ $bereich, $nr ] = array_pad( explode( ':', is_string( $eingabe ) ? $eingabe : '', 2 ), 2, '' );
	foreach ( $gruppen[ $bereich ] ?? array() as $t ) {
		if ( (int) $nr === $t->term_id ) {
			return array( $bereich, $t );
		}
	}
	return null;
}

add_action( 'admin_menu', static function (): void {
	$seite = add_submenu_page( 'edit.php?post_type=person', 'Reihenfolge der Personen', 'Reihenfolge', 'publish_posts', 'ekg-personenreihe', 'ekg_seite_personenreihe' );
	add_action( 'admin_enqueue_scripts', static function ( string $hier ) use ( $seite ): void {
		if ( $hier === $seite ) {
			wp_enqueue_style( 'ekg-personenreihe', EKG_KERN_URL . 'assets/personenreihe.css', array(), EKG_KERN_VERSION );
			wp_enqueue_script( 'ekg-personenreihe', EKG_KERN_URL . 'assets/personenreihe.js', array( 'jquery-ui-sortable', 'wp-a11y' ), EKG_KERN_VERSION, true );
		}
	} );
} );

add_filter( 'ekg_hinweistexte', static fn( array $t ): array => $t + array(
	'reihe_gespeichert' => 'Reihenfolge gespeichert. Sie gilt jetzt auf der Website.',
	'reihe_aufgehoben'  => 'Sortierung von Hand aufgehoben.',
) );

function ekg_seite_personenreihe(): void {
	$gruppen = ekg_personenreihe_gruppen();
	echo '<div class="wrap"><h1>Reihenfolge der Personen</h1>';
	ekg_admin_hinweis();
	if ( ! $gruppen ) {
		echo '<p>Es gibt noch keine Gruppe mit veröffentlichten Personen. Kreuzen Sie bei den Personen unter „Funktionen“ an, wozu sie gehören.</p></div>';
		return;
	}
	$erster              = array_key_first( $gruppen );
	[ $bereich, $gruppe ] = ekg_personenreihe_wahl( wp_unslash( $_GET['gruppe'] ?? '' ), $gruppen ) ?? array( $erster, $gruppen[ $erster ][0] );
	$namen               = ekg_bereich_namen();
	$wert                = $bereich . ':' . $gruppe->term_id;

	echo '<p>So stehen die Personen einer Gruppe auf der Website. Jede Gruppe hat ihre eigene Reihenfolge.</p>';
	echo '<form method="get" action="' . esc_url( admin_url( 'edit.php' ) ) . '" class="ekg-reihe-wahl"><input type="hidden" name="post_type" value="person"><input type="hidden" name="page" value="ekg-personenreihe"><label for="ekg-reihe-gruppe">Gruppe</label> <select id="ekg-reihe-gruppe" name="gruppe">';
	foreach ( $gruppen as $slug => $liste ) {
		echo '<optgroup label="' . esc_attr( $namen[ $slug ] ) . '">';
		foreach ( $liste as $t ) {
			echo '<option value="' . esc_attr( $slug . ':' . $t->term_id ) . '"' . selected( $wert, $slug . ':' . $t->term_id, false ) . '>' . esc_html( html_entity_decode( $t->name, ENT_QUOTES | ENT_HTML5, 'UTF-8' ) ) . '</option>';
		}
		echo '</optgroup>';
	}
	echo '</select> <button class="button">Anzeigen</button></form>';

	$feld     = ekg_personen_reihe_feld( $bereich );
	$personen = ekg_personen_der_gruppe( $gruppe, $bereich );
	echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" id="ekg-reihe-form"><input type="hidden" name="action" value="ekg_personenreihe"><input type="hidden" name="gruppe" value="' . esc_attr( $wert ) . '">';
	wp_nonce_field( 'ekg_personenreihe' );
	echo '<h2>' . esc_html( html_entity_decode( $gruppe->name, ENT_QUOTES | ENT_HTML5, 'UTF-8' ) ) . '</h2><p>Mit der Maus ziehen oder die Pfeile benutzen, danach speichern.</p><ol id="ekg-reihe-liste">';
	foreach ( $personen as $p ) {
		$name    = html_entity_decode( get_the_title( $p ), ENT_QUOTES | ENT_HTML5, 'UTF-8' );
		$aufgabe = ekg_person_aufgabe( $p->ID, $gruppe->term_id );
		echo '<li><input type="hidden" name="personen[]" value="' . (int) $p->ID . '"><span class="dashicons dashicons-menu" aria-hidden="true"></span><span class="name"><strong>' . esc_html( $name ) . '</strong>' . ( $aufgabe ? ' <span class="aufgabe">' . esc_html( $aufgabe ) . '</span>' : '' ) . '</span>';
		foreach ( array( 'hoch' => array( 'up', 'nach oben' ), 'runter' => array( 'down', 'nach unten' ) ) as $richtung => [ $bild, $text ] ) {
			echo '<button type="button" class="button" data-richtung="' . esc_attr( $richtung ) . '" aria-label="' . esc_attr( $name . ' ' . $text ) . '"><span class="dashicons dashicons-arrow-' . esc_attr( $bild ) . '-alt2" aria-hidden="true"></span></button>';
		}
		echo '</li>';
	}
	echo '</ol><p id="ekg-reihe-offen" hidden>Die neue Reihenfolge ist noch nicht gespeichert.</p><p>';
	submit_button( 'Reihenfolge speichern', 'primary', 'speichern', false );
	if ( metadata_exists( 'term', $gruppe->term_id, $feld ) ) {
		echo ' ';
		submit_button( 'Sortierung von Hand aufheben', 'secondary', 'aufheben', false );
	}
	echo '</p></form></div>';
}

add_action( 'admin_post_ekg_personenreihe', static function (): void {
	check_admin_referer( 'ekg_personenreihe' );
	$wahl = current_user_can( 'publish_posts' ) ? ekg_personenreihe_wahl( wp_unslash( $_POST['gruppe'] ?? '' ), ekg_personenreihe_gruppen() ) : null;
	if ( ! $wahl ) {
		wp_die( 'Diese Gruppe gibt es nicht mehr, oder Sie dürfen sie nicht sortieren.', '', array( 'response' => 403, 'back_link' => true ) );
	}
	[ $bereich, $gruppe ] = $wahl;
	$feld                = ekg_personen_reihe_feld( $bereich );
	if ( isset( $_POST['aufheben'] ) ) {
		delete_term_meta( $gruppe->term_id, $feld );
	} else {
		// Nur Personen, die wirklich in dieser Gruppe stehen. Wer inzwischen dazukam, folgt am Ende.
		$da = wp_list_pluck( ekg_personen_liste( $gruppe->slug, $bereich ), 'ID' );
		update_term_meta( $gruppe->term_id, $feld, array_values( array_unique( array_intersect( array_map( 'absint', (array) ( $_POST['personen'] ?? array() ) ), $da ) ) ) );
	}
	wp_safe_redirect( add_query_arg( array( 'post_type' => 'person', 'page' => 'ekg-personenreihe', 'gruppe' => rawurlencode( $bereich . ':' . $gruppe->term_id ), 'ekg_hinweis' => isset( $_POST['aufheben'] ) ? 'reihe_aufgehoben' : 'reihe_gespeichert' ), admin_url( 'edit.php' ) ) );
	exit;
} );
