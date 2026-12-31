<?php
/**
 * Seite „Zur Freigabe“: alles, was auf eine Freigabe wartet, in einer Liste, und dazu die Prüfseite „Was ist neu?“ für Änderungen.
 * Andere Plugins ergänzen Einträge über den Filter „ekg_freigaben“.
 */
defined( 'ABSPATH' ) || exit;

function ekg_freigabe_url(): string {
	return admin_url( 'admin.php?page=ekg-freigabe' );
}

function ekg_pruef_url( int $kopie ): string {
	return add_query_arg( 'aenderung', $kopie, ekg_freigabe_url() );
}

/** Name eines Inhaltstyps für Leserinnen und Leser. WordPress sagt „Beitrag“, die Website „Nachricht“. */
function ekg_art_name( string $typ ): string {
	return 'post' === $typ ? 'Nachricht' : ( get_post_type_object( $typ )->labels->singular_name ?? $typ );
}

/**
 * Was für die angemeldete Person auf Freigabe wartet, das Älteste zuerst.
 *
 * Je Eintrag: id, original (bei einer Änderung die Nummer des veröffentlichten Inhalts, sonst 0), titel, art, bereich (Kürzel),
 * autor (Benutzernummer), seit (Unix-Zeit), link, hinweis (freiwillig, einfacher Text), bereiche (freiwillig, alle Kürzel, wenn es mehrere sind).
 *
 * @param string $bereich Kürzel, um nur diesen Bereich zu zeigen. Leer steht für alles.
 */
function ekg_freigaben( string $bereich = '' ): array {
	$liste = array();
	foreach ( get_posts( array( 'post_type' => ekg_freigabe_typen(), 'post_status' => 'pending', 'numberposts' => 200, 'orderby' => 'modified', 'order' => 'ASC' ) ) as $p ) {
		$bereiche = ekg_freigabe_bereiche( $p->ID );
		if ( ! current_user_can( 'edit_post', $p->ID ) || ! ekg_darf_bereich( get_current_user_id(), $bereiche ) ) {
			continue;
		}
		$original = ekg_aenderung_original( $p->ID );
		$liste[]  = array(
			'id'       => $p->ID,
			'original' => $original,
			'titel'    => html_entity_decode( get_the_title( $p ), ENT_QUOTES, 'UTF-8' ),
			'art'      => ekg_art_name( $p->post_type ),
			'bereich'  => $bereiche[0],
			'bereiche' => $bereiche,
			'autor'    => (int) get_post_meta( $p->ID, '_ekg_eingereicht_von', true ) ?: (int) $p->post_author,
			'seit'     => (int) get_post_meta( $p->ID, '_ekg_eingereicht', true ) ?: (int) get_post_timestamp( $p, 'modified' ),
			'link'     => $original ? ekg_pruef_url( $p->ID ) : admin_url( 'post.php?action=edit&post=' . $p->ID ),
			'hinweis'  => '',
		);
	}
	$liste = array_filter( (array) apply_filters( 'ekg_freigaben', $liste ), static fn( $e ) => is_array( $e ) && ! empty( $e['link'] ) );
	$liste = array_map( static fn( array $e ): array => $e + array( 'id' => 0, 'original' => 0, 'titel' => '', 'art' => '', 'bereich' => EKG_HAUPTBEREICH, 'autor' => 0, 'seit' => 0, 'hinweis' => '' ), $liste );
	if ( '' !== $bereich ) {
		$liste = array_filter( $liste, static fn( array $e ): bool => ekg_freigabe_im_bereich( $e, $bereich ) );
	}
	usort( $liste, static fn( array $a, array $b ): int => $a['seit'] <=> $b['seit'] );
	return $liste;
}

/** Gehört ein Eintrag aus ekg_freigaben() zu diesem Bereich? */
function ekg_freigabe_im_bereich( array $e, string $bereich ): bool {
	return in_array( $bereich, (array) ( $e['bereiche'] ?? $e['bereich'] ), true );
}

/** Merkt, wer wann eingereicht hat. Läuft vor den Mails. */
add_action( 'wp_after_insert_post', static function ( int $id, WP_Post $post, bool $da, ?WP_Post $vorher ): void {
	if ( 'pending' === $post->post_status && 'pending' !== ( $vorher->post_status ?? '' ) && in_array( $post->post_type, ekg_freigabe_typen(), true ) ) {
		update_post_meta( $id, '_ekg_eingereicht', time() );
		update_post_meta( $id, '_ekg_eingereicht_von', get_current_user_id() ?: (int) $post->post_author );
	}
}, 10, 4 );

add_action( 'admin_menu', static function (): void {
	$n = current_user_can( 'edit_posts' ) ? count( ekg_freigaben() ) : 0;
	add_menu_page( 'Zur Freigabe', 'Zur Freigabe' . ( $n ? ' <span class="awaiting-mod">' . $n . '</span>' : '' ), 'edit_posts', 'ekg-freigabe', 'ekg_seite_freigabe', 'dashicons-yes-alt', 4 );
} );
add_action( 'admin_enqueue_scripts', static function ( string $seite ): void {
	if ( 'toplevel_page_ekg-freigabe' === $seite ) {
		wp_enqueue_style( 'revisions' );
	}
} );

add_filter( 'ekg_hinweistexte', static fn( array $t ): array => $t + array(
	'zurueckgegeben'  => 'Zurückgegeben. Die Änderung ist wieder ein Entwurf, eine Mail ist unterwegs.',
	'freigabe_fehler' => 'Die Änderung ließ sich nicht übernehmen. Bitte im Editor öffnen und dort veröffentlichen.',
) );

function ekg_zeitpunkt( int $zeit ): string {
	return $zeit ? wp_date( 'j. F Y, G.i', $zeit ) . ' Uhr' : '—';
}

function ekg_seite_freigabe(): void {
	$kopie = (int) ( $_GET['aenderung'] ?? 0 );
	if ( $kopie ) {
		ekg_seite_aenderung( $kopie );
		return;
	}
	echo '<div class="wrap"><h1>Zur Freigabe</h1>';
	ekg_admin_hinweis();
	$inhalt = (int) ( $_GET['inhalt'] ?? 0 );
	if ( 'freigegeben' === ( $_GET['ekg_hinweis'] ?? '' ) && $inhalt && get_post( $inhalt ) ) {
		echo '<div class="notice notice-success"><p>Freigegeben: „' . esc_html( get_the_title( $inhalt ) ) . '“. ' . ( 'publish' === get_post_status( $inhalt ) ? '<a href="' . esc_url( get_permalink( $inhalt ) ) . '">Auf der Website ansehen</a>' : '' ) . '</p></div>';
	}
	$alle  = ekg_freigaben();
	$namen = ekg_weitere_bereiche() ? array_intersect_key( ekg_bereich_namen(), array_flip( ekg_bereiche_der_person( get_current_user_id() ) ) ) : array();
	$wahl  = is_string( $_GET['bereich'] ?? null ) ? sanitize_title( wp_unslash( $_GET['bereich'] ) ) : '';
	$wahl  = isset( $namen[ $wahl ] ) ? $wahl : '';
	$im    = static fn( string $slug ): array => array_filter( $alle, static fn( array $e ): bool => ekg_freigabe_im_bereich( $e, $slug ) );
	$liste = $wahl ? $im( $wahl ) : $alle;
	if ( $alle && ( count( $namen ) > 1 || count( $liste ) < count( $alle ) ) ) {
		$punkte = array( '' => array( 'Alle', count( $alle ) ) );
		foreach ( $namen as $slug => $name ) {
			$punkte[ $slug ] = array( $name, count( $im( $slug ) ) );
		}
		echo ekg_bereich_zeile_html( $punkte, $wahl, 'bereich' ); // phpcs:ignore WordPress.Security.EscapeOutput
	}
	if ( ! $liste ) {
		echo '<p>' . ( $wahl ? 'Im Bereich „' . esc_html( $namen[ $wahl ] ) . '“ wartet zurzeit nichts auf Freigabe.' : 'Zurzeit wartet nichts auf Freigabe.' ) . '</p></div>';
		return;
	}
	echo '<p>' . ( current_user_can( 'publish_posts' ) ? 'Diese Inhalte warten auf Ihre Prüfung.' : 'Diese Inhalte sind eingereicht und warten auf die Prüfung.' ) . ' Das Älteste steht oben.</p>';
	echo '<table class="wp-list-table widefat striped"><thead><tr><th scope="col" class="column-primary">Titel</th><th scope="col">Art</th><th scope="col">Bereich</th><th scope="col">Eingereicht von</th><th scope="col">Eingereicht am</th></tr></thead><tbody>';
	foreach ( $liste as $e ) {
		$wer = $e['autor'] ? get_userdata( (int) $e['autor'] ) : null;
		printf(
			'<tr><td class="column-primary"><strong><a class="row-title" href="%s">%s</a></strong>%s<button type="button" class="toggle-row"><span class="screen-reader-text">Mehr anzeigen</span></button></td><td data-colname="Art">%s</td><td data-colname="Bereich">%s</td><td data-colname="Eingereicht von">%s</td><td data-colname="Eingereicht am">%s</td></tr>',
			esc_url( $e['link'] ),
			esc_html( $e['titel'] ?: 'Ohne Titel' ),
			$e['hinweis'] ? '<br>' . esc_html( $e['hinweis'] ) : '',
			esc_html( $e['art'] ) . ( $e['original'] ? '<br>Änderung' : '<br>neu' ),
			esc_html( html_entity_decode( ekg_bereich_daten( $e['bereich'] )['name'], ENT_QUOTES, 'UTF-8' ) ),
			esc_html( $wer ? $wer->display_name : '—' ),
			esc_html( ekg_zeitpunkt( (int) $e['seit'] ) )
		);
	}
	echo '</tbody></table></div>';
}

/* ---------- Prüfseite „Was ist neu?“ ---------- */

/** Seitentext zum Vergleichen: ohne Technik, aber mit Links, Bildern und Bausteinen. */
function ekg_vergleichstext( string $inhalt ): string {
	$inhalt = preg_replace_callback( '~<!-- wp:([a-z0-9-]+/)?([a-z0-9-]+)(?: (\{.*?\}))? /-->~s', static function ( array $t ): string {
		$typ = WP_Block_Type_Registry::get_instance()->get_registered( ( $t[1] ?: 'core/' ) . $t[2] );
		return "\n[Baustein: " . ( $typ->title ?? $t[2] ) . ( empty( $t[3] ) ? '' : ' ' . esc_html( $t[3] ) ) . "]\n";
	}, $inhalt );
	$inhalt = preg_replace( '~<!--.*?-->~s', "\n", (string) $inhalt );
	$inhalt = preg_replace_callback( '~<img[^>]*?src="([^"]*)"[^>]*>~i', static fn( $t ) => "\n[Bild: " . wp_basename( $t[1] ) . "]\n", $inhalt );
	$inhalt = preg_replace( '~<a [^>]*?href="([^"]*)"[^>]*>(.*?)</a>~is', '$2 [$1]', $inhalt );
	$inhalt = preg_replace( '~<br\s*/?>|</(p|h\d|li|td|th|figcaption|div|summary)>~i', "\n", $inhalt );
	$zeilen = array_map( 'trim', explode( "\n", html_entity_decode( wp_strip_all_tags( $inhalt ), ENT_QUOTES | ENT_HTML5, 'UTF-8' ) ) );
	return implode( "\n", array_filter( $zeilen, 'strlen' ) );
}

/** Feld => [ Name, Funktion für die Anzeige eines Wertes ]. Plugins ergänzen ihre Felder über den Filter „ekg_feldnamen“. */
function ekg_feldnamen(): array {
	$ja     = static fn( string $w ): string => $w ? 'ja' : 'nein';
	$seite  = static fn( string $w ): string => $w ? get_the_title( (int) $w ) : '';
	$tag    = static fn( string $w ): string => $w ? ekg_datum_text( $w ) : '';   // leer wäre sonst heute
	$anhang = static fn( string $w ): string => $w ? wp_basename( (string) get_attached_file( (int) $w ) ) : '';
	return (array) apply_filters( 'ekg_feldnamen', array(
		'_thumbnail_id'          => array( 'Beitragsbild', $anhang ),
		'_wp_page_template'      => array( 'Vorlage', null ),
		'ekg_auch_in'            => array( 'Zusätzlich anzeigen in', static fn( string $w ): string => ekg_bereich_daten( $w )['name'] ),
		'ekg_seite'              => array( 'Gehört zu Seite', $seite ),
		'ekg_hervorheben_bis'    => array( 'Auf der Startseite hervorheben bis', $tag ),
		'ekg_sichtbar_bis'       => array( 'Sichtbar bis', $tag ),
		'ekg_aufgabe'            => array( 'Aufgabe', null ),
		'ekg_telefon'            => array( 'Telefon', null ),
		'ekg_mail'               => array( 'E-Mail', null ),
		'ekg_telefon_zeigen'     => array( 'Telefon öffentlich zeigen', $ja ),
		'ekg_mail_zeigen'        => array( 'E-Mail öffentlich zeigen', $ja ),
		'ekg_einwilligung'       => array( 'Einwilligung für Foto und Kontaktdaten', $ja ),
		'ekg_einwilligung_am'    => array( 'Einwilligung vom', $tag ),
		'ekg_kontakt_empfaenger' => array( 'Knopf zum Formular an', static fn( string $w ): string => ekg_kontakt_empfaenger()[ $w ]['name'] ?? $w ),
		'ekg_leitet'             => array( 'Leitet die Gruppe', static fn( string $w ): string => get_term( (int) $w )->name ?? $w ),
		'ekg_jahr'               => array( 'Jahr', null ),
		'ekg_stelle'             => array( 'Bibelstelle', null ),
		'footnotes'              => array( 'Fußnoten', null ),
	), $ja, $anhang );
}

/** Name und lesbarer Wert einer Angabe aus ekg_aenderung_unterschiede(). */
function ekg_angabe_lesbar( string $schluessel, $wert ): array {
	[ $art, $name ] = explode( ':', $schluessel, 2 );
	if ( 'post' === $art ) {
		$titel = array( 'post_title' => 'Titel', 'post_content' => 'Text', 'post_excerpt' => 'Auszug', 'post_parent' => 'Übergeordnete Seite', 'menu_order' => 'Reihenfolge' )[ $name ];
		$wert  = is_array( $wert ) ? '' : $wert;
		return array( $titel, match ( $name ) {
			'post_content' => ekg_vergleichstext( $wert ),
			'post_parent'  => $wert ? get_the_title( (int) $wert ) : '',
			default        => $wert,
		} );
	}
	if ( 'tax' === $art ) {
		$namen = array_map( static fn( $id ) => get_term( (int) $id )->name ?? '', $wert );
		return array( get_taxonomy( $name )->labels->name ?? $name, html_entity_decode( implode( "\n", $namen ), ENT_QUOTES, 'UTF-8' ) );
	}
	[ $titel, $zeigen ] = ekg_feldnamen()[ $name ] ?? array( ucfirst( str_replace( '_', ' ', preg_replace( '/^_?(ekg_)?/', '', $name ) ) ), null );
	$zeigen = $zeigen ?? static fn( string $w ): string => $w;
	return array( $titel, html_entity_decode( implode( "\n", array_map( $zeigen, $wert ?: array( '' ) ) ), ENT_QUOTES, 'UTF-8' ) );
}

function ekg_seite_aenderung( int $kopie ): void {
	$original = ekg_aenderung_original( $kopie );
	echo '<div class="wrap">';
	if ( ! $original || ! current_user_can( 'edit_post', $kopie ) ) {
		echo '<h1>Zur Freigabe</h1><p>Diese Änderung gibt es nicht mehr, oder Sie sind dafür nicht zuständig. Vielleicht hat sie schon jemand freigegeben.</p><p><a class="button" href="' . esc_url( ekg_freigabe_url() ) . '">Zur Liste</a></p></div>';
		return;
	}
	$post   = get_post( $kopie );
	$offen  = 'pending' === $post->post_status;
	$wer    = get_userdata( (int) get_post_meta( $kopie, '_ekg_eingereicht_von', true ) ?: (int) $post->post_author );
	$liste  = ekg_aenderung_unterschiede( $kopie );
	$frei   = current_user_can( 'edit_post', $original );
	echo '<h1>Was ist neu? ' . esc_html( get_the_title( $original ) ) . '</h1>';
	ekg_admin_hinweis();
	echo '<p>' . esc_html( ekg_art_name( $post->post_type ) . ', ' . ( $offen ? 'eingereicht' : 'noch in Arbeit' ) . ( $wer ? ' von ' . $wer->display_name : '' ) . ( $offen ? ' am ' . ekg_zeitpunkt( (int) get_post_meta( $kopie, '_ekg_eingereicht', true ) ?: (int) get_post_timestamp( $post, 'modified' ) ) : '' ) ) . '. Die bisherige Fassung bleibt bis zur Freigabe online.</p>';
	echo '<p><a class="button" href="' . esc_url( get_preview_post_link( $post ) ) . '" target="_blank" rel="noopener">Vorschau der neuen Fassung</a> ';
	if ( 'publish' === get_post_status( $original ) ) {
		echo '<a class="button" href="' . esc_url( get_permalink( $original ) ) . '" target="_blank" rel="noopener">Bisherige Fassung</a> ';
	}
	echo '<a class="button" href="' . esc_url( admin_url( 'post.php?action=edit&post=' . $kopie ) ) . '">Im Editor öffnen</a></p>';

	if ( array_filter( $liste, static fn( $a ) => $a['doppelt'] ) ) {
		echo '<div class="notice notice-warning inline"><p>Einige Angaben wurden inzwischen auch an der veröffentlichten Fassung geändert. Sie sind unten gekennzeichnet. Nach der Freigabe gilt dort die Spalte „Neu“.</p></div>';
	}
	if ( ! $liste ) {
		echo '<p><strong>Es gibt keinen Unterschied zur veröffentlichten Fassung.</strong></p>';
	}
	foreach ( $liste as $k => $a ) {
		[ $titel, $alt ] = ekg_angabe_lesbar( $k, $a['alt'] );
		$neu             = ekg_angabe_lesbar( $k, $a['neu'] )[1];
		echo '<h2>' . esc_html( $titel ) . ( $a['doppelt'] ? ' (inzwischen auch online geändert)' : '' ) . '</h2>';
		$vergleich = wp_text_diff( $alt, $neu, array( 'title_left' => 'Bisher', 'title_right' => 'Neu', 'show_split_view' => true ) );
		echo $vergleich ?: '<p>Der Wortlaut ist gleich. Geändert ist die Gestaltung, zum Beispiel Fettdruck, Ausrichtung oder Größe. Bitte die Vorschau ansehen.</p>'; // phpcs:ignore WordPress.Security.EscapeOutput
	}

	if ( $frei ) {
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" style="margin-top:2rem"><input type="hidden" name="action" value="ekg_aenderung"><input type="hidden" name="aenderung" value="' . $kopie . '">';
		wp_nonce_field( 'ekg_aenderung_' . $kopie );
		echo '<p><button class="button button-primary button-hero" name="tun" value="freigeben">Freigeben und veröffentlichen</button></p>';
		if ( $offen ) {
			echo '<h2>Noch nicht so weit?</h2><p><label for="ekg-nachricht">Nachricht' . esc_html( $wer ? ' an ' . $wer->display_name : '' ) . '</label><br><textarea id="ekg-nachricht" name="nachricht" rows="3" class="large-text" style="max-width:760px"></textarea></p><p><button class="button" name="tun" value="zurueck">Zur Überarbeitung zurückgeben</button></p>';
		}
		echo '</form>';
	}
	echo '</div>';
}

add_action( 'admin_post_ekg_aenderung', static function (): void {
	$kopie = (int) ( $_POST['aenderung'] ?? 0 );
	check_admin_referer( 'ekg_aenderung_' . $kopie );
	$original = ekg_aenderung_original( $kopie );
	if ( ! $original ) {
		wp_safe_redirect( ekg_pruef_url( $kopie ) );   // schon freigegeben, die Seite erklärt es
		exit;
	}
	if ( ! current_user_can( 'edit_post', $kopie ) || ! current_user_can( 'edit_post', $original ) ) {
		wp_die( 'Keine Berechtigung.' );
	}
	if ( 'zurueck' === ( $_POST['tun'] ?? '' ) ) {
		$post = get_post( $kopie );
		$wer  = get_userdata( (int) get_post_meta( $kopie, '_ekg_eingereicht_von', true ) ?: (int) $post->post_author );
		$text = trim( sanitize_textarea_field( wp_unslash( $_POST['nachricht'] ?? '' ) ) );
		wp_update_post( array( 'ID' => $kopie, 'post_status' => 'draft' ) );
		if ( $wer ) {
			$titel = html_entity_decode( get_the_title( $original ), ENT_QUOTES, 'UTF-8' );
			wp_mail( $wer->user_email, 'Bitte überarbeiten: ' . $titel, sprintf( "%s hat Ihre Änderung an „%s“ zur Überarbeitung zurückgegeben.\n\n%sWeiter bearbeiten und erneut einreichen:\n%s", wp_get_current_user()->display_name, $titel, $text ? $text . "\n\n" : '', admin_url( 'post.php?action=edit&post=' . $kopie ) ) );
		}
		ekg_zurueck( 'ekg-freigabe', 'zurueckgegeben' );
	}
	$text  = get_post( $kopie )->post_content;
	$bild  = (int) get_post_thumbnail_id( $kopie );
	$fehlt = ekg_bilder_ohne_copyright( ekg_bilder_in( $text, $bild ) );
	if ( $fehlt ) {
		wp_die( esc_html( ekg_copyright_fehler( $fehlt, $text, $bild ) ), '', array( 'back_link' => true ) );
	}
	if ( ! ekg_aenderung_uebernehmen( $kopie ) ) {
		ekg_zurueck( 'ekg-freigabe', 'freigabe_fehler', '&aenderung=' . $kopie );
	}
	wp_delete_post( $kopie, true );
	ekg_zurueck( 'ekg-freigabe', 'freigegeben', '&inhalt=' . $original );
} );
