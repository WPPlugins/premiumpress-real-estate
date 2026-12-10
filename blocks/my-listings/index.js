/**
 * Editor side of the pprealestate/my-listings block: a server-rendered preview.
 * Plain ES5, no build step.
 */
( function ( wp ) {
	wp.blocks.registerBlockType( 'pprealestate/my-listings', {
		edit: function () {
			return wp.element.createElement(
				'div',
				wp.blockEditor.useBlockProps(),
				wp.element.createElement( wp.serverSideRender, { block: 'pprealestate/my-listings' } )
			);
		},
		save: function () {
			return null;
		}
	} );
} )( window.wp );
