<?php
/**
 * The listing post type and its taxonomies.
 *
 * The keys are deliberately identical to the PremiumPress Directory theme
 * (`listing_type`, `listing_category`, `listing_tag`, `listing_location`) so a
 * site can switch to the theme and keep every listing without an import.
 *
 * @package PremiumPress
 */

defined( 'ABSPATH' ) || exit;

final class PPRealEstate_Post_Types {

	const TYPE         = 'listing_type';
	const TAX_CATEGORY = 'listing_category';
	const TAX_TAG      = 'listing_tag';
	const TAX_LOCATION = 'listing_location';

	public function register(): void {
		add_action( 'init', array( $this, 'post_type' ) );
		add_action( 'init', array( $this, 'taxonomies' ) );
	}

	public function post_type(): void {
		register_post_type(
			self::TYPE,
			array(
				'labels'        => self::labels(),
				'public'        => true,
				// Same as the theme: no archive, so no URL disappears when a site upgrades.
				'has_archive'   => false,
				'show_in_rest'  => true,
				'menu_icon'     => 'dashicons-location-alt',
				'menu_position' => 25,
				'rewrite'       => array(
					'slug'       => 'listing',
					'with_front' => false,
				),
				'supports'      => array( 'title', 'editor', 'excerpt', 'thumbnail', 'author', 'custom-fields', 'comments' ),
				'taxonomies'    => array( self::TAX_CATEGORY, self::TAX_TAG, self::TAX_LOCATION ),
			)
		);
	}

	/**
	 * Post type labels in the active profile's words (Listing, Ad, Job…).
	 *
	 * @return array<string, string>
	 */
	private static function labels(): array {
		$p    = PPRealEstate_Profiles::current();
		$one  = (string) $p['singular'];
		$many = (string) $p['plural'];
		return array(
			'name'               => $many,
			'singular_name'      => $one,
			'add_new'            => __( 'Add New', 'premiumpress-real-estate' ),
			/* translators: %s: singular item name, e.g. Listing */
			'add_new_item'       => sprintf( __( 'Add New %s', 'premiumpress-real-estate' ), $one ),
			/* translators: %s: singular item name */
			'edit_item'          => sprintf( __( 'Edit %s', 'premiumpress-real-estate' ), $one ),
			/* translators: %s: singular item name */
			'new_item'           => sprintf( __( 'New %s', 'premiumpress-real-estate' ), $one ),
			/* translators: %s: singular item name */
			'view_item'          => sprintf( __( 'View %s', 'premiumpress-real-estate' ), $one ),
			/* translators: %s: plural item name, e.g. Listings */
			'search_items'       => sprintf( __( 'Search %s', 'premiumpress-real-estate' ), $many ),
			/* translators: %s: plural item name, lowercase */
			'not_found'          => sprintf( __( 'No %s found', 'premiumpress-real-estate' ), mb_strtolower( $many ) ),
			/* translators: %s: plural item name, lowercase */
			'not_found_in_trash' => sprintf( __( 'No %s found in Trash', 'premiumpress-real-estate' ), mb_strtolower( $many ) ),
			/* translators: %s: plural item name */
			'all_items'          => sprintf( __( 'All %s', 'premiumpress-real-estate' ), $many ),
			'menu_name'          => (string) $p['menu'],
		);
	}

	public function taxonomies(): void {
		register_taxonomy(
			self::TAX_CATEGORY,
			self::TYPE,
			array(
				'labels'            => array(
					'name'          => __( 'Categories', 'premiumpress-real-estate' ),
					'singular_name' => __( 'Category', 'premiumpress-real-estate' ),
					'all_items'     => __( 'All Categories', 'premiumpress-real-estate' ),
					'edit_item'     => __( 'Edit Category', 'premiumpress-real-estate' ),
					'add_new_item'  => __( 'Add New Category', 'premiumpress-real-estate' ),
					'search_items'  => __( 'Search Categories', 'premiumpress-real-estate' ),
				),
				'hierarchical'      => true,
				'public'            => true,
				'show_admin_column' => true,
				'show_in_rest'      => true,
				'rewrite'           => array(
					'slug'       => 'listing-category',
					'with_front' => false,
				),
			)
		);

		register_taxonomy(
			self::TAX_TAG,
			self::TYPE,
			array(
				'labels'            => array(
					'name'          => __( 'Tags', 'premiumpress-real-estate' ),
					'singular_name' => __( 'Tag', 'premiumpress-real-estate' ),
				),
				'hierarchical'      => false,
				'public'            => true,
				'show_admin_column' => true,
				'show_in_rest'      => true,
				'rewrite'           => array(
					'slug'       => 'listing-tag',
					'with_front' => false,
				),
			)
		);

		// Hierarchical to match the theme's storage; the free plugin itself uses one
		// level (towns/cities). Nested Country > City > Area is a theme feature.
		register_taxonomy(
			self::TAX_LOCATION,
			self::TYPE,
			array(
				'labels'            => array(
					'name'          => __( 'Locations', 'premiumpress-real-estate' ),
					'singular_name' => __( 'Location', 'premiumpress-real-estate' ),
					'all_items'     => __( 'All Locations', 'premiumpress-real-estate' ),
					'edit_item'     => __( 'Edit Location', 'premiumpress-real-estate' ),
					'add_new_item'  => __( 'Add New Location', 'premiumpress-real-estate' ),
					'search_items'  => __( 'Search Locations', 'premiumpress-real-estate' ),
				),
				'hierarchical'      => true,
				'public'            => true,
				'show_admin_column' => true,
				'show_in_rest'      => true,
				'rewrite'           => array(
					'slug'       => 'location',
					'with_front' => false,
				),
			)
		);
	}
}
