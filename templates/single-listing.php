<?php
/**
 * Single listing, laid out like the PremiumPress Directory theme's listing page:
 * a top bar (where you are, Save / Review / Share / Report), the main photo and
 * title on the left with numbered sections under them, a contact card on the
 * right (map, address, Send a message, Get directions), then related listings.
 *
 * On block themes the plugin's own template leaves the title and main photo to
 * this file ($args['full']); on classic themes the theme shows them itself.
 *
 * Override by copying to yourtheme/pprealestate/single-listing.php.
 *
 * @package PremiumPress
 *
 * @var array{post_id:int, content:string, full?:bool} $args
 */

defined( 'ABSPATH' ) || exit;

$pprealestate_id      = (int) $args['post_id'];
$pprealestate_full    = ! empty( $args['full'] );
$pprealestate_p       = PPRealEstate_Profiles::current();
$pprealestate_images  = PPRealEstate_Listing::image_ids( $pprealestate_id );
$pprealestate_address = PPRealEstate_Profiles::has_section( 'location' ) ? PPRealEstate_Listing::address( $pprealestate_id ) : '';
$pprealestate_contact = PPRealEstate_Profiles::has_section( 'contact' );
$pprealestate_phone   = $pprealestate_contact ? (string) get_post_meta( $pprealestate_id, 'phone', true ) : '';
$pprealestate_email   = $pprealestate_contact ? (string) get_post_meta( $pprealestate_id, 'email', true ) : '';
$pprealestate_website = $pprealestate_contact ? (string) get_post_meta( $pprealestate_id, 'website', true ) : '';
$pprealestate_canmsg  = $pprealestate_contact && '' !== PPRealEstate_Engage::contact_email( $pprealestate_id ) && (int) get_post_field( 'post_author', $pprealestate_id ) !== get_current_user_id();

// The active profile's own fields that have a value, e.g. Price range, Parking.
$pprealestate_details = array();
$pprealestate_catids  = wp_get_object_terms( $pprealestate_id, PPRealEstate_Post_Types::TAX_CATEGORY, array( 'fields' => 'ids' ) );
$pprealestate_catids  = is_array( $pprealestate_catids ) ? array_map( 'intval', $pprealestate_catids ) : array();
foreach ( PPRealEstate_Profiles::fields() as $pprealestate_key => $pprealestate_field ) {
	if ( ! PPRealEstate_Fields::applies( (array) $pprealestate_field, $pprealestate_catids ) ) {
		continue;
	}
	$pprealestate_value = PPRealEstate_Profiles::display( (int) $pprealestate_id, $pprealestate_key, $pprealestate_field );
	if ( '' !== $pprealestate_value ) {
		$pprealestate_details[ (string) $pprealestate_field['label'] ] = $pprealestate_value;
	}
}
$pprealestate_hours  = PPRealEstate_Profiles::has_section( 'hours' ) ? PPRealEstate_Meta::hours( $pprealestate_id ) : array();
$pprealestate_open   = PPRealEstate_Listing::open_now( $pprealestate_id );
$pprealestate_cats   = get_the_terms( $pprealestate_id, PPRealEstate_Post_Types::TAX_CATEGORY );
$pprealestate_cats   = is_array( $pprealestate_cats ) ? $pprealestate_cats : array();
$pprealestate_locs   = get_the_terms( $pprealestate_id, PPRealEstate_Post_Types::TAX_LOCATION );
$pprealestate_locs   = is_array( $pprealestate_locs ) ? $pprealestate_locs : array();
$pprealestate_point  = PPRealEstate_Profiles::has_section( 'location' ) ? PPRealEstate_Map::point( $pprealestate_id ) : null;
$pprealestate_rating = PPRealEstate_Engage::stats( $pprealestate_id );
$pprealestate_place  = PPRealEstate_Listing::place( $pprealestate_id );
$pprealestate_dir    = PPRealEstate_Pages::url( 'directory' );

// Main photo: on block themes this page shows it; on classic themes the theme does.
$pprealestate_featured = (int) get_post_thumbnail_id( $pprealestate_id );
$pprealestate_hero     = $pprealestate_full ? ( $pprealestate_featured ? $pprealestate_featured : (int) ( $pprealestate_images[0] ?? 0 ) ) : $pprealestate_featured;
$pprealestate_gallery  = array_values(
	array_filter(
		$pprealestate_images,
		static function ( $id ) use ( $pprealestate_hero ) {
			return (int) $id !== $pprealestate_hero;
		}
	)
);

// Related: others in the same category, newest first.
$pprealestate_related = array();
if ( $pprealestate_catids ) {
	$pprealestate_related = get_posts(
		array(
			'post_type'           => PPRealEstate_Post_Types::TYPE,
			'post_status'         => 'publish',
			'posts_per_page'      => 4,
			'post__not_in'        => array( $pprealestate_id ), // phpcs:ignore WordPressVIPMinimum.Performance.WPQueryParams.PostNotIn_post__not_in -- one id, four rows.
			'ignore_sticky_posts' => true,
			'no_found_rows'       => true,
			'tax_query'           => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query
				array(
					'taxonomy' => PPRealEstate_Post_Types::TAX_CATEGORY,
					'terms'    => $pprealestate_catids,
				),
			),
		)
	);
}

$pprealestate_icon = static function ( string $name ): string {
	$paths = array(
		'pin'    => 'M12 2a7 7 0 0 0-7 7c0 5.25 7 13 7 13s7-7.75 7-13a7 7 0 0 0-7-7Zm0 9.5A2.5 2.5 0 1 1 12 6.5a2.5 2.5 0 0 1 0 5Z',
		'phone'  => 'M6.6 10.8a15.1 15.1 0 0 0 6.6 6.6l2.2-2.2a1 1 0 0 1 1-.25 11.4 11.4 0 0 0 3.6.57 1 1 0 0 1 1 1V20a1 1 0 0 1-1 1A17 17 0 0 1 3 4a1 1 0 0 1 1-1h3.5a1 1 0 0 1 1 1c0 1.25.2 2.45.57 3.57a1 1 0 0 1-.25 1L6.6 10.8Z',
		'mail'   => 'M4 5h16a2 2 0 0 1 2 2v10a2 2 0 0 1-2 2H4a2 2 0 0 1-2-2V7a2 2 0 0 1 2-2Zm0 2v.5l8 5 8-5V7H4Zm16 2.85-7.47 4.67a1 1 0 0 1-1.06 0L4 9.85V17h16V9.85Z',
		'globe'  => 'M12 2a10 10 0 1 0 0 20 10 10 0 0 0 0-20Zm6.93 6h-2.95a15.6 15.6 0 0 0-1.38-3.56A8.03 8.03 0 0 1 18.93 8ZM12 4.04c.83 1.2 1.48 2.53 1.91 3.96h-3.82c.43-1.43 1.08-2.76 1.91-3.96ZM4.26 14a8.2 8.2 0 0 1 0-4h3.38a16.5 16.5 0 0 0 0 4H4.26Zm.81 2h2.95c.32 1.25.78 2.45 1.38 3.56A8 8 0 0 1 5.07 16Zm2.95-8H5.07a8 8 0 0 1 4.33-3.56A15.6 15.6 0 0 0 8.02 8ZM12 19.96A14.1 14.1 0 0 1 10.09 16h3.82A14.1 14.1 0 0 1 12 19.96ZM14.34 14H9.66a14.7 14.7 0 0 1 0-4h4.68a14.7 14.7 0 0 1 0 4Zm.26 5.56c.6-1.11 1.06-2.31 1.38-3.56h2.95a8.03 8.03 0 0 1-4.33 3.56ZM16.36 14a16.5 16.5 0 0 0 0-4h3.38a8.2 8.2 0 0 1 0 4h-3.38Z',
		'chat'   => 'M4 4h16a2 2 0 0 1 2 2v10a2 2 0 0 1-2 2H8l-4 4V6a2 2 0 0 1 2-2Zm0 2v11.17L7.17 16H20V6H4Z',
		'nav'    => 'M21 3 3 10.53v.98l6.84 2.65L12.48 21h.98L21 3Z',
		'star'   => 'M12 17.27 18.18 21l-1.64-7.03L22 9.24l-7.19-.61L12 2 9.19 8.63 2 9.24l5.46 4.73L5.82 21 12 17.27Z',
		'share'  => 'M18 16.08c-.76 0-1.44.3-1.96.77L8.91 12.7a3.3 3.3 0 0 0 0-1.39l7.05-4.11A3 3 0 1 0 15 5c0 .24.04.47.09.7L8.04 9.81a3 3 0 1 0 0 4.38l7.12 4.16c-.05.21-.08.43-.08.65A2.92 2.92 0 1 0 18 16.08Z',
		'flag'   => 'M14.4 6 14 4H5v17h2v-7h5.6l.4 2h7V6h-5.6Z',
		'pencil' => 'M3 17.25V21h3.75L17.81 9.94l-3.75-3.75L3 17.25Zm17.71-10.21a1 1 0 0 0 0-1.41l-2.34-2.34a1 1 0 0 0-1.41 0l-1.83 1.83 3.75 3.75 1.83-1.83Z',
	);
	return '<svg viewBox="0 0 24 24" width="16" height="16" aria-hidden="true" focusable="false"><path fill="currentColor" d="' . esc_attr( $paths[ $name ] ?? '' ) . '"/></svg>';
};
$pprealestate_svg = array(
	'svg'  => array(
		'viewbox'     => true,
		'width'       => true,
		'height'      => true,
		'aria-hidden' => true,
		'focusable'   => true,
	),
	'path' => array(
		'fill' => true,
		'd'    => true,
	),
);
?>
<div class="ppd ppd-single<?php echo $pprealestate_full ? ' is-full' : ''; ?>">
	<?php echo PPRealEstate_Engage::flash(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in flash(). ?>

	<div class="ppd-single__top">
		<nav class="ppd-crumbs" aria-label="<?php esc_attr_e( 'You are here', 'premiumpress-real-estate' ); ?>">
			<a href="<?php echo esc_url( home_url( '/' ) ); ?>"><?php esc_html_e( 'Home', 'premiumpress-real-estate' ); ?></a>
			<?php if ( '' !== $pprealestate_dir ) : ?>
				<span aria-hidden="true">&rsaquo;</span><a href="<?php echo esc_url( $pprealestate_dir ); ?>"><?php echo esc_html( (string) $pprealestate_p['menu'] ); ?></a>
			<?php endif; ?>
			<?php if ( $pprealestate_cats ) : ?>
				<span aria-hidden="true">&rsaquo;</span><a href="<?php echo esc_url( (string) get_term_link( $pprealestate_cats[0] ) ); ?>"><?php echo esc_html( $pprealestate_cats[0]->name ); ?></a>
			<?php endif; ?>
			<span aria-hidden="true">&rsaquo;</span><span aria-current="page"><?php echo esc_html( get_the_title( $pprealestate_id ) ); ?></span>
		</nav>
		<div class="ppd-actions">
			<?php echo PPRealEstate_Engage::fav_button( $pprealestate_id, 'ppd-fav-form--single' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in fav_button(). ?>
			<?php if ( PPRealEstate_Engage::reviews_on() ) : ?>
				<a class="ppd-action" href="#ppd-reviews"><?php echo wp_kses( $pprealestate_icon( 'pencil' ), $pprealestate_svg ); ?><span><?php esc_html_e( 'Review', 'premiumpress-real-estate' ); ?></span></a>
			<?php endif; ?>
			<button type="button" class="ppd-action" data-ppd-share data-url="<?php echo esc_url( (string) get_permalink( $pprealestate_id ) ); ?>" data-title="<?php echo esc_attr( get_the_title( $pprealestate_id ) ); ?>" data-done="<?php esc_attr_e( 'Link copied', 'premiumpress-real-estate' ); ?>"><?php echo wp_kses( $pprealestate_icon( 'share' ), $pprealestate_svg ); ?><span><?php esc_html_e( 'Share', 'premiumpress-real-estate' ); ?></span></button>
			<a class="ppd-action" href="#ppd-report" data-ppd-open-report><?php echo wp_kses( $pprealestate_icon( 'flag' ), $pprealestate_svg ); ?><span><?php esc_html_e( 'Report', 'premiumpress-real-estate' ); ?></span></a>
		</div>
	</div>

	<div class="ppd-single__layout">
		<?php if ( $pprealestate_hero && $pprealestate_full ) : ?>
			<figure class="ppd-single__hero">
				<?php echo wp_get_attachment_image( $pprealestate_hero, 'large', false, array( 'fetchpriority' => 'high' ) ); ?>
			</figure>
		<?php endif; ?>

		<div class="ppd-single__head">
			<?php if ( $pprealestate_gallery ) : ?>
				<div class="ppd-gallery">
					<?php foreach ( $pprealestate_gallery as $pprealestate_img ) : ?>
						<a class="ppd-gallery__item" href="<?php echo esc_url( (string) wp_get_attachment_image_url( $pprealestate_img, 'large' ) ); ?>">
							<?php echo wp_get_attachment_image( $pprealestate_img, 'medium_large', false, array( 'loading' => 'lazy' ) ); ?>
						</a>
					<?php endforeach; ?>
				</div>
			<?php endif; ?>
			<?php if ( $pprealestate_full ) : ?>
				<h1 class="ppd-single__title"><?php echo esc_html( get_the_title( $pprealestate_id ) ); ?></h1>
			<?php endif; ?>
			<?php
			// The price (or salary) under the title, for site types that have one on their cards.
			$pprealestate_price = '';
			foreach ( PPRealEstate_Profiles::fields() as $pprealestate_key => $pprealestate_field ) {
				if ( ! empty( $pprealestate_field['money'] ) && ! empty( $pprealestate_field['card'] ) ) {
					$pprealestate_price = PPRealEstate_Profiles::display( (int) $pprealestate_id, (string) $pprealestate_key, (array) $pprealestate_field );
					break;
				}
			}
			?>
			<?php if ( '' !== $pprealestate_price ) : ?>
				<p class="ppd-single__price"><?php echo esc_html( $pprealestate_price ); ?></p>
			<?php endif; ?>
			<ul class="ppd-single__meta">
				<?php $pprealestate_badge = (string) apply_filters( 'pprealestate_card_badge', '', $pprealestate_id ); ?>
				<?php if ( '' !== $pprealestate_badge ) : ?>
					<li><span class="ppd-chip ppd-chip--status"><?php echo esc_html( $pprealestate_badge ); ?></span></li>
				<?php endif; ?>
				<?php if ( PPRealEstate_Lifecycle::is_featured( $pprealestate_id ) ) : ?>
					<li><span class="ppd-chip ppd-chip--featured"><?php esc_html_e( 'Featured', 'premiumpress-real-estate' ); ?></span></li>
				<?php endif; ?>
				<?php if ( $pprealestate_rating['count'] ) : ?>
					<li><a class="ppd-single__rating" href="#ppd-reviews"><?php echo wp_kses( $pprealestate_icon( 'star' ), $pprealestate_svg ); ?> <strong><?php echo esc_html( number_format_i18n( $pprealestate_rating['avg'], 1 ) ); ?></strong> (<?php echo esc_html( number_format_i18n( $pprealestate_rating['count'] ) ); ?>)</a></li>
				<?php endif; ?>
				<?php foreach ( $pprealestate_cats as $pprealestate_term ) : ?>
					<li><a href="<?php echo esc_url( (string) get_term_link( $pprealestate_term ) ); ?>"><?php echo esc_html( $pprealestate_term->name ); ?></a></li>
				<?php endforeach; ?>
				<?php foreach ( $pprealestate_locs as $pprealestate_term ) : ?>
					<li><a href="<?php echo esc_url( (string) get_term_link( $pprealestate_term ) ); ?>"><?php echo wp_kses( $pprealestate_icon( 'pin' ), $pprealestate_svg ); ?> <?php echo esc_html( $pprealestate_term->name ); ?></a></li>
				<?php endforeach; ?>
				<?php if ( null !== $pprealestate_open ) : ?>
					<li><span class="ppd-badge <?php echo $pprealestate_open ? 'is-open' : 'is-closed'; ?>"><?php echo $pprealestate_open ? esc_html__( 'Open now', 'premiumpress-real-estate' ) : esc_html__( 'Closed now', 'premiumpress-real-estate' ); ?></span></li>
				<?php endif; ?>
				<?php /* translators: %s: date */ ?>
				<li class="ppd-single__date"><?php echo esc_html( sprintf( __( 'Listed %s', 'premiumpress-real-estate' ), get_the_date( '', $pprealestate_id ) ) ); ?></li>
			</ul>
		</div>

		<aside class="ppd-single__side">
			<div class="ppd-sidecard">
				<?php if ( $pprealestate_point ) : ?>
					<?php echo PPRealEstate_Map::markup( array( $pprealestate_point ), 'ppd-map--single', __( 'Location map', 'premiumpress-real-estate' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in markup(). ?>
				<?php endif; ?>
				<?php if ( $pprealestate_address || $pprealestate_phone || $pprealestate_email || $pprealestate_website || '' !== $pprealestate_place ) : ?>
					<ul class="ppd-sidecard__rows">
						<?php if ( $pprealestate_address || '' !== $pprealestate_place ) : ?>
							<li><?php echo wp_kses( $pprealestate_icon( 'pin' ), $pprealestate_svg ); ?><span><?php echo esc_html( $pprealestate_address ? $pprealestate_address : $pprealestate_place ); ?></span></li>
						<?php endif; ?>
						<?php if ( $pprealestate_phone ) : ?>
							<li><?php echo wp_kses( $pprealestate_icon( 'phone' ), $pprealestate_svg ); ?><a href="<?php echo esc_url( 'tel:' . preg_replace( '/[^0-9+]/', '', $pprealestate_phone ) ); ?>"><?php echo esc_html( $pprealestate_phone ); ?></a></li>
						<?php endif; ?>
						<?php if ( $pprealestate_email ) : ?>
							<li><?php echo wp_kses( $pprealestate_icon( 'mail' ), $pprealestate_svg ); ?><a href="<?php echo esc_url( 'mailto:' . antispambot( sanitize_email( $pprealestate_email ) ) ); ?>"><?php echo esc_html( antispambot( sanitize_email( $pprealestate_email ) ) ); ?></a></li>
						<?php endif; ?>
						<?php if ( $pprealestate_website ) : ?>
							<li><?php echo wp_kses( $pprealestate_icon( 'globe' ), $pprealestate_svg ); ?><a href="<?php echo esc_url( $pprealestate_website ); ?>" rel="nofollow ugc noopener" target="_blank"><?php echo esc_html( (string) preg_replace( '#^https?://(www\.)?#', '', untrailingslashit( $pprealestate_website ) ) ); ?></a></li>
						<?php endif; ?>
					</ul>
				<?php endif; ?>
				<div class="ppd-sidecard__buttons">
					<?php if ( $pprealestate_canmsg ) : ?>
						<a class="ppd-button wp-element-button ppd-button--block" href="#ppd-contact"><?php echo wp_kses( $pprealestate_icon( 'chat' ), $pprealestate_svg ); ?> <?php esc_html_e( 'Send a message', 'premiumpress-real-estate' ); ?></a>
					<?php endif; ?>
					<?php if ( $pprealestate_point || $pprealestate_address ) : ?>
						<?php $pprealestate_to = $pprealestate_point ? $pprealestate_point['lat'] . ',' . $pprealestate_point['lng'] : $pprealestate_address; ?>
						<a class="ppd-button ppd-button--ghost ppd-button--block" href="<?php echo esc_url( 'https://www.openstreetmap.org/directions?to=' . rawurlencode( (string) $pprealestate_to ) ); ?>" target="_blank" rel="noopener nofollow"><?php echo wp_kses( $pprealestate_icon( 'nav' ), $pprealestate_svg ); ?> <?php esc_html_e( 'Get directions', 'premiumpress-real-estate' ); ?></a>
					<?php endif; ?>
				</div>
			</div>
		</aside>

		<div class="ppd-single__body">
			<section class="ppd-sec">
				<h2 class="ppd-sec__title"><?php esc_html_e( 'Overview', 'premiumpress-real-estate' ); ?></h2>
				<div class="ppd-sec__box ppd-single__content">
					<?php echo $args['content']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- already-filtered post content. ?>
				</div>
			</section>

			<?php if ( $pprealestate_details ) : ?>
				<section class="ppd-sec">
					<h2 class="ppd-sec__title"><?php esc_html_e( 'Details', 'premiumpress-real-estate' ); ?></h2>
					<dl class="ppd-facts">
						<?php foreach ( $pprealestate_details as $pprealestate_label => $pprealestate_value ) : ?>
							<div class="ppd-fact"><dt><?php echo esc_html( $pprealestate_label ); ?></dt><dd><?php echo esc_html( $pprealestate_value ); ?></dd></div>
						<?php endforeach; ?>
					</dl>
				</section>
			<?php endif; ?>

			<?php if ( $pprealestate_hours ) : ?>
				<section class="ppd-sec">
					<h2 class="ppd-sec__title"><?php esc_html_e( 'Opening hours', 'premiumpress-real-estate' ); ?></h2>
					<div class="ppd-sec__box">
						<table class="ppd-hours-table">
							<tbody>
								<?php
								$pprealestate_today = strtolower( current_datetime()->format( 'D' ) );
								foreach ( PPRealEstate_Meta::days() as $pprealestate_day => $pprealestate_label ) :
									$pprealestate_d = $pprealestate_hours[ $pprealestate_day ] ?? array();
									?>
									<tr<?php echo $pprealestate_day === $pprealestate_today ? ' class="is-today"' : ''; ?>>
										<th scope="row"><?php echo esc_html( $pprealestate_label ); ?></th>
										<td>
											<?php
											if ( empty( $pprealestate_d['open'] ) ) {
												esc_html_e( 'Closed', 'premiumpress-real-estate' );
											} elseif ( ! empty( $pprealestate_d['h24'] ) ) {
												esc_html_e( 'Open 24 hours', 'premiumpress-real-estate' );
											} else {
												echo esc_html( implode( ', ', array_map( array( 'PPRealEstate_Listing', 'format_range' ), $pprealestate_d['ranges'] ) ) );
											}
											?>
										</td>
									</tr>
								<?php endforeach; ?>
							</tbody>
						</table>
					</div>
				</section>
			<?php endif; ?>

			<?php echo PPRealEstate_Engage::reviews_html( $pprealestate_id ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- template escapes. ?>

			<?php do_action( 'pprealestate_single_after_content', $pprealestate_id ); ?>

			<?php echo PPRealEstate_Frontend::template( 'listing-forms', array( 'post_id' => $pprealestate_id ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- template escapes. ?>
		</div>
	</div>

	<?php if ( $pprealestate_related ) : ?>
		<section class="ppd-related">
			<?php /* translators: %s: plural item name, lowercase */ ?>
			<h2 class="ppd-related__title"><?php echo esc_html( sprintf( __( 'Related %s', 'premiumpress-real-estate' ), mb_strtolower( (string) $pprealestate_p['plural'] ) ) ); ?></h2>
			<div class="ppd-grid-list" style="--ppd-cols:4">
				<?php foreach ( $pprealestate_related as $pprealestate_rel ) : ?>
					<?php
					echo PPRealEstate_Frontend::template( // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- template escapes.
						'card',
						array(
							'post_id' => (int) $pprealestate_rel->ID,
							'excerpt' => true,
						)
					);
					?>
				<?php endforeach; ?>
			</div>
		</section>
	<?php endif; ?>
</div>
