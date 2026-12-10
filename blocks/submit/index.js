/**
 * Editor side of the pprealestate/submit block: a server-rendered preview.
 * Plain ES5, no build step.
 */
( function ( wp ) {
	wp.blocks.registerBlockType( 'pprealestate/submit', {
		edit: function () {
			return wp.element.createElement(
				'div',
				wp.blockEditor.useBlockProps(),
				wp.element.createElement( wp.serverSideRender, { block: 'pprealestate/submit' } )
			);
		},
		save: function () {
			return null;
		}
	} );
} )( window.wp );
