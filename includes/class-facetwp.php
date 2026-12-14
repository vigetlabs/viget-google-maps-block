<?php
/**
 * FacetWP class
 *
 * @package Viget\GoogleMapsBlock
 */

namespace Viget\GoogleMapsBlock;

/**
 * Optional FacetWP support. Facets filter the locations; the map adds its area and search origin
 * through FWP.extras, then orders results pins first, by distance or name.
 */
class FacetWP {

	/**
	 * Query var that marks a map results query.
	 */
	const QUERY_VAR = 'vgtgmb_map';

	/**
	 * Name used for map settings in FacetWP's output and extras.
	 */
	const FACET_NAME = 'vgtgmb';

	/**
	 * IDs matching the facets, before the map area is applied (shown as markers).
	 *
	 * @var int[]|null
	 */
	private ?array $marker_ids = null;

	/**
	 * The template's query args. FacetWP filters post IDs before it sets $renderer->query_args.
	 *
	 * @var array
	 */
	private array $query_args = [];

	/**
	 * Constructor.
	 */
	public function __construct() {
		add_filter( 'facetwp_query_args', [ $this, 'capture_query_args' ], PHP_INT_MAX );
		add_filter( 'facetwp_filtered_post_ids', [ $this, 'filter_post_ids' ], 20, 2 );
		add_filter( 'facetwp_render_output', [ $this, 'render_output' ] );
	}

	/**
	 * Whether FacetWP is active.
	 *
	 * @return bool
	 */
	public static function is_active(): bool {
		return \function_exists( 'FWP' );
	}

	/**
	 * Map area and origin for the current FacetWP request.
	 *
	 * @param object $renderer FacetWP renderer.
	 *
	 * @return array { bounds: float[]|null, origin: float[]|null, search: string }
	 */
	public static function get_map_params( $renderer ): array {
		$extras = (array) ( $renderer->ajax_params['extras'][ self::FACET_NAME ] ?? [] );

		if ( ! $extras && ! empty( $renderer->is_preload ) ) {
			$extras = URL_State::from_request();
		}

		return [
			'bounds' => Geometry::parse_bounds( $extras['bounds'] ?? '' ),
			'origin' => Geometry::parse_point( $extras['origin'] ?? '' ),
			'search' => sanitize_text_field( (string) ( $extras['search'] ?? '' ) ),
		];
	}

	/**
	 * Keep the template's query args for filter_post_ids().
	 *
	 * @param array $query_args Query args.
	 *
	 * @return array
	 */
	public function capture_query_args( $query_args ) {
		$this->query_args = (array) $query_args;

		return $query_args;
	}

	/**
	 * Apply the map area and ordering to a map query's filtered IDs.
	 *
	 * @param int[]  $post_ids Filtered post IDs.
	 * @param object $renderer FacetWP renderer.
	 *
	 * @return int[]
	 */
	public function filter_post_ids( $post_ids, $renderer ) {
		$query_args = $renderer->query_args ? (array) $renderer->query_args : $this->query_args;

		if ( empty( $query_args[ self::QUERY_VAR ] ) ) {
			return $post_ids;
		}

		$params = self::get_map_params( $renderer );
		$ids    = array_map( 'intval', (array) $post_ids );

		$this->marker_ids = $ids;

		if ( ! $ids ) {
			return [];
		}

		$result = vgtgmb()->sources->get( 'post_type' )->get_results(
			[
				'post_types' => (array) ( $query_args['post_type'] ?? Location::post_types() ),
				'post__in'   => $ids,
				'bounds'     => $params['bounds'],
				'origin'     => $params['origin'],
				'search'     => $params['origin'] ? '' : $params['search'],
				'per_page'   => PHP_INT_MAX,
			]
		);

		return $result['all_ids'];
	}

	/**
	 * Send marker IDs to the map.
	 *
	 * @param array $output FacetWP output.
	 *
	 * @return array
	 */
	public function render_output( $output ) {
		if ( null !== $this->marker_ids ) {
			$output['settings'][ self::FACET_NAME ] = [
				'ids'   => $this->marker_ids,
				'total' => \count( (array) ( FWP()->filtered_post_ids ?? [] ) ),
			];
		}

		return $output;
	}

	/**
	 * Results markup for a FacetWP-driven map: a facetwp-template around a query FacetWP filters.
	 *
	 * @param array  $attributes Normalized map attributes.
	 * @param string $heading    Card heading tag.
	 * @param string $template   Card template key.
	 *
	 * @return string
	 */
	public static function render_results( array $attributes, string $heading, string $template = '' ): string {
		$query_args = [
			'post_type'      => $attributes['postTypes'],
			'post_status'    => 'publish',
			'posts_per_page' => $attributes['perPage'],
			'orderby'        => 'post__in',
			'facetwp'        => true,
			self::QUERY_VAR  => true,
		];

		$tax = Map::sanitize_tax( (array) $attributes['taxQuery'] );

		if ( $tax ) {
			$query_args['tax_query'] = [ 'relation' => 'AND' ]; // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query -- Block's fixed filter.

			foreach ( $tax as $taxonomy => $terms ) {
				$query_args['tax_query'][] = [
					'taxonomy' => $taxonomy,
					'terms'    => $terms,
				];
			}
		}

		/**
		 * Filters the FacetWP results query for a map.
		 *
		 * @param array $query_args WP_Query args.
		 * @param array $attributes Map attributes.
		 */
		$query  = new \WP_Query( apply_filters( 'vgtgmb_facetwp_query_args', $query_args, $attributes ) );
		$source = vgtgmb()->sources->get( 'post_type' );
		$params = URL_State::from_request();
		$origin = Geometry::parse_point( $params['origin'] ?? '' );
		$items  = [];

		foreach ( $query->posts as $post ) {
			$location = $source->get_location( $post->ID );

			if ( ! $location ) {
				continue;
			}

			$location['distance'] = null;

			if ( $origin && null !== $location['lat'] ) {
				$location['distance'] = Geometry::distance_km( $origin, [ $location['lat'], $location['lng'] ] );
			}

			$items[] = $location;
		}

		$template_args = [
			'locations' => $items,
			'total'     => (int) $query->found_posts,
			'points'    => \count( array_filter( $items, static fn( $item ) => Location::PRECISION_POINT === $item['precision'] ) ),
			'areas'     => \count( array_filter( $items, static fn( $item ) => Location::PRECISION_POINT !== $item['precision'] ) ),
			'page'      => 1,
			'pages'     => 1,
			'per_page'  => $attributes['perPage'],
			'has_query' => '' !== $params['bounds'] || '' !== $params['origin'],
			'features'  => $attributes['features'],
			'units'     => $attributes['units'],
			'heading'   => $heading,
		];

		$html = vgtgmb()->templates->get_html( 'results', $template_args + Card_Template::results_args( $template, $template_args ) );

		wp_reset_postdata();

		return '<div class="facetwp-template">' . $html . '</div>';
	}
}
