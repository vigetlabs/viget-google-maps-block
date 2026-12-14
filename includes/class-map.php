<?php
/**
 * Map class
 *
 * @package Viget\GoogleMapsBlock
 */

namespace Viget\GoogleMapsBlock;

/**
 * Builds map config, markers and results for blocks and the REST API.
 */
class Map {

	/**
	 * Most results per page.
	 */
	const MAX_PER_PAGE = 100;

	/**
	 * Source results per request, so the results and count blocks share one query.
	 *
	 * @var array
	 */
	private static array $results = [];

	/**
	 * Default block attributes for the parent Map block.
	 *
	 * @return array
	 */
	public static function default_attributes(): array {
		return [
			'source'           => '',
			'postTypes'        => [],
			'taxQuery'         => [],
			'filterTaxonomies' => [],
			'features'         => [],
			'perPage'          => 10,
			'units'            => '',
			'nearestCount'     => 5,
			'focusZoom'        => 12,
			'zoom'             => 4,
			'center'           => [
				'lat' => 39.5,
				'lng' => -98.35,
			],
			'useFacetWP'       => false,
		];
	}

	/**
	 * Merge block attributes over defaults and settings.
	 *
	 * @param array $attributes Block attributes.
	 *
	 * @return array
	 */
	public static function normalize_attributes( array $attributes ): array {
		$attributes = array_merge( self::default_attributes(), $attributes );
		$allowed    = Location::post_types();

		$attributes['postTypes'] = array_values( array_intersect( (array) $attributes['postTypes'], $allowed ) );

		if ( ! $attributes['postTypes'] ) {
			$attributes['postTypes'] = $allowed;
		}

		$attributes['units']      = \in_array( $attributes['units'], [ 'mi', 'km' ], true ) ? $attributes['units'] : (string) vgtgmb()->settings->get( 'units' );
		$attributes['perPage']    = min( self::MAX_PER_PAGE, max( 1, (int) $attributes['perPage'] ) );
		$attributes['features']   = self::features( (array) $attributes['features'] );
		$attributes['useFacetWP'] = ! empty( $attributes['useFacetWP'] ) && FacetWP::is_active();

		return $attributes;
	}

	/**
	 * Site features with a block's overrides. Blocks can only turn features off.
	 *
	 * @param array $overrides Feature => bool.
	 *
	 * @return array
	 */
	public static function features( array $overrides = [] ): array {
		$features = array_intersect_key( (array) vgtgmb()->settings->get( 'features' ), Settings::feature_choices() );

		foreach ( $overrides as $feature => $enabled ) {
			if ( isset( $features[ $feature ] ) && ! $enabled ) {
				$features[ $feature ] = false;
			}
		}

		/**
		 * Filters the features for a map.
		 *
		 * @param array $features  Feature => enabled.
		 * @param array $overrides The block's overrides.
		 */
		return array_map( 'boolval', (array) apply_filters( 'vgtgmb_features', $features, $overrides ) );
	}

	/**
	 * Browser key.
	 *
	 * @return string
	 */
	public static function browser_key(): string {
		/**
		 * Filters the browser API key.
		 *
		 * @param string $key Browser key.
		 */
		return (string) apply_filters( 'vgtgmb_browser_key', (string) vgtgmb()->settings->get( 'browser_key' ) );
	}

	/**
	 * Map ID, or Google's demo ID when none is set.
	 *
	 * @return string
	 */
	public static function map_id(): string {
		$map_id = (string) vgtgmb()->settings->get( 'map_id' );

		/**
		 * Filters the Map ID.
		 *
		 * @param string $map_id Map ID.
		 */
		$map_id = (string) apply_filters( 'vgtgmb_map_id', $map_id );

		return '' !== $map_id ? $map_id : 'DEMO_MAP_ID';
	}

	/**
	 * Maps API language and region for the current locale.
	 *
	 * @return array { language: string, region: string }
	 */
	public static function locale(): array {
		$locale = (string) apply_filters( 'wpml_current_language', null ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WPML hook.
		$locale = $locale ? $locale : determine_locale();
		$parts  = preg_split( '/[-_]/', $locale );

		return [
			'language' => strtolower( $parts[0] ?? 'en' ),
			'region'   => isset( $parts[1] ) ? strtoupper( $parts[1] ) : '',
		];
	}

	/**
	 * Frontend config for a map.
	 *
	 * @param array $attributes Normalized block attributes.
	 *
	 * @return array
	 */
	public static function get_config( array $attributes ): array {
		$locale = self::locale();
		$query  = self::get_query_args( $attributes );

		$config = [
			'apiKey'       => self::browser_key(),
			'mapId'        => self::map_id(),
			'language'     => $locale['language'],
			'region'       => $locale['region'],
			'endpoints'    => [
				'markers' => rest_url( REST::NAMESPACE . '/markers' ),
				'results' => rest_url( REST::NAMESPACE . '/results' ),
				'geocode' => rest_url( REST::NAMESPACE . '/geocode' ),
			],
			'query'        => [
				'source'     => $query['source'],
				'post_types' => implode( ',', $query['post_types'] ),
				'tax'        => $query['tax'] ? wp_json_encode( $query['tax'] ) : '',
				'filter_tax' => implode( ',', $query['filter_taxonomies'] ),
				'per_page'   => $attributes['perPage'],
				'lang'       => $locale['language'],
				'v'          => Index::cache_version(),
			],
			'features'     => $attributes['features'],
			'units'        => $attributes['units'],
			'nearestCount' => (int) $attributes['nearestCount'],
			'focusZoom'    => (int) $attributes['focusZoom'],
			'zoom'         => (int) $attributes['zoom'],
			'center'       => [
				'lat' => (float) ( $attributes['center']['lat'] ?? 39.5 ),
				'lng' => (float) ( $attributes['center']['lng'] ?? -98.35 ),
			],
			'facetwp'      => $attributes['useFacetWP'] ? [ 'facet' => FacetWP::FACET_NAME ] : false,
			'mapOptions'   => [],
			'strings'      => self::get_strings(),
		];

		/**
		 * Filters a map's frontend config. Never add the server key.
		 *
		 * @param array $config     Config.
		 * @param array $attributes Block attributes.
		 */
		return (array) apply_filters( 'vgtgmb_map_config', $config, $attributes );
	}

	/**
	 * Strings used by the map script. Script modules can't load JSON translations, so they're passed in config.
	 *
	 * @return array
	 */
	public static function get_strings(): array {
		$strings = [
			/* translators: %s: number of locations in the cluster. */
			'cluster'        => __( '%s locations. Zoom in.', 'viget-google-maps-block' ),
			/* translators: %s: location name. */
			'marker'         => __( '%s, show details', 'viget-google-maps-block' ),
			/* translators: %s: number of locations sharing the marker. */
			'cityMarker'     => __( '%s locations here, show details', 'viget-google-maps-block' ),
			/* translators: 1: position, 2: number of locations sharing the marker. */
			'memberCount'    => __( '%1$s of %2$s', 'viget-google-maps-block' ),
			'previousMember' => __( 'Previous location', 'viget-google-maps-block' ),
			'nextMember'     => __( 'Next location', 'viget-google-maps-block' ),
			'searchOrigin'   => __( 'Search location', 'viget-google-maps-block' ),
			'locating'       => __( 'Finding your location…', 'viget-google-maps-block' ),
			'locationDenied' => __( 'Location access was denied. Search by city, address or postal code instead.', 'viget-google-maps-block' ),
			'locationFailed' => __( 'Your location couldn’t be found. Search by city, address or postal code instead.', 'viget-google-maps-block' ),
			'searchEmpty'    => __( 'Enter a city, address or postal code.', 'viget-google-maps-block' ),
			'loading'        => __( 'Loading locations…', 'viget-google-maps-block' ),
			'loadError'      => __( 'Locations couldn’t be loaded. Please refresh the page.', 'viget-google-maps-block' ),
			'mapUnavailable' => __( 'The map couldn’t be loaded. All locations are listed below.', 'viget-google-maps-block' ),
			'closeInfo'      => __( 'Close', 'viget-google-maps-block' ),
			'nearYou'        => __( 'Your location', 'viget-google-maps-block' ),
		];

		/**
		 * Filters the strings used by the map script.
		 *
		 * @param array $strings Strings.
		 */
		return (array) apply_filters( 'vgtgmb_strings', $strings );
	}

	/**
	 * Source query args from block attributes.
	 *
	 * @param array $attributes Normalized block attributes.
	 *
	 * @return array
	 */
	public static function get_query_args( array $attributes ): array {
		return [
			'source'            => (string) $attributes['source'],
			'post_types'        => $attributes['postTypes'],
			'tax'               => self::sanitize_tax( (array) $attributes['taxQuery'] ),
			'filter_taxonomies' => array_values( array_filter( array_map( 'sanitize_key', (array) $attributes['filterTaxonomies'] ), 'taxonomy_exists' ) ),
			'per_page'          => $attributes['perPage'],
		];
	}

	/**
	 * Sanitize a taxonomy => term IDs map.
	 *
	 * @param array $tax Raw map.
	 *
	 * @return array
	 */
	public static function sanitize_tax( array $tax ): array {
		$clean = [];

		foreach ( $tax as $taxonomy => $terms ) {
			$taxonomy = sanitize_key( (string) $taxonomy );
			$terms    = array_values( array_filter( array_map( 'absint', (array) $terms ) ) );

			if ( $terms && taxonomy_exists( $taxonomy ) ) {
				$clean[ $taxonomy ] = $terms;
			}
		}

		return $clean;
	}

	/**
	 * Merge the block's fixed taxonomy query with a visitor's filter choices (AND across taxonomies).
	 *
	 * @param array $fixed   Block taxonomy query.
	 * @param array $chosen  Visitor choices.
	 *
	 * @return array
	 */
	public static function merge_tax( array $fixed, array $chosen ): array {
		foreach ( $chosen as $taxonomy => $terms ) {
			$fixed[ $taxonomy ] = isset( $fixed[ $taxonomy ] ) ? array_values( array_intersect( $fixed[ $taxonomy ], $terms ) ) : $terms;

			if ( ! $fixed[ $taxonomy ] ) {
				$fixed[ $taxonomy ] = [ 0 ];
			}
		}

		return $fixed;
	}

	/**
	 * Marker payload: pins plus markers referencing them by index. Locations placed by city
	 * share one marker per city, which lists them as members.
	 *
	 * @param array $args Source query args.
	 *
	 * @return array { pins: array[], markers: array[] }
	 */
	public static function get_markers( array $args ): array {
		$source  = vgtgmb()->sources->get( $args['source'] ?? '' );
		$markers = [];
		$cities  = [];

		foreach ( $source->get_markers( $args ) as $marker ) {
			if ( empty( $marker['area'] ) ) {
				$markers[] = $marker;
				continue;
			}

			$key = $marker['lat'] . ',' . $marker['lng'];

			if ( ! isset( $cities[ $key ] ) ) {
				$cities[ $key ] = \count( $markers );
				$markers[]      = $marker + [ 'members' => [] ];
			}

			$markers[ $cities[ $key ] ]['members'][] = $marker;
		}

		$pins   = [];
		$keys   = [];
		$output = [];

		foreach ( $markers as $marker ) {
			$members = $marker['members'] ?? [];

			if ( \count( $members ) > 1 ) {
				usort( $members, static fn( $a, $b ) => strnatcasecmp( $a['title'], $b['title'] ) );
				$marker = array_merge( $members[0], [ 'members' => $members ] );
			}

			/**
			 * Filters a marker's pin. Return null for the default pin, or an array with any of:
			 * url, width, height (image pin), or background, borderColor, glyphColor, scale (styled pin),
			 * plus className. The marker includes id, title, lat, lng and terms, plus area for a city
			 * marker and members when more than one location shares it.
			 *
			 * @param array|null $pin    Pin.
			 * @param array      $marker Marker data.
			 * @param array      $args   Query args.
			 */
			$pin = apply_filters( 'vgtgmb_marker', null, $marker, $args );
			$row = [ $marker['id'], $marker['lat'], $marker['lng'], $marker['title'] ];

			if ( \is_array( $pin ) && $pin ) {
				$key = md5( (string) wp_json_encode( $pin ) );

				if ( ! isset( $keys[ $key ] ) ) {
					$keys[ $key ] = \count( $pins );
					$pins[]       = $pin;
				}

				$row[] = $keys[ $key ];
			} else {
				$row[] = -1;
			}

			$row[] = $marker['terms'];

			if ( \count( $members ) > 1 ) {
				$row[] = array_map( static fn( $member ) => [ $member['id'], $member['title'], $member['terms'] ], $members );
			}

			$output[] = $row;
		}

		return [
			'pins'    => $pins,
			'markers' => $output,
		];
	}

	/**
	 * Results payload with rendered HTML.
	 *
	 * @param array $args  Source query args.
	 * @param array $extra Template args (heading level, features, units).
	 *
	 * @return array
	 */
	public static function get_results( array $args, array $extra = [] ): array {
		$source    = vgtgmb()->sources->get( $args['source'] ?? '' );
		$key       = md5( (string) wp_json_encode( [ $args, Index::cache_version() ] ) );
		$result    = self::$results[ $key ] ??= $source->get_results( $args );
		$per_page  = max( 1, (int) ( $args['per_page'] ?? 10 ) );
		$page      = max( 1, (int) ( $args['page'] ?? 1 ) );
		$locations = [];

		foreach ( $result['ids'] as $id ) {
			$location = $source->get_location( $id );

			if ( $location ) {
				$location['distance'] = $result['distances'][ $id ] ?? null;
				$locations[]          = $location;
			}
		}

		$template_args = array_merge(
			[
				'locations' => $locations,
				'total'     => $result['total'],
				'points'    => $result['points'],
				'areas'     => $result['areas'],
				'page'      => $page,
				'pages'     => (int) ceil( $result['total'] / $per_page ),
				'per_page'  => $per_page,
				'has_query' => ! empty( $args['bounds'] ) || ! empty( $args['origin'] ) || ! empty( $args['tax_chosen'] ) || ! empty( $args['search'] ),
				'features'  => self::features(),
				'units'     => (string) vgtgmb()->settings->get( 'units' ),
				'heading'   => 'h3',
			],
			$extra
		);

		$template_args += Card_Template::results_args( (string) ( $template_args['template'] ?? '' ), $template_args );

		return [
			'html'     => vgtgmb()->templates->get_html( 'results', $template_args ),
			'total'    => $result['total'],
			'points'   => $result['points'],
			'areas'    => $result['areas'],
			'page'     => $page,
			'pages'    => $template_args['pages'],
			'per_page' => $per_page,
			'ids'      => $result['ids'],
			'status'   => self::status_text( $result['total'], $template_args['has_query'] ),
		];
	}

	/**
	 * First page of results for a block render, from the URL state.
	 *
	 * @param array $attributes Normalized map attributes.
	 * @param array $extra      Template args.
	 *
	 * @return array
	 */
	public static function initial_results( array $attributes, array $extra = [] ): array {
		$state = URL_State::from_request();

		return self::get_results(
			self::get_query_args( $attributes ) + [
				'page'   => 1,
				'bounds' => Geometry::parse_bounds( $state['bounds'] ),
				'origin' => Geometry::parse_point( $state['origin'] ),
				'search' => $state['origin'] ? '' : $state['search'],
			],
			$extra
		);
	}

	/**
	 * Count block templates, with translated defaults for blank ones.
	 *
	 * @param array $attributes Block attributes.
	 *
	 * @return array{zero: string, one: string, many: string}
	 */
	public static function count_templates( array $attributes ): array {
		$defaults = [
			'zero' => __( 'No locations found', 'viget-google-maps-block' ),
			'one'  => __( 'Showing 1 location', 'viget-google-maps-block' ),
			'many' => __( 'Showing {start}–{end} of {total} locations', 'viget-google-maps-block' ),
		];

		foreach ( $defaults as $key => $default ) {
			$value            = trim( (string) ( $attributes[ $key ] ?? '' ) );
			$defaults[ $key ] = '' === $value ? $default : $value;
		}

		return $defaults;
	}

	/**
	 * Fill a count template from a results response.
	 *
	 * @param array $templates From count_templates().
	 * @param array $results   From get_results().
	 *
	 * @return string
	 */
	public static function count_text( array $templates, array $results ): string {
		$total    = (int) ( $results['total'] ?? 0 );
		$per_page = max( 1, (int) ( $results['per_page'] ?? 10 ) );
		$page     = max( 1, (int) ( $results['page'] ?? 1 ) );
		$tokens   = [
			'start'  => $total ? ( $page - 1 ) * $per_page + 1 : 0,
			'end'    => min( $total, $page * $per_page ),
			'total'  => $total,
			'points' => (int) ( $results['points'] ?? 0 ),
			'areas'  => (int) ( $results['areas'] ?? 0 ),
			'page'   => $page,
			'pages'  => max( 1, (int) ( $results['pages'] ?? 1 ) ),
		];
		$template = $templates[ 0 === $total ? 'zero' : ( 1 === $total ? 'one' : 'many' ) ];
		$replace  = [];

		foreach ( $tokens as $token => $value ) {
			$replace[ '{' . $token . '}' ] = number_format_i18n( $value );
		}

		return strtr( $template, $replace );
	}

	/**
	 * Result count text for the live region.
	 *
	 * @param int  $total     Total.
	 * @param bool $has_query Whether a search, filter or map area narrowed results.
	 *
	 * @return string
	 */
	public static function status_text( int $total, bool $has_query ): string {
		if ( ! $total ) {
			return $has_query ? __( 'No locations match. Try zooming out or clearing filters.', 'viget-google-maps-block' ) : __( 'No locations yet.', 'viget-google-maps-block' );
		}

		/* translators: %s: number of locations. */
		return sprintf( _n( '%s location', '%s locations', $total, 'viget-google-maps-block' ), number_format_i18n( $total ) );
	}

	/**
	 * Format a distance in kilometers for display.
	 *
	 * @param float  $km    Kilometers.
	 * @param string $units mi or km.
	 *
	 * @return string
	 */
	public static function format_distance( float $km, string $units ): string {
		$value = 'mi' === $units ? $km * 0.621371 : $km;
		$value = number_format_i18n( $value, $value < 10 ? 1 : 0 );

		if ( 'mi' === $units ) {
			/* translators: %s: distance in miles. */
			return sprintf( __( '%s mi away', 'viget-google-maps-block' ), $value );
		}

		/* translators: %s: distance in kilometers. */
		return sprintf( __( '%s km away', 'viget-google-maps-block' ), $value );
	}
}
