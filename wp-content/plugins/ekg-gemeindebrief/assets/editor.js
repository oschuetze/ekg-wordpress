/** EKG Gemeindebrief – Kasten „Gemeindebrief“: PDF wählen, Titelbild erzeugen, Einleitung übernehmen. Ohne Build-Schritt. */
( function ( wp ) {
	'use strict';
	const el = wp.element.createElement;
	const { useState, useRef } = wp.element;
	const { useSelect, useDispatch } = wp.data;
	const { TextControl, Button, Notice, Spinner } = wp.components;
	const G = window.ekgGemeindebrief;

	let geladen;
	const pdfjs = () => geladen ??= import( G.pdfjs + 'pdf.min.js?v=' + G.version ).then( ( m ) => {
		m.GlobalWorkerOptions.workerSrc = G.pdfjs + 'pdf.worker.min.js?v=' + G.version;
		return m;
	} );
	const oeffnen = ( url ) => pdfjs().then( ( m ) => m.getDocument( { url, wasmUrl: G.pdfjs + 'wasm/', standardFontDataUrl: G.pdfjs + 'standard_fonts/' } ).promise );

	async function titelbild( pdf, name ) {
		const seite = await pdf.getPage( 1 );
		const roh = seite.getViewport( { scale: 1 } );
		const ansicht = seite.getViewport( { scale: 1200 / roh.width } );
		const flaeche = document.createElement( 'canvas' );
		flaeche.width = Math.round( ansicht.width );
		flaeche.height = Math.round( ansicht.height );
		await seite.render( { canvas: flaeche, canvasContext: flaeche.getContext( '2d' ), viewport: ansicht } ).promise;
		const blob = await new Promise( ( fertig ) => flaeche.toBlob( fertig, 'image/jpeg', 0.86 ) );
		const daten = new FormData();
		daten.append( 'file', blob, name + '.jpg' );
		daten.append( 'title', name );
		daten.append( 'meta[ekg_copyright]', G.copyright );
		return wp.apiFetch( { path: '/wp/v2/media', method: 'POST', body: daten } );
	}

	function Kasten() {
		const { meta, titel, bild } = useSelect( ( s ) => {
			const e = s( 'core/editor' );
			return { meta: e.getEditedPostAttribute( 'meta' ) || {}, titel: e.getEditedPostAttribute( 'title' ), bild: e.getEditedPostAttribute( 'featured_media' ) };
		}, [] );
		const datei = useSelect( ( s ) => meta.ekg_pdf ? s( 'core' ).getEntityRecord( 'postType', 'attachment', meta.ekg_pdf ) : null, [ meta.ekg_pdf ] );
		const { editPost } = useDispatch( 'core/editor' );
		const { insertBlocks } = useDispatch( 'core/block-editor' );
		const [ laeuft, setLaeuft ] = useState( '' );
		const [ fehler, setFehler ] = useState( '' );
		const [ seite, setSeite ] = useState( String( G.seite ) );
		const [ text, setText ] = useState( '' );
		const [ seiten, setSeiten ] = useState( 0 );
		const feld = useRef( null );
		const url = datei?.source_url;

		const tun = async ( was, fn ) => {
			setLaeuft( was );
			setFehler( '' );
			try {
				await fn();
			} catch ( e ) {
				setFehler( e.message || 'Das hat nicht geklappt.' );
			}
			setLaeuft( '' );
		};
		const lesen = ( adresse, nr ) => tun( 'Text wird gelesen …', async () => {
			const pdf = await oeffnen( adresse );
			setSeiten( pdf.numPages );
			const n = Math.min( Math.max( 1, parseInt( nr, 10 ) || 1 ), pdf.numPages );
			setSeite( String( n ) );
			const inhalt = await ( await pdf.getPage( n ) ).getTextContent();
			const liste = window.ekgPdfText.absaetze( inhalt.items );
			setText( liste.join( '\n\n' ) );
			if ( ! liste.length ) {
				throw new Error( 'Auf Seite ' + n + ' steht kein lesbarer Text. Bitte eine andere Seite wählen oder die Einleitung selbst schreiben.' );
			}
		} );
		const bildMachen = ( adresse ) => tun( 'Titelbild wird erzeugt …', async () => {
			const m = await titelbild( await oeffnen( adresse ), 'Gemeindebrief ' + ( meta.ekg_ausgabe || '' ) );
			editPost( { featured_media: m.id } );
		} );
		const waehlen = () => {
			const wahl = wp.media( { title: 'PDF des Gemeindebriefs', library: { type: 'application/pdf' }, multiple: false, button: { text: 'Dieses PDF verwenden' } } );
			wahl.on( 'select', async () => {
				const d = wahl.state().get( 'selection' ).first().toJSON();
				if ( 'application/pdf' !== d.mime ) {
					setFehler( 'Bitte eine PDF-Datei wählen.' );
					return;
				}
				editPost( { meta: { ekg_pdf: d.id } } );
				await bildMachen( d.url );
				await lesen( d.url, seite );
			} );
			wahl.open();
		};
		const uebernehmen = () => {
			const f = feld.current;
			const markiert = f.value.slice( f.selectionStart, f.selectionEnd ).trim();
			if ( ! markiert ) {
				setFehler( 'Bitte zuerst im Textfeld den Absatz markieren, der als Einleitung erscheinen soll.' );
				return;
			}
			setFehler( '' );
			const { escapeHTML } = wp.escapeHtml;
			insertBlocks( markiert.split( /\n\s*\n/ ).map( ( a ) => wp.blocks.createBlock( 'core/paragraph', { content: escapeHTML( a.trim() ) } ) ) );
		};
		const monat = ( v ) => {
			editPost( { meta: { ekg_ausgabe: v } } );
			if ( v && ( ! titel || /^Gemeindebrief \S+ \d{4}$/.test( titel ) ) ) {
				editPost( { title: 'Gemeindebrief ' + new Date( v + '-15' ).toLocaleDateString( 'de-DE', { month: 'long', year: 'numeric' } ) } );
			}
		};

		return el( wp.editor.PluginDocumentSettingPanel, { name: 'ekg-gemeindebrief', title: 'Gemeindebrief', initialOpen: true },
			el( TextControl, { __nextHasNoMarginBottom: true, __next40pxDefaultSize: true, label: '1. Ausgabe (Jahr und Monat)', type: 'month', placeholder: 'JJJJ-MM', value: meta.ekg_ausgabe || '', onChange: monat } ),
			el( 'p', { style: { margin: '16px 0 6px', fontWeight: 500 } }, '2. PDF' ),
			datei && el( 'p', { style: { overflowWrap: 'anywhere' } }, ( url || '' ).split( '/' ).pop() ),
			el( Button, { variant: meta.ekg_pdf ? 'secondary' : 'primary', __next40pxDefaultSize: true, disabled: !! laeuft, onClick: waehlen }, meta.ekg_pdf ? 'Anderes PDF wählen' : 'PDF hochladen oder wählen' ),
			laeuft && el( 'p', { role: 'status' }, el( Spinner ), laeuft ),
			fehler && el( Notice, { status: 'error', isDismissible: false }, fehler ),
			url && el( 'div', {},
				el( 'p', { style: { margin: '16px 0 6px', fontWeight: 500 } }, '3. Titelbild' ),
				el( 'p', {}, bild ? 'Ist gesetzt, siehe „Beitragsbild“.' : 'Fehlt noch.' ),
				el( Button, { variant: 'secondary', __next40pxDefaultSize: true, disabled: !! laeuft, onClick: () => bildMachen( url ) }, bild ? 'Neu aus Seite 1 erzeugen' : 'Aus Seite 1 erzeugen' ),
				el( 'p', { style: { margin: '16px 0 6px', fontWeight: 500 } }, '4. Einleitung' ),
				el( 'div', { style: { display: 'flex', gap: 8, alignItems: 'flex-end', marginBottom: 8 } },
					el( TextControl, { __nextHasNoMarginBottom: true, __next40pxDefaultSize: true, label: 'Seite' + ( seiten ? ' (von ' + seiten + ')' : '' ), type: 'number', min: 1, max: seiten || undefined, value: seite, onChange: setSeite } ),
					el( Button, { variant: 'secondary', __next40pxDefaultSize: true, disabled: !! laeuft, onClick: () => lesen( url, seite ) }, 'Text lesen' )
				),
				text && el( 'div', {},
					el( 'label', { htmlFor: 'ekg-gb-text' }, 'Den Absatz für die Einleitung markieren:' ),
					el( 'textarea', { id: 'ekg-gb-text', ref: feld, rows: 14, value: text, onChange: ( e ) => setText( e.target.value ), style: { width: '100%', margin: '6px 0 8px' } } ),
					el( Button, { variant: 'primary', __next40pxDefaultSize: true, onClick: uebernehmen }, 'Markierten Text übernehmen' ),
					el( 'p', { style: { fontSize: 12, color: '#50575e' } }, 'Trennstriche sind schon entfernt. Bitte den Text im Editor trotzdem einmal lesen.' )
				)
			)
		);
	}
	wp.plugins.registerPlugin( 'ekg-gemeindebrief', { render: Kasten } );
}( window.wp ) );
