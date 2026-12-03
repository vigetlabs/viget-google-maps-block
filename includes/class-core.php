<?php
/**
 * Core class
 *
 * @package Viget\GoogleMapsBlock
 */

namespace Viget\GoogleMapsBlock;

/**
 * Core class
 */
class Core {

	/**
	 * Instance of this class.
	 *
	 * @var Core|null
	 */
	private static ?Core $instance = null;

	/**
	 * Settings instance.
	 *
	 * @var Settings|null
	 */
	public ?Settings $settings = null;

	/**
	 * Get the singleton instance.
	 *
	 * @return Core
	 */
	public static function get_instance(): Core {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}

		return self::$instance;
	}

	/**
	 * Constructor.
	 */
	private function __construct() {
		$this->init();
	}

	/**
	 * Load classes and register hooks.
	 *
	 * @return void
	 */
	private function init(): void {
		require_once VGTGMB_PLUGIN_PATH . 'includes/class-settings.php';
		require_once VGTGMB_PLUGIN_PATH . 'includes/class-github-plugin-updater.php';

		$this->settings = new Settings();

		add_action( 'init', [ $this, 'load_textdomain' ] );

		if ( is_admin() || wp_doing_cron() ) {
			new GitHub_Plugin_Updater( VGTGMB_PLUGIN_FILE, 'vigetlabs', 'viget-google-maps-block' );
		}
	}

	/**
	 * Load translations.
	 *
	 * @return void
	 */
	public function load_textdomain(): void {
		load_plugin_textdomain( 'viget-google-maps-block', false, dirname( plugin_basename( VGTGMB_PLUGIN_FILE ) ) . '/languages' );
	}

	/**
	 * Activation hook.
	 *
	 * @return void
	 */
	public static function activate(): void {
		Settings::add_defaults();
	}

	/**
	 * Deactivation hook.
	 *
	 * @return void
	 */
	public static function deactivate(): void {
		wp_clear_scheduled_hook( 'vgtgmb_process_queue' );
	}
}
