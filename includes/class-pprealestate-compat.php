<?php
/**
 * Detects a PremiumPress theme. The plugin stores listings exactly the way the
 * theme does (same post type, taxonomies and meta keys), so when a PremiumPress
 * theme is active it already owns all of that data and the plugin stands aside.
 *
 * @package PremiumPress
 */

defined( 'ABSPATH' ) || exit;

final class PPRealEstate_Compat {

	/**
	 * Is a PremiumPress theme running? Only reliable from `after_setup_theme`
	 * onwards, because plugins load before the theme's functions.php.
	 */
	public static function theme_active(): bool {
		return defined( 'PPT_DIR' ) || class_exists( '\\Ppt\\Theme' );
	}

	/** Explain on the Plugins screen why nothing is happening. */
	public static function register_paused_notice(): void {
		add_action( 'admin_notices', array( __CLASS__, 'paused_notice' ) );
	}

	public static function paused_notice(): void {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $screen || 'plugins' !== $screen->id || ! current_user_can( 'activate_plugins' ) ) {
			return;
		}
		echo '<div class="notice notice-info is-dismissible"><p>';
		$many = mb_strtolower( (string) PPRealEstate_Profiles::current()['plural'] );
		echo esc_html(
			sprintf(
				/* translators: 1: plugin name, 2: plural item name, lowercase */
				__( '%1$s is paused because your PremiumPress theme now manages your %2$s and favourites. Nothing has been lost — you can deactivate this plugin.', 'premiumpress-real-estate' ),
				PPREALESTATE_NAME,
				$many
			)
		);
		echo '</p></div>';
	}

	/**
	 * The other PremiumPress listings plugins. Each exposes `running()` once it has
	 * taken charge; the original Directory plugin is treated as running whenever it
	 * is active.
	 */
	const SIBLINGS = array( 'PremiumPress' . '_Plugin', 'PPClassifieds' . '_Plugin', 'PPJobBoard' . '_Plugin', 'PPRealEstate' . '_Plugin' );

	/** Is another PremiumPress listings plugin already in charge on this request? */
	public static function sibling_active(): bool {
		foreach ( self::SIBLINGS as $class ) {
			if ( str_replace( '_Compat', '_Plugin', __CLASS__ ) === $class || ! class_exists( $class, false ) ) {
				continue;
			}
			if ( ! method_exists( $class, 'running' ) || $class::running() ) {
				return true;
			}
		}
		return false;
	}

	public static function register_sibling_notice(): void {
		add_action( 'admin_notices', array( __CLASS__, 'sibling_notice' ) );
	}

	public static function sibling_notice(): void {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $screen || 'plugins' !== $screen->id || ! current_user_can( 'activate_plugins' ) ) {
			return;
		}
		echo '<div class="notice notice-warning"><p>';
		/* translators: %s: plugin name */
		echo esc_html( sprintf( __( '%s is paused because another PremiumPress listings plugin is active. They share the same listings, so please keep only one of them active.', 'premiumpress-real-estate' ), PPREALESTATE_NAME ) );
		echo '</p></div>';
	}
}
