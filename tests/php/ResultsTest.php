<?php
/**
 * Index, results and REST tests.
 *
 * @package Viget\GoogleMapsBlock
 */

use Viget\GoogleMapsBlock\Index;
use Viget\GoogleMapsBlock\Location;
use Viget\GoogleMapsBlock\Log;
use Viget\GoogleMapsBlock\Map;

/**
 * Index, results and REST tests.
 */
class ResultsTest extends VGTGMB_TestCase {

	/**
	 * Pins and areas used by most tests.
	 *
	 * @var array
	 */
	private array $ids = [];

	/**
	 * Create two pins and one city area.
	 */
	public function set_up() {
		parent::set_up();

		$this->ids['zulu']  = $this->create_location(
			[
				'region' => 'OH',
				'lat'    => '41.0',
				'lng'    => '-81.5',
			],
			'Zulu'
		);
		$this->ids['alpha'] = $this->create_location(
			[
				'region' => 'OH',
				'lat'    => '39.9',
				'lng'    => '-83.0',
			],
			'Alpha'
		);

		$this->nominatim_area( 41.0, -81.6, 41.2, -81.4 );
		$this->ids['area'] = $this->create_location(
			[
				'street' => 'PO Box 1',
				'city'   => 'Akron',
				'region' => 'OH',
			],
			'Area'
		);

		$this->process_changes();
	}

	/**
	 * Run a results query.
	 *
	 * @param array $args Args.
	 *
	 * @return array
	 */
	private function results( array $args = [] ): array {
		return vgtgmb()->sources->get()->get_results( $args + [ 'per_page' => 10 ] );
	}

	/**
	 * Without a map area, everything is listed: pins by name, then areas.
	 */
	public function test_default_order(): void {
		$this->assertSame( [ $this->ids['alpha'], $this->ids['zulu'], $this->ids['area'] ], $this->results()['ids'] );
	}

	/**
	 * A map area limits pins, and areas overlapping it come last.
	 */
	public function test_bounds(): void {
		$result = $this->results( [ 'bounds' => [ 40.9, -81.7, 41.3, -81.3 ] ] );

		$this->assertSame( [ $this->ids['zulu'], $this->ids['area'] ], $result['ids'] );
		$this->assertSame( 1, $result['points'] );
		$this->assertSame( 1, $result['areas'] );

		$far = $this->results( [ 'bounds' => [ 30.0, -100.0, 31.0, -99.0 ] ] );
		$this->assertSame( 0, $far['total'] );
	}

	/**
	 * An origin sorts pins by distance, still ahead of areas.
	 */
	public function test_origin(): void {
		$result = $this->results( [ 'origin' => [ 39.95, -83.0 ] ] );

		$this->assertSame( [ $this->ids['alpha'], $this->ids['zulu'], $this->ids['area'] ], $result['ids'] );
		$this->assertLessThan( 10, $result['distances'][ $this->ids['alpha'] ] );
	}

	/**
	 * Markers only include pins by default.
	 */
	public function test_markers(): void {
		$markers = Map::get_markers( [ 'post_types' => [ 'vgtgmb_location' ] ] );

		$this->assertCount( 2, $markers['markers'] );
		$this->assertSame( -1, $markers['markers'][0][4] );
	}

	/**
	 * With city pins on, a city-only location gets a marker at its city's center.
	 */
	public function test_city_pins(): void {
		$this->set_settings( [ 'features' => [ 'city_pins' => true ] ] );

		$markers = Map::get_markers( [ 'post_types' => [ 'vgtgmb_location' ] ] );

		$this->assertCount( 3, $markers['markers'] );

		$city = array_values( array_filter( $markers['markers'], fn( $row ) => $this->ids['area'] === $row[0] ) )[0];
		$this->assertEqualsWithDelta( 41.1, $city[1], 0.0001 );
		$this->assertEqualsWithDelta( -81.5, $city[2], 0.0001 );
		$this->assertCount( 6, $city, 'One location has no member list.' );
	}

	/**
	 * Locations in the same city share one marker, with members sorted by title.
	 */
	public function test_city_pins_share_a_marker(): void {
		$this->set_settings( [ 'features' => [ 'city_pins' => true ] ] );
		$this->nominatim_area( 41.0, -81.6, 41.2, -81.4 );
		$second = $this->create_location(
			[
				'street' => 'PO Box 2',
				'city'   => 'Akron',
				'region' => 'OH',
			],
			'Akron Two'
		);
		$this->process_changes();

		$markers = Map::get_markers( [ 'post_types' => [ 'vgtgmb_location' ] ] );

		$this->assertCount( 3, $markers['markers'] );

		$city = array_values( array_filter( $markers['markers'], static fn( $row ) => isset( $row[6] ) ) )[0];
		$this->assertSame( [ $second, $this->ids['area'] ], array_column( $city[6], 0 ), 'Akron Two sorts before Area.' );
		$this->assertSame( $second, $city[0] );
	}

	/**
	 * The marker filter receives location details and pins are de-duplicated.
	 */
	public function test_marker_filter(): void {
		add_filter(
			'vgtgmb_marker',
			static fn( $pin, $marker ) => 'Zulu' === $marker['title'] ? [ 'background' => '#0C0C2D' ] : $pin,
			10,
			2
		);

		$markers = Map::get_markers( [ 'post_types' => [ 'vgtgmb_location' ] ] );

		$this->assertSame( [ [ 'background' => '#0C0C2D' ] ], $markers['pins'] );
	}

	/**
	 * Taxonomy filters narrow results.
	 */
	public function test_tax_filter(): void {
		$term = self::factory()->term->create( [ 'taxonomy' => 'vgtgmb_location_type' ] );
		wp_set_object_terms( $this->ids['zulu'], [ $term ], 'vgtgmb_location_type' );

		$result = $this->results( [ 'tax' => [ 'vgtgmb_location_type' => [ $term ] ] ] );

		$this->assertSame( [ $this->ids['zulu'] ], $result['ids'] );
	}

	/**
	 * Drafts and trashed posts leave the index.
	 */
	public function test_unpublish_removes_from_index(): void {
		wp_update_post(
			[
				'ID'          => $this->ids['zulu'],
				'post_status' => 'draft',
			]
		);

		$this->assertNull( vgtgmb()->index->get_row( $this->ids['zulu'] ) );

		wp_update_post(
			[
				'ID'            => $this->ids['area'],
				'post_password' => 'secret',
			]
		);
		$this->assertNull( vgtgmb()->index->get_row( $this->ids['area'] ), 'Password-protected posts stay private.' );

		wp_trash_post( $this->ids['alpha'] );
		$this->assertNull( vgtgmb()->index->get_row( $this->ids['alpha'] ) );
	}

	/**
	 * Turning the location post type off and on again restores its index rows.
	 */
	public function test_reenabled_post_type_is_reindexed(): void {
		$this->set_settings(
			[
				'server_key'    => 'test-key',
				'location_type' => false,
			]
		);
		$this->assertNull( vgtgmb()->index->get_row( $this->ids['zulu'] ) );

		$this->set_settings(
			[
				'server_key'    => 'test-key',
				'location_type' => true,
			]
		);

		$this->assertNotNull( vgtgmb()->index->get_row( $this->ids['zulu'] ) );
		$this->assertNotNull( vgtgmb()->index->get_row( $this->ids['area'] ) );
	}

	/**
	 * Renaming a location invalidates cached marker titles.
	 */
	public function test_rename_bumps_cache_version(): void {
		$version = \Viget\GoogleMapsBlock\Index::cache_version();

		// The version is bumped once per request, so allow another bump.
		( function () {
			$this->bumped = false;
		} )->call( vgtgmb()->index );

		wp_update_post(
			[
				'ID'         => $this->ids['zulu'],
				'post_title' => 'Zulu Renamed',
			]
		);

		$this->assertNotSame( $version, \Viget\GoogleMapsBlock\Index::cache_version() );
	}

	/**
	 * Unknown taxonomies and sources don't change the markers query args.
	 */
	public function test_query_args_normalized(): void {
		$plain = new WP_REST_Request( 'GET', '/vgtgmb/v1/markers' );
		$noisy = new WP_REST_Request( 'GET', '/vgtgmb/v1/markers' );
		$noisy->set_param( 'filter_tax', 'nope1,nope2' );
		$noisy->set_param( 'source', 'nope' );

		$this->assertSame( \Viget\GoogleMapsBlock\REST::query_args( $plain ), \Viget\GoogleMapsBlock\REST::query_args( $noisy ) );
	}

	/**
	 * GET /results renders cards and status.
	 */
	public function test_rest_results(): void {
		$request = new WP_REST_Request( 'GET', '/vgtgmb/v1/results' );
		$request->set_param( 'bounds', '40.9,-81.7,41.3,-81.3' );

		$response = rest_do_request( $request );
		$data     = $response->get_data();

		$this->assertSame( 200, $response->get_status() );
		$this->assertSame( 2, $data['total'] );
		$this->assertStringContainsString( 'Zulu', $data['html'] );
		$this->assertStringContainsString( 'Also serving this area', $data['html'] );
		$this->assertSame( '2 locations', $data['status'] );
	}

	/**
	 * GET /results ignores post types that aren't map post types.
	 */
	public function test_rest_rejects_other_post_types(): void {
		self::factory()->post->create( [ 'post_title' => 'Secret' ] );

		$request = new WP_REST_Request( 'GET', '/vgtgmb/v1/results' );
		$request->set_param( 'post_types', 'post' );

		$data = rest_do_request( $request )->get_data();

		$this->assertStringNotContainsString( 'Secret', $data['html'] );
		$this->assertSame( 3, $data['total'] );
	}

	/**
	 * GET /markers is cacheable and has no nonce.
	 */
	public function test_rest_markers(): void {
		$response = rest_do_request( new WP_REST_Request( 'GET', '/vgtgmb/v1/markers' ) );

		$this->assertSame( 200, $response->get_status() );
		$this->assertCount( 2, $response->get_data()['markers'] );
		$this->assertStringContainsString( 'public', $response->get_headers()['Cache-Control'] );
	}

	/**
	 * GET /geocode asks the geocoder for places the site doesn't have, and caches them.
	 */
	public function test_rest_geocode(): void {
		$this->google_point( 41.08, -81.51 );

		$request = new WP_REST_Request( 'GET', '/vgtgmb/v1/geocode' );
		$request->set_param( 'query', 'Cleveland' );

		$this->assertSame( 41.08, rest_do_request( $request )->get_data()['lat'] );

		$this->requests = [];
		rest_do_request( $request );
		$this->assertEmpty( $this->requests, 'Second search is cached.' );
	}

	/**
	 * GET /geocode rate limits per visitor.
	 */
	public function test_rest_geocode_rate_limit(): void {
		add_filter( 'vgtgmb_search_rate_limit', static fn() => 1 );
		$this->google_point( 41.08, -81.51 );

		$first = new WP_REST_Request( 'GET', '/vgtgmb/v1/geocode' );
		$first->set_param( 'query', 'One' );
		rest_do_request( $first );

		$this->requests = [];
		$second         = new WP_REST_Request( 'GET', '/vgtgmb/v1/geocode' );
		$second->set_param( 'query', 'Two' );
		$response = rest_do_request( $second );

		$this->assertSame( 200, $response->get_status() );
		$this->assertSame( 'text', $response->get_data()['type'] );
		$this->assertEmpty( $this->requests );
		$this->assertFalse( get_transient( 'vgtgmb_search_' . md5( (string) wp_json_encode( [ 'two', '', Location::post_types(), Index::cache_version() ] ) ) ), 'A rate-limited fallback is not cached.' );
	}

	/**
	 * Visitor searches stop at their own budget and leave the rest for background geocoding.
	 */
	public function test_search_budget(): void {
		$this->set_settings(
			[
				'server_key'  => 'test-key',
				'daily_limit' => 5,
			]
		);
		$this->google_point( 41.08, -81.51 );

		$request = new WP_REST_Request( 'GET', '/vgtgmb/v1/geocode' );
		$request->set_param( 'query', 'One' );
		$this->assertSame( 200, rest_do_request( $request )->get_status() );

		$request->set_param( 'query', 'Two' );
		$this->assertSame( 'text', rest_do_request( $request )->get_data()['type'] );

		$this->assertFalse( vgtgmb()->geocoder->limit_reached() );
	}

	/**
	 * Blocks can turn features off, but not on.
	 */
	public function test_feature_overrides(): void {
		$this->set_settings(
			[
				'features' => [
					'clustering' => false,
					'url_state'  => true,
				],
			]
		);

		$features = Map::features(
			[
				'clustering' => true,
				'url_state'  => false,
			]
		);

		$this->assertFalse( $features['clustering'] );
		$this->assertFalse( $features['url_state'] );
		$this->assertArrayNotHasKey( 'search', $features, 'Search is a block.' );
	}

	/**
	 * Map config never includes the server key.
	 */
	public function test_config_has_no_server_key(): void {
		$this->set_settings(
			[
				'browser_key' => 'browser-key',
				'server_key'  => 'secret-server-key',
			]
		);

		$config = wp_json_encode( Map::get_config( Map::normalize_attributes( [] ) ) );

		$this->assertStringContainsString( 'browser-key', $config );
		$this->assertStringNotContainsString( 'secret-server-key', $config );
		$this->assertStringContainsString( 'DEMO_MAP_ID', $config );
	}

	/**
	 * Theme templates override plugin templates.
	 */
	public function test_template_override(): void {
		$theme = get_temp_dir() . 'vgtgmb-theme';
		$dir   = $theme . '/viget-google-maps-block';
		wp_mkdir_p( $dir );
		add_filter( 'stylesheet_directory', static fn() => $theme );
		file_put_contents( $dir . '/location-card.php', "<?php\n/**\n * @version 0.9.0\n */\necho 'THEME CARD';" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- Test fixture.

		$html     = vgtgmb()->templates->get_html(
			'results',
			[
				'locations' => [ vgtgmb()->sources->get()->get_location( $this->ids['zulu'] ) + [ 'distance' => null ] ],
				'total'     => 1,
				'points'    => 1,
				'areas'     => 0,
				'page'      => 1,
				'pages'     => 1,
				'per_page'  => 10,
				'has_query' => false,
				'features'  => Map::features(),
				'units'     => 'mi',
				'heading'   => 'h3',
			]
		);
		$outdated = vgtgmb()->templates->get_outdated();

		unlink( $dir . '/location-card.php' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink -- Test fixture.
		rmdir( $dir ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_rmdir -- Test fixture.
		rmdir( $theme ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_rmdir -- Test fixture.

		$this->assertStringContainsString( 'THEME CARD', $html );
		$this->assertSame( 'location-card', $outdated[0]['name'] );
	}
	/**
	 * Searches match the site's own locations before asking a geocoder.
	 */
	public function test_search_matches_local_locations(): void {
		$this->nominatim_area( 41.0, -81.6, 41.2, -81.4 );
		$this->create_location(
			[
				'city'   => 'Akron',
				'region' => 'OH',
				'postal' => '44308',
				'lat'    => '41.08',
				'lng'    => '-81.51',
			],
			'Akron Local'
		);
		$this->create_location(
			[
				'city'   => 'Springfield',
				'region' => 'OH',
				'lat'    => '39.92',
				'lng'    => '-83.81',
			]
		);
		$this->create_location(
			[
				'city'   => 'Springfield',
				'region' => 'IL',
				'lat'    => '39.78',
				'lng'    => '-89.65',
			]
		);
		$this->process_changes();
		$this->requests = [];

		foreach ( [ 'Ohio', 'oh', '44308', 'Akron, OH', 'akron', 'Springfield, IL' ] as $query ) {
			$request = new WP_REST_Request( 'GET', '/vgtgmb/v1/geocode' );
			$request->set_param( 'query', $query );

			$this->assertSame( 'place', rest_do_request( $request )->get_data()['type'], $query );
		}

		$this->assertEmpty( $this->requests, 'Local matches never call a geocoder.' );

		$this->responses['maps.googleapis.com']         = static fn() => self::json( [ 'status' => 'ZERO_RESULTS' ] );
		$this->responses['nominatim.openstreetmap.org'] = static fn() => self::json( [] );

		$request = new WP_REST_Request( 'GET', '/vgtgmb/v1/geocode' );
		$request->set_param( 'query', 'Springfield' );

		$this->assertSame( 'text', rest_do_request( $request )->get_data()['type'], 'A city in two regions is ambiguous.' );
	}

	/**
	 * A geocoder error falls back to a text search and is logged.
	 */
	public function test_search_error_falls_back_to_text(): void {
		Log::clear();
		$this->responses['maps.googleapis.com'] = static fn() => self::json(
			[
				'status'        => 'REQUEST_DENIED',
				'error_message' => 'Bad key',
			]
		);

		$request = new WP_REST_Request( 'GET', '/vgtgmb/v1/geocode' );
		$request->set_param( 'query', 'Nowhere in particular' );
		$response = rest_do_request( $request );

		$this->assertSame( 200, $response->get_status() );
		$this->assertSame(
			[
				'type'  => 'text',
				'label' => 'Nowhere in particular',
			],
			$response->get_data()
		);
		$this->assertContains( 'search_error', wp_list_pluck( Log::get(), 'event' ) );
	}

	/**
	 * The count block fills its template from the first page of results.
	 */
	public function test_count_text(): void {
		$templates = Map::count_templates( [ 'many' => '{start}-{end} of {total} ({points} pins, page {page}/{pages})' ] );

		$this->assertSame(
			'11-20 of 42 (40 pins, page 2/5)',
			Map::count_text(
				$templates,
				[
					'total'    => 42,
					'points'   => 40,
					'areas'    => 2,
					'page'     => 2,
					'pages'    => 5,
					'per_page' => 10,
				]
			)
		);
		$this->assertSame( 'Showing 1 location', Map::count_text( $templates, [ 'total' => 1 ] ) );
		$this->assertSame( 'No locations found', Map::count_text( $templates, [ 'total' => 0 ] ) );
	}
}
