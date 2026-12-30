/* Personen > Reihenfolge: ziehen mit jQuery UI (in WordPress enthalten), dazu Pfeile für Tastatur und Touch. */
( function ( $ ) {
	const liste = document.getElementById( 'ekg-reihe-liste' );
	if ( ! liste ) {
		return;
	}
	const form = document.getElementById( 'ekg-reihe-form' );
	const stand = () => [ ...liste.querySelectorAll( 'input[name="personen[]"]' ) ].map( ( e ) => e.value ).join();
	const anfang = stand();
	let sendet = false;

	function pruefen() {
		[ ...liste.children ].forEach( ( li, i, alle ) => {
			li.querySelector( '[data-richtung="hoch"]' ).disabled = 0 === i;
			li.querySelector( '[data-richtung="runter"]' ).disabled = alle.length - 1 === i;
		} );
		document.getElementById( 'ekg-reihe-offen' ).hidden = stand() === anfang;
	}

	liste.addEventListener( 'click', ( e ) => {
		const knopf = e.target.closest( '[data-richtung]' );
		if ( ! knopf ) {
			return;
		}
		const li = knopf.closest( 'li' );
		if ( 'hoch' === knopf.dataset.richtung ) {
			li.previousElementSibling?.before( li );
		} else {
			li.nextElementSibling?.after( li );
		}
		pruefen();
		( knopf.disabled ? li.querySelector( '[data-richtung]:not(:disabled)' ) : knopf )?.focus();
		wp.a11y.speak( li.querySelector( 'strong' ).textContent + ': Platz ' + ( [ ...liste.children ].indexOf( li ) + 1 ) + ' von ' + liste.children.length );
	} );
	$( liste ).sortable( { axis: 'y', cancel: 'button', placeholder: 'platzhalter', forcePlaceholderSize: true, tolerance: 'pointer', stop: pruefen } );

	form.addEventListener( 'submit', () => { sendet = true; } );
	window.addEventListener( 'beforeunload', ( e ) => {
		if ( ! sendet && stand() !== anfang ) {
			e.preventDefault();
		}
	} );
	const wahl = document.getElementById( 'ekg-reihe-gruppe' );
	wahl.addEventListener( 'change', () => wahl.form.requestSubmit() );
	pruefen();
}( jQuery ) );
