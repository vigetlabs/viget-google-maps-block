<?php
/**
 * Admin class
 *
 * @package Viget\GoogleMapsBlock
 */

namespace Viget\GoogleMapsBlock;

/**
 * Status & Tools and Log tabs, the Map column, notices and the editor sidebar.
 */
class Admin {

	/**
	 * Admin-post action for tools.
	 */
	const TOOL_ACTION = 'vgtgmb_tool';

	/**
	 * Constructor.
	 */
	public function __construct() {
		add_filter( 'vgtgmb_settings_tabs', [ $this, 'add_tabs' ], 5 );
		add_action( 'vgtgmb_settings_tab_tools', [ $this, 'render_tools' ] );
		add_action( 'vgtgmb_settings_tab_log', [ $this, 'render_log' ] );
		add_action( 'admin_post_' . self::TOOL_ACTION, [ $this, 'run_tool' ] );
		add_action( 'admin_init', [ $this, 'register_columns' ] );
		add_action( 'admin_notices', [ $this, 'notices' ] );
		add_action( 'enqueue_block_editor_assets', [ $this, 'enqueue_editor' ] );
	}

	/**
	 * Add the Status & Tools and Log tabs.
	 *
	 * @param array $tabs Tabs.
	 *
	 * @return array
	 */
	public function add_tabs( array $tabs ): array {
		$tabs['tools'] = __( 'Status & Tools', 'viget-google-maps-block' );

		if ( vgtgmb()->settings->feature( 'debug_log' ) ) {
			$tabs['log'] = __( 'Log', 'viget-google-maps-block' );
		}

		return $tabs;
	}

	/**
	 * Tools offered on the Status & Tools tab.
	 *
	 * @return array Tool => label.
	 */
	public static function tools(): array {
		return [
			'process'       => __( 'Geocode queued locations now', 'viget-google-maps-block' ),
			'queue_missing' => __( 'Queue locations that were never placed', 'viget-google-maps-block' ),
			'retry_failed'  => __( 'Retry failed locations', 'viget-google-maps-block' ),
			'queue_all'     => __( 'Re-geocode every location', 'viget-google-maps-block' ),
			'reindex'       => __( 'Rebuild the map index', 'viget-google-maps-block' ),
			'resume'        => __( 'Resume paused providers', 'viget-google-maps-block' ),
			'clear_cache'   => __( 'Clear cached geocoding and map data', 'viget-google-maps-block' ),
			'clear_log'     => __( 'Clear the log', 'viget-google-maps-block' ),
		];
	}

	/**
	 * Status labels.
	 *
	 * @return array Status => label.
	 */
	public static function status_labels(): array {
		return [
			Queue::STATUS_GEOCODED => __( 'Pinned', 'viget-google-maps-block' ),
			Queue::STATUS_MANUAL   => __( 'Pinned by hand', 'viget-google-maps-block' ),
			Queue::STATUS_AREA     => __( 'City or state only', 'viget-google-maps-block' ),
			Queue::STATUS_PENDING  => __( 'Waiting to geocode', 'viget-google-maps-block' ),
			Queue::STATUS_FAILED   => __( 'Not found', 'viget-google-maps-block' ),
			Queue::STATUS_NONE     => __( 'Not enough address', 'viget-google-maps-block' ),
			'unplaced'             => __( 'Never placed', 'viget-google-maps-block' ),
		];
	}

	/**
	 * Render the Status & Tools tab.
	 *
	 * @return void
	 */
	public function render_tools(): void {
		$counts   = vgtgmb()->queue->get_counts();
		$stats    = vgtgmb()->geocoder->get_stats();
		$labels   = self::status_labels();
		$tools    = self::tools();
		$geocoder = vgtgmb()->geocoder;
		$outdated = vgtgmb()->templates->get_outdated();

		require VGTGMB_PLUGIN_PATH . 'views/admin/tools.php';
	}

	/**
	 * Render the Log tab.
	 *
	 * @return void
	 */
	public function render_log(): void {
		$log = array_reverse( Log::get() );

		require VGTGMB_PLUGIN_PATH . 'views/admin/log.php';
	}

	/**
	 * Run a tool from the Status & Tools tab.
	 *
	 * @return void
	 */
	public function run_tool(): void {
		if ( ! current_user_can( Settings::capability() ) ) {
			wp_die( esc_html__( 'You don’t have permission to do that.', 'viget-google-maps-block' ), 403 );
		}

		check_admin_referer( self::TOOL_ACTION );

		$tool    = sanitize_key( $_POST['tool'] ?? '' );
		$queue   = vgtgmb()->queue;
		$message = '';

		switch ( $tool ) {
			case 'process':
				$result = $queue->process_batch();
				/* translators: 1: locations placed, 2: locations left. */
				$message = sprintf( __( 'Placed %1$d locations. %2$d left; the rest run in the background.', 'viget-google-maps-block' ), $result['processed'], $result['remaining'] );
				if ( $result['remaining'] ) {
					$queue->schedule();
				}
				break;
			case 'queue_missing':
				/* translators: %d: number of locations. */
				$message = sprintf( __( 'Queued %d locations.', 'viget-google-maps-block' ), $queue->queue( [ 'unplaced' ] ) );
				break;
			case 'retry_failed':
				/* translators: %d: number of locations. */
				$message = sprintf( __( 'Queued %d locations.', 'viget-google-maps-block' ), $queue->queue( [ Queue::STATUS_FAILED ] ) );
				break;
			case 'queue_all':
				/* translators: %d: number of locations. */
				$message = sprintf( __( 'Queued %d locations.', 'viget-google-maps-block' ), $queue->queue() );
				break;
			case 'reindex':
				Index::install();
				vgtgmb()->index->prune();
				foreach ( get_posts(
					[
						'post_type'        => Location::post_types(),
						'post_status'      => 'any',
						'posts_per_page'   => -1,
						'fields'           => 'ids',
						'suppress_filters' => true,
					]
				) as $post_id ) {
					vgtgmb()->index->sync( (int) $post_id );
				}
				$message = __( 'Rebuilt the map index.', 'viget-google-maps-block' );
				break;
			case 'resume':
				vgtgmb()->geocoder->resume();
				$queue->schedule();
				$message = __( 'Providers resumed.', 'viget-google-maps-block' );
				break;
			case 'clear_cache':
				vgtgmb()->geocoder->clear_cache();
				vgtgmb()->index->bump();
				$message = __( 'Caches cleared.', 'viget-google-maps-block' );
				break;
			case 'clear_log':
				Log::clear();
				$message = __( 'Log cleared.', 'viget-google-maps-block' );
				break;
		}

		if ( $message ) {
			add_settings_error( Settings::OPTION_NAME, 'vgtgmb_tool', $message, 'success' );
			set_transient( 'settings_errors', get_settings_errors(), 30 );
		}

		wp_safe_redirect(
			add_query_arg(
				[
					'page'             => Settings::PAGE_SLUG,
					'tab'              => 'tools',
					'settings-updated' => 'true',
				],
				admin_url( 'options-general.php' )
			)
		);
		exit;
	}

	/**
	 * Add the Map column to location list tables.
	 *
	 * @return void
	 */
	public function register_columns(): void {
		foreach ( Location::post_types() as $post_type ) {
			add_filter(
				"manage_{$post_type}_posts_columns",
				static function ( $columns ) {
					$columns['vgtgmb_map'] = __( 'Map', 'viget-google-maps-block' );
					return $columns;
				}
			);

			add_action( "manage_{$post_type}_posts_custom_column", [ $this, 'render_column' ], 10, 2 );
		}
	}

	/**
	 * Render the Map column.
	 *
	 * @param string $column  Column.
	 * @param int    $post_id Post ID.
	 *
	 * @return void
	 */
	public function render_column( $column, $post_id ): void {
		if ( 'vgtgmb_map' !== $column ) {
			return;
		}

		$status = (string) get_post_meta( $post_id, Location::STATUS_KEY, true );
		$labels = self::status_labels();
		$geo    = Location::get_geo( (int) $post_id );
		$label  = $labels[ $status ? $status : 'unplaced' ] ?? $status;

		if ( Queue::STATUS_AREA === $status ) {
			$label = Location::PRECISION_CITY === ( $geo['precision'] ?? '' ) ? __( 'City only', 'viget-google-maps-block' ) : __( 'State or province only', 'viget-google-maps-block' );
		}

		echo esc_html( $label );

		if ( ! empty( $geo['error'] ) ) {
			echo '<br><small>' . esc_html( $geo['error'] ) . '</small>';
		}
	}

	/**
	 * Warn when keys are missing.
	 *
	 * @return void
	 */
	public function notices(): void {
		$screen = get_current_screen();

		if ( ! $screen || ! current_user_can( Settings::capability() ) ) {
			return;
		}

		$relevant = 'settings_page_' . Settings::PAGE_SLUG === $screen->id || ( 'edit' === $screen->base && Location::is_location_type( (string) $screen->post_type ) );

		if ( ! $relevant ) {
			return;
		}

		$missing = [];

		if ( '' === Map::browser_key() ) {
			$missing[] = __( 'browser API key', 'viget-google-maps-block' );
		}

		if ( '' === Providers\Google::get_key() && \in_array( 'google', (array) vgtgmb()->settings->get( 'provider_order' ), true ) ) {
			$missing[] = __( 'server API key', 'viget-google-maps-block' );
		}

		if ( 'DEMO_MAP_ID' === Map::map_id() ) {
			$missing[] = __( 'Map ID', 'viget-google-maps-block' );
		}

		if ( ! $missing ) {
			return;
		}

		printf(
			'<div class="notice notice-warning"><p>%s <a href="%s">%s</a></p></div>',
			/* translators: %s: list of missing settings. */
			esc_html( sprintf( __( 'Google Maps needs a %s.', 'viget-google-maps-block' ), wp_sprintf_l( '%l', $missing ) ) ),
			esc_url( admin_url( 'options-general.php?page=' . Settings::PAGE_SLUG ) ),
			esc_html__( 'Open settings', 'viget-google-maps-block' )
		);
	}

	/**
	 * Load the location fields sidebar for location post types.
	 *
	 * @return void
	 */
	public function enqueue_editor(): void {
		$screen = get_current_screen();

		if ( ! $screen || ! Location::is_location_type( (string) $screen->post_type ) ) {
			return;
		}

		$asset_file = VGTGMB_PLUGIN_PATH . 'build/editor/index.asset.php';

		if ( ! file_exists( $asset_file ) ) {
			return;
		}

		$asset = require $asset_file;

		wp_enqueue_script( 'vgtgmb-editor', VGTGMB_PLUGIN_URL . 'build/editor/index.js', $asset['dependencies'], $asset['version'], true );
		wp_set_script_translations( 'vgtgmb-editor', 'viget-google-maps-block', VGTGMB_PLUGIN_PATH . 'languages' );

		$countries    = Location_Data::countries();
		$subdivisions = [];

		foreach ( array_keys( $countries ) as $country ) {
			$subdivisions[ $country ] = Location_Data::subdivisions( $country );
		}

		wp_localize_script(
			'vgtgmb-editor',
			'vgtgmbEditor',
			[
				'fields'       => Location::fields( (string) $screen->post_type ),
				'geoKey'       => Location::GEO_KEY,
				'countries'    => $countries,
				'subdivisions' => $subdivisions,
				'statusLabels' => self::status_labels(),
				'autocomplete' => vgtgmb()->settings->feature( 'autocomplete' ) ? Map::browser_key() : '',
				'mapId'        => Map::map_id(),
			]
		);
	}
}
