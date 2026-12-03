<?php
/**
 * Data source interface
 *
 * @package Viget\GoogleMapsBlock
 */

namespace Viget\GoogleMapsBlock\Sources;

/**
 * Where a map's locations come from. The default is post types; others (Algolia, Elasticsearch)
 * can be registered with the vgtgmb_data_sources filter.
 *
 * Query args shared by get_markers() and get_results():
 *   post_types  string[]  Post types (sources that aren't post based may ignore it).
 *   tax         array     Taxonomy => term IDs. Terms within a taxonomy are OR, taxonomies are AND.
 *   search      string    Keyword search.
 *   bounds      float[]   [ south, west, north, east ]. Results include areas that overlap it.
 *   origin      float[]   [ lat, lng ]. Sorts by distance.
 *   page        int       Results page, from 1.
 *   per_page    int       Results per page.
 */
interface Data_Source {

	/**
	 * Source ID.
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
	 * Pins for the map: locations with a point.
	 *
	 * @param array $args Query args.
	 *
	 * @return array[] Each: id, title, lat, lng, terms (int[]).
	 */
	public function get_markers( array $args ): array;

	/**
	 * A page of results. Pins come first, then locations placed by city or state bounds.
	 *
	 * @param array $args Query args.
	 *
	 * @return array {
	 *     @type array $ids       IDs on this page, in order.
	 *     @type int   $total     Total matches.
	 *     @type int   $points    Matches with a pin.
	 *     @type int   $areas     Matches placed by area.
	 *     @type array $distances ID => kilometers from origin, when an origin is given.
	 * }
	 */
	public function get_results( array $args ): array;

	/**
	 * Normalized location data for one result (see Location::get()).
	 *
	 * @param int|string $id Location ID.
	 *
	 * @return array|null
	 */
	public function get_location( int|string $id ): ?array;

	/**
	 * Find a searched place in the source's own data, so searches work without a geocoder.
	 *
	 * @param string $query Search text.
	 * @param array  $args  Query args (post_types).
	 *
	 * @return array|null { lat, lng, bounds: float[] (s,w,n,e), label } or null when nothing matches.
	 */
	public function find_place( string $query, array $args = [] ): ?array;
}
