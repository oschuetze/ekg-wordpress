/**
 * EKG Kern – alle Angaben eines Bildes (Copyright, Ausschnitt, Bildbereich, Texte) direkt im Editor bearbeiten. Ohne Build-Schritt.
 * Knopf „Bilddaten bearbeiten“ unter dem Beitragsbild. Wer ein Bild ohne Copyright auswählt, bekommt dasselbe Fenster.
 * Am Handy ist das der einzige Weg: WordPress blendet die Felder im Auswahlfenster für Beitragsbilder dort aus.
 */
( function ( wp, cfg ) {
	'use strict';
	const el = wp.element.createElement;
	const { Fragment, useState, useEffect, useRef } = wp.element;
	const { useSelect, resolveSelect, dispatch } = wp.data;
	const { Modal, TextControl, TextareaControl, Button, Spinner } = wp.components;
	const BILD = [ 'postType', 'attachment' ];
	const darf = ( s, id ) => s( 'core' ).canUser( 'update', { kind: BILD[ 0 ], name: BILD[ 1 ], id } );

	/* Das Fenster hängt am Editor und nicht am Knopf. So bleibt es offen, auch wenn sich darunter etwas ändert. */
	let zeige = () => {};
	/** „dann“ läuft nach dem Speichern, zum Beispiel um das gewählte Bild einzusetzen. */
	const oeffnen = ( id, dann ) => zeige( { id, dann } );

	/** Die Felder aus der Mediathek (Copyright, „Nicht beschneiden“, Ausschnitt, Bildbereich und was Plugins ergänzen). Sie speichern wie dort bei jeder Änderung. */
	function mediathekFelder( bild, merken ) {
		const ansicht = new ( wp.media.view.AttachmentCompat.extend( {
			save( e ) {
				if ( e ) {
					e.preventDefault();
				}
				const daten = {};
				this.$el.serializeArray().forEach( ( f ) => { daten[ f.name ] = f.value; } );
				merken( this.model.saveCompat( daten ) );
			}
		} ) )( { model: bild } );
		ansicht.render();
		// Das geschlossene Auswahlfenster bleibt in der Seite und kann dieselben Felder enthalten. Beschriftungen brauchen eindeutige Ziele.
		[ 'id', 'for', 'aria-labelledby', 'aria-describedby' ].forEach( ( a ) => ansicht.el.querySelectorAll( '[' + a + ']' ).forEach( ( e ) => e.setAttribute( a, e.getAttribute( a ).split( /\s+/ ).map( ( t ) => 'ekg-bilddaten-' + t ).join( ' ' ) ) ) );
		return ansicht;
	}

	const TEXTE = [
		[ 'alt', 'Alternativtext', 'Was ist auf dem Bild zu sehen? Für Menschen, die es nicht sehen können.' ],
		[ 'title', 'Titel', 'Nur für die Suche in der Mediathek.' ],
		[ 'caption', 'Bildbeschriftung' ],
		[ 'description', 'Beschreibung' ]
	];

	function Formular( { id, dann, zu, schliesser } ) {
		const bild = wp.media.attachment( id );
		const [ da, setDa ] = useState( false );
		const [ texte, setTexte ] = useState( {} );
		const [ stand, setStand ] = useState( '' );
		const [ fehler, setFehler ] = useState( '' );
		const platz = useRef( null ), offen = useRef( new Set() ), misslungen = useRef( false );
		const merken = ( anfrage ) => {
			offen.current.add( anfrage );
			misslungen.current = false;
			setFehler( '' );
			setStand( 'Wird gespeichert …' );
			anfrage.done( () => setStand( 'Gespeichert.' ) ).fail( () => {
				misslungen.current = true;
				setStand( '' );
				setFehler( 'Nicht gespeichert. Bitte noch einmal ändern.' );
			} ).always( () => offen.current.delete( anfrage ) );
		};
		useEffect( () => {
			let ansicht = null, weg = false;
			bild.fetch().done( () => {
				if ( weg ) {
					return;
				}
				setTexte( Object.fromEntries( TEXTE.map( ( [ n ] ) => [ n, bild.get( n ) || '' ] ) ) );
				setDa( true );
				ansicht = mediathekFelder( bild, merken );
				platz.current.append( ansicht.el );
			} ).fail( () => ! weg && setFehler( 'Die Bilddaten lassen sich gerade nicht laden.' ) );
			return () => {
				weg = true;
				if ( ansicht ) {
					ansicht.remove();
				}
				// Der Hinweis „Copyright fehlt“ beim Beitragsbild soll den neuen Stand zeigen.
				dispatch( 'core' ).invalidateResolution( 'getEntityRecord', [ ...BILD, id ] );
			};
		}, [] );
		/** Erst verlassene Felder speichern lassen, dann weiter. Nach einem Fehler bleibt das Fenster offen. */
		const fertig = ( weiter ) => {
			if ( document.activeElement ) {
				document.activeElement.blur();
			}
			Promise.allSettled( [ ...offen.current ] ).then( () => ! misslungen.current && weiter() );
		};
		const schliessen = () => fertig( zu );
		schliesser.current = () => ( misslungen.current ? zu() : schliessen() );
		const einsetzen = () => fertig( () => {
			if ( ! ( bild.get( 'ekgCopyright' ) || '' ).trim() ) {
				setFehler( 'Bitte zuerst das Copyright eintragen.' );
				const feld = platz.current.querySelector( '[id$="-ekg_copyright"]' );
				if ( feld ) {
					feld.focus();
				}
				return;
			}
			dispatch( 'core/notices' ).removeNotice( 'ekg-copyright' );
			zu();
			dann( { ekgCopyright: bild.get( 'ekgCopyright' ), alt: bild.get( 'alt' ), title: bild.get( 'title' ), caption: bild.get( 'caption' ) } );
		} );
		const groessen = bild.get( 'sizes' ) || {};
		return el( 'div', { className: 'ekg-bilddaten' },
			! da && ! fehler && el( Spinner ),
			da && el( 'img', { src: ( groessen.medium || {} ).url || bild.get( 'url' ), alt: '', className: 'ekg-bilddaten-bild' } ),
			dann && el( 'p', {}, el( 'strong', {}, 'Bei diesem Bild fehlt noch das Copyright. Danach können Sie es einsetzen.' ) ),
			da && el( 'p', { className: 'ekg-bilddaten-hinweis' }, 'Änderungen werden sofort gespeichert und gelten überall, wo das Bild auf der Website steht.' ),
			el( 'div', { ref: platz } ),
			da && TEXTE.map( ( [ name, label, help ] ) => el( 'div', { key: name, className: 'ekg-bilddaten-text' }, el( 'title' === name ? TextControl : TextareaControl, {
				__nextHasNoMarginBottom: true, label, help, value: texte[ name ], ...( 'title' === name ? { __next40pxDefaultSize: true } : { rows: 2 } ),
				onChange: ( v ) => setTexte( ( t ) => Object.assign( {}, t, { [ name ]: v } ) ),
				onBlur: () => texte[ name ] !== ( bild.get( name ) || '' ) && merken( bild.save( name, texte[ name ] ) )
			} ) ) ),
			da && el( 'p', {}, el( 'a', { href: cfg.mediathek + id, target: '_blank', rel: 'noopener' }, 'In der Mediathek öffnen, zum Beispiel zum Drehen (neuer Tab)' ) ),
			el( 'div', { className: 'ekg-bilddaten-fuss' },
				// Feste Zeile über den Knöpfen: Sonst springen sie beim Speichern unter dem Finger weg.
				el( 'p', { role: 'status', className: fehler ? 'ist-fehler' : '' }, fehler || stand ),
				el( 'div', {},
					el( Button, { variant: 'primary', onClick: dann ? einsetzen : schliessen, disabled: ! da, __next40pxDefaultSize: true }, dann ? 'Bild einsetzen' : 'Fertig' ),
					dann && el( Button, { variant: 'tertiary', onClick: zu, __next40pxDefaultSize: true }, 'Nicht einsetzen' )
				)
			)
		);
	}

	function Fenster() {
		const [ offen, setOffen ] = useState( null );
		useEffect( () => {
			zeige = setOffen;
			return () => { zeige = () => {}; };
		}, [] );
		const schliesser = useRef( null );   // Kreuz und Escape speichern das gerade bearbeitete Feld noch
		const zu = () => setOffen( null );
		return offen && el( Modal, { title: 'Bilddaten bearbeiten', onRequestClose: () => schliesser.current(), size: 'medium' }, el( Formular, { key: offen.id, id: offen.id, dann: offen.dann, zu, schliesser } ) );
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
				oeffnen( auswahl.id, ( neu ) => props.onSelect( Object.assign( {}, auswahl, neu ) ) );
			}, meldung );
		};
		return el( Original, Object.assign( {}, props, { onSelect } ) );
	}, 20 );
}( window.wp, window.ekgBilddaten ) );
