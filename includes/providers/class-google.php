<?php
/**
 * Google provider
 *
 * @package Viget\GoogleMapsBlock
 */

namespace Viget\GoogleMapsBlock\Providers;

use Viget\GoogleMapsBlock\Location;

/**
 * Google Geocoding API, with the server key.
 */
class Google implements Provider {

	/**
	 * Endpoint.
	 */
	const ENDPOINT = 'https://maps.googleapis.com/maps/api/geocode/json';

	/**
	 * Result types that place a pin.
	 */
	const POINT_TYPES = [ 'street_address', 'premise', 'subpremise', 'route', 'intersection', 'establishment', 'point_of_interest', 'plus_code', 'street_number' ];

	/**
	 * Get provider ID.
	 *
	 * @return string
	 */
	public function get_id(): string {
		return 'google';
	}

	/**
	 * Get label.
	 *
	 * @return string
	 */
	public function get_label(): string {
		return __( 'Google', 'viget-google-maps-block' );
	}

	/**
	 * Server key.
	 *
	 * @return string
	 */
	public static function get_key(): string {
		/**
		 * Filters the server-side Geocoding API key.
		 *
		 * @param string $key Server key.
		 */
		return (string) apply_filters( 'vgtgmb_server_key', (string) vgtgmb()->settings->get( 'server_key' ) );
	}

	/**
	 * Whether a key is set.
	 *
	 * @return bool
	 */
	public function is_configured(): bool {
		return '' !== self::get_key();
	}

	/**
	 * Get min interval.
	 *
	 * @return float
	 */
	public function get_min_interval(): float {
		return 0.05;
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
		$args = [
			'address'  => $address,
			'key'      => self::get_key(),
			'language' => substr( determine_locale(), 0, 2 ),
		];

		if ( ! empty( $context['country'] ) ) {
			$args['components'] = 'country:' . $context['country'];
		}

		$response = wp_remote_get(
			add_query_arg( array_map( 'rawurlencode', $args ), self::ENDPOINT ),
			[ 'timeout' => 10 ]
		);

		if ( is_wp_error( $response ) ) {
			return new \WP_Error( 'http', $response->get_error_message() );
		}

		$body   = json_decode( (string) wp_remote_retrieve_body( $response ), true );
		$status = $body['status'] ?? 'UNKNOWN_ERROR';

		switch ( $status ) {
			case 'OK':
				break;
			case 'ZERO_RESULTS':
				return new \WP_Error( 'not_found', __( 'No results.', 'viget-google-maps-block' ) );
			case 'OVER_QUERY_LIMIT':
			case 'OVER_DAILY_LIMIT':
				return new \WP_Error( 'quota', $body['error_message'] ?? $status );
			case 'REQUEST_DENIED':
				return new \WP_Error( 'denied', $body['error_message'] ?? $status );
			case 'INVALID_REQUEST':
				return new \WP_Error( 'invalid', $body['error_message'] ?? $status );
			default:
				return new \WP_Error( 'http', $body['error_message'] ?? $status );
		}

		$result   = $body['results'][0] ?? [];
		$location = $result['geometry']['location'] ?? null;

		if ( ! isset( $location['lat'], $location['lng'] ) ) {
			return new \WP_Error( 'not_found', __( 'No results.', 'viget-google-maps-block' ) );
		}

		$types     = (array) ( $result['types'] ?? [] );
		$is_point  = 'APPROXIMATE' !== ( $result['geometry']['location_type'] ?? '' ) || array_intersect( $types, self::POINT_TYPES );
		$viewport  = $result['geometry']['viewport'] ?? null;
		$precision = $is_point ? Location::PRECISION_POINT : ( array_intersect( $types, [ 'administrative_area_level_1', 'country' ] ) ? Location::PRECISION_REGION : Location::PRECISION_CITY );

		return [
			'lat'       => (float) $location['lat'],
			'lng'       => (float) $location['lng'],
			'precision' => $precision,
			'bounds'    => $viewport ? [ (float) $viewport['southwest']['lat'], (float) $viewport['southwest']['lng'], (float) $viewport['northeast']['lat'], (float) $viewport['northeast']['lng'] ] : null,
			'place_id'  => (string) ( $result['place_id'] ?? '' ),
			'label'     => (string) ( $result['formatted_address'] ?? '' ),
			'expires'   => true,
		];
	}
}
