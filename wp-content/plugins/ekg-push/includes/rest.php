<?php
/**
 * Schnittstelle für die Geräte (öffentlich) und für den Editor.
 * Die Adresse beim Push-Dienst ist geheim und lang. Wer sie kennt, ist das Gerät, eine weitere Anmeldung ist nicht nötig.
 */
defined( 'ABSPATH' ) || exit;

const EKG_PUSH_PRO_STUNDE = 200;   // je Internetanschluss. Im WLAN des Gemeindehauses melden sich viele auf einmal an.

add_action( 'rest_api_init', static function (): void {
	$adresse = array( 'type' => 'string', 'required' => true, 'maxLength' => 2000 );
	$oeffentlich = static fn( string $weg, callable $tun, array $args ) => register_rest_route( 'ekg-push/v1', $weg, array( 'methods' => 'POST', 'callback' => $tun, 'permission_callback' => '__return_true', 'args' => $args ) );

	$oeffentlich( '/geraet', 'ekg_push_rest_geraet', array(
		'adresse'  => $adresse,
		'p256dh'   => array( 'type' => 'string', 'required' => true, 'pattern' => '^[A-Za-z0-9_-]{87}=?$' ),
		'auth'     => array( 'type' => 'string', 'required' => true, 'pattern' => '^[A-Za-z0-9_-]{22}(==)?$' ),
		'bereiche' => array( 'type' => 'array', 'items' => array( 'type' => 'string' ), 'default' => array() ),
		'bisher'   => array( 'type' => 'string', 'default' => '', 'maxLength' => 2000 ),
	) );
	$oeffentlich( '/geraet/stand', static function ( WP_REST_Request $r ) {
		$abo = ekg_push_abo( $r['adresse'] );
		return array( 'an' => (bool) $abo, 'bereiche' => $abo ? ekg_push_bereiche( explode( ',', $abo->bereiche ) ) : array() );
	}, array( 'adresse' => $adresse ) );
	$oeffentlich( '/geraet/aus', static function ( WP_REST_Request $r ) {
		ekg_push_abo_loeschen( $r['adresse'] );
		// Stellt ein anderes Plugin auf diesem Gerät noch etwas zu, muss die Anmeldung im Browser bleiben.
		return array( 'an' => false, 'behalten' => (bool) apply_filters( 'ekg_push_geraet_gebraucht', false, $r['adresse'] ) );
	}, array( 'adresse' => $adresse ) );

	/** Name und Zeichen für den Startbildschirm. iPhones erlauben Benachrichtigungen nur, wenn die Website dort liegt. */
	register_rest_route( 'ekg-push/v1', '/manifest', array( 'methods' => 'GET', 'permission_callback' => '__return_true', 'callback' => static function () {
		$zeichen = array();
		foreach ( get_site_icon_url() ? array( 192, 512 ) : array() as $g ) {
			$zeichen[] = array( 'src' => get_site_icon_url( $g ), 'sizes' => $g . 'x' . $g );
		}
		$antwort = new WP_REST_Response( apply_filters( 'ekg_push_manifest', array(
			'name'             => ekg_profil( 'name' ),
			'short_name'       => (string) get_option( 'ekg_push_startname', '' ) ?: ekg_profil( 'kurzname' ),
			'lang'             => str_replace( '_', '-', get_locale() ),
			'id'               => home_url( '/' ),
			'start_url'        => home_url( '/' ),
			'scope'            => home_url( '/' ),
			'display'          => 'standalone',
			'background_color' => '#ffffff',
			'theme_color'      => '#ffffff',
			'icons'            => $zeichen,
		) ) );
		$antwort->header( 'Content-Type', 'application/manifest+json; charset=UTF-8' );
		$antwort->header( 'Cache-Control', 'public, max-age=3600' );
		return $antwort;
	} ) );

	$editor = array( 'id' => array( 'type' => 'integer' ), 'bereiche' => array( 'type' => 'array', 'items' => array( 'type' => 'string' ), 'default' => array() ) );
	register_rest_route( 'ekg-push/v1', '/inhalt/(?P<id>\d+)', array(
		array( 'methods' => 'GET', 'args' => $editor, 'permission_callback' => static fn( $r ) => current_user_can( 'edit_post', (int) $r['id'] ), 'callback' => 'ekg_push_rest_inhalt' ),
		array( 'methods' => 'POST', 'args' => $editor, 'permission_callback' => static fn( $r ) => current_user_can( 'edit_post', (int) $r['id'] ) && current_user_can( 'publish_post', (int) $r['id'] ), 'callback' => static function ( WP_REST_Request $r ) {
			$post   = get_post( (int) $r['id'] );
			$letzte = ekg_push_nachrichten( $post->ID, 1 );
			if ( $letzte && ! $letzte[0]->fertig ) {
				return new WP_Error( 'ekg_push', 'Zu diesem Inhalt ist gerade noch eine Nachricht unterwegs.', array( 'status' => 409 ) );
			}
			return ekg_push_vormerken( $post ) ? ekg_push_rest_inhalt( $r ) : new WP_Error( 'ekg_push', 'Bitte zuerst veröffentlichen, ohne Passwort. Erst dann führt die Nachricht zum Inhalt.', array( 'status' => 400 ) );
		} ),
	) );
} );

function ekg_push_rest_geraet( WP_REST_Request $r ) {
	$bisher   = $r['bisher'] ? ekg_push_abo( $r['bisher'] ) : null;   // Der Browser hat die Adresse des Geräts gewechselt.
	$bereiche = $bisher ? ekg_push_bereiche( explode( ',', $bisher->bereiche ) ) : ekg_push_bereiche( $r['bereiche'] );
	$fehler   = static fn( string $text, int $status = 400 ) => new WP_Error( 'ekg_push', $text, array( 'status' => $status ) );
	if ( $r['bisher'] && ekg_push_dienst_erlaubt( $r['adresse'] ) ) {
		$weitere = apply_filters( 'ekg_push_adresse_gewechselt', false, $r['bisher'], array( 'adresse' => $r['adresse'], 'p256dh' => $r['p256dh'], 'auth' => $r['auth'] ) );
		if ( $weitere && ! $bisher ) {
			return array( 'an' => false, 'bereiche' => array() );   // Das Gerät ist nur bei einem anderen Plugin angemeldet.
		}
	}
	if ( ! $bereiche ) {
		return $fehler( 'Bitte mindestens einen Bereich wählen.' );
	}
	if ( ! ekg_push_dienst_erlaubt( $r['adresse'] ) ) {
		return $fehler( 'Der Benachrichtigungsdienst dieses Browsers wird nicht unterstützt. Bitte einen anderen Browser versuchen.' );
	}
	if ( ekg_kontakt_grenze_erreicht( 'push', EKG_PUSH_PRO_STUNDE ) ) {
		return $fehler( 'Gerade melden sich über diesen Internetanschluss sehr viele an. Bitte in einer Stunde noch einmal versuchen.', 429 );
	}
	$neu = ! ekg_push_abo( $r['adresse'] );
	if ( $neu && ! $bisher ) {
		// Die Begrüßung zeigt, dass es klappt, und hält erfundene Adressen fern.
		$code = ekg_push_senden( array( (object) array( 'adresse' => $r['adresse'], 'p256dh' => $r['p256dh'], 'auth' => $r['auth'] ) ), array(
			'titel' => 'Benachrichtigungen sind eingeschaltet',
			'text'  => 'Ab jetzt melden wir uns hier, wenn es etwas Neues gibt.',
			'bild'  => '',
			'url'   => ekg_push_seite(),
			'icon'  => (string) get_site_icon_url( 192 ),
			'marke' => 'ekg-start',
		), 1 )[0];
		if ( $code < 200 || $code >= 300 ) {
			return $fehler( 'Der Benachrichtigungsdienst des Browsers hat nicht geantwortet (Fehler ' . $code . '). Bitte später noch einmal versuchen.', 502 );
		}
	}
	if ( $bisher && $r['bisher'] !== $r['adresse'] ) {
		ekg_push_abo_loeschen( $r['bisher'] );
	}
	ekg_push_abo_speichern( $r['adresse'], $r['p256dh'], $r['auth'], $bereiche );
	return array( 'an' => true, 'bereiche' => $bereiche );
}

/** Stand für den Editor. Solange etwas offen ist, verschickt jede Abfrage das nächste Paket. */
function ekg_push_rest_inhalt( WP_REST_Request $r ): array {
	$id      = (int) $r['id'];
	$letzte  = ekg_push_nachrichten( $id, 1 );
	if ( 'GET' === $r->get_method() && $letzte && ! $letzte[0]->fertig ) {
		ekg_push_weiter();
	}
	return array(
		'geraete'     => ekg_push_anzahl( ekg_push_bereiche( $r['bereiche'] ) ?: ekg_push_empfaenger( $id ) ),
		'bereit'      => '' !== ekg_push_schluessel()['geheim'],
		'nachrichten' => array_map( static fn( $n ) => array( 'id' => (int) $n->id, 'zeit' => ekg_datum_text( $n->zeit, 'j. F Y, H:i' ) . ' Uhr', 'titel' => $n->titel, 'stand' => ekg_push_stand_text( $n ), 'fertig' => (bool) $n->fertig ), ekg_push_nachrichten( $id ) ),
	);
}

function ekg_push_stand_text( object $n ): string {
	$t = 1 === (int) $n->gesendet ? 'an 1 Gerät' : 'an ' . $n->gesendet . ' Geräte';
	$t = $n->fertig ? $t . ' verschickt' : 'wird verschickt, bisher ' . $t;
	return $t . ( $n->fehler ? ', ' . $n->fehler . ' nicht erreicht' : '' );
}
