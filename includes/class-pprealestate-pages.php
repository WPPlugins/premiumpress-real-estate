<?php
/**
 * The plugin's front-end pages (Directory, Add a listing, My listings), created
 * on activation so a new site works straight away. Pages are ordinary, published
 * WordPress pages holding one block each: the site owner can rename, move or
 * restyle them. A page deleted later is recreated only on request (Settings).
 *
 * @package PremiumPress
 */

defined( 'ABSPATH' ) || exit;

final class PPRealEstate_Pages {

	const OPTION = 'pprealestate_pages';

	/** @return array<string, array{title:string, slug:string, block:string}> */
	public static function defs(): array {
		$p = PPRealEstate_Profiles::current();
		return array(
			'directory' => array(
				'title' => (string) $p['menu'],
				'slug'  => sanitize_title( (string) $p['plural'] ),
				// Wide on block themes, where "wide" is a real layout width.
				'block' => wp_is_block_theme() ? '<!-- wp:pprealestate/search {"align":"wide"} /-->' : '<!-- wp:pprealestate/search /-->',
			),
			'submit'    => array(
				/* translators: %s: singular item name, e.g. Listing */
				'title' => isset( $p['add_title'] ) ? (string) $p['add_title'] : sprintf( __( 'Add a %s', 'premiumpress-real-estate' ), mb_strtolower( (string) $p['singular'] ) ),
				'slug'  => 'add-' . sanitize_title( (string) $p['singular'] ),
				'block' => '<!-- wp:pprealestate/submit /-->',
			),
			'account'   => array(
				/* translators: %s: plural item name, e.g. Listings */
				'title' => sprintf( __( 'My %s', 'premiumpress-real-estate' ), mb_strtolower( (string) $p['plural'] ) ),
				'slug'  => 'my-' . sanitize_title( (string) $p['plural'] ),
				'block' => '<!-- wp:pprealestate/my-listings /-->',
			),
		);
	}

	/** Page id for a key, or 0 when it was never created or has since been removed. */
	public static function id( string $key ): int {
		$ids = get_option( self::OPTION, array() );
		$id  = is_array( $ids ) && isset( $ids[ $key ] ) ? (int) $ids[ $key ] : 0;
		return $id && 'publish' === get_post_status( $id ) ? $id : 0;
	}

	public static function url( string $key ): string {
		$id = self::id( $key );
		return $id ? (string) get_permalink( $id ) : '';
	}

	/**
	 * Create any missing pages. Called on activation and from Settings; never on a
	 * normal page load, so a page the owner deleted on purpose stays deleted.
	 *
	 * @return array<string, int> key => page id
	 */
	public static function ensure(): array {
		$ids = get_option( self::OPTION, array() );
		$ids = is_array( $ids ) ? $ids : array();
		foreach ( self::defs() as $key => $def ) {
			if ( self::id( $key ) ) {
				continue;
			}
			$id = wp_insert_post(
				array(
					'post_type'    => 'page',
					'post_status'  => 'publish',
					'post_title'   => $def['title'],
					'post_name'    => $def['slug'],
					'post_content' => $def['block'],
				),
				true
			);
			if ( ! is_wp_error( $id ) ) {
				$ids[ $key ] = (int) $id;
			}
		}
		update_option( self::OPTION, $ids );
		return $ids;
	}
}
