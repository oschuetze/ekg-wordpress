<?php
/**
 * Zusammenfassung einer Predigt: Untertitel holen, von der KI zusammenfassen lassen, zwei Bilder erzeugen, per Mail prüfen lassen.
 *
 * Ablauf je Video im Feld „ekg_predigt_stand“:
 * untertitel > texte > punkte > bilder > mail > wartet > frei (oder abgelehnt).
 * Jeder Schritt läuft für sich im Hintergrund, denn beim Webhoster endet ein Aufruf nach 60 Sekunden. Öffentlich wird erst etwas mit „frei“:
 * Dann steht die Zusammenfassung im Auszug des Videos. Alles andere liegt im Feld „ekg_predigt“.
 */
defined( 'ABSPATH' ) || exit;

const EKG_PREDIGT_SCHRITTE = array( 'untertitel', 'texte', 'punkte', 'bilder', 'mail' );
const EKG_PREDIGT_TAGE     = 60;   // so lange gilt der Link in der Mail

function ekg_predigt_optionen(): array {
	return (array) get_option( 'ekg_predigt', array() ) + array( 'automatisch' => false, 'seit' => 0, 'ersatz' => '', 'adressen' => array() );
}

function ekg_predigt( int $video ): array {
	return (array) ( get_post_meta( $video, 'ekg_predigt', true ) ?: array() ) + array(
		'stand' => '', 'seit' => 0, 'zusammenfassung' => '', 'punkte' => array(), 'instagram' => '', 'ideen' => array(), 'bilder' => array(), 'karten' => array(),
		'wahl' => '', 'versuche' => 0, 'naechster' => 0, 'fehler' => '', 'halt' => false, 'empfaenger' => '', 'gesendet' => 0, 'schluessel' => '', 'bis' => 0, 'frei_am' => 0, 'frei_von' => '', 'social' => 0,
	);
}

function ekg_predigt_setzen( int $video, array $neu ): array {
	$p = $neu + ekg_predigt( $video );
	update_post_meta( $video, 'ekg_predigt', wp_slash( $p ) );
	update_post_meta( $video, 'ekg_predigt_stand', $p['stand'] );
	return $p;
}

/** Videos in einem bestimmten Stand, neueste zuerst. @return int[] */
function ekg_predigt_videos( array $staende ): array {
	return get_posts( array( 'post_type' => 'ekg_video', 'post_status' => 'any', 'numberposts' => 200, 'fields' => 'ids', 'meta_query' => array( array( 'key' => 'ekg_predigt_stand', 'value' => $staende, 'compare' => 'IN' ) ) ) );
}

function ekg_video_titel( int $video ): string {
	return html_entity_decode( (string) get_post_field( 'post_title', $video, 'raw' ), ENT_QUOTES | ENT_HTML5, 'UTF-8' );
}

/** Bibelstelle und Thema aus dem Videotitel, z. B. „Predigt 14.05.2026 - 1. Könige 8,22-28 - Das Staunen“. Die Untertitel enthalten dabei Hörfehler. @return array{stelle:string, thema:string} */
function ekg_predigt_titel( string $titel ): array {
	$aus = array( 'stelle' => '', 'thema' => '' );
	foreach ( preg_split( '/\s+[-–—|]\s+|:\s+/u', $titel ) as $teil ) {
		$teil = trim( $teil, " \t.„“\"" );
		if ( '' === $teil || preg_match( '/^(\p{L}*predigt|\p{L}*gottesdienst|livestream)\b/iu', $teil ) || ekg_video_datum( $teil )[0] ) {
			continue;
		}
		if ( ! $aus['stelle'] && preg_match( '/^(?:[1-5]\.?\s?)?\p{Lu}\p{Ll}+(?:\s\p{L}+){0,2}\s\d{1,3}(?:\s?[,.:]\s?\d.*)?$/u', $teil ) ) {
			$aus['stelle'] = preg_replace( '/,\s+(?=\d)/', ',', $teil );
		} elseif ( ! $aus['thema'] ) {
			$aus['thema'] = $teil;
		}
	}
	return $aus;
}

/* ---------- Wer hat gepredigt? ---------- */

/** Name zum Vergleichen: ohne Titel, Groß- und Kleinschreibung und doppelte Leerzeichen. */
function ekg_name_schluessel( string $name ): string {
	$name = preg_replace( '/\b(pfarrerin|pfarrer|pfr|pfrin|pfarrvikarin|pfarrvikar|vikarin|vikar|dekanin|dekan|prälatin|prälat|prädikantin|prädikant|diakonin|diakon|prof|dr|i\. ?r)\b\.?/iu', ' ', $name );
	return trim( preg_replace( '/[\s,.]+/u', ' ', mb_strtolower( $name ) ) );
}

/** Mailadresse zu einem Namen: eigene Liste, dann Personen, dann Konten, die Inhalte bearbeiten. Leer, wenn es keine oder mehrere verschiedene gibt. */
function ekg_predigt_adresse( string $name ): string {
	$gesucht = ekg_name_schluessel( $name );
	if ( '' === $gesucht ) {
		return '';
	}
	$eindeutig = static function ( array $adressen ): string {
		$adressen = array_unique( array_filter( array_map( static fn( $a ) => strtolower( (string) is_email( $a ) ), $adressen ) ) );
		return 1 === count( $adressen ) ? reset( $adressen ) : '';
	};
	$treffer = array();
	foreach ( ekg_predigt_optionen()['adressen'] as $n => $mail ) {
		if ( ekg_name_schluessel( (string) $n ) === $gesucht ) {
			$treffer[] = $mail;
		}
	}
	if ( $treffer ) {
		return $eindeutig( $treffer );
	}
	foreach ( get_posts( array( 'post_type' => 'person', 'post_status' => array( 'publish', 'private', 'draft' ), 'numberposts' => -1 ) ) as $p ) {
		if ( ekg_name_schluessel( html_entity_decode( $p->post_title, ENT_QUOTES | ENT_HTML5, 'UTF-8' ) ) === $gesucht ) {
			$treffer[] = get_post_meta( $p->ID, 'ekg_mail', true );
		}
	}
	if ( array_filter( $treffer ) ) {
		return $eindeutig( $treffer );
	}
	foreach ( get_users( array( 'capability' => 'edit_posts' ) ) as $u ) {
		if ( in_array( $gesucht, array( ekg_name_schluessel( $u->display_name ), ekg_name_schluessel( $u->first_name . ' ' . $u->last_name ) ), true ) ) {
			$treffer[] = $u->user_email;
		}
	}
	return $eindeutig( $treffer );
}

/** Name aus dem zugeordneten Gottesdienst, auch wenn er auf der Website verborgen ist. */
function ekg_predigt_prediger( int $video ): string {
	$termin = in_array( get_post_meta( $video, 'ekg_zuordnung', true ), array( 'auto', 'hand' ), true ) ? (int) get_post_meta( $video, 'ekg_termin', true ) : 0;
	return $termin ? trim( (string) get_post_meta( $termin, 'ekg_prediger', true ) ) : '';
}

/** @return array{an: string[], ersatz: bool, name: string} */
function ekg_predigt_empfaenger( int $video ): array {
	$name = ekg_predigt_prediger( $video );
	$an   = array();
	foreach ( preg_split( '/\s+und\s+|\s*[;&\/]\s*/u', $name, -1, PREG_SPLIT_NO_EMPTY ) as $n ) {
		$mail = ekg_predigt_adresse( $n );
		if ( ! $mail ) {
			$an = array();   // Fehlt eine Adresse, soll der Ersatzkontakt es wissen.
			break;
		}
		$an[] = $mail;
	}
	$ersatz = is_email( ekg_predigt_optionen()['ersatz'] );
	return $an ? array( 'an' => array_unique( $an ), 'ersatz' => false, 'name' => $name ) : array( 'an' => $ersatz ? array( $ersatz ) : array(), 'ersatz' => true, 'name' => $name );
}

/* ---------- Beginn ---------- */

/** Soll zu diesem neuen Video von selbst eine Zusammenfassung entstehen? */
function ekg_predigt_passt( WP_Post $v ): bool {
	return (bool) preg_match( '/predigt|gottesdienst/iu', $v->post_title ) || in_array( get_post_meta( $v->ID, 'ekg_zuordnung', true ), array( 'auto', 'hand' ), true );
}

function ekg_predigt_beginnen( int $video ): void {
	$da = (string) get_post_meta( $video, 'ekg_transkript', true );
	$social = ekg_predigt( $video )['social'];
	ekg_predigt_dateien_loeschen( $video );
	ekg_predigt_setzen( $video, array( 'social' => $social && get_post( $social ) ? $social : 0, 'stand' => $da ? 'texte' : 'untertitel', 'seit' => time(), 'bilder' => array(), 'karten' => array(), 'wahl' => '', 'versuche' => 0, 'naechster' => 0, 'fehler' => '', 'halt' => false, 'schluessel' => '', 'gesendet' => 0 ) );
}

/** Nach jedem Abruf: neue Videos aufnehmen und den Hintergrundlauf anstoßen. Ältere Videos nur auf Knopfdruck. */
add_action( 'ekg_youtube_abruf', static function (): void {
	$o = ekg_predigt_optionen();
	if ( $o['automatisch'] && $o['seit'] && ekg_ki_bereit() ) {
		foreach ( get_posts( array( 'post_type' => 'ekg_video', 'numberposts' => 20, 'date_query' => array( array( 'column' => 'post_date_gmt', 'after' => gmdate( 'Y-m-d H:i:s', max( $o['seit'], time() - 30 * DAY_IN_SECONDS ) ) ) ), 'meta_query' => array( array( 'key' => 'ekg_predigt_stand', 'compare' => 'NOT EXISTS' ) ) ) ) as $v ) {
			if ( ekg_predigt_passt( $v ) ) {
				ekg_predigt_beginnen( $v->ID );
			}
		}
	}
	if ( ekg_predigt_faellig() ) {
		ekg_predigt_anstossen();
	}
}, 20 );

function ekg_predigt_anstossen(): void {
	if ( ! wp_next_scheduled( 'ekg_predigt_weiter' ) ) {
		wp_schedule_single_event( time(), 'ekg_predigt_weiter' );
	}
}

/** Nächstes Video, bei dem ein Schritt ansteht. Ohne Anmeldung bei Google wartet es auf eine Untertiteldatei. */
function ekg_predigt_faellig(): int {
	foreach ( ekg_predigt_videos( EKG_PREDIGT_SCHRITTE ) as $id ) {
		$p = ekg_predigt( $id );
		if ( ! $p['halt'] && $p['naechster'] <= time() && ( 'untertitel' !== $p['stand'] || ekg_google_verbunden() ) ) {
			return $id;
		}
	}
	return 0;
}

/* ---------- Hintergrundlauf ---------- */

add_action( 'ekg_predigt_weiter', 'ekg_predigt_arbeiten' );

/** Ein Schritt dauert höchstens 45 Sekunden. Nach 10 Sekunden beginnt deshalb kein neuer mehr, der nächste Lauf macht weiter. */
function ekg_predigt_arbeiten(): void {
	$beginn = time();
	if ( ! add_option( 'ekg_predigt_sperre', $beginn, '', false ) ) {
		if ( (int) get_option( 'ekg_predigt_sperre' ) > $beginn - 5 * MINUTE_IN_SECONDS ) {
			return;
		}
		update_option( 'ekg_predigt_sperre', $beginn, false );   // ein abgebrochener Lauf hat sie nicht gelöst
	}
	ignore_user_abort( true );
	do {
		$video = ekg_predigt_faellig();
		if ( ! $video ) {
			break;
		}
		$p = ekg_predigt( $video );
		if ( $p['versuche'] >= 7 && 'untertitel' !== $p['stand'] ) {
			ekg_predigt_setzen( $video, array( 'halt' => true, 'fehler' => $p['fehler'] ?: 'Der Webhoster hat den Vorgang mehrmals abgebrochen.' ) );
			continue;
		}
		// Zählt schon vor dem Schritt: Bricht der Webhoster ihn ab, wiederholt er sich nicht endlos.
		ekg_predigt_setzen( $video, array( 'versuche' => $p['versuche'] + 1, 'naechster' => time() + 5 * MINUTE_IN_SECONDS ) );
		$ergebnis = ekg_predigt_schritt( $video, $p );
		if ( is_wp_error( $ergebnis ) ) {
			ekg_predigt_verschieben( $video, $p, $ergebnis );
		} else {
			ekg_predigt_setzen( $video, $ergebnis + array( 'versuche' => 0, 'naechster' => 0, 'fehler' => '' ) );
		}
	} while ( time() - $beginn < 10 );
	delete_option( 'ekg_predigt_sperre' );
	if ( ekg_predigt_faellig() ) {
		ekg_predigt_anstossen();
	}
}

/** Nach einem Fehler später noch einmal, nach dem siebten Mal (bei Untertiteln nach zehn Tagen) erst wieder auf Knopfdruck. */
function ekg_predigt_verschieben( int $video, array $p, WP_Error $fehler ): void {
	$n    = $p['versuche'] + 1;
	$art  = $fehler->get_error_code();
	$neu  = array( 'versuche' => $n, 'fehler' => $fehler->get_error_message() );
	if ( 'ekg_ki_kontingent' === $art ) {   // zählt nicht als Fehlversuch, neues Kontingent um 0 Uhr Weltzeit
		$neu['versuche']  = $p['versuche'];
		$neu['naechster'] = strtotime( 'tomorrow 00:10 UTC' );
	} elseif ( 'ekg_keine_untertitel' === $art ) {
		$neu['naechster'] = time() + min( 24, 2 ** min( 5, $n - 1 ) ) * HOUR_IN_SECONDS;
		$neu['halt']      = $p['seit'] < time() - 10 * DAY_IN_SECONDS;
	} else {
		$minuten          = array( 1 => 5, 30, 120, 360, 720, 1440 );
		$neu['naechster'] = time() + ( $minuten[ $n ] ?? 1440 ) * MINUTE_IN_SECONDS;
		$neu['halt']      = 'untertitel' === $p['stand'] ? $p['seit'] < time() - 10 * DAY_IN_SECONDS : $n >= 7;
	}
	ekg_predigt_setzen( $video, $neu );
}

/** @return array|WP_Error neue Angaben mit dem nächsten Stand */
function ekg_predigt_schritt( int $video, array $p ) {
	switch ( $p['stand'] ) {
		case 'untertitel':
			$text = ekg_untertitel_holen( (string) get_post_meta( $video, 'ekg_yt_id', true ) );
			if ( is_wp_error( $text ) ) {
				return $text;
			}
			if ( ! $text ) {
				return new WP_Error( 'ekg_keine_untertitel', 'YouTube hat noch keine deutschen Untertitel zu diesem Video. Die Website sieht regelmäßig nach.' );
			}
			update_post_meta( $video, 'ekg_transkript', wp_slash( $text ) );
			return array( 'stand' => 'texte' );
		case 'texte':
			$d = ekg_ki_json( EKG_PREDIGT_VORGABE, ekg_predigt_eingabe( $video ), $p['versuche'] > 1 ? EKG_KI_ORDNEN : EKG_KI_TEXT );   // klappt es zweimal nicht, versucht es das andere Modell
			if ( is_wp_error( $d ) ) {
				return $d;
			}
			$text = ekg_predigt_absatz( $d['zusammenfassung'] ?? '' );
			if ( mb_strlen( $text ) < 100 ) {
				return new WP_Error( 'ekg_ki_antwort', 'Die KI hat keine brauchbare Zusammenfassung geliefert.' );
			}
			return array(
				'stand'           => 'punkte',
				'zusammenfassung' => $text,
				'instagram'       => ekg_predigt_absatz( $d['instagram'] ?? '' ),
				'ideen'           => array_slice( array_values( array_filter( array_map( static fn( $i ) => is_string( $i ) ? mb_substr( sanitize_text_field( $i ), 0, 400 ) : '', (array) ( $d['bildideen_englisch'] ?? array() ) ) ) ), 0, 2 ),
			);
		case 'punkte':
			$d = ekg_ki_json( EKG_PREDIGT_PUNKTE, ekg_predigt_eingabe( $video ), EKG_KI_ORDNEN, 0.1 );
			if ( is_wp_error( $d ) && ( 'ekg_ki_antwort' !== $d->get_error_code() || $p['versuche'] < 2 ) ) {
				return $d;
			}
			// Findet die KI nichts, trägt die Predigerin oder der Prediger die Punkte selbst ein.
			$punkte = is_wp_error( $d ) ? array() : array_column( array_filter( (array) ( $d['punkte'] ?? array() ), 'is_array' ), 'ueberschrift' );
			return array( 'stand' => ekg_predigt_bild_moeglich() && ! $p['social'] ? 'bilder' : 'mail', 'punkte' => ekg_predigt_punkte( $punkte ) );
		case 'bilder':
			return ekg_predigt_bild_schritt( $video, $p );
		case 'mail':
			return ekg_predigt_mail( $video );
	}
	return new WP_Error( 'ekg_predigt', 'Unbekannter Stand.' );
}

function ekg_predigt_absatz( $text ): string {
	return is_string( $text ) ? trim( sanitize_textarea_field( $text ) ) : '';
}

/** @return string[] höchstens fünf kurze Überschriften */
function ekg_predigt_punkte( array $punkte ): array {
	$punkte = array_map( static fn( $t ) => is_string( $t ) ? mb_substr( trim( sanitize_text_field( $t ), " \t\"„“." ), 0, 80 ) : '', $punkte );
	return array_slice( array_values( array_filter( $punkte, 'strlen' ) ), 0, 5 );
}

function ekg_predigt_eingabe( int $video ): string {
	return 'Videotitel: ' . ekg_video_titel( $video ) . "\n\nUntertitel:\n" . mb_substr( (string) get_post_meta( $video, 'ekg_transkript', true ), 0, 150000 );
}

const EKG_PREDIGT_VORGABE = <<<'TEXT'
Du hilfst einer evangelischen Kirchengemeinde. Du bekommst den Titel eines Predigtvideos und die automatisch erzeugten Untertitel mit Zeitmarken. Sie enthalten Hörfehler.
Regeln:
- Bibelstelle und Titel stehen im Videotitel. Übernimm sie nicht aus den Untertiteln.
- Arbeite nur mit der Predigt, nicht mit Lesung, Begrüßung, Hinweisen, Liedern oder Gebeten.
- Nenne keine Namen von Gemeindemitgliedern. Erfinde nichts.
- Die Zusammenfassung richtet sich an Menschen, die nicht dabei waren. Schreibe direkt über den Inhalt, in kurzen, warmen Sätzen und in der Wir-Form. Schreibe nicht über „die Predigt“ oder „den Prediger“. Nimm ein anschauliches Beispiel aus der Predigt auf. Keine Fachsprache. Prüfe Rechtschreibung und Grammatik.
Antworte nur mit einem JSON-Objekt:
{"zusammenfassung":"80 bis 110 Wörter","instagram":"höchstens 50 Wörter, beginnt mit einem Bild oder einer Frage aus der Predigt, lädt zum Ansehen ein, höchstens 2 Hashtags","bildideen_englisch":["one sentence, one concrete calm scene mentioned in the sermon, no people, no text","a second, clearly different scene, no people, no text"]}
TEXT;

/** Eigene Anfrage: Zusammen mit der Zusammenfassung zählte die KI im Test oft Einleitung oder Unterpunkte mit. */
const EKG_PREDIGT_PUNKTE = <<<'TEXT'
Du bekommst die automatisch erzeugten Untertitel einer Predigt. Finde ihre Hauptgliederung.
Prediger kündigen ihre Hauptpunkte hörbar an, zum Beispiel: "das Erste", "im ersten Punkt für heute", "das Zweite", "das Dritte und Letzte". Direkt vor oder nach der Ankündigung steht die Überschrift, oft zweimal gesagt.
Vorgehen: Suche für jede Ordnungszahl die Stelle, an der ein neuer Hauptpunkt der ganzen Predigt beginnt. Aufzählungen innerhalb eines Punktes ("zwei Dinge sind nicht hilfreich: das erste ist ..., das zweite ist ...") sind KEINE Hauptpunkte. Meist sind es genau drei Hauptpunkte.
Gib die Überschrift in den Worten des Predigers wieder, mit richtiger Groß- und Kleinschreibung, höchstens 7 Wörter.
Antworte nur mit JSON: {"punkte":[{"zitat":"wörtliche Stelle mit der Ankündigung","zeit":"MM:SS","ueberschrift":""}]}
TEXT;

/* ---------- Mail ---------- */

function ekg_predigt_link( int $video, string $schluessel ): string {
	return add_query_arg( 'predigt-pruefen', $video . '-' . $schluessel, home_url( '/' ) );
}

/** @return array|WP_Error */
function ekg_predigt_mail( int $video ) {
	$e = ekg_predigt_empfaenger( $video );
	if ( ! $e['an'] ) {
		return new WP_Error( 'ekg_predigt_mail', 'Es gibt keine Mailadresse: Zu ' . ( $e['name'] ? '„' . $e['name'] . '“' : 'diesem Video' ) . ' ist keine hinterlegt und es fehlt ein Ersatzkontakt (Gemeinde > YouTube).' );
	}
	$p          = ekg_predigt( $video );
	$schluessel = bin2hex( random_bytes( 20 ) );
	$link       = ekg_predigt_link( $video, $schluessel );
	$titel      = ekg_video_titel( $video );
	$absatz     = static fn( string $t ): string => '<p style="margin:0 0 16px">' . $t . '</p>';
	$html       = $absatz( 'Guten Tag,' );
	if ( $e['ersatz'] ) {
		$html .= $absatz( $e['name'] ? 'gepredigt hat laut Kalender <strong>' . esc_html( $e['name'] ) . '</strong>. Dazu ist keine Mailadresse hinterlegt, deshalb geht diese Mail an Sie. Bitte prüfen Sie selbst oder leiten Sie die Mail weiter.' : 'bei diesem Video ist nicht eingetragen, wer gepredigt hat. Deshalb geht diese Mail an Sie. Bitte prüfen Sie selbst oder leiten Sie die Mail weiter.' );
	}
	$html .= $absatz( ( $e['ersatz'] ? 'Zum' : 'zum' ) . ' Video <strong>' . esc_html( $titel ) . '</strong> hat die Website mit KI eine Zusammenfassung' . ( $p['bilder'] ? ', die Hauptpunkte und ' . ( 1 === count( $p['bilder'] ) ? 'ein Bild' : 'zwei Bilder' ) : ' und die Hauptpunkte' ) . ' vorbereitet. <strong>Veröffentlicht wird erst etwas, wenn Sie es freigeben.</strong>' );
	$html .= $absatz( '<a href="' . esc_url( ekg_video_adresse( $video ) ) . '" style="color:#8d197c">Video auf unserer Website ansehen</a>' );
	$html .= '<p style="margin:0 0 24px"><a href="' . esc_url( $link ) . '" style="display:inline-block;padding:12px 22px;background:#8d197c;color:#ffffff;font-weight:bold;text-decoration:none">Prüfen und freigeben</a></p>';
	$html .= '<h2 style="margin:0 0 8px;font-size:19px;color:#591855">Zusammenfassung</h2>' . $absatz( nl2br( esc_html( $p['zusammenfassung'] ) ) );
	$html .= '<h2 style="margin:0 0 8px;font-size:19px;color:#591855">Hauptpunkte</h2>' . ( $p['punkte'] ? '<ol style="margin:0 0 16px;padding-left:22px"><li>' . implode( '</li><li>', array_map( 'esc_html', $p['punkte'] ) ) . '</li></ol>' : $absatz( 'Die KI hat keine erkannt. Bitte beim Prüfen eintragen.' ) );
	$anhang = array();
	$klein  = array();
	foreach ( array_keys( $p['bilder'] ) as $nr ) {
		$datei = ekg_predigt_verkleinert( ekg_predigt_datei( $p['karten'][ $nr ] ?? $p['bilder'][ $nr ] ) );
		if ( $datei ) {
			$klein[]                    = $datei;
			$anhang[ 'predigt-' . $nr ] = $datei;
		}
	}
	if ( $anhang ) {
		$html .= '<h2 style="margin:0 0 8px;font-size:19px;color:#591855">Bilder für Social Media</h2><table role="presentation" cellpadding="0" cellspacing="0" style="margin:0 0 16px"><tr>';
		foreach ( array_keys( $anhang ) as $i => $cid ) {
			$html .= '<td style="padding-right:12px;vertical-align:top"><img src="cid:' . $cid . '" width="250" alt="Bild ' . ( $i + 1 ) . '" style="display:block;width:100%;max-width:250px;height:auto"><br>Bild ' . ( $i + 1 ) . '</td>';
		}
		$html .= '</tr></table>';
	}
	$html .= $absatz( 'Auf der Seite wählen Sie ein Bild und können alle Texte ändern. Der Link gilt ' . EKG_PREDIGT_TAGE . ' Tage und ohne Anmeldung, bitte geben Sie ihn nur an Personen weiter, die freigeben sollen.' );
	// Erst speichern, dann senden: Der Link muss gelten, sobald die Mail ankommt.
	ekg_predigt_setzen( $video, array( 'schluessel' => hash( 'sha256', $schluessel ), 'bis' => time() + EKG_PREDIGT_TAGE * DAY_IN_SECONDS ) );
	$ok = wp_mail( $e['an'], 'Bitte prüfen: Zusammenfassung zu „' . $titel . '“', $html, array( 'Content-Type: text/html; charset=UTF-8' ), array(), $anhang );
	array_map( 'wp_delete_file', $klein );
	return $ok ? array( 'stand' => 'wartet', 'gesendet' => time(), 'empfaenger' => $e['ersatz'] ? 'Ersatzkontakt' : $e['name'] ) : new WP_Error( 'ekg_predigt_mail', 'Die Mail ließ sich nicht senden. Bitte unter Gemeinde > Formulare & Mail den Versand testen.' );
}

/* ---------- Anzeige auf der Website ---------- */

/** Zusammenfassung und, nur für Angemeldete, das Transkript zum Aufklappen. $offen: Zusammenfassung gleich zeigen, sonst zum Aufklappen. */
function ekg_predigt_html( WP_Post $v, bool $offen ): string {
	$html = '';
	if ( 'frei' === get_post_meta( $v->ID, 'ekg_predigt_stand', true ) && '' !== trim( $v->post_excerpt ) ) {
		$text = wpautop( esc_html( $v->post_excerpt ) ) . '<p class="klein">Mit KI zusammengefasst und vor der Veröffentlichung geprüft.</p>';
		$html = $offen ? '<div class="ekg-predigt">' . $text . '</div>' : '<details class="ekg-predigt"><summary>Zusammenfassung<span class="sr-only"> zu ' . esc_html( $v->post_title ) . '</span></summary>' . $text . '</details>';
	}
	if ( is_user_logged_in() && metadata_exists( 'post', $v->ID, 'ekg_transkript' ) ) {
		$url   = add_query_arg( array( 'action' => 'ekg_transkript', 'video' => $v->ID ), admin_url( 'admin-ajax.php' ) );
		$html .= '<details class="ekg-transkript" data-url="' . esc_url( $url ) . '"><summary>Transkript, nur für Angemeldete<span class="sr-only">: ' . esc_html( $v->post_title ) . '</span></summary><div aria-live="polite"><p><a href="' . esc_url( $url ) . '">Transkript öffnen</a></p></div></details>';
	}
	return $html;
}

add_action( 'before_delete_post', static function ( int $id ): void {
	if ( 'ekg_video' === get_post_type( $id ) ) {
		ekg_predigt_dateien_loeschen( $id );
	}
} );
