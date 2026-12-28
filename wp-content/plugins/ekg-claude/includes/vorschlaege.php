<?php
/**
 * Vorschläge zu allem, was nicht über die Arbeitskopie von EKG Kern läuft: Bilder der Mediathek, Vorlagen und Einrichtung von
 * Anmeldungen, Push-Nachrichten und Social-Media-Texte. Diese Angaben hängen immer am Original.
 *
 * Ein Vorschlag liegt deshalb getrennt davon in einem eigenen Eintrag, steht unter „Zur Freigabe“ und wird erst auf der Prüfseite von
 * einem Menschen übernommen. Über die Schnittstelle für Claude gibt es dafür keinen Weg. Auch die Übernahme verschickt und teilt nichts.
 */
defined( 'ABSPATH' ) || exit;

const EKG_CLAUDE_VORSCHLAG = 'ekg_vorschlag';
const EKG_CLAUDE_DATEN     = '_ekg_vorschlag';   // array( 'art' => …, 'ziele' => array( Nummer => array( 'alt' => Felder, 'neu' => Felder ) ) )

add_action( 'init', static function (): void {
	register_post_type( EKG_CLAUDE_VORSCHLAG, array(
		'labels'       => array( 'name' => 'Vorschläge von Claude', 'singular_name' => 'Vorschlag' ),
		'public'       => false,
		'rewrite'      => false,
		'query_var'    => false,
		'map_meta_cap' => true,
		'supports'     => array( 'title', 'author' ),
	) );
} );

/**
 * Was sich so vorschlagen lässt. Je Art:
 * name      Bezeichnung in der Liste
 * felder    Feld => Bezeichnung
 * lesen     Nummer => jetzige Werte aller Felder
 * schreiben Nummer, neue Werte => Fehlertext oder ''
 * darf      Nummer => Darf die angemeldete Person das übernehmen?
 * zeigen    Feld, Wert => lesbarer Text (freiwillig)
 * danach    Hinweis für die Person, die freigibt (freiwillig)
 */
function ekg_claude_arten(): array {
	return array_merge( ekg_claude_arten_bild(), ekg_claude_arten_werbung(), ekg_claude_arten_anmeldung() );
}

/** Ein offener Vorschlag, ohne inzwischen gelöschte Ziele. null, wenn es ihn nicht gibt oder das zugehörige Plugin fehlt. */
function ekg_claude_vorschlag( int $id ): ?array {
	$p = get_post( $id );
	$d = $p && EKG_CLAUDE_VORSCHLAG === $p->post_type ? get_post_meta( $id, EKG_CLAUDE_DATEN, true ) : null;
	if ( ! is_array( $d ) || ! isset( ekg_claude_arten()[ $d['art'] ] ) ) {
		return null;
	}
	$ziele = array_filter( $d['ziele'], static fn( int $ziel ): bool => 0 === $ziel || get_post( $ziel ), ARRAY_FILTER_USE_KEY );
	return $ziele ? array( 'id' => $id, 'art' => $d['art'], 'ziele' => $ziele, 'autor' => (int) $p->post_author, 'seit' => (int) get_post_timestamp( $p ) ) : null;
}

/** @return array[] offene Vorschläge, auf Wunsch nur einer Art */
function ekg_claude_vorschlaege( string $art = '' ): array {
	$ids = get_posts( array( 'post_type' => EKG_CLAUDE_VORSCHLAG, 'post_status' => 'pending', 'numberposts' => 200, 'orderby' => 'date', 'order' => 'ASC', 'fields' => 'ids' ) );
	return array_values( array_filter( array_map( 'ekg_claude_vorschlag', $ids ), static fn( ?array $v ): bool => $v && ( '' === $art || $art === $v['art'] ) ) );
}

function ekg_claude_darf_uebernehmen( array $v ): bool {
	foreach ( array_keys( $v['ziele'] ) as $ziel ) {
		if ( ! ekg_claude_arten()[ $v['art'] ]['darf']( $ziel ) ) {
			return false;
		}
	}
	return current_user_can( 'publish_posts' );
}

function ekg_claude_vorschlag_titel( array $v ): string {
	$ziel = array_key_first( $v['ziele'] );
	if ( count( $v['ziele'] ) > 1 ) {
		return count( $v['ziele'] ) . ' Bilder';
	}
	return $ziel ? ekg_claude_titel( get_post( $ziel ) ) : (string) $v['ziele'][0]['neu']['name'];
}

function ekg_claude_vorschlag_url( int $id ): string {
	return admin_url( 'admin.php?page=ekg-claude-vorschlag&vorschlag=' . $id );
}

function ekg_claude_wert_text( string $art, string $feld, $wert ): string {
	$zeigen = ekg_claude_arten()[ $art ]['zeigen'] ?? null;
	$text   = $zeigen ? $zeigen( $feld, $wert ) : (string) $wert;
	return '' === $text ? 'leer' : $text;
}

/**
 * Legt einen Vorschlag an. Eigene offene Vorschläge zum selben Ziel gehen darin auf.
 *
 * @param array $neu Nummer => array( Feld => neuer Wert )
 * @return array{0:int, 1:int[]} Nummer des Vorschlags und die Ziele, bei denen sich etwas ändert
 */
function ekg_claude_vorschlagen( string $art, array $neu, string $notiz ): array {
	$a      = ekg_claude_arten()[ $art ];
	$eigene = array();
	foreach ( ekg_claude_vorschlaege( $art ) as $v ) {
		$gemeinsam = array_intersect_key( $v['ziele'], $neu );
		if ( ! $gemeinsam || isset( $neu[0] ) ) {
			continue;
		}
		if ( get_current_user_id() !== $v['autor'] ) {
			throw new EKG_Claude_Fehler( 'Zu [' . array_key_first( $gemeinsam ) . '] gibt es schon einen offenen Vorschlag einer anderen Person. Er muss zuerst freigegeben oder verworfen werden: ' . ekg_claude_vorschlag_url( $v['id'] ) );
		}
		$eigene[] = $v;
		foreach ( $gemeinsam as $ziel => $z ) {
			$neu[ $ziel ] += $z['neu'];
		}
	}
	$ziele = array();
	foreach ( $neu as $ziel => $werte ) {
		$jetzt = $a['lesen']( $ziel );
		$werte = array_filter( $werte, static fn( $wert, string $feld ): bool => $wert !== $jetzt[ $feld ], ARRAY_FILTER_USE_BOTH );
		if ( $werte ) {
			$ziele[ $ziel ] = array( 'alt' => array_intersect_key( $jetzt, $werte ), 'neu' => $werte );
		}
	}
	if ( ! $ziele && ! $eigene ) {
		throw new EKG_Claude_Fehler( 'So steht es schon da, es gibt nichts zu ändern.' );
	}

	$id = 0;
	if ( $ziele ) {
		$id = wp_insert_post( array( 'post_type' => EKG_CLAUDE_VORSCHLAG, 'post_status' => 'pending', 'post_author' => get_current_user_id(), 'post_title' => wp_slash( $a['name'] ) ), true );
		if ( is_wp_error( $id ) ) {
			throw new EKG_Claude_Fehler( 'Speichern ging nicht: ' . $id->get_error_message() );
		}
		update_post_meta( $id, EKG_CLAUDE_DATEN, wp_slash( array( 'art' => $art, 'ziele' => $ziele ) ) );
		update_post_meta( $id, '_ekg_claude', wp_slash( array( 'zeit' => time(), 'notiz' => sanitize_textarea_field( $notiz ) ) ) );
	}
	foreach ( $eigene as $v ) {
		$rest = array_diff_key( $v['ziele'], $neu );
		$rest ? update_post_meta( $v['id'], EKG_CLAUDE_DATEN, wp_slash( array( 'art' => $art, 'ziele' => $rest ) ) ) : wp_delete_post( $v['id'], true );
	}
	if ( $id && ! $eigene ) {
		ekg_claude_vorschlag_mail( ekg_claude_vorschlag( $id ) );
	}
	return array( $id, array_keys( $ziele ) );
}

function ekg_claude_vorschlag_bereiche( array $v ): array {
	$ziel = array_key_first( $v['ziele'] );
	return $ziel && 'bild' !== $v['art'] ? ekg_freigabe_bereiche( $ziel ) : array( EKG_HAUPTBEREICH );
}

/** Mail an die Zuständigen, wie bei allem anderen, was eingereicht wird. */
function ekg_claude_vorschlag_mail( array $v ): void {
	$titel = ekg_claude_arten()[ $v['art'] ]['name'] . ': ' . ekg_claude_vorschlag_titel( $v );
	$text  = sprintf( "%s hat mit Claude etwas zur Freigabe eingereicht. Bis dahin ändert sich nichts.\n\n%s\n\nPrüfen und freigeben:\n%s\n\nAlles, was auf Freigabe wartet:\n%s", get_userdata( $v['autor'] )->display_name, $titel, ekg_claude_vorschlag_url( $v['id'] ), ekg_freigabe_url() );
	foreach ( wp_list_pluck( ekg_freigebende( ekg_claude_vorschlag_bereiche( $v ) ), 'user_email' ) ?: array( get_option( 'admin_email' ) ) as $adresse ) {
		wp_mail( $adresse, 'Zur Freigabe: ' . $titel, $text );
	}
}

/** @throws EKG_Claude_Fehler wenn die Person für den Inhalt nicht zuständig ist */
function ekg_claude_zustaendig( WP_Post $p ): void {
	if ( ! current_user_can( 'edit_post', $p->ID ) && ! ekg_darf_mit_freigabe_aendern( $p->ID ) ) {
		throw new EKG_Claude_Fehler( 'Für diesen Inhalt ist die verbundene Person nicht zuständig. Zuständig ist der Bereich ' . ekg_claude_bereichname( ekg_bereich_von( $p->ID ) ) . '.' );
	}
}

/**
 * Angaben zu einem Inhalt vorschlagen. Was noch nicht online ist, wartet ohnehin auf seine Freigabe, dort stehen sie gleich dabei.
 */
function ekg_claude_dazu( WP_Post $p, string $art, array $werte, string $notiz ): string {
	$a = ekg_claude_arten()[ $art ];
	ekg_claude_zustaendig( $p );
	if ( in_array( $p->post_status, array( 'publish', 'future' ), true ) ) {
		[ $id ] = ekg_claude_vorschlagen( $art, array( $p->ID => $werte ), $notiz );
		return $id ? 'Eingereicht: „' . $a['name'] . '“ zu „' . ekg_claude_titel( $p ) . '“ steht unter „Zur Freigabe“.' . ( isset( $a['danach'] ) ? ' ' . $a['danach'] : '' ) . "\nPrüfen und freigeben: " . ekg_claude_vorschlag_url( $id ) . "\nDer Link braucht eine Anmeldung an der Website."
			: 'Der frühere Vorschlag ist zurückgenommen, es bleibt alles, wie es ist.';
	}
	if ( ekg_claude_offen_im_editor( $p->ID ) ) {
		throw new EKG_Claude_Fehler( 'Der Entwurf ist gerade im Editor geöffnet. Bitte dort speichern und schließen, nach etwa drei Minuten noch einmal versuchen.' );
	}
	$jetzt = $a['lesen']( $p->ID );
	$werte = array_filter( $werte, static fn( $wert, string $feld ): bool => $wert !== $jetzt[ $feld ], ARRAY_FILTER_USE_BOTH );
	if ( ! $werte ) {
		throw new EKG_Claude_Fehler( 'So steht es schon da, es gibt nichts zu ändern.' );
	}
	$fehler = $a['schreiben']( $p->ID, $werte );
	if ( '' !== $fehler ) {
		throw new EKG_Claude_Fehler( $fehler );
	}
	$c = (array) get_post_meta( $p->ID, '_ekg_claude', true );
	$c['dazu'][ $art ] = $a['name'];
	update_post_meta( $p->ID, '_ekg_claude', wp_slash( array_filter( $c ) ) );
	return '„' . $a['name'] . '“ steht jetzt am Inhalt „' . ekg_claude_titel( $p ) . '“ (' . ekg_claude_status( $p ) . ').' . ( isset( $a['danach'] ) ? ' ' . $a['danach'] : '' ) . ekg_claude_links( $p->ID );
}

/** Was zu einem Inhalt vorbereitet ist oder als Vorschlag wartet, für inhalt_lesen. @return string[] */
function ekg_claude_dazu_zeilen( WP_Post $p ): array {
	$z = array();
	if ( ! current_user_can( 'edit_post', $p->ID ) ) {
		return $z;
	}
	foreach ( array( 'push', 'social', 'anmeldung' ) as $art ) {
		$a = ekg_claude_arten()[ $art ] ?? null;
		if ( ! $a || ! in_array( $p->post_type, $a['typen'], true ) ) {
			continue;
		}
		foreach ( $a['lesen']( $p->ID ) as $feld => $wert ) {
			if ( null !== $wert && '' !== $wert ) {
				$z[] = $a['name'] . ', ' . $a['felder'][ $feld ] . ': ' . ekg_claude_wert_text( $art, $feld, $wert );
			}
		}
		foreach ( ekg_claude_vorschlaege( $art ) as $v ) {
			foreach ( $v['ziele'][ $p->ID ]['neu'] ?? array() as $feld => $wert ) {
				$z[] = 'Offener Vorschlag, ' . $a['name'] . ', ' . $a['felder'][ $feld ] . ': ' . ekg_claude_wert_text( $art, $feld, $wert );
			}
		}
	}
	return $z;
}

/* ---------- Zur Freigabe ---------- */

add_filter( 'ekg_freigaben', static function ( array $liste ): array {
	foreach ( ekg_claude_vorschlaege() as $v ) {
		if ( get_current_user_id() !== $v['autor'] && ! ekg_claude_darf_uebernehmen( $v ) ) {
			continue;
		}
		$liste[] = array(
			'id'       => $v['id'],
			'original' => array_key_first( $v['ziele'] ),
			'titel'    => ekg_claude_vorschlag_titel( $v ),
			'art'      => ekg_claude_arten()[ $v['art'] ]['name'],
			'bereich'  => ekg_claude_vorschlag_bereiche( $v )[0],
			'autor'    => $v['autor'],
			'seit'     => $v['seit'],
			'link'     => ekg_claude_vorschlag_url( $v['id'] ),
			'hinweis'  => '',
		);
	}
	return $liste;
}, 5 );

add_filter( 'ekg_hinweistexte', static fn( array $t ): array => $t + array(
	'claude_uebernommen' => 'Freigegeben. Die Angaben sind übernommen.',
	'claude_verworfen'   => 'Verworfen. Es bleibt alles, wie es war.',
) );

/** Die Prüfseite steht nicht im Menü, der Weg dorthin führt über „Zur Freigabe“. */
add_action( 'admin_menu', static function (): void {
	$seite = add_submenu_page( '', 'Vorschlag prüfen', 'Vorschlag prüfen', 'edit_posts', 'ekg-claude-vorschlag', 'ekg_claude_pruefseite' );
	add_action( 'load-' . $seite, static function (): void {
		$GLOBALS['title'] = 'Vorschlag prüfen';
	} );
} );

function ekg_claude_pruefseite(): void {
	$v = ekg_claude_vorschlag( (int) ( $_GET['vorschlag'] ?? 0 ) );
	echo '<div class="wrap">';
	if ( ! $v || ( get_current_user_id() !== $v['autor'] && ! ekg_claude_darf_uebernehmen( $v ) ) ) {
		echo '<h1>Zur Freigabe</h1><p>Diesen Vorschlag gibt es nicht mehr, oder Sie sind dafür nicht zuständig. Vielleicht hat ihn schon jemand freigegeben.</p><p><a class="button" href="' . esc_url( ekg_freigabe_url() ) . '">Zur Liste</a></p></div>';
		return;
	}
	$a     = ekg_claude_arten()[ $v['art'] ];
	$notiz = (string) ( get_post_meta( $v['id'], '_ekg_claude', true )['notiz'] ?? '' );
	$wer   = get_userdata( $v['autor'] );
	echo '<h1>' . esc_html( $a['name'] . ': ' . ekg_claude_vorschlag_titel( $v ) ) . '</h1>';
	$fehler = get_transient( 'ekg_claude_fehler_' . get_current_user_id() );
	if ( $fehler ) {
		delete_transient( 'ekg_claude_fehler_' . get_current_user_id() );
		echo '<div class="notice notice-error"><p>' . esc_html( $fehler ) . '</p></div>';
	}
	echo '<p>Mit Claude verfasst, eingereicht' . esc_html( ( $wer ? ' von ' . $wer->display_name : '' ) . ' am ' . ekg_zeitpunkt( $v['seit'] ) ) . '. Bis zur Freigabe ändert sich nichts.</p>';
	if ( '' !== $notiz ) {
		echo '<p><strong>Notiz:</strong> ' . nl2br( esc_html( $notiz ) ) . '</p>';
	}
	$zelle = static fn( string $feld, $wert ): string => nl2br( esc_html( ekg_claude_wert_text( $v['art'], $feld, $wert ) ) );
	foreach ( $v['ziele'] as $ziel => $z ) {
		$jetzt = $a['lesen']( $ziel );
		if ( $ziel ) {
			$link = get_edit_post_link( $ziel );
			echo '<h2>' . ( $link ? '<a href="' . esc_url( $link ) . '">' . esc_html( ekg_claude_titel( get_post( $ziel ) ) ) . '</a>' : esc_html( ekg_claude_titel( get_post( $ziel ) ) ) ) . '</h2>';
			echo wp_get_attachment_image( 'bild' === $v['art'] ? $ziel : 0, 'thumbnail', false, array( 'style' => 'max-width:120px;height:auto' ) );
		}
		echo '<table class="widefat striped" style="max-width:70rem;margin-top:.5rem"><thead><tr><th scope="col" style="width:16%">Angabe</th><th scope="col" style="width:42%">Bisher</th><th scope="col">Neu</th></tr></thead><tbody>';
		foreach ( $z['neu'] as $feld => $wert ) {
			echo '<tr><th scope="row">' . esc_html( $a['felder'][ $feld ] ) . ( $jetzt[ $feld ] !== $z['alt'][ $feld ] ? '<br><em>inzwischen geändert</em>' : '' ) . '</th><td>' . $zelle( $feld, $jetzt[ $feld ] ) . '</td><td>' . $zelle( $feld, $wert ) . '</td></tr>'; // phpcs:ignore WordPress.Security.EscapeOutput
		}
		echo '</tbody></table>';
	}
	if ( ekg_claude_darf_uebernehmen( $v ) ) {
		echo isset( $a['danach'] ) ? '<p>' . esc_html( $a['danach'] ) . '</p>' : '';
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" style="margin-top:2rem"><input type="hidden" name="action" value="ekg_claude_vorschlag"><input type="hidden" name="vorschlag" value="' . (int) $v['id'] . '">';
		wp_nonce_field( 'ekg_claude_vorschlag_' . $v['id'] );
		echo '<p><button class="button button-primary button-hero" name="tun" value="freigeben">Freigeben und übernehmen</button> <button class="button button-hero" name="tun" value="verwerfen">Verwerfen</button></p></form>';
	}
	echo '</div>';
}

/** Übernimmt einen Vorschlag. Bei einem Fehler bleibt er stehen. @return string Fehlertext oder '' */
function ekg_claude_vorschlag_uebernehmen( array $v ): string {
	foreach ( $v['ziele'] as $ziel => $z ) {
		$fehler = ekg_claude_arten()[ $v['art'] ]['schreiben']( $ziel, $z['neu'] );
		if ( '' !== $fehler ) {
			return $fehler;
		}
	}
	wp_delete_post( $v['id'], true );
	do_action( 'ekg_anzeige_geaendert' );
	return '';
}

add_action( 'admin_post_ekg_claude_vorschlag', static function (): void {
	$id = (int) ( $_POST['vorschlag'] ?? 0 );
	check_admin_referer( 'ekg_claude_vorschlag_' . $id );
	$v = ekg_claude_vorschlag( $id );
	if ( ! $v ) {
		wp_safe_redirect( ekg_claude_vorschlag_url( $id ) );   // schon erledigt, die Seite erklärt es
		exit;
	}
	if ( ! ekg_claude_darf_uebernehmen( $v ) ) {
		wp_die( 'Keine Berechtigung.' );
	}
	$titel     = ekg_claude_arten()[ $v['art'] ]['name'] . ': ' . ekg_claude_vorschlag_titel( $v );
	$freigeben = 'freigeben' === ( $_POST['tun'] ?? '' );
	if ( $freigeben ) {
		$fehler = ekg_claude_vorschlag_uebernehmen( $v );
		if ( '' !== $fehler ) {
			set_transient( 'ekg_claude_fehler_' . get_current_user_id(), $fehler, 5 * MINUTE_IN_SECONDS );
			wp_safe_redirect( ekg_claude_vorschlag_url( $id ) );
			exit;
		}
	} else {
		wp_delete_post( $id, true );
	}
	$autor = get_current_user_id() === $v['autor'] ? null : get_userdata( $v['autor'] );
	if ( $autor ) {
		wp_mail( $autor->user_email, ( $freigeben ? 'Freigegeben: ' : 'Nicht übernommen: ' ) . $titel, $freigeben ? "Ihr Vorschlag ist freigegeben und übernommen.\n\n" . $titel : "Ihr Vorschlag wurde nicht übernommen.\n\n" . $titel . "\n\nGeprüft von " . wp_get_current_user()->display_name . '.' );
	}
	ekg_zurueck( 'ekg-freigabe', $freigeben ? 'claude_uebernommen' : 'claude_verworfen' );
} );
