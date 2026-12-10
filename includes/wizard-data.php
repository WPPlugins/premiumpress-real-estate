<?php
/**
 * Setup wizard data: the theme's niches (label, one line, categories it adds)
 * and the niches the sample content suits. Pictures: assets/niches/<key>.webp.
 *
 * @package PremiumPress
 */

defined( 'ABSPATH' ) || exit;

return array(
	'niches'      => array(
		'rtresidential' => array(
			'label' => __( 'Residential home sales', 'premiumpress-real-estate' ),
			'text'  => __( 'Detached, semi-detached house, townhouse and more.', 'premiumpress-real-estate' ),
			'cats'  => array( __( 'Detached', 'premiumpress-real-estate' ), __( 'Semi-detached House', 'premiumpress-real-estate' ), __( 'Townhouse', 'premiumpress-real-estate' ), __( 'Apartment', 'premiumpress-real-estate' ), __( 'Cottage', 'premiumpress-real-estate' ), __( 'Bungalow', 'premiumpress-real-estate' ) ),
		),
		'rtcommercial' => array(
			'label' => __( 'Commercial real estate', 'premiumpress-real-estate' ),
			'text'  => __( 'Office, retail, industrial and more.', 'premiumpress-real-estate' ),
			'cats'  => array( __( 'Office', 'premiumpress-real-estate' ), __( 'Retail', 'premiumpress-real-estate' ), __( 'Industrial', 'premiumpress-real-estate' ), __( 'Warehouse', 'premiumpress-real-estate' ), __( 'Leisure', 'premiumpress-real-estate' ), __( 'Mixed Use', 'premiumpress-real-estate' ) ),
		),
		'rtforeclosure' => array(
			'label' => __( 'Foreclosure and auction properties', 'premiumpress-real-estate' ),
			'text'  => __( 'Foreclosure, auction lot, probate sale and more.', 'premiumpress-real-estate' ),
			'cats'  => array( __( 'Foreclosure', 'premiumpress-real-estate' ), __( 'Auction Lot', 'premiumpress-real-estate' ), __( 'Probate Sale', 'premiumpress-real-estate' ), __( 'Commercial Lot', 'premiumpress-real-estate' ) ),
		),
		'rtholiday' => array(
			'label' => __( 'Holiday and vacation rentals', 'premiumpress-real-estate' ),
			'text'  => __( 'Cottage, cabin, apartment and more.', 'premiumpress-real-estate' ),
			'cats'  => array( __( 'Cottage', 'premiumpress-real-estate' ), __( 'Cabin', 'premiumpress-real-estate' ), __( 'Apartment', 'premiumpress-real-estate' ), __( 'Townhouse', 'premiumpress-real-estate' ), __( 'Beach House', 'premiumpress-real-estate' ), __( 'Loft', 'premiumpress-real-estate' ), __( 'Houseboat', 'premiumpress-real-estate' ), __( 'Penthouse', 'premiumpress-real-estate' ), __( 'Lodge', 'premiumpress-real-estate' ), __( 'Studio', 'premiumpress-real-estate' ) ),
		),
		'rthousing' => array(
			'label' => __( 'Housing portals', 'premiumpress-real-estate' ),
			'text'  => __( 'Apartment, villa, builder floor and more.', 'premiumpress-real-estate' ),
			'cats'  => array( __( 'Apartment', 'premiumpress-real-estate' ), __( 'Villa', 'premiumpress-real-estate' ), __( 'Builder Floor', 'premiumpress-real-estate' ), __( 'Plot / Land', 'premiumpress-real-estate' ), __( 'Independent House', 'premiumpress-real-estate' ), __( 'Penthouse', 'premiumpress-real-estate' ), __( 'Studio Apartment', 'premiumpress-real-estate' ), __( 'Row House', 'premiumpress-real-estate' ), __( 'Office', 'premiumpress-real-estate' ) ),
		),
		'rtland' => array(
			'label' => __( 'Land and plots for sale', 'premiumpress-real-estate' ),
			'text'  => __( 'Building plot, agricultural, development site and more.', 'premiumpress-real-estate' ),
			'cats'  => array( __( 'Building Plot', 'premiumpress-real-estate' ), __( 'Agricultural', 'premiumpress-real-estate' ), __( 'Development Site', 'premiumpress-real-estate' ), __( 'Paddock', 'premiumpress-real-estate' ), __( 'Woodland', 'premiumpress-real-estate' ), __( 'Amenity Land', 'premiumpress-real-estate' ) ),
		),
		'rtluxury' => array(
			'label' => __( 'Luxury and high-end properties', 'premiumpress-real-estate' ),
			'text'  => __( 'Penthouse, estate, townhouse and more.', 'premiumpress-real-estate' ),
			'cats'  => array( __( 'Penthouse', 'premiumpress-real-estate' ), __( 'Estate', 'premiumpress-real-estate' ), __( 'Townhouse', 'premiumpress-real-estate' ), __( 'Country House', 'premiumpress-real-estate' ), __( 'Villa', 'premiumpress-real-estate' ), __( 'Apartment', 'premiumpress-real-estate' ), __( 'Waterfront', 'premiumpress-real-estate' ) ),
		),
		'rtnewbuild' => array(
			'label' => __( 'New build and off-plan developments', 'premiumpress-real-estate' ),
			'text'  => __( 'Apartment, duplex, studio and more.', 'premiumpress-real-estate' ),
			'cats'  => array( __( 'Apartment', 'premiumpress-real-estate' ), __( 'Duplex', 'premiumpress-real-estate' ), __( 'Studio', 'premiumpress-real-estate' ), __( 'Family Home', 'premiumpress-real-estate' ), __( 'Townhouse', 'premiumpress-real-estate' ), __( 'Penthouse', 'premiumpress-real-estate' ) ),
		),
		'rtrentals' => array(
			'label' => __( 'Apartment and condo rentals', 'premiumpress-real-estate' ),
			'text'  => __( 'Apartment, studio, duplex and more.', 'premiumpress-real-estate' ),
			'cats'  => array( __( 'Apartment', 'premiumpress-real-estate' ), __( 'Studio', 'premiumpress-real-estate' ), __( 'Duplex', 'premiumpress-real-estate' ), __( 'Loft', 'premiumpress-real-estate' ), __( 'Penthouse', 'premiumpress-real-estate' ), __( 'Condo', 'premiumpress-real-estate' ), __( 'Townhouse', 'premiumpress-real-estate' ) ),
		),
		'rtretirement' => array(
			'label' => __( 'Retirement and senior living', 'premiumpress-real-estate' ),
			'text'  => __( 'Retirement apartment, garden suite, penthouse and more.', 'premiumpress-real-estate' ),
			'cats'  => array( __( 'Retirement Apartment', 'premiumpress-real-estate' ), __( 'Garden Suite', 'premiumpress-real-estate' ), __( 'Penthouse', 'premiumpress-real-estate' ), __( 'Assisted Living', 'premiumpress-real-estate' ), __( 'Villa', 'premiumpress-real-estate' ), __( 'Waterfront', 'premiumpress-real-estate' ), __( 'Cottage', 'premiumpress-real-estate' ) ),
		),
		'rtstudent' => array(
			'label' => __( 'Student lettings', 'premiumpress-real-estate' ),
			'text'  => __( 'Shared house, studio, en suite room and more.', 'premiumpress-real-estate' ),
			'cats'  => array( __( 'Shared House', 'premiumpress-real-estate' ), __( 'Studio', 'premiumpress-real-estate' ), __( 'En Suite Room', 'premiumpress-real-estate' ), __( 'Shared Apartment', 'premiumpress-real-estate' ), __( 'Twin Room', 'premiumpress-real-estate' ), __( 'Single Room', 'premiumpress-real-estate' ) ),
		),
	),
	'samples_fit' => array( 'rtresidential' ),
);
