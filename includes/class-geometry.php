<?php
/**
 * Geometry class
 *
 * @package Viget\GoogleMapsBlock
 */

namespace Viget\GoogleMapsBlock;

/**
 * Bounds and polygon math. Bounds are [ south, west, north, east ]; points and rings are [ lat, lng ].
 */
class Geometry {

	/**
	 * Earth radius in kilometers.
	 */
	const EARTH_RADIUS_KM = 6371.0088;

	/**
	 * Parse "south,west,north,east" into bounds.
	 *
	 * @param mixed $value Raw value.
	 *
	 * @return float[]|null
	 */
	public static function parse_bounds( mixed $value ): ?array {
		$parts = \is_array( $value ) ? array_values( $value ) : explode( ',', (string) $value );

		if ( 4 !== \count( $parts ) || \count( array_filter( $parts, 'is_numeric' ) ) !== 4 ) {
			return null;
		}

		[ $south, $west, $north, $east ] = array_map( 'floatval', $parts );

		if ( $south > $north || abs( $south ) > 90 || abs( $north ) > 90 || abs( $west ) > 180 || abs( $east ) > 180 ) {
			return null;
		}

		return [ $south, $west, $north, $east ];
	}

	/**
	 * Parse "lat,lng" into a point.
	 *
	 * @param mixed $value Raw value.
	 *
	 * @return float[]|null
	 */
	public static function parse_point( mixed $value ): ?array {
		$parts = \is_array( $value ) ? array_values( $value ) : explode( ',', (string) $value );

		if ( 2 !== \count( $parts ) || ! is_numeric( $parts[0] ) || ! is_numeric( $parts[1] ) ) {
			return null;
		}

		$lat = (float) $parts[0];
		$lng = (float) $parts[1];

		return abs( $lat ) <= 90 && abs( $lng ) <= 180 ? [ $lat, $lng ] : null;
	}

	/**
	 * Whether a longitude falls inside a west/east span, allowing for the antimeridian.
	 *
	 * @param float $lng  Longitude.
	 * @param float $west West edge.
	 * @param float $east East edge.
	 *
	 * @return bool
	 */
	public static function lng_in_span( float $lng, float $west, float $east ): bool {
		return $west <= $east ? $lng >= $west && $lng <= $east : $lng >= $west || $lng <= $east;
	}

	/**
	 * Whether a point is inside bounds.
	 *
	 * @param float[] $point  Point.
	 * @param float[] $bounds Bounds.
	 *
	 * @return bool
	 */
	public static function point_in_bounds( array $point, array $bounds ): bool {
		return $point[0] >= $bounds[0] && $point[0] <= $bounds[2] && self::lng_in_span( $point[1], $bounds[1], $bounds[3] );
	}

	/**
	 * Whether two bounds overlap.
	 *
	 * @param float[] $a Bounds.
	 * @param float[] $b Bounds.
	 *
	 * @return bool
	 */
	public static function bounds_intersect( array $a, array $b ): bool {
		if ( $a[0] > $b[2] || $a[2] < $b[0] ) {
			return false;
		}

		foreach ( self::split_bounds( $a ) as $part_a ) {
			foreach ( self::split_bounds( $b ) as $part_b ) {
				if ( $part_a[1] <= $part_b[3] && $part_a[3] >= $part_b[1] ) {
					return true;
				}
			}
		}

		return false;
	}

	/**
	 * Split bounds that cross the antimeridian into two.
	 *
	 * @param float[] $bounds Bounds.
	 *
	 * @return array[]
	 */
	public static function split_bounds( array $bounds ): array {
		if ( $bounds[1] <= $bounds[3] ) {
			return [ $bounds ];
		}

		return [
			[ $bounds[0], $bounds[1], $bounds[2], 180.0 ],
			[ $bounds[0], -180.0, $bounds[2], $bounds[3] ],
		];
	}

	/**
	 * Whether a polygon (list of rings) overlaps bounds.
	 *
	 * @param array   $polygon Rings of [ lat, lng ] points.
	 * @param float[] $bounds  Bounds.
	 *
	 * @return bool
	 */
	public static function polygon_intersects_bounds( array $polygon, array $bounds ): bool {
		foreach ( $polygon as $ring ) {
			foreach ( $ring as $point ) {
				if ( self::point_in_bounds( $point, $bounds ) ) {
					return true;
				}
			}
		}

		foreach ( self::split_bounds( $bounds ) as $part ) {
			$corners = [ [ $part[0], $part[1] ], [ $part[0], $part[3] ], [ $part[2], $part[1] ], [ $part[2], $part[3] ] ];

			foreach ( $corners as $corner ) {
				if ( self::point_in_polygon( $corner, $polygon ) ) {
					return true;
				}
			}

			$edges = [
				[ $corners[0], $corners[1] ],
				[ $corners[1], $corners[3] ],
				[ $corners[3], $corners[2] ],
				[ $corners[2], $corners[0] ],
			];

			foreach ( $polygon as $ring ) {
				$count = \count( $ring );

				for ( $i = 0; $i < $count; $i++ ) {
					$a = $ring[ $i ];
					$b = $ring[ ( $i + 1 ) % $count ];

					foreach ( $edges as $edge ) {
						if ( self::segments_intersect( $a, $b, $edge[0], $edge[1] ) ) {
							return true;
						}
					}
				}
			}
		}

		return false;
	}

	/**
	 * Even-odd point in polygon test. Holes are handled by the even-odd rule across rings.
	 *
	 * @param float[] $point   Point.
	 * @param array   $polygon Rings.
	 *
	 * @return bool
	 */
	public static function point_in_polygon( array $point, array $polygon ): bool {
		$inside    = false;
		[ $y, $x ] = $point;

		foreach ( $polygon as $ring ) {
			$count = \count( $ring );

			for ( $i = 0, $j = $count - 1; $i < $count; $j = $i++ ) {
				[ $yi, $xi ] = $ring[ $i ];
				[ $yj, $xj ] = $ring[ $j ];

				if ( ( $yi > $y ) !== ( $yj > $y ) && $x < ( $xj - $xi ) * ( $y - $yi ) / ( 0.0 === (float) ( $yj - $yi ) ? 1e-12 : $yj - $yi ) + $xi ) {
					$inside = ! $inside;
				}
			}
		}

		return $inside;
	}

	/**
	 * Whether two segments intersect.
	 *
	 * @param float[] $p1 Segment A start.
	 * @param float[] $p2 Segment A end.
	 * @param float[] $p3 Segment B start.
	 * @param float[] $p4 Segment B end.
	 *
	 * @return bool
	 */
	public static function segments_intersect( array $p1, array $p2, array $p3, array $p4 ): bool {
		$d1 = self::cross( $p3, $p4, $p1 );
		$d2 = self::cross( $p3, $p4, $p2 );
		$d3 = self::cross( $p1, $p2, $p3 );
		$d4 = self::cross( $p1, $p2, $p4 );

		return ( ( $d1 > 0 && $d2 < 0 ) || ( $d1 < 0 && $d2 > 0 ) ) && ( ( $d3 > 0 && $d4 < 0 ) || ( $d3 < 0 && $d4 > 0 ) );
	}

	/**
	 * Cross product of (b - a) and (c - a).
	 *
	 * @param float[] $a Point.
	 * @param float[] $b Point.
	 * @param float[] $c Point.
	 *
	 * @return float
	 */
	private static function cross( array $a, array $b, array $c ): float {
		return ( $b[1] - $a[1] ) * ( $c[0] - $a[0] ) - ( $b[0] - $a[0] ) * ( $c[1] - $a[1] );
	}

	/**
	 * Center of bounds, across the antimeridian when west > east.
	 *
	 * @param float[] $bounds Bounds (s,w,n,e).
	 *
	 * @return float[] [lat, lng].
	 */
	public static function bounds_center( array $bounds ): array {
		[ $south, $west, $north, $east ] = $bounds;

		$span = $east >= $west ? $east - $west : $east + 360 - $west;
		$lng  = $west + $span / 2;

		return [ ( $south + $north ) / 2, $lng > 180 ? $lng - 360 : $lng ];
	}

	/**
	 * Great-circle distance in kilometers.
	 *
	 * @param float[] $a Point.
	 * @param float[] $b Point.
	 *
	 * @return float
	 */
	public static function distance_km( array $a, array $b ): float {
		$lat1 = deg2rad( $a[0] );
		$lat2 = deg2rad( $b[0] );
		$dlat = $lat2 - $lat1;
		$dlng = deg2rad( $b[1] - $a[1] );
		$h    = sin( $dlat / 2 ) ** 2 + cos( $lat1 ) * cos( $lat2 ) * sin( $dlng / 2 ) ** 2;

		return 2 * self::EARTH_RADIUS_KM * asin( min( 1, sqrt( $h ) ) );
	}

	/**
	 * Distance from a point to the nearest edge of bounds (0 when inside), in kilometers.
	 *
	 * @param float[] $point  Point.
	 * @param float[] $bounds Bounds.
	 *
	 * @return float
	 */
	public static function distance_to_bounds_km( array $point, array $bounds ): float {
		if ( self::point_in_bounds( $point, $bounds ) ) {
			return 0.0;
		}

		$lat = max( $bounds[0], min( $bounds[2], $point[0] ) );
		$lng = self::lng_in_span( $point[1], $bounds[1], $bounds[3] ) ? $point[1] : self::nearest_lng( $point[1], $bounds[1], $bounds[3] );

		return self::distance_km( $point, [ $lat, $lng ] );
	}

	/**
	 * The west or east edge nearest to a longitude.
	 *
	 * @param float $lng  Longitude.
	 * @param float $west West edge.
	 * @param float $east East edge.
	 *
	 * @return float
	 */
	private static function nearest_lng( float $lng, float $west, float $east ): float {
		$to_west = fmod( $west - $lng + 540, 360 ) - 180;
		$to_east = fmod( $east - $lng + 540, 360 ) - 180;

		return abs( $to_west ) <= abs( $to_east ) ? $west : $east;
	}

	/**
	 * Bounds of a polygon.
	 *
	 * @param array $polygon Rings.
	 *
	 * @return float[]|null
	 */
	public static function polygon_bounds( array $polygon ): ?array {
		$lats = [];
		$lngs = [];

		foreach ( $polygon as $ring ) {
			foreach ( $ring as $point ) {
				$lats[] = $point[0];
				$lngs[] = $point[1];
			}
		}

		return $lats ? [ min( $lats ), min( $lngs ), max( $lats ), max( $lngs ) ] : null;
	}

	/**
	 * Convert GeoJSON Polygon/MultiPolygon coordinates ([ lng, lat ]) into rings of [ lat, lng ].
	 * Coordinates are rounded to keep stored polygons small.
	 *
	 * @param array $geojson GeoJSON geometry.
	 *
	 * @return array
	 */
	public static function from_geojson( array $geojson ): array {
		$polygons = match ( $geojson['type'] ?? '' ) {
			'Polygon'      => [ $geojson['coordinates'] ?? [] ],
			'MultiPolygon' => $geojson['coordinates'] ?? [],
			default        => [],
		};

		$rings = [];

		foreach ( $polygons as $polygon ) {
			foreach ( (array) $polygon as $ring ) {
				$points = [];

				foreach ( (array) $ring as $coordinate ) {
					if ( isset( $coordinate[0], $coordinate[1] ) ) {
						$points[] = [ round( (float) $coordinate[1], 4 ), round( (float) $coordinate[0], 4 ) ];
					}
				}

				if ( \count( $points ) >= 3 ) {
					$rings[] = $points;
				}
			}
		}

		return $rings;
	}
}
