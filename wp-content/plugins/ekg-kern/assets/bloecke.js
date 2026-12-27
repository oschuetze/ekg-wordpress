/** Infobox, Zeitleiste und Diagramm im Editor. Ohne Build-Schritt. Die Ausgabe auf der Website kommt vom Server (includes/inhaltsbloecke.php). */
( function ( wp ) {
	'use strict';
	const el = wp.element.createElement;
	const { useBlockProps, useInnerBlocksProps, InnerBlocks, InspectorControls, PlainText } = wp.blockEditor;
	const { PanelBody, SelectControl, TextControl, TextareaControl } = wp.components;
	const K = window.ekgBloecke;
	const groesse = { __nextHasNoMarginBottom: true, __next40pxDefaultSize: true };
	const speichern = () => el( InnerBlocks.Content );
	const teile = [ 'core/paragraph', 'core/list', 'core/buttons', 'core/image', 'core/file' ];
	const Zeile = ( props ) => el( PlainText, Object.assign( { __experimentalVersion: 2 }, props ) );

	wp.blocks.registerBlockType( 'ekg/infobox', {
		edit( { attributes: a, setAttributes: setze } ) {
			const innen = useInnerBlocksProps( {}, { allowedBlocks: teile, template: [ [ 'core/paragraph', { placeholder: 'Text des Hinweises' } ] ] } );
			return el( wp.element.Fragment, {},
				el( InspectorControls, {}, el( PanelBody, { title: 'Infobox' },
					el( SelectControl, Object.assign( { label: 'Art', value: a.art, options: K.infobox, onChange: ( art ) => setze( { art } ) }, groesse ) ) ) ),
				el( 'div', useBlockProps( { className: 'infobox infobox-' + a.art } ),
					el( 'svg', { viewBox: '0 0 24 24', width: 28, height: 28, fill: 'none', stroke: 'currentColor', strokeWidth: 2, strokeLinecap: 'round', strokeLinejoin: 'round', 'aria-hidden': true, dangerouslySetInnerHTML: { __html: K.zeichen[ a.art ] } } ),
					el( 'div', {},
						el( Zeile, { className: 'infobox-titel', value: a.titel, onChange: ( titel ) => setze( { titel } ), placeholder: 'Überschrift (freiwillig)', 'aria-label': 'Überschrift der Infobox' } ),
						el( 'div', innen ) ) )
			);
		},
		save: speichern
	} );

	wp.blocks.registerBlockType( 'ekg/zeitleiste', {
		edit: () => el( 'ol', useInnerBlocksProps( useBlockProps( { className: 'zeitleiste' } ), {
			allowedBlocks: [ 'ekg/zeitleiste-eintrag' ], template: [ [ 'ekg/zeitleiste-eintrag' ], [ 'ekg/zeitleiste-eintrag' ] ], renderAppender: InnerBlocks.ButtonBlockAppender
		} ) ),
		save: speichern
	} );
	wp.blocks.registerBlockType( 'ekg/zeitleiste-eintrag', {
		edit( { attributes: a, setAttributes: setze } ) {
			const innen = useInnerBlocksProps( {}, { allowedBlocks: teile, template: [ [ 'core/paragraph', { placeholder: 'Was ist passiert?' } ] ] } );
			return el( 'li', useBlockProps(),
				el( Zeile, { className: 'zeit', value: a.zeit, onChange: ( zeit ) => setze( { zeit } ), placeholder: 'Jahr oder Datum', 'aria-label': 'Zeitangabe' } ),
				el( 'div', {},
					el( Zeile, { tagName: 'h3', className: 'zeitleiste-titel', value: a.titel, onChange: ( titel ) => setze( { titel } ), placeholder: 'Überschrift (freiwillig)', 'aria-label': 'Überschrift des Eintrags' } ),
					el( 'div', innen ) ) );
		},
		save: speichern
	} );

	/* Der Server liefert dieselbe Ausgabe wie auf der Website, gezeichnet wird nach jeder neuen Antwort. */
	wp.blocks.registerBlockType( 'ekg/diagramm', {
		edit( { attributes: a, setAttributes: setze } ) {
			const ref = wp.element.useRef();
			wp.element.useEffect( () => {
				const zeichne = () => window.ekgDiagramme( ref.current );
				const waechter = new window.MutationObserver( zeichne );
				waechter.observe( ref.current, { childList: true, subtree: true, attributes: true, attributeFilter: [ 'data-diagramm' ] } );
				zeichne();
				return () => waechter.disconnect();
			}, [] );
			const feld = ( name, label, help ) => el( TextControl, Object.assign( { label, help, value: a[ name ], onChange: ( w ) => setze( { [ name ]: w } ) }, groesse ) );
			const fortschritt = 'fortschritt' === a.art;
			return el( wp.element.Fragment, {},
				el( InspectorControls, {}, el( PanelBody, { title: 'Diagramm' },
					el( SelectControl, Object.assign( { label: 'Art', value: a.art, options: K.diagramm, onChange: ( art ) => setze( { art } ) }, groesse ) ),
					feld( 'titel', 'Überschrift' ),
					el( TextareaControl, { __nextHasNoMarginBottom: true, label: 'Zahlen', rows: 8, value: a.daten, onChange: ( daten ) => setze( { daten } ),
						placeholder: fortschritt ? 'Neues Dach; 12500; 40000' : 'Taufen; 24\nTrauungen; 9',
						help: fortschritt
							? 'Je Zeile: Name; erreicht; Ziel. Ohne Ziel gilt der Wert als Prozent.'
							: 'Je Zeile: Name; Wert. Zellen aus Excel lassen sich direkt einfügen. Für mehrere Reihen weitere Werte anhängen und in die erste Zeile die Namen der Reihen schreiben, zum Beispiel: ;2025;2026' } ),
					feld( 'einheit', 'Einheit', 'Zum Beispiel € oder %' ),
					feld( 'quelle', 'Quelle oder Anmerkung' ) ) ),
				el( 'div', useBlockProps( { ref } ), el( wp.serverSideRender, { block: 'ekg/diagramm', attributes: a } ) )
			);
		},
		save: () => null
	} );
}( window.wp ) );
