<?php
/**
 * Listing details: contact, location, opening hours and the active profile's
 * own fields (see PPRealEstate_Profiles).
 *
 * Meta keys match the PremiumPress Directory theme (`phone`, `website`, `address`,
 * `city`, `region`, `postcode`, `country`, `lat`, `lng`, `business_hours`), so the
 * theme reads them unchanged after an upgrade. `email` is plugin-only; the theme
 * contacts owners through member messaging instead.
 *
 * @package PremiumPress
 */

defined( 'ABSPATH' ) || exit;

final class PPRealEstate_Meta {

	const NONCE      = 'pprealestate_listing_meta';
	const HOURS_META = 'business_hours';

	public function register(): void {
		add_action( 'init', array( $this, 'register_meta' ) );
		add_action( 'add_meta_boxes_' . PPRealEstate_Post_Types::TYPE, array( $this, 'meta_boxes' ) );
		add_action( 'save_post_' . PPRealEstate_Post_Types::TYPE, array( $this, 'save' ), 10, 2 );
		add_action( 'admin_enqueue_scripts', array( $this, 'assets' ) );
	}

	/**
	 * Text fields: meta key => [label, input type, placeholder].
	 *
	 * @return array<string, array{0:string, 1:string, 2:string}>
	 */
	public static function contact_fields(): array {
		return array(
			'phone'   => array( __( 'Phone', 'premiumpress-real-estate' ), 'tel', '' ),
			'email'   => array( __( 'Email', 'premiumpress-real-estate' ), 'email', '' ),
			'website' => array( __( 'Website', 'premiumpress-real-estate' ), 'url', 'https://' ),
		);
	}

	/** @return array<string, array{0:string, 1:string, 2:string}> */
	public static function location_fields(): array {
		return array(
			'address'  => array( __( 'Street address', 'premiumpress-real-estate' ), 'text', __( 'e.g. 14 Bridgewater Road', 'premiumpress-real-estate' ) ),
			'city'     => array( __( 'Town / City', 'premiumpress-real-estate' ), 'text', __( 'e.g. London', 'premiumpress-real-estate' ) ),
			'region'   => array( __( 'Region / State', 'premiumpress-real-estate' ), 'text', '' ),
			'postcode' => array( __( 'Postcode / ZIP', 'premiumpress-real-estate' ), 'text', '' ),
			'country'  => array( __( 'Country', 'premiumpress-real-estate' ), 'text', '' ),
		);
	}

	/** @return array<string, string> Day key => label, Monday first (theme order). */
	public static function days(): array {
		return array(
			'mon' => __( 'Monday', 'premiumpress-real-estate' ),
			'tue' => __( 'Tuesday', 'premiumpress-real-estate' ),
			'wed' => __( 'Wednesday', 'premiumpress-real-estate' ),
			'thu' => __( 'Thursday', 'premiumpress-real-estate' ),
			'fri' => __( 'Friday', 'premiumpress-real-estate' ),
			'sat' => __( 'Saturday', 'premiumpress-real-estate' ),
			'sun' => __( 'Sunday', 'premiumpress-real-estate' ),
		);
	}

	public function register_meta(): void {
		$auth = static function ( $allowed, $meta_key, $post_id ) {
			return current_user_can( 'edit_post', $post_id );
		};

		foreach ( array_merge( self::contact_fields(), self::location_fields() ) as $key => $def ) {
			register_post_meta(
				PPRealEstate_Post_Types::TYPE,
				$key,
				array(
					'type'              => 'string',
					'single'            => true,
					// The email is for the editor only, never the public data feed.
					'show_in_rest'      => 'email' === $def[1] ? array( 'schema' => array( 'type' => 'string', 'context' => array( 'edit' ) ) ) : true,
					'sanitize_callback' => 'email' === $def[1] ? 'sanitize_email' : ( 'url' === $def[1] ? 'esc_url_raw' : 'sanitize_text_field' ),
					'auth_callback'     => $auth,
				)
			);
		}

		foreach ( array( 'lat', 'lng' ) as $key ) {
			register_post_meta(
				PPRealEstate_Post_Types::TYPE,
				$key,
				array(
					'type'              => 'string',
					'single'            => true,
					'show_in_rest'      => true,
					'sanitize_callback' => array( __CLASS__, 'sanitize_coord' ),
					'auth_callback'     => $auth,
				)
			);
		}

		foreach ( PPRealEstate_Profiles::all_fields() as $key => $field ) {
			if ( ! empty( $field['tax'] ) ) {
				continue; // Stored as a term, not post meta.
			}
			register_post_meta(
				PPRealEstate_Post_Types::TYPE,
				$key,
				array(
					'type'              => 'string',
					'single'            => true,
					'show_in_rest'      => true,
					'sanitize_callback' => static function ( $value ) use ( $field ) {
						return PPRealEstate_Meta::sanitize_field( $field, $value );
					},
					'auth_callback'     => $auth,
				)
			);
		}

		register_post_meta(
			PPRealEstate_Post_Types::TYPE,
			self::HOURS_META,
			array(
				'type'              => 'object',
				'single'            => true,
				'sanitize_callback' => array( __CLASS__, 'sanitize_hours' ),
				'auth_callback'     => $auth,
				'show_in_rest'      => false,
			)
		);
	}

	public function meta_boxes(): void {
		if ( PPRealEstate_Profiles::fields() ) {
			add_meta_box( 'ppd-details', __( 'Details', 'premiumpress-real-estate' ), array( $this, 'box_details' ), null, 'normal', 'high' );
		}
		if ( PPRealEstate_Profiles::has_section( 'contact' ) ) {
			add_meta_box( 'ppd-contact', __( 'Contact', 'premiumpress-real-estate' ), array( $this, 'box_contact' ), null, 'normal', 'high' );
		}
		if ( PPRealEstate_Profiles::has_section( 'location' ) ) {
			add_meta_box( 'ppd-location', __( 'Location', 'premiumpress-real-estate' ), array( $this, 'box_location' ), null, 'normal', 'high' );
		}
		if ( PPRealEstate_Profiles::has_section( 'hours' ) ) {
			add_meta_box( 'ppd-hours', __( 'Opening hours', 'premiumpress-real-estate' ), array( $this, 'box_hours' ), null, 'normal', 'default' );
		}
	}

	public function assets( $hook ): void {
		$screen = get_current_screen();
		if ( ! $screen || PPRealEstate_Post_Types::TYPE !== $screen->post_type ) {
			return;
		}
		wp_enqueue_style( 'pprealestate-admin', PPREALESTATE_URL . 'assets/css/admin.css', array(), PPREALESTATE_VERSION );
	}

	/** One nonce per form, printed by whichever box renders first. */
	private static function nonce(): void {
		static $done = false;
		if ( ! $done ) {
			wp_nonce_field( self::NONCE, self::NONCE );
			$done = true;
		}
	}

	/** @param WP_Post $post */
	public function box_details( $post ): void {
		self::nonce();
		echo '<div class="ppd-grid">';
		foreach ( PPRealEstate_Profiles::fields() as $key => $field ) {
			$value = PPRealEstate_Profiles::get_field( (int) $post->ID, $key, $field );
			$id    = 'ppd-f-' . $key;
			$name  = 'ppd_f[' . $key . ']';
			$type  = (string) ( $field['type'] ?? 'text' );
			$cats  = implode( ',', array_map( 'absint', (array) ( $field['categories'] ?? array() ) ) );

			if ( 'title' === $type ) {
				echo '<h3 class="ppd-field-caption" data-ppd-cats="' . esc_attr( $cats ) . '">' . esc_html( (string) $field['label'] ) . '</h3>';
				continue;
			}
			echo '<div class="ppd-field' . ( in_array( $type, array( 'checkbox', 'radio', 'textarea' ), true ) ? ' ppd-field--wide' : '' ) . '" data-ppd-cats="' . esc_attr( $cats ) . '">';
			if ( 'radio' === $type ) {
				echo '<fieldset><legend>' . esc_html( (string) $field['label'] ) . '</legend>';
				foreach ( (array) ( $field['options'] ?? array() ) as $opt ) {
					printf(
						'<label class="ppd-check"><input type="radio" name="%1$s" value="%2$s" %3$s> %4$s</label>',
						esc_attr( $name ),
						esc_attr( $opt ),
						checked( $opt, $value, false ),
						esc_html( $opt )
					);
				}
				echo '</fieldset>';
			} elseif ( 'textarea' === $type ) {
				printf( '<label for="%1$s">%2$s</label><textarea id="%1$s" name="%3$s" rows="4" class="widefat">%4$s</textarea>', esc_attr( $id ), esc_html( (string) $field['label'] ), esc_attr( $name ), esc_textarea( $value ) );
			} elseif ( 'checkbox' === $type ) {
				$on = array_map( 'trim', explode( ',', $value ) );
				echo '<fieldset><legend>' . esc_html( (string) $field['label'] ) . '</legend>';
				foreach ( PPRealEstate_Profiles::options( $field ) as $opt => $opt_label ) {
					printf(
						'<label class="ppd-check"><input type="checkbox" name="%1$s[]" value="%2$s" %3$s> %4$s</label>',
						esc_attr( $name ),
						esc_attr( (string) $opt ),
						checked( in_array( (string) $opt, $on, true ), true, false ),
						esc_html( $opt_label )
					);
				}
				echo '</fieldset>';
			} elseif ( 'select' === $type ) {
				printf( '<label for="%1$s">%2$s</label><select id="%1$s" name="%3$s" class="widefat"><option value="">%4$s</option>', esc_attr( $id ), esc_html( (string) $field['label'] ), esc_attr( $name ), esc_html__( '— Select —', 'premiumpress-real-estate' ) );
				foreach ( PPRealEstate_Profiles::options( $field ) as $opt => $opt_label ) {
					printf( '<option value="%1$s" %2$s>%3$s</option>', esc_attr( (string) $opt ), selected( (string) $opt, $value, false ), esc_html( $opt_label ) );
				}
				echo '</select>';
			} else {
				$label = (string) $field['label'];
				if ( ! empty( $field['money'] ) ) {
					$label .= ' (' . PPRealEstate_Profiles::currency_symbol() . ')';
				}
				printf(
					'<label for="%1$s">%2$s</label><input type="%3$s" id="%1$s" name="%4$s" value="%5$s" class="widefat"%6$s>',
					esc_attr( $id ),
					esc_html( $label ),
					esc_attr( 'number' === $type ? 'number' : ( 'url' === $type ? 'url' : ( 'date' === $type ? 'date' : 'text' ) ) ),
					esc_attr( $name ),
					esc_attr( $value ),
					'number' === $type ? ' min="0" step="any"' : ''
				);
			}
			if ( ! empty( $field['help'] ) ) {
				echo '<span class="description">' . esc_html( (string) $field['help'] ) . '</span>';
			}
			echo '</div>';
		}
		echo '</div>';
	}

	/** @param WP_Post $post */
	public function box_contact( $post ): void {
		self::nonce();
		$this->fields( $post, self::contact_fields() );
	}

	/** @param WP_Post $post */
	public function box_location( $post ): void {
		self::nonce();
		$this->fields( $post, self::location_fields() );
		echo '<div class="ppd-grid">';
		foreach ( array( 'lat' => __( 'Latitude', 'premiumpress-real-estate' ), 'lng' => __( 'Longitude', 'premiumpress-real-estate' ) ) as $key => $label ) {
			printf(
				'<p class="ppd-field"><label for="ppd-%1$s">%2$s</label><input type="text" inputmode="decimal" id="ppd-%1$s" name="ppd[%1$s]" value="%3$s" class="widefat"></p>',
				esc_attr( $key ),
				esc_html( $label ),
				esc_attr( (string) get_post_meta( $post->ID, $key, true ) )
			);
		}
		echo '</div>';
		echo '<p class="description">' . esc_html( sprintf( /* translators: %s: singular item name, e.g. listing, job */ __( 'Coordinates place the %s on the map and in distance searches.', 'premiumpress-real-estate' ), PPRealEstate_Profiles::one() ) ) . '</p>';
	}

	/** @param WP_Post $post */
	public function box_hours( $post ): void {
		self::nonce();
		$hours = self::hours( $post->ID );
		echo '<table class="ppd-hours"><tbody>';
		foreach ( self::days() as $day => $label ) {
			$d     = isset( $hours[ $day ] ) ? $hours[ $day ] : array();
			$open  = ! empty( $d['open'] );
			$h24   = ! empty( $d['h24'] );
			$range = ! empty( $d['ranges'][0] ) ? $d['ranges'][0] : array(
				'from' => '',
				'to'   => '',
			);
			printf(
				'<tr><th scope="row">%1$s</th>
				<td><label><input type="checkbox" name="ppd_hours[%2$s][open]" value="1" %3$s> %4$s</label></td>
				<td><input type="time" name="ppd_hours[%2$s][from]" value="%5$s" aria-label="%6$s"> &ndash; <input type="time" name="ppd_hours[%2$s][to]" value="%7$s" aria-label="%8$s"></td>
				<td><label><input type="checkbox" name="ppd_hours[%2$s][h24]" value="1" %9$s> %10$s</label></td></tr>',
				esc_html( $label ),
				esc_attr( $day ),
				checked( $open, true, false ),
				esc_html__( 'Open', 'premiumpress-real-estate' ),
				esc_attr( $range['from'] ),
				/* translators: %s: day of the week */
				esc_attr( sprintf( __( '%s opening time', 'premiumpress-real-estate' ), $label ) ),
				esc_attr( $range['to'] ),
				/* translators: %s: day of the week */
				esc_attr( sprintf( __( '%s closing time', 'premiumpress-real-estate' ), $label ) ),
				checked( $h24, true, false ),
				esc_html__( '24 hours', 'premiumpress-real-estate' )
			);
		}
		echo '</tbody></table>';
	}

	/**
	 * @param WP_Post                                          $post
	 * @param array<string, array{0:string, 1:string, 2:string}> $fields
	 */
	private function fields( $post, array $fields ): void {
		echo '<div class="ppd-grid">';
		foreach ( $fields as $key => $def ) {
			printf(
				'<p class="ppd-field"><label for="ppd-%1$s">%2$s</label><input type="%3$s" id="ppd-%1$s" name="ppd[%1$s]" value="%4$s" placeholder="%5$s" class="widefat"></p>',
				esc_attr( $key ),
				esc_html( $def[0] ),
				esc_attr( $def[1] ),
				esc_attr( (string) get_post_meta( $post->ID, $key, true ) ),
				esc_attr( $def[2] )
			);
		}
		echo '</div>';
	}

	/**
	 * @param int     $post_id
	 * @param WP_Post $post
	 */
	public function save( $post_id, $post ): void {
		if ( ! isset( $_POST[ self::NONCE ] ) || ! wp_verify_nonce( sanitize_key( wp_unslash( $_POST[ self::NONCE ] ) ), self::NONCE ) ) {
			return;
		}
		if ( ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) || wp_is_post_revision( $post_id ) || ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}

		// Only sections the active profile shows are saved. Data from sections it
		// hides (say, opening hours on a job board) is left untouched.
		// Each value is sanitised by the callback registered in register_meta().
		$in   = isset( $_POST['ppd'] ) && is_array( $_POST['ppd'] ) ? wp_unslash( $_POST['ppd'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		$keys = array();
		if ( PPRealEstate_Profiles::has_section( 'contact' ) ) {
			$keys = array_merge( $keys, array_keys( self::contact_fields() ) );
		}
		if ( PPRealEstate_Profiles::has_section( 'location' ) ) {
			$keys = array_merge( $keys, array_keys( self::location_fields() ), array( 'lat', 'lng' ) );
		}
		foreach ( $keys as $key ) {
			self::store( $post_id, $key, isset( $in[ $key ] ) ? trim( (string) $in[ $key ] ) : '' );
		}

		$custom = isset( $_POST['ppd_f'] ) && is_array( $_POST['ppd_f'] ) ? wp_unslash( $_POST['ppd_f'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		foreach ( PPRealEstate_Profiles::fields() as $key => $field ) {
			PPRealEstate_Profiles::set_field( (int) $post_id, $key, $field, self::sanitize_field( $field, $custom[ $key ] ?? '' ) );
		}

		if ( PPRealEstate_Profiles::has_section( 'hours' ) ) {
			$hours = isset( $_POST['ppd_hours'] ) && is_array( $_POST['ppd_hours'] ) ? self::sanitize_hours( map_deep( wp_unslash( $_POST['ppd_hours'] ), 'sanitize_text_field' ) ) : array();
			if ( self::any_open( $hours ) ) {
				update_post_meta( $post_id, self::HOURS_META, $hours );
			} else {
				delete_post_meta( $post_id, self::HOURS_META );
			}
		}
	}

	/** Save a value, or remove the meta when it is empty. */
	private static function store( int $post_id, string $key, string $value ): void {
		if ( '' === $value ) {
			delete_post_meta( $post_id, $key );
		} else {
			update_post_meta( $post_id, $key, $value );
		}
	}

	/**
	 * Clean one profile field value into the theme's storage format: select → one
	 * of its options, checkbox → comma-separated options, number → plain number.
	 *
	 * @param array<string, mixed> $field
	 * @param mixed                $value
	 */
	public static function sanitize_field( array $field, $value ): string {
		$type    = (string) ( $field['type'] ?? 'text' );
		$options = array_map( 'strval', array_keys( PPRealEstate_Profiles::options( $field ) ) );

		switch ( $type ) {
			case 'checkbox':
				$picked = is_array( $value ) ? $value : explode( ',', (string) $value );
				$picked = array_values( array_intersect( $options, array_map( 'trim', array_map( 'strval', $picked ) ) ) );
				return implode( ',', $picked );
			case 'select':
			case 'radio':
				$value = trim( (string) $value );
				return in_array( $value, $options, true ) ? $value : '';
			case 'textarea':
				return str_replace( array( "\r\n", "\r" ), "\n", sanitize_textarea_field( (string) $value ) );
			case 'date':
				$value = trim( (string) $value );
				$d     = DateTimeImmutable::createFromFormat( '!Y-m-d', $value );
				return $d && $d->format( 'Y-m-d' ) === $value ? $value : '';
			case 'title':
				return '';
			case 'number':
				$value = str_replace( array( ',', ' ' ), '', trim( (string) $value ) );
				return is_numeric( $value ) && (float) $value >= 0 ? (string) ( $value + 0 ) : '';
			case 'url':
				return esc_url_raw( trim( (string) $value ) );
			default:
				return sanitize_text_field( (string) $value );
		}
	}

	/** A coordinate as a plain decimal string, or '' when not a valid number. */
	public static function sanitize_coord( $value ): string {
		$value = str_replace( ',', '.', trim( (string) $value ) );
		return is_numeric( $value ) && abs( (float) $value ) <= 180 ? (string) (float) $value : '';
	}

	/**
	 * Normalise posted or stored hours to the theme's structure:
	 * day => { open: bool, h24: bool, ranges: [ { from: 'HH:MM', to: 'HH:MM' } ] }.
	 * Accepts both a flat {from,to} per day (this form) and the theme's ranges list.
	 *
	 * @param mixed $raw
	 * @return array<string, array{open:bool, h24:bool, ranges:array<int, array{from:string, to:string}>}>
	 */
	public static function sanitize_hours( $raw ): array {
		$raw = is_array( $raw ) ? $raw : array();
		$out = array();
		foreach ( array_keys( self::days() ) as $day ) {
			$d      = isset( $raw[ $day ] ) && is_array( $raw[ $day ] ) ? $raw[ $day ] : array();
			$source = isset( $d['ranges'] ) && is_array( $d['ranges'] ) ? $d['ranges'] : array( $d );
			$ranges = array();
			foreach ( $source as $r ) {
				if ( ! is_array( $r ) ) {
					continue;
				}
				$from = self::time( $r['from'] ?? '' );
				$to   = self::time( $r['to'] ?? '' );
				if ( '' !== $from && '' !== $to ) {
					$ranges[] = array(
						'from' => $from,
						'to'   => $to,
					);
				}
			}
			$h24         = ! empty( $d['h24'] );
			$out[ $day ] = array(
				'open'   => ! empty( $d['open'] ) && ( $h24 || ! empty( $ranges ) ),
				'h24'    => $h24,
				'ranges' => $ranges,
			);
		}
		return $out;
	}

	/** @return array<string, array{open:bool, h24:bool, ranges:array<int, array{from:string, to:string}>}> */
	public static function hours( int $post_id ): array {
		$raw = get_post_meta( $post_id, self::HOURS_META, true );
		return is_array( $raw ) && $raw ? self::sanitize_hours( $raw ) : array();
	}

	/** @param array<string, array{open:bool}> $hours */
	public static function any_open( array $hours ): bool {
		foreach ( $hours as $d ) {
			if ( ! empty( $d['open'] ) ) {
				return true;
			}
		}
		return false;
	}

	/** HH:MM or ''. */
	private static function time( $value ): string {
		$value = trim( (string) $value );
		return preg_match( '/^([01]\d|2[0-3]):[0-5]\d$/', $value ) ? $value : '';
	}
}
