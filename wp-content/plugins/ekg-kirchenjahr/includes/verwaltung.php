<?php
/** Gemeinde > Kirchenjahr: Farbe an Karfreitag, Sätze „Bei uns“ und die Erklärungen zu jedem Tag. */
defined( 'ABSPATH' ) || exit;

/** Wer darf hier hinein? Festgelegt unter Gemeinde > Rollen & Rechte. */
add_filter( 'ekg_abschnitte', static fn( array $a ): array => $a + array( 'kirchenjahr' => array( 'name' => 'Kirchenjahr', 'text' => 'Erklärungen zu Sonntagen und Festen.', 'seite' => 'ekg-kirchenjahr' ) ) );

add_action( 'admin_menu', static function (): void {
	add_submenu_page( 'ekg', 'Kirchenjahr', 'Kirchenjahr', ekg_abschnitt_recht( 'kirchenjahr' ), 'ekg-kirchenjahr', 'ekg_kj_verwaltung' );
}, 12 );

function ekg_kj_verwaltung(): void {
	$url = ekg_kj_url();
	echo '<div class="wrap"><h1>Kirchenjahr</h1>';
	ekg_admin_hinweis();
	echo '<p style="max-width:50rem">Die Daten berechnet die Website für jedes Jahr selbst. Hier ändern Sie die Texte. Sie stehen auf der ' . ( $url ? '<a href="' . esc_url( $url ) . '">Seite „Kirchenjahr“</a>' : 'Seite mit dem Block „Kirchenjahr“' ) . ' und beim Gottesdienst des jeweiligen Tages.</p>';
	echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="ekg_kirchenjahr">';
	wp_nonce_field( 'ekg_kirchenjahr' );
	echo '<h2><label for="kj-karfreitag">Farbe an Karfreitag und Karsamstag</label></h2><p><select id="kj-karfreitag" name="kj[karfreitag]"><option value="schwarz">Schwarz</option><option value="violett"' . selected( ekg_kj_angabe( 'karfreitag' ), 'violett', false ) . '>Violett</option></select></p><p class="description">Beides ist nach der Ordnung der Landeskirche möglich. Es zählt, was in Ihrer Kirche hängt.</p>';
	echo '<h2>Texte</h2><p>Leeren Sie eine Erklärung, gilt wieder der mitgelieferte Text. „Bei uns“ darf leer bleiben.</p>';
	$texte = ekg_kj_texte();
	$tage  = array();
	foreach ( ekg_kj_zuordnung() as $k => $z ) {
		$tage[ $z ][ $k ] = $texte[ $k ];
	}
	$feld = static fn( string $name, string $titel, string $wert, string $zusatz = '' ): string => sprintf( '<p><label for="kj-%1$s"><strong>%2$s</strong>%4$s</label><br><textarea class="large-text" rows="2" maxlength="600" id="kj-%1$s" name="kj[%1$s]">%3$s</textarea></p>', esc_attr( $name ), esc_html( $titel ), esc_textarea( $wert ), $zusatz );
	foreach ( ekg_kj_zeiten() as $z => [ $name ] ) {
		echo '<details style="max-width:50rem;margin:.6rem 0;padding:.6rem 1rem;background:#fff;border:1px solid #c3c4c7"><summary style="cursor:pointer;font-weight:600">' . esc_html( $name ) . '</summary>' . $feld( 'bei_' . $z, 'Bei uns', ekg_kj_angabe( 'bei_' . $z ) );   // phpcs:ignore WordPress.Security.EscapeOutput
		foreach ( $tage[ $z ] ?? array() as $k => $t ) {
			$eigen = ekg_kj_angabe( 'tag_' . $k );
			echo $feld( 'tag_' . $k, $t[0], $eigen ?: $t[2], $eigen ? ' (geändert)' : '' );   // phpcs:ignore WordPress.Security.EscapeOutput
		}
		echo '</details>';
	}
	submit_button( 'Speichern' );
	echo '</form></div>';
}

/** Abschnitt jedes Tages, auch der Tage, die in diesem Jahr ausfallen. */
function ekg_kj_zuordnung(): array {
	$zu = array();
	foreach ( array_keys( ekg_kj_texte() ) as $k ) {
		$zu[ $k ] = match ( true ) {
			'a' === $k[0]                                            => 'advent',
			'c' === $k[0], in_array( $k, array( 'si', 'nj' ), true ) => 'weihnachten',
			in_array( $k, array( 'ed', 'rf' ), true ), 't' === $k[0] => 'trinitatis',
			'e' === $k[0]                                            => 'epiphanias',
			'v' === $k[0]                                            => 'vorpassion',
			in_array( $k, array( 'pf', 'pm' ), true )                => 'pfingsten',
			'p' === $k[0], in_array( $k, array( 'gd', 'kf', 'ks' ), true ) => 'passion',
			'o' === $k[0], 'hf' === $k                               => 'ostern',
			default                                                  => 'ende',
		};
	}
	return $zu;
}

add_action( 'admin_post_ekg_kirchenjahr', static function (): void {
	check_admin_referer( 'ekg_kirchenjahr' );
	if ( ! ekg_darf_abschnitt( 'kirchenjahr' ) ) {
		wp_die( 'Keine Berechtigung.' );
	}
	$ein  = (array) ( wp_unslash( $_POST )['kj'] ?? array() );
	$wert = static fn( string $k ): string => mb_substr( trim( sanitize_textarea_field( is_string( $ein[ $k ] ?? null ) ? $ein[ $k ] : '' ) ), 0, 600 );
	$d    = array( 'karfreitag' => 'violett' === $wert( 'karfreitag' ) ? 'violett' : 'schwarz' );
	foreach ( array_keys( ekg_kj_zeiten() ) as $z ) {
		$d[ 'bei_' . $z ] = $wert( 'bei_' . $z );
	}
	foreach ( ekg_kj_texte() as $k => $t ) {
		$text = $wert( 'tag_' . $k );
		if ( '' !== $text && $text !== $t[2] ) {
			$d[ 'tag_' . $k ] = $text;   // Nur Abweichungen merken, sonst käme ein verbesserter Text aus einem Update nie an
		}
	}
	update_option( 'ekg_kirchenjahr', $d );
	do_action( 'ekg_anzeige_geaendert' );
	ekg_zurueck( 'ekg-kirchenjahr' );
} );
