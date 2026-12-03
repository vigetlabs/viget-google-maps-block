<?php
/**
 * Plugin Name:       Viget Google Maps Block
 * Plugin URI:        https://github.com/vigetlabs/viget-google-maps-block
 * Description:       Google Maps blocks for any post type: background geocoding, clustering, search, "near me" and an accessible results list. FacetWP optional.
 * Version:           0.1.0
 * Requires at least: 6.6
 * Requires PHP:      8.2
 * Author:            Viget
 * Author URI:        https://www.viget.com/
 * License:           GPL v2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       viget-google-maps-block
 * Domain Path:       /languages
 *
 * @package Viget\GoogleMapsBlock
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'VGTGMB_VERSION', '0.1.0' );
define( 'VGTGMB_PLUGIN_FILE', __FILE__ );
define( 'VGTGMB_PLUGIN_PATH', plugin_dir_path( VGTGMB_PLUGIN_FILE ) );
define( 'VGTGMB_PLUGIN_URL', plugin_dir_url( VGTGMB_PLUGIN_FILE ) );

require_once VGTGMB_PLUGIN_PATH . 'includes/helpers.php';

register_activation_hook( VGTGMB_PLUGIN_FILE, [ Viget\GoogleMapsBlock\Core::class, 'activate' ] );
register_deactivation_hook( VGTGMB_PLUGIN_FILE, [ Viget\GoogleMapsBlock\Core::class, 'deactivate' ] );

// Initialize the plugin.
vgtgmb();
