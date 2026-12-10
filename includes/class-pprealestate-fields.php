<?php
/**
 * Custom Fields: the site owner edits the list of extra details asked for on
 * each listing (the theme's Listings > Custom Fields screen, free in the plugin).
 *
 * Until the owner saves this screen the site type's built-in fields are used.
 * Answers are stored with the listing (a choice as its option text, several ticks
 * comma-separated), so switching to a PremiumPress theme keeps every answer.
 *
 * @package PremiumPress
 */

defined( 'ABSPATH' ) || exit;

final class PPRealEstate_Fields {

	const PAGE    = 'pprealestate-fields';
	const OPTION  = 'pprealestate_fields';
	const A_SAVE  = 'pprealestate_fields_save';
	const A_RESET = 'pprealestate_fields_reset';
	const HANDED  = 'pprealestate_fields_handed';
	const MAX     = 60;

	public function register(): void {
		add_action( 'admin_menu', array( $this, 'menu' ), 6 );
		add_action( 'admin_post_' . self::A_SAVE, array( $this, 'save' ) );
		add_action( 'admin_post_' . self::A_RESET, array( $this, 'reset' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'assets' ) );
	}

	public function menu(): void {
		add_submenu_page( PPRealEstate_Admin_UI::parent(), __( 'Custom Fields', 'premiumpress-real-estate' ), __( 'Custom Fields', 'premiumpress-real-estate' ), 'manage_options', self::PAGE, array( $this, 'render' ), 4 );
	}

	public function assets(): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- which screen this is.
		if ( ! isset( $_GET['page'] ) || self::PAGE !== sanitize_key( wp_unslash( $_GET['page'] ) ) ) {
			return;
		}
		wp_enqueue_script( 'pprealestate-admin-fields', PPREALESTATE_URL . 'assets/js/admin-fields.js', array(), PPREALESTATE_VERSION, true );
		wp_localize_script(
			'pprealestate-admin-fields',
			'ppdFields',
			array(
				'newLabel' => __( 'New field', 'premiumpress-real-estate' ),
				'confirm'  => sprintf( /* translators: %s: plural item name, e.g. listings, jobs */ __( 'Remove this field? Answers already saved on %s are kept and come back if you add the same key again.', 'premiumpress-real-estate' ), PPRealEstate_Profiles::many() ),
				'reset'    => sprintf( /* translators: %s: plural item name, e.g. listings, jobs */ __( 'Put the field list back to the built-in fields? Fields you added are removed from the list; nothing saved on %s is deleted.', 'premiumpress-real-estate' ), PPRealEstate_Profiles::many() ),
			)
		);
	}

	/* ===== The list ===== */

	/** @return array<string, string> type => label (the theme's names). */
	public static function types(): array {
		return array(
			'title'    => __( 'Display caption (title only)', 'premiumpress-real-estate' ),
			'text'     => __( 'Input field', 'premiumpress-real-estate' ),
			'textarea' => __( 'Text area', 'premiumpress-real-estate' ),
			'number'   => __( 'Number', 'premiumpress-real-estate' ),
			'select'   => __( 'Selection', 'premiumpress-real-estate' ),
			'radio'    => __( 'Radio buttons', 'premiumpress-real-estate' ),
			'checkbox' => __( 'Checkboxes', 'premiumpress-real-estate' ),
			'date'     => __( 'Date', 'premiumpress-real-estate' ),
			'url'      => __( 'Web address', 'premiumpress-real-estate' ),
		);
	}

	/** Types that take a list of options. */
	public static function has_options( string $type ): bool {
		return in_array( $type, array( 'select', 'radio', 'checkbox' ), true );
	}

	/**
	 * A built-in field whose key or choices the theme relies on (a "_ppt_…" key, a
	 * category-style field, or choices with their own stored keys). Its key, type and
	 * choices stay as they are; the label, help, order and card setting can change.
	 *
	 * @param array<string, mixed> $f
	 */
	public static function locked( array $f ): bool {
		$builtin = (array) PPRealEstate_Profiles::current()['fields'];
		$key     = (string) ( $f['key'] ?? '' );
		if ( ! isset( $builtin[ $key ] ) ) {
			return false;
		}
		$def  = (array) $builtin[ $key ];
		$opts = (array) ( $def['options'] ?? array() );
		return ! empty( $def['tax'] ) || array_values( $opts ) !== $opts || (bool) preg_match( '/^(_|ppt_)/', $key );
	}

	/** Keys the plugin itself uses; a custom field may not take them over. */
	public static function reserved(): array {
		return array_merge(
			array_keys( PPRealEstate_Meta::contact_fields() ),
			array_keys( PPRealEstate_Meta::location_fields() ),
			array( 'lat', 'lng', 'rating', 'featured', PPRealEstate_Meta::HOURS_META, PPRealEstate_Lifecycle::EXPIRES_META, PPRealEstate_Lifecycle::EXPIRED_FLAG, 'ppt_favorites' )
		);
	}

	/**
	 * The site type's built-in fields, as an ordered list.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public static function defaults(): array {
		$out = array();
		foreach ( (array) PPRealEstate_Profiles::current()['fields'] as $key => $def ) {
			$out[] = self::normalise( array_merge( (array) $def, array( 'key' => (string) $key ) ) );
		}
		return $out;
	}

	/** @return array<int, array<string, mixed>>|null The saved list, or null before the owner saved one. */
	public static function stored(): ?array {
		$raw = get_option( self::OPTION, null );
		return is_array( $raw ) ? array_values( array_map( array( __CLASS__, 'normalise' ), $raw ) ) : null;
	}

	/**
	 * The live list, keyed by field key, in the shape the rest of the plugin reads.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	public static function active(): array {
		$list = self::stored();
		if ( null === $list ) {
			$list = self::defaults();
		}
		$out = array();
		foreach ( $list as $f ) {
			$out[ (string) $f['key'] ] = $f;
		}
		return $out;
	}

	/**
	 * One field with every setting present.
	 *
	 * @param mixed $f
	 * @return array<string, mixed>
	 */
	public static function normalise( $f ): array {
		$f    = is_array( $f ) ? $f : array();
		$type = isset( $f['type'] ) && isset( self::types()[ $f['type'] ] ) ? (string) $f['type'] : 'text';
		$raw  = (array) ( $f['options'] ?? array() );
		// Choices with their own stored keys (ad type "sale", job type "full-time") keep them.
		$opts = array_values( $raw ) !== $raw
			? array_map( 'strval', $raw )
			: array_values( array_filter( array_map( 'strval', $raw ), 'strlen' ) );
		return array_merge(
			$f,
			array(
				'key'        => sanitize_key( (string) ( $f['key'] ?? '' ) ),
				'label'      => (string) ( $f['label'] ?? '' ),
				'type'       => $type,
				'options'    => self::has_options( $type ) ? $opts : array(),
				'help'       => (string) ( $f['help'] ?? '' ),
				'required'   => ! empty( $f['required'] ) && 'title' !== $type,
				'card'       => ! empty( $f['card'] ) && 'title' !== $type,
				'categories' => array_values( array_filter( array_map( 'absint', (array) ( $f['categories'] ?? array() ) ) ) ),
			)
		);
	}

	/**
	 * Does this field belong on a listing in these categories? (Empty = everywhere,
	 * and a listing with no category yet sees every field, as in the theme.)
	 *
	 * @param array<string, mixed> $f
	 * @param array<int, int>      $cats
	 */
	public static function applies( array $f, array $cats ): bool {
		$want = (array) ( $f['categories'] ?? array() );
		return ! $want || ! $cats || (bool) array_intersect( $want, $cats );
	}

	/* ===== Saving ===== */

	public function save(): void {
		check_admin_referer( self::A_SAVE );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to do that.', 'premiumpress-real-estate' ), '', array( 'response' => 403 ) );
		}
		$in   = isset( $_POST['fields'] ) && is_array( $_POST['fields'] ) ? map_deep( wp_unslash( $_POST['fields'] ), 'sanitize_textarea_field' ) : array();
		$list = array();
		$used = self::reserved();
		$prev = self::active();
		foreach ( array_slice( $in, 0, self::MAX, true ) as $row ) {
			if ( ! is_array( $row ) ) {
				continue;
			}
			$label = sanitize_text_field( (string) ( $row['label'] ?? '' ) );
			$key   = sanitize_key( (string) ( $row['key'] ?? '' ) );
			if ( '' === $label && '' === $key ) {
				continue;
			}
			if ( '' === $key ) {
				$key = sanitize_key( str_replace( '-', '_', sanitize_title( $label ) ) );
			}
			if ( '' === $key ) {
				$key = 'field';
			}
			$builtin = (array) PPRealEstate_Profiles::current()['fields'];
			$locked  = isset( $builtin[ $key ] ) && self::locked( array( 'key' => $key ) ) && ! in_array( $key, $used, true );
			if ( ! $locked ) {
				// Names starting "_" are WordPress's hidden ones, "ppt_" the theme's.
				$key  = (string) preg_replace( '/^(_+|ppt_)+/', '', $key );
				$key  = '' !== $key ? $key : 'field';
				$base = $key;
				$n    = 2;
				while ( in_array( $key, $used, true ) ) {
					$key = $base . '_' . $n;
					++$n;
				}
			}
			$used[] = $key;
			$type   = isset( $row['type'] ) && isset( self::types()[ $row['type'] ] ) ? (string) $row['type'] : 'text';
			if ( $locked ) {
				$type = (string) ( $builtin[ $key ]['type'] ?? $type );
			}
			$opts   = array();
			if ( self::has_options( $type ) ) {
				foreach ( preg_split( '/\r\n|\r|\n/', (string) ( $row['options'] ?? '' ) ) as $line ) {
					// A comma would split the stored answer (ticks are saved comma-separated, as in the theme).
					$line = trim( str_replace( ',', ' ', sanitize_text_field( $line ) ) );
					if ( '' !== $line && ! in_array( $line, $opts, true ) ) {
						$opts[] = $line;
					}
				}
			}
			$cats = array();
			foreach ( (array) ( $row['categories'] ?? array() ) as $cid ) {
				$cid = absint( $cid );
				if ( $cid && term_exists( $cid, PPRealEstate_Post_Types::TAX_CATEGORY ) ) {
					$cats[] = $cid;
				}
			}
			if ( $locked && self::has_options( $type ) ) {
				$opts = (array) ( $builtin[ $key ]['options'] ?? array() );
			}
			// Built-in extras (e.g. "money" on a price) stay with their key.
			$keep   = isset( $prev[ $key ] ) ? $prev[ $key ] : ( $locked ? (array) $builtin[ $key ] : array() );
			$list[] = self::normalise(
				array_merge(
					$keep,
					array(
						'key'        => $key,
						'label'      => '' !== $label ? $label : $key,
						'type'       => $type,
						'options'    => $opts,
						'help'       => sanitize_text_field( (string) ( $row['help'] ?? '' ) ),
						'required'   => ! empty( $row['required'] ),
						'card'       => ! empty( $row['card'] ),
						'categories' => $cats,
					)
				)
			);
		}
		update_option( self::OPTION, $list, false );
		wp_safe_redirect( add_query_arg( 'ppd_msg', 'saved', PPRealEstate_Admin_UI::url( self::PAGE ) ) );
		exit;
	}

	public function reset(): void {
		check_admin_referer( self::A_RESET );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to do that.', 'premiumpress-real-estate' ), '', array( 'response' => 403 ) );
		}
		delete_option( self::OPTION );
		wp_safe_redirect( add_query_arg( 'ppd_msg', 'reset', PPRealEstate_Admin_UI::url( self::PAGE ) ) );
		exit;
	}

	/**
	 * When a PremiumPress theme takes over, offer it this site's field list,
	 * once. Fields it already has are left
	 * alone, so nothing is duplicated or overwritten; the theme then adds its own
	 * built-in fields the same way, skipping keys that exist.
	 */
	public static function hand_to_theme(): void {
		$mine = self::stored();
		if ( null === $mine || get_option( self::HANDED ) ) {
			return;
		}
		$theirs = get_option( 'ppt_fields', array() );
		$theirs = is_array( $theirs ) ? array_values( $theirs ) : array();
		$have   = array();
		foreach ( $theirs as $f ) {
			$have[] = is_array( $f ) ? (string) ( $f['key'] ?? '' ) : '';
		}
		$map = array(
			'text'   => 'input',
			'number' => 'input',
			'url'    => 'input',
		);
		foreach ( $mine as $f ) {
			if ( in_array( (string) $f['key'], $have, true ) ) {
				continue;
			}
			$theirs[] = array(
				'label'      => (string) $f['label'],
				'key'        => (string) $f['key'],
				'help'       => (string) $f['help'],
				'type'       => isset( $map[ $f['type'] ] ) ? $map[ $f['type'] ] : (string) $f['type'],
				'taxonomy'   => '',
				'values'     => implode( "\n", (array) $f['options'] ),
				'categories' => (array) $f['categories'],
				'required'   => (bool) $f['required'],
				'editonly'   => false,
			);
		}
		update_option( 'ppt_fields', $theirs );
		update_option( self::HANDED, time(), false );
	}

	/* ===== Screen ===== */

	/** @param array<string, mixed> $f */
	private static function card( string $uid, array $f, bool $open = false ): void {
		$types = self::types();
		$icons = array(
			'title'    => 'info',
			'select'   => 'sliders',
			'radio'    => 'sliders',
			'checkbox' => 'check',
			'date'     => 'calendar',
			'url'      => 'globe',
			'number'   => 'card',
			'textarea' => 'file',
		);
		$name = 'fields[' . $uid . ']';
		$lock = self::locked( $f );
		echo '<details class="ppd-cf" data-ppd-field' . ( $open ? ' open' : '' ) . '><summary class="ppd-cf-head"><span class="ppd-cf-grip" data-ppd-grip draggable="true" aria-hidden="true">';
		PPRealEstate_Admin_UI::e_icon( 'grip', 16 );
		echo '</span><span class="ppd-cf-ic">';
		PPRealEstate_Admin_UI::e_icon( isset( $icons[ $f['type'] ] ) ? $icons[ $f['type'] ] : 'tag', 17 );
		echo '</span><strong class="ppd-cf-label" data-ppd-label>' . esc_html( '' !== $f['label'] ? (string) $f['label'] : __( 'New field', 'premiumpress-real-estate' ) ) . '</strong>';
		if ( ! empty( $f['required'] ) ) {
			echo '<span class="ppd-cf-req">' . esc_html__( 'Required', 'premiumpress-real-estate' ) . '</span>';
		}
		echo '<code class="ppd-cf-key" data-ppd-keyshow>' . esc_html( (string) $f['key'] ) . '</code>';
		echo '<button type="button" class="ppd-cf-btn" data-ppd-move="-1" aria-label="' . esc_attr__( 'Move up', 'premiumpress-real-estate' ) . '">';
		PPRealEstate_Admin_UI::e_icon( 'up', 16 );
		echo '</button><button type="button" class="ppd-cf-btn" data-ppd-move="1" aria-label="' . esc_attr__( 'Move down', 'premiumpress-real-estate' ) . '">';
		PPRealEstate_Admin_UI::e_icon( 'down', 16 );
		echo '</button><button type="button" class="ppd-cf-btn is-danger" data-ppd-remove aria-label="' . esc_attr__( 'Remove field', 'premiumpress-real-estate' ) . '">';
		PPRealEstate_Admin_UI::e_icon( 'close', 16 );
		echo '</button></summary><div class="ppd-cf-body">';

		echo '<div class="ppd-cf-grid"><label class="ppd-cf-f"><span>' . esc_html__( 'Label', 'premiumpress-real-estate' ) . '</span><input type="text" class="ppd-a-input" name="' . esc_attr( $name ) . '[label]" value="' . esc_attr( (string) $f['label'] ) . '" maxlength="120" data-ppd-labelin></label>';
		echo '<label class="ppd-cf-f"><span>' . esc_html__( 'Key', 'premiumpress-real-estate' ) . '</span><input type="text" class="ppd-a-input ppd-cf-mono" name="' . esc_attr( $name ) . '[key]" value="' . esc_attr( (string) $f['key'] ) . '" maxlength="60" pattern="[a-z0-9_\-]*" data-ppd-keyin' . ( $lock ? ' readonly' : '' ) . '><small>' . esc_html__( 'Where the answer is saved. Changing it hides answers saved under the old key.', 'premiumpress-real-estate' ) . '</small></label>';
		echo '<label class="ppd-cf-f"><span>' . esc_html__( 'Field type', 'premiumpress-real-estate' ) . '</span><select class="ppd-a-input" name="' . esc_attr( $name ) . '[type]" data-ppd-typein' . ( $lock ? ' disabled' : '' ) . '>';
		foreach ( $types as $k => $label ) {
			echo '<option value="' . esc_attr( $k ) . '"' . selected( $f['type'], $k, false ) . '>' . esc_html( $label ) . '</option>';
		}
		echo '</select></label>';
		echo '<label class="ppd-cf-f"><span>' . esc_html__( 'Help text (optional)', 'premiumpress-real-estate' ) . '</span><input type="text" class="ppd-a-input" name="' . esc_attr( $name ) . '[help]" value="' . esc_attr( (string) $f['help'] ) . '" maxlength="200"></label></div>';

		echo '<label class="ppd-cf-f ppd-cf-opts" data-ppd-opts' . ( self::has_options( (string) $f['type'] ) ? '' : ' hidden' ) . '><span>' . esc_html__( 'Options, one per line', 'premiumpress-real-estate' ) . '</span><textarea class="ppd-a-input" rows="5" name="' . esc_attr( $name ) . '[options]"' . ( $lock ? ' readonly' : '' ) . '>' . esc_textarea( implode( "\n", (array) $f['options'] ) ) . '</textarea></label>';
		if ( $lock ) {
			echo '<p class="ppd-cf-note">' . esc_html__( 'Built in: the theme reads this field\'s name and choices, so they stay as they are. You can change its label, help text, order and where it shows.', 'premiumpress-real-estate' ) . '</p>';
		}

		$cats = get_terms(
			array(
				'taxonomy'   => PPRealEstate_Post_Types::TAX_CATEGORY,
				'hide_empty' => false,
				'number'     => 200,
			)
		);
		if ( is_array( $cats ) && $cats ) {
			echo '<fieldset class="ppd-cf-f ppd-cf-cats"><legend>' . esc_html__( 'Show on', 'premiumpress-real-estate' ) . '</legend><p class="ppd-a-muted">' . esc_html__( 'Leave all unticked to show it in every category.', 'premiumpress-real-estate' ) . '</p><div class="ppd-cf-catlist">';
			foreach ( $cats as $t ) {
				echo '<label><input type="checkbox" name="' . esc_attr( $name ) . '[categories][]" value="' . esc_attr( (string) $t->term_id ) . '"' . checked( in_array( (int) $t->term_id, (array) $f['categories'], true ), true, false ) . '> ' . esc_html( $t->name ) . '</label>';
			}
			echo '</div></fieldset>';
		}
		echo '<div class="ppd-cf-flags"><label class="ppd-a-switch"><input type="checkbox" name="' . esc_attr( $name ) . '[required]" value="1"' . checked( ! empty( $f['required'] ), true, false ) . '><span class="ppd-a-switch-ui" aria-hidden="true"></span> ' . esc_html( sprintf( /* translators: %s: one item with its article, e.g. a listing, an ad */ __( 'Required on the "Add %s" form', 'premiumpress-real-estate' ), PPRealEstate_Profiles::a_one() ) ) . '</label>';
		echo '<label class="ppd-a-switch"><input type="checkbox" name="' . esc_attr( $name ) . '[card]" value="1"' . checked( ! empty( $f['card'] ), true, false ) . '><span class="ppd-a-switch-ui" aria-hidden="true"></span> ' . esc_html( sprintf( /* translators: %s: singular item name, e.g. listing, job */ __( 'Show on %s cards', 'premiumpress-real-estate' ), PPRealEstate_Profiles::one() ) ) . '</label></div>';
		echo '</div></details>';
	}

	public function render(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display only.
		$msg  = isset( $_GET['ppd_msg'] ) ? sanitize_key( wp_unslash( $_GET['ppd_msg'] ) ) : '';
		$list = self::active();
		$defs = self::defaults();
		$dk   = wp_list_pluck( $defs, 'key' );
		PPRealEstate_Admin_UI::open( 'listings', __( 'Custom Fields', 'premiumpress-real-estate' ), sprintf( /* translators: %s: one item with its article, e.g. a listing, an ad */ __( 'The extra details people fill in when they add %s.', 'premiumpress-real-estate' ), PPRealEstate_Profiles::a_one() ) );
		PPRealEstate_Admin_UI::crumb();
		if ( 'saved' === $msg ) {
			echo '<div class="ppd-a-note ppd-a-note--ok">' . esc_html__( 'Fields saved.', 'premiumpress-real-estate' ) . '</div>';
		} elseif ( 'reset' === $msg ) {
			echo '<div class="ppd-a-note ppd-a-note--ok">' . esc_html__( 'The field list is back to the built-in fields.', 'premiumpress-real-estate' ) . '</div>';
		}

		echo '<div class="ppd-a-grid"><div class="ppd-a-col-main"><form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" data-ppd-fieldsform><input type="hidden" name="action" value="' . esc_attr( self::A_SAVE ) . '">';
		wp_nonce_field( self::A_SAVE );
		echo '<div class="ppd-cf-bar"><a class="ppd-a-subback" href="' . esc_url( PPRealEstate_Admin_UI::url( PPRealEstate_Admin_UI::TAXONOMIES ) ) . '">';
		PPRealEstate_Admin_UI::e_icon( 'back', 15 );
		echo esc_html__( 'Taxonomies', 'premiumpress-real-estate' ) . '</a><span class="ppd-a-push"></span><button type="button" class="ppd-a-btn" data-ppd-addfield>';
		PPRealEstate_Admin_UI::e_icon( 'plus', 16 );
		echo ' ' . esc_html__( 'Add New Field', 'premiumpress-real-estate' ) . '</button><button type="submit" class="ppd-a-btn ppd-a-btn--primary">' . esc_html__( 'Save Changes', 'premiumpress-real-estate' ) . '</button></div>';
		echo '<div class="ppd-cf-list" data-ppd-fieldlist>';
		$i = 0;
		foreach ( $list as $f ) {
			self::card( 'f' . $i, $f );
			++$i;
		}
		echo '</div>';
		echo '<p class="ppd-a-muted ppd-cf-empty" data-ppd-fieldsempty' . ( $list ? ' hidden' : '' ) . '>' . esc_html__( 'No fields yet. Add the first one.', 'premiumpress-real-estate' ) . '</p>';
		echo '<template data-ppd-fieldtpl>';
		self::card( '__UID__', self::normalise( array( 'type' => 'text' ) ), true );
		echo '</template>';
		echo '<div class="ppd-cf-foot"><button type="submit" class="ppd-a-btn ppd-a-btn--primary">' . esc_html__( 'Save Changes', 'premiumpress-real-estate' ) . '</button></div></form></div>';

		// Side: counts and reset.
		$added = count( array_diff( array_keys( $list ), $dk ) );
		$req   = count( array_filter( wp_list_pluck( $list, 'required' ) ) );
		$by    = array();
		foreach ( $list as $f ) {
			$by[ (string) $f['type'] ] = ( $by[ (string) $f['type'] ] ?? 0 ) + 1;
		}
		echo '<div class="ppd-a-col-side"><section class="ppd-a-card ppd-a-pad"><h2 class="ppd-a-h2">' . esc_html__( 'Your fields', 'premiumpress-real-estate' ) . '</h2><div class="ppd-cf-big"><b>' . esc_html( number_format_i18n( count( $list ) ) ) . '</b> ' . esc_html__( 'fields in the list', 'premiumpress-real-estate' ) . '</div><ul class="ppd-a-rows ppd-a-rows--plain">';
		/* translators: 1: kept built-in fields, 2: all built-in fields */
		echo '<li><span>' . esc_html__( 'Built-in fields', 'premiumpress-real-estate' ) . '</span><b>' . esc_html( sprintf( __( '%1$s of %2$s', 'premiumpress-real-estate' ), number_format_i18n( count( array_intersect( array_keys( $list ), $dk ) ) ), number_format_i18n( count( $dk ) ) ) ) . '</b></li>';
		echo '<li><span>' . esc_html__( 'Added by you', 'premiumpress-real-estate' ) . '</span><b>' . esc_html( number_format_i18n( $added ) ) . '</b></li>';
		echo '<li><span>' . esc_html__( 'Required', 'premiumpress-real-estate' ) . '</span><b>' . esc_html( number_format_i18n( $req ) ) . '</b></li></ul>';
		if ( $by ) {
			echo '<p class="ppd-cf-sub">' . esc_html__( 'By type', 'premiumpress-real-estate' ) . '</p><ul class="ppd-a-rows ppd-a-rows--plain">';
			foreach ( $by as $t => $n ) {
				echo '<li><span>' . esc_html( self::types()[ $t ] ?? $t ) . '</span><span class="ppd-a-tabcount">' . esc_html( number_format_i18n( $n ) ) . '</span></li>';
			}
			echo '</ul>';
		}
		echo '</section><section class="ppd-a-card ppd-a-pad"><h2 class="ppd-a-h2">' . esc_html__( 'Reset to defaults', 'premiumpress-real-estate' ) . '</h2>';
		/* translators: %d: number of built-in fields */
		echo '<p>' . esc_html( sprintf( _n( 'Puts the field list back to the %d field this site type comes with.', 'Puts the field list back to the %d fields this site type comes with.', count( $dk ), 'premiumpress-real-estate' ), count( $dk ) ) ) . '</p><p class="ppd-a-muted">' . esc_html( sprintf( /* translators: %s: plural item name, e.g. listings, jobs */ __( 'Fields you added are removed from the list and edits to the built-in ones are undone. Nothing already filled in on %s is deleted: it comes back with its field.', 'premiumpress-real-estate' ), PPRealEstate_Profiles::many() ) ) . '</p>';
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" data-ppd-resetform><input type="hidden" name="action" value="' . esc_attr( self::A_RESET ) . '">';
		wp_nonce_field( self::A_RESET );
		echo '<button type="submit" class="ppd-a-btn ppd-a-btn--block"' . ( null === self::stored() ? ' disabled' : '' ) . '>';
		PPRealEstate_Admin_UI::e_icon( 'refresh', 16 );
		echo ' ' . esc_html__( 'Reset to defaults', 'premiumpress-real-estate' ) . '</button></form></section></div></div>';
		PPRealEstate_Admin_UI::close();
	}
}
