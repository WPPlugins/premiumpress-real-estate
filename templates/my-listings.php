<?php
/**
 * A member's own items, plus the items they have saved.
 *
 * Override by copying to yourtheme/pprealestate/my-listings.php.
 *
 * @package PremiumPress
 *
 * @var array{user_id:int} $args
 */

defined( 'ABSPATH' ) || exit;

$pprealestate_profile = PPRealEstate_Profiles::current();
$pprealestate_submit  = PPRealEstate_Pages::url( 'submit' );
$pprealestate_items   = get_posts(
	array(
		'post_type'      => PPRealEstate_Post_Types::TYPE,
		'post_status'    => array( 'publish', 'pending', 'draft' ),
		'author'         => (int) $args['user_id'],
		'posts_per_page' => 100,
		'orderby'        => 'date',
		'order'          => 'DESC',
	)
);
$pprealestate_saved = PPRealEstate_Engage::favourite_ids( (int) $args['user_id'] );
?>
<div class="ppd ppd-account">
	<div class="ppd-account__head">
		<?php /* translators: %s: plural item name, e.g. Listings */ ?>
		<h2 class="ppd-account__title"><?php echo esc_html( sprintf( __( 'Your %s', 'premiumpress-real-estate' ), mb_strtolower( (string) $pprealestate_profile['plural'] ) ) ); ?></h2>
		<?php if ( '' !== $pprealestate_submit ) : ?>
			<?php /* translators: %s: item name */ ?>
			<a class="ppd-button wp-element-button" href="<?php echo esc_url( $pprealestate_submit ); ?>"><?php echo esc_html( isset( $pprealestate_profile['add_title'] ) ? (string) $pprealestate_profile['add_title'] : sprintf( __( 'Add a %s', 'premiumpress-real-estate' ), mb_strtolower( (string) $pprealestate_profile['singular'] ) ) ); ?></a>
		<?php endif; ?>
	</div>

	<?php if ( ! $pprealestate_items ) : ?>
		<?php /* translators: %s: plural item name */ ?>
		<p class="ppd-empty"><?php echo esc_html( sprintf( __( 'You haven\'t added any %s yet.', 'premiumpress-real-estate' ), mb_strtolower( (string) $pprealestate_profile['plural'] ) ) ); ?></p>
	<?php else : ?>
		<ul class="ppd-account__list">
			<?php
			foreach ( $pprealestate_items as $pprealestate_item ) :
				$pprealestate_id      = (int) $pprealestate_item->ID;
				$pprealestate_expired = PPRealEstate_Lifecycle::is_expired( $pprealestate_id );
				$pprealestate_exp     = PPRealEstate_Lifecycle::expires( $pprealestate_id );
				if ( $pprealestate_expired ) {
					$pprealestate_state = array( 'expired', __( 'Expired', 'premiumpress-real-estate' ) );
				} elseif ( 'pending' === $pprealestate_item->post_status ) {
					$pprealestate_state = array( 'pending', __( 'Waiting for approval', 'premiumpress-real-estate' ) );
				} elseif ( 'draft' === $pprealestate_item->post_status ) {
					$pprealestate_state = array( 'draft', __( 'Draft', 'premiumpress-real-estate' ) );
				} else {
					$pprealestate_state = (array) apply_filters( 'pprealestate_account_state', array(), $pprealestate_id );
				}
				if ( ! $pprealestate_state ) {
					$pprealestate_state = array( 'live', __( 'Live', 'premiumpress-real-estate' ) );
				}
				$pprealestate_img = PPRealEstate_Listing::primary_image_id( $pprealestate_id );
				?>
				<li class="ppd-account__item">
					<span class="ppd-account__thumb"><?php echo $pprealestate_img ? wp_get_attachment_image( $pprealestate_img, 'thumbnail' ) : ''; ?></span>
					<span class="ppd-account__main">
						<strong><?php echo esc_html( get_the_title( $pprealestate_item ) ); ?></strong>
						<span class="ppd-account__meta">
							<span class="ppd-status ppd-status--<?php echo esc_attr( $pprealestate_state[0] ); ?>"><?php echo esc_html( $pprealestate_state[1] ); ?></span>
							<?php if ( $pprealestate_exp && ! $pprealestate_expired ) : ?>
								<?php /* translators: %s: date */ ?>
								<span><?php echo esc_html( sprintf( __( 'Expires %s', 'premiumpress-real-estate' ), wp_date( (string) get_option( 'date_format' ), $pprealestate_exp ) ) ); ?></span>
							<?php endif; ?>
						</span>
					</span>
					<span class="ppd-account__actions">
						<?php if ( 'publish' === $pprealestate_item->post_status ) : ?>
							<a href="<?php echo esc_url( (string) get_permalink( $pprealestate_item ) ); ?>"><?php esc_html_e( 'View', 'premiumpress-real-estate' ); ?></a>
						<?php endif; ?>
						<?php if ( '' !== $pprealestate_submit ) : ?>
							<a href="<?php echo esc_url( add_query_arg( 'edit', $pprealestate_id, $pprealestate_submit ) ); ?>"><?php esc_html_e( 'Edit', 'premiumpress-real-estate' ); ?></a>
						<?php endif; ?>
						<?php do_action( 'pprealestate_account_item_actions', $pprealestate_id, $pprealestate_item ); ?>
						<?php if ( $pprealestate_expired ) : ?>
							<a href="<?php echo esc_url( PPRealEstate_Submit::item_url( $pprealestate_id, 'renew' ) ); ?>"><?php esc_html_e( 'Renew', 'premiumpress-real-estate' ); ?></a>
						<?php endif; ?>
						<?php /* translators: %s: item title */ ?>
						<a class="ppd-account__delete" href="<?php echo esc_url( PPRealEstate_Submit::item_url( $pprealestate_id, 'delete' ) ); ?>" data-ppd-confirm="<?php echo esc_attr( sprintf( __( 'Delete "%s"? This can\'t be undone from here.', 'premiumpress-real-estate' ), get_the_title( $pprealestate_item ) ) ); ?>"><?php esc_html_e( 'Delete', 'premiumpress-real-estate' ); ?></a>
					</span>
				</li>
			<?php endforeach; ?>
		</ul>
	<?php endif; ?>

	<?php do_action( 'pprealestate_account_after_items', (int) $args['user_id'] ); ?>

	<h2 class="ppd-account__title ppd-account__title--saved"><?php esc_html_e( 'Saved', 'premiumpress-real-estate' ); ?></h2>
	<?php
	// Saved items that are no longer published (deleted, expired, waiting for approval) are left out by the
	// query, so show the hint whenever nothing is left to list, not only when nothing was saved.
	$pprealestate_q = $pprealestate_saved
		? new WP_Query(
			array(
				'post_type'      => PPRealEstate_Post_Types::TYPE,
				'post_status'    => 'publish',
				'post__in'       => $pprealestate_saved,
				'orderby'        => 'post__in',
				'posts_per_page' => 48,
			)
		)
		: null;
	?>
	<?php if ( ! $pprealestate_q || ! $pprealestate_q->have_posts() ) : ?>
		<p class="ppd-empty"><?php esc_html_e( 'Tap the heart on anything you like to save it here.', 'premiumpress-real-estate' ); ?></p>
	<?php else : ?>
		<?php echo PPRealEstate_Listings_Grid::cards( $pprealestate_q, false, 3 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- templates escape. ?>
	<?php endif; ?>
</div>
