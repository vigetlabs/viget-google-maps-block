<?php
/**
 * Helpers for Viget Google Maps Block
 *
 * @package Viget\GoogleMapsBlock
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! function_exists( 'vgtgmb' ) ) {
	/**
	 * Return the Viget Google Maps Block core instance.
	 *
	 * @return Viget\GoogleMapsBlock\Core
	 */
	function vgtgmb(): Viget\GoogleMapsBlock\Core {
		if ( ! class_exists( Viget\GoogleMapsBlock\Core::class ) ) {
			require_once VGTGMB_PLUGIN_PATH . 'includes/class-core.php';
		}
		return Viget\GoogleMapsBlock\Core::get_instance();
	}
}
