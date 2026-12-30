/** EKG Kern – Kästen in der Dokument-Seitenleiste und Prüfung des Copyrights. Ohne Build-Schritt. */
( function ( wp ) {
	'use strict';
	const el = wp.element.createElement;
	const { useSelect, useDispatch, select, dispatch } = wp.data;
	const { TextControl, ToggleControl, CheckboxControl, SelectControl, FormTokenField, Button } = wp.components;
	const Panel = wp.editor.PluginDocumentSettingPanel;
	const { decodeEntities } = wp.htmlEntities;
	const K = window.ekgKern;

	function useMeta() {
		const meta = useSelect( ( s ) => s( 'core/editor' ).getEditedPostAttribute( 'meta' ) || {}, [] );
		const { editPost } = useDispatch( 'core/editor' );
		return [ meta, ( key ) => ( value ) => editPost( { meta: { [ key ]: value } } ) ];
	}
	const Zeile = ( props ) => el( 'div', { style: { marginBottom: 12 } }, props.children );
	const Text = ( props ) => el( Zeile, {}, el( TextControl, Object.assign( { __nextHasNoMarginBottom: true, __next40pxDefaultSize: true }, props ) ) );
	const Schalter = ( props ) => el( Zeile, {}, el( ToggleControl, Object.assign( { __nextHasNoMarginBottom: true }, props ) ) );

	/* Ein Inhalt gehört zu einem Bereich. In anderen Bereichen erscheint er nur, wenn es hier angekreuzt ist. */
	function Bereich() {
		const [ meta, set ] = useMeta();
		const ids = useSelect( ( s ) => s( 'core/editor' ).getEditedPostAttribute( 'bereich' ) || [], [] );
		const { editPost } = useDispatch( 'core/editor' );
		const aktuell = K.bereiche.find( ( b ) => ids.includes( b.id ) ) || K.bereiche.find( ( b ) => b.slug === K.standard );
		if ( ! aktuell ) {
			return null;
		}
		const auch = ( meta.ekg_auch_in || [] ).filter( ( s ) => s && s !== aktuell.slug );
		return el( Panel, { name: 'ekg-bereich', title: 'Bereich' },
			el( Zeile, {}, el( SelectControl, {
				__nextHasNoMarginBottom: true, __next40pxDefaultSize: true, label: 'Bereich', value: String( aktuell.id ),
				options: K.bereiche.filter( ( b ) => b.eigener || b === aktuell ).map( ( b ) => ( { value: String( b.id ), label: b.name } ) ),
				onChange: ( id ) => {
					const neu = K.bereiche.find( ( b ) => String( b.id ) === id );
					editPost( { bereich: [ neu.id ], meta: { ekg_auch_in: auch.filter( ( s ) => s !== neu.slug ) } } );
				}
			} ) ),
			el( 'p', { style: { marginBottom: 8 } }, 'Zusätzlich anzeigen in:' ),
			K.bereiche.filter( ( b ) => b !== aktuell ).map( ( b ) => el( Schalter, {
				key: b.slug, label: b.name, checked: auch.includes( b.slug ),
				onChange: ( an ) => set( 'ekg_auch_in' )( an ? [ ...auch, b.slug ] : auch.filter( ( s ) => s !== b.slug ) )
			} ) ),
			el( 'p', { style: { fontSize: 12, color: '#50575e' } }, 'Ohne Auswahl erscheint der Inhalt nur im eigenen Bereich.' )
		);
	}

	/* Eine neue Seite folgt dem Bereich ihrer übergeordneten Seite, solange niemand selbst einen anderen gewählt hat. */
	function BereichFolgt() {
		const { neu, eltern, ids } = useSelect( ( s ) => {
			const e = s( 'core/editor' );
			const id = e.getEditedPostAttribute( 'parent' );
			return {
				neu: 'auto-draft' === e.getCurrentPostAttribute( 'status' ),
				eltern: id ? s( 'core' ).getEntityRecord( 'postType', 'page', id ) : null,
				ids: e.getEditedPostAttribute( 'bereich' )
			};
		}, [] );
		const { editPost } = useDispatch( 'core/editor' );
		const automatisch = wp.element.useRef( null );
		const ziel = eltern && eltern.bereich ? eltern.bereich.join() : '';
		wp.element.useEffect( () => {
			if ( ! neu || ! ids ) {
				return;
			}
			if ( null === automatisch.current ) {
				automatisch.current = ids.join();
			}
			if ( ziel && ids.join() === automatisch.current && ziel !== automatisch.current ) {
				automatisch.current = ziel;
				editPost( { bereich: eltern.bereich } );
			}
		}, [ neu, ziel, !! ids ] );
		return null;
	}

	/* „Gehört zu Seite“ und „Hervorheben“ */
	function Verknuepfung() {
		const [ meta, set ] = useMeta();
		const [ suche, setSuche ] = wp.element.useState( '' );
		const ids = meta.ekg_seite || [];
		const { gewaehlt, treffer } = useSelect( ( s ) => {
			const hole = ( q ) => s( 'core' ).getEntityRecords( 'postType', 'page', Object.assign( { per_page: 20, _fields: 'id,title' }, q ) ) || [];
			return { gewaehlt: ids.length ? hole( { include: ids, per_page: 100 } ) : [], treffer: suche ? hole( { search: suche } ) : [] };
		}, [ ids.join(), suche ] );
		// Titel können doppelt vorkommen, deshalb steht die Nummer dabei.
		const name = ( p ) => decodeEntities( p.title.rendered ) + ' (' + p.id + ')';
		return el( Panel, { name: 'ekg-verknuepfung', title: 'Zuordnung' },
			K.verknuepfbar && el( Zeile, {},
				el( FormTokenField, {
					__nextHasNoMarginBottom: true, __next40pxDefaultSize: true,
					label: 'Gehört zu Seite',
					value: ids.map( ( id ) => { const p = gewaehlt.find( ( x ) => x.id === id ); return p ? name( p ) : 'Seite (' + id + ')'; } ),
					suggestions: treffer.map( name ),
					onInputChange: setSuche,
					onChange: ( liste ) => set( 'ekg_seite' )( [ ...new Set( liste.map( ( t ) => parseInt( ( /\((\d+)\)$/.exec( t ) || [] )[ 1 ], 10 ) ).filter( Boolean ) ) ] ),
					__experimentalShowHowTo: false
				} ),
				el( 'p', { style: { fontSize: 12, color: '#50575e' } }, 'Seitentitel eintippen und auswählen. Der Inhalt erscheint dann auch dort und zeigt selbst einen Link zu dieser Seite.' )
			),
			K.hervorhebbar && el( Text, { label: 'Auf der Startseite hervorheben bis', type: 'date', value: meta.ekg_hervorheben_bis || '', onChange: set( 'ekg_hervorheben_bis' ), help: 'Gilt für die Startseite der Kirchengemeinde. Inhalte der Kitas erscheinen dort nur, wenn sie zusätzlich in der Kirchengemeinde angezeigt werden.' } ),
			K.ablaufend && el( Text, { label: 'Sichtbar bis', type: 'date', value: meta.ekg_sichtbar_bis || '', onChange: set( 'ekg_sichtbar_bis' ), help: 'Danach verschwindet die Nachricht von der Startseite, aus „Aktuelles“ und von den zugeordneten Seiten. Der direkte Link geht weiter und zeigt einen Hinweis. Leer = unbegrenzt.' } )
		);
	}

	function Person() {
		const [ meta, set ] = useMeta();
		const reihe = useSelect( ( s ) => s( 'core/editor' ).getEditedPostAttribute( 'menu_order' ) || 0, [] );
		const { editPost } = useDispatch( 'core/editor' );
		return el( Panel, { name: 'ekg-person', title: 'Person' },
			el( Text, { label: 'Aufgabe', value: meta.ekg_aufgabe || '', onChange: set( 'ekg_aufgabe' ), help: 'z. B. Vorsitz oder Bauausschuss. Wer eine Kita-Gruppe leitet, wird unten bei „Funktionen“ angekreuzt.' } ),
			el( Text, { label: 'Reihenfolge', type: 'number', value: String( reihe ), onChange: ( v ) => editPost( { menu_order: parseInt( v, 10 ) || 0 } ), help: 'Kleine Zahlen stehen weiter vorn, bei gleicher Zahl zählt das Alphabet. Bequemer geht es mit der Maus unter „Personen > Reihenfolge“. Was dort gespeichert ist, hat Vorrang.' } ),
			el( Schalter, { label: 'Einwilligung für Foto und Kontaktdaten liegt vor', checked: !! meta.ekg_einwilligung, onChange: set( 'ekg_einwilligung' ), help: meta.ekg_einwilligung ? '' : 'Ohne Einwilligung bleiben Foto, Telefon und E-Mail verborgen.' } ),
			meta.ekg_einwilligung && el( Text, { label: 'Einwilligung vom', type: 'date', value: meta.ekg_einwilligung_am || '', onChange: set( 'ekg_einwilligung_am' ) } ),
			el( Text, { label: 'Telefon', value: meta.ekg_telefon || '', onChange: set( 'ekg_telefon' ) } ),
			el( Schalter, { label: 'Telefon öffentlich zeigen', checked: !! meta.ekg_telefon_zeigen, onChange: set( 'ekg_telefon_zeigen' ) } ),
			el( Text, { label: 'E-Mail', type: 'email', value: meta.ekg_mail || '', onChange: set( 'ekg_mail' ) } ),
			el( Schalter, { label: 'E-Mail öffentlich zeigen', checked: !! meta.ekg_mail_zeigen, onChange: set( 'ekg_mail_zeigen' ) } ),
			el( SelectControl, { __nextHasNoMarginBottom: true, __next40pxDefaultSize: true, label: 'Sonst Knopf zum Formular an', value: meta.ekg_kontakt_empfaenger || '', options: [ { value: '', label: 'passend zum Bereich' }, ...K.empfaenger ], onChange: set( 'ekg_kontakt_empfaenger' ) } )
		);
	}

	/* Gruppen und Funktionen: nur die des eigenen Bereichs, die allgemeinen und was schon angekreuzt ist. */
	function Funktionen() {
		const [ meta ] = useMeta();
		const { gewaehlt, bereiche } = useSelect( ( s ) => ( {
			gewaehlt: s( 'core/editor' ).getEditedPostAttribute( 'funktion' ),
			bereiche: s( 'core/editor' ).getEditedPostAttribute( 'bereich' )
		} ), [] );
		const { editPost } = useDispatch( 'core/editor' );
		const an = gewaehlt || [];
		const leitet = meta.ekg_leitet || [];
		const eigene = ( bereiche || [] ).length ? K.bereiche.filter( ( b ) => bereiche.includes( b.id ) ).map( ( b ) => b.slug ) : [ K.standard ];
		const kita = eigene.some( ( s ) => 'kirchengemeinde' !== s );
		const setze = ( funktion, neu ) => editPost( { funktion, meta: { ekg_leitet: neu.filter( ( id ) => funktion.includes( id ) ) } } );
		return el( Panel, { name: 'ekg-funktionen', title: 'Funktionen' },
			K.funktionen.filter( ( f ) => ! f.bereich || eigene.includes( f.bereich ) || an.includes( f.id ) ).map( ( f ) => {
				const fremd = f.bereich && ! eigene.includes( f.bereich ) && K.bereiche.find( ( b ) => b.slug === f.bereich );
				const dabei = an.includes( f.id );
				return el( 'div', { key: f.id, style: { marginBottom: 8 } },
					el( CheckboxControl, { __nextHasNoMarginBottom: true, label: f.name + ( fremd ? ' (' + fremd.name + ')' : '' ), checked: dabei, onChange: ( ja ) => setze( ja ? [ ...an, f.id ] : an.filter( ( id ) => id !== f.id ), leitet ) } ),
					// „Kita-Leitung“ ist selbst schon eine Leitung.
					dabei && ( ( kita && ! /leitung$/i.test( f.name ) ) || leitet.includes( f.id ) ) && el( 'div', { style: { margin: '6px 0 0 28px' } },
						el( CheckboxControl, { __nextHasNoMarginBottom: true, label: 'leitet diese Gruppe', checked: leitet.includes( f.id ), onChange: ( ja ) => setze( an, ja ? [ ...leitet, f.id ] : leitet.filter( ( id ) => id !== f.id ) ) } ) )
				);
			} ),
			K.funktionenUrl && el( 'p', { style: { marginTop: 12 } }, el( 'a', { href: K.funktionenUrl, target: '_blank', rel: 'noopener' }, 'Gruppen anlegen und ändern (neuer Tab)' ), '. Danach diese Seite neu laden.' )
		);
	}

	function Losung() {
		const [ meta, set ] = useMeta();
		return el( Panel, { name: 'ekg-losung', title: 'Jahreslosung' },
			el( Text, { label: 'Jahr', type: 'number', value: meta.ekg_jahr || '', onChange: ( v ) => set( 'ekg_jahr' )( parseInt( v, 10 ) || 0 ) } ),
			el( Text, { label: 'Bibelstelle', value: meta.ekg_stelle || '', onChange: set( 'ekg_stelle' ) } ),
			el( 'p', { style: { fontSize: 12, color: '#50575e' } }, 'Der Titel ist der Losungstext. Der Textbereich ist für „Gedanken“ da und darf leer bleiben.' )
		);
	}

	/* Startseiten-Box: Zeitraum, Knopf und Gottesdienste aus dem Kalender. */
	function Startbox() {
		const [ meta, set ] = useMeta();
		const status = useSelect( ( s ) => s( 'core/editor' ).getCurrentPostAttribute( 'status' ), [] );
		// Auf dem Handy ist die Seitenleiste zu. Ohne Hinweis sieht die Box im Editor aus, als fehlten die Gottesdienste.
		const kalender = !! ( meta.ekg_box_gd_von && meta.ekg_box_gd_bis ), gespeichert = !! status && 'auto-draft' !== status;
		wp.element.useEffect( () => {
			if ( ! kalender ) {
				dispatch( 'core/notices' ).removeNotice( 'ekg-startbox' );
				return;
			}
			dispatch( 'core/notices' ).createInfoNotice( 'Hier steht nur der Text. Die Gottesdienste kommen auf der Startseite aus dem Kalender dazu.', { id: 'ekg-startbox', actions: gespeichert ? [ { label: 'Auf der Startseite ansehen', url: K.startboxProbe } ] : [] } );
		}, [ kalender, gespeichert ] );
		const tag = ( feld, label, help ) => el( Text, { label, type: 'date', value: meta[ feld ] || '', onChange: set( feld ), help } );
		return el( wp.element.Fragment, {},
			el( Panel, { name: 'ekg-startbox', title: 'Zeigen auf der Startseite' },
				! meta.ekg_box_bis && el( 'p', {}, el( 'strong', {}, 'Zum Veröffentlichen fehlt noch „Zeigen bis“.' ) ),
				tag( 'ekg_box_von', 'Zeigen von', 'Leer = sofort nach dem Veröffentlichen.' ),
				tag( 'ekg_box_bis', 'Zeigen bis', 'Der letzte Tag. Danach verschwindet die Box von selbst und bleibt hier als Vorlage.' ),
				status && 'auto-draft' !== status && el( Button, { variant: 'secondary', href: K.startboxProbe, target: '_blank', __next40pxDefaultSize: true }, 'Auf der Startseite ansehen' ),
				status && 'auto-draft' !== status && el( 'p', { style: { fontSize: 12, color: '#50575e', marginTop: 8 } }, 'Zeigt den gespeicherten Stand, auch vor dem ersten und nach dem letzten Tag. So sehen ihn nur Sie.' )
			),
			el( Panel, { name: 'ekg-startbox-knopf', title: 'Knopf' },
				el( Text, { label: 'Text des Knopfs', value: meta.ekg_box_knopf || '', onChange: set( 'ekg_box_knopf' ), placeholder: 'Zur Anmeldung' } ),
				// Das Feld von WordPress ist fest 300 Pixel breit und ragt sonst aus der Seitenleiste.
				el( 'style', {}, '.ekg-box-ziel,.ekg-box-ziel .components-input-control{width:100%!important;min-width:0!important;max-width:100%}' ),
				el( wp.blockEditor.URLInput, { __nextHasNoMarginBottom: true, className: 'ekg-box-ziel', label: 'Ziel des Knopfs', value: meta.ekg_box_ziel || '', onChange: ( url ) => set( 'ekg_box_ziel' )( url ), placeholder: 'Titel suchen oder Adresse einfügen', isFullWidth: true, disableSuggestions: false } ),
				el( 'p', { style: { fontSize: 12, color: '#50575e' } }, 'Titel des Termins oder der Seite eintippen und auswählen. Ohne Knopf beide Felder leer lassen.' )
			),
			el( Panel, { name: 'ekg-startbox-gd', title: 'Gottesdienste aus dem Kalender' },
				el( 'p', {}, 'Für Weihnachten oder Ostern: Die Box zeigt alle Gottesdienste dieser Tage mit Uhrzeit und Link. Änderungen im Kalender übernimmt sie von selbst.' ),
				tag( 'ekg_box_gd_von', 'Erster Tag' ),
				tag( 'ekg_box_gd_bis', 'Letzter Tag', 'Ohne Gottesdienste beide Felder leer lassen.' )
			)
		);
	}

	function Kopieren() {
		const status = useSelect( ( s ) => s( 'core/editor' ).getCurrentPostAttribute( 'status' ), [] );
		if ( ! K.kopierUrl || ! status || 'auto-draft' === status ) {
			return null;
		}
		return el( Panel, { name: 'ekg-kopieren', title: 'Kopieren' },
			el( 'p', {}, 'Bitte vorher speichern. Kopiert wird der gespeicherte Stand.' ),
			el( Button, { variant: 'secondary', href: K.kopierUrl, __next40pxDefaultSize: true }, 'Als neuen Entwurf kopieren' ),
			K.nachrichtUrl && el( 'div', { style: { marginTop: 8 } }, el( Button, { variant: 'secondary', href: K.nachrichtUrl, __next40pxDefaultSize: true }, 'Nachricht daraus erzeugen' ) )
		);
	}

	/* Link, mit dem Personen ohne Konto den gespeicherten Entwurf lesen. */
	function VorschauLink() {
		const status = useSelect( ( s ) => s( 'core/editor' ).getCurrentPostAttribute( 'status' ), [] );
		const [ link, setLink ] = wp.element.useState( K.vorschau );
		const [ laeuft, setLaeuft ] = wp.element.useState( false );
		if ( ! [ 'draft', 'pending', 'future' ].includes( status ) ) {
			return null;
		}
		const hole = ( method ) => {
			setLaeuft( true );
			wp.apiFetch( { path: '/ekg/v1/vorschau/' + K.vorschau.id, method } )
				.then( setLink, ( e ) => dispatch( 'core/notices' ).createErrorNotice( e.message, { id: 'ekg-vorschau' } ) )
				.finally( () => setLaeuft( false ) );
		};
		const kopiere = () => window.navigator.clipboard.writeText( link.url ).then( () => dispatch( 'core/notices' ).createSuccessNotice( 'Der Vorschau-Link ist kopiert.', { id: 'ekg-vorschau', type: 'snackbar' } ) );
		const knopf = ( text, variant, onClick, mehr ) => el( Button, Object.assign( { variant, onClick, disabled: laeuft, __next40pxDefaultSize: true, style: { marginRight: 8 } }, mehr ), text );
		return el( Panel, { name: 'ekg-vorschau', title: 'Vorschau-Link' },
			link.url
				? el( wp.element.Fragment, {},
					el( Text, { label: 'Link für Personen ohne Konto', value: link.url, readOnly: true, onChange: () => {}, onFocus: ( e ) => e.target.select(), help: 'Gilt bis ' + link.bis + ' und zeigt immer den zuletzt gespeicherten Stand.' } ),
					window.navigator.clipboard && knopf( 'Kopieren', 'primary', kopiere ),
					knopf( 'Verlängern', 'secondary', () => hole( 'POST' ) ),
					el( 'div', { style: { marginTop: 8 } }, knopf( 'Link ungültig machen', 'link', () => hole( 'DELETE' ), { isDestructive: true } ) ) )
				: el( wp.element.Fragment, {},
					el( 'p', {}, 'Damit können auch Personen ohne Konto diesen Entwurf lesen, zum Beispiel zum Gegenlesen. Der Link gilt ' + K.vorschau.tage + ' Tage oder bis zur Veröffentlichung.' ),
					knopf( 'Vorschau-Link erzeugen', 'secondary', () => hole( 'POST' ) ) )
		);
	}

	/* Änderung an Veröffentlichtem: Hinweis über dem Text. Nach der Freigabe gibt es die Arbeitskopie nicht mehr, deshalb geht es zurück zur Liste. */
	function Aenderung() {
		const fertig = useSelect( ( s ) => true === s( 'core/editor' ).getCurrentPostAttribute( 'ekg_uebernommen' ) && ! s( 'core/editor' ).isSavingPost(), [] );
		wp.element.useEffect( () => {
			dispatch( 'core/notices' ).createNotice( K.aenderung.kopie ? 'info' : 'warning', K.aenderung.text, { id: 'ekg-aenderung', isDismissible: ! K.aenderung.kopie, actions: K.aenderung.links } );
		}, [] );
		wp.element.useEffect( () => {
			if ( fertig ) {
				window.location.replace( K.aenderung.fertig );
			}
		}, [ fertig ] );
		return null;
	}

	const kaesten = [];
	if ( K.aenderung ) {
		kaesten.push( Aenderung );
	}
	if ( K.teilbar ) {
		kaesten.push( Bereich );
		dispatch( 'core/editor' ).removeEditorPanel( 'taxonomy-panel-bereich' );
	}
	if ( 'page' === K.typ ) { kaesten.push( BereichFolgt ); }
	if ( K.verknuepfbar || K.hervorhebbar ) { kaesten.push( Verknuepfung ); }
	if ( 'person' === K.typ ) {
		kaesten.push( Person, Funktionen );
		dispatch( 'core/editor' ).removeEditorPanel( 'taxonomy-panel-funktion' );
	}
	if ( 'jahreslosung' === K.typ ) { kaesten.push( Losung ); }
	if ( 'ekg_startbox' === K.typ ) { kaesten.push( Startbox ); }
	if ( K.vorschau ) { kaesten.push( VorschauLink ); }
	kaesten.push( Kopieren );
	wp.plugins.registerPlugin( 'ekg-kern', { render: () => el( wp.element.Fragment, {}, kaesten.map( ( T, i ) => el( T, { key: i } ) ) ) } );

	/* Bilder ohne Copyright gar nicht erst einfügen. Der Server prüft beim Veröffentlichen noch einmal. */
	wp.hooks.addFilter( 'editor.MediaUpload', 'ekg/copyright', ( Original ) => function ( props ) {
		const onSelect = ( auswahl ) => {
			const liste = Array.isArray( auswahl ) ? auswahl : [ auswahl ];
			// Fehlt die Angabe im Objekt, entscheidet der Server beim Veröffentlichen.
			const ohne = liste.filter( ( b ) => b && 'image' === b.type && '' === b.ekgCopyright );
			if ( ohne.length ) {
				dispatch( 'core/notices' ).createErrorNotice(
					'Bild nicht eingefügt: Bei ' + ohne.map( ( b ) => '„' + ( b.title || b.filename ) + '“' ).join( ', ' ) + ' fehlt das Copyright. Bitte im Auswahlfenster rechts oben unter „Copyright“ eintragen und das Bild noch einmal wählen.',
					{ id: 'ekg-copyright' }
				);
				return;
			}
			dispatch( 'core/notices' ).removeNotice( 'ekg-copyright' );
			props.onSelect( auswahl );
		};
		return el( Original, Object.assign( {}, props, { onSelect } ) );
	}, 20 );
}( window.wp ) );
