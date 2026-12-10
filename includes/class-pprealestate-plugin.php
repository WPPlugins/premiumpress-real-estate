<?php
/**
 * Bootstrap. Decides once the theme has loaded whether to run or stand aside.
 *
 * @package PremiumPress
 */

defined( 'ABSPATH' ) || exit;

final class PPRealEstate_Plugin {

	/** Bump to force a one-time rewrite flush after the rules change. */
	const FLUSH_VERSION = '1';
	const FLUSH_OPT     = 'pprealestate_rewrite_version';

	/** @var PPRealEstate_Plugin|null */
	private static $instance = null;

	/** @var bool True once this plugin has taken charge of the site's listings. */
	private static $running = false;

	public static function running(): bool {
		return self::$running;
	}

	public static function instance(): PPRealEstate_Plugin {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	private function __construct() {
		add_action( 'after_setup_theme', array( $this, 'boot' ), 1 );
	}

	public function boot(): void {
		if ( PPRealEstate_Compat::theme_active() ) {
			PPRealEstate_Compat::register_paused_notice();
			// The theme now runs the site: give it this site's custom field list, once.
			add_action( 'admin_init', array( 'PPRealEstate_Fields', 'hand_to_theme' ) );
			return;
		}
		// Only one PremiumPress listings plugin can run at a time: they share the same
		// listings, so the first one loaded stays in charge and the others stand aside.
		if ( PPRealEstate_Compat::sibling_active() ) {
			PPRealEstate_Compat::register_sibling_notice();
			return;
		}
		self::$running = true;

		( new PPRealEstate_Post_Types() )->register();
		( new PPRealEstate_Meta() )->register();
		( new PPRealEstate_Settings() )->register();
		if ( is_admin() ) {
			( new PPRealEstate_Admin_UI() )->register();
			( new PPRealEstate_Admin_Listings() )->register();
			( new PPRealEstate_Fields() )->register();
			( new PPRealEstate_Admin_Editor() )->register();
			( new PPRealEstate_Admin_Reviews() )->register();
		}
		( new PPRealEstate_Frontend() )->register();
		( new PPRealEstate_Design() )->register();
		( new PPRealEstate_Listings_Grid() )->register();
		( new PPRealEstate_Geo() )->register();
		( new PPRealEstate_Map() )->register();
		( new PPRealEstate_Search() )->register();
		( new PPRealEstate_Emails() )->register();
		( new PPRealEstate_Lifecycle() )->register();
		( new PPRealEstate_Submit() )->register();
		( new PPRealEstate_Engage() )->register();
		( new PPRealEstate_Wizard() )->register();
		( new PPRealEstate_Porting() )->register();
		( new PPRealEstate_Switch() )->register();
		// This plugin's own features (e.g. ad types, job applications).
		foreach ( self::modules() as $module ) {
			( new $module() )->register();
		}

		add_action( 'init', array( $this, 'maybe_flush' ), 999 );
		// Sites that had the plugin before profiles existed record theirs too.
		add_action( 'admin_init', array( 'PPRealEstate_Profiles', 'remember_single' ) );
		// Coming back from a PremiumPress theme: our rules need rebuilding.
		add_action( 'after_switch_theme', array( __CLASS__, 'request_flush' ) );
	}

	/** @return array<int, string> This plugin's own feature classes, set in the main plugin file. */
	public static function modules(): array {
		return array_values( array_filter( (array) PPREALESTATE_MODULES, 'class_exists' ) );
	}

	public function maybe_flush(): void {
		if ( get_option( self::FLUSH_OPT ) === self::FLUSH_VERSION ) {
			return;
		}
		flush_rewrite_rules( false );
		update_option( self::FLUSH_OPT, self::FLUSH_VERSION );
	}

	public static function request_flush(): void {
		delete_option( self::FLUSH_OPT );
	}

	public static function activate(): void {
		self::request_flush();
		// Only when this plugin will be in charge: no PremiumPress theme and no other
		// PremiumPress listings plugin already running.
		if ( ! PPRealEstate_Compat::theme_active() && ! PPRealEstate_Compat::sibling_active() ) {
			foreach ( self::modules() as $module ) {
				if ( method_exists( $module, 'activate' ) ) {
					$module::activate();
				}
			}
			PPRealEstate_Profiles::remember_single();
			PPRealEstate_Pages::ensure();
			PPRealEstate_Lifecycle::schedule();
			set_transient( PPRealEstate_Settings::REDIRECT_T, 1, MINUTE_IN_SECONDS );
		}
	}

	public static function deactivate(): void {
		// Listings stay in the database (a PremiumPress theme can use them); only our
		// URLs go, so drop the rules that pointed at them.
		delete_option( self::FLUSH_OPT );
		flush_rewrite_rules( false );
		PPRealEstate_Lifecycle::unschedule();
	}
}
