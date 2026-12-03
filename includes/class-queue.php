<?php
/**
 * Queue class
 *
 * @package Viget\GoogleMapsBlock
 */

namespace Viget\GoogleMapsBlock;

/**
 * Places locations in the background: watches address changes, geocodes in batches, refreshes
 * expiring coordinates and keeps the index in step.
 */
class Queue {

	/**
	 * Batch event hook.
	 */
	const CRON_HOOK = 'vgtgmb_process_queue';

	/**
	 * Daily refresh event hook.
	 */
	const REFRESH_HOOK = 'vgtgmb_refresh_expired';

	/**
	 * Lock option.
	 */
	const LOCK_OPTION = 'vgtgmb_queue_lock';

	/**
	 * Option holding a hash of the server key, to notice key changes.
	 */
	const KEY_HASH_OPTION = 'vgtgmb_server_key_hash';

	/**
	 * Saves of this many locations or fewer are placed right away from the admin.
	 */
	const IMMEDIATE_LIMIT = 3;

	/**
	 * Seconds before retrying after a deferral.
	 */
	const RETRY_DELAY = 15 * MINUTE_IN_SECONDS;

	/**
	 * Seconds a batch may run.
	 */
	const TIME_LIMIT = 25;

	/**
	 * Statuses.
	 */
	const STATUS_PENDING  = 'pending';
	const STATUS_GEOCODED = 'geocoded';
	const STATUS_MANUAL   = 'manual';
	const STATUS_AREA     = 'area';
	const STATUS_FAILED   = 'failed';
	const STATUS_NONE     = 'none';

	/**
	 * Posts whose location fields changed this request.
	 *
	 * @var int[]
	 */
	private array $changed = [];

	/**
	 * Whether this class is writing geocode meta (so its own writes aren't tracked).
	 *
	 * @var bool
	 */
	private bool $writing = false;

	/**
	 * Constructor.
	 */
	public function __construct() {
		add_action( 'added_post_meta', [ $this, 'track_meta' ], 10, 3 );
		add_action( 'updated_post_meta', [ $this, 'track_meta' ], 10, 3 );
		add_action( 'deleted_post_meta', [ $this, 'track_meta' ], 10, 3 );
		add_action( 'save_post', [ $this, 'track_save' ], 20, 2 );
		add_action( 'shutdown', [ $this, 'process_changes' ] );
		add_action( self::CRON_HOOK, [ $this, 'run' ] );
		add_action( self::REFRESH_HOOK, [ $this, 'refresh_expired' ] );
		add_action( 'init', [ $this, 'schedule_refresh' ] );
		add_action( 'admin_init', [ $this, 'check_key_change' ] );
	}

	/**
	 * Track location field changes.
	 *
	 * @param int|int[] $meta_ids  Meta ID(s).
	 * @param int       $object_id Post ID.
	 * @param string    $meta_key  Meta key.
	 *
	 * @return void
	 */
	public function track_meta( $meta_ids, $object_id, $meta_key ): void {
		if ( ! $this->writing && $this->is_address_key( (int) $object_id, (string) $meta_key ) ) {
			$this->changed[ (int) $object_id ] = (int) $object_id;
		}
	}

	/**
	 * Whether a meta key holds a field that places a post.
	 *
	 * @param int    $post_id  Post ID.
	 * @param string $meta_key Meta key.
	 *
	 * @return bool
	 */
	private function is_address_key( int $post_id, string $meta_key ): bool {
		$post_type = get_post_type( $post_id );

		if ( ! $post_type || ! Location::is_location_type( $post_type ) ) {
			return false;
		}

		$fields = array_intersect_key( Location::fields( $post_type ), array_flip( Location::ADDRESS_FIELDS ) );

		return \in_array( $meta_key, $fields, true );
	}

	/**
	 * New locations, or ones never placed, get placed when saved.
	 *
	 * @param int      $post_id Post ID.
	 * @param \WP_Post $post    Post.
	 *
	 * @return void
	 */
	public function track_save( $post_id, $post ): void {
		if ( wp_is_post_revision( $post_id ) || wp_is_post_autosave( $post_id ) || ! Location::is_location_type( $post->post_type ) ) {
			return;
		}

		if ( ! get_post_meta( $post_id, Location::STATUS_KEY, true ) ) {
			$this->changed[ (int) $post_id ] = (int) $post_id;
		}
	}

	/**
	 * Place changed locations at the end of the request.
	 *
	 * @return void
	 */
	public function process_changes(): void {
		if ( ! $this->changed ) {
			return;
		}

		$changed       = $this->changed;
		$this->changed = [];
		$immediate     = \count( $changed ) <= self::IMMEDIATE_LIMIT
			&& ! wp_doing_cron()
			&& ! ( \defined( 'WP_CLI' ) && WP_CLI )
			&& is_user_logged_in();

		/**
		 * Filters whether changed locations are geocoded during the request or queued.
		 *
		 * @param bool  $immediate Default true for admin saves of three locations or fewer.
		 * @param int[] $post_ids  Changed post IDs.
		 */
		$immediate = (bool) apply_filters( 'vgtgmb_geocode_immediately', $immediate, array_values( $changed ) );
		$queued    = false;

		foreach ( $changed as $post_id ) {
			if ( ! get_post( $post_id ) ) {
				continue;
			}

			if ( ! $this->needs_placing( $post_id ) ) {
				vgtgmb()->index->sync( $post_id );
				continue;
			}

			// Manual coordinates and empty addresses need no request, so they're always done now.
			$fields    = Location::get_fields( $post_id );
			$precision = Location::get_target_precision( $fields, $post_id );

			if ( $immediate || Location::has_manual_coordinates( $fields ) || Location::PRECISION_NONE === $precision ) {
				if ( 'deferred' !== $this->place( $post_id ) ) {
					continue;
				}
			}

			$this->set_status( $post_id, self::STATUS_PENDING );
			$queued = true;
		}

		if ( $queued ) {
			$this->schedule();
		}
	}

	/**
	 * Whether a post's placement is out of date.
	 *
	 * @param int $post_id Post ID.
	 *
	 * @return bool
	 */
	public function needs_placing( int $post_id ): bool {
		$geo    = Location::get_geo( $post_id );
		$status = get_post_meta( $post_id, Location::STATUS_KEY, true );

		return ! $geo || self::STATUS_PENDING === $status || ( $geo['hash'] ?? '' ) !== Location::hash( Location::get_fields( $post_id ) );
	}

	/**
	 * Schedule a batch.
	 *
	 * @param int $delay Seconds from now.
	 *
	 * @return void
	 */
	public function schedule( int $delay = 0 ): void {
		$next = wp_next_scheduled( self::CRON_HOOK );

		if ( $next && $next <= time() + $delay ) {
			return;
		}

		if ( $next ) {
			wp_unschedule_event( $next, self::CRON_HOOK );
		}

		wp_schedule_single_event( time() + $delay, self::CRON_HOOK );

		if ( 0 === $delay && ! wp_doing_cron() && ! ( \defined( 'WP_CLI' ) && WP_CLI ) ) {
			spawn_cron();
		}
	}

	/**
	 * Schedule the daily refresh of expiring coordinates.
	 *
	 * @return void
	 */
	public function schedule_refresh(): void {
		if ( ! wp_next_scheduled( self::REFRESH_HOOK ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', self::REFRESH_HOOK );
		}
	}

	/**
	 * Run a batch from cron.
	 *
	 * @return void
	 */
	public function run(): void {
		// Cron drops the event before running it, so keep one in place in case this run dies.
		$this->schedule( self::RETRY_DELAY );
		$heartbeat = wp_next_scheduled( self::CRON_HOOK );

		$result = $this->process_batch();

		if ( $result['deferred'] ) {
			$this->schedule( self::RETRY_DELAY );
		} elseif ( $result['remaining'] > 0 ) {
			$this->schedule( 30 );
		} elseif ( $heartbeat && wp_next_scheduled( self::CRON_HOOK ) === $heartbeat ) {
			wp_unschedule_event( $heartbeat, self::CRON_HOOK );
		}
	}

	/**
	 * Place a batch of pending locations.
	 *
	 * @param int|null $limit Batch size. Defaults to the setting.
	 *
	 * @return array { processed: int, deferred: bool, remaining: int, locked: bool }
	 */
	public function process_batch( ?int $limit = null ): array {
		$result = [
			'processed' => 0,
			'deferred'  => false,
			'remaining' => 0,
			'locked'    => false,
		];

		if ( ! $this->lock() ) {
			$result['locked']    = true;
			$result['remaining'] = $this->count_pending();
			return $result;
		}

		$limit = $limit ?? (int) vgtgmb()->settings->get( 'batch_size' );
		$start = microtime( true );

		try {
			foreach ( $this->get_pending( $limit ) as $post_id ) {
				if ( microtime( true ) - $start > self::TIME_LIMIT ) {
					break;
				}

				if ( 'deferred' === $this->place( $post_id ) ) {
					$result['deferred'] = true;
					break;
				}

				++$result['processed'];
			}
		} finally {
			$this->unlock();
		}

		$result['remaining'] = $this->count_pending();

		if ( $result['processed'] && ! $result['remaining'] ) {
			/**
			 * Fires when the queue empties.
			 */
			do_action( 'vgtgmb_queue_complete' );
		}

		return $result;
	}

	/**
	 * Take the lock. Expires after five minutes in case a run dies.
	 *
	 * @return bool
	 */
	private function lock(): bool {
		if ( add_option( self::LOCK_OPTION, time(), '', false ) ) {
			return true;
		}

		if ( (int) get_option( self::LOCK_OPTION ) < time() - 5 * MINUTE_IN_SECONDS ) {
			update_option( self::LOCK_OPTION, time(), false );
			return true;
		}

		return false;
	}

	/**
	 * Release the lock.
	 *
	 * @return void
	 */
	private function unlock(): void {
		delete_option( self::LOCK_OPTION );
	}

	/**
	 * Pending post IDs, oldest change first.
	 *
	 * @param int $limit Limit.
	 *
	 * @return int[]
	 */
	public function get_pending( int $limit ): array {
		$post_types = Location::post_types();

		if ( ! $post_types ) {
			return [];
		}

		return array_map(
			'intval',
			get_posts(
				[
					'post_type'        => $post_types,
					// Match get_counts(); 'any' skips statuses excluded from search.
					'post_status'      => array_values( array_diff( get_post_stati(), [ 'trash', 'auto-draft', 'inherit' ] ) ),
					'posts_per_page'   => $limit,
					'fields'           => 'ids',
					'orderby'          => 'modified',
					'order'            => 'ASC',
					'meta_key'         => Location::STATUS_KEY, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- Background job.
					'meta_value'       => self::STATUS_PENDING, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- Background job.
					'suppress_filters' => true,
					'no_found_rows'    => true,
				]
			)
		);
	}

	/**
	 * Count pending locations.
	 *
	 * @return int
	 */
	public function count_pending(): int {
		return $this->get_counts()[ self::STATUS_PENDING ] ?? 0;
	}

	/**
	 * Count locations by status.
	 *
	 * @return array Status => count.
	 */
	public function get_counts(): array {
		global $wpdb;

		$post_types = Location::post_types();

		if ( ! $post_types ) {
			return [];
		}

		$placeholders = implode( ',', array_fill( 0, \count( $post_types ), '%s' ) );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Status counts for the admin.
		$rows = (array) $wpdb->get_results(
			$wpdb->prepare(
				// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- Placeholders built above.
				"SELECT COALESCE(m.meta_value, '') AS status, COUNT(*) AS total FROM {$wpdb->posts} p LEFT JOIN {$wpdb->postmeta} m ON m.post_id = p.ID AND m.meta_key = %s WHERE p.post_type IN ({$placeholders}) AND p.post_status NOT IN ('trash','auto-draft','inherit') GROUP BY status",
				array_merge( [ Location::STATUS_KEY ], $post_types )
			),
			ARRAY_A
		);

		$counts = [];

		foreach ( $rows as $row ) {
			$counts[ '' === $row['status'] ? 'unplaced' : $row['status'] ] = (int) $row['total'];
		}

		return $counts;
	}

	/**
	 * Place one location: manual point, geocoded point, city bounds, state bounds, in that order.
	 *
	 * @param int $post_id Post ID.
	 *
	 * @return string The new status, or "deferred".
	 */
	public function place( int $post_id ): string {
		$fields    = Location::get_fields( $post_id );
		$precision = Location::get_target_precision( $fields, $post_id );
		$hash      = Location::hash( $fields );
		$geocoder  = vgtgmb()->geocoder;
		$context   = [
			'fields'  => $fields,
			'country' => $fields['country'],
		];

		if ( Location::has_manual_coordinates( $fields ) ) {
			return $this->save(
				$post_id,
				self::STATUS_MANUAL,
				[
					'precision' => Location::PRECISION_POINT,
					'lat'       => (float) $fields['lat'],
					'lng'       => (float) $fields['lng'],
					'provider'  => 'manual',
					'hash'      => $hash,
				]
			);
		}

		if ( Location::PRECISION_NONE === $precision ) {
			return $this->save(
				$post_id,
				self::STATUS_NONE,
				[
					'precision' => Location::PRECISION_NONE,
					'hash'      => $hash,
				]
			);
		}

		$error = null;

		if ( Location::PRECISION_POINT === $precision ) {
			$result = $geocoder->geocode( Location::geocoding_address( $fields, $precision ), $context + [ 'precision' => $precision ] );

			if ( is_wp_error( $result ) && Geocoder::ERROR_DEFERRED === $result->get_error_code() ) {
				return 'deferred';
			}

			if ( ! is_wp_error( $result ) && Location::PRECISION_POINT === $result['precision'] ) {
				return $this->save(
					$post_id,
					self::STATUS_GEOCODED,
					[
						'precision' => Location::PRECISION_POINT,
						'lat'       => $result['lat'],
						'lng'       => $result['lng'],
						'place_id'  => $result['place_id'] ?? '',
						'label'     => $result['label'] ?? '',
						'provider'  => $result['provider'],
						'hash'      => $hash,
					],
					! empty( $result['expires'] ) ? (int) ( $result['fetched'] ?? time() ) : 0
				);
			}

			$error     = is_wp_error( $result ) ? $result->get_error_message() : __( 'Address matched an area, not a street address.', 'viget-google-maps-block' );
			$precision = '' !== $fields['city'] ? Location::PRECISION_CITY : Location::PRECISION_REGION;
		}

		foreach ( [ Location::PRECISION_CITY, Location::PRECISION_REGION ] as $level ) {
			if ( Location::PRECISION_REGION === $precision && Location::PRECISION_CITY === $level ) {
				continue;
			}

			if ( Location::PRECISION_CITY === $level && '' === $fields['city'] ) {
				continue;
			}

			$result = $geocoder->geocode(
				Location::geocoding_address( $fields, $level ),
				$context + [
					'precision' => $level,
					'purpose'   => 'boundary',
					'boundary'  => true,
				]
			);

			if ( is_wp_error( $result ) && Geocoder::ERROR_DEFERRED === $result->get_error_code() ) {
				return 'deferred';
			}

			if ( ! is_wp_error( $result ) && ! empty( $result['bounds'] ) ) {
				return $this->save(
					$post_id,
					self::STATUS_AREA,
					[
						'precision' => $level,
						'center'    => [ $result['lat'], $result['lng'] ],
						'bounds'    => $result['bounds'],
						'polygon'   => $result['polygon'] ?? [],
						'label'     => $result['label'] ?? '',
						'provider'  => $result['provider'],
						'hash'      => $hash,
						'note'      => $error,
					]
				);
			}

			$error = is_wp_error( $result ) ? $result->get_error_message() : $error;
		}

		return $this->save(
			$post_id,
			self::STATUS_FAILED,
			[
				'precision' => Location::PRECISION_NONE,
				'hash'      => $hash,
				'error'     => $error ? $error : __( 'Not found.', 'viget-google-maps-block' ),
			]
		);
	}

	/**
	 * Save placement details, flat meta and the index row.
	 *
	 * @param int    $post_id Post ID.
	 * @param string $status  Status.
	 * @param array  $geo     Geocode details.
	 * @param int    $fetched When expiring coordinates were fetched from the provider. 0 if they don't expire.
	 *
	 * @return string Status.
	 */
	private function save( int $post_id, string $status, array $geo, int $fetched = 0 ): string {
		$geo['status'] = $status;
		$geo['time']   = time();

		$this->writing = true;

		update_post_meta( $post_id, Location::GEO_KEY, $geo );
		$this->set_status( $post_id, $status );

		if ( Location::PRECISION_POINT === $geo['precision'] ) {
			update_post_meta( $post_id, Location::LAT_KEY, (string) $geo['lat'] );
			update_post_meta( $post_id, Location::LNG_KEY, (string) $geo['lng'] );
		} else {
			delete_post_meta( $post_id, Location::LAT_KEY );
			delete_post_meta( $post_id, Location::LNG_KEY );
		}

		$ttl = (int) vgtgmb()->settings->get( 'geocode_ttl_days' );

		/**
		 * Filters how many days geocoded coordinates are kept before they're refreshed. 0 keeps them.
		 *
		 * @param int $ttl     Days. Defaults to the setting (30).
		 * @param int $post_id Post ID.
		 */
		$ttl = (int) apply_filters( 'vgtgmb_geocode_ttl', $ttl, $post_id );

		// Counted from the fetch, so a cached result doesn't extend the coordinates' age.
		if ( $fetched && $ttl > 0 ) {
			update_post_meta( $post_id, Location::EXPIRES_KEY, $fetched + $ttl * DAY_IN_SECONDS );
		} else {
			delete_post_meta( $post_id, Location::EXPIRES_KEY );
		}

		$this->writing = false;

		vgtgmb()->index->sync( $post_id );

		Log::add( 'placed', sprintf( '#%d %s', $post_id, $status ), array_intersect_key( $geo, array_flip( [ 'precision', 'provider', 'error', 'note' ] ) ) );

		return $status;
	}

	/**
	 * Set the queue status meta.
	 *
	 * @param int    $post_id Post ID.
	 * @param string $status  Status.
	 *
	 * @return void
	 */
	private function set_status( int $post_id, string $status ): void {
		$writing       = $this->writing;
		$this->writing = true;
		update_post_meta( $post_id, Location::STATUS_KEY, $status );
		$this->writing = $writing;
	}

	/**
	 * Queue locations by status.
	 *
	 * @param string[] $statuses Statuses to queue. "unplaced" means never placed. Empty means all.
	 *
	 * @return int Number queued.
	 */
	public function queue( array $statuses = [] ): int {
		$post_types = Location::post_types();

		if ( ! $post_types ) {
			return 0;
		}

		$args = [
			'post_type'        => $post_types,
			'post_status'      => 'any',
			'posts_per_page'   => -1,
			'fields'           => 'ids',
			'suppress_filters' => true,
			'no_found_rows'    => true,
		];

		if ( $statuses ) {
			$meta_query = [ 'relation' => 'OR' ];

			if ( \in_array( 'unplaced', $statuses, true ) ) {
				$meta_query[] = [
					'key'     => Location::STATUS_KEY,
					'compare' => 'NOT EXISTS',
				];
			}

			$statuses = array_diff( $statuses, [ 'unplaced' ] );

			if ( $statuses ) {
				$meta_query[] = [
					'key'     => Location::STATUS_KEY,
					'value'   => array_values( $statuses ),
					'compare' => 'IN',
				];
			}

			$args['meta_query'] = $meta_query; // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Admin tool.
		}

		$ids = get_posts( $args );

		foreach ( $ids as $post_id ) {
			$this->set_status( (int) $post_id, self::STATUS_PENDING );
		}

		if ( $ids ) {
			$this->schedule();
		}

		return \count( $ids );
	}

	/**
	 * Queue geocoded locations whose coordinates have expired.
	 *
	 * @return int Number queued.
	 */
	public function refresh_expired(): int {
		$ids = get_posts(
			[
				'post_type'        => Location::post_types(),
				'post_status'      => 'any',
				'posts_per_page'   => -1,
				'fields'           => 'ids',
				'suppress_filters' => true,
				'no_found_rows'    => true,
				'meta_query'       => [ // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Daily background job.
					[
						'key'     => Location::EXPIRES_KEY,
						'value'   => time(),
						'compare' => '<=',
						'type'    => 'NUMERIC',
					],
				],
			]
		);

		foreach ( $ids as $post_id ) {
			// The old coordinates stay until the refresh succeeds.
			$this->set_status( (int) $post_id, self::STATUS_PENDING );
		}

		if ( $ids ) {
			$this->schedule();
		}

		return \count( $ids );
	}

	/**
	 * When the server key changes, clear the cache, resume providers and retry failures.
	 *
	 * @return void
	 */
	public function check_key_change(): void {
		$hash = md5( Providers\Google::class . (string) vgtgmb()->settings->get( 'server_key' ) );
		$last = get_option( self::KEY_HASH_OPTION );

		if ( $hash === $last ) {
			return;
		}

		update_option( self::KEY_HASH_OPTION, $hash, false );

		if ( false === $last ) {
			return;
		}

		vgtgmb()->geocoder->clear_cache();
		vgtgmb()->geocoder->resume();
		$this->queue( [ self::STATUS_FAILED, self::STATUS_AREA, 'unplaced' ] );
	}
}
