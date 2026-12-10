<?php
/**
 * Maps: the bundled Leaflet library, the front-end map script and the admin pin
 * picker. Maps are off until the site owner ticks Settings > Maps. Tiles come
 * from OpenStreetMap (filter
 * `pprealestate_map_tiles` to use another provider); nothing else is loaded
 * from outside the site.
 *
 * @package PremiumPress
 */

defined( 'ABSPATH' ) || exit;

final class PPRealEstate_Map {

	public function register(): void {
		add_action( 'init', array( $this, 'register_assets' ), 5 );
		add_action( 'admin_enqueue_scripts', array( $this, 'admin_assets' ) );
	}

	/** Maps load tiles from an outside server, so they stay off until the site owner turns them on. */
	public static function enabled(): bool {
		return PPRealEstate_Settings::get()['maps'];
	}

	/** @return array{url:string, attribution:string, maxZoom:int} */
	public static function tiles(): array {
		return (array) apply_filters(
			'pprealestate_map_tiles',
			array(
				'url'         => 'https://tile.openstreetmap.org/{z}/{x}/{y}.png',
				'attribution' => '&copy; <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a> contributors',
				'maxZoom'     => 19,
			)
		);
	}

	public function register_assets(): void {
		$v = PPREALESTATE_URL . 'assets/vendor/leaflet/';
		wp_register_style( 'pprealestate-leaflet', $v . 'leaflet.css', array(), '1.9.4' );
		wp_register_script( 'pprealestate-leaflet', $v . 'leaflet.js', array(), '1.9.4', true );
		wp_register_script( 'pprealestate-map', PPREALESTATE_URL . 'assets/js/map.js', array( 'pprealestate-leaflet' ), PPREALESTATE_VERSION, true );
		wp_localize_script(
			'pprealestate-map',
			'pprealestateMap',
			array(
				'tiles'  => self::enabled() ? self::tiles() : array(),
				'icons'  => $v . 'images/',
				'labels' => array(
					'locating'  => __( 'Finding you…', 'premiumpress-real-estate' ),
					'located'   => __( 'Using your location', 'premiumpress-real-estate' ),
					'locateErr' => __( 'Your location isn\'t available. Check your browser\'s permission, or type a place instead.', 'premiumpress-real-estate' ),
				),
			)
		);
	}

	/** Load the map on the current page. */
	public static function enqueue(): void {
		wp_enqueue_style( 'pprealestate-leaflet' );
		wp_enqueue_script( 'pprealestate-map' );
	}

	/**
	 * Map container markup. Points: [ { lat, lng, title, url, meta } ].
	 *
	 * @param array<int, array<string, mixed>> $points
	 */
	public static function markup( array $points, string $class = '', string $label = '' ): string {
		if ( ! $points || ! self::enabled() ) {
			return '';
		}
		self::enqueue();
		return sprintf(
			'<div class="ppd-map %1$s" data-points="%2$s" role="region" aria-label="%3$s"></div>',
			esc_attr( $class ),
			esc_attr( (string) wp_json_encode( $points ) ),
			esc_attr( '' !== $label ? $label : __( 'Map', 'premiumpress-real-estate' ) )
		);
	}

	/**
	 * Map point for one listing, or null when it has no coordinates.
	 *
	 * @return array<string, mixed>|null
	 */
	public static function point( int $post_id ): ?array {
		$c = PPRealEstate_Listing::coords( $post_id );
		if ( ! $c ) {
			return null;
		}
		return array(
			'lat'   => $c['lat'],
			'lng'   => $c['lng'],
			'title' => html_entity_decode( get_the_title( $post_id ), ENT_QUOTES, 'UTF-8' ),
			'url'   => get_permalink( $post_id ),
			'meta'  => PPRealEstate_Listing::place( $post_id ),
		);
	}

	/** Pin picker in the Location box. */
	public function admin_assets(): void {
		$screen = get_current_screen();
		$ours = class_exists( 'PPRealEstate_Admin_Editor' ) && PPRealEstate_Admin_Editor::is_editor();
		if ( ( ! $ours && ( ! $screen || 'post' !== $screen->base || PPRealEstate_Post_Types::TYPE !== $screen->post_type ) ) || ! PPRealEstate_Profiles::has_section( 'location' ) || ! self::enabled() ) {
			return;
		}
		wp_enqueue_style( 'pprealestate-leaflet' );
		wp_enqueue_script( 'pprealestate-admin-map', PPREALESTATE_URL . 'assets/js/admin-map.js', array( 'pprealestate-leaflet' ), PPREALESTATE_VERSION, true );
		wp_localize_script(
			'pprealestate-admin-map',
			'pprealestateAdminMap',
			array(
				'tiles'   => self::tiles(),
				'icons'   => PPREALESTATE_URL . 'assets/vendor/leaflet/images/',
				'lookup'  => PPRealEstate_Geo::lookup_enabled(),
				'ajax'    => admin_url( 'admin-ajax.php' ),
				'action'  => PPRealEstate_Geo::AJAX_ACTION,
				'nonce'   => wp_create_nonce( PPRealEstate_Geo::AJAX_ACTION ),
				'labels'  => array(
					'finding' => __( 'Looking up…', 'premiumpress-real-estate' ),
					'noAddr'  => __( 'Enter an address first.', 'premiumpress-real-estate' ),
					'failed'  => __( 'Lookup failed. Drag the pin instead.', 'premiumpress-real-estate' ),
					'find'    => __( 'Find on map from the address', 'premiumpress-real-estate' ),
					'help'    => __( 'Click the map or drag the pin to set the exact spot.', 'premiumpress-real-estate' ),
				),
			)
		);
	}
}
