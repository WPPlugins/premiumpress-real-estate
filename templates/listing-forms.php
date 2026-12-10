<?php
/**
 * Contact-the-owner form and "Report this" on a listing page.
 *
 * Override by copying to yourtheme/pprealestate/listing-forms.php.
 *
 * @package PremiumPress
 *
 * @var array{post_id:int} $args
 */

defined( 'ABSPATH' ) || exit;

$pprealestate_id      = (int) $args['post_id'];
$pprealestate_uid     = wp_unique_id( 'ppd-lf-' );
$pprealestate_user    = wp_get_current_user();
$pprealestate_contact = PPRealEstate_Profiles::has_section( 'contact' ) && '' !== PPRealEstate_Engage::contact_email( $pprealestate_id )
	&& (int) get_post_field( 'post_author', $pprealestate_id ) !== get_current_user_id()
	&& (bool) apply_filters( 'pprealestate_show_contact', true, $pprealestate_id );
?>
<?php if ( $pprealestate_contact ) : ?>
	<section class="ppd-card-box" id="ppd-contact">
		<h2 class="ppd-card-box__title"><?php esc_html_e( 'Send a message', 'premiumpress-real-estate' ); ?></h2>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="ppd-form ppd-form--compact">
			<input type="hidden" name="action" value="<?php echo esc_attr( PPRealEstate_Engage::A_CONTACT ); ?>">
			<input type="hidden" name="post_id" value="<?php echo esc_attr( (string) $pprealestate_id ); ?>">
			<?php wp_nonce_field( PPRealEstate_Engage::A_CONTACT . '_' . $pprealestate_id, '_ppd_nonce' ); ?>
			<?php echo PPRealEstate_Antispam::fields( PPRealEstate_Engage::A_CONTACT ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in fields(). ?>
			<p class="ppd-form__field">
				<label for="<?php echo esc_attr( $pprealestate_uid ); ?>-name"><?php esc_html_e( 'Your name', 'premiumpress-real-estate' ); ?></label>
				<input type="text" id="<?php echo esc_attr( $pprealestate_uid ); ?>-name" name="ppd_name" required autocomplete="name" value="<?php echo esc_attr( $pprealestate_user->exists() ? $pprealestate_user->display_name : '' ); ?>">
			</p>
			<p class="ppd-form__field">
				<label for="<?php echo esc_attr( $pprealestate_uid ); ?>-email"><?php esc_html_e( 'Your email', 'premiumpress-real-estate' ); ?></label>
				<input type="email" id="<?php echo esc_attr( $pprealestate_uid ); ?>-email" name="ppd_email" required autocomplete="email" value="<?php echo esc_attr( $pprealestate_user->exists() ? $pprealestate_user->user_email : '' ); ?>">
			</p>
			<p class="ppd-form__field">
				<label for="<?php echo esc_attr( $pprealestate_uid ); ?>-msg"><?php esc_html_e( 'Message', 'premiumpress-real-estate' ); ?></label>
				<textarea id="<?php echo esc_attr( $pprealestate_uid ); ?>-msg" name="ppd_message" rows="4" required minlength="10" maxlength="3000"></textarea>
			</p>
			<p><button type="submit" class="ppd-button wp-element-button"><?php esc_html_e( 'Send', 'premiumpress-real-estate' ); ?></button></p>
			<p class="ppd-form__help"><?php echo wp_kses_post( PPRealEstate_Engage::privacy_note( __( 'Your message and email address go straight to the owner by email.', 'premiumpress-real-estate' ) ) ); ?></p>
		</form>
	</section>
<?php endif; ?>

<details class="ppd-disclosure ppd-report" id="ppd-report">
	<summary><?php esc_html_e( 'Report this', 'premiumpress-real-estate' ); ?></summary>
	<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="ppd-form ppd-form--compact">
		<input type="hidden" name="action" value="<?php echo esc_attr( PPRealEstate_Engage::A_REPORT ); ?>">
		<input type="hidden" name="post_id" value="<?php echo esc_attr( (string) $pprealestate_id ); ?>">
		<?php wp_nonce_field( PPRealEstate_Engage::A_REPORT . '_' . $pprealestate_id, '_ppd_nonce' ); ?>
		<?php echo PPRealEstate_Antispam::fields( PPRealEstate_Engage::A_REPORT ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in fields(). ?>
		<fieldset class="ppd-form__field">
			<legend><?php esc_html_e( 'What\'s wrong?', 'premiumpress-real-estate' ); ?></legend>
			<?php foreach ( PPRealEstate_Engage::report_reasons() as $pprealestate_key => $pprealestate_label ) : ?>
				<label class="ppd-form__radio"><input type="radio" name="ppd_reason" value="<?php echo esc_attr( $pprealestate_key ); ?>" required> <?php echo esc_html( $pprealestate_label ); ?></label>
			<?php endforeach; ?>
		</fieldset>
		<p class="ppd-form__field">
			<label for="<?php echo esc_attr( $pprealestate_uid ); ?>-note"><?php esc_html_e( 'Details (optional)', 'premiumpress-real-estate' ); ?></label>
			<textarea id="<?php echo esc_attr( $pprealestate_uid ); ?>-note" name="ppd_note" rows="3" maxlength="1000"></textarea>
		</p>
		<p><button type="submit" class="ppd-button ppd-button--ghost"><?php esc_html_e( 'Send report', 'premiumpress-real-estate' ); ?></button></p>
	</form>
</details>
