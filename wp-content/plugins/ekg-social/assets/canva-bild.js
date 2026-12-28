/**
 * Canva für Beitragsbilder und Bilder im Text. Ohne Build-Schritt.
 * Der Editor bleibt offen, während in einem anderen Tab gestaltet wird. Die Rückkehr aus Canva meldet sich hier (BroadcastChannel).
 */
( function ( wp, cfg ) {
	'use strict';
	const el = wp.element.createElement;
	const { Fragment, useState, useEffect } = wp.element;
	const { select, dispatch } = wp.data;
	const { Button, Dropdown, SelectControl, ToolbarButton } = wp.components;
	const { BlockControls } = wp.blockEditor;

	/** Blöcke mit einem Bild: welche Angaben Nummer, Adresse und Alternativtext tragen. */
	const BLOECKE = {
		'core/image': { id: 'id', url: 'url', alt: 'alt' },
		'core/cover': { id: 'id', url: 'url', alt: 'alt', dazu: { backgroundType: 'image' } },
		'core/media-text': { id: 'mediaId', url: 'mediaUrl', alt: 'mediaAlt', dazu: { mediaType: 'image' } },
	};

	/* Gemeinsamer Stand für alle Knöpfe. „offen“: in diesem Tab geöffnete Designs => Block oder Beitragsbild. */
	const stand = { status: null, arbeit: '', offen: {} };
	const hoerer = new Set();
	const setze = ( neu ) => {
		Object.assign( stand, neu );
		hoerer.forEach( ( f ) => f( {} ) );
	};
	const useStand = () => {
		const [ , neu ] = useState( {} );
		useEffect( () => {
			hoerer.add( neu );
			return () => hoerer.delete( neu );
		}, [] );
		return stand;
	};

	const post = () => select( 'core/editor' ).getCurrentPostId();
	const pfad = ( ende ) => '/ekg-social/v1/canva-bild/' + post() + ( ende || '' );
	const laden = () => wp.apiFetch( { path: pfad() } ).then( ( status ) => setze( { status } ) ).catch( () => {} );
	const fehler = ( e ) => dispatch( 'core/notices' ).createErrorNotice( 'Canva: ' + ( ( e && e.message ) || 'Unbekannter Fehler.' ), { id: 'ekg-canva-bild' } );

	/** Alle Bild-Blöcke im Text, auch in Spalten und Gruppen. */
	const bildBloecke = ( liste ) => liste.flatMap( ( b ) => [ ...( BLOECKE[ b.name ] ? [ b ] : [] ), ...bildBloecke( b.innerBlocks ) ] );

	/** Setzt das Bild an seine Stelle. Ohne bekannten Block (Editor neu geladen) zählt das Bild, das vorher dort stand. */
	function einsetzen( bild, clientId ) {
		if ( 'beitragsbild' === bild.ziel ) {
			dispatch( 'core/editor' ).editPost( { featured_media: bild.bild_id } );
			return 'Beitragsbild aus Canva übernommen.';
		}
		const e = select( 'core/block-editor' ), aendern = dispatch( 'core/block-editor' );
		const alle = bildBloecke( e.getBlocks() );
		const block = clientId ? e.getBlock( clientId ) : alle.find( ( b ) => ( b.attributes[ BLOECKE[ b.name ].id ] || 0 ) === bild.vorher );
		if ( ! block && clientId ) {
			return 'Der Block ist nicht mehr da. Das Bild aus Canva steht jetzt in der Mediathek.';
		}
		if ( ! block ) {
			aendern.insertBlock( wp.blocks.createBlock( 'core/image', { id: bild.bild_id, url: bild.url_gross, alt: bild.alt, sizeSlug: 'large' } ), undefined, undefined, true );
			return 'Bild aus Canva übernommen. Es steht am Ende des Textes.';
		}
		const feld = BLOECKE[ block.name ], a = block.attributes;
		const voll = 'core/cover' === block.name || 'full' === a.sizeSlug;
		const neu = Object.assign( { [ feld.id ]: bild.bild_id, [ feld.url ]: voll ? bild.url : bild.url_gross, [ feld.alt ]: a[ feld.alt ] || bild.alt }, feld.dazu );
		if ( 'core/image' === block.name ) {
			neu.sizeSlug = voll ? 'full' : 'large';
			if ( 'media' === a.linkDestination ) {
				neu.href = bild.url;
			}
		}
		aendern.updateBlockAttributes( block.clientId, neu );
		return 'Bild aus Canva übernommen.';
	}

	function uebernehmen( schluessel, clientId ) {
		if ( stand.arbeit ) {
			return;
		}
		setze( { arbeit: schluessel } );
		dispatch( 'core/notices' ).createInfoNotice( 'Das Bild kommt gerade aus Canva. Das kann bis zu einer Minute dauern.', { id: 'ekg-canva-bild', isDismissible: false } );
		wp.apiFetch( { path: pfad( '/uebernehmen' ), method: 'POST', data: { schluessel } } ).then( ( bild ) => {
			const text = einsetzen( bild, clientId );
			dispatch( 'core/notices' ).createNotice(
				bild.copyright_fehlt ? 'warning' : 'success',
				text + ( bild.copyright_fehlt ? ' Beim Ausgangsbild fehlt das Copyright. Bitte in der Mediathek beim neuen Bild eintragen, sonst lässt es sich nicht veröffentlichen.' : '' ) +
					( bild.alt ? ' Bitte prüfen, ob der Alternativtext noch passt, und speichern.' : ( 'beitragsbild' === bild.ziel ? ' Bitte in der Mediathek einen Alternativtext ergänzen und den Inhalt speichern.' : ' Bitte einen Alternativtext ergänzen und speichern.' ) ),
				{ id: 'ekg-canva-bild' }
			);
			return laden();
		} ).catch( fehler ).finally( () => setze( { arbeit: '' } ) );
	}

	function gestalten( daten, clientId ) {
		// Fenster sofort öffnen, sonst blockiert der Browser es nach der Wartezeit.
		const fenster = window.open( '', '_blank' );
		if ( ! fenster ) {
			fehler( { message: 'Der Browser hat das neue Fenster blockiert. Bitte Pop-ups für diese Website erlauben.' } );
			return;
		}
		setze( { arbeit: 'gestalten' } );
		wp.apiFetch( { path: pfad( '/gestalten' ), method: 'POST', data: daten } ).then( ( r ) => {
			stand.offen[ r.schluessel ] = clientId || 'beitragsbild';
			fenster.location = r.edit_url;
			return laden();
		} ).catch( ( e ) => {
			fenster.close();
			fehler( e );
		} ).finally( () => setze( { arbeit: '' } ) );
	}

	if ( window.BroadcastChannel ) {
		const kanal = new window.BroadcastChannel( 'ekg-canva-bild' );
		kanal.onmessage = ( e ) => {
			const s = e.data && 'zurueck' === e.data.typ ? e.data.schluessel : '';
			if ( s && stand.offen[ s ] ) {
				kanal.postMessage( { typ: 'da', schluessel: s } );
				uebernehmen( s, 'beitragsbild' === stand.offen[ s ] ? '' : stand.offen[ s ] );
			}
		};
	}

	/** Das Design zu dieser Stelle: aus dem das Bild stammt, oder ein begonnenes, das noch nicht übernommen ist. */
	function designZu( ziel, clientId, bildId ) {
		const hierOffen = ( d ) => ! stand.offen[ d.schluessel ] || stand.offen[ d.schluessel ] === ( clientId || 'beitragsbild' );
		return stand.status.designs.find( ( d ) => d.hier && ! d.bild_id && d.ziel === ziel && d.vorher === bildId && hierOffen( d ) ) ||
			stand.status.designs.find( ( d ) => bildId && d.bild_id === bildId );
	}

	function Knoepfe( { ziel, clientId, bildId, fertig } ) {
		const { status, arbeit } = useStand();
		const [ format, setFormat ] = useState( 'quer' );
		if ( ! status ) {
			return null;
		}
		if ( ! status.verbunden ) {
			return el( 'div', { className: 'ekg-canva-bild' },
				el( Button, { variant: 'secondary', href: status.verbinden, __next40pxDefaultSize: true }, 'Canva verbinden' ),
				el( 'p', { className: 'ekg-social-hinweis' }, 'Einmalig, mit Ihrem eigenen Canva-Konto. Bitte vorher speichern, die Seite wird verlassen.' )
			);
		}
		const design = designZu( ziel, clientId, bildId );
		const los = ( mehr ) => gestalten( Object.assign( { ziel, bild_id: bildId, format }, mehr ), clientId );
		const knopf = ( text, variant, onClick ) => el( Button, { variant, onClick: () => { onClick(); if ( fertig ) { fertig(); } }, disabled: !! arbeit, __next40pxDefaultSize: 'link' !== variant }, text );
		return el( 'div', { className: 'ekg-canva-bild' },
			! bildId && ! design ? el( SelectControl, {
				__nextHasNoMarginBottom: true, __next40pxDefaultSize: true, label: 'Format für Canva', value: format, onChange: setFormat,
				options: Object.keys( cfg.formate ).map( ( value ) => ( { value, label: cfg.formate[ value ] } ) ),
			} ) : null,
			el( 'div', { className: 'ekg-social-aktionen' },
				design
					? el( Fragment, null,
						knopf( 'In Canva weiterbearbeiten', 'secondary', () => los( { schluessel: design.schluessel } ) ),
						design.hier ? knopf( 'Aus Canva übernehmen', 'secondary', () => uebernehmen( design.schluessel, clientId ) ) : null,
						knopf( 'Neues Canva-Design', 'link', () => los( { schluessel: design.schluessel, neu: true } ) )
					)
					: knopf( bildId ? 'In Canva bearbeiten' : 'In Canva gestalten', 'secondary', () => los() )
			)
		);
	}

	wp.hooks.addFilter( 'editor.PostFeaturedImage', 'ekg-social/canva', ( Original ) => ( props ) => el( Fragment, null,
		el( Original, props ),
		el( Knoepfe, { ziel: 'beitragsbild', bildId: props.featuredImageId || 0 } )
	) );

	/* Knopf in der Werkzeugleiste, neben „Bild hinzufügen“ und „Ersetzen“. */
	wp.hooks.addFilter( 'editor.BlockEdit', 'ekg-social/canva', wp.compose.createHigherOrderComponent( ( Original ) => ( props ) => {
		const feld = BLOECKE[ props.name ];
		if ( ! feld || ! props.isSelected ) {
			return el( Original, props );
		}
		return el( Fragment, null,
			el( Original, props ),
			el( BlockControls, { group: 'other' }, el( Dropdown, {
				popoverProps: { placement: 'bottom-start' },
				contentClassName: 'ekg-canva-bild-auswahl',
				renderToggle: ( { isOpen, onToggle } ) => el( ToolbarButton, { onClick: onToggle, 'aria-expanded': isOpen, 'aria-haspopup': 'true' }, 'Canva' ),
				renderContent: ( { onClose } ) => el( Knoepfe, { ziel: 'text', clientId: props.clientId, bildId: props.attributes[ feld.id ] || 0, fertig: onClose } ),
			} ) )
		);
	}, 'mitCanva' ) );

	wp.domReady( () => {
		// Der Editor kennt den Inhalt erst kurz nach dem Laden der Seite.
		const ende = wp.data.subscribe( () => {
			if ( ! post() || ! select( 'core/editor' ).__unstableIsEditorReady() ) {
				return;
			}
			ende();
			const url = new URL( window.location.href );
			const schluessel = url.searchParams.get( 'ekg_canva_bild' ), meldung = url.searchParams.get( 'ekg_canva_meldung' );
			laden();
			// Mit der Leiste „Auf Social Media teilen“ steht die Meldung schon dort.
			if ( meldung && ! window.ekgSocial ) {
				dispatch( 'core/notices' ).createErrorNotice( meldung, { id: 'ekg-canva-bild' } );
			}
			if ( schluessel ) {
				url.searchParams.delete( 'ekg_canva_bild' );
				window.history.replaceState( null, '', url );
				uebernehmen( schluessel, '' );
			}
		} );
	} );
}( window.wp, window.ekgCanvaBild ) );
