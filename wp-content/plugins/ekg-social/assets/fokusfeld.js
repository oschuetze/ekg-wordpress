/**
 * Mediathek: Feld „Wichtigster Bildbereich“. Klicken oder mit der Maus ziehen setzt den Punkt,
 * die Zahlenfelder gehen auch mit der Tastatur. Ohne Build-Schritt.
 * Die Mediathek baut ihre Felder immer wieder neu, deshalb hängen alle Ereignisse am Dokument.
 */
( function () {
	'use strict';
	const grenze = ( n, max ) => Math.max( 0, Math.min( max, n ) );
	const zahl = ( feld, achse ) => feld.querySelector( '[data-achse="' + achse + '"]' );
	let zieht = null, maus = false, timer = 0, offen = null;

	/** Gleiche Rechnung wie EKG_Social_Images::crop_rect() in PHP. */
	function zeigen( feld ) {
		const w = +feld.dataset.breite, h = +feld.dataset.hoehe;
		const x = grenze( +zahl( feld, 'x' ).value, 100 ) / 100, y = grenze( +zahl( feld, 'y' ).value, 100 ) / 100;
		const punkt = feld.querySelector( '.ekg-fokus-punkt' );
		punkt.style.left = x * 100 + '%';
		punkt.style.top = y * 100 + '%';
		feld.querySelectorAll( '.ekg-fokus-ausschnitt' ).forEach( ( a ) => {
			const r = +a.dataset.verhaeltnis, cw = Math.min( w, h * r ), ch = Math.min( h, w / r );
			const px = w - cw > 0.5 ? grenze( x * w - cw / 2, w - cw ) / ( w - cw ) : 0;
			const py = h - ch > 0.5 ? grenze( y * h - ch / 2, h - ch ) / ( h - ch ) : 0;
			a.style.backgroundPosition = px * 100 + '% ' + py * 100 + '%';
		} );
		// Ab jetzt gilt der angezeigte Wert, auch wenn er wieder dem alten gleicht.
		feld.querySelector( '.ekg-fokus-alt' ).value = '';
	}

	/** Die Mediathek speichert ihre Felder, sobald sich eines ändert. */
	function speichern() {
		clearTimeout( timer );
		if ( offen && offen.isConnected ) {
			offen.querySelector( '.ekg-fokus-alt' ).dispatchEvent( new Event( 'change', { bubbles: true } ) );
		}
		offen = null;
	}
	function spaeter( feld, ms ) {
		clearTimeout( timer );
		offen = feld;
		timer = setTimeout( speichern, ms );
	}

	function setzen( feld, e ) {
		const r = feld.querySelector( '.ekg-fokus-bild' ).getBoundingClientRect();
		zahl( feld, 'x' ).value = Math.round( grenze( ( e.clientX - r.left ) / r.width, 1 ) * 100 );
		zahl( feld, 'y' ).value = Math.round( grenze( ( e.clientY - r.top ) / r.height, 1 ) * 100 );
		zeigen( feld );
	}
	const vonBild = ( e ) => {
		const b = e.target.closest && e.target.closest( '.ekg-fokus-bild' );
		return b && b.closest( '.ekg-fokus' );
	};

	document.addEventListener( 'pointerdown', ( e ) => {
		const feld = vonBild( e );
		maus = e.pointerType === 'mouse';
		// Mit dem Finger zählt nur das Antippen, sonst verschöbe schon das Blättern den Punkt.
		if ( feld && maus && e.button === 0 ) {
			e.preventDefault();
			zieht = feld;
			setzen( feld, e );
		}
	} );
	document.addEventListener( 'pointermove', ( e ) => zieht && setzen( zieht, e ) );
	[ 'pointerup', 'pointercancel' ].forEach( ( art ) => document.addEventListener( art, () => {
		if ( zieht ) {
			offen = zieht;
			zieht = null;
			speichern();
		}
	} ) );
	document.addEventListener( 'click', ( e ) => {
		const feld = vonBild( e );
		if ( feld && ! maus ) {
			setzen( feld, e );
			offen = feld;
			speichern();
		}
	} );

	const vonZahl = ( e ) => e.target.matches && e.target.matches( '.ekg-fokus [data-achse]' ) && e.target.closest( '.ekg-fokus' );
	document.addEventListener( 'input', ( e ) => {
		const feld = vonZahl( e );
		if ( feld ) {
			zeigen( feld );
			spaeter( feld, 600 );
		}
	} );
	// Nicht bei jedem Schritt der Pfeiltasten speichern, sondern gesammelt (siehe oben).
	document.addEventListener( 'change', ( e ) => vonZahl( e ) && e.stopPropagation(), true );
	document.addEventListener( 'focusout', ( e ) => vonZahl( e ) && offen && speichern() );
}() );
