<?php
/**
 * Shared base test case.
 *
 * @package Viget\GoogleMapsBlock
 */

use Viget\GoogleMapsBlock\Location;
use Viget\GoogleMapsBlock\Settings;

/**
 * Shared base test case with HTTP mocks for geocoders.
 */
abstract class VGTGMB_TestCase extends WP_UnitTestCase {

	/**
	 * Requests made to geocoders.
	 *
	 * @var string[]
	 */
	protected array $requests = [];

	/**
	 * Canned responses: URL substring => callable returning a response array.
	 *
	 * @var array
	 */
	protected array $responses = [];

	/**
	 * Mock geocoder HTTP and keep placement in the request.
	 *
	 * @return void
	 */
	public function set_up() {
		parent::set_up();

		$this->requests  = [];
		$this->responses = [];

		add_filter( 'pre_http_request', [ $this, 'mock_http' ], 10, 3 );
		add_filter( 'vgtgmb_geocoder_min_interval', '__return_zero' );

		$this->set_settings( [ 'server_key' => 'test-key' ] );
		vgtgmb()->geocoder->clear_cache();
		vgtgmb()->geocoder->resume();
		vgtgmb()->geocoder->reset_stats();

		// Results are cached per request; each test is a new request.
		( new ReflectionProperty( Viget\GoogleMapsBlock\Map::class, 'results' ) )->setValue( null, [] );
	}

	/**
	 * Resets settings after each test.
	 *
	 * @return void
	 */
	public function tear_down() {
		remove_filter( 'pre_http_request', [ $this, 'mock_http' ] );
		delete_option( Settings::OPTION_NAME );
		vgtgmb()->settings->flush();
		parent::tear_down();
	}

	/**
	 * Saves settings over the defaults.
	 *
	 * @param array $settings Settings to save.
	 *
	 * @return void
	 */
	protected function set_settings( array $settings ): void {
		update_option( Settings::OPTION_NAME, array_merge( Settings::defaults(), $settings ) );
		vgtgmb()->settings->flush();
	}

	/**
	 * HTTP mock.
	 *
	 * @param mixed  $preempt Preempt.
	 * @param array  $args    Request args.
	 * @param string $url     URL.
	 *
	 * @return array
	 */
	public function mock_http( $preempt, $args, $url ) {
		$this->requests[] = $url;

		foreach ( $this->responses as $needle => $callback ) {
			if ( str_contains( $url, $needle ) ) {
				return $callback( $url );
			}
		}

		if ( str_contains( $url, 'maps.googleapis.com' ) ) {
			return self::json( [ 'status' => 'ZERO_RESULTS' ] );
		}

		return self::json( [] );
	}

	/**
	 * A JSON HTTP response.
	 *
	 * @param mixed $body Body.
	 * @param int   $code Status code.
	 *
	 * @return array
	 */
	protected static function json( $body, int $code = 200 ): array {
		return [
			'headers'  => [],
			'body'     => wp_json_encode( $body ),
			'response' => [
				'code'    => $code,
				'message' => 'OK',
			],
			'cookies'  => [],
		];
	}

	/**
	 * Google answers with a rooftop result.
	 *
	 * @param float $lat Latitude.
	 * @param float $lng Longitude.
	 *
	 * @return void
	 */
	protected function google_point( float $lat, float $lng ): void {
		$this->responses['maps.googleapis.com'] = static fn() => self::json(
			[
				'status'  => 'OK',
				'results' => [
					[
						'place_id'          => 'place-123',
						'formatted_address' => 'Somewhere',
						'types'             => [ 'street_address' ],
						'geometry'          => [
							'location'      => [
								'lat' => $lat,
								'lng' => $lng,
							],
							'location_type' => 'ROOFTOP',
							'viewport'      => [
								'southwest' => [
									'lat' => $lat - 0.01,
									'lng' => $lng - 0.01,
								],
								'northeast' => [
									'lat' => $lat + 0.01,
									'lng' => $lng + 0.01,
								],
							],
						],
					],
				],
			]
		);
	}

	/**
	 * Nominatim answers with a square boundary.
	 *
	 * @param float  $south South.
	 * @param float  $west  West.
	 * @param float  $north North.
	 * @param float  $east  East.
	 * @param string $type  Address type.
	 *
	 * @return void
	 */
	protected function nominatim_area( float $south, float $west, float $north, float $east, string $type = 'city' ): void {
		$this->responses['nominatim.openstreetmap.org'] = static fn() => self::json(
			[
				[
					'lat'          => (string) ( ( $south + $north ) / 2 ),
					'lon'          => (string) ( ( $west + $east ) / 2 ),
					'addresstype'  => $type,
					'display_name' => 'Area',
					'boundingbox'  => [ (string) $south, (string) $north, (string) $west, (string) $east ],
					'geojson'      => [
						'type'        => 'Polygon',
						'coordinates' => [ [ [ $west, $south ], [ $east, $south ], [ $east, $north ], [ $west, $north ], [ $west, $south ] ] ],
					],
				],
			]
		);
	}

	/**
	 * Create a location post.
	 *
	 * @param array  $fields Location fields.
	 * @param string $title  Title.
	 *
	 * @return int
	 */
	protected function create_location( array $fields, string $title = 'Location' ): int {
		$meta = [];

		foreach ( $fields as $field => $value ) {
			$meta[ Location::FIELDS[ $field ] ] = $value;
		}

		return self::factory()->post->create(
			[
				'post_type'   => 'vgtgmb_location',
				'post_status' => 'publish',
				'post_title'  => $title,
				'meta_input'  => $meta,
			]
		);
	}

	/**
	 * Place pending locations now.
	 *
	 * @return void
	 */
	protected function process_changes(): void {
		vgtgmb()->queue->process_changes();
		vgtgmb()->queue->process_batch( 100 );
	}
}
