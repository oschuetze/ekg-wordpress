/**
 * Datums- und Zeitfelder in der Verwaltung immer deutsch: TT.MM.JJJJ und 24 Stunden.
 * Felder des Browsers (type="date", "time", "datetime-local", "month") richten sich nach dessen Sprache, nicht nach WordPress.
 * Das ursprüngliche Feld bleibt unsichtbar bestehen und behält Name, Wert und Format. Formulare und Editor merken von der Anzeige nichts.
 */
( function () {
	const ARTEN = 'input[type="date"],input[type="time"],input[type="datetime-local"],input[type="month"]';
	const MONATE = [ 'Januar', 'Februar', 'März', 'April', 'Mai', 'Juni', 'Juli', 'August', 'September', 'Oktober', 'November', 'Dezember' ];
	const TAGE = [ 'Montag', 'Dienstag', 'Mittwoch', 'Donnerstag', 'Freitag', 'Samstag', 'Sonntag' ];
	const nativ = Object.getOwnPropertyDescriptor( HTMLInputElement.prototype, 'value' );
	const zwei = ( n ) => String( n ).padStart( 2, '0' );
	const iso = ( d ) => String( d.getFullYear() ).padStart( 4, '0' ) + '-' + zwei( d.getMonth() + 1 ) + '-' + zwei( d.getDate() );
	const deutsch = ( t ) => t.split( '-' ).reverse().join( '.' );
	const vonIso = ( t ) => new Date( +t.slice( 0, 4 ), +t.slice( 5, 7 ) - 1, +t.slice( 8, 10 ) );
	let nr = 0;

	/** „1.2.27“ oder „01.02.2027“ wird 2027-02-01, Ungültiges null. */
	function lesen( text ) {
		const m = /^\s*(\d{1,2})\.\s*(\d{1,2})\.\s*(\d{4}|\d{2})\s*$/.exec( text );
		if ( ! m ) {
			return null;
		}
		const jahr = m[ 3 ].length === 2 ? 2000 + +m[ 3 ] : +m[ 3 ];
		const d = new Date( jahr, +m[ 2 ] - 1, +m[ 1 ] );
		return jahr >= 1000 && d.getMonth() === +m[ 2 ] - 1 && d.getDate() === +m[ 1 ] ? iso( d ) : null;
	}

	function bau( art, eigenschaften, ...kinder ) {
		const e = Object.assign( document.createElement( art ), eigenschaften );
		e.append( ...kinder );
		return e;
	}

	/** Kalender zum Aufklappen. waehlen( 'JJJJ-MM-TT' ) übernimmt den Tag. */
	function kalender( knopf, aktuell, grenzen, waehlen ) {
		const kasten = bau( 'div', { className: 'ekg-datum-kalender', popover: 'auto' } );
		kasten.setAttribute( 'role', 'dialog' );
		kasten.setAttribute( 'aria-label', 'Datum wählen' );
		let tag;
		const schieben = ( monate ) => {
			const ziel = new Date( tag.getFullYear(), tag.getMonth() + monate, 1 );
			ziel.setDate( Math.min( tag.getDate(), new Date( ziel.getFullYear(), ziel.getMonth() + 1, 0 ).getDate() ) );
			tag = ziel;
		};
		const nehmen = ( t ) => {
			kasten.hidePopover();
			waehlen( t );
			knopf.focus();
		};
		const zeichnen = ( fokus ) => {
			const [ min, max ] = grenzen(), gewaehlt = aktuell(), heute = iso( new Date() );
			const blaettern = ( zeichen, name, monate ) => {
				const b = bau( 'button', { type: 'button', textContent: zeichen, title: name } );
				b.setAttribute( 'aria-label', name );
				b.addEventListener( 'click', () => {
					schieben( monate );
					zeichnen();
					kasten.querySelector( `[aria-label="${ name }"]` ).focus();
				} );
				return b;
			};
			const titel = bau( 'strong', { textContent: MONATE[ tag.getMonth() ] + ' ' + tag.getFullYear() } );
			titel.setAttribute( 'aria-live', 'polite' );
			const kopf = bau( 'div', { className: 'ekg-datum-kopf' }, blaettern( '«', 'Ein Jahr zurück', -12 ), blaettern( '‹', 'Voriger Monat', -1 ), titel, blaettern( '›', 'Nächster Monat', 1 ), blaettern( '»', 'Ein Jahr vor', 12 ) );
			const gitter = bau( 'div', { className: 'ekg-datum-tage' }, ...TAGE.map( ( t ) => {
				const s = bau( 'span', { textContent: t.slice( 0, 2 ) } );
				s.setAttribute( 'aria-hidden', 'true' );
				return s;
			} ) );
			const d = new Date( tag.getFullYear(), tag.getMonth(), 1 );
			const luecke = ( d.getDay() + 6 ) % 7;
			for ( ; d.getMonth() === tag.getMonth(); d.setDate( d.getDate() + 1 ) ) {
				const t = iso( d );
				const b = bau( 'button', { type: 'button', textContent: d.getDate(), disabled: !! ( ( min && t < min ) || ( max && t > max ) ), tabIndex: d.getDate() === tag.getDate() ? 0 : -1 } );
				b.dataset.tag = t;
				b.setAttribute( 'aria-label', TAGE[ ( d.getDay() + 6 ) % 7 ] + ', ' + d.getDate() + '. ' + MONATE[ d.getMonth() ] + ' ' + d.getFullYear() );
				b.setAttribute( 'aria-pressed', String( t === gewaehlt ) );
				if ( t === heute ) {
					b.setAttribute( 'aria-current', 'date' );
				}
				if ( d.getDate() === 1 ) {
					b.style.gridColumnStart = luecke + 1;
				}
				b.addEventListener( 'click', () => nehmen( t ) );
				gitter.append( b );
			}
			const h = bau( 'button', { type: 'button', textContent: 'Heute', disabled: !! ( ( min && heute < min ) || ( max && heute > max ) ) } );
			h.addEventListener( 'click', () => nehmen( heute ) );
			const l = bau( 'button', { type: 'button', textContent: 'Leeren' } );
			l.addEventListener( 'click', () => nehmen( '' ) );
			kasten.replaceChildren( kopf, gitter, bau( 'div', { className: 'ekg-datum-fuss' }, l, h ) );
			if ( fokus ) {
				gitter.querySelector( '[tabindex="0"]' ).focus();
			}
		};
		kasten.addEventListener( 'keydown', ( e ) => {
			if ( 'Escape' === e.key ) {   // sonst schließt sich auch ein Dialog von WordPress darunter
				e.preventDefault();
				e.stopPropagation();
				kasten.hidePopover();
				knopf.focus();
				return;
			}
			const weg = { ArrowLeft: -1, ArrowRight: 1, ArrowUp: -7, ArrowDown: 7 }[ e.key ];
			if ( ! e.target.dataset.tag || ( ! weg && ! /^Page(Up|Down)$/.test( e.key ) ) ) {
				return;
			}
			e.preventDefault();
			tag = vonIso( e.target.dataset.tag );
			if ( weg ) {
				tag.setDate( tag.getDate() + weg );
			} else {
				schieben( 'PageUp' === e.key ? -1 : 1 );
			}
			zeichnen( true );
		} );
		// Der Klick auf den Knopf schließt einen offenen Kalender schon vor „click“. Ohne diesen Merker ginge er sofort wieder auf.
		let warOffen = false;
		knopf.addEventListener( 'pointerdown', () => { warOffen = kasten.matches( ':popover-open' ); } );
		knopf.addEventListener( 'click', () => {
			if ( warOffen ) {
				warOffen = false;
				return;
			}
			tag = vonIso( aktuell() || iso( new Date() ) );
			kasten.showPopover();
			zeichnen( true );
			const k = knopf.getBoundingClientRect(), b = kasten.offsetWidth, h = kasten.offsetHeight;
			kasten.style.left = Math.max( 8, Math.min( k.right - b, innerWidth - b - 8 ) ) + 'px';
			kasten.style.top = Math.max( 8, k.bottom + 4 + h > innerHeight ? k.top - h - 4 : k.bottom + 4 ) + 'px';
		} );
		return kasten;
	}

	function umbauen( feld ) {
		if ( feld.dataset.ekgDatum ) {
			return;
		}
		feld.dataset.ekgDatum = '1';
		const art = feld.type, mitTag = 'date' === art || 'datetime-local' === art, mitZeit = 'time' === art || 'datetime-local' === art;
		const id = 'ekg-datum-' + ( ++nr ), pflicht = feld.required;
		const name = feld.getAttribute( 'aria-label' ) || [ ...( feld.labels || [] ) ].map( ( l ) => l.textContent.trim() ).join( ' ' );
		const huelle = bau( 'span', { className: 'ekg-datum' } );
		const hinweis = bau( 'span', { className: 'ekg-datum-hinweis', id: id + '-hinweis' } );
		hinweis.setAttribute( 'role', 'status' );
		let tag, knopf, stunde, minute, monat, jahr, selbst = false;

		const liste = ( text, werte ) => {
			const s = bau( 'select', {}, ...werte.map( ( [ w, t ] ) => new Option( t, w ) ) );
			s.setAttribute( 'aria-label', ( name ? name + ': ' : '' ) + text );
			return s;
		};
		const setzen = ( s, w ) => {
			// Eine Minute außerhalb der Fünferschritte bleibt erhalten.
			if ( w && ! [ ...s.options ].some( ( o ) => o.value === w ) ) {
				s.add( new Option( w, w ), [ ...s.options ].findIndex( ( o ) => o.value > w ) );
			}
			s.value = w;
		};
		const wert = () => nativ.get.call( feld );

		if ( mitTag ) {
			tag = bau( 'input', { type: 'text', id, className: 'ekg-datum-text', placeholder: 'TT.MM.JJJJ', inputMode: 'text', autocomplete: 'off', maxLength: 12, required: pflicht } );
			knopf = bau( 'button', { type: 'button', className: 'ekg-datum-knopf', title: 'Kalender öffnen' } );
			knopf.setAttribute( 'aria-label', ( name ? name + ': ' : '' ) + 'Kalender öffnen' );
			knopf.innerHTML = '<svg viewBox="0 0 24 24" width="20" height="20" aria-hidden="true"><path fill="none" stroke="currentColor" stroke-width="1.6" d="M4.5 6.5h15v13h-15zM4.5 10.5h15M8.5 3.5v4M15.5 3.5v4"/></svg>';
			const grenzen = () => [ feld.min.slice( 0, 10 ), feld.max.slice( 0, 10 ) ];
			huelle.append( bau( 'span', { className: 'ekg-datum-tag' }, tag, knopf, kalender( knopf, () => lesen( tag.value ), grenzen, ( t ) => {
				tag.value = t ? deutsch( t ) : '';
				uebernehmen( true );
			} ) ) );
		}
		if ( mitZeit ) {
			stunde = liste( 'Stunde', [ [ '', '--' ], ...Array.from( { length: 24 }, ( x, i ) => [ zwei( i ), zwei( i ) ] ) ] );
			minute = liste( 'Minute', [ [ '', '--' ], ...Array.from( { length: 12 }, ( x, i ) => [ zwei( i * 5 ), zwei( i * 5 ) ] ) ] );
			huelle.append( bau( 'span', { className: 'ekg-datum-zeit' }, stunde, ':', minute ) );
			stunde.required = pflicht;
		}
		if ( 'month' === art ) {
			monat = liste( 'Monat', [ [ '', 'Monat' ], ...MONATE.map( ( m, i ) => [ zwei( i + 1 ), m ] ) ] );
			jahr = bau( 'input', { type: 'text', className: 'ekg-datum-jahr', placeholder: 'JJJJ', inputMode: 'numeric', maxLength: 4, required: pflicht } );
			jahr.setAttribute( 'aria-label', ( name ? name + ': ' : '' ) + 'Jahr' );
			monat.required = pflicht;
			huelle.append( bau( 'span', { className: 'ekg-datum-zeit' }, monat, jahr ) );
		}
		huelle.append( hinweis );
		const felder = [ tag, stunde, minute, monat, jahr ].filter( Boolean ), erstes = felder[ 0 ];
		erstes.id = id;
		felder.forEach( ( f ) => f.setAttribute( 'aria-describedby', [ feld.getAttribute( 'aria-describedby' ), hinweis.id ].filter( Boolean ).join( ' ' ) ) );
		if ( feld.hasAttribute( 'aria-label' ) && tag ) {
			tag.setAttribute( 'aria-label', name );
		}

		/** Zeigt den Wert des ursprünglichen Felds. Was jemand gerade tippt, bleibt stehen. */
		const zeigen = () => {
			const w = wert();
			if ( mitTag ) {
				const t = w.slice( 0, 10 );
				if ( lesen( tag.value ) !== ( t || null ) ) {
					tag.value = t ? deutsch( t ) : '';
				}
			}
			if ( mitZeit ) {
				const z = 'time' === art ? w : w.slice( 11 );
				setzen( stunde, z.slice( 0, 2 ) );
				setzen( minute, z.slice( 3, 5 ) );
			}
			if ( monat ) {
				monat.value = w.slice( 5, 7 );
				jahr.value = w.slice( 0, 4 );
			}
			melden( '' );
		};
		const melden = ( text, wo = erstes ) => {
			felder.forEach( ( f ) => {
				f.setCustomValidity( f === wo ? text : '' );
				f.toggleAttribute( 'aria-invalid', !! text && f === wo );
			} );
			hinweis.textContent = text;
		};
		const schreiben = ( w ) => {
			if ( w === wert() ) {
				return;
			}
			selbst = true;
			nativ.set.call( feld, w );   // am Merker von React vorbei, sonst bemerkt der Editor die Änderung nicht
			feld.dispatchEvent( new Event( 'input', { bubbles: true } ) );
			feld.dispatchEvent( new Event( 'change', { bubbles: true } ) );
			selbst = false;
		};
		/** fertig: Das Feld wurde verlassen oder ausgewählt. Beim Tippen kommt noch keine Meldung. */
		const uebernehmen = ( fertig ) => {
			let w = '';
			if ( mitTag ) {
				const text = tag.value.trim(), t = lesen( text );
				if ( text && ( ! t || ( ! fertig && ! /\d{4}$/.test( text ) ) ) ) {
					if ( fertig ) {
						melden( 'Bitte als TT.MM.JJJJ schreiben, zum Beispiel 24.12.2026.' );
					}
					return;
				}
				if ( t && fertig ) {
					tag.value = deutsch( t );
				}
				w = t || '';
			}
			if ( mitZeit ) {
				if ( mitTag && ! w && fertig ) {
					stunde.value = minute.value = '';
				}
				if ( ! stunde.value ) {
					minute.value = '';
				} else if ( ! minute.value ) {
					minute.value = '00';
				}
				const z = stunde.value && stunde.value + ':' + minute.value;
				if ( mitTag && w && ! z ) {
					schreiben( '' );
					melden( 'Bitte noch die Uhrzeit wählen.', stunde );
					return;
				}
				w = mitTag ? w && w + 'T' + z : z;
			}
			if ( monat ) {
				const j = /^\d{4}$/.test( jahr.value );
				if ( ( monat.value || jahr.value ) && ! ( monat.value && j ) ) {
					if ( fertig && monat.value && jahr.value ) {
						melden( 'Bitte das Jahr mit vier Ziffern schreiben.', jahr );
					}
					return;
				}
				w = monat.value && jahr.value + '-' + monat.value;
			}
			schreiben( w );
			const text = ( t ) => deutsch( t.slice( 0, 10 ) ) + ( t.length > 10 ? ', ' + t.slice( 11, 16 ) + ' Uhr' : '' );
			melden( mitTag && w && feld.min && w < feld.min ? 'Frühestens ' + text( feld.min ) + '.' : mitTag && w && feld.max && w > feld.max ? 'Spätestens ' + text( feld.max ) + '.' : '' );
		};
		felder.forEach( ( f ) => {
			f.addEventListener( 'input', ( e ) => { e.stopPropagation(); uebernehmen( 'SELECT' === f.tagName ); } );
			f.addEventListener( 'change', ( e ) => { e.stopPropagation(); uebernehmen( true ); } );
		} );

		// Setzt der Editor oder ein Skript den Wert, zieht die Anzeige nach.
		const vorher = Object.getOwnPropertyDescriptor( feld, 'value' ) || nativ;
		Object.defineProperty( feld, 'value', { configurable: true, enumerable: true, get() { return vorher.get.call( feld ); }, set( w ) {
			vorher.set.call( feld, w );
			if ( ! selbst ) {
				zeigen();
			}
		} } );
		const sperre = () => [ ...felder, knopf ].filter( Boolean ).forEach( ( f ) => { f.disabled = feld.disabled; } );
		new MutationObserver( sperre ).observe( feld, { attributeFilter: [ 'disabled' ] } );
		feld.form?.addEventListener( 'reset', () => setTimeout( zeigen ) );

		const aktiv = document.activeElement === feld;
		[ ...( feld.labels || [] ) ].forEach( ( l ) => { l.htmlFor = id; } );
		feld.required = false;
		feld.readOnly = true;   // schaltet die Prüfung des Browsers für das unsichtbare Feld ab
		feld.classList.add( 'ekg-datum-nativ' );
		feld.focus = () => erstes.focus();
		feld.after( huelle );
		feld.ekgHuelle = huelle;
		zeigen();
		sperre();
		if ( aktiv ) {
			erstes.focus();
		}
	}

	const suchen = ( k ) => {
		if ( k.nodeType === 1 ) {
			if ( k.matches( ARTEN ) ) {
				umbauen( k );
			}
			k.querySelectorAll( ARTEN ).forEach( umbauen );
		}
	};
	const los = () => {
		suchen( document.body );
		new MutationObserver( ( alle ) => alle.forEach( ( a ) => {
			a.addedNodes.forEach( suchen );
			a.removedNodes.forEach( ( k ) => {
				if ( k.ekgHuelle && ! k.isConnected ) {
					k.ekgHuelle.remove();
				}
			} );
		} ) ).observe( document.body, { childList: true, subtree: true } );
	};
	if ( 'loading' === document.readyState ) {
		document.addEventListener( 'DOMContentLoaded', los );
	} else {
		los();
	}
}() );
