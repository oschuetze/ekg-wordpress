/** Startet ein Video erst nach dem Klick. Ohne JavaScript führt der Link zu YouTube. */
document.addEventListener( 'click', ( e ) => {
	const link = e.target.closest( '.ekg-video :is(.abspielen, .abspielen-bild, .abspielen-knopf)' );
	if ( ! link || e.ctrlKey || e.metaKey || e.shiftKey ) {
		return;
	}
	e.preventDefault();
	const video = link.closest( '.ekg-video' );
	const flaeche = video.querySelector( '[data-ekg-video]' );
	const rahmen = document.createElement( 'iframe' );
	rahmen.src = 'https://www.youtube-nocookie.com/embed/' + flaeche.dataset.ekgVideo + '?autoplay=1&rel=0';
	rahmen.title = flaeche.dataset.titel;
	rahmen.allow = 'autoplay; encrypted-media; picture-in-picture; fullscreen';
	rahmen.allowFullscreen = true;
	rahmen.referrerPolicy = 'strict-origin-when-cross-origin';
	flaeche.replaceChildren( rahmen );
	rahmen.focus();
	video.querySelector( '.knopf' )?.remove();   // Das Video läuft schon.
} );
