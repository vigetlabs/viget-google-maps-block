<?php
/**
 * URL_State class
 *
 * @package Viget\GoogleMapsBlock
 */

namespace Viget\GoogleMapsBlock;

/**
 * Map position and search kept in the URL, so results can be shared and survive a reload.
 */
class URL_State {

	/**
	 * Query parameter for the visible map area.
	 */
	const BOUNDS = 'map_bounds';

	/**
	 * Query parameter for the search origin.
	 */
	const ORIGIN = 'map_near';

	/**
	 * Query parameter for the search text.
	 */
	const SEARCH = 'map_search';

	/**
	 * Map state from the current request.
	 *
	 * @return array { bounds: string, origin: string, search: string }
	 */
	public static function from_request(): array {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Read-only view state.
		return [
			'bounds' => isset( $_GET[ self::BOUNDS ] ) ? sanitize_text_field( wp_unslash( $_GET[ self::BOUNDS ] ) ) : '',
			'origin' => isset( $_GET[ self::ORIGIN ] ) ? sanitize_text_field( wp_unslash( $_GET[ self::ORIGIN ] ) ) : '',
			'search' => isset( $_GET[ self::SEARCH ] ) ? sanitize_text_field( wp_unslash( $_GET[ self::SEARCH ] ) ) : '',
		];
		// phpcs:enable
	}
}
