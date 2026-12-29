<?php
defined( 'ABSPATH' ) || exit;

/**
 * Social Media → Was kommt an?: Zahlen zu den Beiträgen auf Instagram und Facebook, Monat für Monat.
 *
 * Einmal am Tag holt die Website die Zahlen von Meta, nur Summen, keine Namen. „Gefällt mir“ und Kommentare gehen mit der bestehenden
 * Verbindung, „gesehen“ und „erreicht“ brauchen zwei weitere Berechtigungen (EKG_Social_Meta::SCOPES_STATISTIK).
 * Google gibt zu einzelnen Beiträgen seit 2023 keine Zahlen mehr heraus.
 */
final class EKG_Social_Statistik {

	const OPTION = 'ekg_social_statistik';
	const HAKEN  = 'ekg_social_statistik_holen';
	const SEITE  = 'ekg-social-statistik';
	/** So lange ändern sich Zahlen noch spürbar. Danach bleibt der letzte Stand stehen. */
	const TAGE   = 60;
	const FELDER = array( 'gesehen', 'erreicht', 'gefaellt', 'kommentare', 'geteilt', 'gespeichert' );

	public static function init(): void {
		add_action( 'init', static function (): void {
			if ( ! wp_next_scheduled( self::HAKEN ) ) {
				wp_schedule_event( time() + 600, 'daily', self::HAKEN );
			}
		} );
		add_action( self::HAKEN, array( __CLASS__, 'holen' ) );
		add_action( 'admin_menu', array( __CLASS__, 'menue' ), 11 );
		add_action( 'admin_post_ekg_social_statistik', array( __CLASS__, 'jetzt' ) );
		register_deactivation_hook( EKG_SOCIAL_FILE, static fn() => wp_unschedule_hook( EKG_Social_Statistik::HAKEN ) );
	}

	/** @return array{stand: int, fehler: array<string,string>, beitraege: array<string,array>} */
	public static function daten(): array {
		return (array) get_option( self::OPTION, array() ) + array( 'stand' => 0, 'fehler' => array(), 'beitraege' => array() );
	}

	/* ---------- Holen ---------- */

	public static function holen(): void {
		$v = EKG_Social_Meta::connection();
		if ( empty( $v['page_id'] ) ) {
			return;
		}
		$beginn = time();
		$d      = self::daten();
		$fehler = array();
		foreach ( array( 'instagram', 'facebook' ) as $kanal ) {
			if ( 'instagram' === $kanal && empty( $v['ig_id'] ) ) {
				continue;
			}
			$liste = EKG_Social_Meta::beitraege( $kanal );
			if ( is_wp_error( $liste ) ) {
				$fehler[ $kanal ] = $liste->get_error_message();
				continue;
			}
			foreach ( $liste as $b ) {
				$k   = $kanal . ':' . $b['id'];
				$alt = $d['beitraege'][ $k ] ?? array();
				if ( $b['zeit'] < $beginn - 400 * DAY_IN_SECONDS || ( $alt && $b['zeit'] < $beginn - self::TAGE * DAY_IN_SECONDS && null !== ( $alt['erreicht'] ?? null ) ) ) {
					continue;
				}
				$b += array( 'kanal' => $kanal ) + array_fill_keys( self::FELDER, null );
				// Jeder Beitrag kostet einen Aufruf. Nach 30 Sekunden hört der Lauf damit auf, beim nächsten Mal geht es weiter.
				if ( ! empty( $v['statistik'] ) && empty( $fehler[ $kanal ] ) && time() - $beginn < 30 ) {
					$z = EKG_Social_Meta::zahlen( $kanal, $b['id'] );
					if ( is_wp_error( $z ) ) {
						$fehler[ $kanal ] = $z->get_error_message();
					} else {
						$b = array_filter( $z, 'is_int' ) + $b;
					}
				}
				foreach ( self::FELDER as $f ) {   // einmal bekannte Zahlen nicht durch „unbekannt“ ersetzen
					$b[ $f ] ??= $alt[ $f ] ?? null;
				}
				$d['beitraege'][ $k ] = $b;
			}
		}
		$d['beitraege'] = array_filter( $d['beitraege'], static fn( array $b ): bool => $b['zeit'] > $beginn - 400 * DAY_IN_SECONDS );
		uasort( $d['beitraege'], static fn( array $a, array $b ): int => $b['zeit'] <=> $a['zeit'] );
		update_option( self::OPTION, array( 'stand' => $beginn, 'fehler' => $fehler, 'beitraege' => $d['beitraege'] ), false );
	}

	/* ---------- Auswerten ---------- */

	/** @return array<string,int> Nummer oder Adresse eines gesendeten Beitrags => Inhalt der Website */
	private static function zuordnung(): array {
		$zu = array();
		foreach ( EKG_Social_Planung::liste( array( 'fertig', 'fehler' ), 0, 500 ) as $s ) {
			foreach ( $s->ergebnis as $e ) {
				foreach ( array( $e['id'] ?? '', untrailingslashit( $e['url'] ?? '' ), basename( untrailingslashit( $e['url'] ?? '' ) ) ) as $k ) {
					if ( $k ) {
						$zu[ $k ] = $s->post_id;
					}
				}
			}
		}
		return $zu;
	}

	/** Beiträge eines Zeitraums, neueste zuerst, mit Titel und Art des Inhalts, falls sie von der Website kamen. */
	public static function beitraege( int $von, int $bis ): array {
		$zu    = self::zuordnung();
		$liste = array();
		foreach ( self::daten()['beitraege'] as $b ) {
			if ( $b['zeit'] < $von || $b['zeit'] >= $bis ) {
				continue;
			}
			$id   = $zu[ $b['id'] ] ?? $zu[ untrailingslashit( $b['url'] ) ] ?? 0;
			$post = $id ? get_post( $id ) : null;
			$b['post']  = $post ? $post->ID : 0;
			$b['titel'] = $post ? $post->post_title : ( $b['text'] ?: 'Beitrag ohne Text' );
			$quelle     = $post ? get_post( (int) get_post_meta( $post->ID, EKG_Social_Woche::QUELLE, true ) ?: $post->ID ) : null;
			$b['art']   = $quelle ? EKG_Social_Woche::art( $quelle ) : 'direkt gepostet';
			$liste[]    = $b;
		}
		return $liste;
	}

	/** Wie gut kam ein Beitrag an? Erreichte Menschen, sonst Reaktionen. */
	private static function wert( array $b ): int {
		return (int) ( $b['erreicht'] ?? $b['gesehen'] ?? ( (int) $b['gefaellt'] + (int) $b['kommentare'] ) );
	}

	/** Für den Wochenvorschlag: Was kam auf Instagram gut an, was weniger? Leer, solange es zu wenige Beiträge für einen Vergleich gibt. */
	public static function gelernt(): string {
		$liste = array_filter( self::beitraege( time() - YEAR_IN_SECONDS, time() - 3 * DAY_IN_SECONDS ), static fn( array $b ): bool => 'instagram' === $b['kanal'] );
		// Nur vergleichen, was mit demselben Maß gemessen ist.
		$mit   = array_filter( $liste, static fn( array $b ): bool => null !== $b['erreicht'] );
		$liste = count( $mit ) >= 5 ? $mit : ( $mit ? array() : $liste );
		if ( count( $liste ) < 5 ) {
			return '';
		}
		usort( $liste, static fn( array $a, array $b ): int => self::wert( $b ) <=> self::wert( $a ) );
		$zeile = static fn( array $b ): string => '- „' . wp_html_excerpt( $b['titel'], 80, ' …' ) . '“ (' . $b['art'] . '): ' . ( null !== $b['erreicht'] ? $b['erreicht'] . ' erreicht, ' : '' ) . (int) $b['gefaellt'] . ' Gefällt mir';
		return "Kam gut an:\n" . implode( "\n", array_map( $zeile, array_slice( $liste, 0, 3 ) ) ) . "\nKam weniger an:\n" . implode( "\n", array_map( $zeile, array_slice( $liste, -2 ) ) );
	}

	/** Summen eines Monats. null heißt: keine Angabe. */
	private static function summen( array $liste ): array {
		$s = array( 'anzahl' => count( $liste ) );
		foreach ( self::FELDER as $f ) {
			$da      = array_filter( array_column( $liste, $f ), 'is_int' );
			$s[ $f ] = $da ? array_sum( $da ) : null;
		}
		return $s;
	}

	/* ---------- Seite ---------- */

	public static function url( string $monat = '' ): string {
		return admin_url( 'edit.php?post_type=' . EKG_Social_Beitrag::TYP . '&page=' . self::SEITE . ( $monat ? '&monat=' . $monat : '' ) );
	}

	public static function menue(): void {
		if ( ekg_social_darf( get_current_user_id() ) ) {
			add_submenu_page( 'edit.php?post_type=' . EKG_Social_Beitrag::TYP, 'Was kommt an?', 'Was kommt an?', 'edit_posts', self::SEITE, array( __CLASS__, 'seite' ) );
		}
	}

	/** „Jetzt aktualisieren“: im Hintergrund, die Seite zeigt es beim nächsten Laden. */
	public static function jetzt(): void {
		check_admin_referer( 'ekg_social_statistik' );
		if ( ! current_user_can( 'publish_posts' ) || ! ekg_social_darf( get_current_user_id() ) ) {
			wp_die( 'Keine Berechtigung.', '', array( 'response' => 403 ) );
		}
		wp_schedule_single_event( time() - 1, self::HAKEN );
		spawn_cron();
		wp_safe_redirect( add_query_arg( 'laeuft', 1, self::url() ) );
		exit;
	}

	private static function zahl( ?int $n ): string {
		return null === $n ? '<span aria-hidden="true">–</span><span class="screen-reader-text">keine Angabe</span>' : esc_html( number_format_i18n( $n ) );
	}

	public static function seite(): void {
		$d       = self::daten();
		$v       = EKG_Social_Meta::connection();
		$tz      = wp_timezone();
		$wahl    = is_string( $_GET['monat'] ?? null ) && preg_match( '/^20\d\d-(0[1-9]|1[0-2])$/', $_GET['monat'] ) ? $_GET['monat'] : wp_date( 'Y-m' );
		$anfang  = new DateTimeImmutable( $wahl . '-01 00:00', $tz );
		$ende    = $anfang->modify( '+1 month' );
		$davor   = $anfang->modify( '-1 month' );
		$monat   = static fn( DateTimeImmutable $m ): string => wp_date( 'F Y', $m->getTimestamp() );
		$liste   = self::beitraege( $anfang->getTimestamp(), $ende->getTimestamp() );
		$s       = self::summen( $liste );
		$alt     = self::summen( self::beitraege( $davor->getTimestamp(), $anfang->getTimestamp() ) );
		$verwalt = current_user_can( 'manage_options' );

		echo '<style>.ekg-st-kacheln{display:grid;grid-template-columns:repeat(auto-fit,minmax(150px,1fr));gap:12px;max-width:60rem;margin:16px 0}.ekg-st-kacheln div{background:#fff;border:1px solid #c3c4c7;padding:12px 14px}.ekg-st-kacheln dt{color:#50575e}.ekg-st-kacheln dd{margin:4px 0 0;font-size:26px;font-weight:600;line-height:1.2;color:#1d2327}.ekg-st-kacheln small{display:block;font-size:12px;font-weight:400;color:#50575e}.ekg-st-monate{display:flex;flex-wrap:wrap;gap:12px;align-items:center;margin:14px 0}.ekg-st-monate strong{font-size:16px}.ekg-st td,.ekg-st th{vertical-align:top}.ekg-st .z{text-align:right;font-variant-numeric:tabular-nums}@media(max-width:782px){.ekg-st thead{display:none}.ekg-st tr,.ekg-st td{display:block}.ekg-st td{padding:4px 10px}.ekg-st .z{text-align:left}.ekg-st .z::before{content:attr(data-name) ": "}}</style>';
		echo '<div class="wrap"><h1>Was kommt an?</h1><p style="max-width:46rem">Wie viele Menschen die Beiträge auf Instagram und Facebook gesehen haben. Die Website holt die Zahlen einmal am Tag. Gezählt wird immer der Monat, in dem ein Beitrag erschienen ist.</p>';
		if ( isset( $_GET['laeuft'] ) ) {
			echo '<div class="notice notice-info"><p>Die Zahlen werden gerade geholt. Laden Sie die Seite in einer Minute neu.</p></div>';
		}
		if ( empty( $v['page_id'] ) ) {
			echo '<div class="notice notice-warning inline"><p>Facebook und Instagram sind noch nicht verbunden.' . ( $verwalt ? ' <a href="' . esc_url( EKG_Social_Settings::page_url() ) . '">Zu den Einstellungen</a>' : '' ) . '</p></div>';
		} elseif ( empty( $v['statistik'] ) ) {
			echo '<div class="notice notice-info inline"><p><strong>„Gesehen“ und „Erreicht“ fehlen noch.</strong> Bisher sind nur „Gefällt mir“ und Kommentare zu sehen. Für mehr braucht die Verbindung zu Meta eine zusätzliche Erlaubnis.' . ( $verwalt ? ' <a href="' . esc_url( EKG_Social_Settings::page_url() ) . '#statistik">So geht es</a>' : ' Bitte die Administration darum.' ) . '</p></div>';
		}
		foreach ( $d['fehler'] as $kanal => $text ) {
			echo '<div class="notice notice-warning inline"><p>' . esc_html( ( EKG_Social_Uebersicht::KANAELE[ $kanal ] ?? $kanal ) . ': Beim letzten Abruf fehlten Zahlen. Meldung: ' . $text ) . '</p></div>';
		}

		echo '<nav class="ekg-st-monate" aria-label="Monat"><a class="button" href="' . esc_url( self::url( $davor->format( 'Y-m' ) ) ) . '">← ' . esc_html( $monat( $davor ) ) . '</a><strong aria-current="page">' . esc_html( $monat( $anfang ) ) . '</strong>'
			. ( $ende->getTimestamp() <= time() ? '<a class="button" href="' . esc_url( self::url( $ende->format( 'Y-m' ) ) ) . '">' . esc_html( $monat( $ende ) ) . ' →</a>' : '' ) . '</nav>';
		echo '<dl class="ekg-st-kacheln">';
		foreach ( array( 'anzahl' => 'Beiträge', 'gesehen' => 'Gesehen', 'gefaellt' => 'Gefällt mir', 'kommentare' => 'Kommentare', 'geteilt' => 'Weitergeleitet' ) as $f => $name ) {
			echo '<div><dt>' . esc_html( $name ) . '</dt><dd>' . self::zahl( $s[ $f ] ) . '<small>' . esc_html( $monat( $davor ) ) . ': ' . self::zahl( $alt[ $f ] ) . '</small></dd></div>';   // phpcs:ignore
		}
		echo '</dl>';

		if ( $liste ) {
			usort( $liste, static fn( array $a, array $b ): int => self::wert( $b ) <=> self::wert( $a ) );
			echo '<h2>Was am besten ankam</h2><table class="widefat striped ekg-st" style="max-width:72rem"><thead><tr><th scope="col">Beitrag</th><th scope="col">Kanal</th><th scope="col">Erschienen</th>';
			$spalten = array( 'gesehen' => 'Gesehen', 'erreicht' => 'Erreicht', 'gefaellt' => 'Gefällt mir', 'kommentare' => 'Kommentare', 'geteilt' => 'Weitergeleitet', 'gespeichert' => 'Gemerkt' );
			foreach ( $spalten as $name ) {
				echo '<th scope="col" class="z">' . esc_html( $name ) . '</th>';
			}
			echo '</tr></thead><tbody>';
			foreach ( $liste as $b ) {
				echo '<tr><td><strong>' . ( $b['url'] ? '<a href="' . esc_url( $b['url'] ) . '">' . esc_html( $b['titel'] ) . '</a>' : esc_html( $b['titel'] ) ) . '</strong><br><span class="description">' . esc_html( $b['art'] ) . '</span></td><td>' . esc_html( EKG_Social_Uebersicht::KANAELE[ $b['kanal'] ] ) . '</td><td>' . esc_html( wp_date( 'd.m.Y', $b['zeit'] ) ) . '</td>';
				foreach ( $spalten as $f => $name ) {
					echo '<td class="z" data-name="' . esc_attr( $name ) . '">' . self::zahl( $b[ $f ] ) . '</td>';   // phpcs:ignore
				}
				echo '</tr>';
			}
			echo '</tbody></table>';
		} else {
			echo '<p>' . ( $d['stand'] ? 'In diesem Monat ist auf Instagram und Facebook nichts erschienen.' : 'Es sind noch keine Zahlen da.' ) . '</p>';
		}
		echo '<h2>Gut zu wissen</h2><ul style="list-style:disc;padding-left:20px;max-width:46rem"><li><strong>Gesehen</strong> zählt jede Anzeige, <strong>Erreicht</strong> jeden Menschen nur einmal (von Meta geschätzt).</li><li>Beiträge sammeln noch einige Tage Zahlen. Vergleichen Sie deshalb erst nach etwa einer Woche.</li><li>Facebook nennt „Gesehen“ und „Erreicht“ erst, wenn die Seite mindestens 100 „Gefällt mir“ hat.</li><li>Google gibt zu einzelnen Beiträgen keine Zahlen heraus. Sie stehen nur im Google-Unternehmensprofil selbst.</li><li>Ab fünf Beiträgen auf Instagram berücksichtigt auch der Wochenvorschlag, was gut ankam.</li></ul>';
		echo '<p class="description">' . esc_html( $d['stand'] ? 'Stand: ' . wp_date( 'd.m.Y, H:i', $d['stand'] ) . ' Uhr' : 'Noch nie abgerufen.' ) . '</p>';
		if ( ! empty( $v['page_id'] ) && current_user_can( 'publish_posts' ) ) {
			echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="ekg_social_statistik">' . wp_nonce_field( 'ekg_social_statistik', '_wpnonce', true, false ) . '<button class="button">Jetzt aktualisieren</button></form>';   // phpcs:ignore
		}
		echo '</div>';
	}
}
