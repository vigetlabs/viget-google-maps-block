<?php
/**
 * Location tests.
 *
 * @package Viget\GoogleMapsBlock
 */

use Viget\GoogleMapsBlock\Location;

/**
 * Location tests.
 */
class LocationTest extends VGTGMB_TestCase {

	/**
	 * Fields for a location.
	 *
	 * @param array $fields Overrides.
	 *
	 * @return array
	 */
	private function fields( array $fields = [] ): array {
		return array_merge( array_fill_keys( array_keys( Location::FIELDS ), '' ), $fields );
	}

	/**
	 * PO boxes are recognized.
	 */
	public function test_po_boxes(): void {
		foreach ( [ 'PO Box 94', 'P.O. Box 12', 'P. O. Box 80045  Towerlane RPO', 'PO  Box 2372', 'Post Office Box 1', 'C.P. 123' ] as $street ) {
			$this->assertTrue( Location::is_po_box( $street ), $street );
		}

		foreach ( [ '175 Falcon Dr', '2701 Eastern Blvd', '12 Boxwood Ln' ] as $street ) {
			$this->assertFalse( Location::is_po_box( $street ), $street );
		}
	}

	/**
	 * Precision follows the address: manual > street > city > state > none.
	 */
	public function test_target_precision(): void {
		$this->assertSame(
			Location::PRECISION_POINT,
			Location::get_target_precision(
				$this->fields(
					[
						'lat' => '1',
						'lng' => '2',
					]
				)
			)
		);
		$this->assertSame(
			Location::PRECISION_POINT,
			Location::get_target_precision(
				$this->fields(
					[
						'street' => '1 Main St',
						'city'   => 'Akron',
						'region' => 'OH',
					]
				)
			)
		);
		$this->assertSame(
			Location::PRECISION_CITY,
			Location::get_target_precision(
				$this->fields(
					[
						'street' => 'PO Box 1',
						'city'   => 'Akron',
						'region' => 'OH',
					]
				)
			)
		);
		$this->assertSame(
			Location::PRECISION_CITY,
			Location::get_target_precision(
				$this->fields(
					[
						'city'   => 'Akron',
						'region' => 'OH',
					]
				)
			)
		);
		$this->assertSame( Location::PRECISION_REGION, Location::get_target_precision( $this->fields( [ 'region' => 'OH' ] ) ) );
		$this->assertSame(
			Location::PRECISION_NONE,
			Location::get_target_precision(
				$this->fields(
					[
						'street' => '1 Main St',
						'city'   => 'Akron',
					]
				)
			)
		);
	}

	/**
	 * Without the state requirement, a city and country are enough.
	 */
	public function test_requires_region_filter(): void {
		add_filter( 'vgtgmb_requires_region', '__return_false' );

		$this->assertSame(
			Location::PRECISION_CITY,
			Location::get_target_precision(
				$this->fields(
					[
						'city'    => 'Paris',
						'country' => 'FR',
					]
				)
			)
		);
	}

	/**
	 * Fields are sanitized.
	 */
	public function test_sanitize(): void {
		$this->assertSame( '', Location::sanitize_field( 'lat', '91' ) );
		$this->assertSame( '45.5', Location::sanitize_field( 'lat', ' 45.5 ' ) );
		$this->assertSame( 'https://www.example.org', Location::sanitize_field( 'website', 'www.example.org' ) );
		$this->assertSame( 'US', Location::sanitize_field( 'country', 'us' ) );
	}

	/**
	 * Existing post types can map their own meta keys.
	 */
	public function test_field_mapping(): void {
		add_filter(
			'vgtgmb_location_fields',
			static fn( $fields, $post_type ) => 'page' === $post_type ? array_merge( $fields, [ 'city' => 'town' ] ) : $fields,
			10,
			2
		);

		$this->assertSame( 'town', Location::fields( 'page' )['city'] );
		$this->assertSame( '_vgtgmb_city', Location::fields( 'vgtgmb_location' )['city'] );
	}

	/**
	 * Address lines and directions.
	 */
	public function test_address_and_directions(): void {
		$fields = $this->fields(
			[
				'street' => '1 Main St',
				'city'   => 'Akron',
				'region' => 'OH',
				'postal' => '44308',
			]
		);

		$this->assertSame( [ '1 Main St', 'Akron, OH 44308' ], Location::address_lines( $fields ) );
		$this->assertStringContainsString(
			'destination=41.1%2C-81.5',
			Location::directions_url(
				$fields,
				[
					'precision' => 'point',
					'lat'       => 41.1,
					'lng'       => -81.5,
				]
			)
		);
		$this->assertStringContainsString( 'Akron', Location::directions_url( $fields, [] ) );
	}
}
