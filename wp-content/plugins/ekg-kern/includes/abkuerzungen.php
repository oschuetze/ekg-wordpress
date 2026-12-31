<?php
/**
 * Abkürzungen im Fuß der Website für Angemeldete: direkt zu Formularen und Listen, ohne Umweg über die Verwaltung.
 * Jede Person sieht nur, was sie auch darf. Weitere Plugins ergänzen Einträge über den Filter „ekg_abkuerzungen“.
 */
defined( 'ABSPATH' ) || exit;

/** Anzahl der Inhalte mit einem Status, bei beschränkten Rollen nur aus den eigenen Bereichen. */
function ekg_anzahl_mit_status( string $typ, string $status ): int {
	$person  = get_current_user_id();
	$abfrage = array( 'post_type' => $typ, 'post_status' => $status, 'numberposts' => 100, 'fields' => 'ids' );
	if ( ekg_ist_beschraenkt( $person ) && in_array( $typ, ekg_bereich_typen(), true ) ) {
		$abfrage['tax_query'] = array( array( 'taxonomy' => 'bereich', 'field' => 'slug', 'terms' => ekg_bereiche_der_person( $person ) ) );
	}
	return count( get_posts( $abfrage ) );
}

/** @return array<string, array<string, string>> Überschrift => [ Beschriftung => Adresse ] */
function ekg_abkuerzungen(): array {
	if ( ! current_user_can( 'edit_posts' ) ) {
		return array();
	}
	$gemeinde = in_array( EKG_HAUPTBEREICH, ekg_bereiche_der_person( get_current_user_id() ), true );
	$typen    = array(
		'post'          => array( 'Nachricht', 'Nachrichten' ),
		'veranstaltung' => array( 'Termin', 'Termine' ),
		'page'          => array( 'Seite', 'Seiten' ),
		'person'        => $gemeinde ? array( 'Ansprechpartner', 'Ansprechpartner' ) : array( 'Person im Team', 'Unser Team' ),
	) + ( $gemeinde ? array( 'jahreslosung' => array( 'Jahreslosung', 'Jahreslosungen' ) ) : array() );

	$neu   = array();
	$liste = array();
	$offen = array();
	foreach ( $typen as $typ => [ $eins, $viele ] ) {
		$objekt = get_post_type_object( $typ );
		if ( ! $objekt || ! current_user_can( $objekt->cap->edit_posts ) ) {
			continue;
		}
		$neu[ $eins ]    = admin_url( 'post-new.php?post_type=' . $typ );
		$liste[ $viele ] = admin_url( 'edit.php?post_type=' . $typ );
		$n = ekg_anzahl_mit_status( $typ, 'future' );
		if ( $n ) {
			$offen[ 'Geplant: ' . ( $n > 99 ? 'über 99' : $n ) . ' ' . ( 1 === $n ? $eins : $viele ) ] = admin_url( 'edit.php?post_status=future&post_type=' . $typ );
		}
	}
	$hier = ekg_bereich_der_seite();
	$n    = count( ekg_freigaben( $hier ) );
	if ( $n ) {
		$offen = array( 'Zur Freigabe: ' . $n . ( 1 === $n ? ' Eintrag' : ' Einträge' ) => $hier ? add_query_arg( 'bereich', $hier, ekg_freigabe_url() ) : ekg_freigabe_url() ) + $offen;
	}
	if ( current_user_can( 'upload_files' ) ) {
		$neu['Bild oder Datei']     = admin_url( 'media-new.php' );
		$liste['Bilder & Dateien'] = admin_url( 'upload.php' );
	}

	$pflege = array();
	if ( current_user_can( 'ekg_zeiten_pflegen' ) ) {
		$pflege['Öffnungszeiten & Kontakt'] = admin_url( 'admin.php?page=ekg' );
	}
	if ( current_user_can( 'edit_theme_options' ) ) {
		$pflege['Hauptmenü'] = admin_url( 'nav-menus.php' );
	}
	if ( current_user_can( 'manage_options' ) ) {
		$pflege['Formulare & Mail'] = admin_url( 'admin.php?page=ekg-mail' );
	}
	if ( current_user_can( 'list_users' ) ) {
		$pflege['Benutzer'] = admin_url( 'users.php' );
	}
	if ( current_user_can( 'manage_options' ) ) {
		$pflege['Rollen & Rechte'] = admin_url( 'admin.php?page=ekg-rechte' );
	}
	$pflege['Mein Profil'] = admin_url( 'profile.php' );

	$gruppen = apply_filters( 'ekg_abkuerzungen', array(
		'Offen'     => $offen,
		'Neu anlegen' => $neu,
		'Ansehen & ändern' => $liste,
		'Verwalten' => $pflege,
	) );
	$gruppen['Ansehen & ändern'] = array_map( 'ekg_liste_im_bereich', $gruppen['Ansehen & ändern'] ?? array() );
	return array_filter( $gruppen );
}

/** Bereich der aufgerufenen Seite. Leer, wenn es nur einen Bereich gibt oder die Person für diesen nicht zuständig ist. */
function ekg_bereich_der_seite(): string {
	$slug = ekg_weitere_bereiche() ? ekg_bereich_zum_anlegen() : '';
	return $slug && ekg_darf_bereich( get_current_user_id(), array( $slug ) ) ? $slug : '';
}

/**
 * Adresse einer Liste der Verwaltung, schon gefiltert nach dem Bereich der aufgerufenen Seite.
 * Unverändert bleiben Listen ohne die Zeile „Bereiche“ und Bereiche, für die die Person nicht zuständig ist.
 */
function ekg_liste_im_bereich( string $url ): string {
	if ( ! str_starts_with( $url, admin_url( 'edit.php' ) ) ) {
		return $url;
	}
	wp_parse_str( (string) wp_parse_url( $url, PHP_URL_QUERY ), $angaben );
	$slug = in_array( $angaben['post_type'] ?? 'post', ekg_bereich_zeile_typen(), true ) ? ekg_bereich_der_seite() : '';
	return $slug ? add_query_arg( 'bereich', $slug, $url ) : $url;
}

/** Der ganze Kasten, leer für Besucher. */
function ekg_abkuerzungen_html(): string {
	$gruppen = is_user_logged_in() ? ekg_abkuerzungen() : array();
	if ( ! $gruppen ) {
		return '';
	}
	$id    = is_singular() ? get_queried_object_id() : 0;
	$html  = '<nav class="abkuerzungen" aria-labelledby="ekg-abk"><div class="wrap"><div class="abk-kopf"><h2 id="ekg-abk">Für Mitarbeitende</h2><p>Angemeldet als ' . esc_html( wp_get_current_user()->display_name ) . '. <a href="' . esc_url( wp_logout_url( home_url( '/' ) ) ) . '">Abmelden</a></p>';
	$ziel  = ! $id || is_front_page() ? '' : ( current_user_can( 'edit_post', $id ) ? (string) get_edit_post_link( $id, 'raw' ) : ( ekg_darf_mit_freigabe_aendern( $id ) ? ekg_aendern_url( $id ) : '' ) );
	$html .= $ziel ? '<a class="btn" href="' . esc_url( $ziel ) . '">' . esc_html( array( 'veranstaltung' => 'Diesen Termin ändern', 'post' => 'Diese Nachricht ändern' )[ get_post_type( $id ) ] ?? 'Diese Seite ändern' ) . '</a>' : '';
	$html .= '</div><div class="abk-gruppen">';
	foreach ( $gruppen as $titel => $links ) {
		$html .= '<section><h3>' . esc_html( $titel ) . '</h3><ul>';
		foreach ( $links as $name => $url ) {
			$html .= '<li><a href="' . esc_url( $url ) . '">' . esc_html( $name ) . '</a></li>';
		}
		$html .= '</ul></section>';
	}
	return $html . '</div></div></nav>';
}
