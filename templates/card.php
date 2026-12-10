<?php
/**
 * One listing card in a grid.
 *
 * Override by copying to yourtheme/pprealestate/card.php.
 *
 * @package PremiumPress
 *
 * @var array{post_id:int, excerpt:bool, distance?:string} $args
 */

defined( 'ABSPATH' ) || exit;

$pprealestate_id    = (int) $args['post_id'];
$pprealestate_link  = get_permalink( $pprealestate_id );
$pprealestate_img   = PPRealEstate_Listing::primary_image_id( $pprealestate_id );
$pprealestate_cat   = PPRealEstate_Listing::category( $pprealestate_id );
$pprealestate_place = PPRealEstate_Listing::place( $pprealestate_id );
$pprealestate_open  = PPRealEstate_Profiles::has_section( 'hours' ) ? PPRealEstate_Listing::open_now( $pprealestate_id ) : null;

// Profile fields marked for cards, e.g. Price and Condition on a classifieds site.
$pprealestate_facts = array();
foreach ( PPRealEstate_Profiles::fields() as $pprealestate_key => $pprealestate_field ) {
	if ( ! empty( $pprealestate_field['card'] ) ) {
		$pprealestate_value = PPRealEstate_Profiles::display( (int) $pprealestate_id, $pprealestate_key, $pprealestate_field );
		if ( '' !== $pprealestate_value ) {
			$pprealestate_facts[] = $pprealestate_value;
		}
	}
}

// Built-in design: the PremiumPress Directory theme's card.
if ( PPRealEstate_Design::is_builtin() ) :
	$pprealestate_stats = PPRealEstate_Engage::stats( $pprealestate_id );
	?>
	<article class="ppd-card ppd-card--theme">
		<a class="ppd-card__media" href="<?php echo esc_url( (string) $pprealestate_link ); ?>" tabindex="-1" aria-hidden="true">
			<?php if ( $pprealestate_img ) : ?>
				<?php echo wp_get_attachment_image( $pprealestate_img, 'medium_large', false, array( 'loading' => 'lazy' ) ); ?>
			<?php else : ?>
				<span class="ppd-card__placeholder"><svg viewBox="0 0 24 24" width="40" height="40" aria-hidden="true" focusable="false"><path fill="currentColor" d="M12 2a7 7 0 0 0-7 7c0 5.25 7 13 7 13s7-7.75 7-13a7 7 0 0 0-7-7Zm0 9.5A2.5 2.5 0 1 1 12 6.5a2.5 2.5 0 0 1 0 5Z"/></svg></span>
			<?php endif; ?>
			<?php if ( PPRealEstate_Lifecycle::is_featured( $pprealestate_id ) ) : ?>
				<span class="ppd-pill ppd-pill--featured"><?php esc_html_e( 'Featured', 'premiumpress-real-estate' ); ?></span>
			<?php elseif ( $pprealestate_cat ) : ?>
				<span class="ppd-pill"><?php echo esc_html( $pprealestate_cat->name ); ?></span>
			<?php endif; ?>
			<?php if ( null !== $pprealestate_open ) : ?>
				<span class="ppd-badge ppd-card__open <?php echo $pprealestate_open ? 'is-open' : 'is-closed'; ?>"><?php echo $pprealestate_open ? esc_html__( 'Open now', 'premiumpress-real-estate' ) : esc_html__( 'Closed', 'premiumpress-real-estate' ); ?></span>
			<?php endif; ?>
		</a>
		<?php echo PPRealEstate_Engage::fav_button( $pprealestate_id, 'ppd-fav-form--card' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in fav_button(). ?>
		<div class="ppd-card__body">
			<div class="ppd-card__head">
				<h3 class="ppd-card__title"><a href="<?php echo esc_url( (string) $pprealestate_link ); ?>"><?php echo esc_html( get_the_title( $pprealestate_id ) ); ?></a></h3>
				<?php if ( $pprealestate_stats['count'] ) : ?>
					<?php /* translators: %s: average rating */ ?>
					<span class="ppd-card__rating" aria-label="<?php echo esc_attr( sprintf( __( 'Rated %s out of 5', 'premiumpress-real-estate' ), number_format_i18n( $pprealestate_stats['avg'], 1 ) ) ); ?>">&#9733; <?php echo esc_html( number_format_i18n( $pprealestate_stats['avg'], 1 ) ); ?></span>
				<?php endif; ?>
			</div>
			<?php if ( ! empty( $args['excerpt'] ) ) : ?>
				<p class="ppd-card__excerpt"><?php echo esc_html( wp_trim_words( has_excerpt( $pprealestate_id ) ? get_the_excerpt( $pprealestate_id ) : wp_strip_all_tags( (string) get_post_field( 'post_content', $pprealestate_id ) ), 16 ) ); ?></p>
			<?php endif; ?>
			<div class="ppd-card__foot">
				<?php if ( $pprealestate_facts ) : ?>
					<span class="ppd-card__price"><?php echo esc_html( implode( ' · ', $pprealestate_facts ) ); ?></span>
				<?php endif; ?>
				<?php if ( '' !== $pprealestate_place || ! empty( $args['distance'] ) ) : ?>
					<span class="ppd-card__place"><svg viewBox="0 0 24 24" width="14" height="14" aria-hidden="true" focusable="false"><path fill="none" stroke="currentColor" stroke-width="2" d="M12 21s-7-6.3-7-12a7 7 0 0 1 14 0c0 5.7-7 12-7 12Z"/><circle cx="12" cy="9" r="2.5" fill="none" stroke="currentColor" stroke-width="2"/></svg><?php echo esc_html( $pprealestate_place ); ?><?php echo ! empty( $args['distance'] ) ? ' &middot; ' . esc_html( (string) $args['distance'] ) : ''; ?></span>
				<?php endif; ?>
				<a class="ppd-card__more" href="<?php echo esc_url( (string) $pprealestate_link ); ?>"><?php esc_html_e( 'View details', 'premiumpress-real-estate' ); ?> &rarr;<span class="screen-reader-text"> <?php echo esc_html( get_the_title( $pprealestate_id ) ); ?></span></a>
			</div>
		</div>
	</article>
	<?php
	return;
endif;
?>
<article class="ppd-card">
	<a class="ppd-card__media" href="<?php echo esc_url( (string) $pprealestate_link ); ?>" tabindex="-1" aria-hidden="true">
		<?php if ( $pprealestate_img ) : ?>
			<?php echo wp_get_attachment_image( $pprealestate_img, 'medium_large', false, array( 'loading' => 'lazy' ) ); ?>
		<?php else : ?>
			<span class="ppd-card__placeholder">
				<svg viewBox="0 0 24 24" width="40" height="40" aria-hidden="true" focusable="false"><path fill="currentColor" d="M12 2a7 7 0 0 0-7 7c0 5.25 7 13 7 13s7-7.75 7-13a7 7 0 0 0-7-7Zm0 9.5A2.5 2.5 0 1 1 12 6.5a2.5 2.5 0 0 1 0 5Z"/></svg>
			</span>
		<?php endif; ?>
		<?php
		$pprealestate_badge = (string) apply_filters( 'pprealestate_card_badge', '', $pprealestate_id );
		if ( '' !== $pprealestate_badge ) :
			?>
			<span class="ppd-badge ppd-badge--status"><?php echo esc_html( $pprealestate_badge ); ?></span>
		<?php elseif ( PPRealEstate_Lifecycle::is_featured( $pprealestate_id ) ) : ?>
			<span class="ppd-badge ppd-badge--featured"><?php esc_html_e( 'Featured', 'premiumpress-real-estate' ); ?></span>
		<?php elseif ( null !== $pprealestate_open ) : ?>
			<span class="ppd-badge <?php echo $pprealestate_open ? 'is-open' : 'is-closed'; ?>"><?php echo $pprealestate_open ? esc_html__( 'Open now', 'premiumpress-real-estate' ) : esc_html__( 'Closed', 'premiumpress-real-estate' ); ?></span>
		<?php endif; ?>
	</a>
	<?php echo PPRealEstate_Engage::fav_button( $pprealestate_id, 'ppd-fav-form--card' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in fav_button(). ?>
	<div class="ppd-card__body">
		<?php if ( $pprealestate_cat ) : ?>
			<p class="ppd-card__cat"><?php echo esc_html( $pprealestate_cat->name ); ?></p>
		<?php endif; ?>
		<h3 class="ppd-card__title"><a href="<?php echo esc_url( (string) $pprealestate_link ); ?>"><?php echo esc_html( get_the_title( $pprealestate_id ) ); ?></a></h3>
		<?php if ( $pprealestate_facts ) : ?>
			<p class="ppd-card__facts"><?php echo esc_html( implode( ' · ', $pprealestate_facts ) ); ?></p>
		<?php endif; ?>
		<?php if ( '' !== $pprealestate_place || ! empty( $args['distance'] ) ) : ?>
			<p class="ppd-card__place">
				<?php echo esc_html( $pprealestate_place ); ?>
				<?php if ( ! empty( $args['distance'] ) ) : ?>
					<span class="ppd-card__distance"><?php echo esc_html( (string) $args['distance'] ); ?></span>
				<?php endif; ?>
			</p>
		<?php endif; ?>
		<?php if ( ! empty( $args['excerpt'] ) ) : ?>
			<p class="ppd-card__excerpt"><?php echo esc_html( wp_trim_words( has_excerpt( $pprealestate_id ) ? get_the_excerpt( $pprealestate_id ) : wp_strip_all_tags( (string) get_post_field( 'post_content', $pprealestate_id ) ), 18 ) ); ?></p>
		<?php endif; ?>
	</div>
</article>
