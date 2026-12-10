<?php
/**
 * Property rules: sale / rent status, the rent period, bedrooms, bathrooms, size,
 * amenities and the bedroom bands.
 *
 * Everything is stored the way the PremiumPress Real Estate theme stores it, so a
 * site that upgrades keeps its properties exactly as they are:
 * - status        = a term of `listing_rt_status` (sale, rent, under, sold, letagreed, new),
 *                   mirrored into the `ppt_rt_status` meta
 * - property type = a `listing_category` term, with the theme's `ppt_rt_category_shape`
 *                   (residential / commercial / land) and `ppt_category_profile` term meta
 * - amenities     = terms of `listing_rt_amenity`
 * - bedroom band  = a term of `listing_rt_config` (1-bed … 6-plus-bed), set from the bedrooms
 * - details       = `ppt_rt_beds`, `ppt_rt_baths`, `ppt_rt_size`, `ppt_rt_size_unit`,
 *                   `ppt_rt_garage`, `ppt_rt_year`, `ppt_rt_available_from` (Y-m-d),
 *                   `ppt_rt_deposit`, and `ppt_rt_rent_period` (pw, pcm, pq, pa, psqft)
 *
 * @package PremiumPress
 */

defined( 'ABSPATH' ) || exit;

final class PPRealEstate_Properties {

	const TAX_STATUS  = 'listing_rt_status';
	const TAX_AMENITY = 'listing_rt_amenity';
	const TAX_CONFIG  = 'listing_rt_config';

	const STATUS_META  = 'ppt_rt_status';
	const PERIOD_META  = 'ppt_rt_rent_period';
	const BEDS_META    = 'ppt_rt_beds';
	const BATHS_META   = 'ppt_rt_baths';
	const SIZE_META    = 'ppt_rt_size';
	const UNIT_META    = 'ppt_rt_size_unit';
	const GARAGE_META  = 'ppt_rt_garage';
	const YEAR_META    = 'ppt_rt_year';
	const AVAIL_META   = 'ppt_rt_available_from';
	const DEPOSIT_META = 'ppt_rt_deposit';

	/** The amenities field's form key (the theme's own field name); stored as terms only. */
	const AMENITY_FIELD = 'rt_amenity';

	/** Category term meta the theme reads. */
	const SHAPE_META   = 'ppt_rt_category_shape';
	const PROFILE_META = 'ppt_category_profile';
	const PROFILE      = 'realestate';

	public function register(): void {
		add_action( 'init', array( __CLASS__, 'taxonomies' ), 5 );
		add_filter( 'pprealestate_sample_category', array( __CLASS__, 'sample_category' ), 10, 2 );
		add_action( 'pprealestate_sample_added', array( __CLASS__, 'sample_added' ), 10, 2 );
		add_action( 'init', array( __CLASS__, 'ensure_terms' ), 20 );
		add_action( 'pprealestate_field_saved', array( $this, 'apply_rules' ), 10, 3 );
		add_action( 'set_object_terms', array( $this, 'after_terms' ), 10, 4 );
		add_action( 'created_listing_category', array( __CLASS__, 'tag_category' ) );
		add_filter( 'pprealestate_display_field', array( $this, 'display' ), 10, 3 );
		add_filter( 'pprealestate_card_badge', array( $this, 'badge' ), 10, 2 );
		add_filter( 'pprealestate_show_contact', array( $this, 'show_contact' ), 10, 2 );
		add_filter( 'pprealestate_account_state', array( $this, 'account_state' ), 10, 2 );
		add_action( 'pprealestate_single_after_content', array( $this, 'gone_notice' ) );
	}

	/* ===== Vocabularies (the theme's slugs and stored names) ===== */

	/** @return array<string, string> status slug => form label */
	public static function status_labels(): array {
		return array(
			'sale'      => __( 'For sale', 'premiumpress-real-estate' ),
			'rent'      => __( 'For rent', 'premiumpress-real-estate' ),
			'under'     => __( 'Under offer', 'premiumpress-real-estate' ),
			'sold'      => __( 'Sold', 'premiumpress-real-estate' ),
			'letagreed' => __( 'Let agreed', 'premiumpress-real-estate' ),
			'new'       => __( 'New listing', 'premiumpress-real-estate' ),
		);
	}

	/** @return array<string, string> The theme's status term names (stored data, in English). */
	private static function status_terms(): array {
		return array(
			'sale'      => 'For Sale',
			'rent'      => 'For Rent',
			'under'     => 'Under Offer',
			'sold'      => 'Sold',
			'letagreed' => 'Let Agreed',
			'new'       => 'New Listing',
		);
	}

	/** @return array<string, string> stored period => form label ('' = a one-off price) */
	public static function period_labels(): array {
		return array(
			'pw'    => __( 'Per week', 'premiumpress-real-estate' ),
			'pcm'   => __( 'Per calendar month', 'premiumpress-real-estate' ),
			'pq'    => __( 'Per quarter', 'premiumpress-real-estate' ),
			'pa'    => __( 'Per year', 'premiumpress-real-estate' ),
			'psqft' => __( 'Per sq ft per year', 'premiumpress-real-estate' ),
		);
	}

	/** @return array<string, string> The short suffix after a price, worded like the theme. */
	public static function period_suffixes(): array {
		return array(
			'pw'    => __( 'pw', 'premiumpress-real-estate' ),
			'pcm'   => __( 'pcm', 'premiumpress-real-estate' ),
			'pq'    => __( 'pq', 'premiumpress-real-estate' ),
			'pa'    => __( 'pa', 'premiumpress-real-estate' ),
			'psqft' => __( 'per sq ft', 'premiumpress-real-estate' ),
		);
	}

	/** @return array<string, string> */
	public static function size_units(): array {
		return array(
			'sqft' => __( 'sq ft', 'premiumpress-real-estate' ),
			'sqm'  => __( 'm²', 'premiumpress-real-estate' ),
		);
	}

	/** @return array<string, string> "2+" style steps for the bedrooms search filter */
	public static function min_beds_options(): array {
		$out = array();
		foreach ( range( 1, 6 ) as $n ) {
			/* translators: %d: number of bedrooms */
			$out[ (string) $n ] = sprintf( __( '%d+', 'premiumpress-real-estate' ), $n );
		}
		return $out;
	}

	/** @return array<string, string> The theme's bedroom bands. */
	private static function config_terms(): array {
		return array(
			'1-bed'      => '1 Bedroom',
			'2-bed'      => '2 Bedrooms',
			'3-bed'      => '3 Bedrooms',
			'4-bed'      => '4 Bedrooms',
			'5-bed'      => '5 Bedrooms',
			'6-plus-bed' => '6+ Bedrooms',
		);
	}

	/** @return array<string, string> The theme's amenities: slug => name. */
	public static function amenity_defaults(): array {
		return array(
			'air-conditioning' => 'Air Conditioning',
			'balcony'          => 'Balcony',
			'barbeque'         => 'Barbeque',
			'dishwasher'       => 'Dishwasher',
			'dryer'            => 'Dryer',
			'elevator'         => 'Elevator',
			'en-suite'         => 'En-Suite',
			'fireplace'        => 'Fireplace',
			'garden'           => 'Garden',
			'gym'              => 'Gym',
			'heating'          => 'Heating',
			'laundry'          => 'Laundry',
			'lawn'             => 'Lawn',
			'microwave'        => 'Microwave',
			'outdoor-shower'   => 'Outdoor Shower',
			'parking'          => 'Parking',
			'refrigerator'     => 'Refrigerator',
			'sauna'            => 'Sauna',
			'security-system'  => 'Security System',
			'swimming-pool'    => 'Swimming Pool',
			'tv-cable'         => 'TV Cable',
			'washer'           => 'Washer',
			'wifi'             => 'WiFi',
			'window-coverings' => 'Window Coverings',
		);
	}

	/** @return array<string, string> The theme's property types: slug => name. */
	public static function category_defaults(): array {
		return array(
			'apartment'           => 'Apartment',
			'studio-apartment'    => 'Studio Apartment',
			'penthouse'           => 'Penthouse',
			'duplex'              => 'Duplex',
			'maisonette'          => 'Maisonette',
			'builder-floor'       => 'Builder Floor',
			'serviced-apartment'  => 'Serviced Apartment',
			'house-detached'      => 'Detached House',
			'house-semi-detached' => 'Semi-Detached House',
			'house-terraced'      => 'Terraced House',
			'townhouse'           => 'Townhouse',
			'bungalow'            => 'Bungalow',
			'villa'               => 'Villa',
			'cottage'             => 'Cottage',
			'farmhouse'           => 'Farmhouse',
			'mobile-park-home'    => 'Mobile / Park Home',
			'houseboat'           => 'Houseboat',
			'room-in-share'       => 'Room in a Share',
			'house-share'         => 'House Share',
			'bedsit'              => 'Bedsit',
			'annexe'              => 'Annexe',
			'student-hall'        => 'Student Hall',
			'co-living-unit'      => 'Co-Living Unit',
			'plot-land'           => 'Plot / Land',
			'agricultural-land'   => 'Agricultural Land',
			'development-site'    => 'Development Site',
			'office'              => 'Office',
			'co-working-desk'     => 'Co-Working Desk',
			'retail-unit'         => 'Retail Unit',
			'restaurant-cafe'     => 'Restaurant / Café',
			'industrial-unit'     => 'Industrial Unit',
			'warehouse'           => 'Warehouse',
			'showroom'            => 'Showroom',
			'hotel-guesthouse'    => 'Hotel / Guesthouse',
			'mixed-use'           => 'Mixed Use',
			'garage-parking'      => 'Garage / Parking Space',
			'storage-unit'        => 'Storage Unit',
		);
	}

	/** @return array<string, string> Property types that are not homes: slug => commercial | land. */
	public static function shapes(): array {
		return array(
			'office'            => 'commercial',
			'co-working-desk'   => 'commercial',
			'retail-unit'       => 'commercial',
			'restaurant-cafe'   => 'commercial',
			'industrial-unit'   => 'commercial',
			'warehouse'         => 'commercial',
			'showroom'          => 'commercial',
			'hotel-guesthouse'  => 'commercial',
			'mixed-use'         => 'commercial',
			'garage-parking'    => 'commercial',
			'storage-unit'      => 'commercial',
			'plot-land'         => 'land',
			'agricultural-land' => 'land',
			'development-site'  => 'land',
		);
	}

	/* ===== Taxonomies, registered with the theme's settings ===== */

	public static function taxonomies(): void {
		$type = PPRealEstate_Post_Types::TYPE;
		register_taxonomy(
			self::TAX_STATUS,
			$type,
			array(
				'labels'            => array(
					'name'          => __( 'Property statuses', 'premiumpress-real-estate' ),
					'singular_name' => __( 'Status', 'premiumpress-real-estate' ),
					'menu_name'     => __( 'Statuses', 'premiumpress-real-estate' ),
				),
				'hierarchical'      => false,
				'public'            => true,
				'show_ui'           => true,
				'show_admin_column' => true,
				'show_in_rest'      => true,
				'rewrite'           => array(
					'slug'       => 'property-status',
					'with_front' => false,
				),
			)
		);
		register_taxonomy(
			self::TAX_AMENITY,
			$type,
			array(
				'labels'            => array(
					'name'          => __( 'Amenities', 'premiumpress-real-estate' ),
					'singular_name' => __( 'Amenity', 'premiumpress-real-estate' ),
					'menu_name'     => __( 'Amenities', 'premiumpress-real-estate' ),
				),
				'hierarchical'      => true,
				'public'            => true,
				'show_ui'           => true,
				'show_admin_column' => false,
				'show_in_rest'      => true,
				'rewrite'           => array(
					'slug'       => 'amenity',
					'with_front' => false,
				),
			)
		);
		register_taxonomy(
			self::TAX_CONFIG,
			$type,
			array(
				'labels'            => array(
					'name'          => __( 'Bedrooms', 'premiumpress-real-estate' ),
					'singular_name' => __( 'Bedrooms', 'premiumpress-real-estate' ),
					'menu_name'     => __( 'Bedrooms', 'premiumpress-real-estate' ),
				),
				'hierarchical'      => false,
				'public'            => true,
				'show_ui'           => true,
				'show_admin_column' => true,
				'show_in_rest'      => true,
				'rewrite'           => array(
					'slug'       => 'beds',
					'with_front' => false,
				),
			)
		);
	}

	/** Write each vocabulary once, and only into an empty list (the theme's rule). */
	public static function ensure_terms(): void {
		if ( '1' === get_option( 'pprealestate_terms_seeded' ) ) {
			return;
		}
		foreach ( array(
			self::TAX_STATUS  => self::status_terms(),
			self::TAX_CONFIG  => self::config_terms(),
			self::TAX_AMENITY => self::amenity_defaults(),
		) as $tax => $terms ) {
			if ( taxonomy_exists( $tax ) && ! self::has_terms( $tax ) ) {
				foreach ( $terms as $slug => $name ) {
					wp_insert_term( $name, $tax, array( 'slug' => $slug ) );
				}
			}
		}
		update_option( 'pprealestate_terms_seeded', '1', false );
	}

	private static function has_terms( string $tax ): bool {
		$have = get_terms(
			array(
				'taxonomy'   => $tax,
				'hide_empty' => false,
				'fields'     => 'ids',
				'number'     => 1,
			)
		);
		return is_array( $have ) && $have;
	}

	/** On activation: a site with no categories yet gets the theme's property types. */
	public static function activate(): void {
		self::taxonomies();
		$cat = PPRealEstate_Post_Types::TAX_CATEGORY;
		if ( ! taxonomy_exists( $cat ) || self::has_terms( $cat ) ) {
			return;
		}
		foreach ( self::category_defaults() as $slug => $name ) {
			self::category( $slug );
		}
	}

	/** A property type by the theme's slug, created (with its shape) when missing. Returns the term id. */
	public static function category( string $slug ): int {
		$cat  = PPRealEstate_Post_Types::TAX_CATEGORY;
		$term = get_term_by( 'slug', $slug, $cat );
		if ( $term instanceof WP_Term ) {
			return (int) $term->term_id;
		}
		$names = self::category_defaults();
		$made  = wp_insert_term( $names[ $slug ] ?? $slug, $cat, array( 'slug' => $slug ) );
		if ( is_wp_error( $made ) ) {
			return 0;
		}
		$shapes = self::shapes();
		update_term_meta( (int) $made['term_id'], self::SHAPE_META, $shapes[ $slug ] ?? 'residential' );
		self::tag_category( (int) $made['term_id'] );
		return (int) $made['term_id'];
	}

	/**
	 * A category made while this plugin runs belongs to the property site, as the theme
	 * marks its own.
	 *
	 * @param int $term_id
	 */
	public static function tag_category( $term_id ): void {
		if ( '' === (string) get_term_meta( (int) $term_id, self::PROFILE_META, true ) ) {
			update_term_meta( (int) $term_id, self::PROFILE_META, self::PROFILE );
		}
	}

	/** residential, commercial or land, from the property type. */
	public static function shape( int $post_id ): string {
		$terms = get_the_terms( $post_id, PPRealEstate_Post_Types::TAX_CATEGORY );
		if ( is_array( $terms ) && $terms ) {
			$v = (string) get_term_meta( (int) $terms[0]->term_id, self::SHAPE_META, true );
			if ( in_array( $v, array( 'commercial', 'land' ), true ) ) {
				return $v;
			}
		}
		return 'residential';
	}

	public static function status( int $post_id ): string {
		$terms = get_the_terms( $post_id, self::TAX_STATUS );
		if ( is_array( $terms ) && $terms ) {
			return (string) $terms[0]->slug;
		}
		return (string) get_post_meta( $post_id, self::STATUS_META, true );
	}

	/** No longer available: sold or let agreed. */
	public static function is_gone( int $post_id ): bool {
		return in_array( self::status( $post_id ), array( 'sold', 'letagreed' ), true );
	}

	/* ===== Saving (the theme's formats) ===== */

	/**
	 * @param int    $post_id
	 * @param string $key
	 * @param string $value
	 */
	public function apply_rules( $post_id, $key, $value ): void {
		$post_id = (int) $post_id;
		$value   = (string) $value;
		if ( in_array( $key, array( self::BEDS_META, self::BATHS_META, self::SIZE_META, self::GARAGE_META ), true ) && '' !== $value ) {
			// Whole numbers stay whole; anything else keeps one decimal (2.5 baths).
			$n = (float) $value;
			update_post_meta( $post_id, $key, ( floor( $n ) === $n ) ? (string) (int) $n : (string) round( $n, 1 ) );
		}
		if ( self::YEAR_META === $key && '' !== $value ) {
			update_post_meta( $post_id, $key, (string) (int) $value );
		}
		if ( self::UNIT_META === $key && ! isset( self::size_units()[ $value ] ) ) {
			// The theme always records a unit, square feet unless told otherwise.
			update_post_meta( $post_id, self::UNIT_META, 'sqft' );
		}
		if ( self::BEDS_META === $key ) {
			self::sync_band( $post_id, $value );
		}
	}

	/** File the property under its bedroom band, or none without a usable count. */
	public static function sync_band( int $post_id, string $beds ): void {
		if ( ! taxonomy_exists( self::TAX_CONFIG ) ) {
			return;
		}
		$beds = trim( $beds );
		$n    = ( '' !== $beds && is_numeric( $beds ) ) ? (int) round( (float) $beds ) : 0;
		if ( $n < 1 ) {
			wp_set_object_terms( $post_id, array(), self::TAX_CONFIG );
			return;
		}
		$slug = $n >= 6 ? '6-plus-bed' : $n . '-bed';
		$term = get_term_by( 'slug', $slug, self::TAX_CONFIG );
		if ( $term instanceof WP_Term ) {
			wp_set_object_terms( $post_id, array( (int) $term->term_id ), self::TAX_CONFIG );
		}
	}

	/**
	 * Keep `ppt_rt_status` in step with the status term, whichever screen set it.
	 *
	 * @param int    $object_id
	 * @param array  $terms
	 * @param array  $tt_ids
	 * @param string $taxonomy
	 */
	public function after_terms( $object_id, $terms, $tt_ids, $taxonomy ): void {
		if ( self::TAX_STATUS !== $taxonomy ) {
			return;
		}
		$found = get_the_terms( (int) $object_id, self::TAX_STATUS );
		$slug  = is_array( $found ) && $found ? (string) $found[0]->slug : '';
		if ( '' !== $slug && isset( self::status_labels()[ $slug ] ) ) {
			update_post_meta( (int) $object_id, self::STATUS_META, $slug );
		} else {
			delete_post_meta( (int) $object_id, self::STATUS_META );
		}
	}

	/* ===== Display ===== */

	/** The status in the advert's own words: "To rent", "To lease" for a commercial unit. */
	public static function status_words( int $post_id ): string {
		$slug       = self::status( $post_id );
		$commercial = 'commercial' === self::shape( $post_id );
		$map        = array(
			'sale'      => __( 'For sale', 'premiumpress-real-estate' ),
			'rent'      => $commercial ? __( 'To lease', 'premiumpress-real-estate' ) : __( 'To rent', 'premiumpress-real-estate' ),
			'new'       => __( 'New listing', 'premiumpress-real-estate' ),
			'under'     => __( 'Under offer', 'premiumpress-real-estate' ),
			'sold'      => __( 'Sold', 'premiumpress-real-estate' ),
			'letagreed' => $commercial ? __( 'Lease agreed', 'premiumpress-real-estate' ) : __( 'Let agreed', 'premiumpress-real-estate' ),
		);
		if ( isset( $map[ $slug ] ) ) {
			return $map[ $slug ];
		}
		$term = '' !== $slug ? get_term_by( 'slug', $slug, self::TAX_STATUS ) : null;
		return $term instanceof WP_Term ? html_entity_decode( (string) $term->name, ENT_QUOTES, 'UTF-8' ) : '';
	}

	/**
	 * @param string $text
	 * @param string $key
	 * @param int    $post_id
	 */
	public function display( $text, $key, $post_id ): string {
		$post_id = (int) $post_id;
		$text    = (string) $text;
		switch ( $key ) {
			case 'price':
				$period   = (string) get_post_meta( $post_id, self::PERIOD_META, true );
				$suffixes = self::period_suffixes();
				return ( '' !== $text && isset( $suffixes[ $period ] ) ) ? $text . ' ' . $suffixes[ $period ] : $text;
			case self::STATUS_META:
				return self::status_words( $post_id );
			case self::BEDS_META:
				if ( '' === $text || 'residential' !== self::shape( $post_id ) ) {
					return '';
				}
				/* translators: %s: number of bedrooms */
				return sprintf( _n( '%s bed', '%s beds', (int) round( (float) $text ), 'premiumpress-real-estate' ), number_format_i18n( (float) $text, floor( (float) $text ) === (float) $text ? 0 : 1 ) );
			case self::BATHS_META:
				if ( '' === $text || 'land' === self::shape( $post_id ) ) {
					return '';
				}
				/* translators: %s: number of bathrooms */
				return sprintf( _n( '%s bath', '%s baths', (int) round( (float) $text ), 'premiumpress-real-estate' ), number_format_i18n( (float) $text, floor( (float) $text ) === (float) $text ? 0 : 1 ) );
			case self::SIZE_META:
				if ( '' === $text ) {
					return '';
				}
				$units = self::size_units();
				$unit  = (string) get_post_meta( $post_id, self::UNIT_META, true );
				return number_format_i18n( (float) $text ) . ' ' . ( $units[ $unit ] ?? $units['sqft'] );
			case self::UNIT_META:
			case self::PERIOD_META:
				return ''; // Shown with the size and the price.
		}
		return $text;
	}

	/**
	 * Every property wears its status on the card and the page.
	 *
	 * @param string $badge
	 * @param int    $post_id
	 */
	public function badge( $badge, $post_id ): string {
		// Only the statuses a buyer needs warning about get a badge (owner's choice):
		// Under offer, Sold and Let agreed. For sale / to rent / new keep the normal card.
		if ( ! in_array( self::status( (int) $post_id ), array( 'under', 'sold', 'letagreed' ), true ) ) {
			return (string) $badge;
		}
		$words = self::status_words( (int) $post_id );
		return '' !== $words ? $words : (string) $badge;
	}

	/**
	 * Nobody needs to enquire about a property that has gone.
	 *
	 * @param bool $show
	 * @param int  $post_id
	 */
	public function show_contact( $show, $post_id ): bool {
		return $show && ! self::is_gone( (int) $post_id );
	}

	/**
	 * @param array $state
	 * @param int   $post_id
	 */
	public function account_state( $state, $post_id ): array {
		$slug = self::status( (int) $post_id );
		if ( self::is_gone( (int) $post_id ) ) {
			return array( 'sold', self::status_words( (int) $post_id ) );
		}
		if ( 'under' === $slug ) {
			return array( 'pending', self::status_words( (int) $post_id ) );
		}
		return (array) $state;
	}

	/** @param int $post_id */
	public function gone_notice( $post_id ): void {
		$slug = self::status( (int) $post_id );
		if ( 'sold' === $slug ) {
			echo '<p class="ppd-notice">' . esc_html__( 'This property has been sold.', 'premiumpress-real-estate' ) . '</p>';
		} elseif ( 'letagreed' === $slug ) {
			echo '<p class="ppd-notice">' . esc_html__( 'This property has been let.', 'premiumpress-real-estate' ) . '</p>';
		} elseif ( 'under' === $slug ) {
			echo '<p class="ppd-notice">' . esc_html__( 'This property is under offer.', 'premiumpress-real-estate' ) . '</p>';
		}
	}

	/** Sample properties use the theme's own property-type slugs; new types are tagged as sample. */
	public static function sample_category( int $term_id, string $slug ): int {
		$had = get_term_by( 'slug', $slug, PPRealEstate_Post_Types::TAX_CATEGORY );
		$cat = self::category( $slug );
		if ( $cat && ! $had ) {
			update_term_meta( $cat, PPRealEstate_Sample::FLAG, '1' );
		}
		return $cat ? $cat : $term_id;
	}

	/**
	 * A sample property was added: set its bedroom band like the theme does.
	 *
	 * @param array<string, mixed> $item
	 */
	public static function sample_added( int $post_id, array $item ): void {
		self::sync_band( $post_id, (string) ( $item['meta'][ self::BEDS_META ] ?? '' ) );
	}
}
