<?php
/**
 * Geometry tests.
 *
 * @package Viget\GoogleMapsBlock
 */

use Viget\GoogleMapsBlock\Geometry;

/**
 * Geometry tests.
 */
class GeometryTest extends VGTGMB_TestCase {

	/**
	 * parse_bounds() validates and orders values.
	 */
	public function test_parse_bounds(): void {
		$this->assertSame( [ 1.0, 2.0, 3.0, 4.0 ], Geometry::parse_bounds( '1,2,3,4' ) );
		$this->assertNull( Geometry::parse_bounds( '3,2,1,4' ) );
		$this->assertNull( Geometry::parse_bounds( 'a,b,c,d' ) );
		$this->assertNull( Geometry::parse_bounds( '' ) );
	}

	/**
	 * Bounds crossing the antimeridian still contain points on both sides.
	 */
	public function test_antimeridian(): void {
		$bounds = [ -10.0, 170.0, 10.0, -170.0 ];

		$this->assertTrue( Geometry::point_in_bounds( [ 0.0, 175.0 ], $bounds ) );
		$this->assertTrue( Geometry::point_in_bounds( [ 0.0, -175.0 ], $bounds ) );
		$this->assertFalse( Geometry::point_in_bounds( [ 0.0, 0.0 ], $bounds ) );
	}

	/**
	 * Polygons overlap bounds by vertex, by corner or by crossing edges.
	 */
	public function test_polygon_intersects_bounds(): void {
		$square = [ [ [ 0.0, 0.0 ], [ 0.0, 10.0 ], [ 10.0, 10.0 ], [ 10.0, 0.0 ] ] ];

		$this->assertTrue( Geometry::polygon_intersects_bounds( $square, [ 5.0, 5.0, 20.0, 20.0 ] ), 'Vertex inside view.' );
		$this->assertTrue( Geometry::polygon_intersects_bounds( $square, [ 2.0, 2.0, 3.0, 3.0 ] ), 'View inside polygon.' );
		$this->assertTrue( Geometry::polygon_intersects_bounds( $square, [ -5.0, 4.0, 15.0, 6.0 ] ), 'Edges cross.' );
		$this->assertFalse( Geometry::polygon_intersects_bounds( $square, [ 20.0, 20.0, 30.0, 30.0 ] ), 'Apart.' );

		$triangle = [ [ [ 0.0, 0.0 ], [ 0.0, 10.0 ], [ 10.0, 0.0 ] ] ];
		$this->assertFalse( Geometry::polygon_intersects_bounds( $triangle, [ 8.0, 8.0, 9.0, 9.0 ] ), 'Inside the bbox but outside the triangle.' );
	}

	/**
	 * distance_km() matches a known distance.
	 */
	public function test_distance(): void {
		// New York to Los Angeles is about 3,936 km.
		$this->assertEqualsWithDelta( 3936, Geometry::distance_km( [ 40.7128, -74.006 ], [ 34.0522, -118.2437 ] ), 10 );
		$this->assertSame( 0.0, Geometry::distance_to_bounds_km( [ 1.0, 1.0 ], [ 0.0, 0.0, 2.0, 2.0 ] ) );
	}

	/**
	 * from_geojson() flips coordinates to [ lat, lng ].
	 */
	public function test_from_geojson(): void {
		$rings = Geometry::from_geojson(
			[
				'type'        => 'Polygon',
				'coordinates' => [ [ [ -80.0, 40.0 ], [ -79.0, 40.0 ], [ -79.0, 41.0 ], [ -80.0, 40.0 ] ] ],
			]
		);

		$this->assertSame( [ 40.0, -80.0 ], $rings[0][0] );
	}

	/**
	 * bounds_center() handles bounds across the antimeridian.
	 */
	public function test_bounds_center(): void {
		$this->assertEqualsWithDelta( [ 41.1, -81.5 ], Geometry::bounds_center( [ 41.0, -81.6, 41.2, -81.4 ] ), 0.0001 );
		$this->assertEqualsWithDelta( [ 0.0, 180.0 ], Geometry::bounds_center( [ -1.0, 170.0, 1.0, -170.0 ] ), 0.0001 );
		$this->assertEqualsWithDelta( [ 0.0, -175.0 ], Geometry::bounds_center( [ -1.0, 175.0, 1.0, -165.0 ] ), 0.0001 );
	}
}
