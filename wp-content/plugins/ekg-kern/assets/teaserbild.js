/**
 * Mediathek: Feld „Ausschnitt für Teaser“. Der Knopf öffnet ein Fenster, in dem man einen Rahmen auf dem Bild aufzieht,
 * verschiebt oder an den Ecken ändert. Die Zahlenfelder gehen auch mit der Tastatur. Ohne Build-Schritt.
 * Die Mediathek baut ihre Felder immer wieder neu, deshalb hängt das Fenster am Dokument und nicht am Feld.
 */
( function () {
	'use strict';
	const MIN = 5;   // Prozent, wie in teaserbild.php
	const grenze = ( n, min, max ) => Math.max( min, Math.min( max, n ) );
	const rund = ( n ) => Math.round( n * 100 ) / 100;
	const lesen = ( feld ) => {
		const z = feld.querySelector( '.ekg-teaser-wert' ).value.split( ',' ).map( Number );
		return z.length === 4 ? { x: z[ 0 ], y: z[ 1 ], b: z[ 2 ], h: z[ 3 ] } : null;
	};

	/** Zeigt den Ausschnitt in einem Kasten. Mit festem Seitenverhältnis wird er wie auf der Website mittig gefüllt. */
	function malen( kasten, feld, r, verhaeltnis ) {
		const w = +feld.dataset.breite * r.b / 100, h = +feld.dataset.hoehe * r.h / 100;
		const v = verhaeltnis || w / h;
		const cw = Math.min( w, h * v ), ch = Math.min( h, w / v );
		const b = cw / +feld.dataset.breite, ho = ch / +feld.dataset.hoehe;
		const x = r.x / 100 + ( r.b / 100 - b ) / 2, y = r.y / 100 + ( r.h / 100 - ho ) / 2;
		kasten.style.aspectRatio = v;
		kasten.style.backgroundImage = 'url("' + feld.dataset.bild + '")';
		kasten.style.backgroundSize = 100 / b + '% ' + 100 / ho + '%';
		kasten.style.backgroundPosition = ( b < 1 ? x / ( 1 - b ) * 100 : 0 ) + '% ' + ( ho < 1 ? y / ( 1 - ho ) * 100 : 0 ) + '%';
	}

	function feldZeigen( feld ) {
		const r = lesen( feld ), v = feld.querySelector( '.ekg-teaser-vorschau' );
		v.hidden = feld.querySelector( '.ekg-teaser-weg' ).hidden = ! r;
		feld.querySelector( '.ekg-teaser-waehlen' ).textContent = r ? 'Ausschnitt ändern' : 'Ausschnitt wählen';
		if ( r ) {
			malen( v, feld, r );
		}
	}

	function speichern( feld, wert ) {
		const eingabe = feld.querySelector( '.ekg-teaser-wert' );
		eingabe.value = wert;
		feld.querySelector( '.ekg-teaser-alt' ).value = '-';   // ab jetzt gilt der neue Wert, auch ein leerer
		feldZeigen( feld );
		eingabe.dispatchEvent( new Event( 'change', { bubbles: true } ) );   // darauf speichert die Mediathek
	}

	function oeffnen( feld ) {
		const name = feld.querySelector( '.ekg-teaser-wert' ).name;
		const d = document.createElement( 'dialog' );
		d.className = 'ekg-teaser-fenster';
		d.setAttribute( 'aria-labelledby', 'ekg-teaser-titel' );
		d.innerHTML = '<h2 id="ekg-teaser-titel" tabindex="-1" autofocus>Ausschnitt für Teaser</h2>'
			+ '<p>Ziehen Sie auf dem Bild einen Rahmen auf. Sie können ihn verschieben und an den Ecken ändern.</p>'
			+ '<div class="ekg-teaser-spalten"><div class="ekg-teaser-flaeche"><img alt="" draggable="false"><div class="ekg-teaser-rahmen">'
			+ [ 'lo', 'ro', 'lu', 'ru' ].map( ( e ) => '<i data-ecke="' + e + '"></i>' ).join( '' ) + '</div></div>'
			+ '<div class="ekg-teaser-seite"><p class="ekg-teaser-ueber">So sieht es unter „Aktuelles“ aus</p><div class="ekg-teaser-proben" aria-hidden="true">'
			+ '<span><b data-v="1.5"></b>Große Kachel</span><span><b data-v="1.3333"></b>Kleine Kachel</span><span><b data-v="1"></b>Neben Text</span></div>'
			+ '<p class="ekg-teaser-hinweis">Je nach Bildschirm und Stelle auf der Website wird am Rand etwas mehr oder weniger abgeschnitten. Das Wichtigste gehört in die Mitte des Rahmens.</p>'
			+ '<p class="ekg-teaser-klein" role="status"></p>'
			+ '<div class="ekg-teaser-zahlen">' + [ [ 'x', 'Von links' ], [ 'y', 'Von oben' ], [ 'b', 'Breite' ], [ 'h', 'Höhe' ] ].map( ( z ) => '<label>' + z[ 1 ] + ' <span><input type="number" min="' + ( 'xy'.includes( z[ 0 ] ) ? 0 : MIN ) + '" max="100" step="1" data-teil="' + z[ 0 ] + '"> %</span></label>' ).join( '' ) + '</div></div></div>'
			+ '<div class="ekg-teaser-knoepfe"><button type="button" class="button button-primary" data-tun="ja">Ausschnitt übernehmen</button> <button type="button" class="button" data-tun="nein">Abbrechen</button></div>';
		const flaeche = d.querySelector( '.ekg-teaser-flaeche' ), rahmen = d.querySelector( '.ekg-teaser-rahmen' );
		flaeche.style.setProperty( '--v', +feld.dataset.breite / +feld.dataset.hoehe );
		d.querySelector( 'img' ).src = feld.dataset.bild;
		let r = lesen( feld ) || { x: 10, y: 10, b: 80, h: 80 }, zug = null;

		function zeigen( ausser ) {
			rahmen.style.cssText = 'left:' + r.x + '%;top:' + r.y + '%;width:' + r.b + '%;height:' + r.h + '%';
			d.querySelectorAll( '[data-teil]' ).forEach( ( i ) => {
				if ( i !== ausser ) {
					i.value = Math.round( r[ i.dataset.teil ] );
				}
			} );
			d.querySelectorAll( '[data-v]' ).forEach( ( k ) => malen( k, feld, r, +k.dataset.v ) );
			const px = Math.round( +feld.dataset.breite * r.b / 100 );
			const text = px < 500 ? 'Der Ausschnitt ist nur ' + px + ' Pixel breit und kann unscharf wirken.' : '';
			const klein = d.querySelector( '.ekg-teaser-klein' );
			if ( klein.textContent !== text ) {
				klein.textContent = text;
			}
		}
		const ort = ( e ) => {
			const f = flaeche.getBoundingClientRect();
			return { x: grenze( ( e.clientX - f.left ) / f.width * 100, 0, 100 ), y: grenze( ( e.clientY - f.top ) / f.height * 100, 0, 100 ) };
		};
		flaeche.addEventListener( 'pointerdown', ( e ) => {
			if ( e.button || zug ) {
				return;
			}
			e.preventDefault();
			flaeche.setPointerCapture( e.pointerId );
			const p = ort( e ), ecke = e.target.dataset.ecke;
			if ( ecke ) {   // die gegenüberliegende Ecke bleibt fest
				zug = { fest: { x: ecke[ 0 ] === 'l' ? r.x + r.b : r.x, y: ecke[ 1 ] === 'o' ? r.y + r.h : r.y } };
			} else if ( e.target === rahmen ) {
				zug = { von: p, start: r };
			} else {
				zug = { fest: p, neu: true };
			}
			zug.id = e.pointerId;
		} );
		flaeche.addEventListener( 'pointermove', ( e ) => {
			if ( ! zug || zug.id !== e.pointerId ) {
				return;
			}
			const p = ort( e );
			if ( zug.von ) {
				r = Object.assign( {}, zug.start, { x: grenze( zug.start.x + p.x - zug.von.x, 0, 100 - r.b ), y: grenze( zug.start.y + p.y - zug.von.y, 0, 100 - r.h ) } );
			} else if ( ! zug.neu || Math.hypot( p.x - zug.fest.x, p.y - zug.fest.y ) > 2 ) {   // ein bloßer Klick ändert nichts
				zug.neu = false;
				const b = Math.max( MIN, Math.abs( p.x - zug.fest.x ) ), h = Math.max( MIN, Math.abs( p.y - zug.fest.y ) );
				r = { x: grenze( p.x < zug.fest.x ? zug.fest.x - b : zug.fest.x, 0, 100 - b ), y: grenze( p.y < zug.fest.y ? zug.fest.y - h : zug.fest.y, 0, 100 - h ), b, h };
			}
			zeigen();
		} );
		[ 'pointerup', 'pointercancel' ].forEach( ( art ) => flaeche.addEventListener( art, () => {
			zug = null;
		} ) );
		d.addEventListener( 'input', ( e ) => {
			const teil = e.target.dataset.teil;
			if ( ! teil || e.target.value === '' ) {
				return;
			}
			const lage = teil === 'x' || teil === 'y', andere = { x: 'b', b: 'x', y: 'h', h: 'y' }[ teil ];
			r = Object.assign( {}, r, { [ teil ]: grenze( +e.target.value, lage ? 0 : MIN, 100 - r[ andere ] ) } );
			zeigen( e.target );
		} );
		d.addEventListener( 'change', () => zeigen() );
		d.addEventListener( 'click', ( e ) => {
			const tun = e.target.dataset.tun;
			if ( tun ) {
				d.close( tun );
			}
		} );
		d.addEventListener( 'close', () => {
			// Die Mediathek kann das Feld inzwischen neu gebaut haben.
			const jetzt = feld.isConnected ? feld : ( document.querySelector( '.ekg-teaser-wert[name="' + name + '"]' ) || feld ).closest( '.ekg-teaser' );
			d.remove();
			if ( d.returnValue === 'ja' ) {
				speichern( jetzt, [ r.x, r.y, r.b, r.h ].map( rund ).join( ',' ) );
			}
			jetzt.querySelector( '.ekg-teaser-waehlen' ).focus();
		} );
		// Tasten gehören dem Fenster: Escape soll nicht auch das Auswahlfenster dahinter schließen.
		d.addEventListener( 'keydown', ( e ) => e.stopPropagation() );
		document.body.append( d );
		zeigen();
		d.showModal();
	}

	document.addEventListener( 'click', ( e ) => {
		const feld = e.target.closest && e.target.closest( '.ekg-teaser' );
		if ( feld && e.target.closest( '.ekg-teaser-waehlen' ) ) {
			oeffnen( feld );
		} else if ( feld && e.target.closest( '.ekg-teaser-weg' ) ) {
			speichern( feld, '' );
			feld.querySelector( '.ekg-teaser-waehlen' ).focus();
		}
	} );

	// Neu gebaute Felder zeigen ihre kleine Vorschau, sobald sie im Dokument stehen.
	const alle = () => document.querySelectorAll( '.ekg-teaser:not([data-bereit])' ).forEach( ( feld ) => {
		feld.dataset.bereit = '1';
		feldZeigen( feld );
	} );
	new MutationObserver( alle ).observe( document.documentElement, { childList: true, subtree: true } );
	alle();
}() );
