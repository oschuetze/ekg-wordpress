/** EKG Termine – Kästen „Termin“, „Wiederholung“ und „Raum“ in der Dokument-Seitenleiste. Ohne Build-Schritt. */
( function ( wp ) {
	'use strict';
	const el = wp.element.createElement;
	const { useState, useEffect, Fragment } = wp.element;
	const { useSelect, useDispatch } = wp.data;
	const { TextControl, TextareaControl, ToggleControl, SelectControl, CheckboxControl, Button, Notice, Spinner } = wp.components;
	const Panel = wp.editor.PluginDocumentSettingPanel;

	const TAGE = [ [ 'MO', 'Mo' ], [ 'TU', 'Di' ], [ 'WE', 'Mi' ], [ 'TH', 'Do' ], [ 'FR', 'Fr' ], [ 'SA', 'Sa' ], [ 'SU', 'So' ] ];

	function useMeta() {
		const meta = useSelect( ( s ) => s( 'core/editor' ).getEditedPostAttribute( 'meta' ) || {}, [] );
		const { editPost } = useDispatch( 'core/editor' );
		return [ meta, ( key ) => ( value ) => editPost( { meta: { [ key ]: value } } ), editPost ];
	}
	function Feld( props ) {
		return el( 'div', { style: { marginBottom: 12 } }, el( TextControl, Object.assign( { __nextHasNoMarginBottom: true, __next40pxDefaultSize: true }, props ) ) );
	}
	const Schalter = ( props ) => el( 'div', { style: { marginBottom: 12 } }, el( ToggleControl, Object.assign( { __nextHasNoMarginBottom: true }, props ) ) );
	const Klein = ( props ) => el( 'p', { style: { fontSize: 12, color: '#50575e' } }, props.children );

	/** Ort und Adresse. Mit gewähltem Raum kommt die Adresse vom Raum, freie Felder erscheinen dann nur, wenn schon etwas darin steht. */
	function Ort() {
		const [ meta, set ] = useMeta();
		const raeume = useSelect( ( s ) => s( 'core/editor' ).getEditedPostAttribute( 'raum' ) || [], [] );
		const eigene = !! ( meta.ekg_ort || meta.ekg_strasse || meta.ekg_plz || meta.ekg_stadt );
		const [ offen, setOffen ] = useState( eigene );
		useEffect( () => { if ( eigene ) { setOffen( true ); } }, [ eigene ] );
		const { adressen, pflege } = window.ekgRaeume || { adressen: {}, pflege: '' };
		const adresse = raeume.map( ( r ) => adressen[ r ] ).find( Boolean );
		return el( Fragment, {},
			raeume.length > 0 && ! eigene && ( adresse
				? el( 'p', {}, el( 'strong', {}, 'Adresse des Raums: ' ), adresse )
				: el( Notice, { status: 'warning', isDismissible: false }, 'Für diesen Raum ist noch keine Adresse hinterlegt. Google zeigt den Termin deshalb nicht als Veranstaltung. ',
					pflege ? el( 'a', { href: pflege, target: '_blank', rel: 'noreferrer' }, 'Räume & Adressen öffnen' ) : 'Das geht unter Gemeinde > Räume & Adressen.' ) ),
			raeume.length > 0 && eigene && el( Notice, { status: 'info', isDismissible: false }, 'Ort und Adresse hier haben Vorrang vor dem gewählten Raum. Zum Umstellen die vier Felder leeren.' ),
			( ! raeume.length || offen ) && el( Fragment, {},
				el( Feld, { label: 'Ort, falls kein Raum gewählt', value: meta.ekg_ort || '', onChange: set( 'ekg_ort' ), help: 'z. B. „Rathausplatz“. Eigene Räume bitte im Kasten „Raum und Raumprüfung“ wählen.' } ),
				el( Feld, { label: 'Straße und Hausnummer', value: meta.ekg_strasse || '', onChange: set( 'ekg_strasse' ) } ),
				el( Feld, { label: 'PLZ', value: meta.ekg_plz || '', onChange: set( 'ekg_plz' ), inputMode: 'numeric' } ),
				el( Feld, { label: 'Ort (Stadt)', value: meta.ekg_stadt || '', onChange: set( 'ekg_stadt' ), help: 'Nötig, damit Google den Termin als Veranstaltung zeigen kann.' } )
			)
		);
	}

	function Termin() {
		const [ meta, set ] = useMeta();
		const ende = meta.ekg_ende && meta.ekg_beginn && meta.ekg_ende < meta.ekg_beginn;
		const gesperrt = !! meta.ekg_ct_id;

		return el( Panel, { name: 'ekg-termin', title: 'Termin', initialOpen: true },
			gesperrt && el( Notice, { status: 'info', isDismissible: false }, 'Titel, Beginn und Ende kommen aus ChurchTools und werden dort geändert.' ),
			el( Feld, { label: 'Beginn', type: 'datetime-local', disabled: gesperrt, value: meta.ekg_beginn || '', onChange: set( 'ekg_beginn' ) } ),
			el( Feld, { label: 'Ende (optional)', type: 'datetime-local', disabled: gesperrt, value: meta.ekg_ende || '', onChange: set( 'ekg_ende' ),
				help: ende ? 'Das Ende liegt vor dem Beginn.' : '' } ),
			el( Schalter, { label: 'Ganztägig (ohne Uhrzeit)', checked: !! meta.ekg_ganztags, onChange: set( 'ekg_ganztags' ) } ),
			el( Ort ),
			el( Feld, { label: 'Eintritt', value: meta.ekg_eintritt || '', onChange: set( 'ekg_eintritt' ), help: '„frei“, ein Betrag wie „8,00“ oder leer lassen' } ),
			el( Schalter, { label: 'Besondere Veranstaltung', checked: !! meta.ekg_besonders, onChange: set( 'ekg_besonders' ), help: 'Steht hervorgehoben auf der Startseite, bis sie vorbei ist, auch wenn sie erst in einigen Wochen stattfindet. Die nächsten drei stehen ganz oben. Am schönsten mit Beitragsbild.' } ),
			el( Schalter, { label: 'Abgesagt', checked: !! meta.ekg_abgesagt, onChange: set( 'ekg_abgesagt' ) } ),
			el( Schalter, { label: 'Auf der Website verbergen', checked: !! meta.ekg_ausgeblendet, onChange: set( 'ekg_ausgeblendet' ), help: 'Der Termin fehlt dann in Kalender, Listen und Abo.' } )
		);
	}

	/** Zeigt den Text von 1912 schon an. Gespeichert wird nur, was davon abweicht, daran erkennt die Website auch die Copyright-Angabe. */
	function Bibeltext() {
		const [ meta, set ] = useMeta();
		const stelle = ( meta.ekg_bibelstelle || '' ).trim();
		const [ da, setDa ] = useState( { text: '', links: [] } );
		const [ geleert, setGeleert ] = useState( false );
		useEffect( () => {
			let gilt = true;
			if ( ! stelle ) { setDa( { text: '', links: [] } ); return; }
			const warten = setTimeout( () => wp.apiFetch( { path: '/ekg/v1/bibeltext?stelle=' + encodeURIComponent( stelle ) } ).then( ( d ) => gilt && setDa( d ), () => gilt && setDa( { text: '', links: [] } ) ), 500 );
			return () => { gilt = false; clearTimeout( warten ); };
		}, [ stelle ] );
		const glatt = ( t ) => t.replace( /\s+/g, '' );
		const eigen = meta.ekg_bibeltext || '';
		return el( 'div', { style: { marginBottom: 12 } },
			el( TextareaControl, { __nextHasNoMarginBottom: true, label: 'Bibeltext', rows: 6, value: eigen || ( geleert ? '' : da.text ),
				onChange: ( t ) => { setGeleert( ! t ); set( 'ekg_bibeltext' )( glatt( t ) === glatt( da.text ) ? '' : t ); }, onBlur: () => setGeleert( false ),
				help: eigen ? 'Angabe auf der Website: Lutherbibel 2017, © Deutsche Bibelgesellschaft. Ändert sich die Bibelstelle, bitte auch diesen Text ändern. Feld leeren: wieder Text von 1912.' : ( da.text ? 'Das ist die Lutherbibel von 1912. Sie können den Text ganz durch den der Lutherbibel 2017 ersetzen, die Copyright-Angabe wechselt von selbst.' : 'Hier können Sie den Text der Lutherbibel 2017 einfügen, die Copyright-Angabe setzt die Website.' ) } ),
			da.links.map( ( l, i ) => el( 'p', { key: l, style: { margin: '4px 0 0' } }, el( 'a', { href: l, target: '_blank', rel: 'noopener noreferrer' }, 'Lutherbibel 2017 öffnen' + ( da.links.length > 1 ? ' (' + ( i + 1 ) + '. Stelle)' : '' ) ) ) )
		);
	}

	function Gottesdienst() {
		const [ meta, set ] = useMeta();
		return el( Panel, { name: 'ekg-gottesdienst', title: 'Gottesdienst' },
			el( Feld, { label: 'Predigt', value: meta.ekg_prediger || '', onChange: set( 'ekg_prediger' ) } ),
			el( Schalter, { label: 'Namen auf der Website zeigen', checked: meta.ekg_prediger_zeigen !== false, onChange: set( 'ekg_prediger_zeigen' ), help: 'Gilt für Predigt und Orgel.' } ),
			el( Schalter, { label: 'Mit Orgel', checked: !! meta.ekg_orgel, onChange: set( 'ekg_orgel' ) } ),
			meta.ekg_orgel && el( Feld, { label: 'Name an der Orgel', value: meta.ekg_orgel_name || '', onChange: set( 'ekg_orgel_name' ) } ),
			el( Schalter, { label: 'Mit Musikteam', checked: !! meta.ekg_musikteam, onChange: set( 'ekg_musikteam' ) } ),
			el( Feld, { label: 'Weitere Musik', value: meta.ekg_musik || '', onChange: set( 'ekg_musik' ), help: 'Mit Komma getrennt, z. B. Kirchenchor, Violine' } ),
			el( Feld, { label: 'Bibelstelle', value: meta.ekg_bibelstelle || '', onChange: set( 'ekg_bibelstelle' ), help: 'z. B. 1. Könige 8,22-28' } ),
			el( Bibeltext ),
			el( Schalter, { label: 'Abendmahl', checked: !! meta.ekg_abendmahl, onChange: set( 'ekg_abendmahl' ) } ),
			el( Schalter, { label: 'Taufe', checked: !! meta.ekg_taufe, onChange: set( 'ekg_taufe' ) } ),
			el( Schalter, { label: 'Kinderkirche parallel', checked: !! meta.ekg_kinderkirche, onChange: set( 'ekg_kinderkirche' ) } ),
			el( Schalter, { label: 'Kirchencafé im Anschluss', checked: !! meta.ekg_kirchencafe, onChange: set( 'ekg_kirchencafe' ) } ),
			el( Schalter, { label: 'Ankommen vor Beginn', checked: !! meta.ekg_ankommen, onChange: set( 'ekg_ankommen' ) } ),
			el( Klein, {}, 'Die Texte zu Abendmahl, Taufe, Kinderkirche, Kirchencafé und Ankommen stehen unter „Gemeinde > Gottesdienst-Texte“.' )
		);
	}

	/* ---------- Wiederholung ---------- */
	function lesen( regel ) {
		const r = {};
		( regel || '' ).split( ';' ).forEach( ( t ) => { const [ k, v ] = t.split( '=' ); if ( v ) { r[ k ] = v; } } );
		return r;
	}
	const schreiben = ( r ) => [ 'FREQ', 'INTERVAL', 'BYDAY', 'BYMONTHDAY', 'UNTIL', 'COUNT' ].filter( ( k ) => r[ k ] && ! ( 'INTERVAL' === k && '1' === String( r[ k ] ) ) ).map( ( k ) => k + '=' + r[ k ] ).join( ';' );
	function wochentag( beginn ) {
		const d = beginn ? new Date( beginn + ':00Z' ) : null;
		return d && ! isNaN( d ) ? TAGE[ ( d.getUTCDay() + 6 ) % 7 ][ 0 ] : 'SU';
	}
	function modus( r ) {
		if ( ! r.FREQ ) { return ''; }
		return 'MONTHLY' === r.FREQ ? ( r.BYDAY ? 'monat-tag' : 'monat-datum' ) : r.FREQ;
	}

	function Serie() {
		const [ meta, set ] = useMeta();
		const [ ausfall, setAusfall ] = useState( '' );
		if ( meta.ekg_ct_id ) {
			return null;
		}
		const r = lesen( meta.ekg_serie );
		const speichern = ( neu ) => set( 'ekg_serie' )( schreiben( neu ) );
		const aendern = ( teil ) => speichern( Object.assign( {}, r, teil ) );
		const wt = wochentag( meta.ekg_beginn );
		const tag = parseInt( ( meta.ekg_beginn || '' ).slice( 8, 10 ), 10 ) || 1;
		const m = modus( r );
		const waehlen = ( neu ) => {
			const basis = { UNTIL: r.UNTIL };
			const arten = {
				'': {},
				DAILY: { FREQ: 'DAILY' },
				WEEKLY: { FREQ: 'WEEKLY', BYDAY: wt },
				'monat-tag': { FREQ: 'MONTHLY', BYDAY: Math.min( 4, Math.ceil( tag / 7 ) ) + wt },
				'monat-datum': { FREQ: 'MONTHLY', BYMONTHDAY: String( tag ) },
				YEARLY: { FREQ: 'YEARLY' }
			};
			speichern( neu ? Object.assign( basis, arten[ neu ] ) : {} );
		};
		const tage = ( r.BYDAY || '' ).split( ',' ).filter( Boolean );
		const liste = ( wert ) => ( wert || '' ).split( ',' ).filter( Boolean ).sort();
		const einstufig = tage.length === 1 ? /^(-?\d)([A-Z]{2})$/.exec( tage[ 0 ] ) : null;

		return el( Panel, { name: 'ekg-serie', title: 'Wiederholung' },
			el( SelectControl, { __nextHasNoMarginBottom: true, __next40pxDefaultSize: true, label: 'Termin wiederholt sich', value: m, onChange: waehlen, options: [
				{ value: '', label: 'nicht' }, { value: 'DAILY', label: 'täglich' }, { value: 'WEEKLY', label: 'wöchentlich' },
				{ value: 'monat-tag', label: 'monatlich an einem Wochentag' }, { value: 'monat-datum', label: 'monatlich am selben Datum' }, { value: 'YEARLY', label: 'jährlich' } ] } ),
			m && el( Fragment, {},
				el( 'div', { style: { height: 12 } } ),
				el( Feld, { label: { DAILY: 'Alle … Tage', WEEKLY: 'Alle … Wochen', YEARLY: 'Alle … Jahre' }[ m ] || 'Alle … Monate', type: 'number', min: 1, value: r.INTERVAL || '1', onChange: ( v ) => aendern( { INTERVAL: String( Math.max( 1, parseInt( v, 10 ) || 1 ) ) } ) } ),
				'WEEKLY' === m && el( 'fieldset', { style: { marginBottom: 12 } }, el( 'legend', {}, 'An diesen Tagen' ),
					el( 'div', { style: { display: 'grid', gridTemplateColumns: 'repeat(4, 1fr)', gap: 6, marginTop: 6 } }, TAGE.map( ( [ k, name ] ) => el( CheckboxControl, { key: k, __nextHasNoMarginBottom: true, label: name, checked: tage.includes( k ), onChange: ( an ) => {
						const neu = TAGE.map( ( t ) => t[ 0 ] ).filter( ( t ) => ( t === k ? an : tage.includes( t ) ) );
						aendern( { BYDAY: neu.join( ',' ) || wt } );
					} } ) ) ) ),
				'monat-tag' === m && einstufig && el( 'div', { style: { display: 'grid', gridTemplateColumns: '1fr 1fr', gap: 8, marginBottom: 12 } },
					el( SelectControl, { __nextHasNoMarginBottom: true, __next40pxDefaultSize: true, label: 'Der wievielte', value: einstufig[ 1 ], onChange: ( v ) => aendern( { BYDAY: v + einstufig[ 2 ] } ), options: [ [ '1', 'erste' ], [ '2', 'zweite' ], [ '3', 'dritte' ], [ '4', 'vierte' ], [ '-1', 'letzte' ] ].map( ( [ value, label ] ) => ( { value, label } ) ) } ),
					el( SelectControl, { __nextHasNoMarginBottom: true, __next40pxDefaultSize: true, label: 'Wochentag', value: einstufig[ 2 ], onChange: ( v ) => aendern( { BYDAY: einstufig[ 1 ] + v } ), options: TAGE.map( ( [ value, label ] ) => ( { value, label } ) ) } ) ),
				el( Feld, { label: 'Letzter Tag (leer = ohne Ende)', type: 'date', value: r.UNTIL ? r.UNTIL.replace( /^(\d{4})(\d{2})(\d{2}).*/, '$1-$2-$3' ) : '', onChange: ( v ) => aendern( { UNTIL: v.replace( /-/g, '' ), COUNT: '' } ) } ),
				el( 'div', { style: { display: 'flex', gap: 8, alignItems: 'flex-end' } },
					el( TextControl, { __nextHasNoMarginBottom: true, __next40pxDefaultSize: true, label: 'Fällt aus am', type: 'date', value: ausfall, onChange: setAusfall } ),
					el( Button, { variant: 'secondary', __next40pxDefaultSize: true, disabled: ! ausfall, onClick: () => { set( 'ekg_serie_ausfall' )( [ ...new Set( liste( meta.ekg_serie_ausfall ).concat( ausfall ) ) ].sort().join( ',' ) ); setAusfall( '' ); } }, 'Eintragen' ) ),
				el( 'ul', {}, liste( meta.ekg_serie_ausfall ).map( ( t ) => el( 'li', { key: t }, t.split( '-' ).reverse().join( '.' ) + ' ', el( Button, { variant: 'link', isDestructive: true, onClick: () => set( 'ekg_serie_ausfall' )( liste( meta.ekg_serie_ausfall ).filter( ( x ) => x !== t ).join( ',' ) ) }, 'entfernen' ) ) ) )
			)
		);
	}

	/* ---------- Raum: Auswahl und darunter gleich die Prüfung. Der eigene Kasten „Räume“ von WordPress entfällt dafür. ---------- */
	const Raumwahl = wp.editor.PostTaxonomiesHierarchicalTermSelector;
	function Raum() {
		const [ meta, set ] = useMeta();
		const { id, raeume } = useSelect( ( s ) => ( { id: s( 'core/editor' ).getCurrentPostId(), raeume: s( 'core/editor' ).getEditedPostAttribute( 'raum' ) || [] } ), [] );
		const [ erg, setErg ] = useState( null );
		const [ laeuft, setLaeuft ] = useState( false );
		const { removeEditorPanel } = useDispatch( 'core/editor' );
		useEffect( () => { removeEditorPanel( 'taxonomy-panel-raum' ); }, [] );
		const schluessel = JSON.stringify( [ raeume, meta.ekg_beginn, meta.ekg_ende, meta.ekg_serie, meta.ekg_serie_ausfall, meta.ekg_serie_zusatz, meta.ekg_ct_buchungen ] );
		useEffect( () => {
			if ( ! meta.ekg_beginn ) {
				setErg( null );
				return;
			}
			let aktuell = true;
			const uhr = setTimeout( () => {
				setLaeuft( true );
				wp.apiFetch( { path: '/ekg/v1/raumpruefung', method: 'POST', data: { post: id, raeume, beginn: meta.ekg_beginn, ende: meta.ekg_ende || '', serie: meta.ekg_serie || '', ausfall: meta.ekg_serie_ausfall || '', zusatz: meta.ekg_serie_zusatz || '' } } )
					.then( ( e ) => aktuell && setErg( e ), () => aktuell && setErg( { fehler: true } ) )
					.finally( () => aktuell && setLaeuft( false ) );
			}, 700 );
			return () => { aktuell = false; clearTimeout( uhr ); };
		}, [ schluessel ] );

		const zugeordnet = ( meta.ekg_ct_buchungen || '' ).split( ',' ).filter( Boolean );
		const liste = ( eintraege ) => el( 'ul', { style: { margin: '6px 0 0 16px', listStyle: 'disc' } }, eintraege.map( ( k, i ) => el( 'li', { key: i }, k.url ? el( 'a', { href: k.url, target: '_blank', rel: 'noreferrer' }, k.text ) : k.text,
			k.buchung && el( Fragment, {}, ' ', el( Button, { variant: 'link', onClick: () => set( 'ekg_ct_buchungen' )( [ ...new Set( zugeordnet.concat( String( k.buchung ) ) ) ].join( ',' ) ) }, 'Das ist unsere Buchung' ) ) ) ) );

		return el( Panel, { name: 'ekg-raum', title: 'Raum und Raumprüfung' },
			el( 'div', { style: { marginBottom: 12 } }, el( Raumwahl, { slug: 'raum' } ) ),
			! meta.ekg_beginn && el( 'p', {}, 'Sobald Beginn und Raum gewählt sind, steht hier, ob der Raum frei ist.' ),
			laeuft && el( Spinner ),
			erg && erg.fehler && el( Notice, { status: 'warning', isDismissible: false }, 'Die Prüfung ist gerade nicht möglich. Speichern geht trotzdem.' ),
			erg && ! erg.fehler && el( Fragment, {},
				erg.serie && el( Klein, {}, 'Findet ' + erg.serie + ' statt. Nächste Termine: ' + erg.naechste.join( ' · ' ) ),
				! raeume.length && el( 'p', {}, 'Kein Raum gewählt, daher keine Prüfung.' ),
				raeume.length > 0 && ( erg.konflikte.length
					? el( Notice, { status: 'warning', isDismissible: false }, el( 'strong', {}, 'Auf der Website schon belegt:' ), liste( erg.konflikte ) )
					: el( Notice, { status: 'success', isDismissible: false }, 'Kein anderer Termin der Website in diesem Raum.' ) ),
				raeume.length > 0 && erg.quellen.map( ( q, i ) => el( 'div', { key: i, style: { marginTop: 8 } }, el( Notice, { status: q.status, isDismissible: false }, el( 'strong', {}, q.titel ), q.konflikte && q.konflikte.length > 0 && liste( q.konflikte ),
					q.link && el( 'p', {}, el( 'a', { href: q.link, target: '_blank', rel: 'noreferrer' }, q.linktext ) ), q.angaben && el( 'p', { style: { fontSize: 12 } }, q.angaben ) ) ) )
			)
		);
	}

	wp.plugins.registerPlugin( 'ekg-termin', { render: () => el( Fragment, {}, el( Termin ), el( Serie ), el( Raum ), el( Gottesdienst ) ) } );
}( window.wp ) );
