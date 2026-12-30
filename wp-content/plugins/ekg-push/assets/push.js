/** EKG Push – Benachrichtigungen auf diesem Gerät ein- und ausschalten. */
( function () {
	'use strict';
	const kasten = document.querySelector( '.ekg-push' );
	if ( ! kasten ) { return; }
	const { rest, schluessel, dienst } = kasten.dataset;
	const eins = ( was ) => kasten.querySelector( was );
	const formular = eins( 'form' ), einKnopf = eins( '[data-ein]' ), ausKnopf = eins( '[data-aus]' ), meldung = eins( '[data-meldung]' );
	const haken = [ ...kasten.querySelectorAll( '[name=bereich]' ) ];

	const zeigen = ( was ) => kasten.querySelectorAll( '[data-zeigen]' ).forEach( ( e ) => { e.hidden = e.dataset.zeigen !== was; } );
	const melden = ( text, schlecht ) => { meldung.textContent = text; meldung.classList.toggle( 'schlecht', !! schlecht ); };
	const fragen = async ( weg, daten ) => {
		const r = await fetch( rest + weg, { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify( daten ), credentials: 'omit' } );
		const antwort = await r.json().catch( () => ( {} ) );
		if ( ! r.ok ) { throw new Error( 'ekg_push' === antwort.code ? antwort.message : 'Das hat nicht geklappt. Bitte später noch einmal versuchen.' ); }
		return antwort;
	};
	const bytes = ( text ) => Uint8Array.from( atob( text.replace( /-/g, '+' ).replace( /_/g, '/' ) ), ( z ) => z.charCodeAt( 0 ) );
	const text = ( puffer ) => btoa( String.fromCharCode( ...new Uint8Array( puffer ) ) ).replace( /\+/g, '-' ).replace( /\//g, '_' ).replace( /=+$/, '' );
	const formularZeigen = ( an ) => {
		eins( '[data-an]' ).hidden = ! an;
		eins( '[data-klein]' ).hidden = an;
		ausKnopf.hidden = ! an;
		einKnopf.textContent = an ? 'Auswahl speichern' : 'Benachrichtigungen einschalten';
		einKnopf.hidden = an && haken.length < 2;
		zeigen( 'formular' );
	};

	/** Service Worker laden und warten, bis er bereit ist. Er nimmt die Nachrichten an, auch wenn die Website geschlossen ist. */
	const bereit = async () => {
		const r = await navigator.serviceWorker.register( dienst );
		const w = r.installing || r.waiting;
		if ( ! r.active && w ) {
			await new Promise( ( fertig, fehler ) => w.addEventListener( 'statechange', () => { 'activated' === w.state ? fertig() : 'redundant' === w.state && fehler( new Error( 'Das hat nicht geklappt. Bitte die Seite neu laden.' ) ); } ) );
		}
		return r;
	};
	const anmeldung = async () => {
		const r = await navigator.serviceWorker.getRegistration( dienst );
		return r ? r.pushManager.getSubscription() : null;
	};
	/** Gehört die Anmeldung noch zum Schlüssel der Website? */
	const passt = ( s ) => ! s.options?.applicationServerKey || text( s.options.applicationServerKey ) === schluessel;

	const tun = async ( fn ) => {
		einKnopf.disabled = ausKnopf.disabled = true;
		melden( 'Einen Moment …' );
		try {
			await fn();
		} catch ( e ) {
			if ( 'denied' === Notification.permission ) { zeigen( 'gesperrt' ); melden( '' ); } else {
				melden( 'AbortError' === e.name ? 'Der Browser erreicht seinen Benachrichtigungsdienst nicht. Manche Browser haben ihn ausgeschaltet, zum Beispiel Brave.' : 'TypeError' === e.name ? 'Keine Verbindung. Bitte später noch einmal versuchen.' : e.message, true );
			}
		}
		einKnopf.disabled = ausKnopf.disabled = false;
	};

	formular.addEventListener( 'submit', ( ereignis ) => {
		ereignis.preventDefault();
		const bereiche = haken.filter( ( h ) => h.checked ).map( ( h ) => h.value );
		if ( ! bereiche.length ) { melden( 'Bitte mindestens einen Bereich wählen.', true ); return; }
		// Die Frage nach der Erlaubnis muss direkt auf den Klick folgen, sonst lehnt Safari sie ab.
		const erlaubnis = Notification.requestPermission();
		tun( async () => {
			const antwort = await erlaubnis;
			if ( 'granted' !== antwort ) {
				if ( 'denied' === antwort ) { zeigen( 'gesperrt' ); melden( '' ); } else { melden( 'Ohne Ihre Erlaubnis im Browser geht es nicht. Bitte noch einmal versuchen und „Zulassen“ wählen.', true ); }
				return;
			}
			const r = await bereit();
			let s = await r.pushManager.getSubscription();
			if ( s && ! passt( s ) ) { await s.unsubscribe(); s = null; }
			const war = ! ausKnopf.hidden;
			const neu = ! s;
			s ??= await r.pushManager.subscribe( { userVisibleOnly: true, applicationServerKey: bytes( schluessel ) } );
			try {
				await fragen( '', { adresse: s.endpoint, p256dh: text( s.getKey( 'p256dh' ) ), auth: text( s.getKey( 'auth' ) ), bereiche } );
			} catch ( e ) {
				if ( neu ) { await s.unsubscribe(); }
				throw e;
			}
			formularZeigen( true );
			melden( war ? 'Gespeichert.' : 'Geschafft. Zur Probe kommt gleich die erste Benachrichtigung.' );
		} );
	} );

	ausKnopf.addEventListener( 'click', () => tun( async () => {
		const s = await anmeldung();
		if ( s ) {
			const antwort = await fragen( '/aus', { adresse: s.endpoint } );
			if ( ! antwort.behalten ) { await s.unsubscribe(); }   // sonst kämen auch Nachrichten anderer Plugins nicht mehr an
		}
		formularZeigen( false );
		melden( 'Ausgeschaltet. Ihre Angaben sind gelöscht.' );
	} ) );

	( async () => {
		const apple = /iPhone|iPad|iPod/.test( navigator.userAgent ) || ( 'MacIntel' === navigator.platform && navigator.maxTouchPoints > 1 );
		if ( ! ( 'serviceWorker' in navigator && 'PushManager' in window && 'Notification' in window ) ) {
			zeigen( apple && ! navigator.standalone ? 'iphone' : 'unmoeglich' );
			return;
		}
		if ( 'denied' === Notification.permission ) { zeigen( 'gesperrt' ); return; }
		try {
			const s = await anmeldung();
			const stand = s && passt( s ) && 'granted' === Notification.permission ? await fragen( '/stand', { adresse: s.endpoint } ) : { an: false };
			if ( stand.an ) { haken.forEach( ( h ) => { h.checked = stand.bereiche.includes( h.value ); } ); }
			formularZeigen( stand.an );
		} catch ( e ) {
			formularZeigen( false );
			melden( 'Der Stand für dieses Gerät ließ sich gerade nicht laden.', true );
		}
	} )();
}() );
