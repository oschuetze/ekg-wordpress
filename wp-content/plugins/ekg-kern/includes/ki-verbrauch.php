<?php
/**
 * Verbrauch der KI und Warnung an die Administration. Cloudflare rechnet in „Neuronen“, das Kontingent beginnt um 0 Uhr Weltzeit neu.
 *
 * Zwei Quellen: Die Website zählt jeden eigenen Aufruf sofort mit. Darf das Token die Statistik lesen, kommt stündlich und beim Öffnen der Seite
 * der Wert von Cloudflare dazu. Er hinkt einige Minuten nach, enthält aber auch, was andere Programme im selben Konto verbrauchen.
 */
defined( 'ABSPATH' ) || exit;

const EKG_KI_KONTINGENT = 10000;   // Neuronen am Tag, https://developers.cloudflare.com/workers-ai/platform/pricing/ (Stand 1. Januar 2027)
const EKG_KI_PREISE     = array(   // Neuronen je Million Tokens: Eingabe, Ausgabe
	EKG_KI_TEXT   => array( 9091, 27273 ),
	EKG_KI_ORDNEN => array( 31876, 50488 ),
);
const EKG_KI_PREIS_BILD = 104.2;   // je angefangenes Megapixel

/** Immer frisch aus der Datenbank: Hintergrundaufgaben laufen minutenlang und hätten sonst einen alten Stand. */
function ekg_ki_verbrauch(): array {
	wp_cache_delete( 'ekg_ki_verbrauch', 'options' );
	return (array) get_option( 'ekg_ki_verbrauch', array() ) + array( 'tage' => array(), 'cf' => array(), 'cf_versuch' => 0, 'cf_fehler' => '', 'leer' => '', 'mail' => array() );
}

/** Nach jedem gelungenen Aufruf. */
function ekg_ki_zaehlen( float $neuronen ): void {
	$v     = ekg_ki_verbrauch();
	$heute = gmdate( 'Y-m-d' );
	$t     = $v['tage'][ $heute ] ?? array( 'anfragen' => 0, 'neuronen' => 0 );

	$v['tage'][ $heute ] = array( 'anfragen' => $t['anfragen'] + 1, 'neuronen' => $t['neuronen'] + $neuronen );
	krsort( $v['tage'] );
	$v['tage'] = array_slice( $v['tage'], 0, 7, true );
	$v['leer'] = '';   // die KI antwortet, also ist noch etwas da
	update_option( 'ekg_ki_verbrauch', $v, false );
	ekg_ki_warnen();
}

/** @param array $antwort Inhalt von „result“. Nennt sie keine Tokens, zählt die Länge: rund drei Zeichen je Token. */
function ekg_ki_text_zaehlen( string $modell, array $antwort, string $anfrage ): void {
	$preis = EKG_KI_PREISE[ $modell ] ?? EKG_KI_PREISE[ EKG_KI_ORDNEN ];
	$ein   = $antwort['usage']['prompt_tokens'] ?? strlen( $anfrage ) / 3;
	$aus   = $antwort['usage']['completion_tokens'] ?? strlen( (string) wp_json_encode( $antwort ) ) / 3;
	ekg_ki_zaehlen( ( (float) $ein * $preis[0] + (float) $aus * $preis[1] ) / 1000000 );
}

/** Cloudflare hat einen Aufruf abgelehnt, weil das Kontingent verbraucht ist. */
function ekg_ki_leer_merken(): void {
	$v = ekg_ki_verbrauch();
	$v['leer'] = gmdate( 'Y-m-d' );
	update_option( 'ekg_ki_verbrauch', $v, false );
	ekg_ki_warnen();
}

/** Holt die Zahlen der letzten sieben Tage von Cloudflare. Ein Fehler steht danach in „cf_fehler“. */
function ekg_ki_verbrauch_abrufen(): void {
	$o     = ekg_ki_optionen();
	$heute = gmdate( 'Y-m-d' );
	$eigen = ekg_ki_verbrauch()['tage'][ $heute ]['neuronen'] ?? 0;
	$a     = wp_remote_post( 'https://api.cloudflare.com/client/v4/graphql', array(
		'timeout'     => 8,
		'redirection' => 0,
		'headers'     => array( 'Authorization' => 'Bearer ' . EKG_Krypt::entschluesseln( (string) $o['token'] ), 'Content-Type' => 'application/json' ),
		'body'        => (string) wp_json_encode( array(
			'query'     => 'query($konto:string!,$von:Date!){viewer{accounts(filter:{accountTag:$konto}){aiInferenceAdaptiveGroups(limit:100,filter:{date_geq:$von},orderBy:[date_DESC]){count sum{totalNeurons} dimensions{date}}}}}',
			'variables' => array( 'konto' => $o['konto'], 'von' => gmdate( 'Y-m-d', time() - 6 * DAY_IN_SECONDS ) ),
		) ),
	) );
	$code   = is_wp_error( $a ) ? 0 : (int) wp_remote_retrieve_response_code( $a );
	$d      = is_wp_error( $a ) ? null : json_decode( wp_remote_retrieve_body( $a ), true );
	$zeilen = $d['data']['viewer']['accounts'][0]['aiInferenceAdaptiveGroups'] ?? null;

	$v = ekg_ki_verbrauch();
	$v['cf_versuch'] = time();
	if ( 200 === $code && is_array( $zeilen ) && empty( $d['errors'] ) ) {
		$tage = array();
		foreach ( $zeilen as $z ) {
			$tage[ (string) $z['dimensions']['date'] ] = array( 'anfragen' => (int) $z['count'], 'neuronen' => (float) $z['sum']['totalNeurons'] );
		}
		$v['cf']        = array( 'tage' => $tage, 'zeit' => time(), 'eigen' => $eigen );
		$v['cf_fehler'] = '';
	} else {
		$recht          = in_array( $code, array( 401, 403 ), true ) || 'authz' === ( $d['errors'][0]['extensions']['code'] ?? '' ) || ( 200 === $code && array() === ( $d['data']['viewer']['accounts'] ?? null ) );
		$v['cf_fehler'] = $recht ? 'recht' : 'netz';
	}
	update_option( 'ekg_ki_verbrauch', $v, false );
}

/** @return array{neuronen:float, prozent:int, leer:bool} Stand von heute */
function ekg_ki_stand(): array {
	$v     = ekg_ki_verbrauch();
	$heute = gmdate( 'Y-m-d' );
	$n     = (float) ( $v['tage'][ $heute ]['neuronen'] ?? 0 );
	if ( $v['cf'] && gmdate( 'Y-m-d', $v['cf']['zeit'] ) === $heute ) {
		$n = max( $n, ( $v['cf']['tage'][ $heute ]['neuronen'] ?? 0 ) + $n - $v['cf']['eigen'] );   // Wert von Cloudflare und was seitdem dazukam
	}
	return array( 'neuronen' => $n, 'prozent' => (int) floor( $n / EKG_KI_KONTINGENT * 100 ), 'leer' => $heute === $v['leer'] );
}

/** Uhrzeit, zu der das neue Kontingent beginnt: 1.00 im Winter, 2.00 im Sommer. */
function ekg_ki_neustart(): string {
	return wp_date( 'G.i', ( intdiv( time(), DAY_IN_SECONDS ) + 1 ) * DAY_IN_SECONDS ) . ' Uhr';
}

/** Mail an alle Administratoren: höchstens eine am Tag, wenn es knapp wird, und eine, wenn nichts mehr da ist. */
function ekg_ki_warnen(): void {
	$o     = ekg_ki_optionen();
	$s     = ekg_ki_stand();
	$stufe = $s['leer'] ? 2 : ( $s['prozent'] >= $o['schwelle'] ? 1 : 0 );
	$heute = gmdate( 'Y-m-d' );
	if ( ! $o['warnen'] || $stufe <= ( ekg_ki_verbrauch()['mail'][ $heute ] ?? 0 ) ) {
		return;
	}
	$stand = sprintf( 'rund %s von %s Neuronen (%d %%)', number_format_i18n( $s['neuronen'] ), number_format_i18n( EKG_KI_KONTINGENT ), $s['prozent'] );
	$text  = 2 === $stufe
		? 'das kostenlose Tageskontingent der KI bei Cloudflare ist für heute verbraucht. Ab ' . ekg_ki_neustart() . " geht es weiter.\n\nBis dahin lassen sich im Editor keine Texte mit KI schreiben. Angefangene Zusammenfassungen von Predigten laufen danach von selbst weiter. Der Rest der Website ist nicht betroffen."
		: 'das kostenlose Tageskontingent der KI bei Cloudflare wird knapp. Verbraucht sind heute ' . $stand . '. Um ' . ekg_ki_neustart() . " beginnt ein neues Kontingent.\n\nIst es vorher aufgebraucht, pausiert die KI bis dahin. Kosten entstehen nur, wenn Sie bei Cloudflare einen kostenpflichtigen Tarif gewählt haben.";
	$ok = false;
	foreach ( ekg_admin_mails() as $adresse ) {
		$ok = wp_mail( $adresse, 2 === $stufe ? 'KI-Kontingent für heute verbraucht' : 'KI-Kontingent wird knapp: ' . $s['prozent'] . ' % verbraucht', "Guten Tag,\n\n" . $text . "\n\nVerbrauch ansehen und Warnung einstellen:\n" . admin_url( 'admin.php?page=ekg-ki' ) ) || $ok;
	}
	if ( $ok ) {
		$v         = ekg_ki_verbrauch();
		$v['mail'] = array( $heute => $stufe );
		update_option( 'ekg_ki_verbrauch', $v, false );
	}
}

add_action( 'ekg_herzschlag', static function (): void {
	if ( ekg_ki_bereit() ) {
		ekg_ki_verbrauch_abrufen();
		ekg_ki_warnen();
	}
} );

/** Abschnitt „Verbrauch“ auf der Seite Gemeinde > KI-Zugang. */
function ekg_ki_verbrauch_anzeigen(): void {
	if ( ! ekg_ki_bereit() ) {
		return;
	}
	if ( ekg_ki_verbrauch()['cf_versuch'] < time() - 5 * MINUTE_IN_SECONDS ) {
		ekg_ki_verbrauch_abrufen();
	}
	$v     = ekg_ki_verbrauch();
	$s     = ekg_ki_stand();
	$heute = gmdate( 'Y-m-d' );
	$zahl  = static fn( float $n ): string => number_format_i18n( $n );
	echo '<h2>Verbrauch</h2>';
	if ( $s['leer'] ) {
		echo '<div class="notice notice-warning inline"><p>Cloudflare meldet: Das Kontingent für heute ist verbraucht. Ab ' . esc_html( ekg_ki_neustart() ) . ' geht es weiter.</p></div>';
	}
	echo '<p><label for="ki-verbrauch"><strong>Heute rund ' . esc_html( $zahl( $s['neuronen'] ) . ' von ' . $zahl( EKG_KI_KONTINGENT ) ) . ' Neuronen (' . (int) $s['prozent'] . ' %)</strong></label><br>';
	echo '<meter id="ki-verbrauch" style="width:100%;max-width:30rem;height:1.5rem" min="0" max="100" low="' . (int) ekg_ki_optionen()['schwelle'] . '" high="96" optimum="0" value="' . (int) min( 100, $s['prozent'] ) . '"></meter></p>';
	echo '<p class="description" style="max-width:46rem">Cloudflare rechnet Texte und Bilder in „Neuronen“ um. Um ' . esc_html( ekg_ki_neustart() ) . ' beginnt ein neues Kontingent. ';
	if ( $v['cf'] ) {
		echo 'Zuletzt bei Cloudflare abgerufen: ' . esc_html( ekg_zeitpunkt( (int) $v['cf']['zeit'] ) ) . '. Was die Website seitdem verbraucht hat, ist mitgezählt.';
	} else {
		echo 'Die Werte zählt die Website selbst, sie sind geschätzt.';
	}
	echo '</p>';
	if ( 'recht' === $v['cf_fehler'] ) {
		echo '<div class="notice notice-info inline" style="max-width:46rem"><p>Genaue Zahlen von Cloudflare fehlen, weil das Token sie nicht lesen darf. So ergänzen Sie das Recht: bei Cloudflare <a href="https://dash.cloudflare.com/profile/api-tokens" target="_blank" rel="noopener">API Tokens</a> öffnen, beim Token auf die drei Punkte und <strong>Edit</strong>, dann <strong>Account</strong>, <strong>Account Analytics</strong>, <strong>Read</strong> hinzufügen und speichern. Das Token bleibt gleich und muss hier nicht neu eingetragen werden.</p></div>';
	} elseif ( $v['cf_fehler'] ) {
		echo '<p class="description">Cloudflare hat die Zahlen gerade nicht geliefert. Die Website versucht es stündlich wieder.</p>';
	}
	$tage = array_unique( array_merge( array( $heute ), array_keys( $v['tage'] ), array_keys( $v['cf']['tage'] ?? array() ) ) );
	rsort( $tage );
	echo '<table class="widefat striped" style="max-width:30rem"><thead><tr><th>Tag</th><th>Anfragen</th><th>Neuronen</th><th>Anteil</th></tr></thead><tbody>';
	foreach ( array_slice( $tage, 0, 7 ) as $tag ) {
		$eigen = $v['tage'][ $tag ] ?? array( 'anfragen' => 0, 'neuronen' => 0 );
		$cf    = $v['cf']['tage'][ $tag ] ?? $eigen;
		$n     = $tag === $heute ? $s['neuronen'] : $cf['neuronen'];
		echo '<tr><td>' . esc_html( ekg_datum_text( $tag, 'd.m.Y' ) ) . '</td><td>' . esc_html( $zahl( $tag === $heute ? max( $eigen['anfragen'], $cf['anfragen'] ) : $cf['anfragen'] ) ) . '</td><td>' . esc_html( $zahl( $n ) ) . '</td><td>' . (int) floor( $n / EKG_KI_KONTINGENT * 100 ) . ' %</td></tr>';
	}
	echo '</tbody></table>';
}
