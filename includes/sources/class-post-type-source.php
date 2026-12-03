<?php
/**
 * Post type data source
 *
 * @package Viget\GoogleMapsBlock
 */

namespace Viget\GoogleMapsBlock\Sources;

use Viget\GoogleMapsBlock\Geometry;
use Viget\GoogleMapsBlock\Index;
use Viget\GoogleMapsBlock\Location;

/**
 * Locations stored as posts, queried through the spatial index.
 */
class Post_Type_Source implements Data_Source {

	/**
	 * Get source ID.
	 *
	 * @return string
	 */
	public function get_id(): string {
		return 'post_type';
	}

	/**
	 * Get label.
	 *
	 * @return string
	 */
	public function get_label(): string {
		return __( 'Post types', 'viget-google-maps-block' );
	}

	/**
	 * Get markers.
	 *
	 * @param array $args Query args.
	 *
	 * @return array[]
	 */
	public function get_markers( array $args ): array {
		$index = vgtgmb()->index;
		$rows  = $index->query(
			[
				'post_types' => $args['post_types'] ?? Location::post_types(),
				'precision'  => [ Location::PRECISION_POINT ],
			]
		);

		$ids = $this->filter_ids( array_keys( $rows ), $args );

		if ( ! $ids ) {
			return [];
		}

		_prime_post_caches( $ids, false, false );

		$taxonomies = array_keys( (array) ( $args['marker_taxonomies'] ?? [] ) );
		$terms      = $taxonomies ? $this->get_term_map( $ids, $taxonomies ) : [];
		$markers    = [];

		foreach ( $ids as $id ) {
			$row       = $rows[ $id ];
			$markers[] = [
				'id'    => $id,
				'title' => html_entity_decode( get_the_title( $this->translate_id( $id, $row['post_type'] ) ), ENT_QUOTES, 'UTF-8' ),
				'lat'   => round( (float) $row['lat'], 6 ),
				'lng'   => round( (float) $row['lng'], 6 ),
				'terms' => $terms[ $id ] ?? [],
			];
		}

		return $markers;
	}

	/**
	 * Get results.
	 *
	 * @param array $args Query args.
	 *
	 * @return array
	 */
	public function get_results( array $args ): array {
		global $wpdb;

		$origin   = $args['origin'] ?? null;
		$bounds   = $args['bounds'] ?? null;
		$per_page = max( 1, (int) ( $args['per_page'] ?? 10 ) );
		$page     = max( 1, (int) ( $args['page'] ?? 1 ) );

		$query = [ 'post_types' => $args['post_types'] ?? Location::post_types() ];

		if ( $bounds ) {
			$query['bounds'] = $bounds;
		}

		if ( isset( $args['post__in'] ) ) {
			$query['post__in'] = $args['post__in'];
		}

		$rows = vgtgmb()->index->query( $query );
		$ids  = $this->filter_ids( array_keys( $rows ), $args );

		$titles = [];

		if ( $ids && ! $origin ) {
			$placeholders = implode( ',', array_fill( 0, \count( $ids ), '%d' ) );

			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- Placeholders built above.
			$titles = $wpdb->get_results( $wpdb->prepare( "SELECT ID, post_title FROM {$wpdb->posts} WHERE ID IN ({$placeholders})", $ids ), OBJECT_K );
		}

		$points    = [];
		$areas     = [];
		$distances = [];

		foreach ( $ids as $id ) {
			$row      = $rows[ $id ];
			$is_point = Location::PRECISION_POINT === $row['precision_level'];

			if ( $origin ) {
				$distances[ $id ] = $is_point
					? Geometry::distance_km( $origin, [ (float) $row['lat'], (float) $row['lng'] ] )
					: Geometry::distance_to_bounds_km( $origin, [ (float) $row['south'], (float) $row['west'], (float) $row['north'], (float) $row['east'] ] );
				$sort             = $distances[ $id ];
			} else {
				$sort = strtolower( remove_accents( (string) ( $titles[ $id ]->post_title ?? '' ) ) );
			}

			if ( $is_point ) {
				$points[ $id ] = $sort;
			} else {
				$areas[ $id ] = $sort;
			}
		}

		$origin ? asort( $points, SORT_NUMERIC ) : asort( $points, SORT_NATURAL );
		$origin ? asort( $areas, SORT_NUMERIC ) : asort( $areas, SORT_NATURAL );

		$ordered = array_merge( array_keys( $points ), array_keys( $areas ) );

		/**
		 * Filters the ordered result IDs before paging.
		 *
		 * @param int[] $ordered Ordered IDs.
		 * @param array $args    Query args.
		 */
		$ordered = array_values( (array) apply_filters( 'vgtgmb_result_ids', $ordered, $args ) );

		return [
			'ids'       => \array_slice( $ordered, ( $page - 1 ) * $per_page, $per_page ),
			'all_ids'   => $ordered,
			'total'     => \count( $ordered ),
			'points'    => \count( $points ),
			'areas'     => \count( $areas ),
			'distances' => $distances,
		];
	}

	/**
	 * Get a location, translated into the current language.
	 *
	 * @param int|string $id Post ID.
	 *
	 * @return array|null
	 */
	public function get_location( int|string $id ): ?array {
		$post = get_post( (int) $id );

		if ( ! $post || ! Location::is_location_type( $post->post_type ) ) {
			return null;
		}

		$location              = Location::get( (int) $id );
		$translated            = $this->translate_id( (int) $id, $post->post_type );
		$location['source_id'] = (int) $id;
		$location['title']     = get_the_title( $translated );
		$location['post']      = get_post( $translated );
		$location['permalink'] = is_post_type_viewable( $post->post_type ) ? get_permalink( $translated ) : '';

		return $location;
	}

	/**
	 * Apply taxonomy and keyword filters.
	 *
	 * @param int[] $ids  Candidate IDs.
	 * @param array $args Query args.
	 *
	 * @return int[]
	 */
	private function filter_ids( array $ids, array $args ): array {
		$tax    = array_filter( (array) ( $args['tax'] ?? [] ) );
		$search = trim( (string) ( $args['search'] ?? '' ) );

		if ( ! $ids || ( ! $tax && '' === $search ) ) {
			return $ids;
		}

		$query = [
			'post_type'        => $args['post_types'] ?? Location::post_types(),
			'post_status'      => Index::statuses(),
			'post__in'         => $ids,
			'posts_per_page'   => -1,
			'fields'           => 'ids',
			'no_found_rows'    => true,
			'suppress_filters' => true,
			'orderby'          => 'post__in',
		];

		if ( $tax ) {
			$query['tax_query'] = [ 'relation' => 'AND' ]; // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query -- Filtering is the point.

			foreach ( $tax as $taxonomy => $terms ) {
				$query['tax_query'][] = [
					'taxonomy' => sanitize_key( $taxonomy ),
					'terms'    => $this->original_term_ids( array_map( 'absint', (array) $terms ), sanitize_key( $taxonomy ) ),
				];
			}
		}

		if ( '' !== $search ) {
			$query['s'] = $search;
		}

		return array_map( 'intval', get_posts( $query ) );
	}

	/**
	 * Term IDs per post for client-side filtering.
	 *
	 * @param int[]    $ids        Post IDs.
	 * @param string[] $taxonomies Taxonomies.
	 *
	 * @return array Post ID => term IDs.
	 */
	private function get_term_map( array $ids, array $taxonomies ): array {
		$terms = wp_get_object_terms(
			$ids,
			array_map( 'sanitize_key', $taxonomies ),
			[ 'fields' => 'all_with_object_id' ]
		);

		$map = [];

		if ( is_wp_error( $terms ) ) {
			return $map;
		}

		foreach ( $terms as $term ) {
			$map[ (int) $term->object_id ][] = (int) $term->term_id;
		}

		return $map;
	}

	/**
	 * The current language's version of a post, or the post itself.
	 *
	 * @param int    $id        Post ID.
	 * @param string $post_type Post type.
	 *
	 * @return int
	 */
	private function translate_id( int $id, string $post_type ): int {
		return (int) apply_filters( 'wpml_object_id', $id, $post_type, true ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WPML hook.
	}

	/**
	 * Map term IDs to the default language, where indexed posts' terms live.
	 *
	 * @param int[]  $term_ids Term IDs.
	 * @param string $taxonomy Taxonomy.
	 *
	 * @return int[]
	 */
	private function original_term_ids( array $term_ids, string $taxonomy ): array {
		$default = apply_filters( 'wpml_default_language', null ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WPML hook.

		if ( ! $default ) {
			return $term_ids;
		}

		return array_map(
			static fn( $id ) => (int) apply_filters( 'wpml_object_id', $id, $taxonomy, true, $default ), // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WPML hook.
			$term_ids
		);
	}
}
