<?php
/**
 * Provider interface
 *
 * @package Viget\GoogleMapsBlock
 */

namespace Viget\GoogleMapsBlock\Providers;

/**
 * A geocoding provider.
 *
 * Each geocode() call returns a result array or a WP_Error. Results:
 *   lat, lng       Center point.
 *   precision      point, city or region.
 *   bounds         Optional [ south, west, north, east ].
 *   polygon        Optional rings of [ lat, lng ].
 *   place_id       Optional provider place ID.
 *   label          Formatted address.
 *   expires        Whether the terms limit how long the result may be stored.
 *
 * Error codes: not_found, quota, denied, invalid, http.
 */
interface Provider {

	/**
	 * Provider ID.
	 *
	 * @return string
	 */
	public function get_id(): string;

	/**
	 * Human-readable name.
	 *
	 * @return string
	 */
	public function get_label(): string;

	/**
	 * Whether the provider has what it needs (keys etc).
	 *
	 * @return bool
	 */
	public function is_configured(): bool;

	/**
	 * Minimum seconds between requests.
	 *
	 * @return float
	 */
	public function get_min_interval(): float;

	/**
	 * Geocode an address.
	 *
	 * @param string $address Address.
	 * @param array  $context {
	 *     What's being looked up.
	 *
	 *     @type string $precision Precision wanted: point, city or region.
	 *     @type array  $fields    Location fields, for structured queries.
	 *     @type string $country   Two-letter country code.
	 *     @type bool   $boundary  Whether a boundary polygon is wanted.
	 * }
	 *
	 * @return array|\WP_Error
	 */
	public function geocode( string $address, array $context = [] ): array|\WP_Error;
}
