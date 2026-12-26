<?php
/** Gemeinde > Spenden */
defined( 'ABSPATH' ) || exit;

/** Wer darf hier hinein? Festgelegt unter Gemeinde > Rollen & Rechte. Vor EKG Kern 0.20.0 nur Administratoren. */
function ekg_spenden_darf(): bool {
	return current_user_can( function_exists( 'ekg_abschnitt_recht' ) ? ekg_abschnitt_recht( 'spenden' ) : 'manage_options' );
}

add_filter( 'ekg_abschnitte', static fn( array $a ): array => $a + array( 'spenden' => array( 'name' => 'Spenden', 'text' => 'Bankverbindung und Spendenformular.', 'seite' => 'ekg-spenden' ) ) );

add_action( 'admin_menu', static function (): void {
	add_submenu_page( 'ekg', 'Spenden', 'Spenden', function_exists( 'ekg_abschnitt_recht' ) ? ekg_abschnitt_recht( 'spenden' ) : 'manage_options', 'ekg-spenden', 'ekg_spenden_seite' );
}, 12 );

add_filter( 'ekg_hinweistexte', static fn( array $t ): array => $t + array(
	'spenden_fehler' => 'Gespeichert, aber eine Angabe wurde nicht übernommen: Die IBAN oder die Twingle-Adresse ist ungültig. Es gilt weiter der alte Wert.',
) );

function ekg_spenden_seite(): void {
	$d = (array) get_option( 'ekg_spenden', array() );
	echo '<div class="wrap"><h1>Spenden</h1>';
	ekg_admin_hinweis();
	echo '<p>Diese Angaben stehen auf der <a href="' . esc_url( home_url( '/spenden/' ) ) . '">Spendenseite</a>. Spenderdaten bleiben bei Twingle, die Website speichert nichts davon.</p><form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="ekg_spenden">';
	wp_nonce_field( 'ekg_spenden' );
	echo '<table class="form-table">';
	foreach ( ekg_spenden_felder() as $feld => [ $name, $hilfe ] ) {
		$wert = esc_attr( (string) ( $d[ $feld ] ?? '' ) );
		printf( '<tr><th><label for="s-%1$s">%2$s</label></th><td>%3$s%4$s</td></tr>', esc_attr( $feld ), esc_html( $name ),
			'bar' === $feld ? '<textarea class="large-text" style="max-width:34rem" rows="3" id="s-bar" name="spenden[bar]">' . esc_textarea( (string) ( $d['bar'] ?? '' ) ) . '</textarea>' : '<input type="text" class="regular-text" style="width:100%;max-width:34rem" id="s-' . esc_attr( $feld ) . '" name="spenden[' . esc_attr( $feld ) . ']" value="' . $wert . '">',
			$hilfe ? '<p class="description">' . esc_html( $hilfe ) . '</p>' : '' );
	}
	echo '</table>';
	submit_button( 'Speichern' );
	echo '</form><h2>Spendenprojekte</h2><p>Auf der Seite oder in der Nachricht zum Projekt den Block „Spendenknopf für ein Projekt“ einfügen und den Zweck eintragen. Der Knopf führt zur Spendenseite, der Zweck ist dort schon gesetzt. Er muss genauso geschrieben sein wie bei Twingle.</p><h2>Datenschutz</h2><p>Das Formular lädt sofort. Dabei erhält Twingle die IP-Adresse aller, die die Spendenseite öffnen. Das gehört in die Datenschutzerklärung.</p></div>';
}

add_action( 'admin_post_ekg_spenden', static function (): void {
	check_admin_referer( 'ekg_spenden' );
	if ( ! ekg_spenden_darf() ) {
		wp_die( 'Keine Berechtigung.' );
	}
	$ein    = (array) ( wp_unslash( $_POST )['spenden'] ?? array() );
	$d      = (array) get_option( 'ekg_spenden', array() );
	$fehler = false;
	foreach ( array_keys( ekg_spenden_felder() ) as $feld ) {
		$wert = trim( sanitize_textarea_field( is_string( $ein[ $feld ] ?? null ) ? $ein[ $feld ] : '' ) );
		$gut  = '' === $wert ? '' : match ( $feld ) { 'iban' => ekg_iban( $wert ), 'twingle' => ekg_twingle_adresse( $wert ), default => $wert };
		if ( '' !== $wert && '' === $gut ) {
			$fehler = true;
			continue;
		}
		$d[ $feld ] = $gut;
	}
	update_option( 'ekg_spenden', $d, false );
	do_action( 'ekg_anzeige_geaendert' );
	ekg_zurueck( 'ekg-spenden', $fehler ? 'spenden_fehler' : 'gespeichert' );
} );
