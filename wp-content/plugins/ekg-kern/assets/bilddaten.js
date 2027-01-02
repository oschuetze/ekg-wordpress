/**
 * EKG Kern – Copyright und Alternativtext eines Bildes direkt im Editor bearbeiten. Ohne Build-Schritt.
 * Knopf „Bilddaten bearbeiten“ unter dem Beitragsbild. Wer ein Bild ohne Copyright auswählt, bekommt dasselbe Fenster.
 * Am Handy ist das der einzige Weg: WordPress blendet die Felder im Auswahlfenster für Beitragsbilder dort aus.
 */
( function ( wp, cfg ) {
	'use strict';
	const el = wp.element.createElement;
	const { Fragment, useState, useEffect } = wp.element;
	const { useSelect, resolveSelect, dispatch } = wp.data;
	const { Modal, TextControl, TextareaControl, Button, Notice, Spinner } = wp.components;
	const BILD = [ 'postType', 'attachment' ];
	const darf = ( s, id ) => s( 'core' ).canUser( 'update', { kind: BILD[ 0 ], name: BILD[ 1 ], id } );

	/* Das Fenster hängt am Editor und nicht am Knopf. So bleibt es offen, auch wenn sich darunter etwas ändert. */
	let zeige = () => {};
	/** „dann“ läuft nach dem Speichern, zum Beispiel um das gewählte Bild einzusetzen. */
	const oeffnen = ( id, dann ) => zeige( { id, dann } );

	function Formular( { id, dann, zu } ) {
		const bild = useSelect( ( s ) => s( 'core' ).getEntityRecord( ...BILD, id ), [ id ] );
		const [ neu, setNeu ] = useState( {} );
		const [ laeuft, setLaeuft ] = useState( false );
		const [ fehler, setFehler ] = useState( '' );
		if ( ! bild ) {
			return el( Spinner );
		}
		const wert = Object.assign( { copyright: bild.meta.ekg_copyright || '', link: bild.meta.ekg_copyright_url || '', alt: bild.alt_text || '' }, neu );
		const feld = ( name ) => ( { __nextHasNoMarginBottom: true, value: wert[ name ], onChange: ( v ) => setNeu( Object.assign( {}, neu, { [ name ]: v } ) ) } );
		const fehlt = ! wert.copyright.trim();
		const speichern = ( e ) => {
			e.preventDefault();
			if ( laeuft || ( dann && fehlt ) ) {
				return;
			}
			setLaeuft( true );
			setFehler( '' );
			// Nur Geändertes schicken, damit nichts überschrieben wird, was inzwischen jemand anders eingetragen hat.
			const meta = {};
			if ( 'copyright' in neu ) { meta.ekg_copyright = neu.copyright.trim(); }
			if ( 'link' in neu ) { meta.ekg_copyright_url = neu.link.trim(); }
			const daten = Object.assign( { id }, Object.keys( meta ).length ? { meta } : {}, 'alt' in neu ? { alt_text: neu.alt.trim() } : {} );
			dispatch( 'core' ).saveEntityRecord( ...BILD, daten, { throwOnError: true } ).then( () => {
				if ( wp.media && wp.media.attachment ) {
					wp.media.attachment( id ).fetch();   // das Auswahlfenster merkt sich sonst den alten Stand
				}
				dispatch( 'core/notices' ).removeNotice( 'ekg-copyright' );
				dispatch( 'core/notices' ).createSuccessNotice( 'Die Bilddaten sind gespeichert.', { type: 'snackbar' } );
				zu();
				if ( dann ) {
					dann( wert );
				}
			}, ( f ) => {
				setFehler( ( f && f.message ) || 'Speichern hat nicht geklappt. Bitte noch einmal versuchen.' );
				setLaeuft( false );
			} );
		};
		const groessen = ( bild.media_details && bild.media_details.sizes ) || {};
		return el( 'form', { onSubmit: speichern, className: 'ekg-bilddaten' },
			el( 'img', { src: ( groessen.medium || {} ).source_url || bild.source_url, alt: '', style: { display: 'block', maxWidth: '100%', maxHeight: 160, marginBottom: 16 } } ),
			dann && el( 'p', {}, el( 'strong', {}, 'Bei diesem Bild fehlt noch das Copyright. Nach dem Speichern wird es eingesetzt.' ) ),
			fehler && el( Notice, { status: 'error', isDismissible: false }, fehler ),
			el( 'div', { style: { display: 'grid', gap: 16, margin: '0 0 16px' } },
				el( TextControl, Object.assign( feld( 'copyright' ), { __next40pxDefaultSize: true, label: 'Copyright (Pflicht)', help: 'Wer hat das Bild gemacht? Zum Beispiel „Kirchengemeinde“. Das Zeichen © ergänzt die Website.' } ) ),
				el( TextControl, Object.assign( feld( 'link' ), { __next40pxDefaultSize: true, type: 'url', label: 'Copyright-Link', help: 'Nur wenn die Lizenz einen Link verlangt.' } ) ),
				el( TextareaControl, Object.assign( feld( 'alt' ), { rows: 2, label: 'Alternativtext', help: 'Was ist auf dem Bild zu sehen? Für Menschen, die es nicht sehen können.' } ) )
			),
			el( 'p', { style: { color: '#50575e' } }, 'Die Angaben gehören zum Bild. Sie gelten sofort und überall, wo es auf der Website steht.' ),
			el( 'p', {}, el( 'a', { href: cfg.mediathek + id, target: '_blank', rel: 'noopener' }, 'Alle Angaben in der Mediathek öffnen (neuer Tab)' ) ),
			el( 'div', { style: { display: 'flex', gap: 8, flexWrap: 'wrap' } },
				el( Button, { variant: 'primary', type: 'submit', isBusy: laeuft, disabled: laeuft || ( !! dann && fehlt ), __next40pxDefaultSize: true }, dann ? 'Speichern und einsetzen' : 'Speichern' ),
				el( Button, { variant: 'tertiary', onClick: zu, disabled: laeuft, __next40pxDefaultSize: true }, 'Abbrechen' )
			)
		);
	}

	function Fenster() {
		const [ offen, setOffen ] = useState( null );
		useEffect( () => {
			zeige = setOffen;
			return () => { zeige = () => {}; };
		}, [] );
		const zu = () => setOffen( null );
		return offen && el( Modal, { title: 'Bilddaten bearbeiten', onRequestClose: zu, size: 'medium' }, el( Formular, { key: offen.id, id: offen.id, dann: offen.dann, zu } ) );
	}
	wp.plugins.registerPlugin( 'ekg-bilddaten', { render: Fenster } );

	function Knopf( { id } ) {
		const { erlaubt, fehlt } = useSelect( ( s ) => {
			const bild = s( 'core' ).getEntityRecord( ...BILD, id );
			return { erlaubt: darf( s, id ), fehlt: !! bild && !! bild.meta && ! bild.meta.ekg_copyright };
		}, [ id ] );
		return erlaubt ? el( 'div', { style: { margin: '8px 0' } },
			fehlt && el( 'p', { style: { color: '#b32d2e', fontWeight: 600, margin: '0 0 8px' } }, 'Das Copyright fehlt noch.' ),
			el( Button, { variant: 'secondary', onClick: () => oeffnen( id ), __next40pxDefaultSize: true }, 'Bilddaten bearbeiten' )
		) : null;
	}
	wp.hooks.addFilter( 'editor.PostFeaturedImage', 'ekg/bilddaten', ( Original ) => ( props ) => el( Fragment, null,
		el( Original, props ),
		props.featuredImageId ? el( Knopf, { id: props.featuredImageId } ) : null
	) );

	/* Bilder ohne Copyright gar nicht erst einfügen. Der Server prüft beim Veröffentlichen noch einmal. */
	wp.hooks.addFilter( 'editor.MediaUpload', 'ekg/copyright', ( Original ) => function ( props ) {
		const onSelect = ( auswahl ) => {
			const liste = Array.isArray( auswahl ) ? auswahl : [ auswahl ];
			// Fehlt die Angabe im Objekt, entscheidet der Server beim Veröffentlichen.
			const ohne = liste.filter( ( b ) => b && 'image' === b.type && '' === b.ekgCopyright );
			if ( ! ohne.length ) {
				dispatch( 'core/notices' ).removeNotice( 'ekg-copyright' );
				props.onSelect( auswahl );
				return;
			}
			const meldung = () => dispatch( 'core/notices' ).createErrorNotice(
				'Bild nicht eingefügt: Bei ' + ohne.map( ( b ) => '„' + ( b.title || b.filename ) + '“' ).join( ', ' ) + ' fehlt das Copyright. Bitte in der Mediathek beim Bild eintragen und das Bild noch einmal wählen.',
				{ id: 'ekg-copyright' }
			);
			if ( Array.isArray( auswahl ) ) {
				meldung();
				return;
			}
			resolveSelect( 'core' ).canUser( 'update', { kind: BILD[ 0 ], name: BILD[ 1 ], id: auswahl.id } ).then( ( ja ) => {
				if ( ! ja ) {
					meldung();
					return;
				}
				oeffnen( auswahl.id, ( wert ) => props.onSelect( Object.assign( {}, auswahl, { ekgCopyright: wert.copyright, alt: wert.alt } ) ) );
			}, meldung );
		};
		return el( Original, Object.assign( {}, props, { onSelect } ) );
	}, 20 );
}( window.wp, window.ekgBilddaten ) );
