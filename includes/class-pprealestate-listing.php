<?php
/**
 * Read helpers for one listing: images, address, contact and opening hours.
 * Templates call these instead of reading meta directly.
 *
 * @package PremiumPress
 */

defined( 'ABSPATH' ) || exit;

final class PPRealEstate_Listing {

	/**
	 * Image attachment ids: featured first, then images attached to the listing —
	 * the same gallery rule the PremiumPress theme uses.
	 *
	 * @return array<int, int>
	 */
	public static function image_ids( int $post_id ): array {
		$ids      = array();
		$featured = (int) get_post_thumbnail_id( $post_id );
		if ( $featured ) {
			$ids[] = $featured;
		}
		$attached = get_posts(
			array(
				'post_type'      => 'attachment',
				'post_mime_type' => 'image',
				'post_parent'    => $post_id,
				'post_status'    => 'inherit',
				'posts_per_page' => 30,
				'orderby'        => 'menu_order ID',
				'order'          => 'ASC',
				'fields'         => 'ids',
				'no_found_rows'  => true,
			)
		);
		foreach ( $attached as $id ) {
			if ( (int) $id !== $featured ) {
				$ids[] = (int) $id;
			}
		}
		return $ids;
	}

	/** The card / hero image id, or 0. */
	public static function primary_image_id( int $post_id ): int {
		$ids = self::image_ids( $post_id );
		return $ids ? $ids[0] : 0;
	}

	/** One-line address, e.g. "1 High St, London, SW1 1AA, United Kingdom". */
	public static function address( int $post_id ): string {
		$parts = array();
		foreach ( array( 'address', 'city', 'region', 'postcode', 'country' ) as $key ) {
			$value = trim( (string) get_post_meta( $post_id, $key, true ) );
			if ( '' !== $value ) {
				$parts[] = $value;
			}
		}
		return implode( ', ', $parts );
	}

	/** Short place label for cards: city, else the first location term. */
	public static function place( int $post_id ): string {
		$city = trim( (string) get_post_meta( $post_id, 'city', true ) );
		if ( '' !== $city ) {
			return $city;
		}
		$terms = get_the_terms( $post_id, PPRealEstate_Post_Types::TAX_LOCATION );
		return is_array( $terms ) && $terms ? $terms[0]->name : '';
	}

	/** First category term, or null. */
	public static function category( int $post_id ): ?WP_Term {
		$terms = get_the_terms( $post_id, PPRealEstate_Post_Types::TAX_CATEGORY );
		return is_array( $terms ) && $terms ? $terms[0] : null;
	}

	/** @return array{lat:float, lng:float}|null */
	public static function coords( int $post_id ): ?array {
		$lat = (string) get_post_meta( $post_id, 'lat', true );
		$lng = (string) get_post_meta( $post_id, 'lng', true );
		if ( ! is_numeric( $lat ) || ! is_numeric( $lng ) ) {
			return null;
		}
		return array(
			'lat' => (float) $lat,
			'lng' => (float) $lng,
		);
	}

	/**
	 * Is the listing open right now (site timezone)? Null when no hours are set.
	 * Handles ranges that cross midnight (e.g. 18:00–02:00).
	 */
	public static function open_now( int $post_id, ?DateTimeImmutable $now = null ): ?bool {
		$hours = PPRealEstate_Meta::hours( $post_id );
		if ( ! $hours ) {
			return null;
		}
		$now   = $now ? $now : current_datetime();
		$days  = array_keys( PPRealEstate_Meta::days() );
		$today = strtolower( $now->format( 'D' ) );
		$idx   = array_search( $today, $days, true );
		$prev  = $days[ ( (int) $idx + 6 ) % 7 ];
		$time  = $now->format( 'H:i' );

		$d = $hours[ $today ] ?? array();
		if ( ! empty( $d['open'] ) ) {
			if ( ! empty( $d['h24'] ) ) {
				return true;
			}
			foreach ( $d['ranges'] as $r ) {
				$overnight = $r['to'] <= $r['from'];
				if ( ( ! $overnight && $time >= $r['from'] && $time < $r['to'] ) || ( $overnight && $time >= $r['from'] ) ) {
					return true;
				}
			}
		}

		// Yesterday's overnight range still running this morning.
		$y = $hours[ $prev ] ?? array();
		if ( ! empty( $y['open'] ) && empty( $y['h24'] ) ) {
			foreach ( $y['ranges'] as $r ) {
				if ( $r['to'] <= $r['from'] && $time < $r['to'] ) {
					return true;
				}
			}
		}
		return false;
	}

	/** "9:00 am – 5:00 pm" in the site's time format. */
	public static function format_range( array $range ): string {
		$fmt = (string) get_option( 'time_format', 'g:i a' );
		$out = array();
		foreach ( array( $range['from'], $range['to'] ) as $t ) {
			$dt    = DateTimeImmutable::createFromFormat( 'H:i', $t, wp_timezone() );
			$out[] = $dt ? wp_date( $fmt, $dt->getTimestamp() ) : $t;
		}
		return implode( ' – ', $out );
	}
}
