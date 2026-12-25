/** EKG Gemeindebrief – Kasten „Gemeindebrief“: PDF wählen, Abschnitte festlegen, Titelbild erzeugen, Einleitung übernehmen. Ohne Build-Schritt. */
( function ( wp ) {
	'use strict';
	const el = wp.element.createElement;
	const { useState, useRef, useEffect } = wp.element;
	const { useSelect, useDispatch } = wp.data;
	const { TextControl, Button, Modal, Notice, Spinner } = wp.components;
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
		const pdf = await ( await pdfjs() ).getDocument( { url, wasmUrl: G.pdfjs + 'wasm/', standardFontDataUrl: G.pdfjs + 'standard_fonts/' } ).promise;
		const seiten = [];
		for ( let i = 1; i <= pdf.numPages; i++ ) {
			const seite = await pdf.getPage( i ), ansicht = seite.getViewport( { scale: 1 } );
			const lang = Math.max( ansicht.width, ansicht.height ) > 2.2 * Math.min( ansicht.width, ansicht.height );
			seiten.push( { seite, breite: ansicht.width, hoehe: ansicht.height, texte: lang ? await textstuecke( seite ) : [] } );
		}
		return { seiten, geschaetzt: T.teileSchaetzen( seiten ) };
	} )().catch( ( e ) => {
		delete offen[ url ];
		throw e;
	} );
	const textstuecke = async ( seite ) => T.texte( ( await seite.getTextContent() ).items, seite.getViewport( { scale: 1 } ).transform );
	const gewaehlt = ( liste, nr ) => Math.min( Math.max( 1, parseInt( nr, 10 ) || 1 ), liste.length );

	/** Zeichnet einen Abschnitt auf eine neue Fläche. */
	async function zeichnen( { seiten }, a, breite ) {
		const scale = breite / a.b;
		const flaeche = document.createElement( 'canvas' );
		flaeche.width = Math.round( a.b * scale );
		flaeche.height = Math.round( a.h * scale );
		await seiten[ a.seite - 1 ].seite.render( { canvas: flaeche, canvasContext: flaeche.getContext( '2d' ), viewport: seiten[ a.seite - 1 ].seite.getViewport( { scale, offsetX: -a.x * scale, offsetY: -a.y * scale } ) } ).promise;
		return flaeche;
	}

	async function titelbild( dok, abschnitt, name ) {
		const flaeche = await zeichnen( dok, abschnitt, 1200 );
		const blob = await new Promise( ( fertig ) => flaeche.toBlob( fertig, 'image/jpeg', 0.86 ) );
		const daten = new FormData();
		daten.append( 'file', blob, name + '.jpg' );
		daten.append( 'title', name );
		daten.append( 'meta[ekg_copyright]', G.copyright );
		return wp.apiFetch( { path: '/wp/v2/media', method: 'POST', body: daten } );
	}

	/** Alle Abschnitte als kleine Bilder. Ein Klick macht einen davon zum Titelbild oder liest seinen Text. */
	function Auswahl( { dok, teile, wahl, laeuft, fehler, setTeile, alsTitelbild, alsText, zu } ) {
		const [ bilder, setBilder ] = useState( [] );
		const liste = T.abschnitte( dok.seiten, teile );
		const wort = teile > 1 ? 'Abschnitt' : 'Seite';
		useEffect( () => {
			let weg = false;
			( async () => {
				const fertig = [];
				setBilder( [] );
				for ( const a of liste ) {
					const bild = ( await zeichnen( dok, a, 360 ) ).toDataURL( 'image/jpeg', 0.8 );
					if ( weg ) {
						return;
					}
					fertig.push( bild );
					setBilder( [ ...fertig ] );
				}
			} )().catch( () => {} );   // Ohne Vorschaubild bleiben Nummer und Knöpfe.
			return () => ( weg = true );
		}, [ dok, teile ] );
		return el( Modal, { title: 'Titelbild und Einleitung auswählen', size: 'large', onRequestClose: zu },
			el( 'div', { style: { maxWidth: 420, marginBottom: 16 } },
				el( TextControl, { __nextHasNoMarginBottom: true, __next40pxDefaultSize: true, type: 'number', min: 1, max: 16, label: 'Teile je PDF-Seite', help: 'Bei einem Faltblatt stehen mehrere Abschnitte auf einer langen PDF-Seite. 1 = nicht geteilt.', value: teile, onChange: ( v ) => setTeile( Math.min( 16, Math.max( 1, parseInt( v, 10 ) || 1 ) ) ) } ) ),
			laeuft && el( 'p', { role: 'status' }, el( Spinner ), laeuft ),
			fehler && el( Notice, { status: 'error', isDismissible: false }, fehler ),
			el( 'ol', { className: 'ekg-gb-abschnitte', style: { listStyle: 'none', margin: 0, padding: 0, display: 'grid', gap: 20, gridTemplateColumns: 'repeat(auto-fill, minmax(220px, 1fr))' } },
				liste.map( ( a, i ) => el( 'li', { key: i, style: { margin: 0 } },
					el( 'strong', {}, wort + ' ' + ( i + 1 ) ),
					el( 'div', { style: { margin: '6px 0 8px', border: '1px solid #ccc', aspectRatio: a.b + ' / ' + a.h, background: '#f0f0f0' } }, bilder[ i ] && el( 'img', { src: bilder[ i ], alt: '', style: { display: 'block', width: '100%' } } ) ),
					el( 'div', { style: { display: 'flex', gap: 8 } },
						el( Button, { variant: wahl.titelbild === i + 1 ? 'primary' : 'secondary', size: 'compact', 'aria-pressed': wahl.titelbild === i + 1, 'aria-label': wort + ' ' + ( i + 1 ) + ' als Titelbild', disabled: !! laeuft, onClick: () => alsTitelbild( i + 1 ) }, 'Titelbild' ),
						el( Button, { variant: wahl.einleitung === i + 1 ? 'primary' : 'secondary', size: 'compact', 'aria-pressed': wahl.einleitung === i + 1, 'aria-label': wort + ' ' + ( i + 1 ) + ' als Einleitung', disabled: !! laeuft, onClick: () => alsText( i + 1 ) }, 'Einleitung' )
					)
				) )
			),
			el( 'p', { style: { marginTop: 20 } }, el( Button, { variant: 'primary', __next40pxDefaultSize: true, onClick: zu }, 'Fertig' ) )
		);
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
		const [ text, setText ] = useState( '' );
		const [ titelzeilen, setTitelzeilen ] = useState( [] );
		const [ dok, setDok ] = useState( null );
		const [ fenster, setFenster ] = useState( false );
		const feld = useRef( null );
		const url = datei?.source_url;

		// „Teile-Titelbild-Einleitung“, Teile 0 = selbst erkennen. Ohne eigene Angabe gilt die der letzten Ausgabe.
		const [ teile, nrBild, nrText ] = ( meta.ekg_pdf_auswahl || G.auswahl ).split( '-' ).map( Number );
		const merken = ( t, b, e ) => editPost( { meta: { ekg_pdf_auswahl: [ t, b, e ].join( '-' ) } } );
		const teileJetzt = dok ? teile || dok.geschaetzt : 1;
		const anzahl = dok ? T.abschnitte( dok.seiten, teileJetzt ).length : 0;
		const wort = teileJetzt > 1 ? 'Abschnitt' : 'Seite';
		const laden = async ( adresse ) => {
			const d = await oeffnen( adresse );
			setDok( d );
			return [ d, T.abschnitte( d.seiten, teile || d.geschaetzt ), ( teile || d.geschaetzt ) > 1 ? 'Abschnitt' : 'Seite' ];
		};
		// Eine gespeicherte Ausgabe: Aufteilung gleich beim Öffnen lesen, damit die Nummern stimmen.
		useEffect( () => {
			let weg = false;
			setDok( null );
			url && oeffnen( url ).then( ( d ) => weg || setDok( d ) ).catch( () => {} );
			return () => ( weg = true );
		}, [ url ] );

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
			const [ d, liste, w ] = await laden( adresse );
			const n = gewaehlt( liste, nr ), a = liste[ n - 1 ];
			const absaetze = T.absaetze( await textstuecke( d.seiten[ a.seite - 1 ].seite ), a );
			setText( absaetze.map( ( p ) => p.text ).join( '\n\n' ) );
			setTitelzeilen( absaetze.filter( ( p ) => p.titel ).map( ( p ) => p.text ) );
			if ( ! absaetze.length ) {
				throw new Error( w + ' ' + n + ' enthält keinen lesbaren Text. Bitte etwas anderes auswählen oder die Einleitung selbst schreiben.' );
			}
		} );
		const bildMachen = ( adresse, nr ) => tun( 'Titelbild wird erzeugt …', async () => {
			const [ d, liste ] = await laden( adresse );
			const m = await titelbild( d, liste[ gewaehlt( liste, nr ) - 1 ], 'Gemeindebrief ' + ( meta.ekg_ausgabe || '' ) );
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
				editPost( { meta: { ekg_pdf: d.id, ekg_pdf_auswahl: [ teile, nrBild, nrText ].join( '-' ) } } );
				await bildMachen( d.url, nrBild );
				await lesen( d.url, nrText );
			} );
			wahl.open();
		};
		const uebernehmen = () => {
			const f = feld.current;
			const wahl = ( f.value.slice( f.selectionStart, f.selectionEnd ).trim() || f.value.trim() ).split( /\n\s*\n/ ).map( ( a ) => a.trim() ).filter( Boolean );
			const { escapeHTML } = wp.escapeHtml;
			insertBlocks( wahl.map( ( a ) => titelzeilen.includes( a )
				? wp.blocks.createBlock( 'core/heading', { level: 2, content: escapeHTML( a ) } )
				: wp.blocks.createBlock( 'core/paragraph', { content: escapeHTML( a ) } ) ) );
		};
		const monat = ( v ) => {
			editPost( { meta: { ekg_ausgabe: v } } );
			if ( /^20\d\d-/.test( v ) && ( ! titel || /^Gemeindebrief \S+ \d{1,4}$/.test( titel ) ) ) {   // Beim Tippen der Jahreszahl kommt zuerst 0002, 0020 …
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
				el( 'p', { style: { margin: '16px 0 6px', fontWeight: 500 } }, '3. Titelbild und Einleitung' ),
				dok && el( 'p', {}, teileJetzt > 1 ? 'Faltblatt mit ' + anzahl + ' Abschnitten.' : anzahl + ( 1 === anzahl ? ' Seite.' : ' Seiten.' ) ),
				el( Button, { variant: 'secondary', __next40pxDefaultSize: true, disabled: !! laeuft || ! dok, onClick: () => setFenster( true ) }, 'Ansehen und auswählen' ),
				dok && el( 'p', { style: { marginTop: 12 } }, bild ? 'Titelbild ist gesetzt, siehe „Beitragsbild“.' : 'Titelbild fehlt noch.' ),
				dok && el( 'div', { style: { display: 'grid', gap: 8, justifyItems: 'start' } },
					! bild && el( Button, { variant: 'secondary', __next40pxDefaultSize: true, disabled: !! laeuft, onClick: () => bildMachen( url, nrBild ) }, 'Aus ' + wort + ' ' + Math.min( nrBild, anzahl ) + ' erzeugen' ),
					! text && el( Button, { variant: 'secondary', __next40pxDefaultSize: true, disabled: !! laeuft, onClick: () => lesen( url, nrText ) }, 'Text aus ' + wort + ' ' + Math.min( nrText, anzahl ) + ' lesen' )
				),
				text && el( 'div', {},
					el( 'label', { htmlFor: 'ekg-gb-text' }, 'Text aus ' + wort + ' ' + Math.min( nrText, anzahl ) + ':' ),
					el( 'textarea', { id: 'ekg-gb-text', ref: feld, rows: 14, value: text, onChange: ( e ) => setText( e.target.value ), style: { width: '100%', margin: '6px 0 8px' } } ),
					el( Button, { variant: 'primary', __next40pxDefaultSize: true, onClick: uebernehmen }, 'Text übernehmen' ),
					el( 'p', { style: { fontSize: 12, color: '#50575e' } }, 'Übernommen wird der ganze Text oder nur der Teil, den Sie markieren. Trennstriche sind schon entfernt. Bitte den Text im Editor trotzdem einmal lesen. Unterschriften, die im PDF ein Bild sind, fehlen.' )
				),
				fenster && dok && el( Auswahl, {
					dok, teile: teileJetzt, laeuft, fehler, zu: () => setFenster( false ),
					wahl: { titelbild: Math.min( nrBild, anzahl ), einleitung: Math.min( nrText, anzahl ) },
					setTeile: ( t ) => merken( t === dok.geschaetzt ? 0 : t, nrBild, nrText ),
					alsTitelbild: ( n ) => {
						merken( teile, n, nrText );
						bildMachen( url, n );
					},
					alsText: ( n ) => {
						merken( teile, nrBild, n );
						lesen( url, n );
					},
				} )
			)
		);
	}
	if ( G.bereichFest ) {
		wp.data.dispatch( 'core/editor' ).removeEditorPanel( 'taxonomy-panel-bereich' );   // Der Server setzt immer die Kirchengemeinde.
	}
	wp.plugins.registerPlugin( 'ekg-gemeindebrief', { render: Kasten } );
}( window.wp ) );
