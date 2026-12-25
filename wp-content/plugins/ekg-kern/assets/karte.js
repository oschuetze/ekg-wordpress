/* Zwei-Klick-Karte: ersetzt Hinweis und Knopf erst nach dem Klick durch die Karte. Adresse und Link bleiben stehen. */
document.addEventListener( 'click', function ( e ) {
	const knopf = e.target.closest( '[data-ekg-karte]' );
	if ( ! knopf ) {
		return;
	}
	const rahmen = document.createElement( 'iframe' );
	rahmen.src = knopf.dataset.ekgKarte;
	rahmen.title = knopf.dataset.ekgKarteTitel;
	rahmen.className = 'karte';
	rahmen.tabIndex = 0;
	knopf.closest( '.zwei-klick' ).querySelector( '[data-ekg-karte-hinweis]' ).remove();
	knopf.parentElement.replaceWith( rahmen );
	rahmen.focus();
} );
