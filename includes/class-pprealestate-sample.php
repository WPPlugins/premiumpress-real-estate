<?php
/**
 * Sample content: a handful of realistic example ads (real map positions, prices
 * and ad types) so a new site can see how everything works.
 * Everything created is tagged, so "Remove sample content" takes it all away
 * again — items, their photos, and any categories or places it added.

 *
 * @package PremiumPress
 */

defined( 'ABSPATH' ) || exit;

final class PPRealEstate_Sample {

	const FLAG = '_pprealestate_sample';

	/**
	 * Sample items for the active site type (filter `pprealestate_sample_items`).
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public static function items(): array {
		$items = (array) require PPREALESTATE_DIR . 'includes/sample-data.php';
		return (array) apply_filters( 'pprealestate_sample_items', $items, PPRealEstate_Profiles::current()['key'] );
	}

	public static function has_sample(): bool {
		return (bool) get_posts(
			array(
				'post_type'      => PPRealEstate_Post_Types::TYPE,
				'post_status'    => 'any',
				'posts_per_page' => 1,
				'fields'         => 'ids',
				'meta_key'       => self::FLAG, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
			)
		);
	}

	/** Create the sample items. Returns how many were added. */
	public static function import(): int {
		if ( self::has_sample() ) {
			return 0;
		}
		$count = 0;
		$place = self::term( __( 'London', 'premiumpress-real-estate' ), PPRealEstate_Post_Types::TAX_LOCATION );
		foreach ( self::items() as $item ) {
			$id = wp_insert_post(
				array(
					'post_type'    => PPRealEstate_Post_Types::TYPE,
					'post_status'  => 'publish',
					'post_title'   => (string) $item['title'],
					'post_content' => '<!-- wp:paragraph --><p>' . esc_html( (string) $item['content'] ) . '</p><!-- /wp:paragraph -->',
					'post_author'  => get_current_user_id(),
				),
				true
			);
			if ( is_wp_error( $id ) ) {
				continue;
			}
			update_post_meta( $id, self::FLAG, '1' );
			foreach ( (array) $item['meta'] as $key => $value ) {
				update_post_meta( $id, $key, $value );
			}
			foreach ( (array) ( $item['terms'] ?? array() ) as $tax => $slugs ) {
				if ( taxonomy_exists( (string) $tax ) ) {
					wp_set_object_terms( (int) $id, array_map( 'strval', (array) $slugs ), (string) $tax );
				}
			}
			/** A sample item was added: niche code fills in its own extras. */
			do_action( 'pprealestate_sample_added', (int) $id, $item );
			if ( ! empty( $item['hours'] ) ) {
				update_post_meta( $id, PPRealEstate_Meta::HOURS_META, $item['hours'] );
			}
			/** Niche code can supply the category term itself (e.g. the theme's own slugs). */
			$cat = (int) apply_filters( 'pprealestate_sample_category', 0, (string) $item['category'] );
			if ( ! $cat ) {
				/** Niche code can supply the category term itself (e.g. the theme's own slugs). */
			$cat = (int) apply_filters( 'pprealestate_sample_category', 0, (string) $item['category'] );
			if ( ! $cat ) {
				$cat = self::term( (string) $item['category'], PPRealEstate_Post_Types::TAX_CATEGORY );
			}
			}
			if ( $cat ) {
				wp_set_object_terms( $id, array( $cat ), PPRealEstate_Post_Types::TAX_CATEGORY );
			}
			if ( $place && ! empty( $item['meta']['city'] ) ) {
				wp_set_object_terms( $id, array( $place ), PPRealEstate_Post_Types::TAX_LOCATION );
			}
			if ( ! empty( $item['image'] ) ) {
				$att = self::image( (string) $item['image'], (int) $id, (string) $item['title'] );
				if ( $att ) {
					set_post_thumbnail( $id, $att );
				}
			}
			++$count;
		}
		return $count;
	}

	/** Existing term id by name, or a new one tagged as sample content. */
	private static function term( string $name, string $taxonomy ): int {
		$found = term_exists( $name, $taxonomy );
		if ( $found ) {
			return (int) ( is_array( $found ) ? $found['term_id'] : $found );
		}
		$made = wp_insert_term( $name, $taxonomy );
		if ( is_wp_error( $made ) ) {
			return 0;
		}
		update_term_meta( (int) $made['term_id'], self::FLAG, '1' );
		return (int) $made['term_id'];
	}

	/** Copy a bundled photo into the media library, attached to the item. */
	private static function image( string $name, int $post_id, string $title ): int {
		$src = PPREALESTATE_DIR . 'assets/sample/' . sanitize_file_name( $name ) . '.webp';
		if ( ! is_readable( $src ) ) {
			return 0;
		}
		$upload = wp_upload_bits( 'pprealestate-sample-' . $name . '.webp', null, (string) file_get_contents( $src ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- local bundled file.
		if ( ! empty( $upload['error'] ) ) {
			return 0;
		}
		$att = wp_insert_attachment(
			array(
				'post_mime_type' => 'image/webp',
				'post_title'     => $title,
				'post_status'    => 'inherit',
			),
			$upload['file'],
			$post_id
		);
		if ( is_wp_error( $att ) || ! $att ) {
			return 0;
		}
		update_post_meta( $att, self::FLAG, '1' );
		wp_update_attachment_metadata( $att, wp_generate_attachment_metadata( $att, $upload['file'] ) );
		return (int) $att;
	}

	/** Delete every sample item, photo and sample-created term. Returns items removed. */
	public static function remove(): int {
		$posts = get_posts(
			array(
				'post_type'      => array( PPRealEstate_Post_Types::TYPE, 'attachment' ),
				'post_status'    => 'any',
				'posts_per_page' => -1,
				'fields'         => 'ids',
				'meta_key'       => self::FLAG, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
			)
		);
		$count = 0;
		foreach ( $posts as $id ) {
			if ( 'attachment' === get_post_type( $id ) ) {
				wp_delete_attachment( (int) $id, true );
			} else {
				wp_delete_post( (int) $id, true );
				++$count;
			}
		}
		foreach ( array( PPRealEstate_Post_Types::TAX_CATEGORY, PPRealEstate_Post_Types::TAX_LOCATION ) as $tax ) {
			$terms = get_terms(
				array(
					'taxonomy'   => $tax,
					'hide_empty' => false,
					'meta_key'   => self::FLAG, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
					'fields'     => 'ids',
				)
			);
			foreach ( is_array( $terms ) ? $terms : array() as $term_id ) {
				// Keep a sample-created term the site owner has since used for real items.
				$term = get_term( (int) $term_id, $tax );
				if ( $term instanceof WP_Term && 0 === (int) $term->count ) {
					wp_delete_term( (int) $term_id, $tax );
				}
			}
		}
		return $count;
	}
}
