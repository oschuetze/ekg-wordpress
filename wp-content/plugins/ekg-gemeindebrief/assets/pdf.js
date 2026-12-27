/** Öffnet PDFs mit PDF.js und macht aus einem Abschnitt ein Titelbild. Gemeinsam für den Editor und die Liste der Ausgaben. */
( function ( wp ) {
	'use strict';
	const G = window.ekgGemeindebrief;
	const T = window.ekgPdfText;

	let geladen;
	const pdfjs = () => geladen ??= import( G.pdfjs + 'pdf.min.js?v=' + G.version ).then( ( m ) => {
		m.GlobalWorkerOptions.workerSrc = G.pdfjs + 'pdf.worker.min.js?v=' + G.version;
		return m;
	} );

	/** Öffnet das PDF, misst alle Seiten und schätzt, ob es ein Faltblatt mit mehreren Abschnitten je PDF-Seite ist. */
	const offen = {};
	const oeffnen = ( url ) => offen[ url ] ??= ( async () => {
		const auftrag = ( await pdfjs() ).getDocument( { url, wasmUrl: G.pdfjs + 'wasm/', standardFontDataUrl: G.pdfjs + 'standard_fonts/' } );
		const pdf = await auftrag.promise;
		const seiten = [];
		for ( let i = 1; i <= pdf.numPages; i++ ) {
			const seite = await pdf.getPage( i ), ansicht = seite.getViewport( { scale: 1 } );
			const lang = Math.max( ansicht.width, ansicht.height ) > 2.2 * Math.min( ansicht.width, ansicht.height );
			seiten.push( { seite, breite: ansicht.width, hoehe: ansicht.height, texte: lang ? await textstuecke( seite ) : [] } );
		}
		return { seiten, geschaetzt: T.teileSchaetzen( seiten ), schliessen: () => {
			delete offen[ url ];   // viele PDFs nacheinander: Speicher freigeben
			auftrag.destroy();
		} };
	} )().catch( ( e ) => {
		delete offen[ url ];
		throw e;
	} );
	const textstuecke = async ( seite ) => T.texte( ( await seite.getTextContent() ).items, seite.getViewport( { scale: 1 } ).transform );

	/** Zeichnet einen Abschnitt auf eine neue Fläche. */
	async function zeichnen( { seiten }, a, breite ) {
		const scale = breite / a.b;
		const flaeche = document.createElement( 'canvas' );
		flaeche.width = Math.round( a.b * scale );
		flaeche.height = Math.round( a.h * scale );
		await seiten[ a.seite - 1 ].seite.render( { canvas: flaeche, canvasContext: flaeche.getContext( '2d' ), viewport: seiten[ a.seite - 1 ].seite.getViewport( { scale, offsetX: -a.x * scale, offsetY: -a.y * scale } ) } ).promise;
		return flaeche;
	}

	async function titelbild( dok, abschnitt, name, beitrag = 0 ) {
		const flaeche = await zeichnen( dok, abschnitt, 1200 );
		const blob = await new Promise( ( fertig ) => flaeche.toBlob( fertig, 'image/jpeg', 0.86 ) );
		const daten = new FormData();
		daten.append( 'file', blob, name + '.jpg' );
		daten.append( 'title', name );
		daten.append( 'meta[ekg_copyright]', G.copyright );
		beitrag && daten.append( 'post', beitrag );
		return wp.apiFetch( { path: '/wp/v2/media', method: 'POST', body: daten } );
	}

	window.ekgGemeindebriefPdf = { oeffnen, textstuecke, zeichnen, titelbild };
}( window.wp ) );
