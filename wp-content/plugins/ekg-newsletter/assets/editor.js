/** EKG Newsletter – Knopf „Als Newsletter vorbereiten“ bei Nachrichten und Terminen. Ohne Build-Schritt. */
( function ( wp, cfg ) {
	'use strict';
	const el = wp.element.createElement;
	const { Button } = wp.components;

	function Knopf() {
		const { da, geaendert } = wp.data.useSelect( ( s ) => {
			const ed = s( 'core/editor' ), post = ed.getCurrentPost();
			return { da: 'publish' === post.status && ! post.password, geaendert: ed.isEditedPostDirty() || ed.isSavingPost() };
		} );
		const bereit = da && ! geaendert;
		const text = ! da ? 'Möglich, sobald der Inhalt ohne Passwort veröffentlicht ist.'
			: geaendert ? 'Bitte zuerst speichern.'
				: 'Legt einen Entwurf mit Text, Bild und Link an. Verschickt wird noch nichts.';
		return el( 'div', { className: 'ekg-newsletter-einstieg' },
			el( Button, Object.assign( { variant: 'secondary', icon: 'email', __next40pxDefaultSize: true }, bereit ? { href: cfg.url } : { disabled: true, accessibleWhenDisabled: true } ), 'Als Newsletter vorbereiten' ),
			el( 'p', { style: { fontSize: 12, color: '#50575e', margin: '8px 0 0' } }, text ),
			cfg.schon.map( ( a ) => el( 'p', { key: a.url, style: { fontSize: 12, margin: '8px 0 0', overflowWrap: 'anywhere' } }, 'Schon vorbereitet: ', el( 'a', { href: a.url }, a.titel ), ' (' + a.stand + ')' ) )
		);
	}

	wp.plugins.registerPlugin( 'ekg-newsletter', { icon: null, render: () => el( wp.editor.PluginPostStatusInfo, null, el( Knopf ) ) } );
}( window.wp, window.ekgNewsletter ) );
