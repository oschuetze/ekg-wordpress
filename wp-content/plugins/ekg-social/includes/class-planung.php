<?php
defined( 'ABSPATH' ) || exit;

/**
 * Planung: zu einem Zeitpunkt senden. Eine Zeile je Sendung, auch für sofort Gesendetes (daraus entsteht die Übersicht).
 *
 * stand: geplant → laeuft → fertig | fehler, oder gestoppt (absichtlich nicht gesendet).
 * Texte und Bild stehen am Beitrag, nicht hier. Es geht also hinaus, was beim Senden dort steht.
 */
final class EKG_Social_Planung {

	const HAKEN     = 'ekg_social_faellig';
	const NACHSEHEN = 'ekg_social_nachsehen';
	/** Kommt ein Beitrag später als das, passt er meist nicht mehr („Heute Abend …“). */
	const FRIST     = 12 * HOUR_IN_SECONDS;

	public static function init(): void {
		add_action( 'init', array( __CLASS__, 'einrichten' ), 5 );
		add_action( self::HAKEN, array( __CLASS__, 'abarbeiten' ) );
		add_action( self::NACHSEHEN, array( __CLASS__, 'abarbeiten' ) );
		add_action( 'rest_api_init', array( __CLASS__, 'routen' ) );
		add_action( 'deleted_post', array( __CLASS__, 'beitrag_geloescht' ) );
		register_deactivation_hook( EKG_SOCIAL_FILE, static function (): void {
			wp_clear_scheduled_hook( EKG_Social_Planung::NACHSEHEN );
			wp_unschedule_hook( EKG_Social_Planung::HAKEN );
		} );
	}

	public static function tabelle(): string {
		return $GLOBALS['wpdb']->prefix . 'ekg_social_sendungen';
	}

	public static function einrichten(): void {
		if ( '1' !== get_option( 'ekg_social_tabelle' ) ) {
			require_once ABSPATH . 'wp-admin/includes/upgrade.php';
			dbDelta( 'CREATE TABLE ' . self::tabelle() . ' (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  post_id bigint(20) unsigned NOT NULL,
  zeit bigint(20) NOT NULL,
  stand varchar(20) NOT NULL,
  kanaele varchar(100) NOT NULL,
  ergebnis longtext NOT NULL,
  grund text NOT NULL,
  nutzer bigint(20) unsigned NOT NULL DEFAULT 0,
  PRIMARY KEY  (id),
  KEY post_id (post_id),
  KEY stand_zeit (stand,zeit)
) ' . $GLOBALS['wpdb']->get_charset_collate() . ';' );
			update_option( 'ekg_social_tabelle', '1' );
		}
		// Falls eine einzelne Aufgabe verloren geht (z. B. Plugin kurz abgeschaltet), findet diese sie wieder.
		if ( ! wp_next_scheduled( self::NACHSEHEN ) ) {
			wp_schedule_event( time() + 300, 'hourly', self::NACHSEHEN );
		}
	}

	/* ---------- Lesen ---------- */

	private static function zeile( ?object $z ): ?object {
		if ( $z ) {
			foreach ( array( 'id', 'post_id', 'zeit', 'nutzer' ) as $f ) {
				$z->$f = (int) $z->$f;
			}
			$z->kanaele  = array_filter( explode( ',', $z->kanaele ) );
			$z->ergebnis = (array) json_decode( $z->ergebnis, true );
		}
		return $z;
	}

	public static function eine( int $id ): ?object {
		global $wpdb;
		return self::zeile( $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . self::tabelle() . ' WHERE id = %d', $id ) ) );   // phpcs:ignore
	}

	/** @return object[] */
	public static function liste( array $staende, int $post_id = 0, int $anzahl = 100, int $ab = 0 ): array {
		global $wpdb;
		$in  = implode( ',', array_fill( 0, count( $staende ), '%s' ) );
		$auf = in_array( 'geplant', $staende, true ) ? 'ASC' : 'DESC';
		$sql = 'SELECT * FROM ' . self::tabelle() . " WHERE stand IN ($in)" . ( $post_id ? ' AND post_id = ' . $post_id : '' ) . " ORDER BY zeit $auf, id $auf LIMIT %d OFFSET %d";
		return array_map( array( __CLASS__, 'zeile' ), $wpdb->get_results( $wpdb->prepare( $sql, ...array_merge( $staende, array( $anzahl, $ab ) ) ) ) );   // phpcs:ignore
	}

	public static function anzahl( array $staende ): int {
		global $wpdb;
		$in = implode( ',', array_fill( 0, count( $staende ), '%s' ) );
		return (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM ' . self::tabelle() . " WHERE stand IN ($in)", ...$staende ) );   // phpcs:ignore
	}

	/** @return array<int,int> Beitrag => nächster geplanter Zeitpunkt */
	public static function naechste(): array {
		global $wpdb;
		return array_map( 'intval', array_column( $wpdb->get_results( 'SELECT post_id, MIN(zeit) AS zeit FROM ' . self::tabelle() . " WHERE stand = 'geplant' GROUP BY post_id", ARRAY_A ), 'zeit', 'post_id' ) );   // phpcs:ignore
	}

	/** Was ohne Freigabe nicht hinausgeht: Vorbereitetes und alles, was schon eingeplant ist. Das Dringendste zuerst.
	 *  @return array<array{post: WP_Post, zeit: int}> zeit = 0: noch nicht eingeplant */
	public static function ohne_freigabe(): array {
		$zeiten = self::naechste();
		$offen  = array( 'pending', 'draft' );
		$posts  = get_posts( array( 'post_type' => EKG_Social_Beitrag::TYP, 'post_status' => $offen, 'numberposts' => -1 ) );
		if ( $zeiten ) {
			$posts = array_merge( $posts, get_posts( array( 'post_type' => array_diff( ekg_social_post_types(), array( EKG_Social_Beitrag::TYP ) ), 'post_status' => $offen, 'post__in' => array_keys( $zeiten ), 'numberposts' => -1 ) ) );
		}
		$liste = array_map( static fn( WP_Post $p ): array => array( 'post' => $p, 'zeit' => $zeiten[ $p->ID ] ?? 0 ), $posts );
		$rang  = static fn( array $e ): array => array( $e['zeit'] ?: PHP_INT_MAX, 'pending' === $e['post']->post_status ? 0 : 1, $e['post']->post_modified );
		usort( $liste, static fn( array $a, array $b ): int => $rang( $a ) <=> $rang( $b ) );
		return $liste;
	}

	public static function zeit_text( int $zeit ): string {
		return wp_date( 'D, j. F Y, H:i', $zeit ) . ' Uhr';
	}

	/* ---------- Ändern ---------- */

	/** @return int|WP_Error Zeitstempel zu „2027-01-10T17:00“ in der Zeitzone der Website */
	public static function zeit_lesen( string $eingabe ) {
		$d = DateTimeImmutable::createFromFormat( '!Y-m-d\TH:i', $eingabe, wp_timezone() );
		if ( ! $d || $d->format( 'Y-m-d\TH:i' ) !== $eingabe ) {
			return new WP_Error( 'ekg_social_zeit', 'Bitte Tag und Uhrzeit angeben.', array( 'status' => 400 ) );
		}
		if ( $d->getTimestamp() <= time() ) {
			return new WP_Error( 'ekg_social_zeit', 'Der Zeitpunkt liegt in der Vergangenheit.', array( 'status' => 400 ) );
		}
		if ( $d->getTimestamp() > time() + 2 * YEAR_IN_SECONDS ) {
			return new WP_Error( 'ekg_social_zeit', 'Der Zeitpunkt liegt mehr als zwei Jahre in der Zukunft. Bitte das Jahr prüfen.', array( 'status' => 400 ) );
		}
		return $d->getTimestamp();
	}

	/** @return int|WP_Error Nummer der Planung */
	public static function planen( WP_Post $post, array $kanaele, string $eingabe, int $nutzer = 0 ) {
		if ( ekg_social_arbeitskopie( $post->ID ) ) {
			return new WP_Error( 'ekg_social_kopie', 'Das ist eine Änderung, die noch auf Freigabe wartet. Bitte am veröffentlichten Inhalt planen.', array( 'status' => 400 ) );
		}
		$zeit = self::zeit_lesen( $eingabe );
		if ( is_wp_error( $zeit ) ) {
			return $zeit;
		}
		$status  = EKG_Social_Settings::status();
		$kanaele = array_values( array_filter( array_intersect( EKG_Social_Share::KANAELE, $kanaele ), static fn( $k ) => $status['testmodus'] || $status[ $k ]['bereit'] ) );
		if ( ! $kanaele ) {
			return new WP_Error( 'ekg_social_kanal', 'Bitte mindestens einen verbundenen Kanal wählen.', array( 'status' => 400 ) );
		}
		foreach ( self::liste( array( 'geplant' ), $post->ID ) as $p ) {
			if ( abs( $p->zeit - $zeit ) < HOUR_IN_SECONDS && array_intersect( $p->kanaele, $kanaele ) ) {
				return new WP_Error( 'ekg_social_doppelt', 'Dieser Beitrag ist für ' . self::zeit_text( $p->zeit ) . ' schon eingeplant.', array( 'status' => 409 ) );
			}
		}
		$id = self::eintragen( $post->ID, $zeit, 'geplant', $kanaele, array(), $nutzer ?: get_current_user_id() );
		if ( ! $id ) {
			return new WP_Error( 'ekg_social_db', 'Die Planung konnte nicht gespeichert werden.', array( 'status' => 500 ) );
		}
		self::wecken( $id, $zeit );
		return $id;
	}

	private static function eintragen( int $post_id, int $zeit, string $stand, array $kanaele, array $ergebnis, int $nutzer ): int {
		global $wpdb;
		$wpdb->insert( self::tabelle(), array(
			'post_id'  => $post_id,
			'zeit'     => $zeit,
			'stand'    => $stand,
			'kanaele'  => implode( ',', $kanaele ),
			'ergebnis' => wp_json_encode( $ergebnis ),
			'grund'    => '',
			'nutzer'   => $nutzer,
		) );
		return (int) $wpdb->insert_id;
	}

	private static function wecken( int $id, int $zeit ): void {
		wp_clear_scheduled_hook( self::HAKEN, array( $id ) );
		wp_schedule_single_event( $zeit, self::HAKEN, array( $id ) );
	}

	/** Nur was noch geplant ist, lässt sich ändern. Die Bedingung steht im SQL, damit es sich nicht mit dem Senden überschneidet. */
	private static function wechsel( int $id, string $von, array $neu ): bool {
		global $wpdb;
		return 1 === (int) $wpdb->update( self::tabelle(), $neu, array( 'id' => $id, 'stand' => $von ) );
	}

	/** @return true|WP_Error */
	public static function verschieben( int $id, string $eingabe ) {
		$zeit = self::zeit_lesen( $eingabe );
		if ( is_wp_error( $zeit ) ) {
			return $zeit;
		}
		$p = self::eine( $id );
		if ( ! $p || 'geplant' !== $p->stand || ( $p->zeit !== $zeit && ! self::wechsel( $id, 'geplant', array( 'zeit' => $zeit ) ) ) ) {
			return new WP_Error( 'ekg_social_weg', 'Diese Planung gibt es nicht mehr. Vielleicht ist der Beitrag schon gesendet.', array( 'status' => 409 ) );
		}
		self::wecken( $id, $zeit );
		return true;
	}

	/** @return true|WP_Error */
	public static function loeschen( int $id ) {
		global $wpdb;
		if ( ! $wpdb->delete( self::tabelle(), array( 'id' => $id, 'stand' => 'geplant' ) ) ) {
			return new WP_Error( 'ekg_social_weg', 'Diese Planung gibt es nicht mehr. Vielleicht ist der Beitrag schon gesendet.', array( 'status' => 409 ) );
		}
		wp_clear_scheduled_hook( self::HAKEN, array( $id ) );
		return true;
	}

	public static function beitrag_geloescht( int $post_id ): void {
		foreach ( self::liste( array( 'geplant' ), $post_id ) as $p ) {
			self::loeschen( $p->id );
		}
	}

	/** Sofort Gesendetes erscheint ebenfalls in der Übersicht. */
	public static function merken( int $post_id, array $ergebnisse, array $daten ): void {
		self::eintragen( $post_id, time(), self::stand_von( $ergebnisse ), array_keys( $ergebnisse ), self::kurz( $ergebnisse, $daten ), get_current_user_id() );
	}

	private static function stand_von( array $ergebnisse ): string {
		return array_filter( $ergebnisse, static fn( $e ) => ! $e['ok'] ) ? 'fehler' : 'fertig';
	}

	private static function kurz( array $ergebnisse, array $daten ): array {
		foreach ( $ergebnisse as $kanal => $e ) {
			$ergebnisse[ $kanal ] = array( 'ok' => $e['ok'], 'test' => $e['test'], 'url' => $e['url'] ?? '', 'id' => $e['id'] ?? '', 'fehler' => $e['fehler'] ?? '', 'text' => $daten[ $kanal ]['text'] );
		}
		return $ergebnisse;
	}

	/* ---------- Senden ---------- */

	/** Alles Fällige der Reihe nach. Läuft über WP-Cron, also ohne angemeldete Person. */
	public static function abarbeiten(): void {
		global $wpdb;
		// Abgebrochen mitten im Senden: nicht wiederholen, sonst steht der Beitrag womöglich doppelt da.
		foreach ( self::liste( array( 'laeuft' ) ) as $p ) {
			if ( (int) ( $p->ergebnis['seit'] ?? 0 ) < time() - 15 * MINUTE_IN_SECONDS ) {
				self::beenden( $p, 'laeuft', 'fehler', 'Das Senden wurde unterbrochen. Bitte auf den Kanälen nachsehen, ob der Beitrag erschienen ist.' );
			}
		}
		$faellig = $wpdb->get_col( $wpdb->prepare( 'SELECT id FROM ' . self::tabelle() . " WHERE stand = 'geplant' AND zeit <= %d ORDER BY zeit, id LIMIT 20", time() ) );   // phpcs:ignore
		foreach ( $faellig as $id ) {
			$p = self::eine( (int) $id );
			if ( $p && 'geplant' === $p->stand ) {
				self::senden( $p );
			}
		}
	}

	private static function senden( object $p ): void {
		$zu_spaet = time() - $p->zeit > self::FRIST;
		$post     = get_post( $p->post_id );
		if ( $post && 'future' === $post->post_status && ! $zu_spaet ) {
			check_and_publish_future_post( $post->ID );   // gleiche Uhrzeit wie der Beitrag selbst: erst veröffentlichen, dann teilen
			$post = get_post( $p->post_id );
		}
		if ( ! $post || 'publish' !== $post->post_status ) {
			if ( ! $post || 'trash' === $post->post_status || $zu_spaet ) {
				self::beenden( $p, 'geplant', 'gestoppt', $post && 'trash' !== $post->post_status ? 'Der Beitrag war zum geplanten Zeitpunkt noch nicht freigegeben.' : 'Der Beitrag liegt im Papierkorb.' );
			}
			return;   // bis zum Ende der Frist auf die Freigabe warten
		}
		if ( $zu_spaet ) {
			self::beenden( $p, 'geplant', 'gestoppt', 'Die Website konnte den Beitrag nicht rechtzeitig senden. Nach mehr als zwölf Stunden geht er nicht mehr von selbst hinaus.' );
			return;
		}
		if ( get_post_meta( $post->ID, 'ekg_abgesagt', true ) ) {
			self::beenden( $p, 'geplant', 'gestoppt', 'Der Termin ist abgesagt.' );
			return;
		}
		$anlass = EKG_Social_Woche::anlass_geaendert( $post );
		if ( $anlass ) {
			self::beenden( $p, 'geplant', 'gestoppt', $anlass );
			return;
		}
		$t    = EKG_Social_Vorschlag::termin( $post );
		$ende = $t['beginn'] ? date_create_immutable( $t['ende'] ?: $t['beginn'], wp_timezone() ) : false;
		if ( $ende && $ende->getTimestamp() < time() && $ende->getTimestamp() >= $p->zeit ) {
			self::beenden( $p, 'geplant', 'gestoppt', 'Der Termin war schon vorbei, als die Website den Beitrag senden konnte.' );
			return;
		}
		// Wer die Zeile zuerst umstellt, sendet. Zwei gleichzeitige Aufrufe senden also nie doppelt.
		if ( ! self::wechsel( $p->id, 'geplant', array( 'stand' => 'laeuft', 'ergebnis' => wp_json_encode( array( 'seit' => time() ) ) ) ) ) {
			return;
		}
		if ( function_exists( 'set_time_limit' ) ) {
			@set_time_limit( 180 );   // phpcs:ignore
		}
		$daten      = EKG_Social_Vorschlag::effektiv( $post );
		$person     = get_userdata( $p->nutzer );
		$ergebnisse = EKG_Social_Share::senden( $post, $p->kanaele, $daten, $person ? $person->display_name . ' (geplant)' : 'Planung' );
		if ( is_wp_error( $ergebnisse ) ) {   // jemand teilt gerade von Hand
			self::wechsel( $p->id, 'laeuft', array( 'stand' => 'geplant', 'ergebnis' => '[]' ) );
			return;
		}
		$p->ergebnis = self::kurz( $ergebnisse, $daten );
		$fehler      = array();
		foreach ( $ergebnisse as $kanal => $e ) {
			if ( ! $e['ok'] ) {
				$fehler[] = EKG_Social_Uebersicht::KANAELE[ $kanal ] . ': ' . $e['fehler'];
			}
		}
		self::beenden( $p, 'laeuft', self::stand_von( $ergebnisse ), implode( "\n", $fehler ) );
	}

	private static function beenden( object $p, string $von, string $stand, string $grund ): void {
		$neu = array( 'stand' => $stand, 'grund' => $grund, 'ergebnis' => wp_json_encode( array_diff_key( $p->ergebnis, array( 'seit' => 1 ) ) ) );
		if ( ! self::wechsel( $p->id, $von, $neu ) || 'fertig' === $stand ) {
			return;
		}
		$person = get_userdata( $p->nutzer );
		$titel  = get_post_field( 'post_title', $p->post_id, 'raw' ) ?: 'Beitrag';
		wp_mail(
			$person ? $person->user_email : ( get_post_meta( $p->post_id, EKG_Social_Woche::FREI_VON, true ) ?: get_option( 'admin_email' ) ),   // freigegeben über den Link in der Mail, ohne Konto
			'Nicht geteilt: ' . $titel,
			sprintf( "Ein geplanter Social-Media-Beitrag ist nicht oder nur zum Teil erschienen.\n\n%s\nGeplant für %s\n\n%s\n\nAnsehen und neu planen:\n%s", $titel, self::zeit_text( $p->zeit ), $grund, EKG_Social_Uebersicht::url( 'fehler' ) )
		);
	}

	/* ---------- Schnittstelle für die Seitenleiste ---------- */

	public static function routen(): void {
		$darf = array( 'EKG_Social_Share', 'can_share' );
		register_rest_route( 'ekg-social/v1', '/planung/(?P<id>\d+)', array(
			array(
				'methods'             => 'GET',
				'callback'            => static fn( WP_REST_Request $r ) => self::antwort( (int) $r['id'] ),
				'permission_callback' => static fn( WP_REST_Request $r ) => current_user_can( 'edit_post', (int) $r['id'] ),
			),
			array(
				'methods'             => 'POST',
				'callback'            => static function ( WP_REST_Request $r ) {
					$ok = self::planen( get_post( (int) $r['id'] ), (array) $r['kanaele'], (string) $r['zeit'] );
					return is_wp_error( $ok ) ? $ok : self::antwort( (int) $r['id'] );
				},
				'permission_callback' => $darf,
				'args'                => array(
					'kanaele' => array( 'type' => 'array', 'items' => array( 'type' => 'string', 'enum' => EKG_Social_Share::KANAELE ), 'required' => true ),
					'zeit'    => array( 'type' => 'string', 'required' => true ),
				),
			),
		) );
		register_rest_route( 'ekg-social/v1', '/planung/(?P<id>\d+)/(?P<nr>\d+)', array(
			'methods'             => 'DELETE',
			'callback'            => static function ( WP_REST_Request $r ) {
				$p  = self::eine( (int) $r['nr'] );
				$ok = $p && $p->post_id === (int) $r['id'] ? self::loeschen( $p->id ) : new WP_Error( 'ekg_social_weg', 'Diese Planung gibt es nicht.', array( 'status' => 404 ) );
				return is_wp_error( $ok ) ? $ok : self::antwort( (int) $r['id'] );
			},
			'permission_callback' => $darf,
		) );
	}

	private static function antwort( int $post_id ): WP_REST_Response {
		return rest_ensure_response( array_map( static fn( $p ) => array(
			'id'      => $p->id,
			'zeit'    => self::zeit_text( $p->zeit ),
			'kanaele' => array_values( $p->kanaele ),
			'nutzer'  => get_userdata( $p->nutzer )->display_name ?? '',
		), self::liste( array( 'geplant' ), $post_id ) ) );
	}
}
