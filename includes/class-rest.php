<?php
/**
 * REST class
 *
 * @package Viget\GoogleMapsBlock
 */

namespace Viget\GoogleMapsBlock;

/**
 * Public, cacheable endpoints for markers, results and search geocoding. No nonces, so page caches are safe.
 */
class REST {

	/**
	 * Namespace.
	 */
	const NAMESPACE = 'vgtgmb/v1';

	/**
	 * Constructor.
	 */
	public function __construct() {
		add_action( 'rest_api_init', [ $this, 'register_routes' ] );
	}

	/**
	 * Register routes.
	 *
	 * @return void
	 */
	public function register_routes(): void {
		$shared = [
			'source'     => [
				'type'    => 'string',
				'default' => '',
			],
			'post_types' => [
				'type'    => 'string',
				'default' => '',
			],
			'tax'        => [
				'type'    => 'string',
				'default' => '',
			],
			'filter_tax' => [
				'type'    => 'string',
				'default' => '',
			],
			'lang'       => [
				'type'    => 'string',
				'default' => '',
			],
			'v'          => [
				'type'    => 'string',
				'default' => '',
			],
		];

		register_rest_route(
			self::NAMESPACE,
			'/markers',
			[
				'methods'             => 'GET',
				'callback'            => [ $this, 'markers' ],
				'permission_callback' => '__return_true',
				'args'                => $shared,
			]
		);

		register_rest_route(
			self::NAMESPACE,
			'/results',
			[
				'methods'             => 'GET',
				'callback'            => [ $this, 'results' ],
				'permission_callback' => '__return_true',
				'args'                => $shared + [
					'filters'  => [
						'type'    => 'string',
						'default' => '',
					],
					'search'   => [
						'type'    => 'string',
						'default' => '',
					],
					'bounds'   => [
						'type'    => 'string',
						'default' => '',
					],
					'origin'   => [
						'type'    => 'string',
						'default' => '',
					],
					'ids'      => [
						'type'    => 'string',
						'default' => '',
					],
					'page'     => [
						'type'    => 'integer',
						'default' => 1,
						'minimum' => 1,
					],
					'per_page' => [
						'type'    => 'integer',
						'default' => 10,
						'minimum' => 1,
						'maximum' => Map::MAX_PER_PAGE,
					],
					'heading'  => [
						'type'    => 'string',
						'default' => 'h3',
						'enum'    => [ 'h2', 'h3', 'h4', 'h5', 'h6' ],
					],
					'features' => [
						'type'    => 'string',
						'default' => '',
					],
					'units'    => [
						'type'    => 'string',
						'default' => '',
					],
					'template' => [
						'type'    => 'string',
						'default' => '',
						'pattern' => '^([a-f0-9]{32})?$',
					],
				],
			]
		);

		register_rest_route(
			self::NAMESPACE,
			'/geocode',
			[
				'methods'             => 'GET',
				'callback'            => [ $this, 'geocode' ],
				'permission_callback' => '__return_true',
				'args'                => $shared + [
					'query'   => [
						'type'     => 'string',
						'required' => true,
					],
					'country' => [
						'type'    => 'string',
						'default' => '',
					],
				],
			]
		);
	}

	/**
	 * Switch WPML and gettext to the requested language.
	 *
	 * @param string $lang Language code.
	 *
	 * @return void
	 */
	private function switch_language( string $lang ): void {
		$lang = sanitize_key( $lang );

		if ( '' === $lang || ! has_filter( 'wpml_active_languages' ) ) {
			return;
		}

		$languages = (array) apply_filters( 'wpml_active_languages', null, [ 'skip_missing' => 0 ] ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WPML hook.

		if ( ! isset( $languages[ $lang ] ) ) {
			return;
		}

		do_action( 'wpml_switch_language', $lang ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WPML hook.

		if ( ! empty( $languages[ $lang ]['default_locale'] ) ) {
			switch_to_locale( $languages[ $lang ]['default_locale'] );
		}
	}

	/**
	 * Query args from a request.
	 *
	 * @param \WP_REST_Request $request Request.
	 *
	 * @return array
	 */
	public static function query_args( \WP_REST_Request $request ): array {
		$allowed    = Location::post_types();
		$post_types = array_values( array_intersect( array_filter( array_map( 'sanitize_key', explode( ',', (string) $request['post_types'] ) ) ), $allowed ) );
		$fixed      = Map::sanitize_tax( (array) json_decode( (string) $request['tax'], true ) );
		$filter_tax = array_unique( array_filter( array_map( 'sanitize_key', explode( ',', (string) $request['filter_tax'] ) ), 'taxonomy_exists' ) );

		// Args feed the markers cache key, so keep them to real, canonical values.
		sort( $post_types );
		sort( $filter_tax );
		ksort( $fixed );

		$args = [
			'source'            => vgtgmb()->sources->get( sanitize_key( (string) $request['source'] ) )->get_id(),
			'post_types'        => $post_types ? $post_types : $allowed,
			'tax'               => $fixed,
			'marker_taxonomies' => array_fill_keys( $filter_tax, true ),
		];

		$chosen = array_intersect_key( Map::sanitize_tax( (array) json_decode( (string) $request['filters'], true ) ), array_flip( $filter_tax ) );

		$args['tax']        = Map::merge_tax( $fixed, $chosen );
		$args['tax_chosen'] = (bool) $chosen;

		return $args;
	}

	/**
	 * GET /markers.
	 *
	 * @param \WP_REST_Request $request Request.
	 *
	 * @return \WP_REST_Response
	 */
	public function markers( \WP_REST_Request $request ): \WP_REST_Response {
		$this->switch_language( (string) $request['lang'] );

		$args    = self::query_args( $request );
		$version = Index::cache_version();

		// One transient per query, overwritten when the index changes.
		$key    = 'vgtgmb_markers_' . md5( (string) wp_json_encode( [ $args, Map::locale(), Map::features()['city_pins'] ?? false ] ) );
		$cached = get_transient( $key );

		if ( \is_array( $cached ) && ( $cached['v'] ?? '' ) === $version ) {
			$data = $cached['data'];
		} else {
			$data = Map::get_markers( $args );
			set_transient(
				$key,
				[
					'v'    => $version,
					'data' => $data,
				],
				DAY_IN_SECONDS
			);
		}

		$response = new \WP_REST_Response( $data );

		// The URL carries the cache version, so a long cache is safe.
		$response->header( 'Cache-Control', 'public, max-age=' . ( Index::cache_version() === $request['v'] ? DAY_IN_SECONDS : 300 ) );

		return $response;
	}

	/**
	 * GET /results.
	 *
	 * @param \WP_REST_Request $request Request.
	 *
	 * @return \WP_REST_Response
	 */
	public function results( \WP_REST_Request $request ): \WP_REST_Response {
		$this->switch_language( (string) $request['lang'] );

		$args             = self::query_args( $request );
		$args['search']   = sanitize_text_field( (string) $request['search'] );
		$args['bounds']   = Geometry::parse_bounds( (string) $request['bounds'] );
		$args['origin']   = Geometry::parse_point( (string) $request['origin'] );
		$args['page']     = (int) $request['page'];
		$args['per_page'] = (int) $request['per_page'];

		if ( '' !== (string) $request['ids'] ) {
			$args['post__in'] = array_filter( array_map( 'absint', explode( ',', (string) $request['ids'] ) ) );
		}

		$features = [];

		foreach ( array_filter( explode( ',', (string) $request['features'] ) ) as $off ) {
			$features[ sanitize_key( $off ) ] = false;
		}

		$units = \in_array( $request['units'], [ 'mi', 'km' ], true ) ? $request['units'] : (string) vgtgmb()->settings->get( 'units' );

		$response = new \WP_REST_Response(
			Map::get_results(
				$args,
				[
					'heading'  => (string) $request['heading'],
					'features' => Map::features( $features ),
					'units'    => $units,
					'template' => (string) $request['template'],
				]
			)
		);

		$response->header( 'Cache-Control', 'public, max-age=300' );

		return $response;
	}

	/**
	 * GET /geocode. Rate limited per visitor; cached results don't count.
	 *
	 * @param \WP_REST_Request $request Request.
	 *
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function geocode( \WP_REST_Request $request ) {
		$this->switch_language( (string) $request['lang'] );

		$query = trim( sanitize_text_field( (string) $request['query'] ) );

		if ( '' === $query || mb_strlen( $query ) > 200 ) {
			return new \WP_Error( 'vgtgmb_invalid', __( 'Enter a city, address or postal code.', 'viget-google-maps-block' ), [ 'status' => 400 ] );
		}

		$country = strtoupper( substr( sanitize_key( (string) $request['country'] ), 0, 2 ) );
		$args    = self::query_args( $request );
		$cache   = 'vgtgmb_search_' . md5( (string) wp_json_encode( [ strtolower( $query ), $country, $args['post_types'], Index::cache_version() ] ) );
		$result  = get_transient( $cache );

		if ( ! \is_array( $result ) ) {
			$result = $this->find_place( $query, $country, $args );

			// A fallback from an error or rate limit isn't cached, so the next visitor gets a real lookup.
			if ( empty( $result['fallback'] ) ) {
				set_transient( $cache, $result, 'text' === $result['type'] ? HOUR_IN_SECONDS : 30 * DAY_IN_SECONDS );
			}

			unset( $result['fallback'] );
		}

		$response = new \WP_REST_Response( $result );
		$response->header( 'Cache-Control', 'public, max-age=' . ( 'text' === $result['type'] ? 300 : HOUR_IN_SECONDS ) );

		return $response;
	}

	/**
	 * Resolve a search: the site's own locations first, then the geocoder, then a keyword search.
	 * Provider problems are logged and never shown to visitors.
	 *
	 * @param string $query   Search text.
	 * @param string $country Country code.
	 * @param array  $args    Query args.
	 *
	 * @return array { type: place|text, lat?, lng?, bounds?, label, fallback? }
	 */
	private function find_place( string $query, string $country, array $args ): array {
		$local = vgtgmb()->sources->get( $args['source'] ?? '' )->find_place( $query, $args );

		if ( $local ) {
			return [ 'type' => 'place' ] + $local;
		}

		if ( $this->within_rate_limit() ) {
			$result = vgtgmb()->geocoder->geocode(
				$query,
				[
					'country' => $country,
					'search'  => true,
					'wait'    => false,
				]
			);

			if ( ! is_wp_error( $result ) ) {
				return [
					'type'   => 'place',
					'lat'    => $result['lat'],
					'lng'    => $result['lng'],
					'bounds' => $result['bounds'] ?? null,
					'label'  => $result['label'] ?? $query,
				];
			}

			if ( 'not_found' === $result->get_error_code() ) {
				return [
					'type'  => 'text',
					'label' => $query,
				];
			}

			Log::add( 'search_error', $result->get_error_message(), [ 'code' => $result->get_error_code() ] );
		} else {
			Log::add( 'search_error', __( 'Visitor search rate limit reached.', 'viget-google-maps-block' ), [ 'code' => 'rate_limited' ] );
		}

		return [
			'type'     => 'text',
			'label'    => $query,
			'fallback' => true,
		];
	}

	/**
	 * Per-visitor search limit.
	 *
	 * @return bool
	 */
	private function within_rate_limit(): bool {
		/**
		 * Filters how many uncached searches a visitor can make a minute.
		 *
		 * @param int $limit Default 20.
		 */
		$limit = (int) apply_filters( 'vgtgmb_search_rate_limit', 20 );

		if ( $limit <= 0 ) {
			return true;
		}

		$ip    = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
		$key   = 'vgtgmb_rl_' . md5( $ip . wp_salt( 'nonce' ) );
		$count = (int) get_transient( $key );

		if ( $count >= $limit ) {
			return false;
		}

		set_transient( $key, $count + 1, MINUTE_IN_SECONDS );

		return true;
	}
}
