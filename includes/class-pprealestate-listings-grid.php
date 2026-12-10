<?php
/**
 * Listings grid: the `[pprealestate_listings]` shortcode and the "Directory Listings" block.
 * Both go through render(), so they always produce identical markup.
 *
 * @package PremiumPress
 */

defined( 'ABSPATH' ) || exit;

final class PPRealEstate_Listings_Grid {

	/** Query-string key for the page number, so a grid never hijacks /page/2/. */
	const PAGE_VAR = 'pp_page';

	public function register(): void {
		add_shortcode( 'pprealestate_listings', array( $this, 'shortcode' ) );
		add_action( 'init', array( $this, 'block' ) );
	}

	/** @return array<string, mixed> */
	public static function defaults(): array {
		return array(
			'number'     => 12,
			'columns'    => 3,
			'category'   => '',
			'location'   => '',
			'tag'        => '',
			'orderby'    => 'date',
			'excerpt'    => true,
			'pagination' => false,
		);
	}

	/**
	 * @param array<string, mixed>|string $atts
	 */
	public function shortcode( $atts ): string {
		$atts = shortcode_atts( self::defaults(), is_array( $atts ) ? $atts : array(), 'pprealestate_listings' );
		foreach ( array( 'excerpt', 'pagination' ) as $flag ) {
			$atts[ $flag ] = filter_var( $atts[ $flag ], FILTER_VALIDATE_BOOLEAN );
		}
		return self::render( $atts );
	}

	public function block(): void {
		register_block_type(
			PPREALESTATE_DIR . 'blocks/listings',
			array( 'render_callback' => array( __CLASS__, 'render_block' ) )
		);
	}

	/**
	 * @param array<string, mixed> $attributes
	 */
	public static function render_block( $attributes ): string {
		$html = self::render( is_array( $attributes ) ? $attributes : array() );
		return '<div ' . get_block_wrapper_attributes() . '>' . $html . '</div>';
	}

	/**
	 * @param array<string, mixed> $atts
	 */
	public static function render( array $atts ): string {
		$a       = wp_parse_args( $atts, self::defaults() );
		$number  = max( 1, min( 48, (int) $a['number'] ) );
		$columns = max( 1, min( 4, (int) $a['columns'] ) );
		$orderby = in_array( $a['orderby'], array( 'date', 'title', 'rand', 'rating' ), true ) ? $a['orderby'] : 'date';
		$paged   = ! empty( $a['pagination'] ) && isset( $_GET[ self::PAGE_VAR ] ) ? max( 1, absint( $_GET[ self::PAGE_VAR ] ) ) : 1; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only paging.

		$args = array(
			'post_type'           => PPRealEstate_Post_Types::TYPE,
			'post_status'         => 'publish',
			'posts_per_page'      => $number,
			'paged'               => $paged,
			'ignore_sticky_posts' => true,
			'no_found_rows'       => empty( $a['pagination'] ),
		);

		switch ( $orderby ) {
			case 'title':
				$args['orderby'] = 'title';
				$args['order']   = 'ASC';
				break;
			case 'rand':
				$args['orderby'] = 'rand';
				break;
			case 'rating':
				// Unrated listings stay in the grid, after the rated ones.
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
				break;
			default:
				$args['orderby'] = 'date';
				$args['order']   = 'DESC';
				$args['pprealestate_featured_first'] = true;
		}

		$tax = array();
		foreach ( array(
			'category' => PPRealEstate_Post_Types::TAX_CATEGORY,
			'location' => PPRealEstate_Post_Types::TAX_LOCATION,
			'tag'      => PPRealEstate_Post_Types::TAX_TAG,
		) as $key => $taxonomy ) {
			$slugs = array_filter( array_map( 'sanitize_title', explode( ',', (string) $a[ $key ] ) ) );
			if ( $slugs ) {
				$tax[] = array(
					'taxonomy' => $taxonomy,
					'field'    => 'slug',
					'terms'    => $slugs,
				);
			}
		}
		if ( $tax ) {
			$args['tax_query'] = $tax; // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query
		}

		$query = new WP_Query( $args );
		wp_enqueue_style( 'pprealestate-frontend' );

		if ( ! $query->have_posts() ) {
			return '<div class="ppd"><p class="ppd-empty">' . esc_html( sprintf( /* translators: %s: plural item name, e.g. listings, jobs */ __( 'No %s found.', 'premiumpress-real-estate' ), PPRealEstate_Profiles::many() ) ) . '</p></div>';
		}

		$out  = '<div class="ppd">' . self::cards( $query, ! empty( $a['excerpt'] ), $columns );
		$out .= ! empty( $a['pagination'] ) ? self::pagination( $query, $paged, self::PAGE_VAR ) : '';
		return $out . '</div>';
	}

	/**
	 * The card grid for a query. $distances maps post id => km from the searched point.
	 *
	 * @param array<int, float> $distances
	 */
	public static function cards( WP_Query $query, bool $excerpt, int $columns, array $distances = array() ): string {
		$out = '<div class="ppd-grid-list" style="--ppd-cols:' . (int) $columns . '">';
		while ( $query->have_posts() ) {
			$query->the_post();
			$id   = (int) get_the_ID();
			$out .= PPRealEstate_Frontend::template(
				'card',
				array(
					'post_id'  => $id,
					'excerpt'  => $excerpt,
					'distance' => isset( $distances[ $id ] ) ? PPRealEstate_Geo::format_km( $distances[ $id ] ) : '',
				)
			);
		}
		wp_reset_postdata();
		return $out . '</div>';
	}

	/** Page links that keep the rest of the query string (search filters). */
	public static function pagination( WP_Query $query, int $current, string $var ): string {
		if ( $query->max_num_pages < 2 ) {
			return '';
		}
		$links = paginate_links(
			array(
				'base'      => esc_url_raw( add_query_arg( $var, '%#%' ) ),
				'format'    => '',
				'current'   => $current,
				'total'     => (int) $query->max_num_pages,
				'prev_text' => esc_html__( 'Previous', 'premiumpress-real-estate' ),
				'next_text' => esc_html__( 'Next', 'premiumpress-real-estate' ),
			)
		);
		return $links ? '<nav class="ppd-pagination" aria-label="' . esc_attr__( 'Results pages', 'premiumpress-real-estate' ) . '">' . wp_kses_post( $links ) . '</nav>' : '';
	}
}
