<?php
/**
 * Front-end submission and "My listings".
 *
 * - `pprealestate/submit` block / `[pprealestate_submit]`: add or edit your own item.
 *   Signed-in members only; guests get log-in / register links that bring them
 *   back to the form. New items go to Pending when moderation is on.
 * - `pprealestate/my-listings` block / `[pprealestate_my_listings]`: the member's
 *   items with status, and View / Edit / Renew / Delete.
 *
 * Forms post to admin-post.php with a nonce plus PPRealEstate_Antispam; images
 * are checked for type and size and attached to the item (the theme's gallery rule).
 *
 * @package PremiumPress
 */

defined( 'ABSPATH' ) || exit;

final class PPRealEstate_Submit {

	/** Items a member may have waiting (pending or draft) at once, and new ones per hour. */
	const MAX_WAITING  = 5;
	const MAX_PER_HOUR = 10;

	const ACTION     = 'pprealestate_submit';
	const ITEM       = 'pprealestate_item';
	const MAX_IMAGES = 8;
	const MAX_BYTES  = 5242880; // 5 MB per image.

	public function register(): void {
		add_shortcode( 'pprealestate_submit', array( __CLASS__, 'render_form' ) );
		add_shortcode( 'pprealestate_my_listings', array( __CLASS__, 'render_account' ) );
		add_action( 'init', array( $this, 'blocks' ) );
		add_action( 'admin_post_' . self::ACTION, array( $this, 'handle' ) );
		add_action( 'admin_post_nopriv_' . self::ACTION, array( $this, 'handle' ) );
		add_action( 'admin_post_' . self::ITEM, array( $this, 'item_action' ) );
	}

	public function blocks(): void {
		register_block_type( PPREALESTATE_DIR . 'blocks/submit', array( 'render_callback' => array( __CLASS__, 'render_form' ) ) );
		register_block_type( PPREALESTATE_DIR . 'blocks/my-listings', array( 'render_callback' => array( __CLASS__, 'render_account' ) ) );
	}

	/** Can the current user edit this item from the front end? */
	public static function can_edit( int $post_id ): bool {
		$post = get_post( $post_id );
		if ( ! $post || PPRealEstate_Post_Types::TYPE !== $post->post_type || 'trash' === $post->post_status ) {
			return false;
		}
		return ( is_user_logged_in() && (int) $post->post_author === get_current_user_id() ) || current_user_can( 'edit_post', $post_id );
	}

	/**
	 * The "drag the pin" map under the address on the submit form. Empty when maps are off.
	 * Returns escaped HTML.
	 */
	public static function pin_picker( int $post_id ): string {
		if ( ! PPRealEstate_Map::enabled() || ! PPRealEstate_Profiles::has_section( 'location' ) ) {
			return '';
		}
		$here  = $post_id ? PPRealEstate_Listing::coords( $post_id ) : null;
		$start = $here;
		if ( ! $start ) {
			// Start the map where the directory's listings are, else show the whole world.
			$near  = get_posts(
				array(
					'post_type'      => PPRealEstate_Post_Types::TYPE,
					'post_status'    => 'publish',
					'posts_per_page' => 1,
					'fields'         => 'ids',
					'meta_key'       => 'lat', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
				)
			);
			$start = $near ? PPRealEstate_Listing::coords( (int) $near[0] ) : null;
		}
		wp_enqueue_style( 'pprealestate-leaflet' );
		wp_enqueue_script( 'pprealestate-form-map', PPREALESTATE_URL . 'assets/js/form-map.js', array( 'pprealestate-leaflet' ), PPREALESTATE_VERSION, true );
		wp_localize_script(
			'pprealestate-form-map',
			'pprealestateFormMap',
			array(
				'tiles' => PPRealEstate_Map::tiles(),
				'icons' => PPREALESTATE_URL . 'assets/vendor/leaflet/images/',
			)
		);
		$uid = wp_unique_id( 'ppd-pin-' );
		return sprintf(
			'<div class="ppd-form__field ppd-form__field--wide"><span class="ppd-form__label" id="%1$s-l">%2$s</span><div class="ppd-map ppd-form__map" data-ppd-pin data-has="%3$s" data-lat="%4$s" data-lng="%5$s" data-zoom="%6$s" role="application" aria-labelledby="%1$s-l"></div><input type="hidden" name="ppd_pin[lat]" value="%7$s" data-ppd-pin-lat><input type="hidden" name="ppd_pin[lng]" value="%8$s" data-ppd-pin-lng><span class="ppd-form__help">%9$s</span></div>',
			esc_attr( $uid ),
			esc_html__( 'Position on the map', 'premiumpress-real-estate' ),
			$here ? '1' : '0',
			esc_attr( $start ? (string) $start['lat'] : '20' ),
			esc_attr( $start ? (string) $start['lng'] : '0' ),
			esc_attr( $here ? '16' : ( $start ? '11' : '2' ) ),
			esc_attr( $here ? (string) $here['lat'] : '' ),
			esc_attr( $here ? (string) $here['lng'] : '' ),
			esc_html__( 'Click the map or drag the pin to show exactly where you are.', 'premiumpress-real-estate' )
		);
	}

	/** Log-in / register prompt that returns to the current page. */
	private static function sign_in_prompt( string $message ): string {
		// Back to this page after signing in, built from the site's own address.
		$here = is_singular() ? (string) get_permalink( (int) get_queried_object_id() ) : home_url( '/' );
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- which item to reopen.
		if ( isset( $_GET['edit'] ) ) {
			$here = add_query_arg( 'edit', absint( $_GET['edit'] ), $here ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		}
		$html  = '<div class="ppd ppd-signin"><p>' . esc_html( $message ) . '</p><p>';
		$html .= '<a class="ppd-button wp-element-button" href="' . esc_url( wp_login_url( $here ) ) . '">' . esc_html__( 'Log in', 'premiumpress-real-estate' ) . '</a>';
		if ( get_option( 'users_can_register' ) ) {
			$html .= ' <a class="ppd-button ppd-button--ghost" href="' . esc_url( add_query_arg( 'redirect_to', rawurlencode( $here ), wp_registration_url() ) ) . '">' . esc_html__( 'Create a free account', 'premiumpress-real-estate' ) . '</a>';
		}
		return $html . '</p></div>';
	}

	/** Notice passed back after a redirect (?ppd_msg=…). */
	private static function flash(): string {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display only.
		$code = isset( $_GET['ppd_msg'] ) ? sanitize_key( wp_unslash( $_GET['ppd_msg'] ) ) : '';
		$p    = PPRealEstate_Profiles::current();
		$one  = mb_strtolower( (string) $p['singular'] );
		$map  = array(
			/* translators: %s: item name, e.g. listing */
			'pending'  => array( 'success', sprintf( __( 'Thanks! Your %s has been sent for approval. We\'ll email you when it\'s live.', 'premiumpress-real-estate' ), $one ) ),
			/* translators: %s: item name */
			'live'     => array( 'success', sprintf( __( 'Your %s is live.', 'premiumpress-real-estate' ), $one ) ),
			'saved'    => array( 'success', __( 'Your changes have been saved.', 'premiumpress-real-estate' ) ),
			/* translators: %s: item name */
			'deleted'  => array( 'success', sprintf( __( 'The %s has been deleted.', 'premiumpress-real-estate' ), $one ) ),
			/* translators: %s: item name */
			'renewed'  => array( 'success', sprintf( __( 'The %s has been renewed.', 'premiumpress-real-estate' ), $one ) ),
			'spam'     => array( 'error', __( 'Sorry, that didn\'t go through. Please wait a moment and try again.', 'premiumpress-real-estate' ) ),
			/* translators: %s: item name, plural */
			'toomany'  => array( 'error', sprintf( __( 'You have several %s waiting already. Please wait until they are checked, or try again in an hour.', 'premiumpress-real-estate' ), mb_strtolower( (string) $p['plural'] ) ) ),
			'denied'   => array( 'error', __( 'You can\'t change that item.', 'premiumpress-real-estate' ) ),
			'title'    => array( 'error', __( 'Please add a title.', 'premiumpress-real-estate' ) ),
			'terms'    => array( 'error', __( 'Please agree to the terms to continue.', 'premiumpress-real-estate' ) ),
			'image'    => array( 'error', __( 'One of the images couldn\'t be used. Images must be JPG, PNG, WebP or GIF and under 5 MB.', 'premiumpress-real-estate' ) ),
			'failed'   => array( 'error', __( 'Something went wrong. Please try again.', 'premiumpress-real-estate' ) ),
			'required' => array( 'error', __( 'Please fill in every field marked with *.', 'premiumpress-real-estate' ) ),
		);
		/** Niche code adds its own notices (e.g. "Marked as sold"). */
		$map = (array) apply_filters( 'pprealestate_flash_messages', $map, $one );
		if ( ! isset( $map[ $code ] ) ) {
			return '';
		}
		return '<div class="ppd-alert ppd-alert--' . esc_attr( $map[ $code ][0] ) . '" role="' . ( 'error' === $map[ $code ][0] ? 'alert' : 'status' ) . '">' . esc_html( $map[ $code ][1] ) . '</div>';
	}

	/** The add / edit form. */
	public static function render_form(): string {
		wp_enqueue_style( 'pprealestate-frontend' );
		$p = PPRealEstate_Profiles::current();
		if ( ! is_user_logged_in() ) {
			/* translators: %s: item name, e.g. listing */
			return self::sign_in_prompt(
				get_option( 'users_can_register' )
					/* translators: %s: singular item name, lowercase */
					? sprintf( __( 'Log in or create a free account to add your %s. It only takes a minute.', 'premiumpress-real-estate' ), mb_strtolower( (string) $p['singular'] ) )
					/* translators: %s: singular item name, lowercase */
					: sprintf( __( 'Log in to add your %s.', 'premiumpress-real-estate' ), mb_strtolower( (string) $p['singular'] ) )
			);
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- which item to load; ownership is checked.
		$edit = isset( $_GET['edit'] ) ? absint( $_GET['edit'] ) : 0;
		if ( $edit && ! self::can_edit( $edit ) ) {
			return '<div class="ppd"><div class="ppd-alert ppd-alert--error" role="alert">' . esc_html__( 'You can\'t edit that item.', 'premiumpress-real-estate' ) . '</div></div>';
		}

		return self::flash() . PPRealEstate_Frontend::template(
			'submit-form',
			array(
				'post_id' => $edit,
				'action'  => self::ACTION,
			)
		);
	}

	/** Handle the add / edit form. */
	public function handle(): void {
		$back = wp_get_referer() ? wp_get_referer() : home_url( '/' );
		$back = remove_query_arg( 'ppd_msg', $back );

		if ( ! is_user_logged_in() ) {
			wp_safe_redirect( wp_login_url( $back ) );
			exit;
		}
		$nonce = isset( $_POST['_ppd_nonce'] ) ? sanitize_key( wp_unslash( $_POST['_ppd_nonce'] ) ) : '';
		if ( ! wp_verify_nonce( $nonce, self::ACTION ) ) {
			self::back( $back, 'failed' );
		}
		$in = wp_unslash( $_POST ); // Each value is cleaned below or by the meta sanitisers.
		if ( is_wp_error( PPRealEstate_Antispam::check( self::ACTION, $in ) ) ) {
			self::back( $back, 'spam' );
		}

		$id = isset( $in['post_id'] ) ? absint( $in['post_id'] ) : 0;
		if ( $id && ! self::can_edit( $id ) ) {
			self::back( $back, 'denied' );
		}
		$title = isset( $in['ppd_title'] ) ? sanitize_text_field( (string) $in['ppd_title'] ) : '';
		if ( '' === $title ) {
			self::back( $back, 'title' );
		}
		// Required custom fields (Custom Fields screen), for the category being saved.
		$cat = isset( $in['ppd_cat'] ) ? absint( $in['ppd_cat'] ) : 0;
		foreach ( PPRealEstate_Profiles::fields() as $key => $field ) {
			if ( ! empty( $field['required'] ) && PPRealEstate_Fields::applies( $field, $cat ? array( $cat ) : array() )
				&& '' === PPRealEstate_Meta::sanitize_field( $field, $in['ppd_f'][ $key ] ?? '' ) ) {
				self::back( $back, 'required' );
			}
		}
		$terms_page = PPRealEstate_Settings::get()['terms_page'];
		if ( ! $id && $terms_page && empty( $in['ppd_terms'] ) ) {
			self::back( $back, 'terms' );
		}

		$moderate = PPRealEstate_Settings::get()['moderate'] && ! current_user_can( 'publish_posts' );
		// New items from members: a few waiting at once, and a few an hour.
		if ( ! $id && ! current_user_can( 'publish_posts' ) && self::too_many_new() ) {
			self::back( $back, 'toomany' );
		}
		$data     = array(
			'post_type'    => PPRealEstate_Post_Types::TYPE,
			'post_title'   => $title,
			'post_content' => isset( $in['ppd_description'] ) ? wp_kses_post( (string) $in['ppd_description'] ) : '',
		);

		$was = $id ? (string) get_post_status( $id ) : '';
		if ( $id ) {
			$data['ID'] = $id;
			// With approval on, a changed live item is checked again before it shows.
			if ( $moderate && 'publish' === $was ) {
				$data['post_status'] = 'pending';
			}
			$result = wp_update_post( wp_slash( $data ), true );
		} else {
			$data['post_author'] = get_current_user_id();
			// Saved as a draft first; it goes to Pending or live once its details are
			// stored, so the "new item" email and the first publish see complete data.
			$data['post_status'] = 'draft';
			$result              = wp_insert_post( wp_slash( $data ), true );
		}
		if ( is_wp_error( $result ) || ! $result ) {
			self::back( $back, 'failed' );
		}
		$id = (int) $result;

		self::save_terms( $id, $in );
		self::save_meta( $id, $in );
		$image_error = self::save_images( $id );

		$code = 'saved';
		if ( empty( $data['ID'] ) ) {
			wp_update_post(
				array(
					'ID'          => $id,
					'post_status' => $moderate ? 'pending' : 'publish',
				)
			);
			$code = $moderate ? 'pending' : 'live';
		}
		if ( ! empty( $data['ID'] ) && $moderate && 'publish' === $was ) {
			$code = 'pending';
		}
		if ( $image_error ) {
			$code = 'image';
		}

		// Back to the form with the item loaded, so the member can keep editing.
		self::back( add_query_arg( 'edit', $id, remove_query_arg( 'edit', $back ) ), $code );
	}

	/** True when this member already has several items waiting, or has added many this hour. */
	private static function too_many_new(): bool {
		$uid     = get_current_user_id();
		$waiting = get_posts(
			array(
				'post_type'      => PPRealEstate_Post_Types::TYPE,
				'post_status'    => array( 'pending', 'draft' ),
				'author'         => $uid,
				'posts_per_page' => self::MAX_WAITING,
				'fields'         => 'ids',
				'no_found_rows'  => true,
			)
		);
		if ( count( $waiting ) >= self::MAX_WAITING ) {
			return true;
		}
		$key   = 'pprealestate_rl_new_' . $uid;
		$count = (int) get_transient( $key );
		if ( $count >= self::MAX_PER_HOUR ) {
			return true;
		}
		set_transient( $key, $count + 1, HOUR_IN_SECONDS );
		return false;
	}

	/** @param array<string, mixed> $in */
	private static function save_terms( int $id, array $in ): void {
		foreach ( array(
			'ppd_cat' => PPRealEstate_Post_Types::TAX_CATEGORY,
			'ppd_loc' => PPRealEstate_Post_Types::TAX_LOCATION,
		) as $field => $tax ) {
			if ( ! isset( $in[ $field ] ) ) {
				continue;
			}
			$term = absint( $in[ $field ] );
			// Only existing terms: visitors can't create categories or places.
			$ok = $term && get_term( $term, $tax ) instanceof WP_Term;
			wp_set_object_terms( $id, $ok ? array( $term ) : array(), $tax );
		}
	}

	/** @param array<string, mixed> $in */
	private static function save_meta( int $id, array $in ): void {
		$text = array();
		if ( PPRealEstate_Profiles::has_section( 'contact' ) ) {
			$text += PPRealEstate_Meta::contact_fields();
		}
		if ( PPRealEstate_Profiles::has_section( 'location' ) ) {
			$text += PPRealEstate_Meta::location_fields();
		}
		foreach ( $text as $key => $def ) {
			$raw   = isset( $in['ppd'][ $key ] ) ? trim( (string) $in['ppd'][ $key ] ) : '';
			$value = 'email' === $def[1] ? sanitize_email( $raw ) : ( 'url' === $def[1] ? esc_url_raw( $raw ) : sanitize_text_field( $raw ) );
			if ( '' === $value ) {
				delete_post_meta( $id, $key );
			} else {
				update_post_meta( $id, $key, $value );
			}
		}
		foreach ( PPRealEstate_Profiles::fields() as $key => $field ) {
			PPRealEstate_Profiles::set_field( $id, $key, $field, PPRealEstate_Meta::sanitize_field( $field, $in['ppd_f'][ $key ] ?? '' ) );
		}
		if ( PPRealEstate_Profiles::has_section( 'hours' ) && isset( $in['ppd_hours'] ) && is_array( $in['ppd_hours'] ) ) {
			$hours = PPRealEstate_Meta::sanitize_hours( $in['ppd_hours'] );
			$any   = false;
			foreach ( $hours as $d ) {
				$any = $any || ! empty( $d['open'] );
			}
			if ( $any ) {
				update_post_meta( $id, PPRealEstate_Meta::HOURS_META, $hours );
			} else {
				delete_post_meta( $id, PPRealEstate_Meta::HOURS_META );
			}
		}
		// A pin the member moved on the map is kept, and an address lookup won't replace it.
		if ( PPRealEstate_Profiles::has_section( 'location' ) && PPRealEstate_Map::enabled() && isset( $in['ppd_pin'] ) && is_array( $in['ppd_pin'] ) ) {
			$lat = PPRealEstate_Meta::sanitize_coord( (string) ( $in['ppd_pin']['lat'] ?? '' ) );
			$lng = PPRealEstate_Meta::sanitize_coord( (string) ( $in['ppd_pin']['lng'] ?? '' ) );
			$old = PPRealEstate_Listing::coords( $id );
			if ( '' !== $lat && '' !== $lng && abs( (float) $lat ) <= 90
				&& ( ! $old || abs( $old['lat'] - (float) $lat ) > 0.000001 || abs( $old['lng'] - (float) $lng ) > 0.000001 ) ) {
				update_post_meta( $id, 'lat', $lat );
				update_post_meta( $id, 'lng', $lng );
				update_post_meta( $id, '_pprealestate_geo_for', md5( PPRealEstate_Listing::address( $id ) ) );
			}
		}
		// A changed address needs fresh coordinates.
		if ( PPRealEstate_Profiles::has_section( 'location' ) && PPRealEstate_Geo::lookup_enabled() ) {
			$address = PPRealEstate_Listing::address( $id );
			if ( (string) get_post_meta( $id, '_pprealestate_geo_for', true ) !== md5( $address ) ) {
				delete_post_meta( $id, 'lat' );
				delete_post_meta( $id, 'lng' );
				$found = '' !== $address ? PPRealEstate_Geo::geocode( $address ) : null;
				if ( $found ) {
					update_post_meta( $id, 'lat', (string) $found['lat'] );
					update_post_meta( $id, 'lng', (string) $found['lng'] );
				}
				update_post_meta( $id, '_pprealestate_geo_for', md5( $address ) );
			}
		}
	}

	/** Attach uploaded images; the first becomes the main image if none is set. Returns true on any rejected file. */
	private static function save_images( int $id ): bool {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- verified in handle().
		if ( empty( $_FILES['ppd_images']['name'] ) || ! is_array( $_FILES['ppd_images']['name'] ) ) {
			return false;
		}
		// The submit form posts to admin-post.php, which has already loaded the media and upload functions.
		// Each part of the upload is cleaned on its own; the browser's own file type is never used.
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- verified in handle().
		$names  = map_deep( (array) $_FILES['ppd_images']['name'], 'sanitize_file_name' );
		// One file per field: anything else (nested arrays) is refused rather than half-read.
		if ( count( $names ) !== count( array_filter( $names, 'is_string' ) ) ) {
			return true;
		}
		$tmps   = isset( $_FILES['ppd_images']['tmp_name'] ) ? array_map( 'strval', (array) $_FILES['ppd_images']['tmp_name'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- temporary paths set by PHP, each validated with is_uploaded_file() below.
		$errors = isset( $_FILES['ppd_images']['error'] ) ? array_map( 'intval', (array) $_FILES['ppd_images']['error'] ) : array();
		$sizes  = isset( $_FILES['ppd_images']['size'] ) ? array_map( 'intval', (array) $_FILES['ppd_images']['size'] ) : array();
		// phpcs:enable WordPress.Security.NonceVerification.Missing
		$room    = self::MAX_IMAGES - count( PPRealEstate_Listing::image_ids( $id ) );
		$allowed = array(
			'jpg|jpeg|jpe' => 'image/jpeg',
			'png'          => 'image/png',
			'webp'         => 'image/webp',
			'gif'          => 'image/gif',
		);
		$error   = false;

		foreach ( array_keys( $names ) as $i ) {
			$code = $errors[ $i ] ?? UPLOAD_ERR_NO_FILE;
			if ( UPLOAD_ERR_NO_FILE === $code ) {
				continue;
			}
			if ( $room < 1 ) {
				break;
			}
			$tmp   = $tmps[ $i ] ?? '';
			$size  = $sizes[ $i ] ?? 0;
			$valid = UPLOAD_ERR_OK === $code && '' !== $tmp && is_uploaded_file( $tmp ) && $size > 0 && $size <= self::MAX_BYTES;
			$check = $valid ? wp_check_filetype_and_ext( $tmp, $names[ $i ], $allowed ) : array( 'type' => false );
			if ( ! $valid || empty( $check['type'] ) || ! @getimagesize( $tmp ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
				$error = true;
				continue;
			}
			$file = array(
				'name'     => $names[ $i ],
				'type'     => (string) $check['type'],
				'tmp_name' => $tmp,
				'error'    => $code,
				'size'     => $size,
			);
			$moved = wp_handle_upload(
				$file,
				array(
					'test_form' => false,
					'mimes'     => $allowed,
				)
			);
			if ( empty( $moved['file'] ) ) {
				$error = true;
				continue;
			}
			$att = wp_insert_attachment(
				array(
					'post_mime_type' => $moved['type'],
					'post_title'     => sanitize_text_field( pathinfo( $file['name'], PATHINFO_FILENAME ) ),
					'post_status'    => 'inherit',
					'post_author'    => get_current_user_id(),
				),
				$moved['file'],
				$id
			);
			if ( is_wp_error( $att ) || ! $att ) {
				$error = true;
				continue;
			}
			wp_update_attachment_metadata( $att, wp_generate_attachment_metadata( $att, $moved['file'] ) );
			if ( ! has_post_thumbnail( $id ) ) {
				set_post_thumbnail( $id, $att );
			}
			--$room;
		}
		return $error;
	}

	/** View / edit / renew / delete from My listings. */
	public function item_action(): void {
		$back = remove_query_arg( 'ppd_msg', wp_get_referer() ? wp_get_referer() : home_url( '/' ) );
		$id   = isset( $_GET['id'] ) ? absint( $_GET['id'] ) : 0;
		$do   = isset( $_GET['do'] ) ? sanitize_key( wp_unslash( $_GET['do'] ) ) : '';
		check_admin_referer( self::ITEM . '_' . $do . '_' . $id );
		if ( ! self::can_edit( $id ) ) {
			self::back( $back, 'denied' );
		}
		if ( 'delete' === $do ) {
			wp_trash_post( $id );
			self::back( $back, 'deleted' );
		}
		if ( 'renew' === $do && PPRealEstate_Lifecycle::is_expired( $id ) ) {
			PPRealEstate_Lifecycle::renew( $id );
			self::back( $back, 'renewed' );
		}
		/** Niche actions (e.g. mark sold). Return a notice code when handled. */
		$code = (string) apply_filters( 'pprealestate_item_action', '', $do, $id );
		if ( '' !== $code ) {
			self::back( $back, $code );
		}
		self::back( $back, 'failed' );
	}

	public static function item_url( int $id, string $do ): string {
		return wp_nonce_url(
			add_query_arg(
				array(
					'action' => self::ITEM,
					'do'     => $do,
					'id'     => $id,
				),
				admin_url( 'admin-post.php' )
			),
			self::ITEM . '_' . $do . '_' . $id
		);
	}

	/** The member's own items. */
	public static function render_account(): string {
		wp_enqueue_style( 'pprealestate-frontend' );
		$p = PPRealEstate_Profiles::current();
		if ( ! is_user_logged_in() ) {
			/* translators: %s: plural item name, e.g. listings */
			return self::sign_in_prompt( sprintf( __( 'Log in to manage your %s.', 'premiumpress-real-estate' ), mb_strtolower( (string) $p['plural'] ) ) );
		}
		return self::flash() . PPRealEstate_Frontend::template( 'my-listings', array( 'user_id' => get_current_user_id() ) );
	}

	/** Redirect back with a message code and stop. */
	private static function back( string $url, string $code ): void {
		wp_safe_redirect( add_query_arg( 'ppd_msg', $code, $url ) );
		exit;
	}
}
