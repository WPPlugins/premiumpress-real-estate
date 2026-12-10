<?php
/**
 * Search: the "Directory Search" block and `[pprealestate_search]` shortcode.
 *
 * One form (keyword, category, location, near + radius, "use my location")
 * submitted by GET to the same page, then the results as a map plus a card grid.
 * Everything is read from the query string, so result pages can be linked and
 * bookmarked. Radius search uses the listings' `lat`/`lng` meta; listings
 * without coordinates are left out of radius results but appear otherwise.
 *
 * @package PremiumPress
 */

defined( 'ABSPATH' ) || exit;

final class PPRealEstate_Search {

	const PAGE_VAR = 'pp_page';
	const RADII    = array( 5, 10, 25, 50, 100 );

	public function register(): void {
		add_shortcode( 'pprealestate_search', array( $this, 'shortcode' ) );
		add_action( 'init', array( $this, 'block' ) );
		add_filter( 'posts_clauses', array( $this, 'radius_clauses' ), 10, 2 );
	}

	public function block(): void {
		register_block_type(
			PPREALESTATE_DIR . 'blocks/search',
			array( 'render_callback' => array( __CLASS__, 'render_block' ) )
		);
	}

	/** @param array<string, mixed> $attributes */
	public static function render_block( $attributes ): string {
		return '<div ' . get_block_wrapper_attributes() . '>' . self::render( is_array( $attributes ) ? $attributes : array() ) . '</div>';
	}

	/** @param array<string, mixed>|string $atts */
	public function shortcode( $atts ): string {
		$atts = shortcode_atts(
			array(
				'number'  => 12,
				'columns' => 3,
				'map'     => 'true',
			),
			is_array( $atts ) ? $atts : array(),
			'pprealestate_search'
		);
		$atts['map'] = filter_var( $atts['map'], FILTER_VALIDATE_BOOLEAN );
		return self::render( $atts );
	}

	/**
	 * The visitor's search, read from the query string and cleaned.
	 *
	 * On a category, location or tag page, that term is the starting filter.
	 *
	 * @return array{q:string, cat:string, loc:string, tag:string, near:string, lat:?float, lng:?float, radius:int, sort:string, page:int}
	 */
	public static function request(): array {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- a public, read-only search form.
		$get    = wp_unslash( $_GET );
		$radius = isset( $get['pp_radius'] ) ? absint( $get['pp_radius'] ) : 25;
		$lat    = isset( $get['pp_lat'] ) && is_numeric( $get['pp_lat'] ) ? (float) $get['pp_lat'] : null;
		$lng    = isset( $get['pp_lng'] ) && is_numeric( $get['pp_lng'] ) ? (float) $get['pp_lng'] : null;
		if ( null === $lat || null === $lng || abs( $lat ) > 90 || abs( $lng ) > 180 ) {
			$lat = null;
			$lng = null;
		}
		$out = array(
			'q'      => isset( $get['pp_q'] ) ? sanitize_text_field( (string) $get['pp_q'] ) : '',
			'cat'    => isset( $get['pp_cat'] ) ? sanitize_title( (string) $get['pp_cat'] ) : '',
			'loc'    => isset( $get['pp_loc'] ) ? sanitize_title( (string) $get['pp_loc'] ) : '',
			'near'   => isset( $get['pp_near'] ) ? sanitize_text_field( (string) $get['pp_near'] ) : '',
			'lat'    => $lat,
			'lng'    => $lng,
			'radius' => in_array( $radius, self::RADII, true ) ? $radius : 25,
			'sort'   => isset( $get['pp_sort'] ) && in_array( $get['pp_sort'], array_keys( self::sorts( true ) ), true ) ? (string) $get['pp_sort'] : '',
			'page'   => isset( $get[ self::PAGE_VAR ] ) ? max( 1, absint( $get[ self::PAGE_VAR ] ) ) : 1,
			'tag'    => '',
			'f'      => array(),
		);
		foreach ( self::filters() as $key => $filter ) {
			if ( 'range' === $filter['type'] ) {
				foreach ( array( 'min', 'max' ) as $end ) {
					$raw = isset( $get[ 'pp_' . $key . '_' . $end ] ) ? str_replace( array( ',', ' ' ), '', (string) $get[ 'pp_' . $key . '_' . $end ] ) : '';
					$out['f'][ $key . '_' . $end ] = is_numeric( $raw ) && (float) $raw >= 0 ? (string) ( $raw + 0 ) : '';
				}
			} else {
				$raw    = isset( $get[ 'pp_' . $key ] ) ? sanitize_text_field( (string) $get[ 'pp_' . $key ] ) : '';
				$values = array_keys( 'min' === $filter['type'] ? $filter['options'] : PPRealEstate_Profiles::options( $filter['def'] ) );
				$out['f'][ $key ] = in_array( $raw, array_map( 'strval', $values ), true ) ? $raw : '';
			}
		}
		// phpcs:enable
		$term = self::archive_term();
		if ( $term ) {
			if ( PPRealEstate_Post_Types::TAX_CATEGORY === $term->taxonomy && ! isset( $get['pp_cat'] ) ) {
				$out['cat'] = $term->slug;
			} elseif ( PPRealEstate_Post_Types::TAX_LOCATION === $term->taxonomy && ! isset( $get['pp_loc'] ) ) {
				$out['loc'] = $term->slug;
			} elseif ( PPRealEstate_Post_Types::TAX_TAG === $term->taxonomy ) {
				$out['tag'] = $term->slug;
			}
		}
		return $out;
	}

	/** The category, location or tag whose page this is, if any. */
	public static function archive_term(): ?WP_Term {
		if ( ! is_tax( array( PPRealEstate_Post_Types::TAX_CATEGORY, PPRealEstate_Post_Types::TAX_LOCATION, PPRealEstate_Post_Types::TAX_TAG ) ) ) {
			return null;
		}
		$t = get_queried_object();
		return $t instanceof WP_Term ? $t : null;
	}

	/**
	 * The active profile's search filters, each with its field definition.
	 *
	 * @return array<string, array{type:string, def:array<string, mixed>, label:string}>
	 */
	public static function filters(): array {
		$p      = PPRealEstate_Profiles::current();
		$fields = (array) $p['fields'];
		$out    = array();
		foreach ( (array) ( $p['filters'] ?? array() ) as $f ) {
			$key = (string) ( $f['field'] ?? '' );
			if ( '' === $key || ! isset( $fields[ $key ] ) ) {
				continue;
			}
			$type        = (string) ( $f['type'] ?? '' );
			$out[ $key ] = array(
				'type'    => in_array( $type, array( 'range', 'min' ), true ) ? $type : 'select',
				'def'     => (array) $fields[ $key ],
				'label'   => (string) ( $f['label'] ?? $fields[ $key ]['label'] ),
				// A 'min' filter lists its own steps (value => label), e.g. 2 => "2+".
				'options' => array_map( 'strval', (array) ( $f['options'] ?? array() ) ),
			);
		}
		return $out;
	}

	/**
	 * Sort options: the shared ones plus the profile's own (e.g. price low to high).
	 *
	 * @return array<string, array<string, string>>
	 */
	public static function sorts( bool $with_nearest = false ): array {
		$out = array(
			'newest' => array( 'label' => __( 'Newest', 'premiumpress-real-estate' ) ),
		);
		$out += (array) ( PPRealEstate_Profiles::current()['sorts'] ?? array() );
		$out['title'] = array( 'label' => __( 'Name A–Z', 'premiumpress-real-estate' ) );
		if ( PPRealEstate_Engage::reviews_on() ) {
			$out['rating'] = array( 'label' => __( 'Highest rated', 'premiumpress-real-estate' ) );
		}
		if ( $with_nearest ) {
			$out = array( 'nearest' => array( 'label' => __( 'Nearest', 'premiumpress-real-estate' ) ) ) + $out;
		}
		return $out;
	}

	/** @param array<string, mixed> $atts */
	public static function render( array $atts ): string {
		$number   = max( 1, min( 48, (int) ( $atts['number'] ?? 12 ) ) );
		$columns  = max( 1, min( 4, (int) ( $atts['columns'] ?? 3 ) ) );
		$show_map = ! isset( $atts['map'] ) || ! empty( $atts['map'] );
		$places   = PPRealEstate_Profiles::has_section( 'location' );
		$r        = self::request();

		wp_enqueue_style( 'pprealestate-frontend' );

		// Where to measure from: the browser's position wins, then a typed place.
		$origin  = null;
		$notice  = '';
		if ( $places && null !== $r['lat'] ) {
			$origin = array(
				'lat' => $r['lat'],
				'lng' => $r['lng'],
			);
		} elseif ( $places && '' !== $r['near'] && PPRealEstate_Geo::lookup_enabled() ) {
			$found = PPRealEstate_Geo::geocode_for_visitor( $r['near'] );
			if ( $found ) {
				$origin = $found;
			} else {
				/* translators: %s: the place the visitor typed */
				$notice = sprintf( __( 'We couldn\'t find "%s", so these results aren\'t sorted by distance.', 'premiumpress-real-estate' ), $r['near'] );
			}
		}

		$args = array(
			'post_type'           => PPRealEstate_Post_Types::TYPE,
			'post_status'         => 'publish',
			'posts_per_page'      => $number,
			'paged'               => $r['page'],
			'ignore_sticky_posts' => true,
			'orderby'             => 'date',
			'order'               => 'DESC',
		);
		if ( '' !== $r['q'] ) {
			$args['s'] = $r['q'];
		}
		// Default order: nearest when searching near a place, otherwise newest.
		$sort = '' !== $r['sort'] ? $r['sort'] : ( $origin ? 'nearest' : 'newest' );
		if ( 'nearest' === $sort && ! $origin ) {
			$sort = 'newest';
		}
		if ( 'title' === $sort ) {
			$args['orderby'] = 'title';
			$args['order']   = 'ASC';
		} elseif ( 'rating' === $sort ) {
			$args['meta_query'] = array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
				'relation' => 'OR',
				'rated'    => array(
					'key'  => 'rating',
					'type' => 'DECIMAL(3,1)',
				),
				'unrated'  => array(
					'key'     => 'rating',
					'compare' => 'NOT EXISTS',
				),
			);
			$args['orderby']    = array(
				'rated' => 'DESC',
				'date'  => 'DESC',
			);
		} elseif ( '' !== $r['q'] && 'newest' === $sort && '' === $r['sort'] ) {
			$args['orderby'] = 'relevance';
		}
		$profile_sorts = (array) ( PPRealEstate_Profiles::current()['sorts'] ?? array() );
		if ( isset( $profile_sorts[ $sort ]['meta'] ) ) {
			$args['meta_query'] = array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
				'relation' => 'OR',
				'has'      => array(
					'key'  => (string) $profile_sorts[ $sort ]['meta'],
					'type' => 'DECIMAL(14,2)',
				),
				'missing'  => array(
					'key'     => (string) $profile_sorts[ $sort ]['meta'],
					'compare' => 'NOT EXISTS',
				),
			);
			$args['orderby']    = array(
				'has'  => 'DESC' === ( $profile_sorts[ $sort ]['order'] ?? 'ASC' ) ? 'DESC' : 'ASC',
				'date' => 'DESC',
			);
		}
		$tax  = array();
		$meta = array();
		foreach ( self::filters() as $key => $filter ) {
			if ( 'range' === $filter['type'] ) {
				foreach ( array( 'min' => '>=', 'max' => '<=' ) as $end => $cmp ) {
					if ( '' !== $r['f'][ $key . '_' . $end ] ) {
						$meta[] = array(
							'key'     => $key,
							'value'   => $r['f'][ $key . '_' . $end ],
							'compare' => $cmp,
							'type'    => 'DECIMAL(14,2)',
						);
					}
				}
			} elseif ( 'min' === $filter['type'] ) {
				if ( '' !== $r['f'][ $key ] ) {
					$meta[] = array(
						'key'     => $key,
						'value'   => $r['f'][ $key ],
						'compare' => '>=',
						'type'    => 'DECIMAL(10,1)',
					);
				}
			} elseif ( 'min' === $filter['type'] ) {
				if ( '' !== $r['f'][ $key ] ) {
					$meta[] = array(
						'key'     => $key,
						'value'   => $r['f'][ $key ],
						'compare' => '>=',
						'type'    => 'DECIMAL(10,1)',
					);
				}
			} elseif ( '' !== $r['f'][ $key ] ) {
				if ( ! empty( $filter['def']['tax'] ) ) {
					$tax[] = array(
						'taxonomy' => (string) $filter['def']['tax'],
						'field'    => 'slug',
						'terms'    => $r['f'][ $key ],
					);
				} else {
					$meta[] = array(
						'key'   => $key,
						'value' => $r['f'][ $key ],
					);
				}
			}
		}
		if ( $meta ) {
			$meta['relation'] = 'AND';
			if ( ! empty( $args['meta_query'] ) ) {
				$meta['sort'] = $args['meta_query'];
			}
			$args['meta_query'] = $meta; // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
		}
		if ( '' !== $r['cat'] ) {
			$tax[] = array(
				'taxonomy' => PPRealEstate_Post_Types::TAX_CATEGORY,
				'field'    => 'slug',
				'terms'    => $r['cat'],
			);
		}
		if ( '' !== $r['loc'] ) {
			$tax[] = array(
				'taxonomy' => PPRealEstate_Post_Types::TAX_LOCATION,
				'field'    => 'slug',
				'terms'    => $r['loc'],
			);
		}
		if ( '' !== $r['tag'] ) {
			$tax[] = array(
				'taxonomy' => PPRealEstate_Post_Types::TAX_TAG,
				'field'    => 'slug',
				'terms'    => $r['tag'],
			);
		}
		if ( $tax ) {
			$args['tax_query'] = $tax; // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query
		}
		if ( $origin ) {
			// Read by radius_clauses(); only this query is affected.
			$args['pprealestate_near'] = array(
				'lat' => (float) $origin['lat'],
				'lng' => (float) $origin['lng'],
				'km'  => PPRealEstate_Geo::to_km( (float) $r['radius'] ),
				'by'  => 'nearest' === $sort,
			);
		}

		$args['pprealestate_featured_first'] = 'newest' === $sort;
		$query = new WP_Query( $args );

		$distances = array();
		$points    = array();
		foreach ( $query->posts as $post ) {
			$point = $places ? PPRealEstate_Map::point( (int) $post->ID ) : null;
			if ( ! $point ) {
				continue;
			}
			$points[] = $point;
			if ( $origin ) {
				$distances[ (int) $post->ID ] = PPRealEstate_Geo::distance_km( (float) $origin['lat'], (float) $origin['lng'], (float) $point['lat'], (float) $point['lng'] );
			}
		}

		$out  = '<div class="ppd ppd-search">';
		$out .= self::form( $r, $places );
		if ( '' !== $notice ) {
			$out .= '<p class="ppd-notice">' . esc_html( $notice ) . '</p>';
		}

		$total = (int) $query->found_posts;
		/* translators: %s: number of results */
		$count = sprintf( _n( '%s result', '%s results', $total, 'premiumpress-real-estate' ), number_format_i18n( $total ) );
		if ( $origin ) {
			/* translators: 1: number of results, e.g. "3 results", 2: distance, e.g. "25 mi" */
			$count = sprintf( __( '%1$s within %2$s', 'premiumpress-real-estate' ), $count, PPRealEstate_Geo::format_radius( $r['radius'] ) );
		}
		$out .= '<div class="ppd-search__bar"><p class="ppd-search__count" role="status">' . esc_html( $count ) . '</p>' . ( $total > 1 ? self::sort_control( $sort, (bool) $origin ) : '' ) . '</div>';

		if ( ! $query->have_posts() ) {
			$out .= '<p class="ppd-empty">' . esc_html__( 'Nothing matches your search. Try fewer words, another category or a bigger distance.', 'premiumpress-real-estate' ) . '</p>';
			return $out . '</div>';
		}

		if ( $show_map && $points ) {
			$out .= PPRealEstate_Map::markup( $points, 'ppd-map--results', __( 'Map of results', 'premiumpress-real-estate' ) );
		}
		$out .= PPRealEstate_Listings_Grid::cards( $query, true, $columns, $distances );
		$out .= PPRealEstate_Listings_Grid::pagination( $query, $r['page'], self::PAGE_VAR );

		return $out . '</div>';
	}

	/**
	 * The search form. Submits to the current page and keeps unrelated query args.
	 *
	 * @param array<string, mixed> $r
	 */
	private static function form( array $r, bool $places ): string {
		$uid     = wp_unique_id( 'ppd-s-' );
		$lookup  = $places && PPRealEstate_Geo::lookup_enabled();
		$params  = array( 'pp_q', 'pp_cat', 'pp_loc', 'pp_near', 'pp_lat', 'pp_lng', 'pp_radius', 'pp_sort', self::PAGE_VAR );
		foreach ( self::filters() as $key => $filter ) {
			$params = array_merge( $params, 'range' === $filter['type'] ? array( 'pp_' . $key . '_min', 'pp_' . $key . '_max' ) : array( 'pp_' . $key ) );
		}
		$action  = remove_query_arg( $params );
		// On a category or location page, a new search goes to the main directory
		// page (the term is already picked in the form), so filters never clash.
		$dir = self::archive_term() ? PPRealEstate_Pages::url( 'directory' ) : '';
		if ( '' !== $dir ) {
			$action = $dir;
		}
		$filtered = (bool) array_filter( $r['f'], 'strlen' );
		$units   = 'mi' === PPRealEstate_Geo::units() ? __( 'miles', 'premiumpress-real-estate' ) : __( 'km', 'premiumpress-real-estate' );
		$has_geo = null !== $r['lat'];

		ob_start();
		?>
		<form class="ppd-search__form" method="get" action="<?php echo esc_url( $action ); ?>" role="search">
			<?php
			// Keep query args the page itself needs (e.g. ?page_id=12 on plain permalinks).
			foreach ( wp_parse_args( (string) wp_parse_url( $action, PHP_URL_QUERY ) ) as $k => $v ) {
				if ( is_string( $v ) ) {
					printf( '<input type="hidden" name="%1$s" value="%2$s">', esc_attr( (string) $k ), esc_attr( $v ) );
				}
			}
			?>
			<div class="ppd-search__field ppd-search__field--q">
				<label for="<?php echo esc_attr( $uid ); ?>-q"><?php esc_html_e( 'What', 'premiumpress-real-estate' ); ?></label>
				<input type="search" id="<?php echo esc_attr( $uid ); ?>-q" name="pp_q" value="<?php echo esc_attr( $r['q'] ); ?>" placeholder="<?php esc_attr_e( 'Name or keyword', 'premiumpress-real-estate' ); ?>">
			</div>

			<?php echo self::terms_select( $uid . '-cat', 'pp_cat', PPRealEstate_Post_Types::TAX_CATEGORY, $r['cat'], (string) ( PPRealEstate_Profiles::current()['cat_label'] ?? __( 'Category', 'premiumpress-real-estate' ) ), __( 'All categories', 'premiumpress-real-estate' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in terms_select(). ?>

			<?php foreach ( self::filters() as $pprealestate_key => $pprealestate_filter ) : ?>
				<?php if ( 'range' === $pprealestate_filter['type'] ) : ?>
					<fieldset class="ppd-search__field ppd-search__field--range">
						<legend><?php echo esc_html( $pprealestate_filter['label'] . ( ! empty( $pprealestate_filter['def']['money'] ) ? ' (' . PPRealEstate_Profiles::currency_symbol() . ')' : '' ) ); ?></legend>
						<div class="ppd-search__range">
							<input type="number" min="0" step="any" name="pp_<?php echo esc_attr( $pprealestate_key ); ?>_min" value="<?php echo esc_attr( $r['f'][ $pprealestate_key . '_min' ] ); ?>" placeholder="<?php esc_attr_e( 'Min', 'premiumpress-real-estate' ); ?>" aria-label="<?php echo esc_attr( sprintf( /* translators: %s: field name, e.g. Price */ __( 'Minimum %s', 'premiumpress-real-estate' ), mb_strtolower( $pprealestate_filter['label'] ) ) ); ?>">
							<span aria-hidden="true">–</span>
							<input type="number" min="0" step="any" name="pp_<?php echo esc_attr( $pprealestate_key ); ?>_max" value="<?php echo esc_attr( $r['f'][ $pprealestate_key . '_max' ] ); ?>" placeholder="<?php esc_attr_e( 'Max', 'premiumpress-real-estate' ); ?>" aria-label="<?php echo esc_attr( sprintf( /* translators: %s: field name, e.g. Price */ __( 'Maximum %s', 'premiumpress-real-estate' ), mb_strtolower( $pprealestate_filter['label'] ) ) ); ?>">
						</div>
					</fieldset>
				<?php else : ?>
					<div class="ppd-search__field">
						<label for="<?php echo esc_attr( $uid . '-' . $pprealestate_key ); ?>"><?php echo esc_html( $pprealestate_filter['label'] ); ?></label>
						<select id="<?php echo esc_attr( $uid . '-' . $pprealestate_key ); ?>" name="pp_<?php echo esc_attr( $pprealestate_key ); ?>">
							<option value=""><?php esc_html_e( 'Any', 'premiumpress-real-estate' ); ?></option>
							<?php foreach ( 'min' === $pprealestate_filter['type'] ? $pprealestate_filter['options'] : PPRealEstate_Profiles::options( $pprealestate_filter['def'] ) as $pprealestate_value => $pprealestate_label ) : ?>
								<option value="<?php echo esc_attr( (string) $pprealestate_value ); ?>" <?php selected( (string) $pprealestate_value, $r['f'][ $pprealestate_key ] ); ?>><?php echo esc_html( $pprealestate_label ); ?></option>
							<?php endforeach; ?>
						</select>
					</div>
				<?php endif; ?>
			<?php endforeach; ?>

			<?php if ( $places ) : ?>
				<?php echo self::terms_select( $uid . '-loc', 'pp_loc', PPRealEstate_Post_Types::TAX_LOCATION, $r['loc'], __( 'Location', 'premiumpress-real-estate' ), __( 'Anywhere', 'premiumpress-real-estate' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in terms_select(). ?>

				<div class="ppd-search__field ppd-search__field--near">
					<label for="<?php echo esc_attr( $uid ); ?>-near"><?php esc_html_e( 'Near', 'premiumpress-real-estate' ); ?></label>
					<div class="ppd-search__near">
						<?php if ( $lookup ) : ?>
							<input type="text" id="<?php echo esc_attr( $uid ); ?>-near" name="pp_near" value="<?php echo esc_attr( $has_geo ? '' : $r['near'] ); ?>" placeholder="<?php echo esc_attr( $has_geo ? __( 'Your location', 'premiumpress-real-estate' ) : __( 'Town or postcode', 'premiumpress-real-estate' ) ); ?>" data-ppd-near>
						<?php endif; ?>
						<button type="button" class="ppd-locate<?php echo $has_geo ? ' is-active' : ''; ?>" data-ppd-locate data-label-idle="<?php esc_attr_e( 'Use my location', 'premiumpress-real-estate' ); ?>" aria-pressed="<?php echo $has_geo ? 'true' : 'false'; ?>"<?php echo $lookup ? '' : ' id="' . esc_attr( $uid ) . '-near"'; ?>>
							<svg viewBox="0 0 24 24" width="18" height="18" aria-hidden="true" focusable="false"><path fill="currentColor" d="M12 8a4 4 0 1 0 0 8 4 4 0 0 0 0-8Zm9 3h-2.07A7 7 0 0 0 13 5.07V3h-2v2.07A7 7 0 0 0 5.07 11H3v2h2.07A7 7 0 0 0 11 18.93V21h2v-2.07A7 7 0 0 0 18.93 13H21v-2Zm-9 6a5 5 0 1 1 0-10 5 5 0 0 1 0 10Z"/></svg>
							<span><?php echo $has_geo ? esc_html__( 'Using your location', 'premiumpress-real-estate' ) : esc_html__( 'Use my location', 'premiumpress-real-estate' ); ?></span>
						</button>
						<input type="hidden" name="pp_lat" value="<?php echo esc_attr( null === $r['lat'] ? '' : (string) $r['lat'] ); ?>" data-ppd-lat>
						<input type="hidden" name="pp_lng" value="<?php echo esc_attr( null === $r['lng'] ? '' : (string) $r['lng'] ); ?>" data-ppd-lng>
					</div>
				</div>

				<div class="ppd-search__field ppd-search__field--radius">
					<label for="<?php echo esc_attr( $uid ); ?>-radius"><?php esc_html_e( 'Within', 'premiumpress-real-estate' ); ?></label>
					<select id="<?php echo esc_attr( $uid ); ?>-radius" name="pp_radius">
						<?php foreach ( self::RADII as $radius ) : ?>
							<option value="<?php echo esc_attr( (string) $radius ); ?>" <?php selected( $radius, $r['radius'] ); ?>><?php echo esc_html( $radius . ' ' . $units ); ?></option>
						<?php endforeach; ?>
					</select>
				</div>
			<?php endif; ?>

			<div class="ppd-search__actions">
				<button type="submit" class="ppd-button wp-element-button"><?php esc_html_e( 'Search', 'premiumpress-real-estate' ); ?></button>
				<?php if ( '' === $dir && ( '' !== $r['q'] || '' !== $r['cat'] || '' !== $r['loc'] || '' !== $r['near'] || $has_geo || $filtered ) ) : ?>
					<a class="ppd-search__reset" href="<?php echo esc_url( $action ); ?>"><?php esc_html_e( 'Clear', 'premiumpress-real-estate' ); ?></a>
				<?php endif; ?>
			</div>
		</form>
		<?php
		if ( $places ) {
			PPRealEstate_Map::enqueue(); // map.js also drives "Use my location".
		}
		return (string) ob_get_clean();
	}

	/**
	 * Sort menu for the results. A tiny GET form so it works without JavaScript;
	 * map.js submits it on change. Keeps every other search parameter.
	 */
	private static function sort_control( string $sort, bool $has_origin ): string {
		$options = wp_list_pluck( self::sorts( $has_origin ), 'label' );
		$id   = wp_unique_id( 'ppd-sort-' );
		$html = '<form class="ppd-sort" method="get" action="' . esc_url( remove_query_arg( array( 'pp_sort', self::PAGE_VAR ) ) ) . '">';
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- carrying the public search forward.
		foreach ( wp_unslash( $_GET ) as $k => $v ) {
			if ( is_string( $v ) && ! in_array( $k, array( 'pp_sort', self::PAGE_VAR ), true ) ) {
				$html .= '<input type="hidden" name="' . esc_attr( sanitize_key( $k ) ) . '" value="' . esc_attr( sanitize_text_field( $v ) ) . '">';
			}
		}
		$html .= '<label for="' . esc_attr( $id ) . '">' . esc_html__( 'Sort by', 'premiumpress-real-estate' ) . '</label> <select id="' . esc_attr( $id ) . '" name="pp_sort" data-ppd-autosubmit>';
		foreach ( $options as $value => $label ) {
			$html .= '<option value="' . esc_attr( $value ) . '"' . selected( $value, $sort, false ) . '>' . esc_html( $label ) . '</option>';
		}
		return $html . '</select> <noscript><button type="submit">' . esc_html__( 'Sort', 'premiumpress-real-estate' ) . '</button></noscript></form>';
	}

	private static function terms_select( string $id, string $name, string $taxonomy, string $current, string $label, string $any ): string {
		$terms = get_terms(
			array(
				'taxonomy'   => $taxonomy,
				'hide_empty' => true,
			)
		);
		if ( ! is_array( $terms ) || ! $terms ) {
			return '';
		}
		$html = '<div class="ppd-search__field"><label for="' . esc_attr( $id ) . '">' . esc_html( $label ) . '</label><select id="' . esc_attr( $id ) . '" name="' . esc_attr( $name ) . '"><option value="">' . esc_html( $any ) . '</option>';
		foreach ( $terms as $term ) {
			$html .= '<option value="' . esc_attr( $term->slug ) . '"' . selected( $term->slug, $current, false ) . '>' . esc_html( $term->name ) . '</option>';
		}
		return $html . '</select></div>';
	}

	/**
	 * Radius filter + nearest-first order for queries carrying `pprealestate_near`.
	 *
	 * @param array<string, string> $clauses
	 * @param WP_Query              $query
	 * @return array<string, string>
	 */
	public function radius_clauses( $clauses, $query ): array {
		$near = $query instanceof WP_Query ? $query->get( 'pprealestate_near' ) : null;
		if ( ! is_array( $near ) || ! isset( $near['lat'], $near['lng'], $near['km'] ) ) {
			return (array) $clauses;
		}
		global $wpdb;
		$dist = PPRealEstate_Geo::distance_sql( (float) $near['lat'], (float) $near['lng'] );

		$clauses['join']   .= " INNER JOIN {$wpdb->postmeta} ppdlat ON (ppdlat.post_id = {$wpdb->posts}.ID AND ppdlat.meta_key = 'lat')";
		$clauses['join']   .= " INNER JOIN {$wpdb->postmeta} ppdlng ON (ppdlng.post_id = {$wpdb->posts}.ID AND ppdlng.meta_key = 'lng')";
		$clauses['where']  .= $wpdb->prepare( " AND {$dist} <= %f", (float) $near['km'] ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- $dist is built with prepare().
		if ( ! empty( $near['by'] ) ) {
			$clauses['orderby'] = "{$dist} ASC";
		}
		$clauses['groupby'] = "{$wpdb->posts}.ID";
		return $clauses;
	}
}
