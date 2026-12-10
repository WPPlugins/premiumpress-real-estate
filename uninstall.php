<?php
/**
 * Uninstall: remove the plugin's own options only.
 *
 * Listings, terms, reviews and favourites are deliberately kept — they are the
 * site owner's content, and a PremiumPress theme reads the same data.
 *
 * @package PremiumPress
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

delete_option( 'pprealestate_settings' );
delete_option( 'pprealestate_rewrite_version' );
delete_option( 'pprealestate_pages' );
delete_option( 'pprealestate_setup_done' );
delete_option( 'pprealestate_switch_failed' );
delete_option( 'pprealestate_import_failed_photos' );
delete_option( 'pprealestate_design' );
delete_option( 'pprealestate_brand' );
delete_option( 'pprealestate_niche' );
delete_option( 'pprealestate_niche_terms' );
delete_option( 'pprealestate_home_place' );
delete_option( 'pprealestate_home_answered' );
delete_option( 'pprealestate_fields_handed' );
delete_metadata( 'user', 0, 'pprealestate_setup_box_closed', '', true );
// Custom field definitions (pprealestate_fields) are kept: they describe the owner's listing details.
wp_clear_scheduled_hook( 'pprealestate_daily' );
