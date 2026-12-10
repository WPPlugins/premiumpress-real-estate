<?php
/**
 * Readers for "Move from another plugin": Estatik, Essential Real Estate, Easy Property
 * Listings and Property Hive properties, turned into the shared writer's data. The batching,
 * counting and screen are shared (class-pprealestate-switch.php); the other plugin's data is
 * only read, never changed.
 *
 * @package PremiumPress
 */

defined( 'ABSPATH' ) || exit;

class PPRealEstate_Switch_Realestate {

	/** Nothing to hook: the shared switch calls the readers listed in switch-data.php. */
	public function register(): void {
	}

	/** A meta value as plain text. */
	private static function m( int $sid, string $key ): string {
		$v = get_post_meta( $sid, $key, true );
		return is_scalar( $v ) ? trim( (string) $v ) : '';
	}

	/** The first figure in a price ("£1,250", "240.50"), or ''. */
	private static function money( string $raw ): string {
		if ( ! preg_match( '/\d[\d,]*(?:\.\d+)?/', $raw, $n ) ) {
			return '';
		}
		$v = str_replace( ',', '', $n[0] );
		return (float) $v > 0 ? $v : '';
	}

	/** A whole or decimal number, or ''. */
	private static function num( string $raw ): string {
		$raw = str_replace( ',', '', $raw );
		return is_numeric( $raw ) && (float) $raw >= 0 ? (string) ( $raw + 0 ) : '';
	}

	/** Term names of a listing (no paths), read from the database. */
	private static function names( int $sid, string $tax ): array {
		$out = array();
		foreach ( PPRealEstate_Switch::term_paths( $sid, $tax ) as $path ) {
			$out[] = (string) end( $path );
		}
		return array_values( array_unique( array_filter( $out ) ) );
	}

	/**
	 * Photos: the ids given first (in order), then the featured image, then attached images.
	 *
	 * @param array<int, int> $first
	 * @return array<int, int>
	 */
	private static function photos( int $sid, array $first = array() ): array {
		$ids = get_posts(
			array(
				'post_type'      => 'attachment',
				'post_parent'    => $sid,
				'post_mime_type' => 'image',
				'post_status'    => 'inherit',
				'posts_per_page' => 40,
				'orderby'        => 'menu_order ID',
				'order'          => 'ASC',
				'fields'         => 'ids',
			)
		);
		$all = array_merge( array_map( 'intval', $first ), array( (int) get_post_thumbnail_id( $sid ) ), array_map( 'intval', $ids ) );
		$out = array();
		foreach ( array_unique( array_filter( $all ) ) as $id ) {
			if ( 'attachment' === get_post_type( $id ) ) {
				$out[] = (int) $id;
			}
		}
		return $out;
	}

	/** "Under offer", "Sold STC", "To let" and the like => our status key, or ''. */
	private static function status_word( string $name ): string {
		$n = strtolower( $name );
		if ( false !== strpos( $n, 'let agreed' ) || 'let' === $n || 'leased' === $n || false !== strpos( $n, 'rented' ) ) {
			return 'letagreed';
		}
		if ( false !== strpos( $n, 'sold' ) ) {
			return 'sold';
		}
		if ( false !== strpos( $n, 'under offer' ) || false !== strpos( $n, 'under contract' ) || false !== strpos( $n, 'pending sale' ) ) {
			return 'under';
		}
		if ( false !== strpos( $n, 'rent' ) || false !== strpos( $n, 'let' ) || false !== strpos( $n, 'lease' ) ) {
			return 'rent';
		}
		if ( false !== strpos( $n, 'sale' ) || false !== strpos( $n, 'buy' ) ) {
			return 'sale';
		}
		if ( false !== strpos( $n, 'new' ) ) {
			return 'new';
		}
		return '';
	}

	/** "per month", "Monthly", "pcm", "week" => our rent period key, or ''. */
	private static function period_word( string $raw ): string {
		$n = strtolower( $raw );
		if ( '' === $n ) {
			return '';
		}
		$map = array(
			'pcm'   => 'pcm',
			'month' => 'pcm',
			'pppw'  => 'pw',
			'pw'    => 'pw',
			'week'  => 'pw',
			'pq'    => 'pq',
			'quarter' => 'pq',
			'pa'    => 'pa',
			'year'  => 'pa',
			'annum' => 'pa',
			'annual' => 'pa',
		);
		foreach ( $map as $word => $key ) {
			if ( $n === $word || ( strlen( $word ) > 3 && false !== strpos( $n, $word ) ) ) {
				return $key;
			}
		}
		return '';
	}

	/** Another plugin's property type name => one of our property types (by the theme's slug), or ''. */
	private static function type_slug( string $name ): string {
		$n = strtolower( trim( preg_replace( '/[^a-z ]+/i', ' ', $name ) ) );
		$n = preg_replace( '/\s+/', ' ', $n );
		$rules = array(
			'serviced apartment' => 'serviced-apartment',
			'studio'             => 'studio-apartment',
			'penthouse'          => 'penthouse',
			'maisonette'         => 'maisonette',
			'duplexsemi'         => 'house-semi-detached',
			'semi detached'      => 'house-semi-detached',
			'end of terrace'     => 'house-terraced',
			'terrace'            => 'house-terraced',
			'town house'         => 'townhouse',
			'townhouse'          => 'townhouse',
			'mews'               => 'townhouse',
			'bungalow'           => 'bungalow',
			'villa'              => 'villa',
			'cottage'            => 'cottage',
			'farm'               => 'farmhouse',
			'houseboat'          => 'houseboat',
			'duplex'             => 'duplex',
			'detached'           => 'house-detached',
			'apartment'          => 'apartment',
			'condo'              => 'apartment',
			'flat'               => 'apartment',
			'unit'               => 'apartment',
			'office'             => 'office',
			'retail'             => 'retail-unit',
			'shop'               => 'retail-unit',
			'warehouse'          => 'warehouse',
			'industrial'         => 'industrial-unit',
			'showroom'           => 'showroom',
			'hotel'              => 'hotel-guesthouse',
			'leisure'            => 'restaurant-cafe',
			'restaurant'         => 'restaurant-cafe',
			'mixed'              => 'mixed-use',
			'garage'             => 'garage-parking',
			'parking'            => 'garage-parking',
			'agricultural'       => 'agricultural-land',
			'development'        => 'development-site',
			'land'               => 'plot-land',
			'plot'               => 'plot-land',
			'house'              => 'house-detached',
		);
		foreach ( $rules as $word => $slug ) {
			if ( false !== strpos( str_replace( '-', ' ', $n ), $word ) || false !== strpos( str_replace( ' ', '', $n ), str_replace( ' ', '', $word ) ) ) {
				return $slug;
			}
		}
		return '';
	}

	/**
	 * Property types: known ones go to our own types (after()), the rest are copied by name.
	 *
	 * @param array<int, string>   $names
	 * @param array<string, mixed> $d
	 * @return array<string, mixed>
	 */
	private static function types( array $names, array $d ): array {
		foreach ( array_filter( $names ) as $name ) {
			$slug = self::type_slug( $name );
			if ( '' !== $slug ) {
				$d['re_types'][] = $slug;
			} else {
				$d['categories'][] = array( $name );
			}
		}
		return $d;
	}

	/** A size unit word => ours ('sqft' or 'sqm'), or ''. */
	private static function unit_word( string $raw ): string {
		$n = strtolower( str_replace( array( ' ', '_', '.' ), '', $raw ) );
		if ( in_array( $n, array( 'sqft', 'ft2', 'squarefeet', 'squarefoot', 'sqfeet' ), true ) ) {
			return 'sqft';
		}
		if ( in_array( $n, array( 'sqm', 'm2', 'm²', 'squaremeter', 'squaremetre', 'squaremeters', 'squaremetres' ), true ) ) {
			return 'sqm';
		}
		return '';
	}

	/**
	 * Our profile fields for a property, leaving out empty ones.
	 *
	 * @param array<string, string> $f
	 * @return array<string, string>
	 */
	private static function fields( array $f ): array {
		$p   = 'PPRealEstate_Properties';
		$map = array(
			'status'  => $p::STATUS_META,
			'period'  => $p::PERIOD_META,
			'beds'    => $p::BEDS_META,
			'baths'   => $p::BATHS_META,
			'size'    => $p::SIZE_META,
			'unit'    => $p::UNIT_META,
			'garage'  => $p::GARAGE_META,
			'year'    => $p::YEAR_META,
			'avail'   => $p::AVAIL_META,
			'deposit' => $p::DEPOSIT_META,
		);
		$out = array();
		foreach ( $f as $k => $v ) {
			$v = trim( (string) $v );
			if ( '' === $v ) {
				continue;
			}
			$out[ $map[ $k ] ?? $k ] = $v;
		}
		if ( isset( $out[ $p::PERIOD_META ] ) && 'rent' !== ( $f['status'] ?? '' ) && 'letagreed' !== ( $f['status'] ?? '' ) ) {
			unset( $out[ $p::PERIOD_META ] );
		}
		if ( isset( $out[ $p::YEAR_META ] ) && ! preg_match( '/^\d{4}$/', $out[ $p::YEAR_META ] ) ) {
			unset( $out[ $p::YEAR_META ] );
		}
		if ( isset( $out[ $p::AVAIL_META ] ) ) {
			$a = $out[ $p::AVAIL_META ];
			$t = ctype_digit( $a ) ? (int) $a : strtotime( $a );
			$out[ $p::AVAIL_META ] = $t ? gmdate( 'Y-m-d', $t ) : '';
			if ( '' === $out[ $p::AVAIL_META ] ) {
				unset( $out[ $p::AVAIL_META ] );
			}
		}
		return $out;
	}

	/* ===== Estatik ===== */

	/**
	 * @param array<string, mixed> $d
	 * @return array<string, mixed>
	 */
	public static function estatik( int $sid, WP_Post $post, array $d ): array {
		$d    = self::types( self::names( $sid, 'es_type' ), $d );
		$cats = array_map( 'strtolower', self::names( $sid, 'es_category' ) );
		$st   = array_map( 'strtolower', self::names( $sid, 'es_status' ) );
		$status = '';
		foreach ( $cats as $c ) {
			$status = $status ? $status : self::status_word( $c );
		}
		if ( in_array( 'sold', $st, true ) ) {
			$status = 'rent' === $status ? 'letagreed' : 'sold';
		}
		$opts = get_option( 'es_options', array() );
		$unit = is_array( $opts ) && ! empty( $opts['area_unit'] ) ? (string) $opts['area_unit'] : 'sq_ft';
		$size = self::num( self::m( $sid, 'es_property_area' ) );
		$city = '';
		$region = '';
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- reads Estatik's place terms while it may be switched off.
		$places = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT t.name, tm.meta_value AS kind FROM {$wpdb->term_relationships} r
				JOIN {$wpdb->term_taxonomy} tt ON tt.term_taxonomy_id = r.term_taxonomy_id
				JOIN {$wpdb->terms} t ON t.term_id = tt.term_id
				LEFT JOIN {$wpdb->termmeta} tm ON tm.term_id = t.term_id AND tm.meta_key = 'type'
				WHERE r.object_id = %d AND tt.taxonomy = 'es_location'",
				$sid
			)
		);
		foreach ( (array) $places as $pl ) {
			if ( 'locality' === $pl->kind ) {
				$city = (string) $pl->name;
			} elseif ( 'administrative_area_level_1' === $pl->kind ) {
				$region = (string) $pl->name;
			}
		}
		if ( '' !== $city ) {
			$d['locations'] = array( array_values( array_filter( array( $region, $city ) ) ) );
		}
		$price = '1' === self::m( $sid, 'es_property_call_for_price' ) ? '' : self::money( self::m( $sid, 'es_property_price' ) );
		$d['meta'] = self::fields(
			array(
				'price'    => $price,
				'status'   => $status,
				'period'   => self::period_word( implode( ' ', self::names( $sid, 'es_rent_period' ) ) ),
				'beds'     => self::num( self::m( $sid, 'es_property_bedrooms' ) ),
				'baths'    => self::num( self::m( $sid, 'es_property_bathrooms' ) ),
				'size'     => $size,
				'unit'     => '' !== $size ? self::unit_word( $unit ) : '',
				'garage'   => self::num( self::m( $sid, 'es_property_garage-spaces' ) ),
				'year'     => self::m( $sid, 'es_property_year_built' ),
				'address'  => self::m( $sid, 'es_property_address' ),
				'city'     => $city,
				'postcode' => self::m( $sid, 'es_property_postal_code' ),
			)
		);
		if ( is_numeric( self::m( $sid, 'es_property_latitude' ) ) && is_numeric( self::m( $sid, 'es_property_longitude' ) ) ) {
			$d['lat'] = self::m( $sid, 'es_property_latitude' );
			$d['lng'] = self::m( $sid, 'es_property_longitude' );
		}
		$d['featured']  = in_array( 'featured', array_map( 'strtolower', self::names( $sid, 'es_label' ) ), true );
		$d['amenities'] = array_merge( self::names( $sid, 'es_feature' ), self::names( $sid, 'es_amenity' ) );
		$gallery = array();
		foreach ( (array) get_post_meta( $sid, 'es_property_gallery', false ) as $g ) {
			if ( is_array( $g ) ) {
				$gallery = array_merge( $gallery, $g );
			} elseif ( is_string( $g ) && '' !== $g && '[' === $g[0] ) {
				$gallery = array_merge( $gallery, (array) json_decode( $g, true ) );
			} else {
				$gallery[] = $g;
			}
		}
		$d['image_ids'] = self::photos( $sid, array_map( 'intval', $gallery ) );
		return $d;
	}

	/* ===== Essential Real Estate ===== */

	/**
	 * @param array<string, mixed> $d
	 * @return array<string, mixed>
	 */
	public static function ere( int $sid, WP_Post $post, array $d ): array {
		$x      = 'real_estate_property_';
		$d      = self::types( self::names( $sid, 'property-type' ), $d );
		$status = '';
		foreach ( array_merge( self::names( $sid, 'property-status' ), self::names( $sid, 'property-label' ) ) as $n ) {
			$w = self::status_word( $n );
			// A Sold / Let agreed label wins over the plain For sale / For rent status.
			if ( '' === $status || in_array( $w, array( 'sold', 'letagreed', 'under' ), true ) ) {
				$status = '' !== $w ? ( 'sold' === $w && 'rent' === $status ? 'letagreed' : $w ) : $status;
			}
		}
		$opts  = get_option( 'ere_options', array() );
		$unit  = is_array( $opts ) && ! empty( $opts['measurement_units'] ) ? (string) $opts['measurement_units'] : 'SqFt';
		$size  = self::num( self::m( $sid, $x . 'size' ) );
		$loc   = get_post_meta( $sid, $x . 'location', true );
		$price = '1' === self::m( $sid, $x . 'price_on_call' ) ? '' : self::money( self::m( $sid, $x . 'price' ) );
		$city  = self::names( $sid, 'property-city' );
		$state = self::names( $sid, 'property-state' );
		if ( $city ) {
			$d['locations'] = array( array_values( array_filter( array( $state[0] ?? '', $city[0] ) ) ) );
		}
		$phone = '';
		$email = '';
		$how   = self::m( $sid, 'real_estate_agent_display_option' );
		if ( 'other_info' === $how ) {
			$phone = self::m( $sid, $x . 'other_contact_phone' );
			$email = self::m( $sid, $x . 'other_contact_mail' );
		} elseif ( 'author_info' !== $how && 'no' !== $how ) {
			$agent = (int) self::m( $sid, $x . 'agent' );
			if ( $agent ) {
				$phone = self::m( $agent, 'real_estate_agent_mobile_number' );
				$phone = '' !== $phone ? $phone : self::m( $agent, 'real_estate_agent_office_number' );
				$email = self::m( $agent, 'real_estate_agent_email' );
			}
		}
		$d['meta'] = self::fields(
			array(
				'price'    => $price,
				'status'   => $status,
				'period'   => self::period_word( self::m( $sid, $x . 'price_postfix' ) ),
				'beds'     => self::num( self::m( $sid, $x . 'bedrooms' ) ),
				'baths'    => self::num( self::m( $sid, $x . 'bathrooms' ) ),
				'size'     => $size,
				'unit'     => '' !== $size ? self::unit_word( $unit ) : '',
				'garage'   => self::num( self::m( $sid, $x . 'garage' ) ),
				'year'     => self::m( $sid, $x . 'year' ),
				'address'  => self::m( $sid, $x . 'address' ),
				'city'     => $city[0] ?? '',
				'postcode' => self::m( $sid, $x . 'zip' ),
				'phone'    => $phone,
				'email'    => is_email( $email ) ? $email : '',
			)
		);
		if ( is_array( $loc ) && ! empty( $loc['location'] ) && false !== strpos( (string) $loc['location'], ',' ) ) {
			list( $lat, $lng ) = array_map( 'trim', explode( ',', (string) $loc['location'], 2 ) );
			if ( is_numeric( $lat ) && is_numeric( $lng ) ) {
				$d['lat'] = $lat;
				$d['lng'] = $lng;
			}
		}
		$d['featured']  = '1' === self::m( $sid, $x . 'featured' );
		$d['amenities'] = self::names( $sid, 'property-feature' );
		$d['image_ids'] = self::photos( $sid, array_filter( array_map( 'intval', explode( '|', self::m( $sid, $x . 'images' ) ) ) ) );
		if ( 'hidden' === $post->post_status || 'expired' === $post->post_status ) {
			$d['status'] = 'draft';
		}
		return $d;
	}

	/* ===== Easy Property Listings ===== */

	/** Its "yes" tick boxes that match our amenities. */
	const EPL_AMENITIES = array(
		'property_pool'               => 'swimming-pool',
		'property_air_conditioning'   => 'air-conditioning',
		'property_security_system'    => 'security-system',
		'property_balcony'            => 'balcony',
		'property_dishwasher'         => 'dishwasher',
		'property_gym'                => 'gym',
		'property_broadband'          => 'wifi',
		'property_pay_tv'             => 'tv-cable',
		'property_open_fire_place'    => 'fireplace',
		'property_gas_heating'        => 'heating',
		'property_ducted_heating'     => 'heating',
		'property_hydronic_heating'   => 'heating',
		'property_secure_parking'     => 'parking',
		'property_outdoor_entertaining' => 'barbeque',
	);

	/**
	 * @param array<string, mixed> $d
	 * @return array<string, mixed>
	 */
	public static function epl( int $sid, WP_Post $post, array $d ): array {
		$type    = $post->post_type;
		$state   = strtolower( self::m( $sid, 'property_status' ) );
		$com     = in_array( $type, array( 'commercial', 'commercial_land', 'business' ), true );
		$renting = 'rental' === $type || ( $com && 'lease' === self::m( $sid, 'property_com_listing_type' ) );
		if ( 'rental' === $type ) {
			$price  = self::money( self::m( $sid, 'property_rent' ) );
			$period = self::period_word( self::m( $sid, 'property_rent_period' ) );
		} elseif ( $renting ) {
			$price  = self::money( self::m( $sid, 'property_com_rent' ) );
			$period = 'pa';
		} else {
			$price  = self::money( self::m( $sid, 'property_price' ) );
			$period = '';
		}
		if ( 'sold' === $state ) {
			$status = 'sold';
		} elseif ( 'leased' === $state ) {
			$status = 'letagreed';
		} elseif ( ! $renting && 'yes' === strtolower( self::m( $sid, 'property_under_offer' ) ) ) {
			$status = 'under';
		} else {
			$status = $renting ? 'rent' : 'sale';
		}
		if ( in_array( $state, array( 'withdrawn', 'offmarket', 'deleted' ), true ) ) {
			$d['status'] = 'draft';
		}
		$names = array();
		foreach ( array( 'property_category', 'property_commercial_category', 'property_rural_category', 'property_land_category' ) as $k ) {
			foreach ( (array) get_post_meta( $sid, $k, true ) as $v ) {
				if ( is_scalar( $v ) && '' !== trim( (string) $v ) ) {
					// "DuplexSemi-detached" and "BlockOfUnits" => readable words.
					$names[] = trim( preg_replace( '/(?<=[a-z])(?=[A-Z])/', ' ', (string) $v ) );
				}
			}
		}
		if ( 'land' === $type || 'commercial_land' === $type ) {
			$names = $names ? $names : array( 'Land' );
		}
		$d    = self::types( $names, $d );
		$size = self::num( self::m( $sid, 'property_building_area' ) );
		$unit = self::unit_word( str_replace( 'squareMeter', 'sqm', self::m( $sid, 'property_building_area_unit' ) ) );
		if ( '' === $unit ) {
			$size = '';
		}
		$garage = (int) self::num( self::m( $sid, 'property_garage' ) ) + (int) self::num( self::m( $sid, 'property_carport' ) );
		$street = trim( implode( ' ', array_filter( array( self::m( $sid, 'property_address_sub_number' ) ? self::m( $sid, 'property_address_sub_number' ) . '/' : '', self::m( $sid, 'property_address_street_number' ), self::m( $sid, 'property_address_street' ) ) ) ) );
		$street = str_replace( '/ ', '/', $street );
		$city   = self::m( $sid, 'property_address_city' );
		$city   = '' !== $city ? $city : self::m( $sid, 'property_address_suburb' );
		$region = self::m( $sid, 'property_address_state' );
		if ( '' !== $city ) {
			$d['locations'] = array( array_values( array_filter( array( $region, $city ) ) ) );
		}
		$d['meta'] = self::fields(
			array(
				'price'    => $price,
				'status'   => $status,
				'period'   => $period,
				'beds'     => self::num( self::m( $sid, 'property_bedrooms' ) ),
				'baths'    => self::num( self::m( $sid, 'property_bathrooms' ) ),
				'size'     => $size,
				'unit'     => '' !== $size ? $unit : '',
				'garage'   => $garage > 0 ? (string) $garage : '',
				'year'     => self::m( $sid, 'property_year_built' ),
				'avail'    => self::m( $sid, 'property_date_available' ),
				'deposit'  => self::money( self::m( $sid, 'property_bond' ) ),
				'address'  => $street,
				'city'     => $city,
				'postcode' => self::m( $sid, 'property_address_postal_code' ),
			)
		);
		$co = self::m( $sid, 'property_address_coordinates' );
		if ( false !== strpos( $co, ',' ) ) {
			list( $lat, $lng ) = array_map( 'trim', explode( ',', trim( $co, '() ' ), 2 ) );
			if ( is_numeric( $lat ) && is_numeric( $lng ) ) {
				$d['lat'] = $lat;
				$d['lng'] = $lng;
			}
		}
		$d['featured'] = 'yes' === strtolower( self::m( $sid, 'property_featured' ) );
		$amen          = self::names( $sid, 'tax_feature' );
		foreach ( self::EPL_AMENITIES as $k => $slug ) {
			if ( 'yes' === strtolower( self::m( $sid, $k ) ) ) {
				$amen[] = '#' . $slug;
			}
		}
		$d['amenities'] = $amen;
		$order          = array_filter( array_map( 'intval', explode( ',', self::m( $sid, 'epl_slides_order' ) ) ) );
		$d['image_ids'] = self::photos( $sid, $order );
		return $d;
	}

	/* ===== Property Hive ===== */

	/**
	 * @param array<string, mixed> $d
	 * @return array<string, mixed>
	 */
	public static function propertyhive( int $sid, WP_Post $post, array $d ): array {
		$dept = self::m( $sid, '_department' );
		$base = $dept;
		$custom = get_option( 'propertyhive_custom_departments', array() );
		if ( is_array( $custom ) && ! empty( $custom[ $dept ]['based_on'] ) ) {
			$base = (string) $custom[ $dept ]['based_on'];
		}
		$poa  = 'yes' === self::m( $sid, '_poa' );
		$size = '';
		$unit = '';
		if ( 'residential-lettings' === $base ) {
			$renting = true;
			$price   = $poa ? '' : self::money( self::m( $sid, '_rent' ) );
			$period  = self::period_word( self::m( $sid, '_rent_frequency' ) );
		} elseif ( 'commercial' === $base ) {
			$renting = 'yes' !== self::m( $sid, '_for_sale' ) && 'yes' === self::m( $sid, '_to_rent' );
			$price   = $renting
				? ( 'yes' === self::m( $sid, '_rent_poa' ) ? '' : self::money( self::m( $sid, '_rent_from' ) ) )
				: ( 'yes' === self::m( $sid, '_price_poa' ) ? '' : self::money( self::m( $sid, '_price_from' ) ) );
			$period  = $renting ? self::period_word( self::m( $sid, '_rent_units' ) ) : '';
			$unit    = self::unit_word( self::m( $sid, '_floor_area_units' ) );
			$size    = '' !== $unit ? self::num( self::m( $sid, '_floor_area_from' ) ) : '';
		} else {
			$renting = false;
			$price   = $poa ? '' : self::money( self::m( $sid, '_price' ) );
			$period  = '';
		}
		$status = $renting ? 'rent' : 'sale';
		foreach ( self::names( $sid, 'availability' ) as $n ) {
			$w = self::status_word( $n );
			if ( in_array( $w, array( 'sold', 'letagreed', 'under' ), true ) ) {
				$status = 'sold' === $w && $renting ? 'letagreed' : $w;
			}
		}
		if ( 'yes' !== self::m( $sid, '_on_market' ) && 'publish' === $d['status'] ) {
			$d['status'] = 'draft';
		}
		$types = self::names( $sid, 'property_type' );
		$d     = self::types( $types ? $types : self::names( $sid, 'commercial_property_type' ), $d );
		$street = trim( self::m( $sid, '_address_name_number' ) . ' ' . self::m( $sid, '_address_street' ) );
		$city   = self::m( $sid, '_address_three' );
		$city   = '' !== $city ? $city : self::m( $sid, '_address_two' );
		if ( '' !== $city ) {
			$d['locations'] = array( array_values( array_filter( array( self::m( $sid, '_address_four' ), $city ) ) ) );
		}
		$d['meta'] = self::fields(
			array(
				'price'    => $price,
				'status'   => $status,
				'period'   => $period,
				'beds'     => self::num( self::m( $sid, '_bedrooms' ) ),
				'baths'    => self::num( self::m( $sid, '_bathrooms' ) ),
				'size'     => $size,
				'unit'     => '' !== $size ? $unit : '',
				'avail'    => self::m( $sid, '_available_date' ),
				'deposit'  => self::money( self::m( $sid, '_deposit' ) ),
				'address'  => $street,
				'city'     => $city,
				'postcode' => self::m( $sid, '_address_postcode' ),
			)
		);
		if ( is_numeric( self::m( $sid, '_latitude' ) ) && is_numeric( self::m( $sid, '_longitude' ) ) && 0.0 !== (float) self::m( $sid, '_latitude' ) ) {
			$d['lat'] = self::m( $sid, '_latitude' );
			$d['lng'] = self::m( $sid, '_longitude' );
		}
		$d['featured'] = 'yes' === self::m( $sid, '_featured' );
		// The full description lives in its own fields, not the post content.
		if ( '' === trim( wp_strip_all_tags( $d['content'] ) ) ) {
			$parts = array();
			$n     = (int) self::m( $sid, '_descriptions' );
			for ( $i = 0; $i < min( $n, 20 ); $i++ ) {
				$name = self::m( $sid, '_description_name_' . $i );
				$text = self::m( $sid, '_description_' . $i );
				if ( '' !== $text ) {
					$parts[] = ( '' !== $name ? '<h3>' . esc_html( $name ) . '</h3>' : '' ) . wpautop( $text );
				}
			}
			$d['content'] = $parts ? implode( "\n", $parts ) : (string) $post->post_excerpt;
		}
		$amen = self::names( $sid, 'property_feature' );
		$n    = (int) self::m( $sid, '_features' );
		for ( $i = 0; $i < min( $n, 40 ); $i++ ) {
			$f = self::m( $sid, '_feature_' . $i );
			if ( '' !== $f ) {
				$amen[] = $f;
			}
		}
		foreach ( array_merge( self::names( $sid, 'outside_space' ), self::names( $sid, 'parking' ) ) as $f ) {
			$amen[] = $f;
		}
		$d['amenities'] = $amen;
		$photos         = get_post_meta( $sid, '_photos', true );
		$d['image_ids'] = self::photos( $sid, is_array( $photos ) ? array_map( 'intval', $photos ) : array() );
		$urls           = get_post_meta( $sid, '_photo_urls', true );
		if ( is_array( $urls ) ) {
			foreach ( $urls as $u ) {
				$u = is_array( $u ) ? (string) ( $u['url'] ?? '' ) : (string) $u;
				if ( wp_http_validate_url( $u ) ) {
					$d['image_urls'][] = $u;
				}
			}
		}
		return $d;
	}

	/* ===== After each copy ===== */

	/** A feature name => our amenity slug when it is one of ours ("Swimming pool", "Wi-Fi"…), else ''. */
	private static function amenity_slug( string $name ): string {
		$s     = sanitize_title( $name );
		$known = array_keys( PPRealEstate_Properties::amenity_defaults() );
		if ( in_array( $s, $known, true ) ) {
			return $s;
		}
		$alias = array(
			'pool'            => 'swimming-pool',
			'air-conditioner' => 'air-conditioning',
			'aircon'          => 'air-conditioning',
			'cable-tv'        => 'tv-cable',
			'wi-fi'           => 'wifi',
			'internet'        => 'wifi',
			'lift'            => 'elevator',
			'washing-machine' => 'washer',
			'tumble-dryer'    => 'dryer',
			'fridge'          => 'refrigerator',
			'off-road-parking' => 'parking',
			'driveway'        => 'parking',
			'garden'          => 'garden',
			'south-facing-garden' => 'garden',
			'bbq'             => 'barbeque',
			'barbecue'        => 'barbeque',
			'central-heating' => 'heating',
			'gas-central-heating' => 'heating',
			'ensuite'         => 'en-suite',
			'alarm'           => 'security-system',
			'burglar-alarm'   => 'security-system',
		);
		return $alias[ $s ] ?? '';
	}

	/**
	 * Our own property types and amenities, and the bedroom band, once the property is written.
	 *
	 * @param array<string, mixed> $d
	 */
	public static function after( int $id, array $d ): void {
		$cats = array();
		foreach ( (array) ( $d['re_types'] ?? array() ) as $slug ) {
			$t = PPRealEstate_Properties::category( (string) $slug );
			if ( $t ) {
				$cats[] = $t;
			}
		}
		if ( $cats ) {
			wp_set_object_terms( $id, $cats, PPRealEstate_Post_Types::TAX_CATEGORY, true );
		}
		$tax  = PPRealEstate_Properties::TAX_AMENITY;
		$have = array();
		foreach ( (array) ( $d['amenities'] ?? array() ) as $name ) {
			$name = trim( (string) $name );
			if ( '' === $name ) {
				continue;
			}
			$slug = 0 === strpos( $name, '#' ) ? substr( $name, 1 ) : self::amenity_slug( $name );
			if ( '' !== $slug ) {
				$labels = PPRealEstate_Properties::amenity_defaults();
				if ( ! term_exists( $slug, $tax ) ) {
					wp_insert_term( $labels[ $slug ] ?? $name, $tax, array( 'slug' => $slug ) );
				}
				$have[] = $slug;
			} else {
				// Their own features become new amenities the owner can keep or delete.
				$found = term_exists( $name, $tax );
				if ( ! $found ) {
					$found = wp_insert_term( $name, $tax );
				}
				if ( ! is_wp_error( $found ) && $found ) {
					$t = get_term( (int) ( is_array( $found ) ? $found['term_id'] : $found ), $tax );
					if ( $t instanceof WP_Term ) {
						$have[] = $t->slug;
					}
				}
			}
		}
		if ( $have ) {
			wp_set_object_terms( $id, array_values( array_unique( $have ) ), $tax );
		}
		PPRealEstate_Properties::sync_band( $id, (string) get_post_meta( $id, PPRealEstate_Properties::BEDS_META, true ) );
	}
}
