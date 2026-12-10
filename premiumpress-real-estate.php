<?php
/**
 * Plugin Name:       PremiumPress Real Estate – Properties for Sale & Rent
 * Plugin URI:        https://www.premiumpress.com/plugin/premiumpress-real-estate/
 * Description:       Add property listings to any WordPress site: homes and commercial property for sale or to rent, with bedrooms, bathrooms, size, amenities, search, a map and front-end posting.
 * Version:           1.1.0
 * Requires at least: 6.5
 * Requires PHP:      7.4
 * Author:            PremiumPress
 * Author URI:        https://www.premiumpress.com/
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       premiumpress-real-estate
 *
 * @package PremiumPress
 */

defined( 'ABSPATH' ) || exit;

define( 'PPREALESTATE_VERSION', '1.1.0' );
define( 'PPREALESTATE_NAME', 'PremiumPress Real Estate' );
define( 'PPREALESTATE_PROFILE', 'realestate' );
define( 'PPREALESTATE_UTM', 'real-estate-plugin' );
define( 'PPREALESTATE_MODULES', array( 'PPRealEstate_Properties', 'PPRealEstate_Switch_Realestate' ) );
define( 'PPREALESTATE_FILE', __FILE__ );
define( 'PPREALESTATE_DIR', plugin_dir_path( __FILE__ ) );
define( 'PPREALESTATE_URL', plugin_dir_url( __FILE__ ) );

require_once PPREALESTATE_DIR . 'includes/class-pprealestate-compat.php';
require_once PPREALESTATE_DIR . 'includes/class-pprealestate-profiles.php';
require_once PPREALESTATE_DIR . 'includes/class-pprealestate-post-types.php';
require_once PPREALESTATE_DIR . 'includes/class-pprealestate-meta.php';
require_once PPREALESTATE_DIR . 'includes/class-pprealestate-settings.php';
require_once PPREALESTATE_DIR . 'includes/class-pprealestate-fields.php';
require_once PPREALESTATE_DIR . 'includes/class-pprealestate-admin-ui.php';
require_once PPREALESTATE_DIR . 'includes/class-pprealestate-admin-editor.php';
require_once PPREALESTATE_DIR . 'includes/class-pprealestate-admin-reviews.php';
require_once PPREALESTATE_DIR . 'includes/class-pprealestate-admin-listings.php';
require_once PPREALESTATE_DIR . 'includes/class-pprealestate-listing.php';
require_once PPREALESTATE_DIR . 'includes/class-pprealestate-frontend.php';
require_once PPREALESTATE_DIR . 'includes/class-pprealestate-design.php';
require_once PPREALESTATE_DIR . 'includes/class-pprealestate-listings-grid.php';
require_once PPREALESTATE_DIR . 'includes/class-pprealestate-geo.php';
require_once PPREALESTATE_DIR . 'includes/class-pprealestate-map.php';
require_once PPREALESTATE_DIR . 'includes/class-pprealestate-search.php';
require_once PPREALESTATE_DIR . 'includes/class-pprealestate-pages.php';
require_once PPREALESTATE_DIR . 'includes/class-pprealestate-antispam.php';
require_once PPREALESTATE_DIR . 'includes/class-pprealestate-emails.php';
require_once PPREALESTATE_DIR . 'includes/class-pprealestate-lifecycle.php';
require_once PPREALESTATE_DIR . 'includes/class-pprealestate-submit.php';
require_once PPREALESTATE_DIR . 'includes/class-pprealestate-engage.php';
require_once PPREALESTATE_DIR . 'includes/class-pprealestate-sample.php';
require_once PPREALESTATE_DIR . 'includes/class-pprealestate-wizard.php';
require_once PPREALESTATE_DIR . 'includes/class-pprealestate-porting.php';
require_once PPREALESTATE_DIR . 'includes/class-pprealestate-switch.php';
require_once PPREALESTATE_DIR . 'includes/class-pprealestate-properties.php';
require_once PPREALESTATE_DIR . 'includes/class-pprealestate-switch-realestate.php';
require_once PPREALESTATE_DIR . 'includes/class-pprealestate-plugin.php';

register_activation_hook( __FILE__, array( 'PPRealEstate_Plugin', 'activate' ) );
register_deactivation_hook( __FILE__, array( 'PPRealEstate_Plugin', 'deactivate' ) );

PPRealEstate_Plugin::instance();
