<?php
/**
 * Ein Rahmen für alle Mails der Website, auch für die von WordPress selbst.
 * Kopf und Fuß sind fest, nur der Teil dazwischen ändert sich.
 */
defined( 'ABSPATH' ) || exit;

function ekg_mail_optionen(): array {
	return wp_parse_args( (array) get_option( 'ekg_mail', array() ), array(
		'absender_name' => get_bloginfo( 'name' ),
		'absender_mail' => '',
		'smtp_host'     => '',
		'smtp_port'     => 587,
		'smtp_nutzer'   => '',
		'smtp_passwort' => '',   // verschlüsselt
	) );
}

function ekg_mail_logo(): string {
	return (string) apply_filters( 'ekg_mail_logo', ekg_logo_id() ? (string) get_attached_file( ekg_logo_id() ) : '' );
}

/** Macht aus einfachem Text HTML, Adressen werden anklickbar. */
function ekg_mail_text_zu_html( string $text ): string {
	// WordPress schreibt Links teils in spitzen Klammern: <https://…>
	$text = preg_replace( '~<(https?://[^\s>]+)>~', '$1', $text );
	return wpautop( make_clickable( esc_html( $text ) ) );
}

function ekg_mail_rahmen( string $koerper, string $betreff, string $fusszeile = '' ): string {
	$d         = ekg_bereich_daten( EKG_HAUPTBEREICH );
	$anschrift = array_filter( array( get_bloginfo( 'name' ), $d['strasse'], trim( $d['plz'] . ' ' . $d['ort'] ), $d['telefon'] ? 'Telefon ' . $d['telefon'] : '', $d['mail'] ) );
	$schrift   = "font-family:Sarabun,'Segoe UI',Arial,sans-serif;";
	ob_start();
	?>
<!doctype html>
<html lang="de"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title><?php echo esc_html( $betreff ); ?></title></head>
<body style="margin:0;padding:0;background:#eff0f2;">
<!-- ekg-rahmen -->
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#eff0f2;"><tr><td align="center" style="padding:24px 12px;">
<table role="presentation" width="600" cellpadding="0" cellspacing="0" style="width:100%;max-width:600px;background:#ffffff;">
<tr><td style="padding:20px 28px;border-bottom:6px solid #591855;"><?php if ( is_readable( ekg_mail_logo() ) ) : ?><img src="cid:ekg-logo" width="232" alt="<?php echo esc_attr( get_bloginfo( 'name' ) ); ?>" style="display:block;border:0;max-width:100%;height:auto;"><?php else : ?><strong style="<?php echo $schrift; ?>font-size:22px;line-height:1.3;color:#591855;"><?php echo esc_html( ekg_profil( 'name' ) ); ?></strong><?php endif; ?></td></tr>
<tr><td style="padding:28px;<?php echo $schrift; ?>font-size:17px;line-height:1.6;color:#1b1219;"><?php echo $koerper; ?></td></tr>
<tr><td style="padding:20px 28px;background:#2b0a28;<?php echo $schrift; ?>font-size:14px;line-height:1.6;color:#f3e6f0;">
<?php echo implode( '<br>', array_map( 'esc_html', $anschrift ) ); ?><br>
<a href="<?php echo esc_url( home_url( '/' ) ); ?>" style="color:#ffffff;"><?php echo esc_html( wp_parse_url( home_url(), PHP_URL_HOST ) ); ?></a> &middot; <a href="<?php echo esc_url( home_url( '/datenschutz/' ) ); ?>" style="color:#ffffff;">Datenschutz</a>
<?php echo $fusszeile ? '<br>' . $fusszeile : ''; ?></td></tr>
</table></td></tr></table></body></html>
	<?php
	return trim( ob_get_clean() );
}

/** Jede Mail der Website läuft hier durch und bekommt den Rahmen. */
add_filter( 'wp_mail', static function ( array $mail ): array {
	$text = (string) $mail['message'];
	if ( str_contains( $text, '<!-- ekg-rahmen -->' ) ) {
		return $mail;
	}
	$kopf = is_array( $mail['headers'] ) ? $mail['headers'] : array_filter( explode( "\n", str_replace( "\r\n", "\n", (string) $mail['headers'] ) ) );
	$html = (bool) preg_grep( '~^content-type:\s*text/html~i', $kopf );
	if ( $html && preg_match( '~<body[^>]*>(.*)</body>~is', $text, $t ) ) {
		$text = $t[1];
	}
	$kopf            = preg_grep( '~^content-type:~i', $kopf, PREG_GREP_INVERT );
	$kopf[]          = 'Content-Type: text/html; charset=UTF-8';
	$mail['headers'] = array_values( $kopf );
	$mail['message'] = ekg_mail_rahmen( $html ? $text : ekg_mail_text_zu_html( $text ), (string) $mail['subject'] );
	return $mail;
}, 99 );

add_filter( 'wp_mail_from', static fn( string $von ): string => is_email( ekg_mail_optionen()['absender_mail'] ) ?: $von );
add_filter( 'wp_mail_from_name', static fn(): string => ekg_mail_optionen()['absender_name'] );

add_action( 'phpmailer_init', static function ( $post ): void {
	if ( str_contains( $post->Body, 'cid:ekg-logo' ) && is_readable( ekg_mail_logo() ) ) {
		$post->addEmbeddedImage( ekg_mail_logo(), 'ekg-logo', wp_basename( ekg_mail_logo() ) );
	}
	if ( 'text/html' === $post->ContentType ) {
		$text          = preg_replace( array( '~<(title|style)\b.*?</\1>~is', '~<br\s*/?>~i', '~</(p|tr|h\d|li)>~i' ), array( '', "\n", "\n\n" ), $post->Body );
		$text          = html_entity_decode( wp_strip_all_tags( $text ), ENT_QUOTES | ENT_HTML5, 'UTF-8' );
		$post->AltBody = trim( preg_replace( "/\n[ \t]*\n(\s*\n)+/", "\n\n", $text ) );
	}
	$o = ekg_mail_optionen();
	if ( $o['smtp_host'] ) {
		$post->isSMTP();
		$post->Host       = $o['smtp_host'];
		$post->Port       = (int) $o['smtp_port'];
		$post->SMTPSecure = 465 === (int) $o['smtp_port'] ? 'ssl' : 'tls';
		$post->SMTPAuth   = true;
		$post->Username   = $o['smtp_nutzer'];
		$post->Password   = EKG_Krypt::entschluesseln( $o['smtp_passwort'] );
		$post->Timeout    = 15;
	}
} );
