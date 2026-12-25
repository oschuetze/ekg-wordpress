/** Macht aus dem Text einer PDF-Seite lesbare Absätze. Läuft im Browser und im Test mit Node. */
( function ( ziel ) {
	'use strict';

	/** Bereinigt einen Absatz: Trennstriche am Zeilenende, Zeilenumbrüche, gesperrte Schrift. */
	function bereinigen( text ) {
		return text
			.replace( /\u00ad/g, '' )
			.replace( /(\p{L})[-\u2010]\s*\n\s*(?=(und|oder|bzw\.?)\s)/gu, '$1- ' )            // „Kinder- und Jugendarbeit“
			.replace( /(\p{L})[-\u2010]\s*\n\s*(?=\p{Ll})/gu, '$1' )                            // „Gemein-\nde“
			.replace( /(\p{L})[-\u2010]\s*\n\s*(?=\p{Lu})/gu, '$1-' )                           // „Baden-\nWürttemberg“
			.replace( /\s+/g, ' ' )
			.replace( /(?<!\S)\p{L}(?: \p{L}){3,}(?!\S)/gu, ( wort ) => wort.replace( / /g, '' ) )   // „H o f f e n“
			.replace( /\s+([,.;:!?])/g, '$1' )
			.trim();
	}

	/** items: Ausgabe von getTextContent() aus PDF.js. Ergebnis: Absätze in der Reihenfolge des Dokuments. */
	function absaetze( items ) {
		const zeilen = [];
		let z = null;
		for ( const t of items ) {
			if ( ! ( 'str' in t ) || ( ! t.str && ! t.hasEOL ) ) {
				continue;
			}
			const x = t.transform[ 4 ], y = t.transform[ 5 ], h = t.height || Math.hypot( t.transform[ 2 ], t.transform[ 3 ] ) || 10;
			if ( t.str.trim() ) {
				if ( ! z || Math.abs( z.y - y ) > z.h * 0.5 || x < z.ende - z.h * 2 ) {
					z = { text: '', x, y, h, ende: x };
					zeilen.push( z );
				} else if ( x - z.ende > z.h * 0.18 && ! /\s$/.test( z.text ) ) {
					z.text += ' ';
				}
				z.text += t.str;
				z.ende = x + t.width;
				z.h = Math.max( z.h, h );
			} else if ( z && t.str && ! /\s$/.test( z.text ) ) {
				z.text += ' ';
			}
		}
		const liste = [];
		zeilen.forEach( ( a, i ) => {
			const v = zeilen[ i - 1 ];
			const abstand = v ? v.y - a.y : 0;
			const neu = ! v || abstand <= 0 || abstand > Math.max( v.h, a.h ) * 1.9 || Math.abs( v.h - a.h ) > 1.5 || Math.abs( v.x - a.x ) > 60;
			neu ? liste.push( a.text ) : ( liste[ liste.length - 1 ] += '\n' + a.text );
		} );
		return liste.map( bereinigen ).filter( Boolean );
	}

	ziel.ekgPdfText = { absaetze, bereinigen };
}( typeof window === 'undefined' ? module.exports : window ) );
