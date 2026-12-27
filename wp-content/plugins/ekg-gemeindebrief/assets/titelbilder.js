/** Liste der Ausgaben: erzeugt Titelbilder nacheinander neu. Bricht jemand ab, bleiben die fertigen erhalten und der Rest steht beim nächsten Aufruf wieder an. */
( function ( wp ) {
	'use strict';
	const kasten = document.getElementById( 'ekg-titelbilder' );
	const T = window.ekgPdfText;
	const { oeffnen, titelbild } = window.ekgGemeindebriefPdf;
	const [ teile, nr, einleitung ] = window.ekgGemeindebrief.auswahl.split( '-' ).map( Number );
	const knopf = kasten.querySelector( 'button' ), stand = kasten.querySelector( '[role=status]' );

	const gefunden = {};   // Seitenformat => { Teile: Anzahl der Ausgaben }
	const format = ( { seiten } ) => Math.round( seiten[ 0 ].breite ) + 'x' + Math.round( seiten[ 0 ].hoehe );

	/** Ragt in einer Ausgabe Text über einen Falz, lässt sich die Teilung nicht erkennen. Dann gilt die der meisten anderen Ausgaben im selben Format. */
	const ueblich = ( dok ) => Number( Object.entries( gefunden[ format( dok ) ] || {} ).sort( ( p, q ) => q[ 1 ] - p[ 1 ] )[ 0 ]?.[ 0 ] || 0 );

	async function erneuern( ausgabe, zweiterVersuch ) {
		const dok = await oeffnen( ausgabe.pdf );
		try {
			const n = teile || ( zweiterVersuch ? ueblich( dok ) : dok.geschaetzt );
			const abschnitt = T.abschnitte( dok.seiten, n )[ nr - 1 ];
			if ( ! abschnitt || abschnitt.h > 1.8 * abschnitt.b ) {
				throw new Error( 'Die Abschnitte im PDF wurden nicht erkannt.' );
			}
			const bild = await titelbild( dok, abschnitt, 'Gemeindebrief ' + ausgabe.ausgabe, ausgabe.id );
			await wp.apiFetch( { path: '/wp/v2/gemeindebrief/' + ausgabe.id, method: 'POST', data: { featured_media: bild.id, meta: { ekg_pdf_auswahl: [ zweiterVersuch ? n : teile, nr, einleitung ].join( '-' ) } } } );
			const zahl = gefunden[ format( dok ) ] ??= {};
			zahl[ n ] = ( zahl[ n ] || 0 ) + 1;
		} finally {
			dok.schliessen();
		}
	}

	knopf.addEventListener( 'click', async () => {
		const liste = window.ekgTitelbilder, fehler = [];
		const warnen = ( e ) => e.preventDefault();
		knopf.disabled = true;
		window.addEventListener( 'beforeunload', warnen );
		let offen = liste, fertig = 0;
		for ( const zweiterVersuch of [ false, true ] ) {
			const nochmal = [];
			for ( const ausgabe of offen ) {
				stand.textContent = ( fertig + 1 ) + ' von ' + liste.length + ': ' + ausgabe.name + ' …';
				try {
					await erneuern( ausgabe, zweiterVersuch );
					fertig++;
				} catch ( e ) {
					zweiterVersuch ? fehler.push( ausgabe.name + ': ' + ( e.message || 'Das hat nicht geklappt.' ) ) : nochmal.push( ausgabe );
				}
			}
			offen = nochmal;
		}
		window.removeEventListener( 'beforeunload', warnen );
		knopf.remove();
		stand.textContent = ( liste.length - fehler.length ) + ' von ' + liste.length + ' Titelbildern sind neu.' + ( fehler.length ? ' Bitte diese Ausgaben öffnen und das Titelbild von Hand wählen:' : '' );
		if ( fehler.length ) {
			const ul = document.createElement( 'ul' );
			ul.style.cssText = 'list-style:disc;margin:0 0 1em 1.5em';
			fehler.forEach( ( f ) => ul.appendChild( document.createElement( 'li' ) ).textContent = f );
			kasten.append( ul );
		}
	} );
}( window.wp ) );
