<?php
/**
 * KI-Hilfen im Editor: Das offizielle WordPress-Plugin „AI“ schlägt Titel, Auszug und Zusammenfassung vor und benutzt dafür den Zugang aus Gemeinde > KI-Zugang.
 *
 * Hier steht nur die Verbindung. Ohne das Plugin „AI“ ändert sich im Editor nichts. Welche Hilfen es gibt und wer sie benutzt, steht unter Einstellungen > AI.
 * Anders als sonst laufen diese Aufrufe nicht im Hintergrund, sondern wenn jemand im Editor auf den Knopf drückt und auf die Antwort wartet.
 */
defined( 'ABSPATH' ) || exit;

add_action( 'init', static function (): void {
	if ( ! class_exists( WordPress\AiClient\AiClient::class ) ) {
		return;
	}
	require_once EKG_KERN_DIR . 'includes/class-ki-anbieter.php';
	$verzeichnis = WordPress\AiClient\AiClient::defaultRegistry();
	if ( ! $verzeichnis->hasProvider( EKG_KI_Anbieter::class ) ) {
		$verzeichnis->registerProvider( EKG_KI_Anbieter::class );
	}
}, 5 );   // vor den Konnektoren von WordPress (15)

/** Das Plugin sucht sonst nach einem Schlüssel in seinen eigenen Einstellungen. */
add_filter( 'wpai_has_ai_credentials', static fn( $da ): bool => $da || ekg_ki_bereit() );

/** Sonst zeigt der Kasten „KI-Status“ auf dem Dashboard ein rotes Kreuz, weil der Anbieter keinen eigenen Schlüssel hat. */
add_filter( 'wpai_is_ekg-cloudflare_connector_configured', static fn(): bool => ekg_ki_bereit() );

add_filter( 'wpai_preferred_text_models', static function ( $modelle ): array {
	$modelle = (array) $modelle;
	return ekg_ki_bereit() ? array_merge( array( array( 'ekg-cloudflare', EKG_KI_TEXT ) ), $modelle ) : $modelle;
} );

/** Die Vorgaben des Plugins sind englisch und für Blogs gedacht. */
add_filter( 'wpai_system_instruction', static function ( $vorgabe, $name ): string {
	$vorgabe = (string) $vorgabe;
	$extra   = array(
		'ai/title-generation'   => 'Der Titel ist kurz und sachlich, höchstens 60 Zeichen, in normaler deutscher Groß- und Kleinschreibung, ohne Doppelpunkt-Floskeln und ohne Ausrufezeichen.',
		'ai/excerpt-generation' => 'Der Auszug hat ein bis zwei kurze Sätze, zusammen höchstens 30 Wörter. Diese Länge gilt statt der oben genannten. Steht ein Datum oder eine Frist im Text, gehört das hinein.',
		'ai/summarization'      => 'Bei einem kurzen Text reichen ein bis zwei Sätze.',
	);
	return isset( $extra[ $name ] ) ? $vorgabe . "\n\nDiese Regeln gehen vor: Der Text erscheint auf der Website einer evangelischen Kirchengemeinde. Schreibe einfaches, freundliches Deutsch und sprich Leserinnen und Leser mit „Sie“ an, außer der Text duzt. Keine Werbesprache, kein Gendern mit Sonderzeichen, außer der Text tut es. Erfinde nichts: Namen, Zahlen, Tage, Uhrzeiten und Orte nur genau so, wie sie im Text stehen. " . $extra[ $name ] : $vorgabe;
}, 10, 2 );

/** Der Name der schreibenden Person geht die KI nichts an. */
add_filter( 'wpai_get_post_details', static function ( $angaben ) {
	if ( is_array( $angaben ) ) {
		unset( $angaben['author'] );
	}
	return $angaben;
} );

/** „Zusammenfassung erstellen“ für ganze Listen schreibt ungeprüft in veröffentlichte Inhalte, deshalb gibt es das hier nicht. */
add_action( 'load-edit.php', static function (): void {
	$typ = sanitize_key( $_GET['post_type'] ?? 'post' );
	add_filter( 'bulk_actions-edit-' . $typ, static function ( $aktionen ) {
		unset( $aktionen['wpai_generate_summary'] );
		return $aktionen;
	}, 99 );
}, 99 );

/** Sind die Zusammenfassungen eingeschaltet? */
function ekg_ki_zusammenfassung_an(): bool {
	return defined( 'WPAI_VERSION' ) && (bool) get_option( 'wpai_feature_summarization_enabled' );
}

/** Wo eine Zusammenfassung sinnvoll ist. Auf Personen, im Newsletter und in kurzen Boxen nicht. */
const EKG_KI_ZUSAMMENFASSUNG = array( 'post', 'page', 'veranstaltung' );

/** Die Zusammenfassung ist eine Gruppe. Bei Nachrichten und Terminen ist dieser Block sonst nicht erlaubt, und der Knopf täte nichts. Zum Einfügen von Hand bleibt er verborgen. */
add_filter( 'ekg_bloecke', static function ( array $bloecke, string $typ ): array {
	return ekg_ki_zusammenfassung_an() && in_array( $typ, EKG_KI_ZUSAMMENFASSUNG, true ) ? array_merge( $bloecke, array( 'core/group' ) ) : $bloecke;
}, 10, 2 );

add_action( 'enqueue_block_editor_assets', static function (): void {
	$typ = get_current_screen()->post_type ?? '';
	if ( ! $typ || ! ekg_ki_zusammenfassung_an() ) {
		return;
	}
	if ( ! in_array( $typ, EKG_KI_ZUSAMMENFASSUNG, true ) ) {
		wp_dequeue_script( 'ai_summarization' );
	} elseif ( 'page' !== $typ && ! in_array( 'core/group', ekg_bloecke_auswahl( $typ ), true ) ) {
		wp_add_inline_script( 'wp-blocks', "wp.hooks.addFilter( 'blocks.registerBlockType', 'ekg/gruppe-nicht-anbieten', function ( b, name ) { return 'core/group' === name ? Object.assign( {}, b, { supports: Object.assign( {}, b.supports, { inserter: false } ) } ) : b; } );" );
	}
}, 20 );   // nach dem Plugin (5)

add_filter( 'ekg_feldnamen', static fn( array $f ): array => $f + array( 'wpai_generated_summary' => array( 'Zusammenfassung (mit KI)', null ) ) );
