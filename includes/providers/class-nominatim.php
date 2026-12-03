<?php
/**
 * Nominatim provider
 *
 * @package Viget\GoogleMapsBlock
 */

namespace Viget\GoogleMapsBlock\Providers;

use Viget\GoogleMapsBlock\Geometry;
use Viget\GoogleMapsBlock\Location;
use Viget\GoogleMapsBlock\Location_Data;

/**
 * OpenStreetMap Nominatim. Used for city and state/province boundaries, and as a fallback geocoder.
 * Data © OpenStreetMap contributors, ODbL. Policy: one request a second, identifying user agent.
 */
class Nominatim implements Provider {

	/**
	 * Endpoint.
	 */
	const ENDPOINT = 'https://nominatim.openstreetmap.org/search';

	/**
	 * Get provider ID.
	 *
	 * @return string
	 */
	public function get_id(): string {
		return 'nominatim';
	}

	/**
	 * Get label.
	 *
	 * @return string
	 */
	public function get_label(): string {
		return __( 'OpenStreetMap (Nominatim)', 'viget-google-maps-block' );
	}

	/**
	 * Always available.
	 *
	 * @return bool
	 */
	public function is_configured(): bool {
		return true;
	}

	/**
	 * Get min interval.
	 *
	 * @return float
	 */
	public function get_min_interval(): float {
		return 1.1;
	}

	/**
	 * Geocode an address.
	 *
	 * @param string $address Address.
	 * @param array  $context Context.
	 *
	 * @return array|\WP_Error
	 */
	public function geocode( string $address, array $context = [] ): array|\WP_Error {
		$precision = $context['precision'] ?? Location::PRECISION_POINT;
		$fields    = $context['fields'] ?? [];
		$args      = [
			'format'          => 'jsonv2',
			'limit'           => 1,
			'addressdetails'  => 0,
			'accept-language' => substr( determine_locale(), 0, 2 ),
		];

		if ( ! empty( $context['boundary'] ) ) {
			$args['polygon_geojson']   = 1;
			$args['polygon_threshold'] = 0.005;
		}

		if ( ! empty( $context['country'] ) ) {
			$args['countrycodes'] = strtolower( $context['country'] );
		}

		if ( Location::PRECISION_CITY === $precision && ! empty( $fields['city'] ) ) {
			$args['city']  = $fields['city'];
			$args['state'] = self::region_name( $fields['region'] ?? '', $context['country'] ?? '' );
		} elseif ( Location::PRECISION_REGION === $precision && ! empty( $fields['region'] ) ) {
			$args['state'] = self::region_name( $fields['region'], $context['country'] ?? '' );
		} else {
			$args['q'] = $address;
		}

		/**
		 * Filters the user agent sent to Nominatim. Its usage policy requires one that identifies the site.
		 *
		 * @param string $user_agent User agent.
		 */
		$user_agent = (string) apply_filters( 'vgtgmb_nominatim_user_agent', 'Viget Google Maps Block/' . VGTGMB_VERSION . ' (' . home_url( '/' ) . ')' );

		$response = wp_remote_get(
			add_query_arg( array_map( 'rawurlencode', array_filter( $args, static fn( $value ) => '' !== $value ) ), self::ENDPOINT ),
			[
				'timeout'    => 15,
				'user-agent' => $user_agent,
			]
		);

		if ( is_wp_error( $response ) ) {
			return new \WP_Error( 'http', $response->get_error_message() );
		}

		$code = (int) wp_remote_retrieve_response_code( $response );

		if ( 429 === $code ) {
			return new \WP_Error( 'quota', __( 'Rate limited.', 'viget-google-maps-block' ) );
		}

		if ( 403 === $code ) {
			return new \WP_Error( 'denied', __( 'Access denied.', 'viget-google-maps-block' ) );
		}

		if ( 200 !== $code ) {
			/* translators: %d: HTTP status code. */
			return new \WP_Error( 'http', sprintf( __( 'HTTP %d', 'viget-google-maps-block' ), $code ) );
		}

		$result = json_decode( (string) wp_remote_retrieve_body( $response ), true )[0] ?? null;

		if ( ! isset( $result['lat'], $result['lon'] ) ) {
			return new \WP_Error( 'not_found', __( 'No results.', 'viget-google-maps-block' ) );
		}

		$box     = $result['boundingbox'] ?? null;
		$polygon = isset( $result['geojson'] ) ? Geometry::from_geojson( (array) $result['geojson'] ) : [];
		$bounds  = $polygon ? Geometry::polygon_bounds( $polygon ) : ( $box ? [ (float) $box[0], (float) $box[2], (float) $box[1], (float) $box[3] ] : null );
		$is_area = \in_array( $result['addresstype'] ?? '', [ 'city', 'town', 'village', 'hamlet', 'municipality', 'county', 'state', 'province', 'region', 'suburb', 'postcode', 'country' ], true );

		return [
			'lat'       => (float) $result['lat'],
			'lng'       => (float) $result['lon'],
			'precision' => Location::PRECISION_POINT === $precision && $is_area ? Location::PRECISION_CITY : $precision,
			'bounds'    => $bounds,
			'polygon'   => $polygon,
			'place_id'  => '',
			'label'     => (string) ( $result['display_name'] ?? '' ),
			'expires'   => false,
		];
	}

	/**
	 * Expand common US state and Canadian province codes, which Nominatim's state search needs.
	 *
	 * @param string $region  Region code or name.
	 * @param string $country Country code.
	 *
	 * @return string
	 */
	public static function region_name( string $region, string $country ): string {
		$names = Location_Data::subdivisions( $country );

		return $names[ strtoupper( $region ) ] ?? $region;
	}
}
