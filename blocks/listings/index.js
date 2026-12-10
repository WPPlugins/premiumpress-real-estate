/**
 * Directory Listings block — editor side. The front end is rendered in PHP
 * (PPRealEstate_Listings_Grid::render_block); the editor previews it with ServerSideRender.
 * Plain ES5 + wp.element so the plugin ships without a build step.
 */
( function ( wp ) {
	var el = wp.element.createElement;
	var __ = wp.i18n.__;
	var useSelect = wp.data.useSelect;
	var InspectorControls = wp.blockEditor.InspectorControls;
	var useBlockProps = wp.blockEditor.useBlockProps;
	var PanelBody = wp.components.PanelBody;
	var RangeControl = wp.components.RangeControl;
	var SelectControl = wp.components.SelectControl;
	var ToggleControl = wp.components.ToggleControl;
	var ServerSideRender = wp.serverSideRender;

	/** Terms of one taxonomy as SelectControl options, "Any" first. */
	function useTermOptions( taxonomy ) {
		var terms = useSelect( function ( select ) {
			return select( 'core' ).getEntityRecords( 'taxonomy', taxonomy, { per_page: 100, hide_empty: false } );
		}, [ taxonomy ] );
		var options = [ { label: __( 'Any', 'premiumpress-real-estate' ), value: '' } ];
		( terms || [] ).forEach( function ( t ) {
			options.push( { label: t.name, value: t.slug } );
		} );
		return options;
	}

	wp.blocks.registerBlockType( 'pprealestate/listings', {
		edit: function ( props ) {
			var a = props.attributes;
			var set = props.setAttributes;
			var categories = useTermOptions( 'listing_category' );
			var locations = useTermOptions( 'listing_location' );

			return el(
				'div',
				useBlockProps(),
				el(
					InspectorControls,
					null,
					el(
						PanelBody,
						{ title: __( 'Listings', 'premiumpress-real-estate' ) },
						el( SelectControl, {
							label: __( 'Category', 'premiumpress-real-estate' ),
							value: a.category,
							options: categories,
							onChange: function ( v ) { set( { category: v } ); }
						} ),
						el( SelectControl, {
							label: __( 'Location', 'premiumpress-real-estate' ),
							value: a.location,
							options: locations,
							onChange: function ( v ) { set( { location: v } ); }
						} ),
						el( SelectControl, {
							label: __( 'Order', 'premiumpress-real-estate' ),
							value: a.orderby,
							options: [
								{ label: __( 'Newest first', 'premiumpress-real-estate' ), value: 'date' },
								{ label: __( 'Title A–Z', 'premiumpress-real-estate' ), value: 'title' },
								{ label: __( 'Highest rated', 'premiumpress-real-estate' ), value: 'rating' },
								{ label: __( 'Random', 'premiumpress-real-estate' ), value: 'rand' }
							],
							onChange: function ( v ) { set( { orderby: v } ); }
						} ),
						el( RangeControl, {
							label: __( 'Number of listings', 'premiumpress-real-estate' ),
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
							label: __( 'Show short description', 'premiumpress-real-estate' ),
							checked: a.excerpt,
							onChange: function ( v ) { set( { excerpt: v } ); }
						} ),
						el( ToggleControl, {
							label: __( 'Show page numbers', 'premiumpress-real-estate' ),
							checked: a.pagination,
							onChange: function ( v ) { set( { pagination: v } ); }
						} )
					)
				),
				el( ServerSideRender, { block: 'pprealestate/listings', attributes: a } )
			);
		},
		save: function () {
			return null;
		}
	} );
} )( window.wp );
