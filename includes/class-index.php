<?php
/**
 * Index class
 *
 * @package Viget\GoogleMapsBlock
 */

namespace Viget\GoogleMapsBlock;

/**
 * Spatial index of placed locations, one row per post. Keeps bounds and distance queries off postmeta.
 */
class Index {

	/**
	 * Schema version.
	 */
	const DB_VERSION = '1';

	/**
	 * Option holding the installed schema version.
	 */
	const DB_VERSION_OPTION = 'vgtgmb_db_version';

	/**
	 * Option holding the cache version, bumped whenever indexed data changes.
	 */
	const CACHE_VERSION_OPTION = 'vgtgmb_cache_version';

	/**
	 * Whether the cache version was bumped this request.
	 *
	 * @var bool
	 */
	private bool $bumped = false;

	/**
	 * Constructor.
	 */
	public function __construct() {
		add_action( 'init', [ $this, 'maybe_install' ], 1 );
		add_action( 'transition_post_status', [ $this, 'on_status_change' ], 10, 3 );
		add_action( 'post_updated', [ $this, 'on_post_updated' ], 10, 3 );
		add_action( 'deleted_post', [ $this, 'delete' ] );
		add_action( 'set_object_terms', [ $this, 'on_terms_change' ] );
	}

	/**
	 * Table name.
	 *
	 * @return string
	 */
	public static function table(): string {
		global $wpdb;

		return $wpdb->prefix . 'vgtgmb_index';
	}

	/**
	 * Create or update the table when the schema version changes.
	 *
	 * @return void
	 */
	public function maybe_install(): void {
		if ( self::DB_VERSION === get_option( self::DB_VERSION_OPTION ) ) {
			return;
		}

		self::install();
	}

	/**
	 * Create or update the table.
	 *
	 * @return void
	 */
	public static function install(): void {
		global $wpdb;

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		$table   = self::table();
		$charset = $wpdb->get_charset_collate();

		dbDelta(
			"CREATE TABLE {$table} (
				post_id bigint(20) unsigned NOT NULL,
				post_type varchar(20) NOT NULL DEFAULT '',
				precision_level varchar(10) NOT NULL DEFAULT '',
				lat decimal(10,7) DEFAULT NULL,
				lng decimal(10,7) DEFAULT NULL,
				south decimal(10,7) NOT NULL,
				west decimal(10,7) NOT NULL,
				north decimal(10,7) NOT NULL,
				east decimal(10,7) NOT NULL,
				has_polygon tinyint(1) NOT NULL DEFAULT 0,
				PRIMARY KEY  (post_id),
				KEY post_type (post_type),
				KEY lat_lng (lat,lng),
				KEY bounds (south,north)
			) {$charset};"
		);

		update_option( self::DB_VERSION_OPTION, self::DB_VERSION, false );
	}

	/**
	 * Current cache version, for map and results caches.
	 *
	 * @return string
	 */
	public static function cache_version(): string {
		return (string) get_option( self::CACHE_VERSION_OPTION, '1' );
	}

	/**
	 * Invalidate map and results caches, once per request.
	 *
	 * @return void
	 */
	public function bump(): void {
		if ( $this->bumped ) {
			return;
		}

		$this->bumped = true;
		update_option( self::CACHE_VERSION_OPTION, (string) time() . wp_rand( 100, 999 ), false );
	}

	/**
	 * Reindex on publish, unpublish and trash.
	 *
	 * @param string   $new_status New status.
	 * @param string   $old_status Old status.
	 * @param \WP_Post $post       Post.
	 *
	 * @return void
	 */
	public function on_status_change( $new_status, $old_status, $post ): void {
		if ( $new_status !== $old_status && Location::is_location_type( $post->post_type ) ) {
			$this->sync( $post->ID );
		}
	}

	/**
	 * Re-sync on a password change, and bump the cache on a rename since marker titles are cached.
	 *
	 * @param int      $post_id     Post ID.
	 * @param \WP_Post $post_after  Post after the update.
	 * @param \WP_Post $post_before Post before the update.
	 *
	 * @return void
	 */
	public function on_post_updated( $post_id, $post_after, $post_before ): void {
		if ( ! Location::is_location_type( $post_after->post_type ) ) {
			return;
		}

		if ( $post_after->post_password !== $post_before->post_password ) {
			$this->sync( (int) $post_id );
		} elseif ( $post_after->post_title !== $post_before->post_title && \in_array( $post_after->post_status, self::statuses(), true ) ) {
			$this->bump();
		}
	}

	/**
	 * Term changes affect filtered maps.
	 *
	 * @param int $object_id Object ID.
	 *
	 * @return void
	 */
	public function on_terms_change( $object_id ): void {
		$post_type = get_post_type( $object_id );

		if ( $post_type && Location::is_location_type( $post_type ) ) {
			$this->bump();
		}
	}

	/**
	 * Statuses that appear on maps.
	 *
	 * @return string[]
	 */
	public static function statuses(): array {
		/**
		 * Filters the post statuses shown on maps.
		 *
		 * @param string[] $statuses Default [ 'publish' ].
		 */
		return (array) apply_filters( 'vgtgmb_indexed_statuses', [ 'publish' ] );
	}

	/**
	 * Whether a post is a WPML translation. Only originals are indexed; WPML maps them to the
	 * current language when results render.
	 *
	 * @param int    $post_id   Post ID.
	 * @param string $post_type Post type.
	 *
	 * @return bool
	 */
	public static function is_translation( int $post_id, string $post_type ): bool {
		$details = apply_filters(
			'wpml_element_language_details', // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WPML hook.
			null,
			[
				'element_id'   => $post_id,
				'element_type' => $post_type,
			]
		);

		return \is_object( $details ) && ! empty( $details->source_language_code );
	}

	/**
	 * Add, update or remove a post's index row from its geocode details.
	 *
	 * @param int $post_id Post ID.
	 *
	 * @return bool Whether the post is indexed.
	 */
	public function sync( int $post_id ): bool {
		global $wpdb;

		$post = get_post( $post_id );
		$row  = $post ? $this->build_row( $post ) : null;

		if ( ! $row ) {
			$this->delete( $post_id );
			return false;
		}

		$existing = $this->get_row( $post_id );

		if ( $existing && self::rows_match( $existing, $row ) ) {
			return true;
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Plugin-owned table.
		$wpdb->replace( self::table(), $row );
		$this->bump();

		/**
		 * Fires after a location is indexed.
		 *
		 * @param int   $post_id Post ID.
		 * @param array $row     Index row.
		 */
		do_action( 'vgtgmb_location_indexed', $post_id, $row );

		return true;
	}

	/**
	 * Build an index row, or null when the post shouldn't be on maps.
	 *
	 * @param \WP_Post $post Post.
	 *
	 * @return array|null
	 */
	public function build_row( \WP_Post $post ): ?array {
		if ( ! Location::is_location_type( $post->post_type )
			|| ! \in_array( $post->post_status, self::statuses(), true )
			|| '' !== $post->post_password
			|| self::is_translation( $post->ID, $post->post_type ) ) {
			return null;
		}

		$geo       = Location::get_geo( $post->ID );
		$precision = $geo['precision'] ?? Location::PRECISION_NONE;

		if ( Location::PRECISION_POINT === $precision && isset( $geo['lat'], $geo['lng'] ) ) {
			$lat    = (float) $geo['lat'];
			$lng    = (float) $geo['lng'];
			$bounds = [ $lat, $lng, $lat, $lng ];
		} elseif ( \in_array( $precision, [ Location::PRECISION_CITY, Location::PRECISION_REGION ], true ) && ! empty( $geo['bounds'] ) ) {
			$lat    = null;
			$lng    = null;
			$bounds = array_map( 'floatval', $geo['bounds'] );
		} else {
			return null;
		}

		return [
			'post_id'         => $post->ID,
			'post_type'       => $post->post_type,
			'precision_level' => $precision,
			'lat'             => $lat,
			'lng'             => $lng,
			'south'           => $bounds[0],
			'west'            => $bounds[1],
			'north'           => $bounds[2],
			'east'            => $bounds[3],
			'has_polygon'     => empty( $geo['polygon'] ) ? 0 : 1,
		];
	}

	/**
	 * Whether a stored row matches a built one.
	 *
	 * @param array $a Row.
	 * @param array $b Row.
	 *
	 * @return bool
	 */
	private static function rows_match( array $a, array $b ): bool {
		$normalize = static fn( $value ) => null === $value ? '' : ( is_numeric( $value ) ? sprintf( '%.7F', (float) $value ) : (string) $value );

		foreach ( $b as $key => $value ) {
			if ( $normalize( $value ) !== $normalize( $a[ $key ] ?? null ) ) {
				return false;
			}
		}

		return true;
	}

	/**
	 * Get a post's index row.
	 *
	 * @param int $post_id Post ID.
	 *
	 * @return array|null
	 */
	public function get_row( int $post_id ): ?array {
		global $wpdb;

		$table = self::table();

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Plugin-owned table.
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE post_id = %d", $post_id ), ARRAY_A );

		return $row ? $row : null;
	}

	/**
	 * Remove a post's index row.
	 *
	 * @param int $post_id Post ID.
	 *
	 * @return void
	 */
	public function delete( $post_id ): void {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Plugin-owned table.
		if ( $wpdb->delete( self::table(), [ 'post_id' => (int) $post_id ] ) ) {
			$this->bump();
		}
	}

	/**
	 * Remove rows for post types that no longer hold locations.
	 *
	 * @return void
	 */
	public function prune(): void {
		global $wpdb;

		$table      = self::table();
		$post_types = Location::post_types();

		if ( ! $post_types ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Plugin-owned table.
			$wpdb->query( "DELETE FROM {$table}" );
		} else {
			$placeholders = implode( ',', array_fill( 0, \count( $post_types ), '%s' ) );

			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- Plugin-owned table; placeholders built above.
			$wpdb->query( $wpdb->prepare( "DELETE FROM {$table} WHERE post_type NOT IN ({$placeholders})", $post_types ) );
		}

		$this->bump();
	}

	/**
	 * Query index rows.
	 *
	 * @param array $args {
	 *     Query args.
	 *
	 *     @type string[] $post_types Post types. Defaults to all location post types.
	 *     @type float[]  $bounds     Only rows overlapping these bounds.
	 *     @type string[] $precision  Only these precisions.
	 *     @type int[]    $post__in   Only these post IDs.
	 * }
	 *
	 * @return array[] Rows keyed by post ID.
	 */
	public function query( array $args = [] ): array {
		global $wpdb;

		$table      = self::table();
		$post_types = array_values( array_intersect( (array) ( $args['post_types'] ?? Location::post_types() ), Location::post_types() ) );

		if ( ! $post_types ) {
			return [];
		}

		$where  = [ 'post_type IN (' . implode( ',', array_fill( 0, \count( $post_types ), '%s' ) ) . ')' ];
		$values = $post_types;

		if ( ! empty( $args['precision'] ) ) {
			$precision = array_values( (array) $args['precision'] );
			$where[]   = 'precision_level IN (' . implode( ',', array_fill( 0, \count( $precision ), '%s' ) ) . ')';
			$values    = array_merge( $values, $precision );
		}

		if ( isset( $args['post__in'] ) ) {
			$ids = array_values( array_filter( array_map( 'absint', (array) $args['post__in'] ) ) );

			if ( ! $ids ) {
				return [];
			}

			$where[] = 'post_id IN (' . implode( ',', $ids ) . ')';
		}

		$bounds = $args['bounds'] ?? null;

		if ( $bounds ) {
			$where[]  = 'south <= %f AND north >= %f';
			$values[] = $bounds[2];
			$values[] = $bounds[0];

			$spans = [];
			foreach ( Geometry::split_bounds( $bounds ) as $part ) {
				$spans[]  = '(west <= %f AND east >= %f) OR (west > east)';
				$values[] = $part[3];
				$values[] = $part[1];
			}

			$where[] = '(' . implode( ' OR ', $spans ) . ')';
		}

		$sql = "SELECT * FROM {$table} WHERE " . implode( ' AND ', $where );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- Plugin-owned table; values prepared.
		$rows = (array) $wpdb->get_results( $wpdb->prepare( $sql, $values ), ARRAY_A );

		if ( $bounds ) {
			$polygon_ids = [];

			foreach ( $rows as $row ) {
				if ( ! empty( $row['has_polygon'] ) && Location::PRECISION_POINT !== $row['precision_level'] ) {
					$polygon_ids[] = (int) $row['post_id'];
				}
			}

			// row_in_bounds() reads polygons from meta, so load it in one query.
			if ( $polygon_ids ) {
				update_meta_cache( 'post', $polygon_ids );
			}
		}

		$results = [];

		foreach ( $rows as $row ) {
			if ( $bounds && ! $this->row_in_bounds( $row, $bounds ) ) {
				continue;
			}

			$results[ (int) $row['post_id'] ] = $row;
		}

		return $results;
	}

	/**
	 * Exact overlap check for a row: point in bounds, or polygon/bounds overlap.
	 *
	 * @param array   $row    Index row.
	 * @param float[] $bounds Bounds.
	 *
	 * @return bool
	 */
	public function row_in_bounds( array $row, array $bounds ): bool {
		if ( Location::PRECISION_POINT === $row['precision_level'] ) {
			return Geometry::point_in_bounds( [ (float) $row['lat'], (float) $row['lng'] ], $bounds );
		}

		$row_bounds = [ (float) $row['south'], (float) $row['west'], (float) $row['north'], (float) $row['east'] ];

		if ( ! Geometry::bounds_intersect( $row_bounds, $bounds ) ) {
			return false;
		}

		if ( empty( $row['has_polygon'] ) ) {
			return true;
		}

		$polygon = Location::get_geo( (int) $row['post_id'] )['polygon'] ?? [];

		return ! $polygon || Geometry::polygon_intersects_bounds( $polygon, $bounds );
	}

	/**
	 * Count rows by precision.
	 *
	 * @return array Precision => count.
	 */
	public function counts(): array {
		global $wpdb;

		$table = self::table();

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Plugin-owned table.
		$rows = (array) $wpdb->get_results( "SELECT precision_level, COUNT(*) AS total FROM {$table} GROUP BY precision_level", ARRAY_A );

		return wp_list_pluck( $rows, 'total', 'precision_level' );
	}
}
