<?php
/**
 * This plugin's sample content, added by the setup wizard or Settings.
 * Read by PPRealEstate_Sample::items().
 *
 * @package PremiumPress
 */

defined( 'ABSPATH' ) || exit;

return array(
	array(
		'title'    => __( 'Two-bedroom flat with balcony, Hackney', 'premiumpress-real-estate' ),
		'image'    => 'flat-balcony',
		'content'  => __( 'A bright second-floor flat a short walk from London Fields, with an open-plan kitchen and living room, two double bedrooms and a south-facing balcony. Lift access, bike store and a long lease.', 'premiumpress-real-estate' ),
		'category' => 'apartment',
		'terms'    => array(
			PPRealEstate_Properties::TAX_STATUS  => 'sale',
			PPRealEstate_Properties::TAX_AMENITY => array( 'balcony', 'elevator', 'heating', 'dishwasher' ),
		),
		'meta'     => array(
			'address'      => '18 Richmond Road',
			'city'         => 'London',
			'postcode'     => 'E8 3QW',
			'lat'          => '51.54240',
			'lng'          => '-0.06350',
			'price'        => '525000',
			PPRealEstate_Properties::BEDS_META  => '2',
			PPRealEstate_Properties::BATHS_META => '1',
			PPRealEstate_Properties::SIZE_META  => '720',
			PPRealEstate_Properties::UNIT_META  => 'sqft',
			PPRealEstate_Properties::YEAR_META  => '2012',
		),
	),
	array(
		'title'    => __( 'Victorian terraced house with garden, Clapham', 'premiumpress-real-estate' ),
		'image'    => 'terraced-house',
		'content'  => __( 'A three-bedroom family home on a quiet tree-lined street, with two reception rooms, a kitchen-diner opening onto a 50 ft garden, and a loft bathroom. Close to Clapham Common and good schools.', 'premiumpress-real-estate' ),
		'category' => 'house-terraced',
		'terms'    => array(
			PPRealEstate_Properties::TAX_STATUS  => 'under',
			PPRealEstate_Properties::TAX_AMENITY => array( 'garden', 'fireplace', 'heating', 'washer' ),
		),
		'meta'     => array(
			'address'      => '41 Narbonne Avenue',
			'city'         => 'London',
			'postcode'     => 'SW4 9JR',
			'lat'          => '51.45560',
			'lng'          => '-0.14260',
			'price'        => '1150000',
			PPRealEstate_Properties::BEDS_META  => '3',
			PPRealEstate_Properties::BATHS_META => '2',
			PPRealEstate_Properties::SIZE_META  => '1450',
			PPRealEstate_Properties::UNIT_META  => 'sqft',
			PPRealEstate_Properties::YEAR_META  => '1895',
		),
	),
	array(
		'title'    => __( 'Studio flat to rent, Camden', 'premiumpress-real-estate' ),
		'image'    => 'studio-flat',
		'content'  => __( 'A neat furnished studio with a separate shower room, minutes from Camden Town station. Bills not included. Ideal for one person; available from early next month.', 'premiumpress-real-estate' ),
		'category' => 'studio-apartment',
		'terms'    => array(
			PPRealEstate_Properties::TAX_STATUS  => 'rent',
			PPRealEstate_Properties::TAX_AMENITY => array( 'wifi', 'heating', 'refrigerator' ),
		),
		'meta'     => array(
			'address'         => '9 Plender Street',
			'city'            => 'London',
			'postcode'        => 'NW1 0JT',
			'lat'             => '51.53700',
			'lng'             => '-0.13700',
			'price'           => '1250',
			PPRealEstate_Properties::PERIOD_META   => 'pcm',
			PPRealEstate_Properties::BEDS_META     => '1',
			PPRealEstate_Properties::BATHS_META    => '1',
			PPRealEstate_Properties::SIZE_META     => '345',
			PPRealEstate_Properties::UNIT_META     => 'sqft',
			PPRealEstate_Properties::AVAIL_META    => gmdate( 'Y-m-d', time() + 30 * DAY_IN_SECONDS ),
			PPRealEstate_Properties::DEPOSIT_META  => __( '5 weeks\' rent', 'premiumpress-real-estate' ),
		),
	),
	array(
		'title'    => __( 'Four-bedroom semi-detached house, Dulwich', 'premiumpress-real-estate' ),
		'image'    => 'semi-detached',
		'content'  => __( 'A spacious family house to let, with a large kitchen extension, a utility room, off-street parking and a garden backing onto playing fields. Unfurnished; pets considered.', 'premiumpress-real-estate' ),
		'category' => 'house-semi-detached',
		'terms'    => array(
			PPRealEstate_Properties::TAX_STATUS  => 'letagreed',
			PPRealEstate_Properties::TAX_AMENITY => array( 'garden', 'parking', 'laundry' ),
		),
		'meta'     => array(
			'address'        => '12 Woodwarde Road',
			'city'           => 'London',
			'postcode'       => 'SE22 8UJ',
			'lat'            => '51.44900',
			'lng'            => '-0.07900',
			'price'          => '3400',
			PPRealEstate_Properties::PERIOD_META  => 'pcm',
			PPRealEstate_Properties::BEDS_META    => '4',
			PPRealEstate_Properties::BATHS_META   => '2.5',
			PPRealEstate_Properties::SIZE_META    => '1900',
			PPRealEstate_Properties::UNIT_META    => 'sqft',
			PPRealEstate_Properties::GARAGE_META  => '1',
			PPRealEstate_Properties::DEPOSIT_META => '£3,920',
		),
	),
	array(
		'title'    => __( 'Penthouse with roof terrace, Canary Wharf', 'premiumpress-real-estate' ),
		'image'    => 'penthouse',
		'content'  => __( 'A top-floor penthouse with floor-to-ceiling windows, a wraparound roof terrace with river views, three bedrooms each with an en-suite, and a residents\' gym and pool. Concierge and secure parking.', 'premiumpress-real-estate' ),
		'category' => 'penthouse',
		'terms'    => array(
			PPRealEstate_Properties::TAX_STATUS  => 'sold',
			PPRealEstate_Properties::TAX_AMENITY => array( 'en-suite', 'gym', 'swimming-pool', 'elevator', 'parking', 'air-conditioning' ),
		),
		'meta'     => array(
			'address'       => '10 Park Drive',
			'city'          => 'London',
			'postcode'      => 'E14 9ZW',
			'lat'           => '51.50310',
			'lng'           => '-0.01690',
			'price'         => '2450000',
			PPRealEstate_Properties::BEDS_META   => '3',
			PPRealEstate_Properties::BATHS_META  => '3',
			PPRealEstate_Properties::SIZE_META   => '2100',
			PPRealEstate_Properties::UNIT_META   => 'sqft',
			PPRealEstate_Properties::GARAGE_META => '2',
			PPRealEstate_Properties::YEAR_META   => '2019',
		),
	),
	array(
		'title'    => __( 'Small office suite to let, Shoreditch', 'premiumpress-real-estate' ),
		'image'    => 'office-suite',
		'content'  => __( 'A self-contained office for up to 12 desks on the first floor of a converted warehouse, with a kitchenette, meeting room and shared roof terrace. Flexible lease terms.', 'premiumpress-real-estate' ),
		'category' => 'office',
		'terms'    => array(
			PPRealEstate_Properties::TAX_STATUS  => 'rent',
			PPRealEstate_Properties::TAX_AMENITY => array( 'wifi', 'air-conditioning', 'security-system' ),
		),
		'meta'     => array(
			'address'      => '33 Charlotte Road',
			'city'         => 'London',
			'postcode'     => 'EC2A 3PB',
			'lat'          => '51.52650',
			'lng'          => '-0.08010',
			'price'        => '42000',
			PPRealEstate_Properties::PERIOD_META => 'pa',
			PPRealEstate_Properties::BATHS_META => '1',
			PPRealEstate_Properties::SIZE_META  => '850',
			PPRealEstate_Properties::UNIT_META  => 'sqft',
		),
	),
);
