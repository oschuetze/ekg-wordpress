<?php
/**
 * Hinweis zur Zwei-Faktor-Anmeldung auf dem Dashboard, nur für die Administration und nur, wenn das Plugin „Two Factor“ läuft.
 *
 * Administratoren stehen mit Namen da, weil ihre Konten alles dürfen. Bei den anderen Rollen genügen Zahlen.
 */
defined( 'ABSPATH' ) || exit;

function ekg_zwei_faktor_da(): bool {
	return is_callable( array( 'Two_Factor_Core', 'is_user_using_two_factor' ) );
}

/** Namen und Zahlen betreffen alle Konten, deshalb das Recht auf die Benutzerliste zusätzlich zur Administration. */
function ekg_zwei_faktor_darf(): bool {
	return ekg_zwei_faktor_da() && current_user_can( 'manage_options' ) && current_user_can( 'list_users' );
}

/**
 * Stand aller Konten. Wer mehrere Rollen hat, zählt nur einmal, die Administration geht vor.
 *
 * @return array{admins: array<array{id:int, name:string, an:bool}>, rollen: array<string, array{name:string, an:int, alle:int}>}
 */
function ekg_zwei_faktor_stand(): array {
	$stand = array( 'admins' => array(), 'rollen' => array() );
	$namen = wp_roles()->role_names;
	foreach ( get_users( array( 'orderby' => 'display_name' ) ) as $person ) {
		$an = (bool) Two_Factor_Core::is_user_using_two_factor( $person );
		if ( in_array( 'administrator', $person->roles, true ) ) {
			$stand['admins'][] = array( 'id' => $person->ID, 'name' => $person->display_name, 'an' => $an );
			continue;
		}
		$rolle = (string) reset( $person->roles );
		if ( '' === $rolle ) {
			continue;   // Ohne Rolle kommt niemand in die Verwaltung.
		}
		$stand['rollen'][ $rolle ] ??= array( 'name' => translate_user_role( $namen[ $rolle ] ?? $rolle ), 'an' => 0, 'alle' => 0 );
		++$stand['rollen'][ $rolle ]['alle'];
		$stand['rollen'][ $rolle ]['an'] += (int) $an;
	}
	// Wer noch etwas tun muss, steht oben.
	usort( $stand['admins'], static fn( array $a, array $b ): int => $a['an'] <=> $b['an'] );
	return $stand;
}

/** Eigenes Profil, direkt beim Abschnitt des Plugins. */
function ekg_zwei_faktor_url(): string {
	return self_admin_url( 'profile.php#two-factor-options' );
}

add_filter( 'ekg_dashboard', static function ( array $kaesten ): array {
	return $kaesten + array( 'zwei_faktor' => array( 'titel' => 'Zwei-Faktor-Anmeldung', 'darf' => ekg_zwei_faktor_darf(), 'inhalt' => 'ekg_kasten_zwei_faktor', 'spalte' => 'column3' ) );
} );

function ekg_kasten_zwei_faktor(): void {
	$stand = ekg_zwei_faktor_stand();
	echo '<h3>Administratoren</h3><ul class="ekg-liste">';
	foreach ( $stand['admins'] as $a ) {
		$selbst = get_current_user_id() === $a['id'];
		echo '<li><strong>' . esc_html( $a['name'] ) . ( $selbst ? ' (Sie)' : '' ) . '</strong>';
		echo $a['an'] ? '<span>Eingeschaltet</span>' : '<span class="ekg-warnung">Nicht eingeschaltet</span>';
		echo ! $a['an'] && $selbst ? '<span><a href="' . esc_url( ekg_zwei_faktor_url() ) . '">Jetzt einrichten</a></span>' : '';
		echo '</li>';
	}
	echo '</ul>';
	if ( $stand['rollen'] ) {
		echo '<h3>Andere Rollen</h3><ul class="ekg-liste">';
		foreach ( $stand['rollen'] as $r ) {
			echo '<li><strong>' . esc_html( $r['name'] ) . '</strong><span>' . esc_html( $r['an'] . ' von ' . $r['alle'] . ' eingeschaltet' ) . '</span></li>';
		}
		echo '</ul>';
	}
}

/** Deutlicher Hinweis oben auf dem Dashboard, bis alle Administratoren die Zwei-Faktor-Anmeldung eingeschaltet haben. */
add_action( 'admin_notices', static function (): void {
	if ( 'dashboard' !== ( get_current_screen()->id ?? '' ) || ! ekg_zwei_faktor_darf() ) {
		return;
	}
	$offen = array_filter( ekg_zwei_faktor_stand()['admins'], static fn( array $a ): bool => ! $a['an'] );
	if ( ! $offen ) {
		return;
	}
	$ids    = array_column( $offen, 'id' );
	$andere = array_column( array_filter( $offen, static fn( array $a ): bool => get_current_user_id() !== $a['id'] ), 'name' );
	$selbst = in_array( get_current_user_id(), $ids, true );
	echo '<div class="notice notice-error"><p><strong>Zwei-Faktor-Anmeldung fehlt bei der Administration.</strong> Administratoren können alles ändern. Ein gestohlenes Passwort allein darf dafür nicht reichen.</p>';
	if ( $selbst ) {
		echo '<p>Ihr eigenes Konto ist noch nicht geschützt. <a class="button button-primary" style="vertical-align:baseline" href="' . esc_url( ekg_zwei_faktor_url() ) . '">Jetzt einrichten</a></p>';
	}
	if ( $andere ) {
		echo '<p>' . esc_html( ( $selbst ? 'Außerdem fehlt sie bei: ' : 'Noch nicht eingeschaltet bei: ' ) . implode( ', ', $andere ) . '. Das richtet jede Person im eigenen Profil ein.' ) . '</p>';
	}
	echo '</div>';
} );
