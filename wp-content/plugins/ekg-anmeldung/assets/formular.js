/** Weitere Personen im Anmeldeformular hinzufügen und entfernen. Ohne JavaScript übernimmt das der Server. */
( function () {
	'use strict';
	document.querySelectorAll( '.anmeldeformular' ).forEach( ( form ) => {
		const personen = form.querySelector( '.teilnehmende' );
		const mehr = form.querySelector( '[data-mehr]' );
		const vorlage = form.querySelector( '[data-vorlage]' );
		if ( ! personen || ! mehr || ! vorlage ) {
			return;
		}
		const voll = form.querySelector( '[data-voll]' );
		const max = Number( personen.dataset.max );
		// Bei „Sie und weitere“ ist die anmeldende Person die erste.
		const vorher = personen.querySelector( '[id="anm-p0-name"]' ) ? 0 : 1;
		let naechste = 100;   // Nummern im Formular müssen nur eindeutig sein, der Server zählt selbst
		const liste = () => [ ...personen.querySelectorAll( '[data-person]' ) ];
		const zaehlen = () => {
			const l = liste();
			l.forEach( ( p, i ) => {
				const legende = p.querySelector( '[data-legende]' );
				if ( legende ) {
					legende.textContent = 'Person ' + ( i + 1 + vorher );
				}
				const weg = p.querySelector( '[data-weg]' );
				if ( weg ) {
					weg.hidden = false;
				}
			} );
			mehr.hidden = l.length + vorher >= max;
			voll.hidden = ! mehr.hidden;
		};
		mehr.addEventListener( 'click', ( e ) => {
			e.preventDefault();
			const halter = document.createElement( 'div' );
			halter.innerHTML = vorlage.innerHTML.replaceAll( '__N__', String( naechste++ ) );
			const neu = halter.firstElementChild;
			personen.append( neu );
			zaehlen();
			neu.querySelector( 'input,select,textarea' )?.focus();
		} );
		personen.addEventListener( 'click', ( e ) => {
			const weg = e.target.closest( '[data-weg]' );
			if ( weg ) {
				weg.closest( '[data-person]' ).remove();
				zaehlen();
				( mehr.hidden ? form.querySelector( '#anm-name' ) : mehr ).focus();
			}
		} );
		zaehlen();
	} );
}() );
