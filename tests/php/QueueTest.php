<?php
/**
 * Queue and geocoding tests.
 *
 * @package Viget\GoogleMapsBlock
 */

use Viget\GoogleMapsBlock\Location;
use Viget\GoogleMapsBlock\Queue;

/**
 * Queue and geocoding tests.
 */
class QueueTest extends VGTGMB_TestCase {

	/**
	 * A street address is geocoded with Google and pinned, with an expiry.
	 */
	public function test_street_address_is_pinned(): void {
		$this->google_point( 41.08, -81.51 );

		$post_id = $this->create_location(
			[
				'street'  => '1 Main St',
				'city'    => 'Akron',
				'region'  => 'OH',
				'country' => 'US',
			]
		);

		$this->process_changes();

		$geo = Location::get_geo( $post_id );

		$this->assertSame( Queue::STATUS_GEOCODED, get_post_meta( $post_id, Location::STATUS_KEY, true ) );
		$this->assertSame( Location::PRECISION_POINT, $geo['precision'] );
		$this->assertSame( 'place-123', $geo['place_id'] );
		$this->assertEqualsWithDelta( time() + 30 * DAY_IN_SECONDS, (int) get_post_meta( $post_id, Location::EXPIRES_KEY, true ), 5 );
		$this->assertSame( '41.08', get_post_meta( $post_id, Location::LAT_KEY, true ) );
		$this->assertNotNull( vgtgmb()->index->get_row( $post_id ) );
	}

	/**
	 * A TTL of 0 keeps coordinates.
	 */
	public function test_ttl_zero_never_expires(): void {
		$this->set_settings(
			[
				'server_key'       => 'test-key',
				'geocode_ttl_days' => 0,
			]
		);
		$this->google_point( 41.08, -81.51 );

		$post_id = $this->create_location(
			[
				'street' => '1 Main St',
				'city'   => 'Akron',
				'region' => 'OH',
			]
		);
		$this->process_changes();

		$this->assertSame( '', get_post_meta( $post_id, Location::EXPIRES_KEY, true ) );
	}

	/**
	 * PO boxes never call Google; they get city bounds from Nominatim.
	 */
	public function test_po_box_gets_city_bounds(): void {
		$this->nominatim_area( 41.0, -81.6, 41.2, -81.4 );

		$post_id = $this->create_location(
			[
				'street' => 'PO Box 94',
				'city'   => 'Akron',
				'region' => 'OH',
			]
		);
		$this->process_changes();

		$geo = Location::get_geo( $post_id );

		$this->assertSame( Queue::STATUS_AREA, $geo['status'] );
		$this->assertSame( Location::PRECISION_CITY, $geo['precision'] );
		$this->assertNotEmpty( $geo['polygon'] );
		$this->assertEmpty( array_filter( $this->requests, static fn( $url ) => str_contains( $url, 'googleapis' ) ) );
		$this->assertStringContainsString( 'state=Ohio', implode( ' ', $this->requests ) );
	}

	/**
	 * An address Google can't find falls back to the city.
	 */
	public function test_not_found_falls_back_to_city(): void {
		$this->nominatim_area( 41.0, -81.6, 41.2, -81.4 );

		$post_id = $this->create_location(
			[
				'street' => 'Nowhere Rd',
				'city'   => 'Akron',
				'region' => 'OH',
			]
		);
		$this->process_changes();

		$this->assertSame( Location::PRECISION_CITY, Location::get_geo( $post_id )['precision'] );
	}

	/**
	 * State-only locations get state bounds.
	 */
	public function test_state_only(): void {
		$this->nominatim_area( 38.4, -84.8, 42.3, -80.5, 'state' );

		$post_id = $this->create_location( [ 'region' => 'OH' ] );
		$this->process_changes();

		$this->assertSame( Location::PRECISION_REGION, Location::get_geo( $post_id )['precision'] );
	}

	/**
	 * No state means no placement and no requests.
	 */
	public function test_no_state_is_not_placed(): void {
		$post_id = $this->create_location(
			[
				'street' => '1 Main St',
				'city'   => 'Akron',
			]
		);
		$this->process_changes();

		$this->assertSame( Queue::STATUS_NONE, get_post_meta( $post_id, Location::STATUS_KEY, true ) );
		$this->assertNull( vgtgmb()->index->get_row( $post_id ) );
		$this->assertEmpty( $this->requests );
	}

	/**
	 * Manual coordinates win and make no requests.
	 */
	public function test_manual_coordinates(): void {
		$post_id = $this->create_location(
			[
				'street' => '1 Main St',
				'city'   => 'Akron',
				'region' => 'OH',
				'lat'    => '40.5',
				'lng'    => '-80.5',
			]
		);
		$this->process_changes();

		$geo = Location::get_geo( $post_id );

		$this->assertSame( Queue::STATUS_MANUAL, $geo['status'] );
		$this->assertSame( 40.5, $geo['lat'] );
		$this->assertEmpty( $this->requests );
		$this->assertSame( '', get_post_meta( $post_id, Location::EXPIRES_KEY, true ) );
	}

	/**
	 * Changing the address places it again; unrelated meta doesn't.
	 */
	public function test_address_change_requeues(): void {
		$this->google_point( 41.08, -81.51 );

		$post_id = $this->create_location(
			[
				'street' => '1 Main St',
				'city'   => 'Akron',
				'region' => 'OH',
			]
		);
		$this->process_changes();

		$this->requests = [];
		update_post_meta( $post_id, '_vgtgmb_phone', '555-1212' );
		$this->process_changes();
		$this->assertEmpty( $this->requests, 'Phone changes do not geocode.' );

		$this->google_point( 41.5, -81.7 );
		update_post_meta( $post_id, '_vgtgmb_street', '2 Main St' );
		$this->process_changes();

		$this->assertSame( 41.5, Location::get_geo( $post_id )['lat'] );
	}

	/**
	 * Large saves are queued, not geocoded in the request.
	 */
	public function test_bulk_saves_are_queued(): void {
		wp_set_current_user( self::factory()->user->create( [ 'role' => 'administrator' ] ) );
		$this->google_point( 41.08, -81.51 );

		$ids = [];
		for ( $i = 0; $i < 5; $i++ ) {
			$ids[] = $this->create_location(
				[
					'street' => "{$i} Main St",
					'city'   => 'Akron',
					'region' => 'OH',
				]
			);
		}

		vgtgmb()->queue->process_changes();

		$this->assertSame( Queue::STATUS_PENDING, get_post_meta( $ids[0], Location::STATUS_KEY, true ) );
		$this->assertNotFalse( wp_next_scheduled( Queue::CRON_HOOK ) );

		$result = vgtgmb()->queue->process_batch( 10 );

		$this->assertSame( 5, $result['processed'] );
		$this->assertSame( 0, $result['remaining'] );
	}

	/**
	 * Quota errors pause Google and defer, leaving locations pending.
	 */
	public function test_quota_pauses_provider(): void {
		$this->set_settings(
			[
				'server_key'     => 'test-key',
				'provider_order' => [ 'google' ],
			]
		);
		$this->responses['maps.googleapis.com'] = static fn() => self::json( [ 'status' => 'OVER_QUERY_LIMIT' ] );

		$post_id = $this->create_location(
			[
				'street' => '1 Main St',
				'city'   => 'Akron',
				'region' => 'OH',
			]
		);
		vgtgmb()->queue->process_changes();
		vgtgmb()->queue->process_batch( 10 );

		$this->assertTrue( vgtgmb()->geocoder->is_paused( 'google' ) );

		$result = vgtgmb()->queue->process_batch( 10 );

		$this->assertTrue( $result['deferred'] );
		$this->assertSame( Queue::STATUS_PENDING, get_post_meta( $post_id, Location::STATUS_KEY, true ) );
	}

	/**
	 * A Google quota error defers instead of falling back to Nominatim.
	 */
	public function test_quota_does_not_fall_back(): void {
		$this->responses['maps.googleapis.com'] = static fn() => self::json( [ 'status' => 'OVER_QUERY_LIMIT' ] );
		$this->nominatim_area( 41.0, -81.6, 41.2, -81.4 );

		$post_id = $this->create_location(
			[
				'street' => '1 Main St',
				'city'   => 'Akron',
				'region' => 'OH',
			]
		);
		vgtgmb()->queue->process_changes();
		$result = vgtgmb()->queue->process_batch( 10 );

		$this->assertTrue( $result['deferred'] );
		$this->assertSame( Queue::STATUS_PENDING, get_post_meta( $post_id, Location::STATUS_KEY, true ) );
		$this->assertEmpty( array_filter( $this->requests, static fn( $url ) => str_contains( $url, 'nominatim' ) ) );
	}

	/**
	 * A transient Google error during a refresh defers and keeps the old pin.
	 */
	public function test_http_error_keeps_coordinates(): void {
		$this->google_point( 41.08, -81.51 );

		$post_id = $this->create_location(
			[
				'street' => '1 Main St',
				'city'   => 'Akron',
				'region' => 'OH',
			]
		);
		$this->process_changes();

		vgtgmb()->geocoder->clear_cache();
		$this->responses['maps.googleapis.com'] = static fn() => self::json( [ 'status' => 'UNKNOWN_ERROR' ] );
		update_post_meta( $post_id, Location::EXPIRES_KEY, time() - 1 );
		vgtgmb()->queue->refresh_expired();

		$result = vgtgmb()->queue->process_batch( 10 );

		$this->assertTrue( $result['deferred'] );
		$this->assertSame( Queue::STATUS_PENDING, get_post_meta( $post_id, Location::STATUS_KEY, true ) );
		$this->assertSame( '41.08', get_post_meta( $post_id, Location::LAT_KEY, true ) );
		$this->assertSame( Location::PRECISION_POINT, Location::get_geo( $post_id )['precision'] );
	}

	/**
	 * A cached Google result keeps the expiry of the original fetch.
	 */
	public function test_cached_result_keeps_fetch_expiry(): void {
		global $wpdb;

		$this->google_point( 41.08, -81.51 );

		$fields = [
			'street' => '1 Main St',
			'city'   => 'Akron',
			'region' => 'OH',
		];

		$this->create_location( $fields );
		$this->process_changes();

		// Age the cached result as if it was fetched ten days ago.
		$fetched = time() - 10 * DAY_IN_SECONDS;
		$names   = $wpdb->get_col( "SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE '\\_transient\\_vgtgmb\\_geo\\_%'" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching

		$this->assertNotEmpty( $names );

		foreach ( $names as $name ) {
			$value = get_option( $name );

			if ( \is_array( $value ) ) {
				update_option( $name, array_merge( $value, [ 'fetched' => $fetched ] ) );
			}
		}

		$this->requests = [];
		$second         = $this->create_location( $fields );
		$this->process_changes();

		$this->assertEmpty( $this->requests, 'The second location reuses the cached result.' );
		$this->assertEqualsWithDelta( $fetched + 30 * DAY_IN_SECONDS, (int) get_post_meta( $second, Location::EXPIRES_KEY, true ), 5 );
	}

	/**
	 * Expired coordinates are queued for refresh and keep their pin meanwhile.
	 */
	public function test_refresh_expired(): void {
		$this->google_point( 41.08, -81.51 );

		$post_id = $this->create_location(
			[
				'street' => '1 Main St',
				'city'   => 'Akron',
				'region' => 'OH',
			]
		);
		$this->process_changes();

		update_post_meta( $post_id, Location::EXPIRES_KEY, time() - 1 );

		$this->assertSame( 1, vgtgmb()->queue->refresh_expired() );
		$this->assertSame( Queue::STATUS_PENDING, get_post_meta( $post_id, Location::STATUS_KEY, true ) );
		$this->assertNotNull( vgtgmb()->index->get_row( $post_id ) );
	}

	/**
	 * The daily limit defers geocoding.
	 */
	public function test_daily_limit(): void {
		$this->set_settings(
			[
				'server_key'  => 'test-key',
				'daily_limit' => 1,
			]
		);
		$this->google_point( 41.08, -81.51 );

		$this->create_location(
			[
				'street' => '1 Main St',
				'city'   => 'Akron',
				'region' => 'OH',
			]
		);
		$this->create_location(
			[
				'street' => '2 Main St',
				'city'   => 'Akron',
				'region' => 'OH',
			]
		);
		vgtgmb()->queue->process_changes();

		$result = vgtgmb()->queue->process_batch( 10 );

		$this->assertTrue( $result['deferred'] );
		$this->assertSame( 1, $result['remaining'] );
	}
}
