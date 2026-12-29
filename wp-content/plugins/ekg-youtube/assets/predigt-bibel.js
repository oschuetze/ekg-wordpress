/** Prüfen einer Predigt: Ändert sich die Bibelstelle, kommen Text von 1912 und Link neu. Eigener Text bleibt stehen. Ohne JavaScript geht das Formular auch. */
( () => {
	const feld = document.getElementById( 'p-bibelfeld' ), stelle = document.getElementById( 'p-stelle' );
	if ( ! feld || ! stelle ) { return; }
	const text = feld.querySelector( 'textarea' ), vor = document.getElementById( 'p-bibel-vor' ), links = document.getElementById( 'p-bibel-links' ), quelle = document.getElementById( 'p-bibel-quelle' );
	const glatt = ( t ) => t.replace( /\s+/g, '' );
	let alt = null, lauf = 0;
	const angabe = () => {
		const t = glatt( text.value );
		quelle.textContent = null === alt ? '' : 'Angabe auf der Website: ' + ( t && t !== glatt( alt ) ? 'Lutherbibel, revidiert 2017, © 2016 Deutsche Bibelgesellschaft, Stuttgart' : ( alt ? 'Lutherbibel 1912' : 'kein Bibeltext' ) );
	};
	const holen = async ( erstes ) => {
		const nr = ++lauf, wert = stelle.value.trim();
		let d = { text: '', links: [] };
		if ( wert ) {
			try {
				const ziel = new URL( feld.dataset.weg );
				ziel.searchParams.set( 'stelle', wert );
				const a = await fetch( ziel, { credentials: 'omit' } );
				if ( ! a.ok ) { return; }
				d = await a.json();
			} catch ( e ) { return; }
		}
		if ( nr !== lauf ) { return; }
		if ( ! erstes ) {
			if ( ! glatt( text.value ) || ( null !== alt && glatt( text.value ) === glatt( alt ) ) ) { text.value = d.text; }
			vor.value = wert;
			links.replaceChildren( ...d.links.flatMap( ( l, i ) => {
				const a = document.createElement( 'a' );
				a.href = l; a.target = '_blank'; a.rel = 'noopener noreferrer';
				a.textContent = 'Lutherbibel 2017 öffnen' + ( d.links.length > 1 ? ` (${ i + 1 }. Stelle)` : '' );
				return i ? [ ' · ', a ] : [ a ];
			} ) );
		}
		alt = d.text;
		angabe();
	};
	stelle.addEventListener( 'change', () => holen( false ) );
	text.addEventListener( 'input', angabe );
	holen( true );
} )();
