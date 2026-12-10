<?php
/**
 * "Move from another plugin": the heading, the intro and the plugins this one can copy from
 * (key => name, the other plugin's post type(s), the meta key(s) only its own listings carry
 * when post types are shared, the reader that turns one of its posts into ours, and an
 * optional last step after each copy).
 *
 * @package PremiumPress
 */

defined( 'ABSPATH' ) || exit;

return array(
	'title'   => __( 'Move from another real estate plugin', 'premiumpress-real-estate' ),
	'intro'   => __( 'Properties from these plugins were found on this site. Copy them in with their property types, status, price, bedrooms, bathrooms, size, address, map position, features and photos. The other plugin’s data is not changed, and each property is copied only once, so you can run this again later.', 'premiumpress-real-estate' ),
	'sources' => array(
		'estatik'      => array(
			'name'      => 'Estatik',
			'post_type' => 'properties',
			'reader'    => array( 'PPRealEstate_Switch_Realestate', 'estatik' ),
			'after'     => array( 'PPRealEstate_Switch_Realestate', 'after' ),
		),
		'ere'          => array(
			'name'      => 'Essential Real Estate',
			'post_type' => 'property',
			'has_meta'  => array( 'real_estate_property_identity', 'real_estate_property_price', 'real_estate_property_address', 'real_estate_property_location' ),
			'reader'    => array( 'PPRealEstate_Switch_Realestate', 'ere' ),
			'after'     => array( 'PPRealEstate_Switch_Realestate', 'after' ),
		),
		'epl'          => array(
			'name'      => 'Easy Property Listings',
			'post_type' => array( 'property', 'rental', 'land', 'rural', 'commercial', 'commercial_land', 'business' ),
			'has_meta'  => array( 'property_status', 'property_price_global', 'property_address_suburb', 'property_address_coordinates' ),
			'reader'    => array( 'PPRealEstate_Switch_Realestate', 'epl' ),
			'after'     => array( 'PPRealEstate_Switch_Realestate', 'after' ),
		),
		'propertyhive' => array(
			'name'      => 'Property Hive',
			'post_type' => 'property',
			'has_meta'  => '_department',
			'reader'    => array( 'PPRealEstate_Switch_Realestate', 'propertyhive' ),
			'after'     => array( 'PPRealEstate_Switch_Realestate', 'after' ),
		),
	),
);
