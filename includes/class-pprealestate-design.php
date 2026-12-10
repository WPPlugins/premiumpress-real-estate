<?php
/**
 * Design: how the directory pages look on the front end.
 *
 * Two choices, picked by clicking a picture card (in setup and on the Design
 * page): "WordPress style" keeps the active theme's fonts and colours (the
 * default, as before), and "Built-in design" gives the directory pages the
 * PremiumPress Directory theme's look. Only the plugin's own pages change; the
 * site's header, footer, blog and other pages are left to the WordPress theme.
 *
 * @package PremiumPress
 */

defined( 'ABSPATH' ) || exit;

final class PPRealEstate_Design {

	const OPTION = 'pprealestate_design';
	const PAGE   = 'pprealestate-design';
	const ACTION = 'pprealestate_design_save';
	const A_ID   = 'pprealestate_design_identity';
	const A_CSS  = 'pprealestate_design_css';

	public function register(): void {
		add_action( 'wp_enqueue_scripts', array( $this, 'enqueue' ), 20 );
		add_action( 'wp_enqueue_scripts', array( $this, 'brand_styles' ), 30 );
		add_filter( 'body_class', array( $this, 'body_class' ) );
		if ( is_admin() ) {
			add_action( 'admin_menu', array( $this, 'menu' ), 20 );
			add_action( 'admin_post_' . self::ACTION, array( $this, 'save' ) );
			add_action( 'admin_post_' . self::A_ID, array( $this, 'save_identity' ) );
			add_action( 'admin_post_' . self::A_CSS, array( $this, 'save_css' ) );
			add_action( 'admin_enqueue_scripts', array( $this, 'media' ) );
		}
	}

	/** "builtin" or "wordpress" (the default, so existing sites look exactly as before). */
	public static function current(): string {
		return 'builtin' === get_option( self::OPTION, 'wordpress' ) ? 'builtin' : 'wordpress';
	}

	const BRAND = 'pprealestate_brand';

	/** Bundled fonts only (nothing loads from outside). '' = keep the design's own. */
	public static function fonts(): array {
		return array(
			''        => __( 'Design default', 'premiumpress-real-estate' ),
			'jakarta' => 'Plus Jakarta Sans',
			'inter'   => 'Inter',
			'system'  => __( 'System font (Segoe UI, San Francisco, Roboto)', 'premiumpress-real-estate' ),
			'serif'   => __( 'Serif (Georgia)', 'premiumpress-real-estate' ),
		);
	}

	/** Font stacks for each choice. */
	private static function font_stack( string $key ): string {
		$stacks = array(
			'jakarta' => '"PPD Jakarta", "Plus Jakarta Sans", system-ui, sans-serif',
			'inter'   => '"PPD Inter", Inter, system-ui, sans-serif',
			'system'  => 'system-ui, -apple-system, "Segoe UI", Roboto, "Helvetica Neue", Arial, sans-serif',
			'serif'   => 'Georgia, "Times New Roman", serif',
		);
		return $stacks[ $key ] ?? '';
	}

	/**
	 * Brand: how the logo shows, its size, colours and fonts. Colour and font
	 * values left empty mean "the design's own", so nothing changes until set.
	 *
	 * @return array{logo_mode:string, logo_size:int, primary:string, secondary:string, background:string, cards:string, head_font:string, body_font:string}
	 */
	public static function brand(): array {
		$b = get_option( self::BRAND, array() );
		$b = is_array( $b ) ? $b : array();
		return array(
			'logo_mode'  => in_array( $b['logo_mode'] ?? '', array( 'text', 'image', 'both' ), true ) ? $b['logo_mode'] : 'text',
			'logo_size'  => max( 50, min( 200, (int) ( $b['logo_size'] ?? 100 ) ) ),
			'primary'    => (string) ( sanitize_hex_color( $b['primary'] ?? '' ) ?? '' ),
			'secondary'  => (string) ( sanitize_hex_color( $b['secondary'] ?? '' ) ?? '' ),
			'background' => (string) ( sanitize_hex_color( $b['background'] ?? '' ) ?? '' ),
			'cards'      => (string) ( sanitize_hex_color( $b['cards'] ?? '' ) ?? '' ),
			'head_font'  => array_key_exists( (string) ( $b['head_font'] ?? '' ), self::fonts() ) ? (string) ( $b['head_font'] ?? '' ) : '',
			'body_font'  => array_key_exists( (string) ( $b['body_font'] ?? '' ), self::fonts() ) ? (string) ( $b['body_font'] ?? '' ) : '',
		);
	}

	/** What each colour falls back to in the current design (shown in the boxes and the preview). */
	public static function brand_defaults(): array {
		return self::is_builtin()
			? array( 'primary' => '#0d9488', 'secondary' => '#0f766e', 'background' => '#ffffff', 'cards' => '#f8fafc' )
			: array( 'primary' => '#1e1e1e', 'secondary' => '#1e1e1e', 'background' => '#ffffff', 'cards' => '#f5f5f5' );
	}

	/** CSS for the brand choices: logo (site-wide), colours and fonts (directory pages only). */
	public static function brand_css(): string {
		$b   = self::brand();
		$css = '';
		if ( 100 !== $b['logo_size'] ) {
			$css .= '.wp-block-site-logo img,img.custom-logo{width:' . round( 120 * $b['logo_size'] / 100 ) . 'px!important;max-width:100%;height:auto}';
		}
		if ( 'image' === $b['logo_mode'] && ( get_theme_mod( 'custom_logo' ) || get_option( 'site_logo' ) ) ) {
			$css .= '.wp-block-site-title,.site-title,.site-branding .site-title{position:absolute!important;width:1px;height:1px;overflow:hidden;clip:rect(1px,1px,1px,1px);white-space:nowrap}';
		}
		$vars = '';
		if ( '' !== $b['primary'] ) {
			$vars .= '--ppd-accent:' . $b['primary'] . ';';
			$css  .= 'body .ppd .ppd-button:not(.ppd-button--ghost){background:' . $b['primary'] . ';border-color:' . $b['primary'] . ';color:#fff}body .ppd a:not(.ppd-button){color:' . $b['primary'] . '}';
		}
		if ( '' !== $b['secondary'] ) {
			$vars .= '--ppd-accent-dark:' . $b['secondary'] . ';';
			$css  .= 'body .ppd .ppd-button:not(.ppd-button--ghost):hover{background:' . $b['secondary'] . ';border-color:' . $b['secondary'] . '}';
		}
		if ( '' !== $b['background'] ) {
			$css .= 'body .ppd.ppd-search,body .ppd.ppd-single,body .ppd.ppd-submit{background:' . $b['background'] . '}';
		}
		if ( '' !== $b['cards'] ) {
			$css .= 'body .ppd .ppd-card,body .ppd .ppd-sec__box,body .ppd .ppd-fact,body .ppd .ppd-sidecard,body .ppd .ppd-search__form,body .ppd .ppd-form__group{background:' . $b['cards'] . '}';
		}
		if ( '' !== $b['head_font'] ) {
			$css .= 'body .ppd h1,body .ppd h2,body .ppd h3,body .ppd .ppd-card__title,body .ppd .ppd-single__title{font-family:' . self::font_stack( $b['head_font'] ) . '}';
		}
		if ( '' !== $b['body_font'] ) {
			$css .= 'body .ppd{font-family:' . self::font_stack( $b['body_font'] ) . '}';
		}
		if ( '' !== $vars ) {
			$css = 'body .ppd{' . $vars . '}' . $css;
		}
		$fonts = array( $b['head_font'], $b['body_font'] );
		$face  = '';
		$url   = PPREALESTATE_URL . 'assets/fonts/';
		if ( in_array( 'jakarta', $fonts, true ) ) {
			foreach ( array( 700, 800 ) as $w ) {
				$face .= '@font-face{font-family:"PPD Jakarta";src:url("' . esc_url_raw( $url . 'plus-jakarta-sans-' . $w . '.woff2' ) . '") format("woff2");font-weight:' . $w . ';font-display:swap}';
			}
		}
		if ( in_array( 'inter', $fonts, true ) ) {
			foreach ( array( 400, 600, 700 ) as $w ) {
				$face .= '@font-face{font-family:"PPD Inter";src:url("' . esc_url_raw( $url . 'inter-' . $w . '.woff2' ) . '") format("woff2");font-weight:' . $w . ';font-display:swap}';
			}
		}
		return $face . $css;
	}

	/** Print the brand CSS on the front end (only when something has been set). */
	public function brand_styles(): void {
		$css = self::brand_css();
		if ( '' === $css ) {
			return;
		}
		wp_register_style( 'pprealestate-brand', false, array(), PPREALESTATE_VERSION );
		wp_enqueue_style( 'pprealestate-brand' );
		wp_add_inline_style( 'pprealestate-brand', $css );
	}

	public static function is_builtin(): bool {
		return 'builtin' === self::current();
	}

	public static function set( string $key ): void {
		update_option( self::OPTION, 'builtin' === $key ? 'builtin' : 'wordpress' );
	}

	public static function url( array $args = array() ): string {
		return PPRealEstate_Admin_UI::url( self::PAGE, $args );
	}

	/** The built-in look loads after the shared front-end styles, only when chosen. */
	public function enqueue(): void {
		if ( ! self::is_builtin() ) {
			return;
		}
		wp_enqueue_style( 'pprealestate-builtin', PPREALESTATE_URL . 'assets/css/frontend-builtin.css', array( 'pprealestate-frontend' ), PPREALESTATE_VERSION );
		// The shared stylesheet is otherwise only added when a directory block renders.
		wp_enqueue_style( 'pprealestate-frontend' );
	}

	/**
	 * @param array<int, string> $classes
	 * @return array<int, string>
	 */
	public function body_class( $classes ): array {
		$classes = (array) $classes;
		if ( self::is_builtin() ) {
			$classes[] = 'ppd-builtin';
		}
		return $classes;
	}

	public function menu(): void {
		add_submenu_page( PPRealEstate_Admin_UI::parent(), __( 'Design', 'premiumpress-real-estate' ), __( 'Design', 'premiumpress-real-estate' ), 'manage_options', self::PAGE, array( $this, 'render' ), 6 );
	}

	public function save(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to do that.', 'premiumpress-real-estate' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( self::ACTION );
		self::set( isset( $_POST['design'] ) ? sanitize_key( wp_unslash( $_POST['design'] ) ) : '' );
		wp_safe_redirect( self::url( array( 'view' => 'designs', 'ppd_msg' => 'saved' ) ) );
		exit;
	}

	/**
	 * The Directory theme's own designs, shown as "comes with the theme" cards.
	 * Pictures are bundled small (assets/designs), so nothing loads from outside.
	 *
	 * @return array<string, array{0:string, 1:string}> key => [name, group]
	 */
	public static function theme_designs(): array {
		return (array) require PPREALESTATE_DIR . 'includes/design-data.php';
	}

	/** Where each WordPress tool lives: the Site Editor on block themes, the Customizer otherwise. */
	private static function wp_tool( string $what ): string {
		$block = wp_is_block_theme();
		switch ( $what ) {
			case 'brand':
				return $block ? admin_url( 'site-editor.php?p=%2Fstyles' ) : admin_url( 'customize.php?autofocus[section]=title_tagline' );
			case 'header':
				return $block ? admin_url( 'site-editor.php?p=%2Fpattern' ) : admin_url( 'customize.php' );
			case 'css':
				return $block ? admin_url( 'site-editor.php?p=%2Fstyles&section=%2Fcss' ) : admin_url( 'customize.php?autofocus[section]=custom_css' );
		}
		return admin_url( 'edit.php?post_type=page' );
	}

	/** The Design page: the overview rows, or (view=designs) the ready-made designs. */
	public function render(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- display only.
		$view = isset( $_GET['view'] ) ? sanitize_key( wp_unslash( $_GET['view'] ) ) : '';
		$msg  = isset( $_GET['ppd_msg'] ) ? sanitize_key( wp_unslash( $_GET['ppd_msg'] ) ) : '';
		// phpcs:enable
		if ( 'designs' === $view ) {
			self::render_designs( 'saved' === $msg );
			return;
		}
		if ( 'identity' === $view ) {
			self::render_identity( $msg );
			return;
		}
		if ( 'pages' === $view ) {
			PPRealEstate_Admin_UI::open( 'design', sprintf( /* translators: %s: what the site is, capitalised, e.g. Directory */ __( '%s pages', 'premiumpress-real-estate' ), PPRealEstate_Profiles::noun( true ) ), sprintf( /* translators: 1: what the site is, e.g. directory, job board, 2: plural item name, e.g. listings, jobs */ __( 'The pages your %1$s uses, and the sample %2$s.', 'premiumpress-real-estate' ), PPRealEstate_Profiles::noun(), PPRealEstate_Profiles::many() ) );
			echo '<nav class="ppd-a-crumbs"><a href="' . esc_url( self::url() ) . '">';
			PPRealEstate_Admin_UI::e_icon( 'back', 16 );
			echo esc_html__( 'Design', 'premiumpress-real-estate' ) . '</a></nav>';
			self::tabs( 'pages' );
			PPRealEstate_Settings::render_pages_screen();
			PPRealEstate_Admin_UI::close();
			return;
		}
		if ( 'code' === $view && current_user_can( 'edit_css' ) ) {
			self::render_code( $msg );
			return;
		}
		PPRealEstate_Admin_UI::open( 'design', __( 'Design', 'premiumpress-real-estate' ), sprintf( /* translators: %s: what the site is, e.g. directory, job board */ __( 'Your pages, logo and colours, and how your %s looks.', 'premiumpress-real-estate' ), PPRealEstate_Profiles::noun() ) );
		$groups = array(
			array(
				__( 'Ready-made designs', 'premiumpress-real-estate' ),
				sprintf( /* translators: %s: what the site is, e.g. directory, job board */ __( 'Give your %s a new look in one click.', 'premiumpress-real-estate' ), PPRealEstate_Profiles::noun() ),
				array(
					array( 'sparkle', __( 'Ready-made designs', 'premiumpress-real-estate' ), sprintf( /* translators: 1: what the site is, e.g. directory, 2: theme name, e.g. Directory theme */ __( 'Choose the look of your %1$s pages: your WordPress theme\'s style, the built-in design, or a %2$s design.', 'premiumpress-real-estate' ), PPRealEstate_Profiles::noun(), (string) PPRealEstate_Profiles::current()['theme_name'] ), self::url( array( 'view' => 'designs' ) ) ),
				),
			),
			array(
				__( 'My website', 'premiumpress-real-estate' ),
				__( 'Your pages, your logo, colours and fonts, and the header and footer on every page.', 'premiumpress-real-estate' ),
				array(
					array( 'file', __( 'All pages', 'premiumpress-real-estate' ), __( 'Manage the pages your website uses.', 'premiumpress-real-estate' ), self::wp_tool( 'pages' ) ),
					array( 'list', sprintf( /* translators: %s: what the site is, capitalised, e.g. Directory */ __( '%s pages', 'premiumpress-real-estate' ), PPRealEstate_Profiles::noun( true ) ), sprintf( /* translators: 1: what the site is, capitalised, e.g. Directory, 2: one item with its article, e.g. a listing, an ad, 3: plural item name, e.g. listings, jobs */ __( 'The %1$s, Add %2$s and My %3$s pages, and the sample %3$s.', 'premiumpress-real-estate' ), PPRealEstate_Profiles::noun( true ), PPRealEstate_Profiles::a_one(), PPRealEstate_Profiles::many() ), PPRealEstate_Settings::section_url( 'pages' ) ),
					array( 'edit', __( 'Brand & logo', 'premiumpress-real-estate' ), __( 'Your logo, site title, brand colours and fonts.', 'premiumpress-real-estate' ), self::url( array( 'view' => 'identity' ) ) ),
					array( 'image', __( 'Header & footer', 'premiumpress-real-estate' ), __( 'Made in your theme\'s own editor, which opens in a new tab.', 'premiumpress-real-estate' ), self::wp_tool( 'header' ), true ),
					array( 'menu', __( 'Menu', 'premiumpress-real-estate' ), __( 'The links in your site menu. Opens in a new tab.', 'premiumpress-real-estate' ), PPRealEstate_Wizard::menu_url(), true ),
					current_user_can( 'edit_css' ) ? array( 'box', __( 'Custom code', 'premiumpress-real-estate' ), __( 'Your own CSS, added to every page.', 'premiumpress-real-estate' ), self::url( array( 'view' => 'code' ) ) ) : null,
				),
			),
		);
		foreach ( $groups as $g ) {
			echo '<section class="ppd-a-group"><div class="ppd-a-group-copy"><h2>' . esc_html( $g[0] ) . '</h2><p>' . esc_html( $g[1] ) . '</p></div><div class="ppd-a-card ppd-a-rowlist">';
			foreach ( array_filter( $g[2] ) as $row ) {
				$tab = ! empty( $row[4] );
				echo '<a class="ppd-a-setrow" href="' . esc_url( $row[3] ) . '"' . ( $tab ? ' target="_blank" rel="noopener"' : '' ) . '><span class="ppd-a-setrow-ic">';
				PPRealEstate_Admin_UI::e_icon( $row[0] );
				echo '</span><span class="ppd-a-setrow-copy"><strong>' . esc_html( $row[1] ) . '</strong><span>' . esc_html( $row[2] ) . '</span></span>';
				PPRealEstate_Admin_UI::e_icon( $tab ? 'external' : 'chev', 18 );
				echo '</a>';
			}
			echo '</div></section>';
		}
		PPRealEstate_Admin_UI::close();
	}

	/** The media picker, only on the Site name & logo page. */
	public function media(): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- which screen this is.
		if ( isset( $_GET['page'], $_GET['view'] ) && self::PAGE === $_GET['page'] && 'identity' === $_GET['view'] ) {
			wp_enqueue_media();
		}
	}

	/** Breadcrumb back to the Design overview, plus the saved / problem note. */
	private static function crumbs( string $here, string $msg ): void {
		echo '<nav class="ppd-a-crumbs"><a href="' . esc_url( self::url() ) . '">';
		PPRealEstate_Admin_UI::e_icon( 'back', 16 );
		echo esc_html__( 'Design', 'premiumpress-real-estate' ) . '</a><span>/</span><strong>' . esc_html( $here ) . '</strong></nav>';
		if ( 'saved' === $msg ) {
			echo '<div class="ppd-a-note ppd-a-note--ok">' . esc_html__( 'Saved. Your website shows the change straight away.', 'premiumpress-real-estate' ) . ' <a href="' . esc_url( home_url( '/' ) ) . '" target="_blank" rel="noopener">' . esc_html__( 'See your website', 'premiumpress-real-estate' ) . '</a></div>';
		} elseif ( 'badcss' === $msg ) {
			echo '<div class="ppd-a-note ppd-a-note--warn">' . esc_html__( 'That wasn\'t saved: CSS can\'t contain HTML tags such as <style>. Paste just the CSS rules.', 'premiumpress-real-estate' ) . '</div>';
		}
	}

	/** Tabs across the top of the Design sub-pages, like the theme's. */
	private static function tabs( string $on ): void {
		$tabs = array(
			'designs'  => array( __( 'Ready-made designs', 'premiumpress-real-estate' ), self::url( array( 'view' => 'designs' ) ), false ),
			'identity' => array( __( 'Brand', 'premiumpress-real-estate' ), self::url( array( 'view' => 'identity' ) ), false ),
			'pages'    => array( sprintf( /* translators: %s: what the site is, capitalised, e.g. Directory */ __( '%s pages', 'premiumpress-real-estate' ), PPRealEstate_Profiles::noun( true ) ), PPRealEstate_Settings::section_url( 'pages' ), false ),
			'header'   => array( __( 'Header & footer', 'premiumpress-real-estate' ), self::wp_tool( 'header' ), true ),
		);
		if ( current_user_can( 'edit_css' ) ) {
			$tabs['code'] = array( __( 'Custom code', 'premiumpress-real-estate' ), self::url( array( 'view' => 'code' ) ), false );
		}
		echo '<nav class="ppd-a-tabs ppd-a-tabs--design">';
		foreach ( $tabs as $key => $t ) {
			echo '<a class="ppd-a-tab' . ( $key === $on ? ' is-active' : '' ) . '" href="' . esc_url( $t[1] ) . '"' . ( $t[2] ? ' target="_blank" rel="noopener"' : '' ) . ( $key === $on ? ' aria-current="page"' : '' ) . '>' . esc_html( $t[0] );
			if ( $t[2] ) {
				PPRealEstate_Admin_UI::e_icon( 'external', 14 );
			}
			echo '</a>';
		}
		echo '</nav>';
	}

	/** One colour row: swatch picker + hex box, empty = the design's own colour. */
	private static function colour_row( string $key, string $label, string $value, string $default ): void {
		$show = '' !== $value ? $value : $default;
		echo '<div class="ppd-brand-colour"><label for="ppd-c-' . esc_attr( $key ) . '">' . esc_html( $label ) . '</label>';
		echo '<input type="color" value="' . esc_attr( $show ) . '" data-ppd-swatch="' . esc_attr( $key ) . '" aria-label="' . esc_attr( $label ) . '">';
		echo '<input type="text" id="ppd-c-' . esc_attr( $key ) . '" name="brand[' . esc_attr( $key ) . ']" value="' . esc_attr( $value ) . '" placeholder="' . esc_attr( $default ) . '" maxlength="7" pattern="#[0-9a-fA-F]{6}" class="ppd-a-input" data-ppd-hex="' . esc_attr( $key ) . '" data-default="' . esc_attr( $default ) . '"></div>';
	}

	/** Brand: logo (WordPress's own title and logo), colours and fonts for the directory pages, with a live preview. */
	private static function render_identity( string $msg ): void {
		PPRealEstate_Admin_UI::open( 'design', __( 'Brand & logo', 'premiumpress-real-estate' ), __( 'Your logo, brand colours and fonts.', 'premiumpress-real-estate' ) );
		echo '<nav class="ppd-a-crumbs"><a href="' . esc_url( self::url() ) . '">';
		PPRealEstate_Admin_UI::e_icon( 'back', 16 );
		echo esc_html__( 'Design', 'premiumpress-real-estate' ) . '</a></nav>';
		self::tabs( 'identity' );
		if ( 'saved' === $msg ) {
			echo '<div class="ppd-a-note ppd-a-note--ok">' . esc_html__( 'Saved. Your website shows the change straight away.', 'premiumpress-real-estate' ) . ' <a href="' . esc_url( home_url( '/' ) ) . '" target="_blank" rel="noopener">' . esc_html__( 'See your website', 'premiumpress-real-estate' ) . '</a></div>';
		}
		$b    = self::brand();
		$def  = self::brand_defaults();
		$logo = (int) get_theme_mod( 'custom_logo', 0 );
		if ( ! $logo ) {
			$logo = (int) get_option( 'site_logo', 0 );
		}
		$logo_src = $logo ? (string) wp_get_attachment_image_url( $logo, 'medium' ) : '';
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="ppd-brand" data-ppd-brand><input type="hidden" name="action" value="' . esc_attr( self::A_ID ) . '">';
		wp_nonce_field( self::A_ID );
		echo '<div class="ppd-brand-main">';

		// Company logo.
		echo '<section class="ppd-a-card ppd-a-pad ppd-brand-box"><h2>' . esc_html__( 'Company logo', 'premiumpress-real-estate' ) . '</h2><p class="ppd-a-muted">' . esc_html__( 'Shown in your header. It is WordPress\'s own site title and logo, so your theme and search engines use it too.', 'premiumpress-real-estate' ) . '</p>';
		echo '<div class="ppd-seg" role="radiogroup" aria-label="' . esc_attr__( 'Logo type', 'premiumpress-real-estate' ) . '">';
		foreach ( array( 'text' => __( 'Text', 'premiumpress-real-estate' ), 'image' => __( 'Image', 'premiumpress-real-estate' ), 'both' => __( 'Image + text', 'premiumpress-real-estate' ) ) as $k => $l ) {
			echo '<label class="ppd-seg-opt"><input type="radio" name="brand[logo_mode]" value="' . esc_attr( $k ) . '" ' . checked( $b['logo_mode'], $k, false ) . ' data-ppd-logomode><span>' . esc_html( $l ) . '</span></label>';
		}
		echo '</div>';
		echo '<div class="ppd-brand-field" data-ppd-show="text both"><label for="ppd-blogname">' . esc_html__( 'Logo text', 'premiumpress-real-estate' ) . '</label><input type="text" id="ppd-blogname" class="ppd-a-input" name="blogname" value="' . esc_attr( (string) get_option( 'blogname' ) ) . '" maxlength="200" data-ppd-live="name"></div>';
		echo '<div class="ppd-brand-field" data-ppd-show="image both"><span class="ppd-brand-label">' . esc_html__( 'Logo image', 'premiumpress-real-estate' ) . '</span>';
		echo '<div class="ppd-a-imgpick" data-ppd-media data-title="' . esc_attr__( 'Logo image', 'premiumpress-real-estate' ) . '"><input type="hidden" name="logo" value="' . esc_attr( (string) $logo ) . '" data-ppd-media-id data-ppd-live="logo">';
		echo '<span class="ppd-a-imgpick-pic' . ( '' === $logo_src ? ' is-empty' : '' ) . '"><img src="' . esc_url( $logo_src ) . '" alt="" data-ppd-media-img><em>' . esc_html__( 'No image yet', 'premiumpress-real-estate' ) . '</em></span>';
		echo '<span class="ppd-a-imgpick-btns"><button type="button" class="ppd-a-btn" data-ppd-media-pick>' . esc_html__( 'Choose image', 'premiumpress-real-estate' ) . '</button><button type="button" class="ppd-a-btn" data-ppd-media-clear>' . esc_html__( 'Remove', 'premiumpress-real-estate' ) . '</button></span></div></div>';
		echo '<div class="ppd-brand-field ppd-brand-size" data-ppd-show="image both"><div class="ppd-brand-size-head"><label for="ppd-logo-size">' . esc_html__( 'Logo size in the header', 'premiumpress-real-estate' ) . '</label><b data-ppd-size-out>' . esc_html( $b['logo_size'] . '%' ) . '</b></div>';
		echo '<div class="ppd-brand-size-row"><span>' . esc_html__( 'Smaller', 'premiumpress-real-estate' ) . '</span><input type="range" id="ppd-logo-size" name="brand[logo_size]" min="50" max="200" step="5" value="' . esc_attr( (string) $b['logo_size'] ) . '" data-ppd-live="size"><span>' . esc_html__( 'Larger', 'premiumpress-real-estate' ) . '</span></div></div>';
		echo '<div class="ppd-brand-field"><label for="ppd-tagline">' . esc_html__( 'Tagline', 'premiumpress-real-estate' ) . '</label><input type="text" id="ppd-tagline" class="ppd-a-input" name="blogdescription" value="' . esc_attr( (string) get_option( 'blogdescription' ) ) . '" maxlength="200" placeholder="' . esc_attr__( 'e.g. Every local business in Bristol', 'premiumpress-real-estate' ) . '"></div>';
		echo '</section>';

		// Brand colours.
		echo '<section class="ppd-a-card ppd-a-pad ppd-brand-box"><h2>' . esc_html__( 'Brand colours', 'premiumpress-real-estate' ) . '</h2><p class="ppd-a-muted">' . esc_html( sprintf( /* translators: %s: what the site is, e.g. directory, job board */ __( 'Used on your %s pages: buttons, links, cards and backgrounds. Leave a box empty to keep the design\'s own colour.', 'premiumpress-real-estate' ), PPRealEstate_Profiles::noun() ) ) . '</p>';
		self::colour_row( 'primary', __( 'Primary', 'premiumpress-real-estate' ), $b['primary'], $def['primary'] );
		self::colour_row( 'secondary', __( 'Secondary', 'premiumpress-real-estate' ), $b['secondary'], $def['secondary'] );
		self::colour_row( 'background', __( 'Background', 'premiumpress-real-estate' ), $b['background'], $def['background'] );
		self::colour_row( 'cards', __( 'Cards', 'premiumpress-real-estate' ), $b['cards'], $def['cards'] );
		echo '<p class="ppd-a-muted ppd-brand-note">' . esc_html__( 'Primary is your buttons and links, Secondary is buttons when someone points at them.', 'premiumpress-real-estate' ) . '</p></section>';

		// Brand fonts.
		echo '<section class="ppd-a-card ppd-a-pad ppd-brand-box"><h2>' . esc_html__( 'Brand fonts', 'premiumpress-real-estate' ) . '</h2><p class="ppd-a-muted">' . esc_html( sprintf( /* translators: %s: what the site is, e.g. directory, job board */ __( 'One font for your headlines and one for the rest of your text, on your %s pages. The fonts come with the plugin, so nothing loads from other websites.', 'premiumpress-real-estate' ), PPRealEstate_Profiles::noun() ) ) . '</p>';
		foreach ( array( 'head_font' => __( 'Headline font', 'premiumpress-real-estate' ), 'body_font' => __( 'Body text font', 'premiumpress-real-estate' ) ) as $k => $l ) {
			echo '<div class="ppd-brand-field"><label for="ppd-' . esc_attr( $k ) . '">' . esc_html( $l ) . '</label><select id="ppd-' . esc_attr( $k ) . '" class="ppd-a-input ppd-a-input--wide" name="brand[' . esc_attr( $k ) . ']" data-ppd-live="' . esc_attr( $k ) . '">';
			foreach ( self::fonts() as $fk => $fl ) {
				echo '<option value="' . esc_attr( $fk ) . '" data-stack="' . esc_attr( self::font_stack( $fk ) ) . '" ' . selected( $b[ $k ], $fk, false ) . '>' . esc_html( $fl ) . '</option>';
			}
			echo '</select></div>';
		}
		echo '</section>';

		// Browser icon.
		echo '<section class="ppd-a-card ppd-a-pad ppd-brand-box"><h2>' . esc_html__( 'Browser icon', 'premiumpress-real-estate' ) . '</h2><p class="ppd-a-muted">' . esc_html__( 'The small square picture in browser tabs and bookmarks. Square, at least 512 by 512 pixels.', 'premiumpress-real-estate' ) . '</p>';
		$icon     = (int) get_option( 'site_icon', 0 );
		$icon_src = $icon ? (string) wp_get_attachment_image_url( $icon, 'thumbnail' ) : '';
		echo '<div class="ppd-a-imgpick" data-ppd-media data-title="' . esc_attr__( 'Browser icon', 'premiumpress-real-estate' ) . '"><input type="hidden" name="site_icon" value="' . esc_attr( (string) $icon ) . '" data-ppd-media-id>';
		echo '<span class="ppd-a-imgpick-pic ppd-a-imgpick-pic--sq' . ( '' === $icon_src ? ' is-empty' : '' ) . '"><img src="' . esc_url( $icon_src ) . '" alt="" data-ppd-media-img><em>' . esc_html__( 'None', 'premiumpress-real-estate' ) . '</em></span>';
		echo '<span class="ppd-a-imgpick-btns"><button type="button" class="ppd-a-btn" data-ppd-media-pick>' . esc_html__( 'Choose image', 'premiumpress-real-estate' ) . '</button><button type="button" class="ppd-a-btn" data-ppd-media-clear>' . esc_html__( 'Remove', 'premiumpress-real-estate' ) . '</button></span></div></section>';
		echo '</div>';

		// Live preview.
		$name = (string) get_option( 'blogname' );
		echo '<aside class="ppd-a-card ppd-a-pad ppd-brand-preview" aria-label="' . esc_attr__( 'Brand preview', 'premiumpress-real-estate' ) . '"><h2>' . esc_html__( 'Brand preview', 'premiumpress-real-estate' ) . '</h2><p class="ppd-a-muted">' . esc_html( sprintf( /* translators: %s: what the site is, e.g. directory, job board */ __( 'A live preview of how your brand settings look on your %s pages.', 'premiumpress-real-estate' ), PPRealEstate_Profiles::noun() ) ) . '</p>';
		echo '<div class="ppd-bp" data-ppd-preview data-bg="' . esc_attr( $def['background'] ) . '"><div class="ppd-bp-head"><span class="ppd-bp-logo"><img src="' . esc_url( $logo_src ) . '" alt="" data-ppd-pv-logo><b data-ppd-pv-name>' . esc_html( $name ) . '</b></span><span class="ppd-bp-nav"><span>' . esc_html__( 'Home', 'premiumpress-real-estate' ) . '</span><span>' . esc_html( PPRealEstate_Profiles::noun( true ) ) . '</span><span class="ppd-bp-btn">' . esc_html( sprintf( /* translators: %s: one item with its article, e.g. a listing, an ad */ __( 'Add %s', 'premiumpress-real-estate' ), PPRealEstate_Profiles::a_one() ) ) . '</span></span></div>';
		echo '<div class="ppd-bp-body" data-ppd-pv-card><h3 data-ppd-pv-head>' . esc_html__( 'Your headlines look like this', 'premiumpress-real-estate' ) . '</h3><p data-ppd-pv-text>' . esc_html( sprintf( /* translators: %s: what the site is, e.g. directory, job board */ __( 'This is how your body text will appear on your %s pages.', 'premiumpress-real-estate' ), PPRealEstate_Profiles::noun() ) ) . '</p><div class="ppd-bp-row"><span class="ppd-bp-btn ppd-bp-btn--big">' . esc_html__( 'A button', 'premiumpress-real-estate' ) . '</span><span class="ppd-bp-link">' . esc_html__( 'A text link', 'premiumpress-real-estate' ) . '</span></div></div>';
		echo '<div class="ppd-bp-tokens">';
		foreach ( array( 'primary' => __( 'Primary', 'premiumpress-real-estate' ), 'secondary' => __( 'Secondary', 'premiumpress-real-estate' ), 'background' => __( 'Background', 'premiumpress-real-estate' ), 'cards' => __( 'Cards', 'premiumpress-real-estate' ) ) as $k => $l ) {
			$v = '' !== $b[ $k ] ? $b[ $k ] : $def[ $k ];
			echo '<span class="ppd-bp-token"><i style="background:' . esc_attr( $v ) . '" data-ppd-tok="' . esc_attr( $k ) . '"></i><span><b>' . esc_html( $l ) . '</b><code data-ppd-tokv="' . esc_attr( $k ) . '">' . esc_html( $v ) . '</code></span></span>';
		}
		echo '</div></div></aside>';

		echo '<div class="ppd-a-savebar"><a class="ppd-a-btn" href="' . esc_url( self::url() ) . '">' . esc_html__( 'Cancel', 'premiumpress-real-estate' ) . '</a><button type="submit" class="ppd-a-btn ppd-a-btn--primary">' . esc_html__( 'Save changes', 'premiumpress-real-estate' ) . '</button></div></form>';
		PPRealEstate_Admin_UI::close();
	}

	public function save_identity(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to do that.', 'premiumpress-real-estate' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( self::A_ID );
		if ( isset( $_POST['blogname'] ) ) {
			update_option( 'blogname', sanitize_text_field( wp_unslash( $_POST['blogname'] ) ) );
		}
		if ( isset( $_POST['blogdescription'] ) ) {
			update_option( 'blogdescription', sanitize_text_field( wp_unslash( $_POST['blogdescription'] ) ) );
		}
		$logo = isset( $_POST['logo'] ) ? absint( $_POST['logo'] ) : 0;
		$logo = $logo && wp_attachment_is_image( $logo ) ? $logo : 0;
		// Classic themes read the theme setting, block themes the site_logo option: keep both in step.
		if ( $logo ) {
			set_theme_mod( 'custom_logo', $logo );
			update_option( 'site_logo', $logo );
		} else {
			remove_theme_mod( 'custom_logo' );
			delete_option( 'site_logo' );
		}
		$icon = isset( $_POST['site_icon'] ) ? absint( $_POST['site_icon'] ) : 0;
		update_option( 'site_icon', $icon && wp_attachment_is_image( $icon ) ? $icon : 0 );

		$in  = isset( $_POST['brand'] ) && is_array( $_POST['brand'] ) ? wp_unslash( $_POST['brand'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- each value is checked below.
		$def = self::brand_defaults();
		$out = array(
			'logo_mode' => in_array( $in['logo_mode'] ?? '', array( 'text', 'image', 'both' ), true ) ? (string) $in['logo_mode'] : 'text',
			'logo_size' => max( 50, min( 200, (int) ( $in['logo_size'] ?? 100 ) ) ),
			'head_font' => array_key_exists( (string) ( $in['head_font'] ?? '' ), self::fonts() ) ? (string) $in['head_font'] : '',
			'body_font' => array_key_exists( (string) ( $in['body_font'] ?? '' ), self::fonts() ) ? (string) $in['body_font'] : '',
		);
		foreach ( array( 'primary', 'secondary', 'background', 'cards' ) as $k ) {
			$v         = strtolower( (string) ( sanitize_hex_color( trim( (string) ( $in[ $k ] ?? '' ) ) ) ?? '' ) );
			$out[ $k ] = $v === $def[ $k ] ? '' : $v; // The design's own colour is stored as "not set".
		}
		update_option( self::BRAND, $out );
		wp_safe_redirect( self::url( array( 'view' => 'identity', 'ppd_msg' => 'saved' ) ) );
		exit;
	}

	/** Custom code: WordPress's own "Additional CSS", edited here. */
	private static function render_code( string $msg ): void {
		PPRealEstate_Admin_UI::open( 'design', __( 'Design', 'premiumpress-real-estate' ), sprintf( /* translators: %s: what the site is, e.g. directory, job board */ __( 'Your pages, logo and colours, and how your %s looks.', 'premiumpress-real-estate' ), PPRealEstate_Profiles::noun() ) );
		self::crumbs( __( 'Custom code', 'premiumpress-real-estate' ), $msg );
		self::tabs( 'code' );
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="ppd-a-sect"><input type="hidden" name="action" value="' . esc_attr( self::A_CSS ) . '">';
		wp_nonce_field( self::A_CSS );
		echo '<div class="ppd-a-sect-copy"><h2>' . esc_html__( 'Custom code', 'premiumpress-real-estate' ) . '</h2><p>' . esc_html__( 'CSS added to every page of your website, after your theme\'s own styles. This is WordPress\'s own "Additional CSS", so it stays if you change plugins.', 'premiumpress-real-estate' ) . '</p></div><div class="ppd-a-card ppd-a-sect-card">';
		echo '<div class="ppd-a-srow ppd-a-srow--stack"><div class="ppd-a-srow-copy"><strong><label for="ppd-css">' . esc_html__( 'Your CSS', 'premiumpress-real-estate' ) . '</label></strong><span>' . esc_html__( 'For example: .ppd-card { border-radius: 16px; }', 'premiumpress-real-estate' ) . '</span></div><textarea id="ppd-css" class="ppd-a-input ppd-a-textarea ppd-a-code" name="css" rows="16" spellcheck="false">' . esc_textarea( wp_get_custom_css() ) . '</textarea></div>';
		echo '</div><div class="ppd-a-savebar"><a class="ppd-a-btn" href="' . esc_url( self::url() ) . '">' . esc_html__( 'Cancel', 'premiumpress-real-estate' ) . '</a><button type="submit" class="ppd-a-btn ppd-a-btn--primary">' . esc_html__( 'Save changes', 'premiumpress-real-estate' ) . '</button></div></form>';
		PPRealEstate_Admin_UI::close();
	}

	public function save_css(): void {
		if ( ! current_user_can( 'edit_css' ) ) {
			wp_die( esc_html__( 'You are not allowed to do that.', 'premiumpress-real-estate' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( self::A_CSS );
		$css = isset( $_POST['css'] ) ? (string) wp_unslash( $_POST['css'] ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- CSS is checked below, as the Customizer does.
		if ( preg_match( '#</?\w+#', $css ) ) {
			wp_safe_redirect( self::url( array( 'view' => 'code', 'ppd_msg' => 'badcss' ) ) );
			exit;
		}
		wp_update_custom_css_post( $css );
		wp_safe_redirect( self::url( array( 'view' => 'code', 'ppd_msg' => 'saved' ) ) );
		exit;
	}

	/** Ready-made designs: the two free looks first, then the Directory theme's designs. */
	private static function render_designs( bool $saved ): void {
		$p     = PPRealEstate_Profiles::current();
		$theme = (string) $p['theme_name'];
		PPRealEstate_Admin_UI::open( 'design', __( 'Ready-made designs', 'premiumpress-real-estate' ), sprintf( /* translators: %s: what the site is, e.g. directory, job board */ __( 'Choose how your %s pages look to visitors.', 'premiumpress-real-estate' ), PPRealEstate_Profiles::noun() ) );
		echo '<nav class="ppd-a-crumbs"><a href="' . esc_url( self::url() ) . '">';
		PPRealEstate_Admin_UI::e_icon( 'back', 16 );
		echo esc_html__( 'Design', 'premiumpress-real-estate' ) . '</a></nav>';
		self::tabs( 'designs' );
		if ( $saved ) {
			$dir = PPRealEstate_Pages::url( 'directory' );
			echo '<div class="ppd-a-note ppd-a-note--ok">' . esc_html__( 'Design saved.', 'premiumpress-real-estate' ) . ( '' !== $dir ? ' <a href="' . esc_url( $dir ) . '" target="_blank" rel="noopener">' . esc_html( sprintf( /* translators: %s: what the site is, e.g. directory, job board */ __( 'See your %s', 'premiumpress-real-estate' ), PPRealEstate_Profiles::noun() ) ) . '</a>' : '' ) . '</div>';
		}
		echo '<div class="ppd-a-card ppd-a-pad ppd-dz">';
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="ppd-dz-grid"><input type="hidden" name="action" value="' . esc_attr( self::ACTION ) . '">';
		wp_nonce_field( self::ACTION );
		$now = self::current();
		foreach ( array(
			'wordpress' => array( __( 'Your WordPress theme', 'premiumpress-real-estate' ), __( 'Uses your theme\'s own style', 'premiumpress-real-estate' ) ),
			'builtin'   => array( __( 'Built-in design', 'premiumpress-real-estate' ), __( 'The PremiumPress look', 'premiumpress-real-estate' ) ),
		) as $key => $c ) {
			$on = $key === $now;
			echo '<button type="submit" name="design" value="' . esc_attr( $key ) . '" class="ppd-dz-card' . ( $on ? ' is-current' : '' ) . '" aria-pressed="' . ( $on ? 'true' : 'false' ) . '">';
			echo '<span class="ppd-dz-pic"><img src="' . esc_url( PPREALESTATE_URL . 'assets/designs/' . $key . '.webp' ) . '" alt="" width="480" height="300" loading="lazy">';
			echo '<span class="ppd-dz-tag' . ( $on ? ' is-on' : '' ) . '">' . esc_html( $on ? __( 'In use', 'premiumpress-real-estate' ) : __( 'Free', 'premiumpress-real-estate' ) ) . '</span></span>';
			echo '<strong>' . esc_html( $c[0] ) . '</strong><span>' . esc_html( $c[1] ) . '</span></button>';
		}
		echo '</form>';
		echo '<div class="ppd-dz-grid">';
		foreach ( self::theme_designs() as $key => $d ) {
			echo '<button type="button" class="ppd-dz-card ppd-dz-card--pro" data-ppd-pro="' . esc_attr( $d[0] ) . '" data-pic="' . esc_url( PPREALESTATE_URL . 'assets/designs/' . $key . '.webp' ) . '">';
			echo '<span class="ppd-dz-pic"><img src="' . esc_url( PPREALESTATE_URL . 'assets/designs/' . $key . '.webp' ) . '" alt="" width="480" height="300" loading="lazy"><span class="ppd-dz-tag ppd-dz-tag--pro">' . esc_html( $theme ) . '</span></span>';
			echo '<strong>' . esc_html( $d[0] ) . '</strong><span>' . esc_html( $d[1] ) . '</span></button>';
		}
		echo '</div></div>';
		// The "comes with the theme" message for the designs above.
		/* translators: %s: theme name, e.g. Directory theme */
		$lead = sprintf( __( 'This design comes with the PremiumPress %s. It isn\'t part of the free plugin.', 'premiumpress-real-estate' ), $theme );
		/* translators: %s: theme name, e.g. Directory theme */
		$more = sprintf( /* translators: 1: theme name, 2: plural item name, e.g. listings */ __( 'The %1$s uses the same %2$s and categories, so you can switch any time without losing anything.', 'premiumpress-real-estate' ), $theme, PPRealEstate_Profiles::many() );
		echo '<dialog class="ppd-dz-dialog" data-ppd-pro-dialog aria-labelledby="ppd-dz-dialog-h"><img src="' . esc_url( PPREALESTATE_URL . 'assets/designs/kiosk.webp' ) . '" alt="" data-ppd-pro-pic width="480" height="300"><div class="ppd-dz-dialog-in">';
		echo '<h2 id="ppd-dz-dialog-h" data-ppd-pro-title></h2><p>' . esc_html( $lead ) . '</p><p class="ppd-a-muted">' . esc_html( $more ) . '</p>';
		/* translators: %s: theme name, e.g. Directory theme */
		echo '<div class="ppd-dz-dialog-actions"><button type="button" class="ppd-a-btn" data-ppd-pro-close>' . esc_html__( 'Close', 'premiumpress-real-estate' ) . '</button><a class="ppd-a-btn ppd-a-btn--primary" href="' . esc_url( PPRealEstate_Profiles::theme_url() ) . '" target="_blank" rel="noopener">' . esc_html( sprintf( __( 'See the %s', 'premiumpress-real-estate' ), $theme ) ) . ' ';
		PPRealEstate_Admin_UI::e_icon( 'external', 16 );
		echo '</a></div></div></dialog>';
		PPRealEstate_Admin_UI::close();
	}

	/**
	 * The two free looks as picture cards (the setup step). Each is a submit
	 * button carrying its choice in `$name`.
	 */
	public static function cards( string $name ): void {
		$now   = self::current();
		$cards = array(
			'wordpress' => array( __( 'Your WordPress theme', 'premiumpress-real-estate' ), sprintf( /* translators: %s: what the site is, e.g. directory, job board */ __( 'Your %s uses your WordPress theme\'s own fonts, colours and buttons, so it matches the rest of your site.', 'premiumpress-real-estate' ), PPRealEstate_Profiles::noun() ) ),
			'builtin'   => array( __( 'Built-in design', 'premiumpress-real-estate' ), sprintf( /* translators: %s: one item with its article, e.g. a listing, an ad */ __( 'The PremiumPress look: a filter sidebar, photo cards with ratings, and %s page with a contact card.', 'premiumpress-real-estate' ), PPRealEstate_Profiles::a_one() ) ),
		);
		echo '<div class="ppd-design-cards">';
		foreach ( $cards as $key => $c ) {
			$on = $key === $now;
			printf(
				'<button type="submit" name="%1$s" value="%2$s" class="ppd-design-card%3$s"%4$s><span class="ppd-design-pic"><img src="%5$s" alt="" width="480" height="300"></span><span class="ppd-design-body"><strong>%6$s%7$s</strong><span>%8$s</span></span></button>',
				esc_attr( $name ),
				esc_attr( $key ),
				$on ? ' is-current' : '',
				$on ? ' aria-pressed="true"' : ' aria-pressed="false"',
				esc_url( PPREALESTATE_URL . 'assets/designs/' . $key . '.webp' ),
				esc_html( $c[0] ),
				$on ? ' <em class="ppd-design-inuse">' . esc_html__( 'In use', 'premiumpress-real-estate' ) . '</em>' : '',
				esc_html( $c[1] )
			);
		}
		echo '</div>';
		echo '<p class="ppd-design-more">' . esc_html( sprintf( /* translators: %s: theme name, e.g. Directory theme */ __( 'More designs come with the PremiumPress %s. See them any time under Design, Ready-made designs.', 'premiumpress-real-estate' ), (string) PPRealEstate_Profiles::current()['theme_name'] ) ) . '</p>';
	}
}
