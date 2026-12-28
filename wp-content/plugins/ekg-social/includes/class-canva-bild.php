<?php
defined( 'ABSPATH' ) || exit;

/**
 * Canva für die Website: Beitragsbilder und Bilder im Text.
 *
 * Anders als bei den Kanälen bleibt der Editor offen: Die Rückkehr aus Canva meldet sich beim Tab mit dem Editor,
 * der holt das Bild und setzt es dort ein. So geht nichts verloren, was noch nicht gespeichert ist.
 * Gibt es diesen Tab nicht mehr, öffnet die Rückkehr den gespeicherten Inhalt und setzt das Bild dort ein.
 *
 * Die Designs stehen bei der Person, denn Bearbeitungslinks von Canva gelten nur für sie. Ein übernommenes Bild
 * ersetzt nie eine Datei der Mediathek, sonst änderte sich Veröffentlichtes ohne Freigabe.
 */
final class EKG_Social_Canva_Bild {

	const USER_META = 'ekg_social_canva_bilder';
	const CANVA_URL = 'https://www.canva.com';

	/** Größen für ein Design ohne Startbild: Name => [Breite, Höhe, Beschriftung] */
	public static function formate(): array {
		return array(
			'quer'    => array( 1800, 1200, 'Querformat 3 : 2' ),
			'hoch'    => array( 1414, 2000, 'Hochformat, wie ein Plakat (A4)' ),
			'quadrat' => array( 1600, 1600, 'Quadrat 1 : 1' ),
		);
	}

	public static function init(): void {
		add_action( 'rest_api_init', array( __CLASS__, 'routes' ) );
		add_action( 'enqueue_block_editor_assets', array( __CLASS__, 'enqueue' ) );
	}

	/** Lädt auch bei Arbeitskopien: Dort ändert die Redaktion, was schon veröffentlicht ist. */
	public static function enqueue(): void {
		$screen = get_current_screen();
		if ( ! $screen || 'post' !== $screen->base || ! EKG_Social_Canva::configured() || ! EKG_Social_Canva::darf() ) {
			return;
		}
		wp_enqueue_script(
			'ekg-social-canva-bild',
			EKG_SOCIAL_URL . 'assets/canva-bild.js',
			array( 'wp-element', 'wp-components', 'wp-data', 'wp-core-data', 'wp-api-fetch', 'wp-block-editor', 'wp-blocks', 'wp-editor', 'wp-compose', 'wp-dom-ready', 'wp-hooks', 'wp-notices' ),
			EKG_SOCIAL_VERSION,
			true
		);
		wp_enqueue_style( 'ekg-social-editor', EKG_SOCIAL_URL . 'assets/editor.css', array( 'wp-components' ), EKG_SOCIAL_VERSION );
		wp_add_inline_script( 'ekg-social-canva-bild', 'window.ekgCanvaBild = ' . wp_json_encode( array( 'formate' => array_map( static fn( array $f ): string => $f[2], self::formate() ) ) ) . ';', 'before' );
	}

	public static function routes(): void {
		$darf  = static fn( WP_REST_Request $r ): bool => EKG_Social_Canva::darf() && current_user_can( 'edit_post', (int) $r['id'] );
		$route = static fn( string $pfad, string $art, callable $ziel, array $args = array() ) => register_rest_route(
			'ekg-social/v1',
			'/canva-bild/(?P<id>\d+)' . $pfad,
			array(
				'methods'             => $art,
				'callback'            => $ziel,
				'permission_callback' => $darf,
				'args'                => $args,
			)
		);
		$route( '', 'GET', static fn( WP_REST_Request $r ) => rest_ensure_response( self::status( (int) $r['id'] ) ) );
		$route(
			'/gestalten',
			'POST',
			array( __CLASS__, 'rest_gestalten' ),
			array(
				'ziel'       => array( 'type' => 'string', 'enum' => array( 'beitragsbild', 'text' ), 'required' => true ),
				'bild_id'    => array( 'type' => 'integer', 'default' => 0 ),
				'format'     => array( 'type' => 'string', 'enum' => array_keys( self::formate() ), 'default' => 'quer' ),
				'schluessel' => array( 'type' => 'string', 'default' => '' ),
				'neu'        => array( 'type' => 'boolean', 'default' => false ),
			)
		);
		$route( '/uebernehmen', 'POST', array( __CLASS__, 'rest_uebernehmen' ), array( 'schluessel' => array( 'type' => 'string', 'required' => true ) ) );
	}

	/** Designs einer Person, ohne abgelaufene. */
	private static function designs( int $person ): array {
		$d = json_decode( (string) get_user_meta( $person, self::USER_META, true ), true );
		return array_filter( is_array( $d ) ? $d : array(), static fn( $e ): bool => is_array( $e ) && $e['ablauf'] > time() );
	}

	/** Liest vor dem Schreiben neu: Während Canva arbeitet, kann in einem anderen Tab ein Design dazugekommen sein. */
	private static function merken( string $schluessel, array $design ): void {
		$alle                = self::designs( get_current_user_id() );
		$alle[ $schluessel ] = $design;
		update_user_meta( get_current_user_id(), self::USER_META, wp_slash( wp_json_encode( $alle ) ) );
	}

	/** Designs der angemeldeten Person zu diesem Inhalt, das neueste zuerst. */
	private static function status( int $post_id ): array {
		$liste = array();
		foreach ( self::designs( get_current_user_id() ) as $schluessel => $d ) {
			// Ein übernommenes Bild lässt sich auch in anderen Inhalten weiterbearbeiten.
			if ( $d['post'] === $post_id || $d['bild_id'] ) {
				$liste[] = array( 'schluessel' => (string) $schluessel, 'hier' => $d['post'] === $post_id ) + array_intersect_key( $d, array_flip( array( 'ziel', 'vorher', 'bild_id', 'geoeffnet' ) ) );
			}
		}
		usort( $liste, static fn( array $a, array $b ): int => $b['geoeffnet'] <=> $a['geoeffnet'] );
		return array(
			'verbunden' => EKG_Social_Canva::connected(),
			'verbinden' => EKG_Social_Canva::connect_url(),
			'designs'   => $liste,
		);
	}

	/** Größe des Designs zu einem Bild: gleiches Seitenverhältnis, lange Seite 1600 bis 2000 Pixel. Canva verlangt mindestens 40. */
	public static function groesse( int $breite, int $hoehe ): array {
		$lang   = max( $breite, $hoehe );
		$faktor = min( 2000, max( 1600, $lang ) ) / $lang;
		return array( max( 40, (int) round( $breite * $faktor ) ), max( 40, (int) round( $hoehe * $faktor ) ) );
	}

	public static function rest_gestalten( WP_REST_Request $r ) {
		$post_id    = (int) $r['id'];
		$bild_id    = (int) $r['bild_id'];
		$schluessel = (string) $r['schluessel'];
		$alt        = self::designs( get_current_user_id() )[ $schluessel ] ?? null;
		if ( $schluessel && ! $alt ) {
			return new WP_Error( 'ekg_social_canva', 'Dieses Canva-Design ist nicht mehr verfügbar. Bitte die Seite neu laden.', array( 'status' => 404 ) );
		}
		$hier = array( 'post' => $post_id, 'ziel' => (string) $r['ziel'], 'vorher' => $bild_id, 'geoeffnet' => time() );

		if ( $alt && ! $r['neu'] ) {
			$design = $hier + $alt;
		} else {
			// „Neues Canva-Design“ beginnt wieder mit dem ursprünglichen Bild, nicht mit dem fertigen aus Canva.
			$start  = $alt ? (int) $alt['start'] : $bild_id;
			$design = self::anlegen( $post_id, $start, $alt ? array( $alt['breite'], $alt['hoehe'] ) : self::formate()[ $r['format'] ] );
			if ( is_wp_error( $design ) ) {
				return $design;
			}
			$design    += $hier;
			$schluessel = wp_generate_password( 12, false );
		}
		self::merken( $schluessel, $design );
		return rest_ensure_response(
			array(
				'schluessel' => $schluessel,
				'edit_url'   => EKG_Social_Canva::with_state( $design['edit_url'], self::kennung( get_current_user_id(), $schluessel ) ),
			)
		);
	}

	/** Kennung für die Rückkehr, höchstens 50 Zeichen. */
	private static function kennung( int $person, string $schluessel ): string {
		return 'w' . $person . '.' . $schluessel;
	}

	/** Legt das Design bei Canva an, mit dem Startbild in voller Größe. @return array|WP_Error */
	private static function anlegen( int $post_id, int $start, array $masse ) {
		$datei = $start && wp_attachment_is_image( $start ) ? (string) get_attached_file( $start ) : '';
		if ( $start && ! is_file( $datei ) ) {
			return new WP_Error( 'ekg_social_canva', 'Die Bilddatei fehlt.' );
		}
		[ $breite, $hoehe ] = $masse;
		$asset              = '';
		if ( $datei ) {
			if ( ! in_array( get_post_mime_type( $start ), array( 'image/jpeg', 'image/png', 'image/webp' ), true ) ) {
				return new WP_Error( 'ekg_social_canva', 'Dieses Dateiformat lässt sich nicht an Canva übergeben. Möglich sind JPG, PNG und WebP.' );
			}
			$info = wp_getimagesize( $datei );
			if ( ! $info || ! $info[0] || ! $info[1] ) {
				return new WP_Error( 'ekg_social_canva', 'Das Bild lässt sich nicht lesen.' );
			}
			[ $breite, $hoehe ] = self::groesse( $info[0], $info[1] );
			$asset              = EKG_Social_Canva::upload_asset( $datei, 'EKG ' . $post_id . ' Bild ' . $start );
			if ( is_wp_error( $asset ) ) {
				return $asset;
			}
		}
		$res = EKG_Social_Canva::api(
			'POST',
			'/designs',
			array_filter(
				array(
					'design_type' => array( 'type' => 'custom', 'width' => $breite, 'height' => $hoehe ),
					'title'       => mb_substr( self::titel( $post_id ), 0, 255 ),
					'asset_id'    => $asset,
				)
			)
		);
		return is_wp_error( $res ) ? $res : array(
			'design_id' => $res['design']['id'],
			'edit_url'  => $res['design']['urls']['edit_url'],
			'breite'    => $breite,
			'hoehe'     => $hoehe,
			'start'     => $start,
			'bild_id'   => 0,
			'ablauf'    => time() + 29 * DAY_IN_SECONDS,   // Canva-Links gelten 30 Tage
		);
	}

	private static function titel( int $post_id ): string {
		$post  = get_post( $post_id );
		$titel = 'auto-draft' === $post->post_status ? '' : trim( wp_strip_all_tags( html_entity_decode( $post->post_title, ENT_QUOTES | ENT_HTML5, 'UTF-8' ) ) );
		return ( $titel ?: 'Bild' ) . ' (Canva)';
	}

	public static function rest_uebernehmen( WP_REST_Request $r ) {
		$post_id    = (int) $r['id'];
		$schluessel = (string) $r['schluessel'];
		$d          = self::designs( get_current_user_id() )[ $schluessel ] ?? null;
		if ( ! $d || $d['post'] !== $post_id ) {
			return new WP_Error( 'ekg_social_canva', 'Zu diesem Inhalt gibt es kein solches Canva-Design von Ihnen.', array( 'status' => 404 ) );
		}
		$bild = EKG_Social_Canva::in_mediathek( $d['design_id'], (int) $d['breite'], $post_id, 'canva-' . $post_id . '.jpg', self::titel( $post_id ) );
		if ( is_wp_error( $bild ) ) {
			return $bild;
		}
		self::angaben( $bild, $d );
		$vorher       = $d['vorher'];
		$d['bild_id'] = $bild;
		$d['vorher']  = $bild;   // Der nächste Stand ersetzt dieses Bild.
		self::merken( $schluessel, $d );
		return rest_ensure_response(
			array(
				'bild_id'         => $bild,
				'ziel'            => $d['ziel'],
				'vorher'          => $vorher,
				'url'             => wp_get_attachment_url( $bild ),
				'url_gross'       => wp_get_attachment_image_url( $bild, 'large' ),
				'alt'             => (string) get_post_meta( $bild, '_wp_attachment_image_alt', true ),
				'copyright_fehlt' => function_exists( 'ekg_copyright_fehlt' ) && ekg_copyright_fehlt( $bild ),
			)
		);
	}

	/** Angaben für das neue Bild: vom vorigen Stand desselben Designs, beim ersten Mal vom Startbild. */
	private static function angaben( int $bild, array $d ): void {
		$voriges = (int) $d['bild_id'] && wp_attachment_is_image( (int) $d['bild_id'] ) ? (int) $d['bild_id'] : 0;
		$quelle  = $voriges ?: (int) $d['start'];
		$lesen   = static fn( string $feld ) => $quelle ? get_post_meta( $quelle, $feld, true ) : '';
		$werte   = array(
			'_wp_attachment_image_alt'    => $lesen( '_wp_attachment_image_alt' ),
			EKG_Social_Images::FOCUS_META => $lesen( EKG_Social_Images::FOCUS_META ),
			'ekg_copyright'               => trim( (string) $lesen( 'ekg_copyright' ) ),
			'ekg_copyright_url'           => $lesen( 'ekg_copyright_url' ),
			// Canva-Bilder enthalten meistens Schrift. Wer den Haken entfernt, behält das beim nächsten Stand.
			'ekg_nicht_beschneiden'       => $voriges ? $lesen( 'ekg_nicht_beschneiden' ) : '1',
		);
		if ( ! $quelle ) {
			$werte['ekg_copyright']     = 'Canva';
			$werte['ekg_copyright_url'] = self::CANVA_URL;
		} elseif ( ! $voriges && $werte['ekg_copyright'] && ! str_contains( strtolower( $werte['ekg_copyright'] ), 'canva' ) ) {
			// Der Nachweis des Fotos muss bleiben. Fehlt er, bleibt das Feld leer und das Speichern verlangt ihn.
			$werte['ekg_copyright'] .= ', gestaltet mit Canva';
		}
		foreach ( array_filter( $werte ) as $feld => $wert ) {
			update_post_meta( $bild, $feld, wp_slash( $wert ) );
		}
	}

	/** Rückkehr aus Canva, die Signatur ist schon geprüft. Ohne Anmelde-Cookie, deshalb wird hier nichts geändert. */
	public static function rueckkehr( string $kennung, string $design_id ) {
		preg_match( '/^w(\d+)\.(\w+)$/', $kennung, $m );
		$d = $m ? self::designs( (int) $m[1] )[ $m[2] ] ?? null : null;
		if ( ! $d || $d['design_id'] !== $design_id ) {
			return EKG_Social_Canva::html_redirect( admin_url(), 'Dieses Canva-Design gehört zu keinem Bild mehr.' );
		}
		$editor = add_query_arg( array( 'post' => $d['post'], 'action' => 'edit', 'ekg_canva_bild' => $m[2] ), admin_url( 'post.php' ) );
		header( 'Content-Type: text/html; charset=utf-8' );
		header( 'Cache-Control: no-store' );
		?>
<!doctype html>
<html lang="de">
<meta charset="utf-8">
<meta name="viewport" content="width=device-width">
<title>Bild aus Canva</title>
<style>body{font:18px/1.5 system-ui,sans-serif;max-width:32em;margin:15vh auto;padding:0 1.5em;color:#1e1e1e}h1{font-size:1.4em}</style>
<h1 id="titel" role="status">Das Bild wird an den Editor übergeben …</h1>
<p id="text"><a href="<?php echo esc_url( $editor ); ?>">Weiter zum Editor</a></p>
<script>
( function () {
	const editor = <?php echo wp_json_encode( $editor, JSON_HEX_TAG ); ?>, schluessel = <?php echo wp_json_encode( $m[2], JSON_HEX_TAG ); ?>;
	const weiter = () => window.location.replace( editor );
	if ( ! window.BroadcastChannel ) {
		weiter();
		return;
	}
	const kanal = new BroadcastChannel( 'ekg-canva-bild' );
	const warten = setTimeout( weiter, 2500 );
	kanal.onmessage = ( e ) => {
		if ( e.data && 'da' === e.data.typ && schluessel === e.data.schluessel ) {
			clearTimeout( warten );
			document.getElementById( 'titel' ).textContent = 'Fertig. Das Bild erscheint gleich im Editor.';
			document.getElementById( 'text' ).textContent = 'Der Editor ist noch im anderen Tab offen. Diesen Tab können Sie schließen.';
			window.close();
		}
	};
	kanal.postMessage( { typ: 'zurueck', schluessel } );
}() );
</script>
		<?php
		exit;
	}
}
