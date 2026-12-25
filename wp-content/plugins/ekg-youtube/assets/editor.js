/** EKG YouTube – Schalter „Livestream“ am Gottesdienst. Ohne Build-Schritt. */
( function ( wp ) {
	'use strict';
	const el = wp.element.createElement;
	wp.plugins.registerPlugin( 'ekg-youtube', { render: function () {
		const meta = wp.data.useSelect( ( s ) => s( 'core/editor' ).getEditedPostAttribute( 'meta' ) || {}, [] );
		const { editPost } = wp.data.useDispatch( 'core/editor' );
		return el( wp.editor.PluginDocumentSettingPanel, { name: 'ekg-youtube', title: 'Livestream' }, el( wp.components.ToggleControl, {
			__nextHasNoMarginBottom: true, label: 'Wird live übertragen', checked: !! meta.ekg_livestream, onChange: ( an ) => editPost( { meta: { ekg_livestream: an } } ),
			help: 'Zeigt bis zum Ende des Tages einen Knopf zum Livestream. Danach erscheint das Video, sobald es zugeordnet ist.'
		} ) );
	} } );
}( window.wp ) );
