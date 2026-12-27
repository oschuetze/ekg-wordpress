/* Menü: Untermenüs und Handy-Menü auf- und zuklappen. Ohne JavaScript bleiben alle Hauptpunkte erreichbar. */
document.documentElement.classList.add( 'js' );
( function () {
	const zu = ( ausser ) => document.querySelectorAll( '.aufklappen[aria-expanded=true]' ).forEach( ( k ) => k !== ausser && k.setAttribute( 'aria-expanded', 'false' ) );
	document.addEventListener( 'click', function ( e ) {
		const knopf = e.target.closest( '.aufklappen, .menueknopf' );
		if ( ! knopf ) {
			if ( ! e.target.closest( '.unter' ) ) { zu(); }
			return;
		}
		const offen = 'true' === knopf.getAttribute( 'aria-expanded' );
		if ( knopf.matches( '.aufklappen' ) ) { zu( knopf ); }
		knopf.setAttribute( 'aria-expanded', String( ! offen ) );
	} );
	document.addEventListener( 'keydown', function ( e ) {
		if ( 'Escape' !== e.key ) { return; }
		const knopf = document.querySelector( '.aufklappen[aria-expanded=true]' ) || document.querySelector( '.menueknopf[aria-expanded=true]' );
		if ( knopf ) { knopf.setAttribute( 'aria-expanded', 'false' ); knopf.focus(); }
	} );
	document.addEventListener( 'focusin', function ( e ) {
		if ( ! e.target.closest( '.hauptnav' ) ) { zu(); }
	} );
}() );

/* Einträge pro Seite: Die Auswahl gilt sofort. Wer mit der Tastatur durch die Zahlen geht, bestätigt mit „Anzeigen“, sonst würde schon die erste Zahl die Seite wechseln. */
document.querySelectorAll( '.anzahlwahl' ).forEach( function ( form ) {
	const feld = form.querySelector( 'select' );
	feld.addEventListener( 'keydown', ( e ) => ! [ 'Tab', 'Shift' ].includes( e.key ) && form.classList.add( 'tastatur' ) );
	feld.addEventListener( 'pointerdown', () => form.classList.remove( 'tastatur' ) );
	feld.addEventListener( 'change', () => ! form.classList.contains( 'tastatur' ) && form.submit() );
	// Nach „Zurück“ merkt sich der Browser die letzte Wahl. Das Feld soll zeigen, was die Seite zeigt.
	window.addEventListener( 'pageshow', () => form.reset() );
} );

/* Mitlaufende Menüleiste: Schatten, sobald Inhalt darunter durchläuft. */
( function () {
	const leiste = document.querySelector( '.menueleiste' );
	if ( ! leiste ) { return; }
	const marke = document.createElement( 'div' );
	leiste.before( marke );
	new IntersectionObserver( ( [ m ] ) => leiste.classList.toggle( 'klebt', ! m.isIntersecting && m.boundingClientRect.top < 100 ), { rootMargin: '-' + parseInt( getComputedStyle( leiste ).top || 0, 10 ) + 'px 0px 0px' } ).observe( marke );
}() );
