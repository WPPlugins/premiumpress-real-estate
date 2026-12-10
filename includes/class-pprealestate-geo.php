<?php
/**
 * Places and distances: address lookup (opt-in), distance units, and the
 * haversine SQL used by radius search.
 *
 * Address lookup sends an address to OpenStreetMap's Nominatim service, so it is
 * OFF until the site owner turns it on (Settings ▸ Address lookup), and the
 * readme discloses it. Results are cached, and requests identify the site as
 * Nominatim's usage policy asks.
 *
 * @package PremiumPress
 */

defined( 'ABSPATH' ) || exit;

final class PPRealEstate_Geo {

	/** New place lookups one visitor may start per hour. */
	const VISITOR_LIMIT = 20;

	const NOMINATIM   = 'https://nominatim.openstreetmap.org/search';
	const CACHE_TTL   = MONTH_IN_SECONDS;
	const AJAX_ACTION = 'pprealestate_geocode';

	public function register(): void {
		// After PPRealEstate_Meta has saved the address (priority 10).
		add_action( 'save_post_' . PPRealEstate_Post_Types::TYPE, array( $this, 'fill_coords' ), 20, 2 );
		add_action( 'wp_ajax_' . self::AJAX_ACTION, array( $this, 'ajax_geocode' ) );
	}

	public static function lookup_enabled(): bool {
		return PPRealEstate_Profiles::has_section( 'location' ) && PPRealEstate_Settings::get()['geocode'];
	}

	/** 'km' or 'mi'. */
	public static function units(): string {
		return PPRealEstate_Settings::get()['units'];
	}

	public static function to_km( float $distance ): float {
		return 'mi' === self::units() ? $distance * 1.609344 : $distance;
	}

	/** "1.2 km" / "3 mi" from a distance in km. */
	public static function format_km( float $km ): string {
		$d = 'mi' === self::units() ? $km / 1.609344 : $km;
		$n = number_format_i18n( $d, $d < 10 ? 1 : 0 );
		/* translators: %s: distance number */
		return 'mi' === self::units() ? sprintf( __( '%s mi', 'premiumpress-real-estate' ), $n ) : sprintf( __( '%s km', 'premiumpress-real-estate' ), $n );
	}

	/** A whole-number search radius in the site's units, e.g. "5 mi". */
	public static function format_radius( int $radius ): string {
		/* translators: %d: search radius */
		return 'mi' === self::units() ? sprintf( __( '%d mi', 'premiumpress-real-estate' ), $radius ) : sprintf( __( '%d km', 'premiumpress-real-estate' ), $radius );
	}

	/**
	 * Coordinates for a place name or address, or null. Only when lookup is on.
	 *
	 * @return array{lat:float, lng:float, label:string}|null
	 */
	public static function geocode( string $query ): ?array {
		$query = trim( $query );
		if ( '' === $query || ! self::lookup_enabled() ) {
			return null;
		}

		$key    = 'pprealestate_geo_' . md5( strtolower( $query ) );
		$cached = get_transient( $key );
		if ( is_array( $cached ) ) {
			return $cached ? $cached : null; // An empty array caches "not found".
		}

		$response = wp_remote_get(
			add_query_arg(
				array(
					'q'      => $query,
					'format' => 'jsonv2',
					'limit'  => 1,
				),
				self::NOMINATIM
			),
			array(
				'timeout'    => 8,
				'user-agent' => 'PremiumPress/' . PPREALESTATE_VERSION . ' (' . home_url( '/' ) . ')',
				'headers'    => array( 'Accept-Language' => str_replace( '_', '-', get_locale() ) ),
			)
		);

		if ( is_wp_error( $response ) || 200 !== (int) wp_remote_retrieve_response_code( $response ) ) {
			return null; // Don't cache failures; try again next time.
		}

		$rows   = json_decode( (string) wp_remote_retrieve_body( $response ), true );
		$result = array();
		if ( is_array( $rows ) && isset( $rows[0]['lat'], $rows[0]['lon'] ) ) {
			$result = array(
				'lat'   => (float) $rows[0]['lat'],
				'lng'   => (float) $rows[0]['lon'],
				'label' => (string) ( $rows[0]['display_name'] ?? $query ),
			);
		}
		// A place that wasn't found is remembered for a day only.
		set_transient( $key, $result, $result ? self::CACHE_TTL : DAY_IN_SECONDS );
		return $result ? $result : null;
	}

	/**
	 * A visitor's search: answers already looked up come straight from the cache;
	 * new lookups are limited per visitor and to one a second for the whole site,
	 * as OpenStreetMap's usage policy asks.
	 *
	 * @return array{lat:float, lng:float, label:string}|null
	 */
	public static function geocode_for_visitor( string $query ): ?array {
		$query = trim( $query );
		if ( '' === $query || ! self::lookup_enabled() ) {
			return null;
		}
		$cached = get_transient( 'pprealestate_geo_' . md5( strtolower( $query ) ) );
		if ( is_array( $cached ) ) {
			return $cached ? $cached : null;
		}
		$ip    = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
		$who   = 'pprealestate_rl_geo_' . md5( $ip . wp_salt( 'nonce' ) );
		$count = (int) get_transient( $who );
		if ( $count >= self::VISITOR_LIMIT || get_transient( 'pprealestate_geo_busy' ) ) {
			return null;
		}
		set_transient( $who, $count + 1, HOUR_IN_SECONDS );
		set_transient( 'pprealestate_geo_busy', 1, 1 );
		return self::geocode( $query );
	}

	/**
	 * Fill in missing coordinates from the address when a listing is saved.
	 *
	 * @param int     $post_id
	 * @param WP_Post $post
	 */
	public function fill_coords( $post_id, $post ): void {
		if ( ! self::lookup_enabled() || wp_is_post_revision( $post_id ) || ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) || PPRealEstate_Porting::$writing ) {
			return; // Imports look addresses up afterwards, in paced batches.
		}
		if ( PPRealEstate_Listing::coords( (int) $post_id ) ) {
			return;
		}
		$address = PPRealEstate_Listing::address( (int) $post_id );
		$found   = '' !== $address ? self::geocode( $address ) : null;
		if ( $found ) {
			update_post_meta( $post_id, 'lat', (string) $found['lat'] );
			update_post_meta( $post_id, 'lng', (string) $found['lng'] );
		}
	}

	/** Admin "Find on map" button in the Location box. */
	public function ajax_geocode(): void {
		check_ajax_referer( self::AJAX_ACTION );
		if ( ! current_user_can( 'edit_posts' ) ) {
			wp_send_json_error( null, 403 );
		}
		$q     = isset( $_POST['q'] ) ? sanitize_text_field( wp_unslash( $_POST['q'] ) ) : '';
		$found = self::geocode( $q );
		if ( $found ) {
			wp_send_json_success( $found );
		}
		wp_send_json_error( array( 'message' => __( 'That address could not be found. Try adding the town or postcode, or drag the pin instead.', 'premiumpress-real-estate' ) ) );
	}

	/**
	 * SQL for the distance in km from a point to each post, using the `lat`/`lng`
	 * meta joined as `ppdlat`/`ppdlng`. LEAST(1, …) guards acos() against rounding.
	 */
	public static function distance_sql( float $lat, float $lng ): string {
		global $wpdb;
		return $wpdb->prepare(
			'(6371 * acos(LEAST(1, cos(radians(%f)) * cos(radians(ppdlat.meta_value)) * cos(radians(ppdlng.meta_value) - radians(%f)) + sin(radians(%f)) * sin(radians(ppdlat.meta_value)))))',
			$lat,
			$lng,
			$lat
		);
	}

	/** Great-circle distance in km (PHP side, for labels). */
	public static function distance_km( float $lat1, float $lng1, float $lat2, float $lng2 ): float {
		$d_lat = deg2rad( $lat2 - $lat1 );
		$d_lng = deg2rad( $lng2 - $lng1 );
		$a     = sin( $d_lat / 2 ) ** 2 + cos( deg2rad( $lat1 ) ) * cos( deg2rad( $lat2 ) ) * sin( $d_lng / 2 ) ** 2;
		return 6371 * 2 * asin( min( 1.0, sqrt( $a ) ) );
	}
}
