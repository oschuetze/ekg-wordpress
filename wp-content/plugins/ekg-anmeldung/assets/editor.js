/** EKG Anmeldungen – Kasten „Anmeldung“ beim Termin. Eingerichtet wird auf einer eigenen Seite. Ohne Build-Schritt. */
( function ( wp ) {
	'use strict';
	const el = wp.element.createElement;
	const A = window.ekgAnmeldung;
	function Kasten() {
		const { id, neu, geaendert } = wp.data.useSelect( ( s ) => {
			const e = s( 'core/editor' );
			return { id: e.getCurrentPostId(), neu: e.isEditedPostNew(), geaendert: e.isEditedPostDirty() };
		}, [] );
		const knopf = ( text, ziel, art ) => el( 'p', {}, el( wp.components.Button, { variant: art, __next40pxDefaultSize: true, href: A.url + id + ziel }, text ) );
		return el( wp.editor.PluginDocumentSettingPanel, { name: 'ekg-anmeldung', title: 'Anmeldung' },
			neu ? el( 'p', {}, 'Bitte den Termin zuerst als Entwurf speichern. Danach lässt sich hier eine Anmeldung einrichten.' ) : el( 'div', {},
				el( 'p', {}, A.text || 'Dieser Termin hat keine Anmeldung.' ),
				A.liste && knopf( 'Anmeldungen ansehen', '', 'primary' ),
				A.einrichten && knopf( A.text ? 'Anmeldung ändern' : 'Anmeldung einrichten', '&ansicht=einrichten', 'secondary' ),
				geaendert && el( 'p', { style: { fontSize: 12, color: '#50575e' } }, 'Den Termin vorher speichern, sonst gehen die letzten Änderungen verloren.' )
			)
		);
	}
	wp.plugins.registerPlugin( 'ekg-anmeldung', { render: Kasten } );
}( window.wp ) );
