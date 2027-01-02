/** EKG Kern – Copyright in der Mediathek: Felder ganz oben, Hinweis auf Bildern ohne Angabe. Ohne Build-Schritt. */
( function ( wp ) {
	'use strict';
	const V = wp && wp.media && wp.media.view;
	if ( ! V || ! V.Attachment || ! V.AttachmentsBrowser ) {
		return;
	}

	/** Ändert das Ergebnis einer Vorlage. Das Element <template> lädt dabei keine Bilder. */
	const anpassen = ( ansicht, aendern ) => {
		const original = ansicht.prototype.template;
		ansicht.prototype.template = function ( daten ) {
			const t = document.createElement( 'template' );
			t.innerHTML = original.call( this, daten );
			aendern( t.content, daten );
			return t.innerHTML;
		};
	};

	anpassen( V.Attachment, ( inhalt, daten ) => {
		const bild = inhalt.querySelector( '.attachment-preview' );
		if ( bild && daten.ekgCopyrightFehlt ) {
			const hinweis = document.createElement( 'span' );
			hinweis.className = 'ekg-copyright-fehlt';
			hinweis.textContent = 'Copyright fehlt';
			bild.append( hinweis );
		}
	} );

	/* Mediathek: Die Felder stehen vor Datum, Dateiname und Alternativtext. */
	if ( V.Attachment.Details && V.Attachment.Details.TwoColumn ) {
		anpassen( V.Attachment.Details.TwoColumn, ( inhalt ) => {
			const felder = inhalt.querySelector( '.attachment-compat' );
			const details = inhalt.querySelector( '.attachment-info .details' );
			if ( felder && details ) {
				details.before( felder );
			}
		} );
	}

	/* Auswahlfenster: Die Felder stehen in der rechten Spalte vor den Bilddetails (WordPress gibt diesen den Rang 80). */
	const seitenleiste = V.AttachmentsBrowser.prototype.createSidebar;
	V.AttachmentsBrowser.prototype.createSidebar = function () {
		seitenleiste.apply( this, arguments );
		const leiste = this.sidebar, setzen = leiste.set;
		leiste.set = function ( name, ansicht ) {
			if ( 'compat' === name && ansicht && ansicht.options ) {
				ansicht.options.priority = 75;
			}
			return setzen.apply( this, arguments );
		};
		// Ist schon ein Bild gewählt (Beitragsbild), hat WordPress die Felder eben bereits unten angelegt: noch einmal in der richtigen Reihenfolge.
		if ( leiste.get( 'compat' ) ) {
			this.disposeSingle();
			this.createSingle();
		}
	};
}( window.wp ) );
