<?php
/** Verbrauch der KI und Warnung an die Administration, mit nachgebautem Cloudflare. wp eval-file tests/ki-verbrauch.php, nur im Test-WordPress. */
$f = 0; $ok = static function ( $g, string $w, $i = '' ) use ( &$f ): void { if ( ! $g ) { ++$f; } echo $g ? 'ok     ' : 'FEHLER ', $w, $g ? '' : ' ' . wp_json_encode( $i, JSON_UNESCAPED_UNICODE ), "\n"; };
$alt = array(); foreach ( array( 'ekg_ki', 'ekg_ki_verbrauch' ) as $o ) { $alt[ $o ] = get_option( $o ); delete_option( $o ); }
$heute = gmdate( 'Y-m-d' ); $gestern = gmdate( 'Y-m-d', time() - DAY_IN_SECONDS );
$z = array( 'ki' => 'gut', 'cf' => 'recht', 'tokens' => array( 1000, 1000 ), 'graphql' => array() ); $mails = array(); $mailok = true;
add_filter( 'pre_wp_mail', static function ( $x, $m ) use ( &$mails, &$mailok ) { $mails[] = $m; return $mailok; }, 10, 2 );
add_filter( 'pre_http_request', static function ( $x, $arg, $url ) use ( &$z, $heute, $gestern ) {
	$r = static fn( $d, $c = 200 ) => array( 'headers' => array(), 'body' => wp_json_encode( $d ), 'response' => array( 'code' => $c, 'message' => '' ), 'cookies' => array(), 'filename' => null );
	if ( str_ends_with( $url, '/graphql' ) ) {
		$z['graphql'][] = $arg;
		if ( 'recht' === $z['cf'] ) { return $r( array( 'data' => null, 'errors' => array( array( 'message' => 'not authorized', 'extensions' => array( 'code' => 'authz' ) ) ) ) ); }
		if ( 'netz' === $z['cf'] ) { return new WP_Error( 'x', 'kein Netz' ); }
		return $r( array( 'data' => array( 'viewer' => array( 'accounts' => array( array( 'aiInferenceAdaptiveGroups' => array_map( static fn( string $t, array $w ): array => array( 'count' => $w[0], 'sum' => array( 'totalNeurons' => $w[1] ), 'dimensions' => array( 'date' => $t ) ), array_keys( $z['cf'] ), $z['cf'] ) ) ) ) ), 'errors' => null ) );
	}
	if ( 'leer' === $z['ki'] ) { return $r( array( 'errors' => array( array( 'code' => 4006, 'message' => 'daily free allocation' ) ) ), 429 ); }
	if ( str_contains( $url, 'flux' ) ) { return $r( array( 'result' => array( 'image' => base64_encode( "\xFF\xD8\xFFbild" ) ) ) ); }
	return $r( array( 'result' => array( 'response' => 'Ja' ) + ( $z['tokens'] ? array( 'usage' => array( 'prompt_tokens' => $z['tokens'][0], 'completion_tokens' => $z['tokens'][1] ) ) : array() ) ) );
}, 10, 3 );
$seite = static function (): string { ob_start(); ekg_ki_verbrauch_anzeigen(); return ob_get_clean(); };
$alt_lassen = static function (): void { $v = ekg_ki_verbrauch(); $v['cf_versuch'] = 0; update_option( 'ekg_ki_verbrauch', $v, false ); };

$ok( '' === $seite() && ! $z['graphql'], 'ohne Zugang: nichts zu sehen, kein Abruf' );
do_action( 'ekg_herzschlag' ); $ok( ! $z['graphql'], 'ohne Zugang: auch stündlich kein Abruf' );
update_option( 'ekg_ki', array( 'konto' => str_repeat( 'a', 32 ), 'token' => EKG_Krypt::verschluesseln( 'geheim' ) ) );   // wie vor dem Update, ohne die neuen Felder

/* Eigene Zählung */
ekg_ki_text( 'Vorgabe', 'Text' ); $ok( abs( ekg_ki_stand()['neuronen'] - 36.364 ) < 0.001, 'Gemma nach Tokens gerechnet', ekg_ki_stand() );
ekg_ki_text( 'Vorgabe', 'Text', EKG_KI_ORDNEN ); $ok( abs( ekg_ki_stand()['neuronen'] - 118.728 ) < 0.001, 'Mistral nach Tokens gerechnet', ekg_ki_stand() );
ekg_ki_bild( 'Garten', 1088, 768 ); $ok( abs( ekg_ki_stand()['neuronen'] - 222.928 ) < 0.001, 'Bild gerechnet', ekg_ki_stand() );
$z['tokens'] = null; ekg_ki_text( 'Vorgabe', str_repeat( 'Wort ', 600 ) ); $ok( ekg_ki_stand()['neuronen'] > 231, 'ohne Angabe der Tokens geschätzt', ekg_ki_stand() );
$ok( 4 === ekg_ki_verbrauch()['tage'][ $heute ]['anfragen'] && ! $mails, 'vier Anfragen, keine Warnung' );
$h = $seite(); $ok( str_contains( $h, 'Account Analytics' ) && str_contains( $h, 'geschätzt' ) && str_contains( $h, '<td>4</td>' ), 'Seite: Schätzung und Hinweis auf das fehlende Recht', $h );
$ok( 'Bearer geheim' === $z['graphql'][0]['headers']['Authorization'] && ! str_contains( $h, 'geheim' ), 'Abruf mit Token, Token steht nicht auf der Seite' );
$seite(); $ok( 1 === count( $z['graphql'] ), 'höchstens alle fünf Minuten ein Abruf' );

/* Zahlen von Cloudflare */
$eigen = ekg_ki_stand()['neuronen'];
$z['cf'] = array( $heute => array( 50, 5000 ), $gestern => array( 7, 700.4 ) ); $alt_lassen(); $h = $seite();
$ok( 5000.0 === ekg_ki_stand()['neuronen'] && str_contains( $h, '50 %' ) && str_contains( $h, '<td>700</td>' ) && ! str_contains( $h, 'Account Analytics' ), 'Wert von Cloudflare gilt, auch für gestern', $h );
$z['tokens'] = array( 0, 100000 ); ekg_ki_text( 'V', 'T' ); $ok( abs( ekg_ki_stand()['neuronen'] - 7727.3 ) < 0.01, 'eigene Aufrufe seit dem Abruf kommen dazu', ekg_ki_stand() );
$z['cf'] = array(); $alt_lassen(); $seite(); $ok( abs( ekg_ki_stand()['neuronen'] - $eigen - 2727.3 ) < 0.01, 'hinkt Cloudflare nach, gilt die eigene Zählung', ekg_ki_stand() );
$z['cf'] = 'netz'; $alt_lassen(); $h = $seite(); $ok( str_contains( $h, 'nicht geliefert' ) && ! str_contains( $h, 'Account Analytics' ), 'Cloudflare nicht erreichbar: eigener Hinweis' );
$ok( ! $mails, 'bis hier keine Warnung', $mails );

/* Warnung */
$admins = ekg_admin_mails(); $z['cf'] = array( $heute => array( 90, 8000 ) );
$mailok = false; do_action( 'ekg_herzschlag' ); $mailok = true; $mails = array();
do_action( 'ekg_herzschlag' ); $ok( count( $admins ) === count( $mails ) && str_contains( $mails[0]['subject'], '80 %' ) && str_contains( $mails[0]['message'], '8.000 von 10.000' ), 'ab 80 % Mail an alle Administratoren, nach einem Fehlschlag erneut', $mails );
$ok( $admins === array_column( $mails, 'to' ), 'Empfänger stimmen' );
do_action( 'ekg_herzschlag' ); ekg_ki_text( 'V', 'T' ); $ok( count( $admins ) === count( $mails ), 'keine zweite Warnung am selben Tag' );
$z['ki'] = 'leer'; $mails = array(); $e = ekg_ki_text( 'V', 'T' ); ekg_ki_text( 'V', 'T' );
$ok( 'ekg_ki_kontingent' === $e->get_error_code() && count( $admins ) === count( $mails ) && str_contains( $mails[0]['subject'], 'verbraucht' ), 'Kontingent leer: genau eine weitere Mail', $mails );
$ok( str_contains( $seite(), 'ist verbraucht' ), 'Seite zeigt es an' );
$z['ki'] = 'gut'; $z['tokens'] = array( 1, 1 ); ekg_ki_text( 'V', 'T' ); $ok( ! ekg_ki_stand()['leer'], 'antwortet die KI wieder, verschwindet der Hinweis' );
$v = ekg_ki_verbrauch(); $v['mail'] = array( $gestern => 2 ); update_option( 'ekg_ki_verbrauch', $v, false ); $mails = array();
update_option( 'ekg_ki', array( 'warnen' => false ) + ekg_ki_optionen() ); do_action( 'ekg_herzschlag' ); $ok( ! $mails, 'ausgeschaltet: keine Mail' );
update_option( 'ekg_ki', array( 'warnen' => true, 'schwelle' => 95 ) + ekg_ki_optionen() ); do_action( 'ekg_herzschlag' ); $ok( ! $mails, 'unter der eigenen Schwelle: keine Mail', $mails );
update_option( 'ekg_ki', array( 'schwelle' => 60 ) + ekg_ki_optionen() ); do_action( 'ekg_herzschlag' ); $ok( count( $admins ) === count( $mails ), 'am neuen Tag wieder eine Warnung' );
$v = ekg_ki_verbrauch(); $v['cf'] = array( 'tage' => array( $gestern => array( 'anfragen' => 9, 'neuronen' => 9999 ) ), 'zeit' => time() - DAY_IN_SECONDS, 'eigen' => 0 ); $v['tage'] = array(); update_option( 'ekg_ki_verbrauch', $v, false );
$ok( 0.0 === ekg_ki_stand()['neuronen'], 'der Stand von gestern zählt heute nicht' );
$ok( in_array( ekg_ki_neustart(), array( '1.00 Uhr', '2.00 Uhr' ), true ), 'neues Kontingent in Ortszeit', ekg_ki_neustart() );

foreach ( $alt as $o => $w ) { false === $w ? delete_option( $o ) : update_option( $o, $w, false ); }
echo $f ? "$f Fehler\n" : "Alles in Ordnung\n";
