<?php
/**
 * This plugin's site types: labels, fields, filters and sorts.
 * Read by PPRealEstate_Profiles::all().
 *
 * @package PremiumPress
 */

defined( 'ABSPATH' ) || exit;

return array(
	'realestate' => array(
		'label'       => __( 'Real estate', 'premiumpress-real-estate' ),
		'description' => __( 'Homes and commercial property for sale or to rent, with bedrooms, bathrooms, size and a price.', 'premiumpress-real-estate' ),
		'singular'    => __( 'Property', 'premiumpress-real-estate' ),
		'plural'      => __( 'Properties', 'premiumpress-real-estate' ),
		'menu'        => __( 'Properties', 'premiumpress-real-estate' ),
		'add_title'   => __( 'Add a property', 'premiumpress-real-estate' ),
		'noun'        => __( 'property site', 'premiumpress-real-estate' ),
		'a_singular'  => __( 'a property', 'premiumpress-real-estate' ),
		'sample_note' => __( 'Examples with photos, prices, bedrooms and map positions, so you can see how your property site looks before you have real properties.', 'premiumpress-real-estate' ),
		/* translators: %d: number of sample items */
		'sample_wizard' => _n_noop( 'See how everything looks with %d example property, complete with photo, price, map position and details.', 'See how everything looks with %d example properties, complete with photos, prices, map positions and details.', 'premiumpress-real-estate' ),
		'cat_label'   => __( 'Property type', 'premiumpress-real-estate' ),
		'theme_name'  => __( 'Real Estate theme', 'premiumpress-real-estate' ),
		'theme_url'   => 'https://www.premiumpress.com/wordpress-real-estate-theme/',
		'sections'    => array( 'contact', 'location' ),
		'schema'      => '',
		'reviews'     => false,
		'filters'     => array(
			array(
				'field' => PPRealEstate_Properties::STATUS_META,
				'type'  => 'select',
			),
			array(
				'field'   => PPRealEstate_Properties::BEDS_META,
				'type'    => 'min',
				'label'   => __( 'Bedrooms', 'premiumpress-real-estate' ),
				'options' => PPRealEstate_Properties::min_beds_options(),
			),
			array(
				'field' => 'price',
				'type'  => 'range',
			),
		),
		'upgrade_lead' => __( 'A more powerful, business-ready version of your property site with modern designs, estate agency profiles, lettings and advanced member tools.', 'premiumpress-real-estate' ),
		/* translators: %s: theme name */
		'upgrade_cta'  => __( 'Upgrade to the %s and start building a more powerful property site today.', 'premiumpress-real-estate' ),
		'upgrade_rows' => array(
			array( 'building', __( 'Properties & favourites', 'premiumpress-real-estate' ), __( 'List homes and commercial property for sale or to rent, and let users favourite them.', 'premiumpress-real-estate' ), true ),
			array( 'map', __( 'Search & maps', 'premiumpress-real-estate' ), __( 'Search by keyword, status, property type, bedrooms, price, location and distance with maps.', 'premiumpress-real-estate' ), true ),
			array( 'monitor', __( 'Ready-made designs', 'premiumpress-real-estate' ), __( 'Launch faster with professional real estate homepage designs.', 'premiumpress-real-estate' ), false ),
			array( 'users', __( 'Estate agencies & agents', 'premiumpress-real-estate' ), __( 'Give each agency a profile page with its own agents and properties.', 'premiumpress-real-estate' ), false ),
			array( 'calendar', __( 'Lettings & viewings', 'premiumpress-real-estate' ), __( 'Manage tenancies, rent schedules and invoices, and take viewing bookings.', 'premiumpress-real-estate' ), false ),
			array( 'layers', __( 'Paid listing packages', 'premiumpress-real-estate' ), __( 'Create listing packages and accept paid and featured properties.', 'premiumpress-real-estate' ), false ),
			array( 'search', __( 'Saved searches & alerts', 'premiumpress-real-estate' ), __( 'Let buyers and renters save searches and get email alerts.', 'premiumpress-real-estate' ), false ),
			array( 'sparkle', __( 'AI site generator', 'premiumpress-real-estate' ), __( 'Get a head start with an AI-powered site setup for your property site.', 'premiumpress-real-estate' ), false ),
		),
		'sorts'       => array(
			'price_asc'  => array(
				'label' => __( 'Price: low to high', 'premiumpress-real-estate' ),
				'meta'  => 'price',
				'order' => 'ASC',
			),
			'price_desc' => array(
				'label' => __( 'Price: high to low', 'premiumpress-real-estate' ),
				'meta'  => 'price',
				'order' => 'DESC',
			),
		),
		'fields'      => array(
			// Stored exactly like the Real Estate theme: a term of listing_rt_status,
			// mirrored into the ppt_rt_status meta.
			PPRealEstate_Properties::STATUS_META  => array(
				'label'   => __( 'Status', 'premiumpress-real-estate' ),
				'type'    => 'select',
				'tax'     => PPRealEstate_Properties::TAX_STATUS,
				'options' => PPRealEstate_Properties::status_labels(),
			),
			'price'                                => array(
				'label' => __( 'Price', 'premiumpress-real-estate' ),
				'type'  => 'number',
				'money' => true,
				'card'  => true,
				'help'  => __( 'The asking price, or the rent.', 'premiumpress-real-estate' ),
			),
			PPRealEstate_Properties::PERIOD_META  => array(
				'label'   => __( 'Rent is charged', 'premiumpress-real-estate' ),
				'type'    => 'select',
				'options' => PPRealEstate_Properties::period_labels(),
				'help'    => __( 'Only for rentals. Leave empty for a sale price.', 'premiumpress-real-estate' ),
			),
			PPRealEstate_Properties::BEDS_META    => array(
				'label' => __( 'Bedrooms', 'premiumpress-real-estate' ),
				'type'  => 'number',
				'card'  => true,
			),
			PPRealEstate_Properties::BATHS_META   => array(
				'label' => __( 'Bathrooms', 'premiumpress-real-estate' ),
				'type'  => 'number',
				'card'  => true,
			),
			PPRealEstate_Properties::SIZE_META    => array(
				'label' => __( 'Size', 'premiumpress-real-estate' ),
				'type'  => 'number',
				'card'  => true,
			),
			PPRealEstate_Properties::UNIT_META    => array(
				'label'   => __( 'Size in', 'premiumpress-real-estate' ),
				'type'    => 'select',
				'options' => PPRealEstate_Properties::size_units(),
			),
			PPRealEstate_Properties::GARAGE_META  => array(
				'label' => __( 'Garage spaces', 'premiumpress-real-estate' ),
				'type'  => 'number',
			),
			PPRealEstate_Properties::YEAR_META    => array(
				'label' => __( 'Year built', 'premiumpress-real-estate' ),
				'type'  => 'number',
			),
			PPRealEstate_Properties::AVAIL_META   => array(
				'label' => __( 'Available from', 'premiumpress-real-estate' ),
				'type'  => 'date',
				'help'  => __( 'Leave empty if it is available now.', 'premiumpress-real-estate' ),
			),
			PPRealEstate_Properties::DEPOSIT_META => array(
				'label' => __( 'Deposit', 'premiumpress-real-estate' ),
				'type'  => 'text',
				'help'  => __( 'For example "£1,500" or "5 weeks\' rent".', 'premiumpress-real-estate' ),
			),
			// Several terms of listing_rt_amenity, like the theme.
			PPRealEstate_Properties::AMENITY_FIELD => array(
				'label'       => __( 'Amenities', 'premiumpress-real-estate' ),
				'type'        => 'checkbox',
				'tax'         => PPRealEstate_Properties::TAX_AMENITY,
				'tax_options' => true,
				'options'     => PPRealEstate_Properties::amenity_defaults(),
			),
		),
	),
);
