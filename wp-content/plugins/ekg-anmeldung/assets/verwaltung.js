/** Anmeldungen in der Verwaltung: Fragen ergänzen, Rückfragen, Drucken, Pakete weitersenden. */
( function () {
	'use strict';
	const zeigen = ( feld ) => {
		const art = feld.querySelector( '[data-art]' ).value;
		feld.querySelectorAll( '[data-nur]' ).forEach( ( e ) => { e.hidden = ! e.dataset.nur.split( ' ' ).includes( art ); } );
		const pflicht = feld.querySelector( '[data-pflicht]' );
		pflicht.disabled = feld.querySelector( '[data-gesundheit]' ).checked;   // Gesundheitsangaben sind immer freiwillig
		pflicht.checked = pflicht.checked && ! pflicht.disabled;
		feld.querySelector( '[data-min]' ).textContent = art === 'geburtsdatum' ? 'Mindestalter' : 'Mindestens';
		feld.querySelector( '[data-max]' ).textContent = art === 'geburtsdatum' ? 'Höchstalter' : 'Höchstens';
	};
	const felder = document.querySelector( '[data-felder]' );
	if ( felder ) {
		let nr = 1000;
		felder.querySelectorAll( '[data-feld]' ).forEach( zeigen );
		felder.addEventListener( 'change', ( e ) => e.target.matches( '[data-art],[data-gesundheit]' ) && zeigen( e.target.closest( '[data-feld]' ) ) );
		felder.addEventListener( 'click', ( e ) => {
			if ( e.target.matches( '[data-feld-weg]' ) ) {
				e.target.closest( '[data-feld]' ).remove();
				document.querySelector( '[data-neues-feld]' ).focus();
			}
		} );
		document.querySelector( '[data-neues-feld]' ).addEventListener( 'click', () => {
			const halter = document.createElement( 'div' );
			halter.innerHTML = document.querySelector( '[data-feldvorlage]' ).innerHTML.replaceAll( '__N__', String( nr++ ) );
			const neu = halter.firstElementChild;
			felder.append( neu );
			zeigen( neu );
			neu.querySelector( 'input[type=text]' ).focus();
		} );
	}
	document.addEventListener( 'click', ( e ) => {
		const knopf = e.target.closest( '[data-frage]' );
		if ( knopf && ( ! knopf.form || knopf.form.checkValidity() ) && ! window.confirm( knopf.dataset.frage ) ) {
			e.preventDefault();
		}
		if ( e.target.closest( '[data-drucken]' ) ) {
			window.print();
		}
	} );
	const weiter = document.querySelector( '[data-weiter]' );
	if ( weiter ) {
		setTimeout( () => weiter.submit(), 3000 );
	}
}() );
