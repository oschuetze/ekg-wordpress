<?php
defined( 'ABSPATH' ) || exit;

/** Social Media → Geplant & gesendet: Zeiten ändern, Planung löschen, alte Beiträge noch einmal planen. */
final class EKG_Social_Uebersicht {

	const SEITE   = 'ekg-social-planung';
	const KANAELE = array( 'facebook' => 'Facebook', 'instagram' => 'Instagram', 'google' => 'Google-Profil' );
	const REITER  = array(
		'geplant'  => array( 'Geplant', array( 'geplant', 'laeuft' ) ),
		'freigabe' => array( 'Freigabe fehlt', array() ),
		'gesendet' => array( 'Gesendet', array( 'fertig' ) ),
		'fehler'   => array( 'Nicht gesendet', array( 'fehler', 'gestoppt' ) ),
	);
	const JE_SEITE = 30;

	public static function init(): void {
		add_action( 'admin_menu', array( __CLASS__, 'menue' ) );
		add_action( 'admin_menu', static function (): void {
			if ( ekg_social_darf( get_current_user_id() ) ) {
				add_submenu_page( 'edit.php?post_type=' . EKG_Social_Beitrag::TYP, 'Einstellungen', 'Einstellungen', 'manage_options', 'options-general.php?page=' . EKG_Social_Settings::PAGE );   // nur ein Verweis
			}
		}, 12 );
		add_action( 'admin_post_ekg_social_planung', array( __CLASS__, 'speichern' ) );
		add_filter( 'ekg_dashboard', static fn( array $k ): array => $k + array(
			'social' => array( 'titel' => 'Geplante Beiträge', 'darf' => current_user_can( 'edit_posts' ) && ekg_social_darf( get_current_user_id() ), 'inhalt' => array( __CLASS__, 'kasten' ), 'spalte' => 'column3' ),
		) );
		add_action( 'admin_init', static function (): void {
			foreach ( array( EKG_Social_Beitrag::TYP, 'post', 'veranstaltung' ) as $typ ) {
				add_filter( "manage_{$typ}_posts_columns", static fn( array $s ): array => $s + array( 'ekg_geteilt' => 'Social Media' ) );
				add_action( "manage_{$typ}_posts_custom_column", array( __CLASS__, 'spalte' ), 10, 2 );
			}
		} );
	}

	public static function url( string $reiter = 'geplant' ): string {
		return admin_url( 'edit.php?post_type=' . EKG_Social_Beitrag::TYP . '&page=' . self::SEITE . ( 'geplant' === $reiter ? '' : '&reiter=' . $reiter ) );
	}

	public static function menue(): void {
		if ( ! ekg_social_darf( get_current_user_id() ) ) {
			remove_menu_page( 'edit.php?post_type=' . EKG_Social_Beitrag::TYP );
			return;
		}
		add_submenu_page( 'edit.php?post_type=' . EKG_Social_Beitrag::TYP, 'Geplant & gesendet', 'Geplant & gesendet', 'edit_posts', self::SEITE, array( __CLASS__, 'seite' ) );
	}

	public static function spalte( string $spalte, int $id ): void {
		if ( 'ekg_geteilt' !== $spalte ) {
			return;
		}
		$zeilen = array();
		$p      = EKG_Social_Planung::liste( array( 'geplant' ), $id, 1 );
		$g      = array_filter( EKG_Social_Planung::liste( array( 'fertig', 'fehler' ), $id, 10 ), static fn( $s ) => array_filter( $s->ergebnis, static fn( $e ) => ! empty( $e['ok'] ) && empty( $e['test'] ) ) );
		if ( $p ) {
			$zeilen[] = 'geplant: ' . wp_date( 'j.n.Y, H:i', $p[0]->zeit );
		}
		if ( $g ) {
			$zeilen[] = 'geteilt: ' . wp_date( 'j.n.Y', reset( $g )->zeit );
		}
		echo $zeilen ? implode( '<br>', array_map( 'esc_html', $zeilen ) ) : '<span aria-hidden="true">–</span><span class="screen-reader-text">noch nicht geteilt</span>';
	}

	/** Kasten auf dem Dashboard, mit EKG Kern ab 0.26.0: was als Nächstes hinausgeht und was zuletzt nicht hinausging. */
	public static function kasten(): void {
		$liste = array();
		foreach ( EKG_Social_Planung::liste( array( 'geplant' ), 0, 5 ) as $p ) {
			$post    = get_post( $p->post_id );
			$frei    = $post && in_array( $post->post_status, array( 'publish', 'future' ), true );
			$liste[] = array(
				'titel'     => $post ? html_entity_decode( get_the_title( $post ), ENT_QUOTES, 'UTF-8' ) : '(gelöschter Beitrag)',
				'link'      => $post && current_user_can( 'edit_post', $post->ID ) ? EKG_Social_Beitrag::bearbeiten( $post->ID ) : self::url(),
				'zeilen'    => array( EKG_Social_Planung::zeit_text( $p->zeit ), implode( ', ', array_map( static fn( $k ) => self::KANAELE[ $k ] ?? $k, $p->kanaele ) ) ),
				'warnungen' => array( $frei ? '' : 'Noch nicht freigegeben. Ohne Freigabe geht der Beitrag nicht hinaus.' ),
			);
		}
		if ( EKG_Social_Settings::testmodus() ) {
			echo '<p><strong>Testmodus:</strong> Zurzeit wird nichts wirklich gesendet.</p>';
		}
		echo EKG_Social_Woche::dashboard();   // phpcs:ignore -- dort maskiert
		$n      = EKG_Social_Planung::anzahl( array( 'geplant' ) );
		$links  = array( ( $n > 5 ? 'Alle ' . $n . ' geplanten Beiträge' : 'Geplant & gesendet' ) => self::url() );
		$fehler = count( array_filter( EKG_Social_Planung::liste( array( 'fehler' ), 0, 50 ), static fn( $p ) => $p->zeit > time() - 14 * DAY_IN_SECONDS ) );
		if ( $fehler ) {
			$links[ 'In den letzten 14 Tagen nicht gesendet: ' . $fehler ] = self::url( 'fehler' );
		}
		ekg_kasten_liste( $liste, 'Zurzeit ist nichts geplant.', $links );
	}

	private static function darf( int $post_id ): bool {
		$post = get_post( $post_id );
		return $post && 'trash' !== $post->post_status && in_array( $post->post_type, ekg_social_post_types(), true ) && current_user_can( 'edit_post', $post_id ) && current_user_can( 'publish_posts' );
	}

	public static function speichern(): void {
		$nr = absint( $_POST['nr'] ?? 0 );
		check_admin_referer( 'ekg_social_planung_' . $nr );
		$p = EKG_Social_Planung::eine( $nr );
		if ( ! $p || ! self::darf( $p->post_id ) ) {
			wp_die( 'Keine Berechtigung, oder die Planung gibt es nicht mehr.', '', array( 'response' => 403, 'back_link' => true ) );
		}
		$zeit = sanitize_text_field( wp_unslash( $_POST['zeit'] ?? '' ) );
		$was  = sanitize_key( $_POST['was'] ?? '' );
		[ $ok, $meldung ] = match ( $was ) {
			'zeit'     => array( EKG_Social_Planung::verschieben( $nr, $zeit ), 'Die Zeit ist geändert.' ),
			'loeschen' => array( EKG_Social_Planung::loeschen( $nr ), 'Die Planung ist gelöscht. Der Beitrag selbst bleibt erhalten.' ),
			'nochmal'  => array( EKG_Social_Planung::planen( get_post( $p->post_id ), array_map( 'sanitize_key', (array) ( $_POST['kanaele'] ?? array() ) ), $zeit ), 'Der Beitrag ist noch einmal eingeplant.' ),
			'aus', 'ein' => array( EKG_Social_Linkseite::ausblenden( $p->post_id, 'aus' === $was ), 'aus' === $was ? 'Der Beitrag steht nicht mehr auf der Instagram-Seite der Website. Auf Instagram selbst bleibt er.' : 'Der Beitrag steht wieder auf der Instagram-Seite der Website.' ),
			default    => array( new WP_Error( 'was', 'Unbekannte Aktion.' ), '' ),
		};
		$fehler = is_wp_error( $ok );
		set_transient( 'ekg_social_meldung_' . get_current_user_id(), array( $fehler ? 'error' : 'success', $fehler ? $ok->get_error_message() : $meldung ), 60 );
		$zurueck = sanitize_key( $_POST['reiter'] ?? '' );
		wp_safe_redirect( self::url( ! $fehler && 'nochmal' === $was ? 'geplant' : ( isset( self::REITER[ $zurueck ] ) ? $zurueck : 'geplant' ) ) );
		exit;
	}

	private static function formular( object $p, string $reiter, string $was, string $inhalt ): string {
		return '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="ekg_social_planung"><input type="hidden" name="nr" value="' . $p->id . '"><input type="hidden" name="reiter" value="' . esc_attr( $reiter ) . '"><input type="hidden" name="was" value="' . esc_attr( $was ) . '">'
			. wp_nonce_field( 'ekg_social_planung_' . $p->id, '_wpnonce', true, false ) . $inhalt . '</form>';
	}

	private static function zeitfeld( object $p, string $wort, int $zeit ): string {
		return '<p><label for="zeit-' . $p->id . '">' . esc_html( $wort ) . '</label><br><input type="datetime-local" required id="zeit-' . $p->id . '" name="zeit" value="' . esc_attr( wp_date( 'Y-m-d\TH:i', $zeit ) ) . '" min="' . esc_attr( wp_date( 'Y-m-d\TH:i' ) ) . '"></p>';
	}

	private static function aktionen( object $p, string $reiter ): string {
		if ( ! self::darf( $p->post_id ) || 'laeuft' === $p->stand ) {
			return '';
		}
		if ( 'geplant' === $p->stand ) {
			return '<details><summary>Zeit ändern</summary>' . self::formular( $p, $reiter, 'zeit', self::zeitfeld( $p, 'Neuer Zeitpunkt', $p->zeit ) . '<button class="button">Zeit speichern</button>' ) . '</details>'
				. self::formular( $p, $reiter, 'loeschen', '<button class="button-link button-link-delete">Planung löschen<span class="screen-reader-text">: ' . esc_html( get_the_title( $p->post_id ) ) . '</span></button>' );
		}
		// Bei Fehlern nur die Kanäle vorwählen, auf denen nichts erschienen ist.
		$offen  = 'fertig' === $p->stand ? $p->kanaele : array_filter( $p->kanaele, static fn( $k ) => empty( $p->ergebnis[ $k ]['ok'] ) );
		$status = EKG_Social_Settings::status();
		$wahl   = '';
		foreach ( self::KANAELE as $k => $name ) {
			if ( $status['testmodus'] || $status[ $k ]['bereit'] ) {
				$wahl .= '<label><input type="checkbox" name="kanaele[]" value="' . $k . '"' . checked( in_array( $k, $offen, true ), true, false ) . '> ' . esc_html( $name ) . '</label><br>';
			}
		}
		$t     = EKG_Social_Vorschlag::termin( get_post( $p->post_id ) );
		$alt   = $t['beginn'] && ( $t['ende'] ?: $t['beginn'] ) < wp_date( 'Y-m-d\TH:i' );
		$morgen = ( new DateTimeImmutable( 'tomorrow 17:00', wp_timezone() ) )->getTimestamp();
		return '<details><summary>Nochmal planen</summary>'
			. ( $alt ? '<p><strong>Dieser Termin ist vorbei.</strong> Bitte vorher den Text anpassen.</p>' : '' )
			. '<p>Es gelten Text und Bild, die jetzt am Beitrag stehen. <a href="' . esc_url( EKG_Social_Beitrag::bearbeiten( $p->post_id ) ) . '">Vorher bearbeiten</a></p>'
			. self::formular( $p, $reiter, 'nochmal', '<fieldset><legend class="screen-reader-text">Kanäle</legend>' . $wahl . '</fieldset>' . self::zeitfeld( $p, 'Zeitpunkt', $morgen ) . '<button class="button">Einplanen</button>' ) . '</details>' . self::linkseite( $p, $reiter );
	}

	/** Was auf Instagram steht, lässt sich auf der Seite zum Instagram-Profil aus- und einblenden. */
	private static function linkseite( object $p, string $reiter ): string {
		if ( ! EKG_Social_Linkseite::erschienen( $p ) || ! EKG_Social_Linkseite::geeignet( get_post( $p->post_id ) ) || ! EKG_Social_Linkseite::adresse() ) {
			return '';
		}
		$aus = (bool) get_post_meta( $p->post_id, EKG_Social_Linkseite::AUS, true );
		return self::formular( $p, $reiter, $aus ? 'ein' : 'aus', '<button class="button-link">' . ( $aus ? 'Auf der Instagram-Seite wieder zeigen' : 'Auf der Instagram-Seite ausblenden' ) . '<span class="screen-reader-text">: ' . esc_html( get_the_title( $p->post_id ) ) . '</span></button>' );
	}

	private static function freigabe( array $liste ): void {
		echo '<table class="widefat striped ekg-sm"><thead><tr><th scope="col">Geplant für</th><th scope="col">Beitrag</th><th scope="col">Stand</th><th scope="col">Aktionen</th></tr></thead><tbody>';
		foreach ( $liste as [ 'post' => $post, 'zeit' => $zeit ] ) {
			$darf  = current_user_can( 'edit_post', $post->ID );
			$titel = get_the_title( $post ) ?: '(ohne Titel)';
			$autor = get_userdata( (int) $post->post_author );
			$knopf = current_user_can( 'publish_post', $post->ID ) ? 'Prüfen und freigeben' : 'Öffnen';
			echo '<tr><td><strong>' . esc_html( $zeit ? EKG_Social_Planung::zeit_text( $zeit ) : 'Noch nicht eingeplant' ) . '</strong></td><td>'
				. ( $darf ? '<a class="row-title" href="' . esc_url( EKG_Social_Beitrag::bearbeiten( $post->ID ) ) . '">' . esc_html( $titel ) . '</a>' : '<strong>' . esc_html( $titel ) . '</strong>' )
				. ' <span class="description">' . esc_html( get_post_type_object( $post->post_type )->labels->singular_name ) . '</span>'
				. '<p class="sm-text">' . esc_html( wp_html_excerpt( EKG_Social_Vorschlag::effektiv( $post )['facebook']['text'], 220, ' …' ) ) . '</p></td><td>'
				. ( 'pending' === $post->post_status ? 'Wartet auf Freigabe' : 'Entwurf, noch nicht eingereicht' ) . ( $autor ? '<br>' . esc_html( $autor->display_name ) : '' ) . '</td><td>'
				. ( $darf ? '<a class="button" href="' . esc_url( EKG_Social_Beitrag::bearbeiten( $post->ID ) ) . '">' . $knopf . '<span class="screen-reader-text">: ' . esc_html( $titel ) . '</span></a>' : '' ) . '</td></tr>';
		}
		echo '</tbody></table></div>';
	}

	public static function seite(): void {
		$reiter = sanitize_key( $_GET['reiter'] ?? '' );
		$reiter = isset( self::REITER[ $reiter ] ) ? $reiter : 'geplant';
		$blatt  = max( 1, absint( $_GET['blatt'] ?? 1 ) );
		$offen  = EKG_Social_Planung::ohne_freigabe();
		$anzahl = 'freigabe' === $reiter ? count( $offen ) : EKG_Social_Planung::anzahl( self::REITER[ $reiter ][1] );
		$liste  = 'freigabe' === $reiter ? $offen : EKG_Social_Planung::liste( self::REITER[ $reiter ][1], 0, self::JE_SEITE, ( $blatt - 1 ) * self::JE_SEITE );
		$m = get_transient( 'ekg_social_meldung_' . get_current_user_id() );
		delete_transient( 'ekg_social_meldung_' . get_current_user_id() );

		echo '<style>.ekg-sm td{vertical-align:top}.ekg-sm summary{cursor:pointer;color:#2271b1;padding:4px 0}.ekg-sm .sm-text{white-space:pre-line;color:#50575e;margin:4px 0 0;max-width:60ch}.ekg-sm .sm-fehler{color:#b32d2e}.ekg-sm .button-link{min-height:28px}@media(max-width:782px){.ekg-sm thead{display:none}.ekg-sm tr,.ekg-sm td{display:block}.ekg-sm td{padding:6px 10px}}</style>';
		echo '<div class="wrap"><h1 class="wp-heading-inline">Social Media: geplant &amp; gesendet</h1> <a class="page-title-action" href="' . esc_url( admin_url( 'post-new.php?post_type=' . EKG_Social_Beitrag::TYP ) ) . '">Beitrag vorbereiten</a><hr class="wp-header-end">';
		if ( is_array( $m ) ) {
			printf( '<div class="notice notice-%s is-dismissible" role="status"><p>%s</p></div>', esc_attr( $m[0] ), esc_html( $m[1] ) );
		}
		if ( EKG_Social_Settings::testmodus() ) {
			echo '<div class="notice notice-warning inline"><p><strong>Testmodus:</strong> Zurzeit wird nichts wirklich gesendet. Ist er ausgeschaltet, gehen auch schon geplante Beiträge hinaus.</p></div>';
		}
		echo '<nav class="nav-tab-wrapper" aria-label="Ansicht">';
		foreach ( self::REITER as $k => [ $name, $staende ] ) {
			printf( '<a class="nav-tab%s" href="%s"%s>%s (%d)</a>', $k === $reiter ? ' nav-tab-active' : '', esc_url( self::url( $k ) ), $k === $reiter ? ' aria-current="page"' : '', esc_html( $name ), 'freigabe' === $k ? count( $offen ) : EKG_Social_Planung::anzahl( $staende ) );
		}
		echo '</nav>';
		$hinweis = array(
			'geplant'  => 'Ein Beitrag geht hinaus, sobald nach dem geplanten Zeitpunkt jemand die Website aufruft, tagsüber also meist nach wenigen Minuten. Es zählt, was dann am Beitrag steht.',
			'freigabe' => 'Vorbereitete Social-Media-Beiträge und schon eingeplante Inhalte, die noch niemand freigegeben hat. Ohne Freigabe geht nichts hinaus.',
			'gesendet' => 'Beiträge, die gut ankamen, lassen sich hier noch einmal planen.',
			'fehler'   => 'Diese Beiträge sind nicht oder nur zum Teil erschienen.',
		);
		echo '<p>' . esc_html( $hinweis[ $reiter ] ) . '</p>';
		if ( ! $liste ) {
			echo '<p><strong>Hier ist noch nichts.</strong> ' . ( 'geplant' === $reiter ? 'Einen Beitrag, Termin oder eine Seite öffnen, rechts oben auf das Teilen-Symbol klicken und unter „Für später planen“ den Zeitpunkt wählen.' : '' ) . '</p></div>';
			return;
		}
		if ( 'freigabe' === $reiter ) {
			self::freigabe( $liste );
			return;
		}
		echo '<table class="widefat striped ekg-sm"><thead><tr><th scope="col">Zeitpunkt</th><th scope="col">Beitrag</th><th scope="col">Kanäle</th><th scope="col">Aktionen</th></tr></thead><tbody>';
		foreach ( $liste as $p ) {
			$post  = get_post( $p->post_id );
			$titel = $post ? ( get_the_title( $post ) ?: '(ohne Titel)' ) : '(gelöschter Beitrag)';
			$typ   = $post ? ( get_post_type_object( $post->post_type )->labels->singular_name ?? '' ) : '';
			$text  = $post && ! $p->ergebnis ? EKG_Social_Vorschlag::effektiv( $post )[ reset( $p->kanaele ) ?: 'facebook' ]['text'] : ( reset( $p->ergebnis )['text'] ?? '' );
			echo '<tr><td><strong>' . esc_html( EKG_Social_Planung::zeit_text( $p->zeit ) ) . '</strong>' . ( ( $n = get_userdata( $p->nutzer ) ) ? '<br>' . esc_html( $n->display_name ) : '' ) . '</td><td>';
			echo $post && current_user_can( 'edit_post', $post->ID ) ? '<a class="row-title" href="' . esc_url( EKG_Social_Beitrag::bearbeiten( $post->ID ) ) . '">' . esc_html( $titel ) . '</a>' : '<strong>' . esc_html( $titel ) . '</strong>';
			echo $typ ? ' <span class="description">' . esc_html( $typ ) . '</span>' : '';
			if ( 'geplant' === $p->stand && $post && ! in_array( $post->post_status, array( 'publish', 'future' ), true ) ) {
				echo '<p class="sm-fehler">Noch nicht freigegeben. Ohne Freigabe geht der Beitrag nicht hinaus.</p>';
			}
			echo $p->grund ? '<p class="sm-fehler">' . nl2br( esc_html( $p->grund ) ) . '</p>' : '';
			echo '<p class="sm-text">' . esc_html( wp_html_excerpt( $text, 220, ' …' ) ) . '</p></td><td>';
			foreach ( $p->kanaele as $k ) {
				$e = $p->ergebnis[ $k ] ?? array();
				echo esc_html( self::KANAELE[ $k ] ?? $k );
				echo ! empty( $e['url'] ) ? ' <a href="' . esc_url( $e['url'] ) . '">ansehen<span class="screen-reader-text"> auf ' . esc_html( self::KANAELE[ $k ] ) . '</span></a>' : '';
				echo ! empty( $e['test'] ) ? ' (Test)' : ( isset( $e['ok'] ) && ! $e['ok'] ? ' <span class="sm-fehler">nicht erschienen</span>' : '' );
				echo '<br>';
			}
			echo '</td><td>' . self::aktionen( $p, $reiter ) . '</td></tr>';   // phpcs:ignore
		}
		echo '</tbody></table>';
		$seiten = (int) ceil( $anzahl / self::JE_SEITE );
		if ( $seiten > 1 ) {
			echo '<div class="tablenav"><div class="tablenav-pages">' . paginate_links( array( 'base' => add_query_arg( 'blatt', '%#%', self::url( $reiter ) ), 'format' => '', 'current' => $blatt, 'total' => $seiten ) ) . '</div></div>';   // phpcs:ignore
		}
		echo '</div>';
	}
}
