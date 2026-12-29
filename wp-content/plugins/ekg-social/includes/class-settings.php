<?php
defined( 'ABSPATH' ) || exit;

/**
 * Einstellungsseite „Einstellungen → Social Media“: Zugangsdaten, Verbinden der Konten, Testmodus.
 */
final class EKG_Social_Settings {

	const OPTION        = 'ekg_social_settings';
	const SECRET_FIELDS = array( 'meta_app_secret', 'google_client_secret', 'canva_client_secret' );
	const PAGE          = 'ekg-social';

	public static function init(): void {
		add_action( 'ekg_einrichtung', array( __CLASS__, 'einrichtung' ) );
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'admin_post_ekg_social_save', array( __CLASS__, 'save' ) );
		add_action( 'admin_post_ekg_social_meta_connect', array( 'EKG_Social_Meta', 'connect' ) );
		add_action( 'admin_post_ekg_social_meta_cb', array( 'EKG_Social_Meta', 'callback' ) );
		add_action( 'admin_post_ekg_social_meta_select', array( 'EKG_Social_Meta', 'select' ) );
		add_action( 'admin_post_ekg_social_meta_disconnect', array( 'EKG_Social_Meta', 'disconnect' ) );
		add_action( 'admin_post_ekg_social_google_connect', array( 'EKG_Social_Google', 'connect' ) );
		add_action( 'admin_post_ekg_social_google_cb', array( 'EKG_Social_Google', 'callback' ) );
		add_action( 'admin_post_ekg_social_google_select', array( 'EKG_Social_Google', 'select' ) );
		add_action( 'admin_post_ekg_social_google_disconnect', array( 'EKG_Social_Google', 'disconnect' ) );
	}

	public static function defaults(): array {
		return array(
			'meta_app_id'          => '',
			'meta_app_secret'      => '',
			'meta_version'         => 'v26.0',
			'google_client_id'     => '',
			'google_client_secret' => '',
			'canva_client_id'      => '',
			'canva_client_secret'  => '',
			'ig_hintergrund'       => 0,
			'absender'             => '',
			'testmodus'            => true,
			'hashtags'             => '',
			'ig_linkhinweis'       => 'Mehr dazu auf unserer Website, Link in der Bio.',
		);
	}

	public static function all(): array {
		$all = array_merge( self::defaults(), (array) get_option( self::OPTION, array() ) );
		if ( '' === $all['absender'] ) {
			$all['absender'] = wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );
		}
		return $all;
	}

	/** Liefert einen Wert; geheime Felder entschlüsselt. */
	public static function get( string $key ) {
		$value = self::all()[ $key ] ?? null;
		if ( in_array( $key, self::SECRET_FIELDS, true ) ) {
			return EKG_Social_Crypt::decrypt( (string) $value );
		}
		return $value;
	}

	public static function testmodus(): bool {
		return (bool) self::get( 'testmodus' );
	}

	public static function page_url( array $args = array() ): string {
		return add_query_arg( $args, admin_url( 'options-general.php?page=' . self::PAGE ) );
	}

	public static function action_url( string $action ): string {
		return wp_nonce_url( admin_url( 'admin-post.php?action=' . $action ), $action );
	}

	/** Weiterleitungsadresse, die bei Meta bzw. Google eingetragen werden muss. */
	public static function callback_url( string $action ): string {
		return admin_url( 'admin-post.php?action=' . $action );
	}

	public static function redirect( string $notice, string $type = 'success' ): void {
		set_transient( 'ekg_social_notice_' . get_current_user_id(), array( $type, $notice ), 60 );
		wp_safe_redirect( self::page_url() );
		exit;
	}

	public static function check( string $action ): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( 'Keine Berechtigung.' );
		}
		check_admin_referer( $action );
	}

	/** OAuth-„state“: schützt die Rückleitung vor untergeschobenen Anfragen. */
	public static function make_state( string $provider ): string {
		$state = wp_generate_password( 32, false );
		set_transient( 'ekg_social_state_' . $provider . '_' . get_current_user_id(), $state, 15 * MINUTE_IN_SECONDS );
		return $state;
	}

	public static function verify_state( string $provider ): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( 'Keine Berechtigung.' );
		}
		$key      = 'ekg_social_state_' . $provider . '_' . get_current_user_id();
		$expected = get_transient( $key );
		delete_transient( $key );
		$given = sanitize_text_field( wp_unslash( $_GET['state'] ?? '' ) );
		if ( ! $expected || ! hash_equals( $expected, $given ) ) {
			self::redirect( 'Die Anmeldung ist abgelaufen oder ungültig. Bitte noch einmal verbinden.', 'error' );
		}
	}

	public static function menu(): void {
		$hook = add_options_page( 'Social Media', 'Social Media', 'manage_options', self::PAGE, array( __CLASS__, 'render' ) );
		add_action(
			'admin_enqueue_scripts',
			static function ( $current ) use ( $hook ) {
				if ( $current === $hook ) {
					wp_enqueue_media();
					wp_enqueue_script( 'ekg-social-admin', EKG_SOCIAL_URL . 'assets/admin.js', array( 'jquery', 'media-views' ), EKG_SOCIAL_VERSION, true );
				}
			}
		);
	}

	public static function save(): void {
		self::check( 'ekg_social_save' );
		$in  = wp_unslash( $_POST['ekg'] ?? array() );
		$old = self::all();
		$new = array(
			'meta_app_id'      => preg_replace( '/\D/', '', (string) ( $in['meta_app_id'] ?? '' ) ),
			'meta_version'     => preg_match( '/^v\d+\.\d+$/', (string) ( $in['meta_version'] ?? '' ) ) ? $in['meta_version'] : 'v26.0',
			'google_client_id' => sanitize_text_field( $in['google_client_id'] ?? '' ),
			'canva_client_id'  => sanitize_text_field( $in['canva_client_id'] ?? '' ),
			'testmodus'        => ! empty( $in['testmodus'] ),
			'hashtags'         => sanitize_text_field( $in['hashtags'] ?? '' ),
			'ig_linkhinweis'   => sanitize_text_field( $in['ig_linkhinweis'] ?? '' ),
			'ig_hintergrund'   => absint( $in['ig_hintergrund'] ?? 0 ),
			'absender'         => mb_substr( sanitize_text_field( $in['absender'] ?? '' ), 0, 60 ),
		);
		// Geheimnisse nur überschreiben, wenn etwas Neues eingetragen wurde.
		foreach ( self::SECRET_FIELDS as $field ) {
			$value         = trim( (string) ( $in[ $field ] ?? '' ) );
			$new[ $field ] = '' !== $value ? EKG_Social_Crypt::encrypt( $value ) : $old[ $field ];
		}
		update_option( self::OPTION, $new, false );
		self::redirect( 'Einstellungen gespeichert.' );
	}

	/** Für die Editor-Seitenleiste: Welche Kanäle sind einsatzbereit? */
	public static function status(): array {
		$meta   = EKG_Social_Meta::connection();
		$google = EKG_Social_Google::connection();
		return array(
			'testmodus' => self::testmodus(),
			'facebook'  => array(
				'bereit' => ! empty( $meta['page_id'] ),
				'name'   => $meta['page_name'] ?? '',
			),
			'instagram' => array(
				'bereit' => ! empty( $meta['ig_id'] ),
				'name'   => isset( $meta['ig_username'] ) ? '@' . $meta['ig_username'] : '',
			),
			'google'    => array(
				'bereit' => ! empty( $google['location'] ),
				'name'   => $google['location_title'] ?? '',
			),
		);
	}

	/** Abschnitt auf der Seite „Gemeinde > Einrichtung“ von EKG Kern. */
	public static function einrichtung(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$status = self::status();
		echo '<h2>Social Media</h2><p>Hier werden die Konten der Gemeinde verbunden, damit sich Inhalte von der Website aus teilen lassen.</p><ul>';
		foreach ( EKG_Social_Uebersicht::KANAELE as $k => $name ) {
			echo '<li>' . esc_html( $name ) . ': <strong>' . ( $status[ $k ]['bereit'] ? 'verbunden' : 'nicht verbunden' ) . '</strong>' . ( $status[ $k ]['bereit'] && $status[ $k ]['name'] ? ' (' . esc_html( $status[ $k ]['name'] ) . ')' : '' ) . '</li>';
		}
		echo '</ul>' . ( $status['testmodus'] ? '<p>Der Testmodus ist an, es wird nichts wirklich gesendet.</p>' : '' );
		echo '<p><a class="button" href="' . esc_url( self::page_url() ) . '">Social-Media-Einstellungen öffnen</a></p>';
	}

	public static function render(): void {
		$s      = self::all();
		$meta   = EKG_Social_Meta::connection();
		$google = EKG_Social_Google::connection();
		$notice = get_transient( 'ekg_social_notice_' . get_current_user_id() );
		delete_transient( 'ekg_social_notice_' . get_current_user_id() );
		?>
		<div class="wrap">
			<h1>Social Media</h1>
			<?php if ( $notice ) : ?>
				<div class="notice notice-<?php echo esc_attr( $notice[0] ); ?> is-dismissible"><p><?php echo esc_html( $notice[1] ); ?></p></div>
			<?php endif; ?>
			<?php if ( $s['testmodus'] ) : ?>
				<div class="notice notice-warning"><p><strong>Testmodus ist an.</strong> Beim Teilen wird nichts veröffentlicht. Die Seitenleiste zeigt nur, was gesendet würde.</p></div>
			<?php endif; ?>

			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="ekg_social_save">
				<?php wp_nonce_field( 'ekg_social_save' ); ?>

				<h2>Facebook und Instagram (Meta)</h2>
				<p>Eine eigene, kostenlose Meta-App reicht. Sie bleibt im Entwicklungsmodus, solange nur Personen teilen, die in der App eine Rolle haben. Anleitung: <code>KONZEPT.md</code> im Plugin-Ordner, Abschnitt 4.</p>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><label for="ekg-meta-app-id">App-ID</label></th>
						<td><input type="text" id="ekg-meta-app-id" class="regular-text" name="ekg[meta_app_id]" value="<?php echo esc_attr( $s['meta_app_id'] ); ?>" inputmode="numeric" autocomplete="off"></td>
					</tr>
					<tr>
						<th scope="row"><label for="ekg-meta-secret">App-Geheimschlüssel</label></th>
						<td><input id="ekg-meta-secret" class="regular-text" type="password" name="ekg[meta_app_secret]" value="" autocomplete="new-password" placeholder="<?php echo $s['meta_app_secret'] ? esc_attr( 'gespeichert, zum Ändern neu eintragen' ) : ''; ?>"></td>
					</tr>
					<tr>
						<th scope="row"><label for="ekg-meta-version">Graph-API-Version</label></th>
						<td><input type="text" id="ekg-meta-version" class="small-text" style="width:6rem" name="ekg[meta_version]" value="<?php echo esc_attr( $s['meta_version'] ); ?>">
							<p class="description">Meta stellt alte Versionen nach etwa zwei Jahren ab. Dann hier die aktuelle eintragen.</p></td>
					</tr>
					<tr>
						<th scope="row">Weiterleitungs-URI</th>
						<td><code><?php echo esc_html( self::callback_url( 'ekg_social_meta_cb' ) ); ?></code>
							<p class="description">In der Meta-App unter „Facebook Login for Business → Einstellungen → Gültige OAuth-Weiterleitungs-URIs“ eintragen.</p></td>
					</tr>
				</table>

				<h2>Google-Unternehmensprofil</h2>
				<p>Braucht ein Google-Cloud-Projekt mit OAuth-Client und freigeschaltetem API-Zugang. Anleitung: <code>KONZEPT.md</code> im Plugin-Ordner, Abschnitt 5.</p>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><label for="ekg-g-id">OAuth-Client-ID</label></th>
						<td><input type="text" id="ekg-g-id" class="large-text" name="ekg[google_client_id]" value="<?php echo esc_attr( $s['google_client_id'] ); ?>" autocomplete="off"></td>
					</tr>
					<tr>
						<th scope="row"><label for="ekg-g-secret">Clientschlüssel</label></th>
						<td><input id="ekg-g-secret" class="regular-text" type="password" name="ekg[google_client_secret]" value="" autocomplete="new-password" placeholder="<?php echo $s['google_client_secret'] ? esc_attr( 'gespeichert, zum Ändern neu eintragen' ) : ''; ?>"></td>
					</tr>
					<tr>
						<th scope="row">Weiterleitungs-URI</th>
						<td><code><?php echo esc_html( self::callback_url( 'ekg_social_google_cb' ) ); ?></code>
							<p class="description">Im OAuth-Client unter „Autorisierte Weiterleitungs-URIs“ eintragen.</p></td>
					</tr>
				</table>

				<h2>Canva</h2>
				<p>Damit lassen sich Beitragsbilder, Bilder im Text und die Bilder pro Kanal in Canva gestalten (Text aufs Bild, Vorlagen, KI-Bilder) und fertig zurückholen. Braucht eine eigene Canva-App. Anleitung: <code>KONZEPT.md</code> im Plugin-Ordner, Abschnitt 6.</p>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><label for="ekg-c-id">Client-ID</label></th>
						<td><input type="text" id="ekg-c-id" class="regular-text" name="ekg[canva_client_id]" value="<?php echo esc_attr( $s['canva_client_id'] ); ?>" autocomplete="off"></td>
					</tr>
					<tr>
						<th scope="row"><label for="ekg-c-secret">Client-Secret</label></th>
						<td><input id="ekg-c-secret" class="regular-text" type="password" name="ekg[canva_client_secret]" value="" autocomplete="new-password" placeholder="<?php echo $s['canva_client_secret'] ? esc_attr( 'gespeichert, zum Ändern neu eintragen' ) : ''; ?>"></td>
					</tr>
					<tr>
						<th scope="row">Weiterleitungs-URL</th>
						<td><code><?php echo esc_html( EKG_Social_Canva::oauth_url() ); ?></code>
							<p class="description">In der Canva-App unter „Outside Canva“ bei „Redirect URLs“ als „URL 1“ eintragen.</p></td>
					</tr>
					<tr>
						<th scope="row">Rückkehr-URL</th>
						<td><code><?php echo esc_html( EKG_Social_Canva::return_url() ); ?></code>
							<p class="description">Ebenfalls unter „Outside Canva“ die „Return navigation“ einschalten und diese Adresse dort eintragen. Dann zeigt Canva oben einen Knopf „Zurück zur Website“.</p></td>
					</tr>
				</table>

				<h2>Texte und Sicherheit</h2>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><label for="ekg-hashtags">Standard-Hashtags (Instagram)</label></th>
						<td><input type="text" id="ekg-hashtags" class="large-text" name="ekg[hashtags]" value="<?php echo esc_attr( $s['hashtags'] ); ?>" placeholder="#Musterstadt #Kirchengemeinde">
							<p class="description">Werden unter jeden Instagram-Text gesetzt und lassen sich dort ändern.</p></td>
					</tr>
					<tr>
						<th scope="row">Standard-Hintergrund (Instagram)</th>
						<td>
							<?php $bg = (int) $s['ig_hintergrund']; ?>
							<div id="ekg-bg-vorschau" style="margin-bottom:.5rem"><?php echo $bg ? wp_get_attachment_image( $bg, 'medium', false, array( 'style' => 'max-width:240px;height:auto;display:block' ) ) : ''; ?></div>
							<input type="hidden" id="ekg-bg" name="ekg[ig_hintergrund]" value="<?php echo esc_attr( (string) $bg ); ?>">
							<button type="button" class="button" id="ekg-bg-waehlen">Bild wählen</button>
							<button type="button" class="button-link" id="ekg-bg-entfernen" <?php echo $bg ? '' : 'hidden'; ?>>Entfernen</button>
							<p class="description">Für Beiträge ohne eigenes Foto. Titel, Datum und Ort werden darübergesetzt. Ohne Standardbild erscheint ein Fenstermuster in den Gemeindefarben.</p>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="ekg-absender">Absender im Bild</label></th>
						<td><input type="text" id="ekg-absender" class="regular-text" name="ekg[absender]" value="<?php echo esc_attr( $s['absender'] ); ?>" maxlength="60">
							<p class="description">Kleine Zeile unten im Instagram-Bild, z. B. „Ev. Kirchengemeinde Musterstadt“. Leer = Name der Website.</p></td>
					</tr>
					<tr>
						<th scope="row"><label for="ekg-ighinweis">Hinweis statt Link (Instagram)</label></th>
						<td><input type="text" id="ekg-ighinweis" class="large-text" name="ekg[ig_linkhinweis]" value="<?php echo esc_attr( $s['ig_linkhinweis'] ); ?>">
							<p class="description">Links in Instagram-Texten sind nicht anklickbar.</p>
							<?php $linkseite = EKG_Social_Linkseite::adresse(); ?>
							<?php if ( $linkseite ) : ?>
								<p class="description">Tragen Sie diese Adresse einmal in Ihrem Instagram-Profil als Link ein: <a href="<?php echo esc_url( $linkseite ); ?>"><?php echo esc_html( $linkseite ); ?></a>. Die Seite zeigt von selbst, was zuletzt auf Instagram geteilt wurde.</p>
							<?php endif; ?></td>
					</tr>
					<tr>
						<th scope="row">Testmodus</th>
						<td><label><input type="checkbox" name="ekg[testmodus]" value="1" <?php checked( $s['testmodus'] ); ?>> Nichts veröffentlichen, nur anzeigen, was gesendet würde</label></td>
					</tr>
				</table>
				<?php submit_button( 'Einstellungen speichern' ); ?>
			</form>

			<hr>
			<h2>Verbundene Konten</h2>
			<table class="widefat striped" style="max-width:56rem">
				<tbody>
					<tr>
						<th scope="row" style="width:14rem">Facebook-Seite</th>
						<td><?php self::render_meta_status( $s, $meta ); ?></td>
					</tr>
					<tr>
						<th scope="row">Instagram</th>
						<td><?php
						if ( ! empty( $meta['ig_id'] ) ) {
							echo 'Verbunden mit <strong>@' . esc_html( $meta['ig_username'] ) . '</strong> (über die Facebook-Seite)';
						} elseif ( ! empty( $meta['page_id'] ) ) {
							echo 'Mit dieser Facebook-Seite ist kein Instagram-Profi-Konto verknüpft. In der Instagram-App unter „Konto → Geteilte Inhalte / Kontenübersicht“ die Facebook-Seite verknüpfen und neu verbinden.';
						} else {
							echo 'Wird mit der Facebook-Seite verbunden.';
						}
						?></td>
					</tr>
					<tr>
						<th scope="row">Google-Unternehmensprofil</th>
						<td><?php self::render_google_status( $s, $google ); ?></td>
					</tr>
					<tr>
						<th scope="row">Canva (Ihr eigenes Konto)</th>
						<td><?php
						if ( ! EKG_Social_Canva::configured() ) {
							echo 'Zuerst Client-ID und Client-Secret speichern.';
						} elseif ( EKG_Social_Canva::connected() ) {
							echo 'Verbunden. <a class="button" href="' . esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=ekg_social_canva_disconnect' ), 'ekg_social_canva_disconnect' ) ) . '">Trennen</a>';
							echo '<p class="description">Canva wird pro Person verbunden. Andere verbinden ihr Konto im Editor, beim Beitragsbild oder in der Leiste „Auf Social Media teilen“.</p>';
						} else {
							echo '<a class="button button-primary" href="' . esc_url( EKG_Social_Canva::connect_url() ) . '">Mit Canva verbinden</a>';
						}
						?></td>
					</tr>
				</tbody>
			</table>
		</div>
		<?php
	}

	private static function render_meta_status( array $s, array $meta ): void {
		if ( ! $s['meta_app_id'] || ! $s['meta_app_secret'] ) {
			echo 'Zuerst App-ID und Geheimschlüssel speichern.';
			return;
		}
		if ( ! empty( $meta['page_id'] ) ) {
			echo 'Verbunden mit <strong>' . esc_html( $meta['page_name'] ) . '</strong>. ';
			echo '<a class="button" href="' . esc_url( self::action_url( 'ekg_social_meta_disconnect' ) ) . '">Trennen</a>';
			echo '<div id="statistik" style="margin-top:12px"><strong>Zahlen für <a href="' . esc_url( EKG_Social_Statistik::url() ) . '">Was kommt an?</a>:</strong> ';
			if ( ! empty( $meta['statistik'] ) ) {
				echo 'freigeschaltet.';
			} else {
				echo 'nur „Gefällt mir“ und Kommentare. Für „Gesehen“ und „Erreicht“ zuerst in der Meta-App diese beiden Berechtigungen hinzufügen: <code>instagram_manage_insights</code> (Anwendungsfall Instagram) und <code>read_insights</code> (Anwendungsfall Seite). Dann:<br><a class="button" style="margin-top:8px" href="' . esc_url( add_query_arg( 'statistik', 1, self::action_url( 'ekg_social_meta_connect' ) ) ) . '">Zahlen freischalten</a><p class="description">Die bestehende Verbindung bleibt dabei erhalten. Meldet Meta „Invalid Scopes“, fehlt noch eine der beiden Berechtigungen in der App. Anleitung: <code>KONZEPT.md</code>, Abschnitt 4.</p>';
			}
			echo '</div>';
			return;
		}
		if ( ! empty( $meta['pages'] ) ) {
			self::render_select( 'ekg_social_meta_select', 'page_id', 'Facebook-Seite wählen', wp_list_pluck( $meta['pages'], 'name', 'id' ) );
			return;
		}
		echo '<a class="button button-primary" href="' . esc_url( self::action_url( 'ekg_social_meta_connect' ) ) . '">Mit Facebook verbinden</a>';
		echo '<p class="description">Mit dem Facebook-Konto anmelden, das die Seite verwaltet, und die Seite samt Instagram-Konto freigeben.</p>';
	}

	private static function render_google_status( array $s, array $google ): void {
		if ( ! $s['google_client_id'] || ! $s['google_client_secret'] ) {
			echo 'Zuerst Client-ID und Clientschlüssel speichern.';
			return;
		}
		if ( ! empty( $google['location'] ) ) {
			echo 'Verbunden mit <strong>' . esc_html( $google['location_title'] ) . '</strong>. ';
			echo '<a class="button" href="' . esc_url( self::action_url( 'ekg_social_google_disconnect' ) ) . '">Trennen</a>';
			return;
		}
		if ( ! empty( $google['locations'] ) ) {
			self::render_select( 'ekg_social_google_select', 'location', 'Standort wählen', wp_list_pluck( $google['locations'], 'title', 'name' ) );
			return;
		}
		echo '<a class="button button-primary" href="' . esc_url( self::action_url( 'ekg_social_google_connect' ) ) . '">Mit Google verbinden</a>';
		echo '<p class="description">Mit dem Google-Konto anmelden, das Inhaber oder Verwalter des Unternehmensprofils ist.</p>';
	}

	private static function render_select( string $action, string $field, string $label, array $choices ): void {
		?>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="display:flex;gap:.5rem;align-items:center">
			<input type="hidden" name="action" value="<?php echo esc_attr( $action ); ?>">
			<?php wp_nonce_field( $action ); ?>
			<label for="ekg-<?php echo esc_attr( $field ); ?>"><?php echo esc_html( $label ); ?></label>
			<select id="ekg-<?php echo esc_attr( $field ); ?>" name="<?php echo esc_attr( $field ); ?>">
				<?php foreach ( $choices as $value => $text ) : ?>
					<option value="<?php echo esc_attr( $value ); ?>"><?php echo esc_html( $text ); ?></option>
				<?php endforeach; ?>
			</select>
			<?php submit_button( 'Übernehmen', 'primary', 'submit', false ); ?>
		</form>
		<?php
	}
}
