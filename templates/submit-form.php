<?php
/**
 * Front-end add / edit form.
 *
 * Override by copying to yourtheme/pprealestate/submit-form.php. Keep the field
 * names: PPRealEstate_Submit::handle() reads them.
 *
 * @package PremiumPress
 *
 * @var array{post_id:int, action:string} $args
 */

defined( 'ABSPATH' ) || exit;

$pprealestate_id      = (int) $args['post_id'];
$pprealestate_post    = $pprealestate_id ? get_post( $pprealestate_id ) : null;
$pprealestate_profile = PPRealEstate_Profiles::current();
$pprealestate_one     = mb_strtolower( (string) $pprealestate_profile['singular'] );
$pprealestate_uid     = wp_unique_id( 'ppd-sub-' );
$pprealestate_meta    = static function ( $key ) use ( $pprealestate_id ) {
	return $pprealestate_id ? (string) get_post_meta( $pprealestate_id, $key, true ) : '';
};
$pprealestate_term    = static function ( $tax ) use ( $pprealestate_id ) {
	$t = $pprealestate_id ? get_the_terms( $pprealestate_id, $tax ) : false;
	if ( ! $pprealestate_id && PPRealEstate_Post_Types::TAX_LOCATION === $tax ) {
		return PPRealEstate_Wizard::home_place(); // New listings start in the town picked in setup.
	}
	return is_array( $t ) && $t ? (int) $t[0]->term_id : 0;
};
$pprealestate_images  = $pprealestate_id ? PPRealEstate_Listing::image_ids( $pprealestate_id ) : array();
$pprealestate_terms   = PPRealEstate_Settings::get()['terms_page'];
?>
<div class="ppd ppd-submit">
	<?php if ( $pprealestate_post ) : ?>
		<p class="ppd-submit__status">
			<?php
			$pprealestate_status = get_post_status_object( (string) $pprealestate_post->post_status );
			/* translators: %s: status, e.g. Pending */
			echo esc_html( sprintf( __( 'Status: %s', 'premiumpress-real-estate' ), $pprealestate_status ? $pprealestate_status->label : $pprealestate_post->post_status ) );
			if ( 'publish' === $pprealestate_post->post_status ) {
				echo ' &middot; <a href="' . esc_url( (string) get_permalink( $pprealestate_post ) ) . '">' . esc_html__( 'View', 'premiumpress-real-estate' ) . '</a>';
			}
			?>
		</p>
	<?php endif; ?>

	<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" enctype="multipart/form-data" class="ppd-form">
		<input type="hidden" name="action" value="<?php echo esc_attr( $args['action'] ); ?>">
		<input type="hidden" name="post_id" value="<?php echo esc_attr( (string) $pprealestate_id ); ?>">
		<?php wp_nonce_field( $args['action'], '_ppd_nonce' ); ?>
		<?php echo PPRealEstate_Antispam::fields( $args['action'] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in fields(). ?>

		<fieldset class="ppd-form__group">
			<legend><?php esc_html_e( 'About', 'premiumpress-real-estate' ); ?></legend>
			<p class="ppd-form__field">
				<label for="<?php echo esc_attr( $pprealestate_uid ); ?>-title"><?php esc_html_e( 'Title', 'premiumpress-real-estate' ); ?> <span class="ppd-req" aria-hidden="true">*</span></label>
				<input type="text" id="<?php echo esc_attr( $pprealestate_uid ); ?>-title" name="ppd_title" required maxlength="200" value="<?php echo esc_attr( $pprealestate_post ? $pprealestate_post->post_title : '' ); ?>">
			</p>
			<p class="ppd-form__field">
				<label for="<?php echo esc_attr( $pprealestate_uid ); ?>-desc"><?php esc_html_e( 'Description', 'premiumpress-real-estate' ); ?></label>
				<textarea id="<?php echo esc_attr( $pprealestate_uid ); ?>-desc" name="ppd_description" rows="7"><?php echo esc_textarea( $pprealestate_post ? wp_strip_all_tags( (string) $pprealestate_post->post_content ) : '' ); ?></textarea>
			</p>
			<div class="ppd-form__row">
				<?php
				foreach ( array(
					'ppd_cat' => array( PPRealEstate_Post_Types::TAX_CATEGORY, (string) ( $pprealestate_profile['cat_label'] ?? __( 'Category', 'premiumpress-real-estate' ) ) ),
					'ppd_loc' => array( PPRealEstate_Post_Types::TAX_LOCATION, __( 'Location', 'premiumpress-real-estate' ) ),
				) as $pprealestate_name => $pprealestate_tax ) :
					if ( 'ppd_loc' === $pprealestate_name && ! PPRealEstate_Profiles::has_section( 'location' ) ) {
						continue;
					}
					$pprealestate_list = get_terms(
						array(
							'taxonomy'   => $pprealestate_tax[0],
							'hide_empty' => false,
						)
					);
					if ( ! is_array( $pprealestate_list ) || ! $pprealestate_list ) {
						continue;
					}
					?>
					<p class="ppd-form__field">
						<label for="<?php echo esc_attr( $pprealestate_uid . '-' . $pprealestate_name ); ?>"><?php echo esc_html( $pprealestate_tax[1] ); ?></label>
						<select id="<?php echo esc_attr( $pprealestate_uid . '-' . $pprealestate_name ); ?>" name="<?php echo esc_attr( $pprealestate_name ); ?>">
							<option value=""><?php esc_html_e( '— Choose —', 'premiumpress-real-estate' ); ?></option>
							<?php foreach ( $pprealestate_list as $pprealestate_t ) : ?>
								<option value="<?php echo esc_attr( (string) $pprealestate_t->term_id ); ?>" <?php selected( $pprealestate_t->term_id, $pprealestate_term( $pprealestate_tax[0] ) ); ?>><?php echo esc_html( $pprealestate_t->name ); ?></option>
							<?php endforeach; ?>
						</select>
					</p>
				<?php endforeach; ?>
			</div>
		</fieldset>

		<?php if ( PPRealEstate_Profiles::fields() ) : ?>
			<fieldset class="ppd-form__group">
				<legend><?php esc_html_e( 'Details', 'premiumpress-real-estate' ); ?></legend>
				<div class="ppd-form__row">
					<?php
					foreach ( PPRealEstate_Profiles::fields() as $pprealestate_key => $pprealestate_field ) :
						$pprealestate_value = $pprealestate_id ? PPRealEstate_Profiles::get_field( (int) $pprealestate_id, $pprealestate_key, $pprealestate_field ) : '';
						$pprealestate_fid   = $pprealestate_uid . '-f-' . $pprealestate_key;
						$pprealestate_type  = (string) ( $pprealestate_field['type'] ?? 'text' );
						$pprealestate_label = (string) $pprealestate_field['label'] . ( ! empty( $pprealestate_field['money'] ) ? ' (' . PPRealEstate_Profiles::currency_symbol() . ')' : '' );
						$pprealestate_req   = ! empty( $pprealestate_field['required'] );
						?>
						<?php if ( 'title' === $pprealestate_type ) : ?>
							<h3 class="ppd-form__caption ppd-form__field--wide"><?php echo esc_html( $pprealestate_label ); ?></h3>
						<?php elseif ( 'radio' === $pprealestate_type ) : ?>
							<fieldset class="ppd-form__field ppd-form__field--wide">
								<legend><?php echo esc_html( $pprealestate_label ); ?><?php echo $pprealestate_req ? ' <span class="ppd-req" aria-hidden="true">*</span>' : ''; ?></legend>
								<div class="ppd-form__checks">
									<?php foreach ( (array) $pprealestate_field['options'] as $pprealestate_opt ) : ?>
										<label><input type="radio" name="ppd_f[<?php echo esc_attr( $pprealestate_key ); ?>]" value="<?php echo esc_attr( $pprealestate_opt ); ?>" <?php checked( $pprealestate_opt, $pprealestate_value ); ?><?php echo $pprealestate_req ? ' required' : ''; ?>> <?php echo esc_html( $pprealestate_opt ); ?></label>
									<?php endforeach; ?>
								</div>
							</fieldset>
						<?php elseif ( 'textarea' === $pprealestate_type ) : ?>
							<p class="ppd-form__field ppd-form__field--wide">
								<label for="<?php echo esc_attr( $pprealestate_fid ); ?>"><?php echo esc_html( $pprealestate_label ); ?><?php echo $pprealestate_req ? ' <span class="ppd-req" aria-hidden="true">*</span>' : ''; ?></label>
								<textarea id="<?php echo esc_attr( $pprealestate_fid ); ?>" name="ppd_f[<?php echo esc_attr( $pprealestate_key ); ?>]" rows="4"<?php echo $pprealestate_req ? ' required' : ''; ?>><?php echo esc_textarea( $pprealestate_value ); ?></textarea>
								<?php if ( ! empty( $pprealestate_field['help'] ) ) : ?>
									<span class="ppd-form__help"><?php echo esc_html( (string) $pprealestate_field['help'] ); ?></span>
								<?php endif; ?>
							</p>
						<?php elseif ( 'checkbox' === $pprealestate_type ) : ?>
							<fieldset class="ppd-form__field ppd-form__field--wide">
								<legend><?php echo esc_html( $pprealestate_label ); ?><?php echo $pprealestate_req ? ' <span class="ppd-req" aria-hidden="true">*</span>' : ''; ?></legend>
								<div class="ppd-form__checks">
									<?php foreach ( PPRealEstate_Profiles::options( $pprealestate_field ) as $pprealestate_opt => $pprealestate_opt_label ) : ?>
										<label><input type="checkbox" name="ppd_f[<?php echo esc_attr( $pprealestate_key ); ?>][]" value="<?php echo esc_attr( (string) $pprealestate_opt ); ?>" <?php checked( in_array( (string) $pprealestate_opt, array_map( 'trim', explode( ',', $pprealestate_value ) ), true ) ); ?>> <?php echo esc_html( $pprealestate_opt_label ); ?></label>
									<?php endforeach; ?>
								</div>
							</fieldset>
						<?php elseif ( 'select' === $pprealestate_type ) : ?>
							<p class="ppd-form__field">
								<label for="<?php echo esc_attr( $pprealestate_fid ); ?>"><?php echo esc_html( $pprealestate_label ); ?><?php echo $pprealestate_req ? ' <span class="ppd-req" aria-hidden="true">*</span>' : ''; ?></label>
								<select id="<?php echo esc_attr( $pprealestate_fid ); ?>" name="ppd_f[<?php echo esc_attr( $pprealestate_key ); ?>]"<?php echo $pprealestate_req ? ' required' : ''; ?>>
									<option value=""><?php esc_html_e( '— Choose —', 'premiumpress-real-estate' ); ?></option>
									<?php foreach ( PPRealEstate_Profiles::options( $pprealestate_field ) as $pprealestate_opt => $pprealestate_opt_label ) : ?>
										<option value="<?php echo esc_attr( (string) $pprealestate_opt ); ?>" <?php selected( (string) $pprealestate_opt, $pprealestate_value ); ?>><?php echo esc_html( $pprealestate_opt_label ); ?></option>
									<?php endforeach; ?>
								</select>
							</p>
						<?php else : ?>
							<p class="ppd-form__field">
								<label for="<?php echo esc_attr( $pprealestate_fid ); ?>"><?php echo esc_html( $pprealestate_label ); ?><?php echo $pprealestate_req ? ' <span class="ppd-req" aria-hidden="true">*</span>' : ''; ?></label>
								<input type="<?php echo esc_attr( in_array( $pprealestate_type, array( 'number', 'url', 'date' ), true ) ? $pprealestate_type : 'text' ); ?>" id="<?php echo esc_attr( $pprealestate_fid ); ?>" name="ppd_f[<?php echo esc_attr( $pprealestate_key ); ?>]" value="<?php echo esc_attr( $pprealestate_value ); ?>"<?php echo 'number' === $pprealestate_type ? ' min="0" step="any"' : ''; ?><?php echo $pprealestate_req ? ' required' : ''; ?>>
								<?php if ( ! empty( $pprealestate_field['help'] ) ) : ?>
									<span class="ppd-form__help"><?php echo esc_html( (string) $pprealestate_field['help'] ); ?></span>
								<?php endif; ?>
							</p>
						<?php endif; ?>
					<?php endforeach; ?>
				</div>
			</fieldset>
		<?php endif; ?>

		<?php
		$pprealestate_groups = array();
		if ( PPRealEstate_Profiles::has_section( 'contact' ) ) {
			$pprealestate_groups[ __( 'Contact', 'premiumpress-real-estate' ) ] = PPRealEstate_Meta::contact_fields();
		}
		if ( PPRealEstate_Profiles::has_section( 'location' ) ) {
			$pprealestate_groups[ __( 'Address', 'premiumpress-real-estate' ) ] = PPRealEstate_Meta::location_fields();
		}
		foreach ( $pprealestate_groups as $pprealestate_legend => $pprealestate_fields ) :
			?>
			<fieldset class="ppd-form__group">
				<legend><?php echo esc_html( $pprealestate_legend ); ?></legend>
				<div class="ppd-form__row">
					<?php foreach ( $pprealestate_fields as $pprealestate_key => $pprealestate_def ) : ?>
						<p class="ppd-form__field">
							<label for="<?php echo esc_attr( $pprealestate_uid . '-' . $pprealestate_key ); ?>"><?php echo esc_html( $pprealestate_def[0] ); ?></label>
							<input type="<?php echo esc_attr( $pprealestate_def[1] ); ?>" id="<?php echo esc_attr( $pprealestate_uid . '-' . $pprealestate_key ); ?>" name="ppd[<?php echo esc_attr( $pprealestate_key ); ?>]" value="<?php echo esc_attr( $pprealestate_meta( $pprealestate_key ) ); ?>" placeholder="<?php echo esc_attr( $pprealestate_def[2] ); ?>">
						</p>
					<?php endforeach; ?>
				</div>
				<?php if ( PPRealEstate_Meta::location_fields() === $pprealestate_fields ) : ?>
					<?php echo PPRealEstate_Submit::pin_picker( $pprealestate_id ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in pin_picker(). ?>
				<?php endif; ?>
			</fieldset>
		<?php endforeach; ?>

		<?php if ( PPRealEstate_Profiles::has_section( 'hours' ) ) : ?>
			<fieldset class="ppd-form__group">
				<legend><?php esc_html_e( 'Opening hours', 'premiumpress-real-estate' ); ?></legend>
				<table class="ppd-form__hours">
					<tbody>
						<?php
						$pprealestate_hours = $pprealestate_id ? PPRealEstate_Meta::hours( $pprealestate_id ) : array();
						foreach ( PPRealEstate_Meta::days() as $pprealestate_day => $pprealestate_label ) :
							$pprealestate_d = $pprealestate_hours[ $pprealestate_day ] ?? array();
							$pprealestate_r = $pprealestate_d['ranges'][0] ?? array(
								'from' => '',
								'to'   => '',
							);
							?>
							<tr>
								<th scope="row"><?php echo esc_html( $pprealestate_label ); ?></th>
								<td><label><input type="checkbox" name="ppd_hours[<?php echo esc_attr( $pprealestate_day ); ?>][open]" value="1" <?php checked( ! empty( $pprealestate_d['open'] ) ); ?>> <?php esc_html_e( 'Open', 'premiumpress-real-estate' ); ?></label></td>
								<td>
									<?php /* translators: %s: day of the week */ ?>
									<input type="time" name="ppd_hours[<?php echo esc_attr( $pprealestate_day ); ?>][from]" value="<?php echo esc_attr( $pprealestate_r['from'] ); ?>" aria-label="<?php echo esc_attr( sprintf( __( '%s opening time', 'premiumpress-real-estate' ), $pprealestate_label ) ); ?>">
									&ndash;
									<?php /* translators: %s: day of the week */ ?>
									<input type="time" name="ppd_hours[<?php echo esc_attr( $pprealestate_day ); ?>][to]" value="<?php echo esc_attr( $pprealestate_r['to'] ); ?>" aria-label="<?php echo esc_attr( sprintf( __( '%s closing time', 'premiumpress-real-estate' ), $pprealestate_label ) ); ?>">
								</td>
								<td><label><input type="checkbox" name="ppd_hours[<?php echo esc_attr( $pprealestate_day ); ?>][h24]" value="1" <?php checked( ! empty( $pprealestate_d['h24'] ) ); ?>> <?php esc_html_e( '24 hours', 'premiumpress-real-estate' ); ?></label></td>
							</tr>
						<?php endforeach; ?>
					</tbody>
				</table>
			</fieldset>
		<?php endif; ?>

		<fieldset class="ppd-form__group">
			<legend><?php esc_html_e( 'Photos', 'premiumpress-real-estate' ); ?></legend>
			<?php if ( $pprealestate_images ) : ?>
				<div class="ppd-form__thumbs">
					<?php foreach ( $pprealestate_images as $pprealestate_img ) : ?>
						<?php echo wp_get_attachment_image( $pprealestate_img, 'thumbnail' ); ?>
					<?php endforeach; ?>
				</div>
			<?php endif; ?>
			<?php $pprealestate_room = PPRealEstate_Submit::MAX_IMAGES - count( $pprealestate_images ); ?>
			<?php if ( $pprealestate_room > 0 ) : ?>
				<p class="ppd-form__field">
					<label for="<?php echo esc_attr( $pprealestate_uid ); ?>-images"><?php esc_html_e( 'Add photos', 'premiumpress-real-estate' ); ?></label>
					<input type="file" id="<?php echo esc_attr( $pprealestate_uid ); ?>-images" name="ppd_images[]" accept="image/jpeg,image/png,image/webp,image/gif" multiple>
					<?php /* translators: %d: how many more photos can be added */ ?>
					<span class="ppd-form__help"><?php echo esc_html( sprintf( _n( 'You can add %d more photo. JPG, PNG, WebP or GIF, up to 5 MB each. The first becomes the main photo.', 'You can add %d more photos. JPG, PNG, WebP or GIF, up to 5 MB each. The first becomes the main photo.', $pprealestate_room, 'premiumpress-real-estate' ), $pprealestate_room ) ); ?></span>
				</p>
			<?php else : ?>
				<p class="ppd-form__help"><?php esc_html_e( 'You\'ve reached the photo limit.', 'premiumpress-real-estate' ); ?></p>
			<?php endif; ?>
		</fieldset>

		<?php if ( ! $pprealestate_id && $pprealestate_terms && 'publish' === get_post_status( $pprealestate_terms ) ) : ?>
			<p class="ppd-form__terms">
				<label>
					<input type="checkbox" name="ppd_terms" value="1" required>
					<?php
					printf(
						/* translators: %s: link to the terms page */
						esc_html__( 'I agree to the %s', 'premiumpress-real-estate' ),
						'<a href="' . esc_url( (string) get_permalink( $pprealestate_terms ) ) . '" target="_blank" rel="noopener">' . esc_html( get_the_title( $pprealestate_terms ) ) . '</a>'
					);
					?>
				</label>
			</p>
		<?php endif; ?>

		<p class="ppd-form__actions">
			<button type="submit" class="ppd-button wp-element-button">
				<?php
				if ( $pprealestate_id ) {
					esc_html_e( 'Save changes', 'premiumpress-real-estate' );
				} else {
					/* translators: %s: item name, e.g. listing */
					echo esc_html( sprintf( __( 'Submit %s', 'premiumpress-real-estate' ), $pprealestate_one ) );
				}
				?>
			</button>
			<?php if ( '' !== PPRealEstate_Pages::url( 'account' ) ) : ?>
				<?php /* translators: %s: plural item name */ ?>
				<a href="<?php echo esc_url( PPRealEstate_Pages::url( 'account' ) ); ?>"><?php echo esc_html( sprintf( __( 'Back to my %s', 'premiumpress-real-estate' ), mb_strtolower( (string) $pprealestate_profile['plural'] ) ) ); ?></a>
			<?php endif; ?>
		</p>
	</form>
</div>
