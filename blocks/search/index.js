/**
 * Directory Search block — editor side. Rendered in PHP (PPRealEstate_Search);
 * previewed here with ServerSideRender. Plain ES5, no build step.
 */
( function ( wp ) {
	var el = wp.element.createElement;
	var __ = wp.i18n.__;
	var InspectorControls = wp.blockEditor.InspectorControls;
	var useBlockProps = wp.blockEditor.useBlockProps;
	var PanelBody = wp.components.PanelBody;
	var RangeControl = wp.components.RangeControl;
	var ToggleControl = wp.components.ToggleControl;
	var ServerSideRender = wp.serverSideRender;

	wp.blocks.registerBlockType( 'pprealestate/search', {
		edit: function ( props ) {
			var a = props.attributes;
			var set = props.setAttributes;
			return el(
				'div',
				useBlockProps(),
				el(
					InspectorControls,
					null,
					el(
						PanelBody,
						{ title: __( 'Results', 'premiumpress-real-estate' ) },
						el( RangeControl, {
							label: __( 'Results per page', 'premiumpress-real-estate' ),
							value: a.number,
							min: 1,
							max: 48,
							onChange: function ( v ) { set( { number: v } ); }
						} ),
						el( RangeControl, {
							label: __( 'Columns', 'premiumpress-real-estate' ),
							value: a.columns,
							min: 1,
							max: 4,
							onChange: function ( v ) { set( { columns: v } ); }
						} ),
						el( ToggleControl, {
							label: __( 'Show a map of the results', 'premiumpress-real-estate' ),
							checked: a.map,
							onChange: function ( v ) { set( { map: v } ); }
						} )
					)
				),
				el( ServerSideRender, { block: 'pprealestate/search', attributes: a } )
			);
		},
		save: function () {
			return null;
		}
	} );
} )( window.wp );
