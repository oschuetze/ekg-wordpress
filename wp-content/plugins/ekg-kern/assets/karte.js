/* Zwei-Klick-Karte: ersetzt den Hinweis erst nach dem Klick durch die Karte. */
document.addEventListener( 'click', function ( e ) {
	const knopf = e.target.closest( '[data-ekg-karte]' );
	if ( ! knopf ) {
		return;
	}
	const rahmen = document.createElement( 'iframe' );
	rahmen.src = knopf.dataset.ekgKarte;
	rahmen.title = 'Karte von OpenStreetMap';
	rahmen.className = 'karte';
	const kasten = knopf.closest( '.zwei-klick' );
	kasten.replaceChildren( rahmen );
	rahmen.tabIndex = 0;
	rahmen.focus();
} );
