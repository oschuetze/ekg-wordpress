/** EKG Gebetsanliegen – Zählen ohne Neuladen, Link kopieren, Länge des Textes und Push. Alles außer Push geht auch ohne dieses Skript. */
( function () {
	'use strict';

	/* „Ich habe gebetet“ und „Zurücknehmen“ */
	const liste = document.querySelector( '.anliegen' ), ansage = document.querySelector( '.ekg-gebet [data-meldung]' );
	liste?.addEventListener( 'submit', async ( e ) => {
		const formular = e.target.closest( '[data-beten]' );
		if ( ! formular || ! e.submitter ) { return; }
		e.preventDefault();
		const daten = new FormData( formular, e.submitter ), karte = formular.closest( 'li' );
		daten.append( 'ekg_json', '1' );
		formular.querySelector( '.fehler' )?.remove();
		e.submitter.disabled = true;
		let antwort;
		try {
			antwort = await ( await fetch( formular.action, { method: 'POST', body: daten, credentials: 'same-origin' } ) ).json();
		} catch ( fehler ) {
			antwort = { fehler: 'Das hat nicht geklappt. Bitte später noch einmal versuchen.' };
		}
		if ( antwort.fehler ) {
			e.submitter.disabled = false;
			const p = document.createElement( 'p' );
			p.className = 'fehler';
			p.setAttribute( 'role', 'alert' );
			p.textContent = antwort.fehler;
			formular.append( p );
			return;
		}
		const neu = document.createRange().createContextualFragment( antwort.html ).firstElementChild;
		neu.classList.toggle( 'neu-gebetet', 'beten' === e.submitter.value );
		karte.replaceWith( neu );
		neu.querySelector( 'button' ).focus( { preventScroll: true } );
		ansage.textContent = antwort.text;
	} );

	/* Geheimer Link */
	// „neu“ aus der Adresse nehmen: Wer sie als Lesezeichen speichert, soll beim nächsten Besuch nicht „jetzt speichern“ lesen.
	const adresse = new URL( location.href );
	if ( adresse.searchParams.has( 'gebet-anliegen' ) && adresse.searchParams.has( 'neu' ) ) {
		adresse.searchParams.delete( 'neu' );
		history.replaceState( history.state, '', adresse );
	}

	const kopieren = document.querySelector( '[data-kopieren]' );
	if ( kopieren && navigator.clipboard ) {
		kopieren.hidden = false;
		kopieren.addEventListener( 'click', async () => {
			let text = 'Der Link ist kopiert. Bewahren Sie ihn gut auf.';
			try { await navigator.clipboard.writeText( document.querySelector( '[data-link]' ).textContent ); } catch ( e ) { text = 'Das hat nicht geklappt. Bitte markieren und kopieren Sie den Link selbst.'; }
			document.querySelector( '[data-kopiert]' ).textContent = text;
		} );
	}

	/* Höchstlänge passend zur Auswahl */
	const anliegen = document.querySelector( '[data-anliegen]' );
	if ( anliegen ) {
		const feld = anliegen.querySelector( 'textarea' );
		const setzen = () => {
			const n = anliegen.dataset[ anliegen.querySelector( '[name=art]:checked' )?.value ];
			if ( n && feld.value.length <= n ) { feld.maxLength = n; } else { feld.removeAttribute( 'maxlength' ); }   // Zu langer Text bleibt stehen, der Server sagt es.
		};
		anliegen.addEventListener( 'change', setzen );
		setzen();
	}

	/* Push */
	const push = document.querySelector( '[data-push]' ), abo = document.querySelector( '[data-abo]' );
	if ( ! push || ! abo ) { return; }
	const { rest, schluessel, dienst } = push.dataset;
	const eins = ( was ) => abo.querySelector( was );
	const meldung = eins( '[data-push-meldung]' ), aus = eins( '[data-push-aus]' ), knopf = eins( '[type=submit]' ), aufschrift = eins( '[data-push-knopf]' );
	const melden = ( text, schlecht ) => { meldung.textContent = text; meldung.classList.toggle( 'schlecht', !! schlecht ); };
	const anZeigen = ( an ) => { aus.hidden = ! an; aufschrift.textContent = an ? 'Auswahl speichern' : 'Push einschalten'; };
	const fragen = async ( weg, daten ) => {
		const r = await fetch( rest + weg, { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify( daten ), credentials: 'omit' } );
		const antwort = await r.json().catch( () => ( {} ) );
		if ( ! r.ok ) { throw new Error( 'ekg_gebet' === antwort.code ? antwort.message : 'Das hat nicht geklappt. Bitte später noch einmal versuchen.' ); }
		return antwort;
	};
	const bytes = ( text ) => Uint8Array.from( atob( text.replace( /-/g, '+' ).replace( /_/g, '/' ) ), ( z ) => z.charCodeAt( 0 ) );
	const text = ( puffer ) => btoa( String.fromCharCode( ...new Uint8Array( puffer ) ) ).replace( /\+/g, '-' ).replace( /\//g, '_' ).replace( /=+$/, '' );
	const passt = ( s ) => ! s.options?.applicationServerKey || text( s.options.applicationServerKey ) === schluessel;
	const anmeldung = async () => ( await navigator.serviceWorker.getRegistration( dienst ) )?.pushManager.getSubscription();
	const bereit = async () => {
		const r = await navigator.serviceWorker.register( dienst ), w = r.installing || r.waiting;
		if ( ! r.active && w ) {
			await new Promise( ( fertig, fehler ) => w.addEventListener( 'statechange', () => { 'activated' === w.state ? fertig() : 'redundant' === w.state && fehler( new Error( 'Das hat nicht geklappt. Bitte die Seite neu laden.' ) ); } ) );
		}
		return r;
	};
	const tun = async ( fn ) => {
		knopf.disabled = aus.disabled = true;
		melden( 'Einen Moment …' );
		try { await fn(); } catch ( e ) {
			melden( 'AbortError' === e.name ? 'Der Browser erreicht seinen Benachrichtigungsdienst nicht. Manche Browser haben ihn ausgeschaltet, zum Beispiel Brave.' : 'TypeError' === e.name ? 'Keine Verbindung. Bitte später noch einmal versuchen.' : e.message, true );
		}
		knopf.disabled = aus.disabled = false;
	};
	const kann = 'serviceWorker' in navigator && 'PushManager' in window && 'Notification' in window;
	const apple = /iPhone|iPad|iPod/.test( navigator.userAgent ) || ( 'MacIntel' === navigator.platform && navigator.maxTouchPoints > 1 );
	const gesperrt = 'Benachrichtigungen sind für diese Website im Browser gesperrt. Erlauben Sie sie in den Einstellungen der Website, meist über das Zeichen links neben der Adresse.';
	if ( ! kann && ! apple ) { return; }   // Es bleibt die Anmeldung per Mail.
	eins( '[data-weg]' ).hidden = false;

	abo.addEventListener( 'submit', ( e ) => {
		if ( 'push' !== eins( '[name=weg]:checked' ).value ) { return; }
		e.preventDefault();
		if ( ! kann ) { melden( 'Bitte legen Sie die Website zuerst auf den Home-Bildschirm: im Browser auf „Teilen“ tippen, dann „Zum Home-Bildschirm“. Öffnen Sie sie von dort und kommen Sie wieder auf diese Seite.', true ); return; }
		// Die Frage nach der Erlaubnis muss direkt auf den Klick folgen, sonst lehnt Safari sie ab.
		const erlaubnis = Notification.requestPermission();
		tun( async () => {
			const antwort = await erlaubnis;
			if ( 'granted' !== antwort ) { throw new Error( 'denied' === antwort ? gesperrt : 'Ohne Ihre Erlaubnis im Browser geht es nicht. Bitte noch einmal versuchen und „Zulassen“ wählen.' ); }
			const r = await bereit();
			let s = await r.pushManager.getSubscription();
			if ( s && ! passt( s ) ) { await s.unsubscribe(); s = null; }
			const neu = ! s, war = ! aus.hidden;
			s ??= await r.pushManager.subscribe( { userVisibleOnly: true, applicationServerKey: bytes( schluessel ) } );
			try {
				await fragen( '', { adresse: s.endpoint, p256dh: text( s.getKey( 'p256dh' ) ), auth: text( s.getKey( 'auth' ) ), takt: eins( '[name=takt]:checked' ).value } );
			} catch ( fehler ) {
				if ( neu ) { await s.unsubscribe(); }
				throw fehler;
			}
			anZeigen( true );
			melden( war ? 'Gespeichert.' : 'Geschafft. Zur Probe kommt gleich die erste Benachrichtigung.' );
		} );
	} );
	aus.addEventListener( 'click', () => tun( async () => {
		const s = await anmeldung();
		if ( s && ! ( await fragen( '/aus', { adresse: s.endpoint } ) ).behalten ) { await s.unsubscribe(); }
		anZeigen( false );
		melden( 'Ausgeschaltet. Ihre Angaben sind gelöscht.' );
	} ) );
	( async () => {
		if ( ! kann || 'granted' !== Notification.permission ) { return; }
		const s = await anmeldung();
		const stand = s && passt( s ) ? await fragen( '/stand', { adresse: s.endpoint } ) : { an: false };
		if ( ! stand.an ) { return; }
		eins( '[name=weg][value=push]' ).checked = eins( '[name=takt][value=' + stand.takt + ']' ).checked = true;
		anZeigen( true );
		melden( 'Auf diesem Gerät sind die Nachrichten eingeschaltet.' );
	} )().catch( () => {} );
}() );
