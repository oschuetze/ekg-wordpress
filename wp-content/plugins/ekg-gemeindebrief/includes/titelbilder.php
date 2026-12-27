<?php
/** Liste der Ausgaben: Titelbilder, die einen ganzen Druckbogen zeigen (zum Beispiel nach einem Umzug), auf Knopfdruck aus den PDFs neu erzeugen. */
defined( 'ABSPATH' ) || exit;

/** Ausgaben, deren Titelbild viel höher als breit ist und bei denen noch niemand einen Abschnitt gewählt hat. Nur solche, die die Person ändern und veröffentlichen darf. */
function ekg_gemeindebriefe_mit_druckbogen(): array {
	$liste = array();
	foreach ( get_posts( array( 'post_type' => 'gemeindebrief', 'post_status' => array( 'publish', 'future', 'pending', 'draft', 'private' ), 'numberposts' => -1 ) ) as $p ) {
		$bild = wp_get_attachment_metadata( get_post_thumbnail_id( $p ) ) ?: array();
		$pdf  = (int) get_post_meta( $p->ID, 'ekg_pdf', true );
		if ( ( $bild['height'] ?? 0 ) > 1.8 * ( $bild['width'] ?? 0 ) && ! get_post_meta( $p->ID, 'ekg_pdf_auswahl', true ) && 'application/pdf' === get_post_mime_type( $pdf ) && current_user_can( 'edit_post', $p->ID ) && current_user_can( 'publish_post', $p->ID ) ) {
			$liste[] = array( 'id' => $p->ID, 'ausgabe' => (string) get_post_meta( $p->ID, 'ekg_ausgabe', true ), 'name' => ekg_gemeindebrief_bezeichnung( $p->ID ) ?: get_the_title( $p ), 'pdf' => (string) wp_get_attachment_url( $pdf ) );
		}
	}
	return $liste;
}

add_action( 'admin_notices', static function (): void {
	if ( 'edit-gemeindebrief' !== ( get_current_screen()->id ?? '' ) || ! current_user_can( 'upload_files' ) ) {
		return;
	}
	$liste = ekg_gemeindebriefe_mit_druckbogen();
	if ( ! $liste ) {
		return;
	}
	ekg_gemeindebrief_skripte();
	wp_enqueue_script( 'ekg-gemeindebrief-titelbilder', plugins_url( 'assets/titelbilder.js', __DIR__ ), array( 'ekg-gemeindebrief-pdf' ), EKG_GEMEINDEBRIEF_VERSION, true );
	wp_add_inline_script( 'ekg-gemeindebrief-titelbilder', 'window.ekgTitelbilder = ' . wp_json_encode( $liste ) . ';', 'before' );
	$n = count( $liste );
	echo '<div class="notice notice-info" id="ekg-titelbilder"><p><strong>' . esc_html( 1 === $n ? 'Bei einer Ausgabe zeigt das Titelbild den ganzen Druckbogen.' : 'Bei ' . $n . ' Ausgaben zeigt das Titelbild den ganzen Druckbogen.' ) . '</strong> Ein Klick erzeugt es neu aus dem PDF, mit demselben Abschnitt wie bei der letzten Ausgabe. Die bisherigen Bilder bleiben in der Mediathek. Bitte lassen Sie dieses Fenster so lange offen.</p><p><button type="button" class="button button-primary">Titelbilder neu erzeugen</button> <span role="status"></span></p></div>';
} );
