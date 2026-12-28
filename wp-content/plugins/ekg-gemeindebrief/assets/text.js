/** Teilt ein PDF in Abschnitte und macht aus dem Text eines Abschnitts lesbare Absätze. Läuft im Browser und im Test mit Node. */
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

	const linksRechts = ( seite ) => seite.breite > seite.hoehe;
	const mass = ( s ) => Math.round( s.breite / 5 ) + 'x' + Math.round( s.hoehe / 5 );

	/** Anteil der Teile, deren oberste Zeile auf derselben Höhe steht (Kopfzeile mit Seitenzahl). */
	function gleicherKopf( seiten, n ) {
		const koepfe = seiten.flatMap( ( s ) => {
			const quer = linksRechts( s ), teil = ( quer ? s.breite : s.hoehe ) / n, oben = Array( n ).fill( Infinity );
			for ( const t of s.texte ) {
				const k = Math.min( n - 1, Math.max( 0, Math.floor( ( quer ? t.x : t.y - t.h * 0.4 ) / teil ) ) );
				oben[ k ] = Math.min( oben[ k ], quer ? t.y : t.y - k * teil );
			}
			return oben;
		} );
		const meiste = Math.max( ...koepfe.map( ( k ) => koepfe.filter( ( j ) => Math.abs( j - k ) < 2 ).length ) );   // leere Teile: Infinity - Infinity zählt nicht
		return meiste > 1 ? meiste / koepfe.length : 0;
	}

	/** Schätzt, aus wie vielen gleich großen Teilen lange PDF-Seiten bestehen (Faltblatt): Die Schnitte dürfen durch keine Textzeile gehen. */
	function teileSchaetzen( seiten ) {
		const lang = seiten.filter( ( s ) => Math.max( s.breite, s.hoehe ) > 2.2 * Math.min( s.breite, s.hoehe ) );
		if ( ! lang.length || lang.every( ( s ) => ! s.texte.length ) ) {
			return 1;
		}
		const moeglich = [];
		for ( let n = 2; n <= 16; n++ ) {
			const frei = lang.every( ( s ) => {
				const quer = linksRechts( s ), teil = ( quer ? s.breite : s.hoehe ) / n;
				return s.texte.every( ( t ) => {
					const [ von, bis ] = quer ? [ t.x + 1, t.x + t.b - 1 ] : [ t.y - t.h * 0.7, t.y + t.h * 0.1 ];
					return bis <= von || Math.floor( von / teil ) === Math.floor( bis / teil );
				} );
			} );
			const kurz = Math.min( lang[ 0 ].breite, lang[ 0 ].hoehe ), teil = Math.max( lang[ 0 ].breite, lang[ 0 ].hoehe ) / n;
			if ( frei && Math.max( teil / kurz, kurz / teil ) < 3 ) {
				moeglich.push( { n, kopf: gleicherKopf( lang, n ), weg: Math.abs( Math.log( Math.max( teil / kurz, kurz / teil ) / Math.SQRT2 ) ) } );
			}
		}
		// Mehrere Lösungen: Wo die Kopfzeilen übereinstimmen, zählt die feinste Teilung. Sonst die, deren Teile am ehesten wie ein Blatt aussehen.
		const bester = Math.max( 0, ...moeglich.map( ( m ) => m.kopf ) );
		return ( bester >= 0.5 ? moeglich.filter( ( m ) => m.kopf > bester - 0.05 ).at( -1 ) : moeglich.sort( ( p, q ) => p.weg - q.weg )[ 0 ] )?.n ?? 1;
	}

	/** Alle Abschnitte in Lesereihenfolge: [ { seite, x, y, b, h } ]. Geteilt werden nur Seiten im häufigsten Format, ein einzelner Umschlag bleibt ganz. */
	function abschnitte( seiten, teile ) {
		const zahl = {};
		seiten.forEach( ( s ) => ( zahl[ mass( s ) ] = ( zahl[ mass( s ) ] || 0 ) + 1 ) );
		const haeufig = Math.max( ...Object.values( zahl ) );
		return seiten.flatMap( ( s, i ) => {
			const n = zahl[ mass( s ) ] === haeufig ? Math.max( 1, teile ) : 1;
			return Array.from( { length: n }, ( _, k ) => linksRechts( s )
				? { seite: i + 1, x: k * s.breite / n, y: 0, b: s.breite / n, h: s.hoehe }
				: { seite: i + 1, x: 0, y: k * s.hoehe / n, b: s.breite, h: s.hoehe / n } );
		} );
	}

	/** items: Ausgabe von getTextContent() aus PDF.js, matrix: transform der Ansicht mit Maßstab 1. Ergebnis: Textstücke, gemessen von links oben. */
	function texte( items, matrix = [ 1, 0, 0, -1, 0, 0 ] ) {
		const [ a, b, c, d, e, f ] = matrix;
		return items.filter( ( t ) => t.str && t.str.trim() ).map( ( t ) => {
			const px = t.transform[ 4 ], py = t.transform[ 5 ];
			return { str: t.str, x: a * px + c * py + e, y: b * px + d * py + f, b: t.width, h: t.height || Math.hypot( t.transform[ 2 ], t.transform[ 3 ] ) || 10, schrift: t.fontName || '' };
		} );
	}

	const mitte = ( zahlen ) => [ ...zahlen ].sort( ( p, q ) => p - q )[ zahlen.length >> 1 ];

	/** Fasst Textstücke auf gleicher Höhe zu Zeilen zusammen, von oben nach unten. */
	function zeilenAus( stuecke ) {
		const zeilen = [];
		for ( const t of [ ...stuecke ].sort( ( p, q ) => p.y - q.y ) ) {
			const z = zeilen.at( -1 );
			z && Math.abs( z.y - t.y ) <= Math.min( z.h, t.h ) * 0.5 ? ( z.teile.push( t ), z.h = Math.max( z.h, t.h ) ) : zeilen.push( { y: t.y, h: t.h, teile: [ t ] } );
		}
		for ( const z of zeilen ) {
			z.teile.sort( ( p, q ) => p.x - q.x );
			z.x = z.teile[ 0 ].x;
			z.ende = Math.max( ...z.teile.map( ( t ) => t.x + t.b ) );
			z.schriften = new Set( z.teile.map( ( t ) => t.schrift ) );
			z.text = z.teile.reduce( ( text, t, i ) => {
				const v = z.teile[ i - 1 ];
				return text + ( v && t.x - v.x - v.b > z.h * 0.18 && ! /\s$/.test( text ) ? ' ' : '' ) + t.str;
			}, '' );
		}
		return zeilen;
	}

	/** Eine Bildunterschrift neben dem Text: ein, zwei Zeilen in eigener Schrift neben einer langen Spalte. */
	function istBeischrift( stuecke, daneben ) {
		const schriften = new Set( daneben.map( ( t ) => t.schrift ) );
		return zeilenAus( stuecke ).length < 3 && zeilenAus( daneben ).length > 4 && stuecke.every( ( t ) => ! schriften.has( t.schrift ) ) && stuecke.some( ( t ) => /\p{L}{3}/u.test( t.str ) );
	}

	/** Sucht die breiteste senkrechte Lücke, in die keine Zeile hineinragt. Rückgabe: x-Wert oder null. */
	function spaltenluecke( stuecke ) {
		const nachX = [ ...stuecke ].sort( ( p, q ) => p.x - q.x ), h = mitte( stuecke.map( ( t ) => t.h ) );
		let ende = -Infinity, breite = 0, x = null;
		for ( const t of nachX ) {
			if ( ende > -Infinity && t.x - ende > breite ) {
				breite = t.x - ende;
				x = ( t.x + ende ) / 2;
			}
			ende = Math.max( ende, t.x + t.b );
		}
		if ( null === x ) {
			return null;
		}
		const links = stuecke.filter( ( t ) => t.x < x ), rechts = stuecke.filter( ( t ) => t.x > x );
		const schmal = Math.min( zeilenAus( links ).length, zeilenAus( rechts ).length ) >= 3 || istBeischrift( links, rechts ) || istBeischrift( rechts, links );
		return breite > h * ( schmal ? 1 : 2.5 ) ? x : null;   // wenige Zeilen: Die Lücke kann auch nur ein weiter Wortabstand sein.
	}

	/** Zerlegt in Spalten und Blöcke und liefert die Blöcke in Lesereihenfolge. Bildunterschriften neben dem Text kommen nach „beischriften“, sonst rissen sie ihn auseinander. */
	function bloecke( stuecke, beischriften ) {
		if ( ! stuecke.length ) {
			return [];
		}
		const x = spaltenluecke( stuecke );
		if ( null !== x ) {
			const links = stuecke.filter( ( t ) => t.x < x ), rechts = stuecke.filter( ( t ) => t.x > x );
			for ( const [ seite, daneben ] of [ [ links, rechts ], [ rechts, links ] ] ) {
				if ( istBeischrift( seite, daneben ) ) {
					beischriften.push( zeilenAus( seite ) );
					return bloecke( daneben, beischriften );
				}
			}
			return [ ...bloecke( links, beischriften ), ...bloecke( rechts, beischriften ) ];
		}
		// Eine Überschrift über mehreren Spalten verdeckt die Lücke. Dann waagerecht dort teilen, wo die meisten Zeilen in Spalten zerfallen.
		const zeilen = zeilenAus( stuecke );
		let schnitt = 0, meiste = 0;
		for ( let i = 1; i < zeilen.length; i++ ) {
			const punkte = [ zeilen.slice( 0, i ), zeilen.slice( i ) ].reduce( ( summe, z ) => summe + ( z.length > 2 && null !== spaltenluecke( z.flatMap( ( q ) => q.teile ) ) ? z.length : 0 ), 0 );
			if ( punkte > meiste ) {
				meiste = punkte;
				schnitt = i;
			}
		}
		return schnitt ? [ zeilen.slice( 0, schnitt ), zeilen.slice( schnitt ) ].flatMap( ( z ) => bloecke( z.flatMap( ( q ) => q.teile ), beischriften ) ) : [ zeilen ];
	}

	/** Entfernt Kopf- oder Fußzeile, wenn dort eine Seitenzahl allein steht. */
	function ohneSeitenzahl( stuecke, a ) {
		const rand = a.h * 0.05;
		for ( const imRand of [ ( t ) => t.y - t.h * 0.4 < a.y + rand, ( t ) => t.y - t.h * 0.4 > a.y + a.h - rand ] ) {
			if ( stuecke.some( ( t ) => imRand( t ) && /^\s*[-–]?\s*\d{1,3}\s*[-–]?\s*$/.test( t.str ) ) ) {
				stuecke = stuecke.filter( ( t ) => ! imRand( t ) );
			}
		}
		return stuecke;
	}

	/** Absätze eines Abschnitts in Lesereihenfolge: [ { text, titel } ]. Ohne Abschnitt zählt alles. */
	function absaetze( stuecke, abschnitt ) {
		if ( abschnitt ) {
			const { x, y, b, h } = abschnitt;
			stuecke = ohneSeitenzahl( stuecke.filter( ( t ) => t.x + t.b / 2 >= x && t.x + t.b / 2 < x + b && t.y - t.h * 0.4 >= y && t.y - t.h * 0.4 < y + h ), abschnitt );
		}
		const liste = [], beischriften = [], text = bloecke( stuecke, beischriften );
		for ( const zeilen of [ ...text, ...beischriften ] ) {
			const links = Math.min( ...zeilen.map( ( z ) => z.x ) ), rechts = Math.max( ...zeilen.map( ( z ) => z.ende ) );
			const eingerueckt = ( z ) => z.x - links > z.h * 0.8;
			const einzuege = zeilen.filter( eingerueckt ).length <= zeilen.length / 2;   // sonst zentrierter Text
			const abstand = zeilen.length > 1 ? mitte( zeilen.slice( 1 ).map( ( z, i ) => z.y - zeilen[ i ].y ) ) : 0;
			zeilen.forEach( ( z, i ) => {
				const v = i ? zeilen[ i - 1 ] : ( beischriften.includes( zeilen ) ? null : liste.at( -1 )?.letzte );
				const gleich = v && Math.abs( v.h - z.h ) <= 1.5 && [ ...z.schriften ].some( ( s ) => v.schriften.has( s ) );
				const weiter = i
					? gleich && z.y - v.y <= Math.max( abstand * 1.35, z.h * 1.1 ) && ! ( einzuege && eingerueckt( z ) && ! eingerueckt( v ) )
					: gleich && ! eingerueckt( z ) && v.voll && ! /[.!?:…][“”"»«)]*\s*$/.test( v.text );   // Der Satz läuft in der nächsten Spalte weiter.
				z.voll = rechts - z.ende < z.h * 1.5 && zeilen.length > 1;
				if ( weiter ) {
					liste.at( -1 ).zeilen.push( z );
				} else {
					liste.push( { zeilen: [ z ] } );
				}
				liste.at( -1 ).letzte = z;
			} );
		}
		const menge = {};
		stuecke.forEach( ( t ) => ( menge[ t.schrift ] = ( menge[ t.schrift ] || 0 ) + t.str.length ) );
		const grundschrift = Object.keys( menge ).sort( ( p, q ) => menge[ q ] - menge[ p ] )[ 0 ];
		const fertig = liste.map( ( p ) => ( { text: bereinigen( p.zeilen.map( ( z ) => z.text ).join( '\n' ) ), titel: p.zeilen.length <= 3 && p.zeilen.every( ( z ) => ! z.schriften.has( grundschrift ) ) } ) ).filter( ( p ) => p.text );
		// Überschrift ist nur, was am Anfang steht oder groß geschrieben ist. Sonst wären auch Namen unter einem Beitrag welche.
		return fertig.map( ( p, i ) => ( { text: p.text, titel: p.titel && ( ! i || p.text === p.text.toUpperCase() ) && p.text.length <= 90 && /\p{L}/u.test( p.text ) && ! /[.,:;“”"]$/.test( p.text ) && i < fertig.length - 1 && fertig[ i + 1 ].text.length > p.text.length } ) );
	}

	ziel.ekgPdfText = { absaetze, bereinigen, texte, teileSchaetzen, abschnitte };
}( typeof window === 'undefined' ? module.exports : window ) );
