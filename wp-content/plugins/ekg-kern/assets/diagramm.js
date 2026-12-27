/** Zeichnet die Diagramme mit Chart.js (MIT-Lizenz, liegt in assets/chartjs). Farben kommen aus dem Theme (--reihe-1 bis --reihe-6). */
window.ekgDiagramme = function ( wurzel ) {
	'use strict';
	wurzel.querySelectorAll( 'canvas[data-diagramm]' ).forEach( function ( canvas ) {
		const roh = canvas.dataset.diagramm;
		if ( canvas.ekgGezeichnet === roh || ! window.Chart ) {
			return;
		}
		canvas.ekgGezeichnet = roh;
		const alt = window.Chart.getChart( canvas );
		if ( alt ) { alt.destroy(); }
		const d = JSON.parse( roh );
		const stil = canvas.ownerDocument.defaultView.getComputedStyle( canvas );
		const farbe = ( name, sonst ) => stil.getPropertyValue( name ).trim() || sonst;
		const reihen = [ '#8d197c', '#cf7c00', '#2a6fb8', '#5f8a1a', '#d4587a', '#5a4fc0' ].map( ( f, i ) => farbe( '--reihe-' + ( i + 1 ), f ) );
		const text = farbe( '--text', '#1b1219' ), grau = farbe( '--grau', '#d8dbde' ), leise = '#6d5f6f', flaeche = farbe( '--weiss', '#fff' );
		const zahl = ( w ) => null === w ? '–' : w.toLocaleString( 'de-DE', { maximumFractionDigits: 2 } ) + ( d.einheit ? '\u00a0' + d.einheit : '' );
		const kreis = 'kreis' === d.art, linie = 'linie' === d.art, quer = 'balken' === d.art;
		const legende = kreis || d.reihen.length > 1;
		const schrift = { family: stil.fontFamily, size: 15 };
		// Bei wenigen Balken steht der Wert direkt daran.
		const werteZeigen = ! kreis && ! linie && d.reihen.length * d.namen.length <= 12;
		const beschriftung = {
			id: 'ekgWerte',
			afterDatasetsDraw( c ) {
				const x = c.ctx;
				x.save();
				x.font = '600 15px ' + stil.fontFamily;
				x.fillStyle = text;
				c.data.datasets.forEach( ( satz, i ) => c.getDatasetMeta( i ).hidden || c.getDatasetMeta( i ).data.forEach( ( b, j ) => {
					const w = satz.data[ j ];
					if ( null === w ) { return; }
					x.textAlign = quer ? ( w < 0 ? 'right' : 'left' ) : 'center';
					x.textBaseline = quer ? 'middle' : ( w < 0 ? 'top' : 'bottom' );
					x.fillText( zahl( w ), b.x + ( quer ? ( w < 0 ? -6 : 6 ) : 0 ), b.y + ( quer ? 0 : ( w < 0 ? 5 : -5 ) ) );
				} ) );
				x.restore();
			}
		};
		const achseWert = { beginAtZero: ! linie, grace: werteZeigen ? '18%' : 0, border: { display: false }, grid: { color: grau }, ticks: { color: leise, font: schrift, maxTicksLimit: 6, callback: ( w ) => zahl( w ) } };
		const achseName = { border: { color: leise }, grid: { display: false }, ticks: { color: text, font: schrift, autoSkip: linie, callback( w ) {
			// Lange Namen umbrechen, sonst bleibt auf dem Handy kein Platz für die Balken.
			const zeilen = [ '' ], breite = quer ? 18 : 14;
			this.getLabelForValue( w ).split( ' ' ).forEach( ( wort ) => ( zeilen.at( -1 ) + ' ' + wort ).trim().length > breite && zeilen.at( -1 ) ? zeilen.push( wort ) : zeilen.push( ( zeilen.pop() + ' ' + wort ).trim() ) );
			return zeilen;
		} } };
		new window.Chart( canvas, {
			type: kreis ? 'doughnut' : linie ? 'line' : 'bar',
			data: {
				// Beim Kreis steht der Wert in der Legende, er lässt sich sonst nur mit der Maus ablesen.
				labels: kreis ? d.namen.map( ( n, j ) => n + ': ' + zahl( d.reihen[ 0 ].werte[ j ] ) ) : d.namen,
				datasets: ( kreis ? d.reihen.slice( 0, 1 ) : d.reihen ).map( ( r, i ) => {
					const f = reihen[ i % 6 ];
					return {
						label: r.name || 'Wert', data: r.werte,
						backgroundColor: kreis ? d.namen.map( ( n, j ) => reihen[ j % 6 ] ) : f,
						borderColor: linie ? f : flaeche, borderWidth: kreis || linie ? 2 : 0,
						pointRadius: 4, pointHoverRadius: 6, pointBackgroundColor: f, pointHitRadius: 16, maxBarThickness: quer ? 34 : 64, categoryPercentage: .75, barPercentage: .9
					};
				} )
			},
			options: {
				responsive: true, maintainAspectRatio: false, locale: 'de-DE', indexAxis: quer ? 'y' : 'x',
				animation: canvas.ownerDocument.defaultView.matchMedia( '(prefers-reduced-motion: reduce)' ).matches ? false : { duration: 500 },
				interaction: { mode: kreis ? 'nearest' : 'index', axis: quer ? 'y' : 'x', intersect: kreis },
				layout: { padding: { top: 6, right: 8 } },
				scales: kreis ? {} : quer ? { x: achseWert, y: achseName } : { x: achseName, y: achseWert },
				plugins: {
					legend: { display: legende, position: 'bottom', labels: { color: text, font: schrift, boxWidth: 14, boxHeight: 14, padding: 16 } },
					tooltip: {
						backgroundColor: farbe( '--tafel', '#2b0a28' ), titleFont: schrift, bodyFont: schrift, padding: 10, cornerRadius: 0,
						callbacks: { title: ( p ) => p.length ? d.namen[ p[ 0 ].dataIndex ] : '', label: ( p ) => {
							const summe = kreis ? p.dataset.data.reduce( ( a, b ) => a + ( b || 0 ), 0 ) : 0;
							return ( ! kreis && d.reihen.length > 1 ? p.dataset.label + ': ' : '' ) + zahl( p.raw ) + ( summe && '%' !== d.einheit ? ' (' + Math.round( p.raw / summe * 100 ) + '\u00a0%)' : '' );
						} }
					}
				}
			},
			plugins: werteZeigen ? [ beschriftung ] : []
		} );
	} );
};
// Die Schrift muss da sein, bevor sie auf die Zeichenfläche kommt.
document.fonts.load( '16px Sarabun' ).catch( () => {} ).then( () => window.ekgDiagramme( document ) );
