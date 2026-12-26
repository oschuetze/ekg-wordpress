/**
 * Auswahlfeld „Alle Formate / Instagram Hochformat / …“ in der Werkzeugleiste der Mediathek
 * und in jedem Bildauswahl-Fenster (auch in der Teilen-Seitenleiste).
 */
( function ( wp, labels ) {
	'use strict';
	if ( ! wp || ! wp.media || ! wp.media.view || ! wp.media.view.AttachmentsBrowser ) {
		return;
	}
	const Filter = wp.media.view.AttachmentFilters.extend( {
		id: 'ekg-format-filter',
		className: 'attachment-filters ekg-format-filter',
		createFilters() {
			const filters = { alle: { text: 'Alle Formate', props: { ekg_format: null }, priority: 1 } };
			Object.keys( labels ).forEach( ( key, i ) => {
				filters[ key ] = { text: labels[ key ], props: { ekg_format: key }, priority: 10 + i };
			} );
			this.filters = filters;
		},
	} );

	const Browser = wp.media.view.AttachmentsBrowser;
	wp.media.view.AttachmentsBrowser = Browser.extend( {
		createToolbar() {
			Browser.prototype.createToolbar.apply( this, arguments );
			// Beim Sortieren einer Galerie gibt es nichts zu filtern.
			if ( ! this.options.search ) {
				return;
			}
			// Auch dort, wo WordPress keinen Typ-Filter zeigt (z. B. Bildauswahl im Block-Editor).
			this.toolbar.set( 'ekgFormatLabel', new wp.media.view.Label( {
				value: 'Nach Format filtern',
				attributes: { for: 'ekg-format-filter' },
				priority: -74,
			} ).render() );
			this.toolbar.set( 'ekgFormat', new Filter( {
				controller: this.controller,
				model: this.collection.props,
				priority: -74,
			} ).render() );
		},
	} );
}( window.wp, window.ekgSocialFormate || {} ) );
