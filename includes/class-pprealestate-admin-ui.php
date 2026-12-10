<?php
/**
 * The plugin's own admin look: the PremiumPress theme's dashboard style (slate
 * sidebar, blue brand block, white top bar, cards) drawn INSIDE the plugin's own
 * screens only. WordPress's own menu and toolbar are left exactly as they are
 * (wordpress.org guideline 11: no taking over the admin).
 *
 * Screens: Overview, Listings, Taxonomies (class-pprealestate-admin-listings.php),
 * Reports, Import / Export and Settings (their own classes call open()/close()).
 *
 * @package PremiumPress
 */

defined( 'ABSPATH' ) || exit;

final class PPRealEstate_Admin_UI {

	const OVERVIEW   = 'pprealestate-overview';
	const LISTINGS   = 'pprealestate-listings';
	const TAXONOMIES = 'pprealestate-taxonomies';
	const HUB        = 'pprealestate-hub';
	const A_CHECK    = 'pprealestate_check_updates';
	const A_SETUPX   = 'pprealestate_setup_box_close';
	/** Per-user: the big setup box was closed, so setup lives in the right-hand column. */
	const SETUPX     = 'pprealestate_setup_box_closed';
	const SUPPORT    = 'https://wordpress.org/support/plugin/premiumpress-real-estate/';

	/** @var bool */
	private static $opened = false;

	public function register(): void {
		add_action( 'admin_menu', array( $this, 'menu' ), 5 );
		add_action( 'admin_menu', array( $this, 'tidy_menu' ), 999 );
		add_action( 'admin_enqueue_scripts', array( $this, 'assets' ) );
		add_action( 'admin_head', array( $this, 'early_dark' ), 1 );
		add_action( 'load-edit.php', array( $this, 'redirect_classic_list' ) );
		add_filter( 'admin_body_class', array( $this, 'body_class' ) );
		add_action( 'admin_post_' . self::A_CHECK, array( $this, 'check_updates' ) );
		add_action( 'admin_post_' . self::A_SETUPX, array( $this, 'close_setup_box' ) );
	}

	/** Close the big setup box for this user; setup then shows as a card in the right-hand column. */
	public function close_setup_box(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to do that.', 'premiumpress-real-estate' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( self::A_SETUPX );
		update_user_meta( get_current_user_id(), self::SETUPX, 1 );
		wp_safe_redirect( self::url( self::OVERVIEW ) );
		exit;
	}

	/* ===== Addresses ===== */

	public static function parent(): string {
		return 'edit.php?post_type=' . PPRealEstate_Post_Types::TYPE;
	}

	/** @param array<string, string|int> $args */
	public static function url( string $page, array $args = array() ): string {
		return add_query_arg( $args, admin_url( self::parent() . '&page=' . $page ) );
	}

	/** The screens that wear this look, by their `page` value. */
	public static function pages(): array {
		/** A plugin's own screens (e.g. Applications) wear the same look. */
		return (array) apply_filters( 'pprealestate_admin_pages', array( self::OVERVIEW, self::HUB, PPRealEstate_Admin_Reviews::PAGE, PPRealEstate_Admin_Reviews::MEMBERS, PPRealEstate_Settings::SETUP, self::LISTINGS, self::TAXONOMIES, PPRealEstate_Fields::PAGE, PPRealEstate_Admin_Editor::PAGE, PPRealEstate_Engage::REPORTS_PAGE, PPRealEstate_Porting::PAGE, PPRealEstate_Settings::PAGE, PPRealEstate_Design::PAGE ) );
	}

	public static function is_ours(): bool {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- which screen this is; nothing is saved.
		$page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : '';
		return in_array( $page, self::pages(), true );
	}

	/* ===== Menu ===== */

	public function menu(): void {
		$p = PPRealEstate_Profiles::current();
		add_submenu_page( self::parent(), __( 'Overview', 'premiumpress-real-estate' ), __( 'Overview', 'premiumpress-real-estate' ), 'edit_posts', self::OVERVIEW, array( $this, 'render_overview' ), 0 );
		add_submenu_page( self::parent(), (string) $p['plural'], (string) $p['plural'], 'edit_posts', self::LISTINGS, array( 'PPRealEstate_Admin_Listings', 'render_listings' ), 1 );
		add_submenu_page( self::parent(), __( 'Taxonomies', 'premiumpress-real-estate' ), __( 'Taxonomies', 'premiumpress-real-estate' ), 'manage_categories', self::TAXONOMIES, array( 'PPRealEstate_Admin_Listings', 'render_taxonomies' ), 3 );
		// The Listings hub: the sidebar's Listings row (theme style); no menu row of its own.
		$hub = add_submenu_page( self::parent(), (string) $p['plural'], '', 'edit_posts', self::HUB, array( $this, 'render_hub' ) );
		// Hidden from the menu only after WordPress has checked access (admin_head), or the page would refuse to open.
		add_action(
			'admin_head',
			static function () {
				remove_submenu_page( self::parent(), self::HUB );
			}
		);
		if ( $hub ) {
			add_action(
				'load-' . $hub,
				static function () use ( $p ) {
					global $title;
					$title = (string) $p['plural']; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- the admin page title WordPress lost.
				}
			);
		}
	}

	/**
	 * WordPress's own list and term screens are replaced in the menu by ours (they
	 * still open from links, e.g. "Open the classic list"). Order: Overview,
	 * Listings, Add New, Taxonomies, then the rest as registered.
	 */
	public function tidy_menu(): void {
		global $submenu;
		$parent = self::parent();
		if ( empty( $submenu[ $parent ] ) || ! is_array( $submenu[ $parent ] ) ) {
			return;
		}
		$drop = array( $parent );
		foreach ( array( PPRealEstate_Post_Types::TAX_CATEGORY, PPRealEstate_Post_Types::TAX_TAG, PPRealEstate_Post_Types::TAX_LOCATION ) as $tax ) {
			$drop[] = 'edit-tags.php?taxonomy=' . $tax . '&amp;post_type=' . PPRealEstate_Post_Types::TYPE;
			$drop[] = 'edit-tags.php?taxonomy=' . $tax . '&post_type=' . PPRealEstate_Post_Types::TYPE;
		}
		$first = array();
		$rest  = array();
		foreach ( $submenu[ $parent ] as $item ) {
			$slug = isset( $item[2] ) ? (string) $item[2] : '';
			if ( in_array( $slug, $drop, true ) ) {
				continue;
			}
			if ( self::OVERVIEW === $slug ) {
				$first[0] = $item;
			} elseif ( self::LISTINGS === $slug ) {
				$first[1] = $item;
			} elseif ( 0 === strpos( $slug, 'post-new.php' ) ) {
				$first[2] = $item;
			} elseif ( self::TAXONOMIES === $slug ) {
				$first[3] = $item;
			} else {
				$rest[] = $item;
			}
		}
		ksort( $first );
		$submenu[ $parent ] = array_merge( array_values( $first ), $rest ); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- reordering our own post type's sub-menu.
	}

	/**
	 * WordPress's list screen for our type opens the Overview (menu click) or our
	 * Listings page (after the editor trashes or restores a listing). Any other
	 * query (search, bulk edit, "classic" link) is left alone.
	 */
	public function redirect_classic_list(): void {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- reading which screen to show.
		if ( ! isset( $_GET['post_type'] ) || PPRealEstate_Post_Types::TYPE !== sanitize_key( wp_unslash( $_GET['post_type'] ) ) || isset( $_GET['ppd_classic'] ) ) {
			return;
		}
		$keys   = array_keys( $_GET );
		$notice = array( 'post_type', 'trashed', 'untrashed', 'deleted', 'ids', 'locked', 'skipped', 'updated' );
		if ( array_diff( $keys, $notice ) ) {
			return;
		}
		if ( array( 'post_type' ) === $keys ) {
			wp_safe_redirect( self::url( self::OVERVIEW ) );
			exit;
		}
		$args = array();
		foreach ( array( 'trashed', 'untrashed', 'deleted' ) as $k ) {
			if ( isset( $_GET[ $k ] ) ) {
				$args[ 'ppd_' . $k ] = absint( $_GET[ $k ] );
			}
		}
		// phpcs:enable
		wp_safe_redirect( self::url( self::LISTINGS, $args ) );
		exit;
	}

	/* ===== Assets ===== */

	public function assets(): void {
		if ( ! self::is_ours() ) {
			return;
		}
		wp_enqueue_style( 'pprealestate-admin', PPREALESTATE_URL . 'assets/css/admin.css', array(), PPREALESTATE_VERSION );
		wp_enqueue_style( 'pprealestate-admin-ui', PPREALESTATE_URL . 'assets/css/admin-ui.css', array( 'pprealestate-admin' ), PPREALESTATE_VERSION );
		wp_enqueue_script( 'pprealestate-admin-ui', PPREALESTATE_URL . 'assets/js/admin-ui.js', array(), PPREALESTATE_VERSION, true );
		wp_localize_script(
			'pprealestate-admin-ui',
			'ppdAdminUI',
			array(
				'index'   => self::search_index(),
				'noMatch' => __( 'Nothing matches that.', 'premiumpress-real-estate' ),
				'dark'    => __( 'Dark mode', 'premiumpress-real-estate' ),
				'light'   => __( 'Light mode', 'premiumpress-real-estate' ),
			)
		);
	}

	/** Before the page paints, so a dark-mode viewer never sees a white flash. Per viewer, in this browser only. */
	public function early_dark(): void {
		if ( ! self::is_ours() ) {
			return;
		}
		wp_print_inline_script_tag( "try{if(localStorage.getItem('ppdAdminDark')==='1'){document.documentElement.classList.add('ppd-a-dark');}}catch(e){}" );
	}

	/** @param string $classes */
	public function body_class( $classes ): string {
		return self::is_ours() ? $classes . ' ppd-a-screen' : (string) $classes;
	}

	/**
	 * Everything the top bar's search can find: our screens and each setting.
	 *
	 * @return array<int, array{t:string, d:string, u:string}>
	 */
	public static function search_index(): array {
		$p   = PPRealEstate_Profiles::current();
		$set = static function ( string $section ): string {
			return PPRealEstate_Settings::section_url( $section );
		};
		$out = array(
			array( 't' => __( 'Overview', 'premiumpress-real-estate' ), 'd' => __( 'What is new and what needs your attention', 'premiumpress-real-estate' ), 'u' => self::url( self::OVERVIEW ) ),
			array( 't' => (string) $p['plural'], 'd' => sprintf( /* translators: %s: singular item name, e.g. listing, job */ __( 'Manage every %s', 'premiumpress-real-estate' ), PPRealEstate_Profiles::one() ), 'u' => self::url( self::LISTINGS ) ),
			/* translators: %s: singular item name, e.g. Listing */
			array( 't' => sprintf( __( 'Add %s', 'premiumpress-real-estate' ), mb_strtolower( (string) $p['singular'] ) ), 'd' => __( 'Open the editor for a new one', 'premiumpress-real-estate' ), 'u' => PPRealEstate_Admin_Editor::url( 0, array( 'new' => 1 ) ) ),
			array( 't' => __( 'Taxonomies', 'premiumpress-real-estate' ), 'd' => __( 'Categories, locations and tags', 'premiumpress-real-estate' ), 'u' => self::url( self::TAXONOMIES ) ),
			...( PPRealEstate_Engage::reviews_on() ? array( array( 't' => __( 'Reviews', 'premiumpress-real-estate' ), 'd' => __( 'Approve, edit or remove reviews', 'premiumpress-real-estate' ), 'u' => PPRealEstate_Admin_Reviews::url() ) ) : array() ),
			array( 't' => __( 'Members', 'premiumpress-real-estate' ), 'd' => __( 'Everyone with an account', 'premiumpress-real-estate' ), 'u' => self::url( PPRealEstate_Admin_Reviews::MEMBERS ) ),
			array( 't' => __( 'Reports', 'premiumpress-real-estate' ), 'd' => __( 'Things visitors have flagged', 'premiumpress-real-estate' ), 'u' => self::url( PPRealEstate_Engage::REPORTS_PAGE ) ),
			array( 't' => __( 'Import / Export', 'premiumpress-real-estate' ), 'd' => ( PPRealEstate_Switch::names() ? __( 'Spreadsheets in and out, and moving from another directory plugin', 'premiumpress-real-estate' ) : __( 'Spreadsheets in and out', 'premiumpress-real-estate' ) ), 'u' => self::url( PPRealEstate_Porting::PAGE ) ),
			array( 't' => __( 'Design', 'premiumpress-real-estate' ), 'd' => __( 'WordPress style or the built-in design', 'premiumpress-real-estate' ), 'u' => self::url( PPRealEstate_Design::PAGE ) ),
			array( 't' => __( 'Settings', 'premiumpress-real-estate' ), 'd' => sprintf( /* translators: %s: what the site is, e.g. directory, job board */ __( 'How your %s works', 'premiumpress-real-estate' ), PPRealEstate_Profiles::noun() ), 'u' => self::url( PPRealEstate_Settings::PAGE ) ),
			array( 't' => __( 'Setup wizard', 'premiumpress-real-estate' ), 'd' => __( 'Answer a few questions to set up the basics', 'premiumpress-real-estate' ), 'u' => PPRealEstate_Wizard::url() ),
			array( 't' => __( 'Upgrade', 'premiumpress-real-estate' ), 'd' => __( 'What the PremiumPress theme adds', 'premiumpress-real-estate' ), 'u' => self::url( PPRealEstate_Settings::PAGE, array( 'tab' => 'upgrade' ) ) ),
		);
		foreach ( PPRealEstate_Settings::sections() as $key => $s ) {
			$out[] = array( 't' => (string) $s['title'], 'd' => (string) $s['desc'], 'u' => $set( $key ) );
			foreach ( (array) $s['find'] as $word ) {
				$out[] = array( 't' => (string) $word, 'd' => (string) $s['title'], 'u' => $set( $key ) );
			}
		}
		return $out;
	}

	/* ===== Icons (fixed SVG, passed through wp_kses on output) ===== */

	private static function svg( string $paths, int $size = 20 ): string {
		return '<svg xmlns="http://www.w3.org/2000/svg" width="' . $size . '" height="' . $size . '" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">' . $paths . '</svg>';
	}

	public static function icon( string $name, int $size = 20 ): string {
		$p = array(
			'overview' => '<rect x="3" y="3" width="7" height="7" rx="1.5"/><rect x="14" y="3" width="7" height="7" rx="1.5"/><rect x="3" y="14" width="7" height="7" rx="1.5"/><rect x="14" y="14" width="7" height="7" rx="1.5"/>',
			'list'     => '<path d="M9 6h11M9 12h11M9 18h11"/><path d="M4 6h.01M4 12h.01M4 18h.01"/>',
			'plus'     => '<path d="M12 5v14M5 12h14"/>',
			'tag'      => '<path d="M20.6 13.4 13.4 20.6a2 2 0 0 1-2.8 0L3 13V3h10l7.6 7.6a2 2 0 0 1 0 2.8z"/><circle cx="7.5" cy="7.5" r="1.3"/>',
			'star'     => '<path d="m12 3 2.7 5.6 6.1.9-4.4 4.3 1 6.1L12 17l-5.4 2.9 1-6.1-4.4-4.3 6.1-.9z"/>',
			'flag'     => '<path d="M4 21V4M4 4h12l-2 4 2 4H4"/>',
			'monitor'  => '<rect x="3" y="4" width="18" height="12" rx="2"/><path d="M8 20h8M12 16v4"/>',
			'layers'   => '<path d="m12 3 9 5-9 5-9-5 9-5z"/><path d="m3 13 9 5 9-5"/>',
			'brush'    => '<path d="M12 3a9 9 0 0 0 0 18c1.1 0 1.8-.8 1.8-1.7 0-.5-.2-.9-.5-1.2-.3-.3-.5-.7-.5-1.2 0-.9.8-1.7 1.7-1.7H16a5 5 0 0 0 5-5c0-4-4-7.2-9-7.2z"/><circle cx="7.5" cy="11" r="1.2"/><circle cx="10" cy="7" r="1.2"/><circle cx="14.5" cy="7" r="1.2"/><circle cx="17" cy="10.5" r="1.2"/>',
			'swap'     => '<path d="M7 7h13l-3-3M17 17H4l3 3"/>',
			'settings' => '<circle cx="12" cy="12" r="3"/><path d="M19.4 15a1.7 1.7 0 0 0 .3 1.8l.1.1a2 2 0 1 1-2.8 2.8l-.1-.1a1.7 1.7 0 0 0-1.8-.3 1.7 1.7 0 0 0-1 1.5V21a2 2 0 1 1-4 0v-.1a1.7 1.7 0 0 0-1.1-1.5 1.7 1.7 0 0 0-1.8.3l-.1.1a2 2 0 1 1-2.8-2.8l.1-.1a1.7 1.7 0 0 0 .3-1.8 1.7 1.7 0 0 0-1.5-1H3a2 2 0 1 1 0-4h.1a1.7 1.7 0 0 0 1.5-1.1 1.7 1.7 0 0 0-.3-1.8l-.1-.1a2 2 0 1 1 2.8-2.8l.1.1a1.7 1.7 0 0 0 1.8.3H9a1.7 1.7 0 0 0 1-1.5V3a2 2 0 1 1 4 0v.1a1.7 1.7 0 0 0 1 1.5 1.7 1.7 0 0 0 1.8-.3l.1-.1a2 2 0 1 1 2.8 2.8l-.1.1a1.7 1.7 0 0 0-.3 1.8V9a1.7 1.7 0 0 0 1.5 1H21a2 2 0 1 1 0 4h-.1a1.7 1.7 0 0 0-1.5 1z"/>',
			'rocket'   => '<path d="M5 15c-1.5 1.5-2 5-2 5s3.5-.5 5-2"/><path d="M9 15l-3-3a10 10 0 0 1 9-8l4-1-1 4a10 10 0 0 1-8 9z"/><circle cx="15" cy="9" r="1.5"/>',
			'search'   => '<circle cx="11" cy="11" r="7"/><path d="m20 20-3.5-3.5"/>',
			'chat'     => '<path d="M21 12a8 8 0 0 1-11.6 7.1L4 20l1-4.6A8 8 0 1 1 21 12z"/>',
			'moon'     => '<path d="M21 12.8A9 9 0 1 1 11.2 3a7 7 0 0 0 9.8 9.8z"/>',
			'sun'      => '<circle cx="12" cy="12" r="4"/><path d="M12 2v2M12 20v2M4.9 4.9l1.4 1.4M17.7 17.7l1.4 1.4M2 12h2M20 12h2M4.9 19.1l1.4-1.4M17.7 6.3l1.4-1.4"/>',
			'external' => '<path d="M14 4h6v6M20 4l-9 9"/><path d="M18 14v5a1 1 0 0 1-1 1H5a1 1 0 0 1-1-1V7a1 1 0 0 1 1-1h5"/>',
			'menu'     => '<path d="M4 6h16M4 12h16M4 18h16"/>',
			'close'    => '<path d="M6 6l12 12M18 6 6 18"/>',
			'users'    => '<circle cx="9" cy="8" r="3.5"/><path d="M2.5 20a6.5 6.5 0 0 1 13 0M16 4.5a3.5 3.5 0 0 1 0 7M21.5 20a6.5 6.5 0 0 0-4-6"/>',
			'comment'  => '<path d="M4 5h16v11H9l-5 4z"/>',
			'map'      => '<path d="M12 21s-7-6.2-7-11.5A7 7 0 0 1 19 9.5C19 14.8 12 21 12 21z"/><circle cx="12" cy="9.5" r="2.5"/>',
			'mail'     => '<rect x="3" y="5" width="18" height="14" rx="2"/><path d="m3 7 9 6 9-6"/>',
			'file'     => '<path d="M14 3H6a1 1 0 0 0-1 1v16a1 1 0 0 0 1 1h12a1 1 0 0 0 1-1V8z"/><path d="M14 3v5h5"/>',
			'check'    => '<path d="m5 12 5 5 9-10"/>',
			'checkc'   => '<circle cx="12" cy="12" r="9"/><path d="m8 12 3 3 5-6"/>',
			'sparkle'  => '<path d="M12 3v4M12 17v4M3 12h4M17 12h4M6 6l2.5 2.5M15.5 15.5 18 18M6 18l2.5-2.5M15.5 8.5 18 6"/>',
			'arrow'    => '<path d="M5 12h14M13 6l6 6-6 6"/>',
			'back'     => '<path d="M15 18 9 12l6-6"/>',
			'chev'     => '<path d="m9 6 6 6-6 6"/>',
			'dots'     => '<circle cx="5" cy="12" r="1.2"/><circle cx="12" cy="12" r="1.2"/><circle cx="19" cy="12" r="1.2"/>',
			'image'    => '<rect x="3" y="4" width="18" height="16" rx="2"/><circle cx="9" cy="10" r="2"/><path d="m21 16-5-5L5 20"/>',
			'box'      => '<path d="M21 8 12 3 3 8v8l9 5 9-5z"/><path d="M3 8l9 5 9-5M12 13v8"/>',
			'shield'   => '<path d="M12 3 4 6v6c0 5 3.5 8 8 9 4.5-1 8-4 8-9V6z"/>',
			'clock'    => '<circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/>',
			'refresh'  => '<path d="M21 12a9 9 0 1 1-2.64-6.36"/><path d="M21 4v5h-5"/>',
			'download' => '<path d="M12 3v12"/><path d="m7 10 5 5 5-5"/><path d="M3 17v2a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2v-2"/>',
			'upload'   => '<path d="M12 21V9"/><path d="m7 14 5-5 5 5"/><path d="M3 7V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2v2"/>',
			'phone'    => '<path d="M22 16.9v3a2 2 0 0 1-2.2 2 19.8 19.8 0 0 1-8.6-3.1 19.5 19.5 0 0 1-6-6A19.8 19.8 0 0 1 2.1 4.2 2 2 0 0 1 4.1 2h3a2 2 0 0 1 2 1.7c.1.9.4 1.8.7 2.7a2 2 0 0 1-.5 2.1L8 9.8a16 16 0 0 0 6 6l1.3-1.3a2 2 0 0 1 2.1-.4c.9.3 1.8.6 2.7.7a2 2 0 0 1 1.7 2z"/>',
			'building' => '<rect x="4" y="3" width="12" height="18" rx="1"/><path d="M16 9h4v12h-4M8 7h4M8 11h4M8 15h4"/>',
			'info'     => '<circle cx="12" cy="12" r="9"/><path d="M12 11v5M12 8h.01"/>',
			'sliders'  => '<path d="M4 6h9M17 6h3M4 12h3M11 12h9M4 18h11M19 18h1"/><circle cx="15" cy="6" r="2"/><circle cx="9" cy="12" r="2"/><circle cx="17" cy="18" r="2"/>',
			'trash'    => '<path d="M4 7h16M10 11v6M14 11v6M6 7l1 13h10l1-13M9 7V4h6v3"/>',
			'grip'     => '<circle cx="9" cy="6" r="1"/><circle cx="15" cy="6" r="1"/><circle cx="9" cy="12" r="1"/><circle cx="15" cy="12" r="1"/><circle cx="9" cy="18" r="1"/><circle cx="15" cy="18" r="1"/>',
			'up'       => '<path d="m6 15 6-6 6 6"/>',
			'down'     => '<path d="m6 9 6 6 6-6"/>',
			'warn'     => '<circle cx="12" cy="12" r="9"/><path d="M12 7v6M12 16h.01"/>',
			'person'   => '<circle cx="12" cy="8" r="4"/><path d="M4 21a8 8 0 0 1 16 0"/>',
			'card'     => '<rect x="3" y="5" width="18" height="14" rx="2"/><path d="M3 10h18"/>',
			'calendar' => '<rect x="3" y="5" width="18" height="16" rx="2"/><path d="M16 3v4M8 3v4M3 11h18"/>',
			'globe'    => '<circle cx="12" cy="12" r="9"/><path d="M3 12h18M12 3a14 14 0 0 1 0 18M12 3a14 14 0 0 0 0 18"/>',
			'move'     => '<path d="M12 3v18M3 12h18M12 3l-3 3M12 3l3 3M12 21l-3-3M12 21l3-3M3 12l3-3M3 12l3 3M21 12l-3-3M21 12l-3 3"/>',
			'eye'      => '<path d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7S2 12 2 12z"/><circle cx="12" cy="12" r="3"/>',
			'edit'     => '<path d="M4 20h4L19 9l-4-4L4 16z"/>',
		);
		return self::svg( isset( $p[ $name ] ) ? $p[ $name ] : $p['box'], $size );
	}

	/** @return array<string, array<string, bool>> */
	public static function svg_allowed(): array {
		$common = array(
			'fill'            => true,
			'stroke'          => true,
			'stroke-width'    => true,
			'stroke-linecap'  => true,
			'stroke-linejoin' => true,
			'opacity'         => true,
			'class'           => true,
		);
		return array(
			'svg'      => array_merge(
				$common,
				array(
					'xmlns'               => true,
					'width'               => true,
					'height'              => true,
					'viewbox'             => true,
					'aria-hidden'         => true,
					'focusable'           => true,
					'role'                => true,
					'aria-label'          => true,
					'preserveaspectratio' => true,
				)
			),
			'path'     => array_merge( $common, array( 'd' => true ) ),
			'circle'   => array_merge( $common, array( 'cx' => true, 'cy' => true, 'r' => true ) ),
			'rect'     => array_merge( $common, array( 'x' => true, 'y' => true, 'width' => true, 'height' => true, 'rx' => true ) ),
			'polyline' => array_merge( $common, array( 'points' => true ) ),
			'polygon'  => array_merge( $common, array( 'points' => true ) ),
			'line'     => array_merge( $common, array( 'x1' => true, 'y1' => true, 'x2' => true, 'y2' => true ) ),
			'text'     => array_merge( $common, array( 'x' => true, 'y' => true, 'text-anchor' => true, 'font-size' => true ) ),
			'g'        => $common,
		);
	}

	public static function e_icon( string $name, int $size = 20 ): void {
		echo wp_kses( self::icon( $name, $size ), self::svg_allowed() );
	}

	/* ===== The frame ===== */

	/**
	 * Sidebar rows: key => [label, url, icon, count].
	 *
	 * @return array<string, array{0:string, 1:string, 2:string, 3:int}>
	 */
	private static function nav(): array {
		$p       = PPRealEstate_Profiles::current();
		$pending = (int) wp_count_posts( PPRealEstate_Post_Types::TYPE )->pending;
		$reviews = (int) get_comments(
			array(
				'type'   => PPRealEstate_Engage::REVIEW_TYPE,
				'status' => 'hold',
				'count'  => true,
			)
		);
		$rows = array(
			'overview' => array( __( 'Overview', 'premiumpress-real-estate' ), self::url( self::OVERVIEW ), 'overview', 0 ),
			'listings' => array( (string) $p['plural'], self::url( self::HUB ), 'list', $pending ),
			'reviews'  => array( __( 'Reviews', 'premiumpress-real-estate' ), PPRealEstate_Admin_Reviews::url(), 'star', $reviews ),
			'reports'  => array( __( 'Reports', 'premiumpress-real-estate' ), self::url( PPRealEstate_Engage::REPORTS_PAGE ), 'flag', PPRealEstate_Engage::open_reports() ),
			'design'   => array( __( 'Design', 'premiumpress-real-estate' ), self::url( PPRealEstate_Design::PAGE ), 'brush', 0 ),
			'settings' => array( __( 'Settings', 'premiumpress-real-estate' ), self::url( PPRealEstate_Settings::PAGE ), 'settings', 0 ),
			'upgrade'  => array( __( 'Upgrade', 'premiumpress-real-estate' ), self::url( PPRealEstate_Settings::PAGE, array( 'tab' => 'upgrade' ) ), 'rocket', 0 ),
		);
		if ( ! current_user_can( 'manage_options' ) ) {
			unset( $rows['design'], $rows['settings'], $rows['upgrade'] );
		}
		if ( ! current_user_can( 'moderate_comments' ) ) {
			unset( $rows['reviews'], $rows['reports'] );
		}
		if ( ! PPRealEstate_Engage::reviews_on() ) {
			unset( $rows['reviews'] );
		}
		/** A plugin's own screens add their sidebar rows: key => [label, url, icon, count]. */
		return (array) apply_filters( 'pprealestate_admin_nav', $rows );
	}

	/** Where "Visit website" goes: the directory page, else the home page. */
	private static function visit_url(): string {
		$u = PPRealEstate_Pages::url( 'directory' );
		return '' !== $u ? $u : home_url( '/' );
	}

	/**
	 * Start a screen: the sidebar, the top bar, and the content column.
	 *
	 * @param string $active   Sidebar row key.
	 * @param string $title    Page title.
	 * @param string $subtitle One line under it.
	 */
	public static function open( string $active, string $title, string $subtitle = '' ): void {
		self::$opened = true;
		echo '<div class="wrap ppd-a"><div class="ppd-a-shell" data-ppd-shell>';

		// Sidebar.
		echo '<aside class="ppd-a-side" id="ppd-a-side" aria-label="' . esc_attr( sprintf( /* translators: %s: what the site is, capitalised, e.g. Directory */ __( '%s menu', 'premiumpress-real-estate' ), PPRealEstate_Profiles::noun( true ) ) ) . '"><div class="ppd-a-side-in">';
		echo '<div class="ppd-a-brand"><span class="ppd-a-logo" aria-hidden="true">PP</span><span class="ppd-a-brandmeta"><span class="ppd-a-brandname">' . esc_html__( 'Dashboard', 'premiumpress-real-estate' ) . '</span>';
		/* translators: %s: profile menu name, e.g. Directory */
		echo '<span class="ppd-a-brandsub">' . esc_html( sprintf( __( '%s Plugin', 'premiumpress-real-estate' ), (string) PPRealEstate_Profiles::current()['menu'] ) ) . '</span></span>';
		echo '<button type="button" class="ppd-a-sideclose" data-ppd-drawer-close aria-label="' . esc_attr__( 'Close menu', 'premiumpress-real-estate' ) . '">';
		self::e_icon( 'close', 16 );
		echo '</button></div>';
		echo '<nav class="ppd-a-nav"><ul>';
		foreach ( self::nav() as $key => $row ) {
			$on = $key === $active;
			printf( '<li><a class="ppd-a-link%1$s" href="%2$s"%3$s><span class="ppd-a-ic">', $on ? ' is-active' : '', esc_url( $row[1] ), $on ? ' aria-current="page"' : '' );
			self::e_icon( $row[2] );
			echo '</span><span class="ppd-a-label">' . esc_html( $row[0] ) . '</span>';
			if ( $row[3] > 0 ) {
				echo '<span class="ppd-a-count">' . esc_html( number_format_i18n( $row[3] ) ) . '</span>';
			}
			echo '</a></li>';
		}
		echo '</ul></nav>';
		self::sidebar_foot();
		echo '</div></aside><div class="ppd-a-backdrop" data-ppd-drawer-close></div>';

		// Main column: the top bar.
		echo '<div class="ppd-a-main"><header class="ppd-a-header">';
		echo '<button type="button" class="ppd-a-iconbtn ppd-a-menubtn" data-ppd-drawer-open aria-controls="ppd-a-side" aria-label="' . esc_attr__( 'Open menu', 'premiumpress-real-estate' ) . '">';
		self::e_icon( 'menu' );
		echo '</button><div class="ppd-a-headcopy"><h1 class="ppd-a-title">' . esc_html( $title ) . '</h1>';
		if ( '' !== $subtitle ) {
			echo '<p class="ppd-a-subtitle">' . esc_html( $subtitle ) . '</p>';
		}
		echo '</div><div class="ppd-a-actions">';
		echo '<div class="ppd-a-search" data-ppd-search><span class="ppd-a-search-ic">';
		self::e_icon( 'search', 17 );
		echo '</span><input type="search" class="ppd-a-search-in" placeholder="' . esc_attr__( 'Search settings & pages…', 'premiumpress-real-estate' ) . '" aria-label="' . esc_attr__( 'Search settings and pages', 'premiumpress-real-estate' ) . '" autocomplete="off"><div class="ppd-a-search-res" role="listbox" hidden></div></div>';
		echo '<a class="ppd-a-iconbtn" href="' . esc_url( self::SUPPORT ) . '" target="_blank" rel="noopener" title="' . esc_attr__( 'Support forum', 'premiumpress-real-estate' ) . '" aria-label="' . esc_attr__( 'Support forum (opens in a new tab)', 'premiumpress-real-estate' ) . '">';
		self::e_icon( 'chat' );
		echo '</a><button type="button" class="ppd-a-iconbtn" data-ppd-dark title="' . esc_attr__( 'Dark mode', 'premiumpress-real-estate' ) . '" aria-label="' . esc_attr__( 'Dark mode', 'premiumpress-real-estate' ) . '" aria-pressed="false"><span class="ppd-a-ic-moon">';
		self::e_icon( 'moon' );
		echo '</span><span class="ppd-a-ic-sun">';
		self::e_icon( 'sun' );
		echo '</span></button>';
		echo '<a class="ppd-a-visit" href="' . esc_url( self::visit_url() ) . '" target="_blank" rel="noopener">';
		self::e_icon( 'external', 17 );
		echo '<span>' . esc_html__( 'Visit website', 'premiumpress-real-estate' ) . '</span></a>';
		echo '</div></header><div class="ppd-a-body">';
	}

	/** The theme's sidebar foot: Dark mode (phones) and the version, which opens "Check for updates". */
	private static function sidebar_foot(): void {
		/* translators: %s: plugin version */
		$label = sprintf( __( 'Version %s', 'premiumpress-real-estate' ), PPREALESTATE_VERSION );
		echo '<div class="ppd-a-foot"><button type="button" class="ppd-a-footlink ppd-a-moderow" data-ppd-dark>';
		self::e_icon( 'moon', 16 );
		echo '<span>' . esc_html__( 'Dark mode', 'premiumpress-real-estate' ) . '</span><i class="ppd-a-footsw" aria-hidden="true"></i></button>';
		if ( current_user_can( 'update_plugins' ) ) {
			echo '<details class="ppd-a-buildmenu"><summary class="ppd-a-footlink" title="' . esc_attr__( 'Check for updates', 'premiumpress-real-estate' ) . '">';
			self::e_icon( 'box', 16 );
			echo '<span>' . esc_html( $label ) . '</span>';
			self::e_icon( 'refresh', 13 );
			echo '</summary><div class="ppd-a-footpop"><form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="' . esc_attr( self::A_CHECK ) . '">';
			wp_nonce_field( self::A_CHECK );
			echo '<button type="submit">';
			self::e_icon( 'download', 16 );
			echo '<span>' . esc_html__( 'Check for updates', 'premiumpress-real-estate' ) . '</span></button></form></div></details>';
		} else {
			echo '<div class="ppd-a-footlink is-plain">';
			self::e_icon( 'box', 16 );
			echo '<span>' . esc_html( $label ) . '</span></div>';
		}
		echo '</div>';
	}

	/**
	 * Ask WordPress.org now (WordPress's own update check, not a server of ours),
	 * then show the answer on Settings > Plugin & updates.
	 */
	public function check_updates(): void {
		check_admin_referer( self::A_CHECK );
		if ( ! current_user_can( 'update_plugins' ) ) {
			wp_die( esc_html__( 'You are not allowed to do that.', 'premiumpress-real-estate' ), '', array( 'response' => 403 ) );
		}
		delete_site_transient( 'update_plugins' );
		wp_update_plugins();
		wp_safe_redirect( add_query_arg( 'checked', '1', PPRealEstate_Settings::section_url( 'updates' ) ) );
		exit;
	}

	/* ===== Listings hub (the theme's "Everything about your listings in one place") ===== */

	public function render_hub(): void {
		if ( ! current_user_can( 'edit_posts' ) ) {
			return;
		}
		$p     = PPRealEstate_Profiles::current();
		$c     = wp_count_posts( PPRealEstate_Post_Types::TYPE );
		$total = (int) $c->publish + (int) $c->pending + (int) $c->draft + (int) $c->future + (int) $c->private;
		$many  = mb_strtolower( (string) $p['plural'] );
		$one   = mb_strtolower( (string) $p['singular'] );
		/* translators: %s: plural item name, lowercase */
		self::open( 'listings', (string) $p['plural'], sprintf( __( 'Everything about your %s in one place.', 'premiumpress-real-estate' ), $many ) );
		$waiting = (int) get_comments(
			array(
				'type'   => PPRealEstate_Engage::REVIEW_TYPE,
				'status' => 'hold',
				'count'  => true,
			)
		);
		$groups = array(
			array(
				/* translators: %s: plural item name, lowercase */
				sprintf( __( 'Your %s', 'premiumpress-real-estate' ), $many ),
				/* translators: %s: plural item name, lowercase */
				sprintf( __( 'Your %s, and who can add them and for how long.', 'premiumpress-real-estate' ), $many ),
				array(
					/* translators: 1: number, 2: plural item name, lowercase */
					array( 'list', sprintf( __( 'All %1$s %2$s', 'premiumpress-real-estate' ), number_format_i18n( $total ), $many ), sprintf( /* translators: %s: plural item name, lowercase */ __( 'Every one of your %s: find, edit, approve or add one.', 'premiumpress-real-estate' ), $many ), self::url( self::LISTINGS ), (int) $c->pending, 'edit_posts' ),
					/* translators: %s: plural item name, lowercase */
					array( 'clock', __( 'Setup & Expiry', 'premiumpress-real-estate' ), sprintf( __( 'What needs your approval, how long %s stay live, and the terms people agree to.', 'premiumpress-real-estate' ), $many ), PPRealEstate_Settings::section_url( 'listings' ), 0, 'manage_options' ),
					...( PPRealEstate_Engage::reviews_on() ? array( array( 'star', __( 'Reviews', 'premiumpress-real-estate' ), __( 'Approve, edit or remove the reviews visitors leave.', 'premiumpress-real-estate' ), PPRealEstate_Admin_Reviews::url(), $waiting, 'moderate_comments' ) ) : array() ),
				),
			),
			array(
				__( 'Setup & extras', 'premiumpress-real-estate' ),
				/* translators: %s: plural item name, lowercase */
				sprintf( __( 'The lists %s are filed under, and what they can hold.', 'premiumpress-real-estate' ), $many ),
				array(
					/* translators: %s: plural item name, lowercase */
					array( 'tag', __( 'Taxonomies', 'premiumpress-real-estate' ), sprintf( __( 'The categories, places and tags your %s are filed under.', 'premiumpress-real-estate' ), $many ), self::url( self::TAXONOMIES ), 0, 'manage_categories' ),
					/* translators: %s: singular item name, lowercase */
					array( 'file', __( 'Custom Fields', 'premiumpress-real-estate' ), sprintf( __( 'The extra details asked for on each %s, and where they show.', 'premiumpress-real-estate' ), $one ), self::url( PPRealEstate_Fields::PAGE ), 0, 'manage_options' ),
					/* translators: %s: plural item name, lowercase */
					array( 'upload', __( 'Import / Export', 'premiumpress-real-estate' ), sprintf( ( PPRealEstate_Switch::names() ? __( 'Bring %s in from a file or another directory plugin, or download them as a spreadsheet.', 'premiumpress-real-estate' ) : __( 'Bring %s in from a file, or download them as a spreadsheet.', 'premiumpress-real-estate' ) ), $many ), self::url( PPRealEstate_Porting::PAGE ), 0, 'manage_options' ),
				),
			),
		);
		foreach ( $groups as $g ) {
			$rows = array_filter(
				$g[2],
				static function ( $r ) {
					return current_user_can( $r[5] );
				}
			);
			if ( ! $rows ) {
				continue;
			}
			echo '<section class="ppd-a-group"><div class="ppd-a-group-copy"><h2>' . esc_html( $g[0] ) . '</h2><p>' . esc_html( $g[1] ) . '</p></div><div class="ppd-a-card ppd-a-rowlist">';
			foreach ( $rows as $r ) {
				echo '<a class="ppd-a-setrow" href="' . esc_url( $r[3] ) . '"><span class="ppd-a-setrow-ic">';
				self::e_icon( $r[0] );
				echo '</span><span class="ppd-a-setrow-copy"><strong>' . esc_html( $r[1] ) . '</strong><span>' . esc_html( $r[2] ) . '</span></span>';
				if ( $r[4] > 0 ) {
					echo '<span class="ppd-a-count">' . esc_html( number_format_i18n( $r[4] ) ) . '</span>';
				}
				self::e_icon( 'chev', 18 );
				echo '</a>';
			}
			echo '</div></section>';
		}
		self::close();
	}

	/** The "‹ Listings" link back to the hub, above an inner screen. */
	public static function crumb(): void {
		echo '<a class="ppd-a-backlink" href="' . esc_url( self::url( self::HUB ) ) . '">';
		self::e_icon( 'back', 16 );
		echo esc_html( (string) PPRealEstate_Profiles::current()['plural'] ) . '</a>';
	}

	public static function close(): void {
		if ( ! self::$opened ) {
			return;
		}
		echo '</div></div></div></div>';
	}

	/* ===== Small building blocks ===== */

	/** A coloured status pill. */
	public static function pill( string $label, string $tone ): string {
		return '<span class="ppd-a-pill ppd-a-pill--' . esc_attr( $tone ) . '">' . esc_html( $label ) . '</span>';
	}

	/** "AB" from a name, for the round initials in tables. */
	public static function initials( string $name ): string {
		$words = preg_split( '/\s+/', trim( wp_strip_all_tags( $name ) ) );
		$out   = '';
		foreach ( (array) $words as $w ) {
			if ( '' !== $w && preg_match( '/[\p{L}\p{N}]/u', $w, $m ) ) {
				$out .= mb_strtoupper( $m[0] );
			}
			if ( mb_strlen( $out ) >= 2 ) {
				break;
			}
		}
		return '' !== $out ? $out : '?';
	}

	/**
	 * A small line chart (inline SVG) for daily counts.
	 *
	 * @param array<int, int> $points
	 */
	public static function sparkline( array $points, string $tone, int $w = 220, int $h = 34 ): string {
		$n   = count( $points );
		$max = max( 1, max( $points ? $points : array( 0 ) ) );
		if ( $n < 2 ) {
			return '';
		}
		$xy = array();
		foreach ( array_values( $points ) as $i => $v ) {
			$xy[] = round( $i * ( $w / ( $n - 1 ) ), 1 ) . ',' . round( $h - 2 - ( $v / $max ) * ( $h - 6 ), 1 );
		}
		$line = implode( ' ', $xy );
		return '<svg class="ppd-a-spark ppd-a-tone-' . esc_attr( $tone ) . '" viewBox="0 0 ' . $w . ' ' . $h . '" preserveAspectRatio="none" aria-hidden="true" focusable="false"><polygon points="0,' . $h . ' ' . esc_attr( $line ) . ' ' . $w . ',' . $h . '" class="ppd-a-spark-fill"/><polyline points="' . esc_attr( $line ) . '" fill="none" stroke="currentColor" stroke-width="1.6"/></svg>';
	}

	/* ===== Counting ===== */

	/**
	 * Listings created per day, oldest first.
	 *
	 * @return array<int, int>
	 */
	public static function daily_listings( int $days, int $offset = 0 ): array {
		$ids = get_posts(
			array(
				'post_type'      => PPRealEstate_Post_Types::TYPE,
				'post_status'    => array( 'publish', 'pending', 'draft', 'future', 'private' ),
				'posts_per_page' => 2000,
				'fields'         => 'ids',
				'no_found_rows'  => true,
				'date_query'     => self::window( $days, $offset ),
			)
		);
		$dates = array();
		foreach ( $ids as $id ) {
			$dates[] = (int) get_post_time( 'U', true, (int) $id );
		}
		return self::bucket( $dates, $days, $offset );
	}

	/** @return array<int, int> */
	public static function daily_members( int $days, int $offset = 0 ): array {
		$q     = new WP_User_Query(
			array(
				'fields'     => array( 'user_registered' ),
				'number'     => 2000,
				'date_query' => self::window( $days, $offset, 'user_registered' ),
			)
		);
		$dates = array();
		foreach ( (array) $q->get_results() as $u ) {
			$dates[] = (int) strtotime( (string) $u->user_registered . ' UTC' );
		}
		return self::bucket( $dates, $days, $offset );
	}

	/** @return array<int, int> */
	public static function daily_reviews( int $days, int $offset = 0 ): array {
		$list  = get_comments(
			array(
				'type'       => PPRealEstate_Engage::REVIEW_TYPE,
				'status'     => 'all',
				'number'     => 2000,
				'date_query' => self::window( $days, $offset, 'comment_date_gmt' ),
			)
		);
		$dates = array();
		foreach ( (array) $list as $c ) {
			$dates[] = (int) strtotime( (string) $c->comment_date_gmt . ' UTC' );
		}
		return self::bucket( $dates, $days, $offset );
	}

	/** @return array<int, int> */
	public static function daily_reports( int $days, int $offset = 0 ): array {
		$list  = get_comments(
			array(
				'type'       => PPRealEstate_Engage::REPORT_TYPE,
				'status'     => 'all',
				'number'     => 2000,
				'date_query' => self::window( $days, $offset, 'comment_date_gmt' ),
			)
		);
		$dates = array();
		foreach ( (array) $list as $c ) {
			$dates[] = (int) strtotime( (string) $c->comment_date_gmt . ' UTC' );
		}
		return self::bucket( $dates, $days, $offset );
	}

	/** A date_query for the $days ending $offset days ago. @return array<int|string, mixed> */
	private static function window( int $days, int $offset, string $column = 'post_date_gmt' ): array {
		$end   = time() - $offset * DAY_IN_SECONDS;
		$start = $end - $days * DAY_IN_SECONDS;
		return array(
			array(
				'after'     => gmdate( 'Y-m-d H:i:s', $start ),
				'before'    => gmdate( 'Y-m-d H:i:s', $end ),
				'inclusive' => true,
				'column'    => $column,
			),
		);
	}

	/**
	 * @param array<int, int> $stamps
	 * @return array<int, int>
	 */
	private static function bucket( array $stamps, int $days, int $offset ): array {
		$end = time() - $offset * DAY_IN_SECONDS;
		$out = array_fill( 0, $days, 0 );
		foreach ( $stamps as $t ) {
			$ago = (int) floor( ( $end - $t ) / DAY_IN_SECONDS );
			if ( $ago >= 0 && $ago < $days ) {
				++$out[ $days - 1 - $ago ];
			}
		}
		return $out;
	}

	/* ===== Overview ===== */

	public function render_overview(): void {
		if ( ! current_user_can( 'edit_posts' ) ) {
			return;
		}
		$p    = PPRealEstate_Profiles::current();
		$many = mb_strtolower( (string) $p['plural'] );
		self::open( 'overview', __( 'Dashboard', 'premiumpress-real-estate' ), __( 'See what is new and what needs your attention.', 'premiumpress-real-estate' ) );

		$setup_box = current_user_can( 'manage_options' ) && ! get_user_meta( get_current_user_id(), self::SETUPX, true );
		if ( $setup_box ) {
			self::setup_box();
		}

		// Four stat cards: this 30 days against the 30 before.
		$cards = array(
			array( 'list', 'blue', (string) $p['plural'], self::daily_listings( 30 ), self::daily_listings( 30, 30 ), self::url( self::LISTINGS ), __( 'View all', 'premiumpress-real-estate' ), (int) wp_count_posts( PPRealEstate_Post_Types::TYPE )->publish ),
			array( 'users', 'green', __( 'Members', 'premiumpress-real-estate' ), self::daily_members( 30 ), self::daily_members( 30, 30 ), self::url( PPRealEstate_Admin_Reviews::MEMBERS ), __( 'View all', 'premiumpress-real-estate' ), (int) count_users()['total_users'] ),
			...( PPRealEstate_Engage::reviews_on() ? array( array( 'star', 'orange', __( 'Reviews', 'premiumpress-real-estate' ), self::daily_reviews( 30 ), self::daily_reviews( 30, 30 ), PPRealEstate_Admin_Reviews::url(), __( 'View all', 'premiumpress-real-estate' ), (int) get_comments( array( 'type' => PPRealEstate_Engage::REVIEW_TYPE, 'status' => 'approve', 'count' => true ) ) ) ) : array() ),
			array( 'flag', 'purple', __( 'Reports', 'premiumpress-real-estate' ), self::daily_reports( 30 ), self::daily_reports( 30, 30 ), self::url( PPRealEstate_Engage::REPORTS_PAGE ), __( 'View all', 'premiumpress-real-estate' ), PPRealEstate_Engage::open_reports() ),
		);
		echo '<div class="ppd-a-stats">';
		foreach ( $cards as $c ) {
			$now  = array_sum( $c[3] );
			$then = array_sum( $c[4] );
			if ( $then > 0 ) {
				$pct   = (int) round( ( $now - $then ) / $then * 100 );
				$delta = ( $pct > 0 ? '+' : '' ) . number_format_i18n( $pct ) . '%';
				$tone  = $pct >= 0 ? 'up' : 'down';
			} else {
				$delta = $now > 0 ? __( 'New', 'premiumpress-real-estate' ) : '';
				$tone  = 'up';
			}
			/* translators: %s: card name, e.g. Listings */
			echo '<div class="ppd-a-card ppd-a-stat"><div class="ppd-a-stat-head"><span class="ppd-a-stat-ic ppd-a-tone-' . esc_attr( $c[1] ) . '">';
			self::e_icon( $c[0], 18 );
			/* translators: %s: card name, e.g. Listings */
			echo '</span><span class="ppd-a-stat-name">' . esc_html( sprintf( __( 'New %s', 'premiumpress-real-estate' ), mb_strtolower( $c[2] ) ) ) . '</span>';
			if ( '' !== $delta ) {
				echo '<span class="ppd-a-delta ppd-a-delta--' . esc_attr( $tone ) . '">' . esc_html( $delta ) . '</span>';
			}
			echo '</div><div class="ppd-a-stat-num">' . esc_html( number_format_i18n( $now ) ) . '</div>';
			/* translators: %s: a number */
			echo '<div class="ppd-a-stat-vs">' . esc_html( sprintf( __( 'vs. %s in the previous period', 'premiumpress-real-estate' ), number_format_i18n( $then ) ) ) . '</div>';
			echo '<div class="ppd-a-stat-foot"><a href="' . esc_url( $c[5] ) . '">' . esc_html( $c[6] ) . ' (' . esc_html( number_format_i18n( $c[7] ) ) . ') ';
			self::e_icon( 'arrow', 14 );
			echo '</a><span>' . esc_html__( 'Last 30 days', 'premiumpress-real-estate' ) . '</span></div>';
			echo wp_kses( self::sparkline( $c[3], $c[1] ), self::svg_allowed() );
			echo '</div>';
		}
		echo '</div>';

		echo '<div class="ppd-a-grid">';
		echo '<div class="ppd-a-col-main">';
		self::recent_table();
		self::activity_chart();
		echo '</div><div class="ppd-a-col-side">';
		if ( ! $setup_box && current_user_can( 'manage_options' ) ) {
			self::setup_card();
		}
		self::moderation_card();
		self::status_card();
		if ( PPRealEstate_Engage::reviews_on() ) {
			self::recent_reviews_card();
		}
		echo '</div></div>';

		self::close();
	}

	private static function moderation_card(): void {
		$pending = (int) wp_count_posts( PPRealEstate_Post_Types::TYPE )->pending;
		$reviews = PPRealEstate_Engage::reviews_on() ? (int) get_comments( array( 'type' => PPRealEstate_Engage::REVIEW_TYPE, 'status' => 'hold', 'count' => true ) ) : 0;
		$reports = PPRealEstate_Engage::open_reports();
		$p       = PPRealEstate_Profiles::current();
		echo '<section class="ppd-a-card ppd-a-pad"><h2 class="ppd-a-h2">' . esc_html__( 'Needs moderation', 'premiumpress-real-estate' ) . '</h2>';
		if ( 0 === $pending + $reviews + $reports ) {
			echo '<div class="ppd-a-empty"><span class="ppd-a-empty-ic">';
			self::e_icon( 'checkc', 22 );
			echo '</span><strong>' . esc_html__( 'All caught up', 'premiumpress-real-estate' ) . '</strong><span>' . esc_html__( 'Nothing is waiting for review.', 'premiumpress-real-estate' ) . '</span></div>';
		} else {
			echo '<ul class="ppd-a-rows">';
			$rows = array(
				array( (string) $p['plural'], $pending, self::url( self::LISTINGS, array( 'status' => 'pending' ) ) ),
				...( PPRealEstate_Engage::reviews_on() ? array( array( __( 'Reviews', 'premiumpress-real-estate' ), $reviews, PPRealEstate_Admin_Reviews::url( array( 'status' => 'hold' ) ) ) ) : array() ),
				array( __( 'Reports', 'premiumpress-real-estate' ), $reports, self::url( PPRealEstate_Engage::REPORTS_PAGE ) ),
			);
			foreach ( $rows as $r ) {
				echo '<li><a href="' . esc_url( $r[2] ) . '"><span class="ppd-a-dot ppd-a-dot--' . ( $r[1] ? 'orange' : 'grey' ) . '"></span>' . esc_html( $r[0] ) . '<b>' . esc_html( number_format_i18n( $r[1] ) ) . '</b>';
				self::e_icon( 'chev', 14 );
				echo '</a></li>';
			}
			echo '</ul>';
		}
		echo '<a class="ppd-a-btn ppd-a-btn--primary ppd-a-btn--block" href="' . esc_url( self::url( self::LISTINGS, array( 'status' => 'pending' ) ) ) . '">' . esc_html__( 'Open moderation queue', 'premiumpress-real-estate' ) . ' ';
		self::e_icon( 'arrow', 16 );
		echo '</a></section>';
	}

	private static function status_card(): void {
		$c        = wp_count_posts( PPRealEstate_Post_Types::TYPE );
		$expiring = 0;
		if ( PPRealEstate_Lifecycle::duration() > 0 ) {
			$expiring = count(
				get_posts(
					array(
						'post_type'      => PPRealEstate_Post_Types::TYPE,
						'post_status'    => 'publish',
						'posts_per_page' => 1000,
						'fields'         => 'ids',
						'no_found_rows'  => true,
						'meta_query'     => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- small admin count, cached by WordPress.
							array(
								'key'     => PPRealEstate_Lifecycle::EXPIRES_META,
								'value'   => array( time(), time() + 30 * DAY_IN_SECONDS ),
								'compare' => 'BETWEEN',
								'type'    => 'NUMERIC',
							),
						),
					)
				)
			);
		}
		$rows = array(
			array( 'green', __( 'Published', 'premiumpress-real-estate' ), (int) $c->publish, 'publish' ),
			array( 'orange', __( 'Awaiting review', 'premiumpress-real-estate' ), (int) $c->pending, 'pending' ),
			array( 'grey', __( 'Drafts', 'premiumpress-real-estate' ), (int) $c->draft, 'draft' ),
			array( 'ring', __( 'Expiring within 30 days', 'premiumpress-real-estate' ), $expiring, 'publish' ),
		);
		echo '<section class="ppd-a-card ppd-a-pad"><h2 class="ppd-a-h2">' . esc_html( sprintf( /* translators: %s: singular item name, capitalised, e.g. Listing */ __( '%s status', 'premiumpress-real-estate' ), PPRealEstate_Profiles::one( true ) ) ) . '</h2><ul class="ppd-a-rows">';
		foreach ( $rows as $r ) {
			echo '<li><a href="' . esc_url( self::url( self::LISTINGS, array( 'status' => $r[3] ) ) ) . '"><span class="ppd-a-dot ppd-a-dot--' . esc_attr( $r[0] ) . '"></span>' . esc_html( $r[1] ) . '<b>' . esc_html( number_format_i18n( $r[2] ) ) . '</b>';
			self::e_icon( 'chev', 14 );
			echo '</a></li>';
		}
		echo '</ul></section>';
	}

	private static function recent_reviews_card(): void {
		$list = get_comments(
			array(
				'type'   => PPRealEstate_Engage::REVIEW_TYPE,
				'status' => 'all',
				'number' => 5,
			)
		);
		echo '<section class="ppd-a-card ppd-a-pad"><div class="ppd-a-cardhead"><h2 class="ppd-a-h2">' . esc_html__( 'Recent reviews', 'premiumpress-real-estate' ) . '</h2><a href="' . esc_url( PPRealEstate_Admin_Reviews::url() ) . '">' . esc_html__( 'View reviews', 'premiumpress-real-estate' ) . ' ';
		self::e_icon( 'arrow', 14 );
		echo '</a></div>';
		if ( ! $list ) {
			echo '<p class="ppd-a-muted">' . esc_html__( 'No reviews yet. They appear here as visitors leave them.', 'premiumpress-real-estate' ) . '</p></section>';
			return;
		}
		echo '<ul class="ppd-a-feed">';
		foreach ( $list as $c ) {
			$rating = (int) get_comment_meta( (int) $c->comment_ID, 'rating', true );
			$ok     = '1' === (string) $c->comment_approved;
			echo '<li><span class="ppd-a-date"><b>' . esc_html( mysql2date( 'd', $c->comment_date ) ) . '</b>' . esc_html( mb_strtoupper( (string) mysql2date( 'M', $c->comment_date ) ) ) . '</span><span class="ppd-a-feed-main"><strong>' . esc_html( (string) $c->comment_author ) . '</strong><span>' . esc_html( get_the_title( (int) $c->comment_post_ID ) ) . '</span></span><span class="ppd-a-feed-end"><span class="ppd-a-stars" aria-label="' . esc_attr( sprintf( /* translators: %d: rating 1 to 5 */ __( '%d out of 5', 'premiumpress-real-estate' ), $rating ) ) . '">' . esc_html( str_repeat( '★', max( 0, min( 5, $rating ) ) ) ) . '</span>';
			echo wp_kses_post( self::pill( $ok ? __( 'Live', 'premiumpress-real-estate' ) : __( 'Waiting', 'premiumpress-real-estate' ), $ok ? 'green' : 'orange' ) );
			echo '</span></li>';
		}
		echo '</ul></section>';
	}

	/**
	 * "New & updated content": listings, reviews and members from the last 90 days.
	 */
	private static function recent_table(): void {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- display filters only.
		$tab  = isset( $_GET['feed'] ) ? sanitize_key( wp_unslash( $_GET['feed'] ) ) : 'all';
		$page = isset( $_GET['fp'] ) ? max( 1, absint( $_GET['fp'] ) ) : 1;
		// phpcs:enable
		$since = gmdate( 'Y-m-d H:i:s', time() - 90 * DAY_IN_SECONDS );
		$p     = PPRealEstate_Profiles::current();
		$rows  = array();

		foreach ( get_posts(
			array(
				'post_type'      => PPRealEstate_Post_Types::TYPE,
				'post_status'    => array( 'publish', 'pending', 'draft' ),
				'posts_per_page' => 200,
				'orderby'        => 'modified',
				'no_found_rows'  => true,
				'date_query'     => array( array( 'after' => $since, 'column' => 'post_modified_gmt' ) ),
			)
		) as $post ) {
			$new    = abs( strtotime( $post->post_modified_gmt ) - strtotime( $post->post_date_gmt ) ) < HOUR_IN_SECONDS;
			$status = array(
				'publish' => array( __( 'Live', 'premiumpress-real-estate' ), 'green' ),
				'pending' => array( __( 'Waiting', 'premiumpress-real-estate' ), 'orange' ),
				'draft'   => array( __( 'Draft', 'premiumpress-real-estate' ), 'grey' ),
			);
			$rows[] = array(
				'kind'   => 'listings',
				'time'   => (int) strtotime( $post->post_modified_gmt . ' UTC' ),
				'title'  => get_the_title( $post ),
				/* translators: %s: author name */
				'sub'    => sprintf( __( 'by %s', 'premiumpress-real-estate' ), (string) get_the_author_meta( 'display_name', (int) $post->post_author ) ),
				/* translators: %s: singular item name, e.g. Listing */
				'what'   => $new ? sprintf( __( 'New %s', 'premiumpress-real-estate' ), mb_strtolower( (string) $p['singular'] ) ) : sprintf( __( '%s updated', 'premiumpress-real-estate' ), (string) $p['singular'] ),
				'status' => isset( $status[ $post->post_status ] ) ? $status[ $post->post_status ] : array( $post->post_status, 'grey' ),
				'link'   => array( __( 'Edit', 'premiumpress-real-estate' ), (string) get_edit_post_link( $post->ID, 'raw' ) ),
			);
		}
		foreach ( get_comments(
			array(
				'type'       => PPRealEstate_Engage::REVIEW_TYPE,
				'status'     => 'all',
				'number'     => 200,
				'date_query' => array( array( 'after' => $since, 'column' => 'comment_date_gmt' ) ),
			)
		) as $c ) {
			$ok     = '1' === (string) $c->comment_approved;
			$rows[] = array(
				'kind'   => 'reviews',
				'time'   => (int) strtotime( $c->comment_date_gmt . ' UTC' ),
				'title'  => (string) $c->comment_author,
				/* translators: %s: listing title */
				'sub'    => sprintf( __( 'on %s', 'premiumpress-real-estate' ), get_the_title( (int) $c->comment_post_ID ) ),
				'what'   => __( 'New review', 'premiumpress-real-estate' ),
				'status' => $ok ? array( __( 'Live', 'premiumpress-real-estate' ), 'green' ) : array( __( 'Waiting', 'premiumpress-real-estate' ), 'orange' ),
				'link'   => array( __( 'Review', 'premiumpress-real-estate' ), PPRealEstate_Admin_Reviews::edit_url( (int) $c->comment_ID ) ),
			);
		}
		$users = new WP_User_Query(
			array(
				'number'     => 200,
				'orderby'    => 'registered',
				'order'      => 'DESC',
				'date_query' => array( array( 'after' => $since, 'column' => 'user_registered' ) ),
			)
		);
		foreach ( (array) $users->get_results() as $u ) {
			$rows[] = array(
				'kind'   => 'members',
				'time'   => (int) strtotime( $u->user_registered . ' UTC' ),
				'title'  => (string) $u->display_name,
				'sub'    => __( 'Member account', 'premiumpress-real-estate' ),
				'what'   => __( 'New member registered', 'premiumpress-real-estate' ),
				'status' => array( __( 'Registered', 'premiumpress-real-estate' ), 'blue' ),
				'link'   => current_user_can( 'list_users' ) ? array( __( 'View account', 'premiumpress-real-estate' ), self::url( PPRealEstate_Admin_Reviews::MEMBERS, array( 's' => (string) $u->user_login ) ) ) : array( '', '' ),
			);
		}
		usort(
			$rows,
			static function ( $a, $b ) {
				return $b['time'] <=> $a['time'];
			}
		);
		$counts = array(
			'all'      => count( $rows ),
			'listings' => 0,
			'reviews'  => 0,
			'members'  => 0,
		);
		foreach ( $rows as $r ) {
			++$counts[ $r['kind'] ];
		}
		if ( ! isset( $counts[ $tab ] ) ) {
			$tab = 'all';
		}
		$shown = 'all' === $tab ? $rows : array_values(
			array_filter(
				$rows,
				static function ( $r ) use ( $tab ) {
					return $r['kind'] === $tab;
				}
			)
		);
		$per   = 6;
		$pages = max( 1, (int) ceil( count( $shown ) / $per ) );
		$page  = min( $page, $pages );
		$slice = array_slice( $shown, ( $page - 1 ) * $per, $per );

		echo '<section class="ppd-a-card ppd-a-pad" id="ppd-recent"><div class="ppd-a-cardhead"><div><h2 class="ppd-a-h2">' . esc_html__( 'New & updated content', 'premiumpress-real-estate' ) . '</h2><p class="ppd-a-muted">' . esc_html__( 'Everything that changed in the last 90 days, newest first. Open any row to see it.', 'premiumpress-real-estate' ) . '</p></div>';
		echo '<a href="' . esc_url( self::url( self::LISTINGS, array( 'status' => 'pending' ) ) ) . '">' . esc_html__( 'View all waiting', 'premiumpress-real-estate' ) . ' ';
		self::e_icon( 'arrow', 14 );
		echo '</a></div><nav class="ppd-a-tabs">';
		$labels = array(
			'all'      => __( 'All updates', 'premiumpress-real-estate' ),
			'listings' => (string) $p['plural'],
			'reviews'  => __( 'Reviews', 'premiumpress-real-estate' ),
			'members'  => __( 'Members', 'premiumpress-real-estate' ),
		);
		if ( ! PPRealEstate_Engage::reviews_on() ) {
			unset( $labels['reviews'] );
		}
		foreach ( $labels as $k => $label ) {
			echo '<a class="ppd-a-tab' . ( $k === $tab ? ' is-active' : '' ) . '" href="' . esc_url( self::url( self::OVERVIEW, array( 'feed' => $k ) ) . '#ppd-recent' ) . '">' . esc_html( $label ) . ' <span class="ppd-a-tabcount">' . esc_html( number_format_i18n( $counts[ $k ] ) ) . '</span></a>';
		}
		echo '</nav>';
		if ( ! $slice ) {
			echo '<p class="ppd-a-muted ppd-a-padtop">' . esc_html__( 'Nothing has changed in the last 90 days.', 'premiumpress-real-estate' ) . '</p></section>';
			return;
		}
		echo '<div class="ppd-a-tablewrap"><table class="ppd-a-table"><thead><tr><th>' . esc_html__( 'Content', 'premiumpress-real-estate' ) . '</th><th>' . esc_html__( 'What changed', 'premiumpress-real-estate' ) . '</th><th>' . esc_html__( 'Added', 'premiumpress-real-estate' ) . '</th><th>' . esc_html__( 'Status', 'premiumpress-real-estate' ) . '</th><th>' . esc_html__( 'Action', 'premiumpress-real-estate' ) . '</th></tr></thead><tbody>';
		foreach ( $slice as $r ) {
			/* translators: %s: time span, e.g. 3 days */
			$ago = sprintf( __( '%s ago', 'premiumpress-real-estate' ), human_time_diff( $r['time'] ) );
			echo '<tr><td><div class="ppd-a-who"><span class="ppd-a-av">' . esc_html( self::initials( $r['title'] ) ) . '</span><span><strong>' . esc_html( $r['title'] ) . '</strong><small>' . esc_html( $r['sub'] ) . '</small></span></div></td>';
			echo '<td>' . esc_html( $r['what'] ) . '</td><td class="ppd-a-nowrap">' . esc_html( $ago ) . '</td><td>' . wp_kses_post( self::pill( $r['status'][0], $r['status'][1] ) ) . '</td><td>';
			if ( '' !== $r['link'][1] ) {
				echo '<a class="ppd-a-rowlink" href="' . esc_url( $r['link'][1] ) . '">' . esc_html( $r['link'][0] ) . ' ';
				self::e_icon( 'arrow', 14 );
				echo '</a>';
			}
			echo '</td></tr>';
		}
		echo '</tbody></table></div>';
		self::pager( $page, $pages, count( $shown ), $per, static function ( int $n ) use ( $tab ): string {
			return self::url( self::OVERVIEW, array( 'feed' => $tab, 'fp' => $n ) ) . '#ppd-recent';
		} );
		echo '</section>';
	}

	/**
	 * "Showing 1–6 of 20" and page buttons.
	 *
	 * @param callable $url Page number => address.
	 */
	public static function pager( int $page, int $pages, int $total, int $per, callable $url ): void {
		$from = $total ? ( $page - 1 ) * $per + 1 : 0;
		$to   = min( $total, $page * $per );
		echo '<div class="ppd-a-pager"><span>';
		/* translators: 1: first row number, 2: last row number, 3: total */
		echo esc_html( sprintf( __( 'Showing %1$s–%2$s of %3$s', 'premiumpress-real-estate' ), number_format_i18n( $from ), number_format_i18n( $to ), number_format_i18n( $total ) ) );
		echo '</span>';
		if ( $pages > 1 ) {
			echo '<span class="ppd-a-pages">';
			if ( $page > 1 ) {
				echo '<a class="ppd-a-pagebtn" href="' . esc_url( $url( $page - 1 ) ) . '">' . esc_html__( 'Previous', 'premiumpress-real-estate' ) . '</a>';
			}
			$show = array_unique( array( 1, max( 1, $page - 1 ), $page, min( $pages, $page + 1 ), $pages ) );
			sort( $show );
			$last = 0;
			foreach ( $show as $n ) {
				if ( $n - $last > 1 ) {
					echo '<span class="ppd-a-gap">…</span>';
				}
				echo '<a class="ppd-a-pagebtn' . ( $n === $page ? ' is-current' : '' ) . '" href="' . esc_url( $url( $n ) ) . '"' . ( $n === $page ? ' aria-current="page"' : '' ) . '>' . esc_html( number_format_i18n( $n ) ) . '</a>';
				$last = $n;
			}
			if ( $page < $pages ) {
				echo '<a class="ppd-a-pagebtn" href="' . esc_url( $url( $page + 1 ) ) . '">' . esc_html__( 'Next', 'premiumpress-real-estate' ) . '</a>';
			}
			echo '</span>';
		}
		echo '</div>';
	}

	/** Daily totals across the site, 7 or 30 days. */
	private static function activity_chart(): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display range only.
		$days   = isset( $_GET['range'] ) && '7' === $_GET['range'] ? 7 : 30;
		$p      = PPRealEstate_Profiles::current();
		$series = array(
			array( 'blue', (string) $p['plural'], self::daily_listings( $days ) ),
			array( 'green', __( 'Members', 'premiumpress-real-estate' ), self::daily_members( $days ) ),
			...( PPRealEstate_Engage::reviews_on() ? array( array( 'orange', __( 'Reviews', 'premiumpress-real-estate' ), self::daily_reviews( $days ) ) ) : array() ),
		);
		$max = 1;
		foreach ( $series as $s ) {
			$max = max( $max, max( $s[2] ) );
		}
		$top = (int) ( ceil( $max / 4 ) * 4 );
		$top = max( 4, $top );
		$w   = 640;
		$h   = 220;
		$pad = 34;

		echo '<section class="ppd-a-card ppd-a-pad" id="ppd-activity"><div class="ppd-a-cardhead"><div><h2 class="ppd-a-h2">' . esc_html__( 'Website activity', 'premiumpress-real-estate' ) . '</h2><p class="ppd-a-muted">' . esc_html__( 'Daily totals across your site', 'premiumpress-real-estate' ) . '</p></div><nav class="ppd-a-tabs ppd-a-tabs--small">';
		foreach ( array( 7, 30 ) as $d ) {
			/* translators: %d: number of days */
			echo '<a class="ppd-a-tab' . ( $d === $days ? ' is-active' : '' ) . '" href="' . esc_url( self::url( self::OVERVIEW, array( 'range' => $d ) ) . '#ppd-activity' ) . '">' . esc_html( sprintf( __( '%d days', 'premiumpress-real-estate' ), $d ) ) . '</a>';
		}
		echo '</nav></div><div class="ppd-a-legend">';
		foreach ( $series as $s ) {
			echo '<span class="ppd-a-legend-item"><span class="ppd-a-dot ppd-a-dot--' . esc_attr( $s[0] ) . '"></span><b>' . esc_html( number_format_i18n( array_sum( $s[2] ) ) ) . '</b> ' . esc_html( sprintf( /* translators: %s: series name */ __( 'New %s', 'premiumpress-real-estate' ), mb_strtolower( $s[1] ) ) ) . '</span>';
		}
		echo '</div>';

		$svg = '<svg class="ppd-a-chart" viewBox="0 0 ' . $w . ' ' . $h . '" role="img" aria-label="' . esc_attr__( 'Daily activity chart', 'premiumpress-real-estate' ) . '">';
		for ( $i = 0; $i <= 4; $i++ ) {
			$y    = $pad / 2 + ( $h - $pad * 1.5 ) * ( 1 - $i / 4 );
			$svg .= '<line x1="' . $pad . '" y1="' . round( $y, 1 ) . '" x2="' . $w . '" y2="' . round( $y, 1 ) . '" class="ppd-a-gridline"/><text x="' . ( $pad - 8 ) . '" y="' . round( $y + 4, 1 ) . '" text-anchor="end" font-size="10" class="ppd-a-axis">' . (int) round( $top * $i / 4 ) . '</text>';
		}
		foreach ( $series as $s ) {
			$pts = array();
			foreach ( $s[2] as $i => $v ) {
				$x     = $pad + ( $w - $pad ) * ( $days > 1 ? $i / ( $days - 1 ) : 0 );
				$y     = $pad / 2 + ( $h - $pad * 1.5 ) * ( 1 - $v / $top );
				$pts[] = round( $x, 1 ) . ',' . round( $y, 1 );
			}
			$svg .= '<polyline points="' . implode( ' ', $pts ) . '" fill="none" stroke-width="2" class="ppd-a-line ppd-a-tone-' . esc_attr( $s[0] ) . '" stroke="currentColor"/>';
		}
		$labels = array( 0, (int) floor( ( $days - 1 ) / 2 ), $days - 1 );
		foreach ( $labels as $j => $i ) {
			$x      = $pad + ( $w - $pad ) * ( $days > 1 ? $i / ( $days - 1 ) : 0 );
			$anchor = 0 === $j ? 'start' : ( 2 === $j ? 'end' : 'middle' );
			$svg   .= '<text x="' . round( $x, 1 ) . '" y="' . ( $h - 4 ) . '" text-anchor="' . $anchor . '" font-size="10" class="ppd-a-axis">' . esc_html( wp_date( 'M j', time() - ( $days - 1 - $i ) * DAY_IN_SECONDS ) ) . '</text>';
		}
		$svg .= '</svg>';
		echo wp_kses( $svg, self::svg_allowed() );
		echo '</section>';
	}

	/** The setup wizard's steps, as short names (for the big box). */
	private static function setup_names(): array {
		$p = PPRealEstate_Profiles::current();
		$n = array();
		if ( PPRealEstate_Wizard::niches() ) {
			$n[] = __( 'What it is about', 'premiumpress-real-estate' );
		}
		if ( PPRealEstate_Profiles::has_section( 'location' ) ) {
			$n[] = __( 'Where', 'premiumpress-real-estate' );
		}
		/* translators: %s: plural item name, lowercase */
		return array_merge( $n, array( __( 'Basics', 'premiumpress-real-estate' ), sprintf( __( 'Sample %s', 'premiumpress-real-estate' ), mb_strtolower( (string) $p['plural'] ) ), __( 'Homepage', 'premiumpress-real-estate' ), __( 'Design', 'premiumpress-real-estate' ) ) );
	}

	/** The big setup box at the top of the Overview, until this user closes it. */
	private static function setup_box(): void {
		$done  = (bool) get_option( PPRealEstate_Wizard::DONE );
		$close = wp_nonce_url( admin_url( 'admin-post.php?action=' . self::A_SETUPX ), self::A_SETUPX );
		echo '<section class="ppd-a-cta" aria-labelledby="ppd-a-cta-h"><div class="ppd-a-cta-copy">';
		echo '<span class="ppd-a-cta-kicker">';
		self::e_icon( 'sparkle', 16 );
		echo esc_html__( 'Setup wizard', 'premiumpress-real-estate' ) . '</span>';
		echo '<h2 id="ppd-a-cta-h">' . esc_html( $done ? sprintf( /* translators: %s: what the site is, e.g. directory, job board */ __( 'Change how your %s is set up', 'premiumpress-real-estate' ), PPRealEstate_Profiles::noun() ) : sprintf( /* translators: %s: what the site is, e.g. directory, job board */ __( 'Set up your %s in a few minutes', 'premiumpress-real-estate' ), PPRealEstate_Profiles::noun() ) ) . '</h2>';
		echo '<p>' . esc_html( $done ? __( 'Run the setup again any time to change what it is about, the town, the homepage or the design.', 'premiumpress-real-estate' ) : sprintf( /* translators: %s: what the site is, e.g. directory, job board */ __( 'Answer a few plain questions and your %s is ready for visitors. Nothing is sent anywhere, and you can change every answer later.', 'premiumpress-real-estate' ), PPRealEstate_Profiles::noun() ) ) . '</p>';
		echo '<ol class="ppd-a-cta-steps">';
		foreach ( self::setup_names() as $i => $name ) {
			echo '<li><b>' . esc_html( (string) ( $i + 1 ) ) . '</b>' . esc_html( $name ) . '</li>';
		}
		echo '</ol><a class="ppd-a-cta-btn" href="' . esc_url( PPRealEstate_Wizard::url() ) . '">' . esc_html( $done ? __( 'Open the setup wizard', 'premiumpress-real-estate' ) : __( 'Start the setup wizard', 'premiumpress-real-estate' ) ) . ' ';
		self::e_icon( 'arrow', 18 );
		echo '</a></div>';
		echo '<a class="ppd-a-cta-x" href="' . esc_url( $close ) . '" aria-label="' . esc_attr__( 'Close (setup moves to the right-hand column)', 'premiumpress-real-estate' ) . '" title="' . esc_attr__( 'Close (setup moves to the right-hand column)', 'premiumpress-real-estate' ) . '">';
		self::e_icon( 'close', 18 );
		echo '</a></section>';
	}

	/** Once the big box is closed: a smaller setup card at the top of the right-hand column. */
	private static function setup_card(): void {
		$done = (bool) get_option( PPRealEstate_Wizard::DONE );
		echo '<section class="ppd-a-card ppd-a-pad ppd-a-setupcard"><div class="ppd-a-setupcard-head"><span class="ppd-a-setupcard-ic">';
		self::e_icon( 'sparkle', 20 );
		echo '</span><h2>' . esc_html__( 'Setup wizard', 'premiumpress-real-estate' ) . '</h2></div>';
		echo '<p>' . esc_html( $done ? sprintf( /* translators: %s: what the site is, e.g. directory, job board */ __( 'Change what your %s is about, the town, the homepage or the design.', 'premiumpress-real-estate' ), PPRealEstate_Profiles::noun() ) : sprintf( /* translators: %s: what the site is, e.g. directory, job board */ __( 'A few plain questions and your %s is ready for visitors.', 'premiumpress-real-estate' ), PPRealEstate_Profiles::noun() ) ) . '</p>';
		echo '<a class="ppd-a-btn ppd-a-btn--primary ppd-a-btn--block" href="' . esc_url( PPRealEstate_Wizard::url() ) . '">' . esc_html( $done ? __( 'Open the setup wizard', 'premiumpress-real-estate' ) : __( 'Start the setup wizard', 'premiumpress-real-estate' ) ) . '</a></section>';
	}
}
