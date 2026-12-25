/**
 * EKG Social Media teilen – Seitenleiste im Block-Editor.
 * Ohne Build-Schritt geschrieben (kein JSX), damit sie ohne Node im Theme-Ordner läuft.
 */
( function ( wp, cfg ) {
	'use strict';

	const el = wp.element.createElement;
	const { Fragment, useState, useEffect, useRef } = wp.element;
	const { useSelect, useDispatch } = wp.data;
	const {
		PanelBody, ToggleControl, TextareaControl, TextControl, SelectControl,
		Button, Notice, FocalPointPicker, Spinner, ExternalLink,
	} = wp.components;
	const { MediaUpload, MediaUploadCheck } = wp.blockEditor;
	const apiFetch = wp.apiFetch;
	const PluginSidebar = ( wp.editor && wp.editor.PluginSidebar ) || wp.editPost.PluginSidebar;
	const PluginSidebarMoreMenuItem = ( wp.editor && wp.editor.PluginSidebarMoreMenuItem ) || wp.editPost.PluginSidebarMoreMenuItem;

	const KANAELE = {
		facebook: { name: 'Facebook', max: 5000 },
		instagram: { name: 'Instagram', max: 2200 },
		google: { name: 'Google-Profil', max: 1500 },
	};

	const LEER = {
		bild_id: 0,
		bilder: { facebook: 0, instagram: 0, google: 0 },
		facebook: { aktiv: true, text: '' },
		instagram: { aktiv: true, text: '', format: 'ig_hoch', overlay: true, bild_titel: '', bild_zeile: '', bild_ort: '', stil: 'aubergine' },
		google: { aktiv: true, text: '', typ: '', event_titel: '', beginn: '', ende: '', button: 'LEARN_MORE' },
	};

	function parse( json ) {
		let d = {};
		try { d = JSON.parse( json || '{}' ) || {}; } catch ( e ) { d = {}; }
		return {
			bild_id: d.bild_id || 0,
			bilder: Object.assign( {}, LEER.bilder, d.bilder ),
			facebook: Object.assign( {}, LEER.facebook, d.facebook ),
			instagram: Object.assign( {}, LEER.instagram, d.instagram ),
			google: Object.assign( {}, LEER.google, d.google ),
		};
	}

	/** HTML in Klartext, gekürzt am Wortende. */
	function klartext( html, max ) {
		const div = document.createElement( 'div' );
		div.innerHTML = html || '';
		let t = ( div.textContent || '' ).replace( /\s+/g, ' ' ).trim();
		if ( max && t.length > max ) {
			t = t.slice( 0, max ).replace( /\s+\S*$/, '' ) + ' …';
		}
		return t;
	}

	/** „Donnerstag, 24. Dezember · 16:00 Uhr“ für die Zeile im Instagram-Bild. */
	function terminZeile( beginn ) {
		const d = beginn ? new Date( beginn ) : null;
		if ( ! d || isNaN( d ) ) {
			return '';
		}
		return d.toLocaleDateString( 'de-DE', { weekday: 'long', day: 'numeric', month: 'long' } ) + ' · ' +
			d.toLocaleTimeString( 'de-DE', { hour: '2-digit', minute: '2-digit' } ) + ' Uhr';
	}

	function terminText( beginn, ort ) {
		if ( ! beginn ) {
			return '';
		}
		const d = new Date( beginn );
		if ( isNaN( d ) ) {
			return '';
		}
		const datum = d.toLocaleDateString( 'de-DE', { weekday: 'long', day: 'numeric', month: 'long' } );
		const zeit = d.toLocaleTimeString( 'de-DE', { hour: '2-digit', minute: '2-digit' } );
		return datum + ', ' + zeit + ' Uhr' + ( ort ? ' · ' + ort : '' );
	}

	/** Vorschlagstexte aus Titel, Auszug, Link und ggf. Termin. */
	function vorlagen( p ) {
		const kopf = p.titel + '\n\n' + ( p.termin ? p.termin + '\n\n' : '' );
		const auszug = p.auszug ? p.auszug + '\n\n' : '';
		return {
			facebook: ( kopf + auszug + 'Mehr dazu: ' + p.link ).trim(),
			instagram: ( kopf + auszug + ( cfg.linkhinweis || '' ) + ( cfg.hashtags ? '\n\n' + cfg.hashtags : '' ) ).trim(),
			google: ( p.titel + '\n\n' + ( p.hatTermin ? '' : ( p.termin ? p.termin + '\n\n' : '' ) ) + ( p.auszug || '' ) ).trim(),
		};
	}

	/** Gleiche Rechnung wie EKG_Social_Images::crop_rect() in PHP. */
	function ausschnitt( w, h, ratio, fx, fy ) {
		let cw, ch;
		if ( w / h > ratio ) { cw = h * ratio; ch = h; } else { cw = w; ch = w / ratio; }
		const x = Math.max( 0, Math.min( w - cw, fx * w - cw / 2 ) );
		const y = Math.max( 0, Math.min( h - ch, fy * h - ch / 2 ) );
		return { x, y, cw, ch };
	}

	function Vorschau( { bild, fokus, format } ) {
		const f = cfg.formate[ format ];
		const w = bild.media_details && bild.media_details.width;
		const h = bild.media_details && bild.media_details.height;
		if ( ! f || ! w || ! h ) {
			return null;
		}
		const a = ausschnitt( w, h, f.breite / f.hoehe, fokus.x, fokus.y );
		const posX = w > a.cw ? ( a.x / ( w - a.cw ) ) * 100 : 0;
		const posY = h > a.ch ? ( a.y / ( h - a.ch ) ) * 100 : 0;
		const src = ( bild.media_details.sizes && bild.media_details.sizes.large && bild.media_details.sizes.large.source_url ) || bild.source_url;
		return el( 'figure', null,
			el( 'div', {
				className: 'ekg-social-ausschnitt',
				role: 'img',
				'aria-label': 'Vorschau ' + f.label,
				style: {
					aspectRatio: f.breite + ' / ' + f.hoehe,
					backgroundImage: 'url("' + src + '")',
					backgroundSize: ( w / a.cw ) * 100 + '% auto',
					backgroundPosition: posX + '% ' + posY + '%',
				},
			} ),
			el( 'figcaption', null, f.label )
		);
	}

	function Zaehler( { text, max } ) {
		const n = text.length;
		return el( 'p', { className: 'ekg-social-zaehler' + ( n > max ? ' is-zu-lang' : '' ) }, n + ' / ' + max + ' Zeichen' );
	}

	function datumDe( iso ) {
		const d = new Date( iso );
		return isNaN( d ) ? iso : d.toLocaleString( 'de-DE', { dateStyle: 'medium', timeStyle: 'short' } );
	}

	function Zuletzt( { protokoll, kanal } ) {
		const eintraege = protokoll.filter( ( e ) => e.kanal === kanal && e.ok && ! e.test );
		const letzter = eintraege[ eintraege.length - 1 ];
		if ( ! letzter ) {
			return null;
		}
		return el( 'p', { className: 'ekg-social-zuletzt' },
			'Zuletzt geteilt am ' + datumDe( letzter.zeit ) + ( letzter.nutzer ? ' von ' + letzter.nutzer : '' ) + '. ',
			letzter.url ? el( ExternalLink, { href: letzter.url }, 'Ansehen' ) : null
		);
	}

	function Ergebnis( { kanal, e } ) {
		const name = KANAELE[ kanal ].name;
		if ( ! e.ok ) {
			return el( Notice, { status: 'error', isDismissible: false, className: 'ekg-social-ergebnis' }, name + ': ' + e.fehler );
		}
		if ( e.test ) {
			return el( Notice, { status: 'info', isDismissible: false, className: 'ekg-social-ergebnis' },
				el( 'strong', null, name + ' (Testmodus, nicht gesendet)' ),
				e.bild ? el( 'img', { src: e.bild.url, alt: 'Zuschnitt ' + e.bild.breite + ' × ' + e.bild.hoehe } ) : null,
				e.bild ? el( 'div', null, e.bild.breite + ' × ' + e.bild.hoehe + ' px' ) : null,
				el( 'details', null, el( 'summary', null, 'Gesendete Daten' ), el( 'pre', null, JSON.stringify( e.payload, null, 2 ) ) )
			);
		}
		return el( Notice, { status: 'success', isDismissible: false, className: 'ekg-social-ergebnis' },
			name + ' veröffentlicht. ', e.url ? el( ExternalLink, { href: e.url }, 'Ansehen' ) : null
		);
	}

	/** Bild für einen Kanal: Vorschau, eigenes Bild (z. B. aus Canva), Canva-Knöpfe. */
	function KanalBild( { kanal, format, eigenesId, canva, onCanva, onZuruecksetzen, onMediathek, arbeitet } ) {
		const wort = kanal === 'instagram' ? 'Hintergrund' : 'Bild';
		const eigenes = useSelect( ( select ) => ( eigenesId ? select( 'core' ).getMedia( eigenesId ) : null ), [ eigenesId ] );
		const design = canva && canva.designs && canva.designs[ kanal ];
		const f = cfg.formate[ format ];
		return el( 'div', { className: 'ekg-social-kanalbild' },
			eigenesId
				? el( Fragment, null,
					eigenes
						? el( 'img', { src: eigenes.source_url, alt: 'Eigenes Bild für ' + KANAELE[ kanal ].name, style: { aspectRatio: f.breite + ' / ' + f.hoehe } } )
						: el( Spinner ),
					el( 'p', { className: 'ekg-social-hinweis' }, 'Eigenes Bild für diesen Kanal' + ( design && design.uebernommen ? ', aus Canva übernommen am ' + datumDe( design.uebernommen ) : '' ) + '.' )
				)
				: el( 'p', { className: 'ekg-social-hinweis' }, kanal === 'instagram'
					? 'Hintergrund: Bild des Beitrags, sonst der Standard-Hintergrund. Zugeschnitten auf ' + f.label + '.'
					: 'Bild: gemeinsames Bild, zugeschnitten auf ' + f.label + '.' ),
			el( 'div', { className: 'ekg-social-aktionen' },
				el( MediaUploadCheck, null,
					el( MediaUpload, {
						allowedTypes: [ 'image' ],
						title: wort + ' für ' + KANAELE[ kanal ].name + ' wählen',
						value: eigenesId || undefined,
						onSelect: ( m ) => onMediathek( m.id ),
						render: ( { open } ) => el( Button, { variant: 'secondary', onClick: open }, wort + ' aus der Mediathek' ),
					} )
				)
			),
			cfg.canva && canva ? el( 'div', { className: 'ekg-social-aktionen' },
				! canva.verbunden
					? el( Button, { variant: 'secondary', href: canva.verbinden }, 'Canva verbinden' )
					: el( Fragment, null,
						el( Button, { variant: 'secondary', isBusy: arbeitet === 'gestalten', disabled: !! arbeitet, onClick: () => onCanva( 'gestalten', false ) },
							design ? 'In Canva weiterbearbeiten' : ( kanal === 'instagram' ? 'Hintergrund in Canva gestalten' : 'In Canva gestalten' ) ),
						design ? el( Button, { variant: 'secondary', isBusy: arbeitet === 'uebernehmen', disabled: !! arbeitet, onClick: () => onCanva( 'uebernehmen' ) }, 'Aus Canva übernehmen' ) : null,
						design ? el( Button, { variant: 'link', disabled: !! arbeitet, onClick: () => onCanva( 'gestalten', true ) }, 'Neues Canva-Design' ) : null
					)
			) : null,
			eigenesId ? el( Button, { variant: 'link', onClick: onZuruecksetzen }, kanal === 'instagram' ? 'Eigenen Hintergrund entfernen' : 'Wieder das gemeinsame Bild nehmen' ) : null
		);
	}

	function Teilen() {
		const post = useSelect( ( select ) => {
			const ed = select( 'core/editor' );
			return {
				id: ed.getCurrentPostId(),
				status: ed.getEditedPostAttribute( 'status' ),
				titel: ed.getEditedPostAttribute( 'title' ) || '',
				auszug: ed.getEditedPostAttribute( 'excerpt' ) || '',
				inhalt: ed.getEditedPostContent(),
				link: ed.getPermalink() || '',
				bildId: ed.getEditedPostAttribute( 'featured_media' ) || 0,
				meta: ed.getEditedPostAttribute( 'meta' ) || {},
				dirty: ed.isEditedPostDirty(),
			};
		}, [] );
		const { editPost } = useDispatch( 'core/editor' );
		const { saveEntityRecord } = useDispatch( 'core' );

		const daten = parse( post.meta.ekg_social );
		const setDaten = ( neu ) => editPost( { meta: { ekg_social: JSON.stringify( neu ) } } );
		const setKanal = ( kanal, werte ) => setDaten( Object.assign( {}, daten, { [ kanal ]: Object.assign( {}, daten[ kanal ], werte ) } ) );

		const bildId = daten.bild_id || post.bildId;
		const bild = useSelect( ( select ) => ( bildId ? select( 'core' ).getMedia( bildId ) : null ), [ bildId ] );

		const [ fokus, setFokus ] = useState( { x: 0.5, y: 0.5 } );
		const speichernTimer = useRef();
		useEffect( () => {
			if ( bild ) {
				const f = bild.meta && bild.meta.ekg_fokus;
				setFokus( f && typeof f.x === 'number' ? f : { x: 0.5, y: 0.5 } );
			}
		}, [ bild && bild.id ] );
		const fokusAendern = ( f ) => {
			setFokus( f );
			clearTimeout( speichernTimer.current );
			speichernTimer.current = setTimeout( () => {
				saveEntityRecord( 'postType', 'attachment', { id: bild.id, meta: { ekg_fokus: { x: +f.x, y: +f.y } } } );
			}, 600 );
		};

		const [ protokoll, setProtokoll ] = useState( [] );
		useEffect( () => {
			if ( post.id ) {
				apiFetch( { path: '/ekg-social/v1/protokoll/' + post.id } ).then( setProtokoll ).catch( () => {} );
			}
		}, [ post.id ] );

		// Canva
		const [ canva, setCanva ] = useState( null );
		const [ canvaArbeit, setCanvaArbeit ] = useState( {} );
		const [ canvaMeldung, setCanvaMeldung ] = useState( () => new URLSearchParams( window.location.search ).get( 'ekg_canva_meldung' ) || '' );
		const ladeCanva = () => apiFetch( { path: '/ekg-social/v1/canva/' + post.id } ).then( setCanva ).catch( () => {} );
		useEffect( () => {
			if ( post.id && cfg.canva ) {
				ladeCanva();
			}
		}, [ post.id ] );

		const datenRef = useRef( daten );
		datenRef.current = daten;
		const canvaAktion = ( kanal, aktion, neu ) => {
			setCanvaMeldung( '' );
			setCanvaArbeit( ( a ) => Object.assign( {}, a, { [ kanal ]: aktion } ) );
			// Fenster sofort öffnen, sonst blockiert der Browser das Pop-up nach der Wartezeit.
			const fenster = aktion === 'gestalten' ? window.open( '', '_blank' ) : null;
			const d = datenRef.current;
			const anfrage = aktion === 'gestalten'
				? { path: '/ekg-social/v1/canva/' + post.id + '/gestalten', method: 'POST', data: { kanal, format: d.instagram.format, bild_id: d.bild_id, neu: !! neu } }
				: { path: '/ekg-social/v1/canva/' + post.id + '/uebernehmen', method: 'POST', data: { kanal } };
			return apiFetch( anfrage ).then( ( res ) => {
				if ( aktion === 'gestalten' ) {
					if ( fenster ) {
						fenster.location = res.edit_url;
					} else {
						window.location = res.edit_url;
					}
				} else {
					const aktuell = datenRef.current;
					setDaten( Object.assign( {}, aktuell, { bilder: Object.assign( {}, aktuell.bilder, { [ kanal ]: res.bild_id } ) } ) );
					setCanvaMeldung( KANAELE[ kanal ].name + ': Bild aus Canva übernommen. Bitte „Aktualisieren“, dann teilen.' );
				}
				ladeCanva();
			} ).catch( ( err ) => {
				if ( fenster ) {
					fenster.close();
				}
				setCanvaMeldung( 'Canva: ' + ( ( err && err.message ) || 'Fehler' ) );
			} ).finally( () => setCanvaArbeit( ( a ) => Object.assign( {}, a, { [ kanal ]: null } ) ) );
		};

		// Rückkehr aus Canva: ?ekg_canva=<kanal> → Bild automatisch holen.
		useEffect( () => {
			const params = new URLSearchParams( window.location.search );
			const kanal = params.get( 'ekg_canva' );
			if ( post.id && kanal && KANAELE[ kanal ] ) {
				params.delete( 'ekg_canva' );
				window.history.replaceState( null, '', window.location.pathname + '?' + params.toString() );
				canvaAktion( kanal, 'uebernehmen' );
			}
		}, [ post.id ] );

		const [ frage, setFrage ] = useState( false );
		const [ laeuft, setLaeuft ] = useState( false );
		const [ ergebnisse, setErgebnisse ] = useState( null );
		const [ fehler, setFehler ] = useState( '' );

		// Termin-Felder aus dem Plugin „EKG Termine“, falls vorhanden.
		const hatTermin = !! post.meta.ekg_beginn;
		const termin = terminText( post.meta.ekg_beginn, post.meta.ekg_ort );
		const v = vorlagen( {
			titel: post.titel,
			auszug: klartext( post.auszug || post.inhalt, 280 ),
			link: post.link,
			termin,
			hatTermin,
		} );

		const g = daten.google;
		const gTyp = g.typ || ( hatTermin ? 'EVENT' : 'STANDARD' );
		const effektiv = {
			bild_id: daten.bild_id,
			bilder: daten.bilder,
			facebook: Object.assign( {}, daten.facebook, { text: daten.facebook.text || v.facebook } ),
			instagram: Object.assign( {}, daten.instagram, {
				text: daten.instagram.text || v.instagram,
				bild_titel: daten.instagram.bild_titel || post.titel,
				bild_zeile: daten.instagram.bild_zeile || terminZeile( post.meta.ekg_beginn ),
				bild_ort: daten.instagram.bild_ort || ( post.meta.ekg_ort || '' ),
			} ),
			google: Object.assign( {}, g, {
				text: g.text || v.google,
				typ: gTyp,
				event_titel: g.event_titel || post.titel.slice( 0, 58 ),
				beginn: g.beginn || ( post.meta.ekg_beginn || '' ),
				ende: g.ende || ( post.meta.ekg_ende || '' ),
			} ),
		};

		// Vorschau des Instagram-Bildes vom Server (genau das Bild, das gesendet wird)
		const [ igVorschau, setIgVorschau ] = useState( null );
		const [ igLaedt, setIgLaedt ] = useState( false );
		const igSchluessel = JSON.stringify( [ effektiv.instagram, effektiv.bilder.instagram, effektiv.bild_id, post.bildId ] );
		useEffect( () => {
			if ( ! post.id ) {
				return undefined;
			}
			setIgLaedt( true );
			const t = setTimeout( () => {
				apiFetch( { path: '/ekg-social/v1/instagram-bild/' + post.id, method: 'POST', data: { daten: Object.assign( {}, effektiv, { bild_id: effektiv.bild_id || post.bildId } ) } } )
					.then( ( r ) => setIgVorschau( { url: r.url } ) )
					.catch( ( e ) => setIgVorschau( { fehler: ( e && e.message ) || 'Vorschau nicht möglich.' } ) )
					.finally( () => setIgLaedt( false ) );
			}, 700 );
			return () => clearTimeout( t );
		}, [ post.id, igSchluessel, fokus.x, fokus.y ] );

		const s = cfg.status;
		const gewaehlt = Object.keys( KANAELE ).filter( ( k ) => effektiv[ k ].aktiv && ( s.testmodus || s[ k ].bereit ) );
		const veroeffentlicht = post.status === 'publish';

		const senden = () => {
			setFrage( false );
			setLaeuft( true );
			setFehler( '' );
			setErgebnisse( null );
			apiFetch( {
				path: '/ekg-social/v1/teilen/' + post.id,
				method: 'POST',
				data: { kanaele: gewaehlt, daten: effektiv },
			} ).then( ( res ) => {
				setErgebnisse( res.ergebnisse );
				setProtokoll( res.protokoll );
			} ).catch( ( err ) => {
				setFehler( ( err && err.message ) || 'Unbekannter Fehler.' );
			} ).finally( () => setLaeuft( false ) );
		};

		function kanalKopf( kanal ) {
			const bereit = s[ kanal ].bereit;
			return el( Fragment, null,
				el( ToggleControl, {
					__nextHasNoMarginBottom: true,
					label: 'Auf ' + KANAELE[ kanal ].name + ' teilen' + ( bereit
						? ( s[ kanal ].name ? ' (' + s[ kanal ].name + ')' : '' )
						: ( s.testmodus ? ' (noch nicht verbunden, nur Test)' : ' (nicht verbunden)' ) ),
					checked: effektiv[ kanal ].aktiv && ( bereit || s.testmodus ),
					disabled: ! bereit && ! s.testmodus,
					onChange: ( aktiv ) => setKanal( kanal, { aktiv } ),
				} ),
				el( 'div', { style: { height: 12 } } ),
				el( Zuletzt, { protokoll, kanal } )
			);
		}

		function bildFeld( kanal, format ) {
			return el( KanalBild, {
				kanal,
				format,
				eigenesId: daten.bilder[ kanal ],
				canva,
				arbeitet: canvaArbeit[ kanal ],
				onCanva: ( aktion, neu ) => canvaAktion( kanal, aktion, neu ),
				onMediathek: ( id ) => setDaten( Object.assign( {}, daten, { bilder: Object.assign( {}, daten.bilder, { [ kanal ]: id } ) } ) ),
				onZuruecksetzen: () => setDaten( Object.assign( {}, daten, { bilder: Object.assign( {}, daten.bilder, { [ kanal ]: 0 } ) } ) ),
			} );
		}

		function textFeld( kanal, hinweis ) {
			const text = effektiv[ kanal ].text;
			return el( Fragment, null,
				el( TextareaControl, {
					__nextHasNoMarginBottom: true,
					label: 'Text',
					rows: 8,
					value: text,
					onChange: ( t ) => setKanal( kanal, { text: t } ),
				} ),
				el( 'div', { style: { height: 16 } } ),
				el( Zaehler, { text, max: KANAELE[ kanal ].max } ),
				hinweis ? el( 'p', { className: 'ekg-social-hinweis' }, hinweis ) : null,
				daten[ kanal ].text ? el( 'p', null, el( Button, { variant: 'link', onClick: () => setKanal( kanal, { text: '' } ) }, 'Vorschlag wiederherstellen' ) ) : null
			);
		}

		return el( 'div', { className: 'ekg-social' },
			s.testmodus ? el( Notice, { status: 'warning', isDismissible: false }, 'Testmodus: Es wird nichts veröffentlicht.' ) : null,
			canvaMeldung ? el( Notice, { status: /Canva:|nicht|abgelaufen|abgebrochen/.test( canvaMeldung ) ? 'error' : 'success', onRemove: () => setCanvaMeldung( '' ) }, canvaMeldung ) : null,

			el( PanelBody, { title: 'Bild', initialOpen: true },
				bild
					? el( Fragment, null,
						el( FocalPointPicker, {
							__nextHasNoMarginBottom: true,
							label: 'Wichtigster Bildbereich',
							help: 'Auf den Bildteil klicken, der in jedem Format sichtbar bleiben soll. Gilt für dieses Bild überall.',
							url: bild.source_url,
							value: fokus,
							onChange: fokusAendern,
						} ),
						el( 'div', { className: 'ekg-social-vorschau' },
							el( Vorschau, { bild, fokus, format: 'facebook' } ),
							el( Vorschau, { bild, fokus, format: 'google' } ),
							el( Vorschau, { bild, fokus, format: effektiv.instagram.format } )
						)
					)
					: el( 'p', null, bildId ? el( Spinner ) : 'Kein Beitragsbild. Facebook und Google gehen auch ohne, Instagram nimmt dann den Standard-Hintergrund.' ),
				el( 'div', { className: 'ekg-social-aktionen', style: { marginTop: 12 } },
					el( MediaUploadCheck, null,
						el( MediaUpload, {
							allowedTypes: [ 'image' ],
							value: bildId,
							onSelect: ( m ) => setDaten( Object.assign( {}, daten, { bild_id: m.id } ) ),
							render: ( { open } ) => el( Button, { variant: 'secondary', onClick: open }, daten.bild_id ? 'Anderes Bild' : 'Anderes Bild als das Beitragsbild' ),
						} )
					),
					daten.bild_id ? el( Button, { variant: 'tertiary', onClick: () => setDaten( Object.assign( {}, daten, { bild_id: 0 } ) ) }, 'Beitragsbild nehmen' ) : null
				)
			),

			el( PanelBody, { title: 'Facebook', initialOpen: false },
				kanalKopf( 'facebook' ),
				bildFeld( 'facebook', 'facebook' ),
				textFeld( 'facebook', 'Der Link zur Seite steht im Text und ist anklickbar.' )
			),

			el( PanelBody, { title: 'Instagram', initialOpen: false },
				kanalKopf( 'instagram' ),
				el( SelectControl, {
					__nextHasNoMarginBottom: true,
					label: 'Bildformat',
					value: effektiv.instagram.format,
					options: [
						{ label: 'Hochformat 4 : 5 (fällt im Feed mehr auf)', value: 'ig_hoch' },
						{ label: 'Quadrat 1 : 1', value: 'ig_quadrat' },
					],
					onChange: ( format ) => setKanal( 'instagram', { format } ),
				} ),
				el( 'div', { style: { height: 16 } } ),
				bildFeld( 'instagram', effektiv.instagram.format ),
				cfg.textImBild ? el( ToggleControl, {
					__nextHasNoMarginBottom: true,
					label: 'Titel, Datum und Ort ins Bild setzen',
					checked: effektiv.instagram.overlay !== false,
					onChange: ( overlay ) => setKanal( 'instagram', { overlay } ),
				} ) : el( 'p', { className: 'ekg-social-hinweis' }, 'Der Server kann keinen Text ins Bild setzen (GD mit FreeType fehlt).' ),
				el( 'div', { style: { height: 12 } } ),
				cfg.textImBild && effektiv.instagram.overlay !== false ? el( Fragment, null,
					el( TextControl, { __nextHasNoMarginBottom: true, label: 'Titel im Bild', value: effektiv.instagram.bild_titel, onChange: ( t ) => setKanal( 'instagram', { bild_titel: t } ) } ),
					el( 'div', { style: { height: 12 } } ),
					el( TextControl, { __nextHasNoMarginBottom: true, label: 'Zeile über dem Titel (z. B. Datum und Uhrzeit)', value: effektiv.instagram.bild_zeile, onChange: ( t ) => setKanal( 'instagram', { bild_zeile: t } ) } ),
					el( 'div', { style: { height: 12 } } ),
					el( TextControl, { __nextHasNoMarginBottom: true, label: 'Ort', value: effektiv.instagram.bild_ort, onChange: ( t ) => setKanal( 'instagram', { bild_ort: t } ) } ),
					el( 'div', { style: { height: 12 } } ),
					el( SelectControl, {
						__nextHasNoMarginBottom: true,
						label: 'Farbe der Textscheibe',
						value: effektiv.instagram.stil,
						options: [
							{ label: 'Aubergine', value: 'aubergine' },
							{ label: 'Magenta', value: 'magenta' },
							{ label: 'Hell (Rosé)', value: 'hell' },
						],
						onChange: ( stil ) => setKanal( 'instagram', { stil } ),
					} ),
					el( 'div', { style: { height: 12 } } )
				) : null,
				el( 'div', { className: 'ekg-social-igvorschau' },
					el( 'p', { className: 'ekg-social-hinweis' }, 'So sieht das Instagram-Bild aus:', igLaedt ? el( Spinner ) : null ),
					igVorschau && igVorschau.url ? el( 'img', { src: igVorschau.url, alt: 'Vorschau des Instagram-Bildes' } ) : null,
					igVorschau && igVorschau.fehler ? el( Notice, { status: 'warning', isDismissible: false }, igVorschau.fehler ) : null
				),
				el( 'div', { style: { height: 16 } } ),
				textFeld( 'instagram', 'Links sind auf Instagram nicht anklickbar. Höchstens 30 Hashtags.' )
			),

			el( PanelBody, { title: 'Google-Unternehmensprofil', initialOpen: false },
				kanalKopf( 'google' ),
				bildFeld( 'google', 'google' ),
				el( SelectControl, {
					__nextHasNoMarginBottom: true,
					label: 'Art des Beitrags',
					value: gTyp,
					options: [
						{ label: 'Neuigkeit', value: 'STANDARD' },
						{ label: 'Veranstaltung', value: 'EVENT' },
					],
					onChange: ( typ ) => setKanal( 'google', { typ } ),
				} ),
				el( 'div', { style: { height: 16 } } ),
				gTyp === 'EVENT' ? el( Fragment, null,
					el( TextControl, {
						__nextHasNoMarginBottom: true,
						label: 'Titel der Veranstaltung (max. 58 Zeichen)',
						value: effektiv.google.event_titel,
						maxLength: 58,
						onChange: ( t ) => setKanal( 'google', { event_titel: t } ),
					} ),
					el( 'div', { style: { height: 16 } } ),
					el( TextControl, {
						__nextHasNoMarginBottom: true,
						label: 'Beginn',
						type: 'datetime-local',
						value: effektiv.google.beginn,
						onChange: ( t ) => setKanal( 'google', { beginn: t } ),
					} ),
					el( 'div', { style: { height: 16 } } ),
					el( TextControl, {
						__nextHasNoMarginBottom: true,
						label: 'Ende',
						type: 'datetime-local',
						value: effektiv.google.ende,
						onChange: ( t ) => setKanal( 'google', { ende: t } ),
					} ),
					el( 'div', { style: { height: 16 } } )
				) : null,
				textFeld( 'google' ),
				el( SelectControl, {
					__nextHasNoMarginBottom: true,
					label: 'Schaltfläche',
					value: effektiv.google.button,
					options: [
						{ label: 'Mehr erfahren', value: 'LEARN_MORE' },
						{ label: 'Registrieren / Anmelden', value: 'SIGN_UP' },
						{ label: 'Buchen', value: 'BOOK' },
						{ label: 'Keine', value: 'KEINER' },
					],
					onChange: ( button ) => setKanal( 'google', { button } ),
				} ),
				el( 'p', { className: 'ekg-social-hinweis', style: { marginTop: 4 } }, 'Führt zur Seite auf unserer Website.' )
			),

			el( PanelBody, { title: 'Senden', initialOpen: true, className: 'ekg-social-senden' },
				! cfg.darfTeilen ? el( 'p', null, 'Teilen dürfen nur Personen, die auch veröffentlichen dürfen.' ) : null,
				! veroeffentlicht ? el( Notice, { status: 'warning', isDismissible: false }, 'Erst veröffentlichen, dann teilen. Vorher funktionieren Link und Bild nicht.' ) : null,
				veroeffentlicht && post.dirty ? el( Notice, { status: 'warning', isDismissible: false }, 'Es gibt ungespeicherte Änderungen. Bitte zuerst „Aktualisieren“.' ) : null,
				! s.facebook.bereit && ! s.google.bereit && cfg.einstellungen
					? el( 'p', null, el( 'a', { href: cfg.einstellungen }, 'Konten verbinden (Einstellungen → Social Media)' ) )
					: null,
				frage
					? el( Fragment, null,
						el( 'p', null, el( 'strong', null, 'Jetzt ' + ( s.testmodus ? 'testweise ' : '' ) + 'senden an: ' + gewaehlt.map( ( k ) => KANAELE[ k ].name ).join( ', ' ) + '?' ) ),
						el( 'div', { className: 'ekg-social-aktionen' },
							el( Button, { variant: 'primary', onClick: senden }, 'Ja, senden' ),
							el( Button, { variant: 'tertiary', onClick: () => setFrage( false ) }, 'Abbrechen' )
						)
					)
					: el( Button, {
						variant: 'primary',
						disabled: laeuft || ! cfg.darfTeilen || ! veroeffentlicht || post.dirty || gewaehlt.length === 0,
						onClick: () => setFrage( true ),
						__next40pxDefaultSize: true,
					}, laeuft ? 'Wird gesendet …' : ( s.testmodus ? 'Testweise teilen' : 'Jetzt teilen' ) ),
				laeuft ? el( Spinner ) : null,
				fehler ? el( Notice, { status: 'error', isDismissible: false, className: 'ekg-social-ergebnis' }, fehler ) : null,
				ergebnisse ? Object.keys( ergebnisse ).map( ( k ) => el( Ergebnis, { key: k, kanal: k, e: ergebnisse[ k ] } ) ) : null
			)
		);
	}

	// Nach der Rückkehr aus Canva die Seitenleiste gleich öffnen.
	if ( /[?&](ekg_canva|ekg_canva_meldung)=/.test( window.location.search ) ) {
		wp.domReady( () => setTimeout( () => {
			try {
				wp.data.dispatch( 'core/interface' ).enableComplementaryArea( 'core', 'ekg-social/ekg-social-sidebar' );
			} catch ( e ) {
				try { wp.data.dispatch( 'core/edit-post' ).openGeneralSidebar( 'ekg-social/ekg-social-sidebar' ); } catch ( e2 ) {}
			}
		}, 500 ) );
	}

	wp.plugins.registerPlugin( 'ekg-social', {
		icon: 'share',
		render: () => el( Fragment, null,
			el( PluginSidebarMoreMenuItem, { target: 'ekg-social-sidebar', icon: 'share' }, 'Auf Social Media teilen' ),
			el( PluginSidebar, { name: 'ekg-social-sidebar', title: 'Auf Social Media teilen', icon: 'share' }, el( Teilen ) )
		),
	} );
}( window.wp, window.ekgSocial ) );
