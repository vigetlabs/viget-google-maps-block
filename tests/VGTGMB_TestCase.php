<?php
/**
 * Shared base test case.
 *
 * @package Viget\GoogleMapsBlock
 */

use Viget\GoogleMapsBlock\Settings;

/**
 * Shared base test case.
 */
abstract class VGTGMB_TestCase extends WP_UnitTestCase {

	/**
	 * Saves settings over the defaults.
	 *
	 * @param array $settings Settings to save.
	 *
	 * @return void
	 */
	protected function set_settings( array $settings ): void {
		update_option( Settings::OPTION_NAME, array_merge( Settings::defaults(), $settings ) );
		vgtgmb()->settings->flush();
	}

	/**
	 * Resets settings after each test.
	 *
	 * @return void
	 */
	public function tear_down() {
		delete_option( Settings::OPTION_NAME );
		vgtgmb()->settings->flush();
		parent::tear_down();
	}
}
