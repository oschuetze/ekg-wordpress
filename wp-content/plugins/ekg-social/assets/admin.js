/** Einstellungen → Social Media: Standard-Hintergrund aus der Mediathek wählen. */
jQuery( function ( $ ) {
	let frame;
	$( '#ekg-bg-waehlen' ).on( 'click', function () {
		if ( ! frame ) {
			frame = wp.media( { title: 'Standard-Hintergrund für Instagram', library: { type: 'image' }, button: { text: 'Übernehmen' }, multiple: false } );
			frame.on( 'select', function () {
				const a = frame.state().get( 'selection' ).first().toJSON();
				const src = ( a.sizes && a.sizes.medium ? a.sizes.medium : a ).url;
				$( '#ekg-bg' ).val( a.id );
				$( '#ekg-bg-vorschau' ).html( $( '<img>', { src, alt: '', css: { maxWidth: '240px', height: 'auto', display: 'block' } } ) );
				$( '#ekg-bg-entfernen' ).prop( 'hidden', false );
			} );
		}
		frame.open();
	} );
	$( '#ekg-bg-entfernen' ).on( 'click', function () {
		$( '#ekg-bg' ).val( '0' );
		$( '#ekg-bg-vorschau' ).empty();
		$( this ).prop( 'hidden', true );
	} );
} );
