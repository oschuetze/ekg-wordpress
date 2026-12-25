/** EKG Push – läuft im Hintergrund des Browsers, zeigt Nachrichten an und öffnet beim Antippen die Seite dazu. */
'use strict';
self.addEventListener( 'install', () => self.skipWaiting() );

self.addEventListener( 'push', ( e ) => {
	let n = {};
	try { n = e.data.json(); } catch ( fehler ) { /* Eine Nachricht ohne lesbaren Inhalt muss der Browser trotzdem anzeigen. */ }
	const angaben = { body: n.text || '', tag: n.marke || 'ekg', renotify: true, lang: 'de', data: { url: n.url || '/' } };
	if ( n.icon ) { angaben.icon = n.icon; }
	if ( n.bild ) { angaben.image = n.bild; }
	e.waitUntil( self.registration.showNotification( n.titel || 'Es gibt etwas Neues', angaben ) );
} );

self.addEventListener( 'notificationclick', ( e ) => {
	e.notification.close();
	const ziel = new URL( e.notification.data?.url || '/', self.location.origin );
	if ( ziel.origin !== self.location.origin ) { return; }
	e.waitUntil( ( async () => {
		const offen = ( await self.clients.matchAll( { type: 'window', includeUncontrolled: true } ) ).find( ( c ) => c.url === ziel.href );
		return offen ? offen.focus() : self.clients.openWindow( ziel.href );
	} )() );
} );

/** Manche Browser geben einem Gerät von Zeit zu Zeit eine neue Adresse. Die Auswahl bleibt dabei erhalten. */
self.addEventListener( 'pushsubscriptionchange', ( e ) => {
	const rest = new URL( new URL( self.location.href ).searchParams.get( 'rest' ), self.location.origin );
	if ( ! e.oldSubscription || rest.origin !== self.location.origin ) { return; }
	const text = ( puffer ) => btoa( String.fromCharCode( ...new Uint8Array( puffer ) ) ).replace( /\+/g, '-' ).replace( /\//g, '_' ).replace( /=+$/, '' );
	e.waitUntil( ( async () => {
		const s = e.newSubscription || await self.registration.pushManager.subscribe( { userVisibleOnly: true, applicationServerKey: e.oldSubscription.options.applicationServerKey } );
		await fetch( rest.href, { method: 'POST', headers: { 'Content-Type': 'application/json' }, credentials: 'omit', body: JSON.stringify( { adresse: s.endpoint, p256dh: text( s.getKey( 'p256dh' ) ), auth: text( s.getKey( 'auth' ) ), bisher: e.oldSubscription.endpoint } ) } );
	} )() );
} );
