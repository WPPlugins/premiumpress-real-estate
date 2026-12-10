<?php
/**
 * Dependencies of index.js (hand-written; the plugin has no build step).
 *
 * @package PremiumPress
 */

defined( 'ABSPATH' ) || exit;

return array(
	'dependencies' => array( 'wp-blocks', 'wp-element', 'wp-block-editor', 'wp-components', 'wp-server-side-render', 'wp-i18n', 'wp-data', 'wp-core-data' ),
	'version'      => '0.1.0',
);
