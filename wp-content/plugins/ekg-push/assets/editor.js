/** EKG Push – Kasten „Push-Nachricht“ in der Seitenleiste und vor dem Veröffentlichen. Ohne Build-Schritt. */
( function ( wp ) {
	'use strict';
	const el = wp.element.createElement;
	const { useState, useEffect, useCallback } = wp.element;
	const { useSelect, useDispatch } = wp.data;
	const { TextControl, TextareaControl, ToggleControl, Button, Notice, Spinner } = wp.components;
	const klein = { fontSize: 12, color: '#50575e', margin: '0 0 12px' };
	const TITEL = 80, TEXT = 200;

	const rein = ( html ) => ( new DOMParser().parseFromString( html.replace( /<!--[\s\S]*?-->/g, '' ).replace( /</g, ' <' ), 'text/html' ).body.textContent || '' ).replace( /\s+/g, ' ' ).trim();
	const kurz = ( text, n ) => [ ...text ].length <= n ? text : [ ...text ].slice( 0, n - 1 ).join( '' ).replace( /\s+\S*$/, '' ) + '…';

	/** Vorgabe wie auf dem Server, siehe ekg_push_nachricht(). */
	function vorgabe( e, meta ) {
		let text = rein( e.auszug || e.inhalt );
		const beginn = 'veranstaltung' === e.typ && meta.ekg_beginn || '';
		if ( beginn && beginn.slice( 0, 10 ) >= window.ekgPush.heute ) {
			const [ jahr, monat, tag ] = beginn.slice( 0, 10 ).split( '-' ).map( Number );
			text = new Date( jahr, monat - 1, tag ).toLocaleDateString( 'de-DE', { weekday: 'long', day: 'numeric', month: 'long' } )
				+ ( beginn.includes( 'T' ) ? ', ' + Number( beginn.slice( 11, 13 ) ) + '.' + beginn.slice( 14, 16 ) + ' Uhr' : '' ) + '. ' + text;
		}
		return { titel: kurz( ( meta.ekg_abgesagt ? 'Abgesagt: ' : '' ) + e.titel.trim(), TITEL ), text: kurz( text.trim(), TEXT ) };
	}

	function Vorschau( { titel, text, bild } ) {
		return el( 'div', { className: 'ekg-push-vorschau', style: { border: '1px solid #c3c4c7', borderRadius: 10, padding: 12, marginBottom: 12, background: '#fff', overflowWrap: 'anywhere' } },
			el( 'div', { style: { fontSize: 11, color: '#50575e' } }, window.location.hostname ),
			el( 'strong', { style: { display: 'block' } }, titel || 'Ohne Titel' ),
			el( 'div', {}, text ),
			bild && el( 'img', { src: bild, alt: '', style: { width: '100%', height: 120, objectFit: 'cover', borderRadius: 6, marginTop: 8, display: 'block' } } )
		);
	}

	function Inhalt() {
		const e = useSelect( ( s ) => {
			const ed = s( 'core/editor' ), a = ( f ) => ed.getEditedPostAttribute( f );
			return {
				id: ed.getCurrentPostId(), typ: ed.getCurrentPostType(), status: ed.getCurrentPost().status, speichert: ed.isSavingPost(), geaendert: ed.isEditedPostDirty(),
				darf: !! ed.getCurrentPost()._links?.[ 'wp:action-publish' ],
				meta: a( 'meta' ), titel: a( 'title' ) || '', auszug: a( 'excerpt' ) || '', inhalt: ed.getEditedPostContent() || '', beitragsbild: a( 'featured_media' ) || 0, bereich: a( 'bereich' ),
			};
		} );
		const meta = e.meta || {};
		const p = Object.assign( { an: false, titel: '', text: '', bild: 0 }, meta.ekg_push );
		const { editPost } = useDispatch( 'core/editor' );
		const setzen = ( neu ) => editPost( { meta: { ekg_push: Object.assign( {}, p, neu ) } } );
		const bildId = p.bild > 0 ? p.bild : ( p.bild < 0 ? 0 : e.beitragsbild );
		const bild = useSelect( ( s ) => bildId ? s( 'core' ).getEntityRecord( 'postType', 'attachment', bildId ) : null, [ bildId ] );
		const [ stand, setStand ] = useState( null );
		const [ fehler, setFehler ] = useState( '' );
		const [ sendet, setSendet ] = useState( false );
		const [ nochmal, setNochmal ] = useState( false );

		const slugs = ( window.ekgKern?.bereiche || [] ).filter( ( b ) => ( e.bereich || [] ).includes( b.id ) ).map( ( b ) => b.slug ).concat( meta.ekg_auch_in || [] );
		const frage = slugs.map( ( s ) => 'bereiche[]=' + encodeURIComponent( s ) ).join( '&' );
		const laden = useCallback( () => wp.apiFetch( { path: '/ekg-push/v1/inhalt/' + e.id + '?' + frage } ).then( setStand, ( f ) => setFehler( f.message ) ), [ e.id, frage ] );
		useEffect( () => { if ( ! e.speichert && e.id ) { laden(); } }, [ e.status, e.speichert, laden ] );
		const laeuft = !! stand?.nachrichten.some( ( n ) => ! n.fertig );
		useEffect( () => {
			if ( ! laeuft ) { return; }
			const uhr = setTimeout( laden, 2000 );
			return () => clearTimeout( uhr );
		}, [ stand, laeuft, laden ] );

		if ( ! stand ) {
			return fehler ? el( Notice, { status: 'error', isDismissible: false }, fehler ) : el( Spinner );
		}
		if ( ! stand.bereit ) {
			return el( 'p', {}, 'Zurzeit nicht möglich. Die Administration findet den Grund unter Gemeinde > Push-Nachrichten.' );
		}

		const da = 'publish' === e.status;
		const schon = stand.nachrichten.length > 0;
		const offen = da ? ( ! schon || nochmal ) : p.an && ! schon;
		const v = vorgabe( e, meta );
		const ohneCopyright = bild && bild.meta && ! String( bild.meta.ekg_copyright || '' ).trim();
		const bildUrl = bild && ! ohneCopyright ? bild.media_details?.sizes?.medium?.source_url || bild.source_url : '';
		const geraete = 1 === stand.geraete ? '1 Gerät' : stand.geraete + ' Geräte';

		const waehlen = () => {
			const wahl = wp.media( { title: 'Bild für die Push-Nachricht', library: { type: 'image' }, multiple: false } );
			wahl.on( 'select', () => setzen( { bild: wahl.state().get( 'selection' ).first().id } ) );
			wahl.open();
		};
		const senden = async () => {
			setSendet( true );
			setFehler( '' );
			try {
				await wp.data.dispatch( 'core/editor' ).savePost();
				if ( wp.data.select( 'core/editor' ).didPostSaveRequestFail() ) { throw new Error( 'Der Inhalt ließ sich nicht speichern.' ); }
				setStand( await wp.apiFetch( { path: '/ekg-push/v1/inhalt/' + e.id, method: 'POST', data: { bereiche: slugs } } ) );
				setNochmal( false );
			} catch ( f ) {
				setFehler( f.message );
			}
			setSendet( false );
		};

		return el( 'div', { className: 'ekg-push-kasten' },
			schon && el( 'div', { style: { marginBottom: 12 } }, stand.nachrichten.map( ( n ) => el( 'p', { key: n.id, style: { margin: '0 0 6px' } }, el( 'strong', {}, n.zeit ), el( 'br' ), n.stand, ! n.fertig && el( Spinner ) ) ) ),
			! da && ! schon && el( ToggleControl, {
				__nextHasNoMarginBottom: true, label: 'Beim Veröffentlichen eine Push-Nachricht senden', checked: p.an, onChange: ( an ) => setzen( { an } ),
				help: ( stand.geraete ? 'Sie geht an ' + geraete + '.' : 'Bisher hat noch niemand Push-Nachrichten eingeschaltet.' ) + ( p.an ? '' : ' Voreingestellt ist aus.' )
			} ),
			! da && schon && el( 'p', { style: klein }, 'Zu diesem Inhalt ging schon eine Nachricht hinaus. Nach dem Veröffentlichen können Sie hier eine weitere senden.' ),
			offen && el( 'div', { style: { marginTop: 12 } },
				el( Vorschau, { titel: p.titel || v.titel, text: p.text || v.text, bild: bildUrl } ),
				el( TextControl, { __nextHasNoMarginBottom: true, __next40pxDefaultSize: true, label: 'Überschrift', value: p.titel, placeholder: v.titel, maxLength: TITEL, onChange: ( titel ) => setzen( { titel } ) } ),
				el( 'div', { style: { height: 12 } } ),
				el( TextareaControl, { __nextHasNoMarginBottom: true, label: 'Text', rows: 4, value: p.text, placeholder: v.text, maxLength: TEXT, onChange: ( text ) => setzen( { text } ), help: 'Leer lassen für den Anfang des Inhalts. Kurz ist besser: Handys zeigen oft nur zwei Zeilen.' } ),
				el( 'div', { style: { display: 'flex', flexWrap: 'wrap', gap: 6, margin: '12px 0 6px' } },
					el( Button, { variant: 'secondary', size: 'compact', onClick: waehlen }, bildId ? 'Anderes Bild' : 'Bild wählen' ),
					bildId > 0 && el( Button, { variant: 'tertiary', size: 'compact', onClick: () => setzen( { bild: -1 } ) }, 'Ohne Bild' ),
					0 !== p.bild && e.beitragsbild > 0 && el( Button, { variant: 'tertiary', size: 'compact', onClick: () => setzen( { bild: 0 } ) }, 'Beitragsbild' )
				),
				ohneCopyright && el( Notice, { status: 'warning', isDismissible: false }, 'Beim Bild fehlt das Copyright. Es wird nicht mitgeschickt.' ),
				el( 'p', { style: klein }, 'Das Bild zeigen Android und Windows. Auf iPhones erscheint nur der Text.' )
			),
			fehler && el( Notice, { status: 'error', isDismissible: false }, fehler ),
			da && offen && e.darf && el( Button, { variant: 'primary', __next40pxDefaultSize: true, isBusy: sendet, disabled: sendet || laeuft || ! stand.geraete, onClick: senden }, stand.geraete ? 'Jetzt an ' + geraete + ' senden' : 'Noch keine Geräte angemeldet' ),
			da && offen && e.darf && e.geaendert && stand.geraete > 0 && el( 'p', { style: Object.assign( {}, klein, { marginTop: 8 } ) }, 'Dabei werden auch Ihre Änderungen am Inhalt gespeichert.' ),
			da && schon && ! nochmal && ! laeuft && e.darf && el( Button, { variant: 'secondary', onClick: () => setNochmal( true ) }, 'Weitere Nachricht senden' )
		);
	}

	/** Treibt den Versand nach dem Veröffentlichen an, auch wenn der Kasten zugeklappt ist. */
	function Antrieb() {
		const { id, los } = useSelect( ( s ) => {
			const ed = s( 'core/editor' );
			return { id: ed.getCurrentPostId(), los: ! ed.isSavingPost() && 'publish' === ed.getCurrentPost().status && !! ed.getCurrentPost().meta?.ekg_push?.an };
		} );
		useEffect( () => {
			if ( ! los ) { return; }
			let uhr, versuche = 0;
			const weiter = () => wp.apiFetch( { path: '/ekg-push/v1/inhalt/' + id } ).then( ( s ) => s.nachrichten.some( ( n ) => ! n.fertig ), () => true ).then( ( offen ) => {
				if ( offen && ++versuche < 100 && null !== uhr ) { uhr = setTimeout( weiter, 2000 ); }
			} );
			weiter();
			return () => { clearTimeout( uhr ); uhr = null; };
		}, [ id, los ] );
		return null;
	}

	wp.plugins.registerPlugin( 'ekg-push', { icon: null, render: () => el( wp.element.Fragment, {}, el( Antrieb ),
		el( wp.editor.PluginDocumentSettingPanel, { name: 'ekg-push', title: 'Push-Nachricht' }, el( Inhalt ) ),
		el( wp.editor.PluginPrePublishPanel, { title: 'Push-Nachricht', initialOpen: true }, el( Inhalt ) )
	) } );
}( window.wp ) );
