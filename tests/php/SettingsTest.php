<?php
/**
 * Settings tests.
 *
 * @package Viget\GoogleMapsBlock
 */

use Viget\GoogleMapsBlock\Settings;

/**
 * Settings tests.
 */
class SettingsTest extends VGTGMB_TestCase {

	/**
	 * get_settings() fills in defaults.
	 */
	public function test_defaults(): void {
		$settings = vgtgmb()->settings->get_settings();

		$this->assertSame( [ 'vgtgmb_location' ], $settings['post_types'] );
		$this->assertTrue( vgtgmb()->settings->feature( 'clustering' ) );
		$this->assertSame( 30, $settings['geocode_ttl_days'] );
	}

	/**
	 * Environment variables override saved keys and lock the field.
	 */
	public function test_environment_overrides_saved_key(): void {
		$this->set_settings( [ 'map_id' => 'saved' ] );
		putenv( 'VGTGMB_MAP_ID=from-env' ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.runtime_configuration_putenv -- Test fixture.
		vgtgmb()->settings->flush();

		$this->assertSame( 'from-env', vgtgmb()->settings->get( 'map_id' ) );
		$this->assertTrue( Settings::is_locked( 'map_id' ) );

		putenv( 'VGTGMB_MAP_ID' ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.runtime_configuration_putenv -- Test fixture.
	}

	/**
	 * sanitize() only touches the submitted tab.
	 */
	public function test_sanitize_keeps_other_tabs(): void {
		$this->set_settings( [ 'browser_key' => 'abc' ] );

		$output = vgtgmb()->settings->sanitize(
			[
				'_tab'     => 'features',
				'features' => [ 'clustering' => '0' ],
			]
		);

		$this->assertSame( 'abc', $output['browser_key'] );
		$this->assertFalse( $output['features']['clustering'] );
		$this->assertTrue( $output['features']['url_state'] );
	}

	/**
	 * sanitize() handles update_option() calls without a tab.
	 */
	public function test_sanitize_without_tab(): void {
		$output = vgtgmb()->settings->sanitize(
			[
				'post_types'  => [ 'page' ],
				'batch_size'  => 500,
				'units'       => 'parsecs',
				'browser_key' => '<b>key</b>',
			]
		);

		$this->assertSame( [ 'page' ], $output['post_types'] );
		$this->assertSame( 100, $output['batch_size'] );
		$this->assertSame( 'mi', $output['units'] );
		$this->assertSame( 'key', $output['browser_key'] );
	}

	/**
	 * Custom tabs can be added.
	 */
	public function test_custom_tab(): void {
		add_filter( 'vgtgmb_settings_tabs', static fn( $tabs ) => $tabs + [ 'imis' => 'iMIS' ] );

		$this->assertArrayHasKey( 'imis', vgtgmb()->settings->get_tabs() );
	}
}
