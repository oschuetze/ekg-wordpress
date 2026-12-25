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
