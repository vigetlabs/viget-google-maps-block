<?php
/**
 * CLI class
 *
 * @package Viget\GoogleMapsBlock
 */

namespace Viget\GoogleMapsBlock;

/**
 * Manage map locations, geocoding and the index.
 */
class CLI {

	/**
	 * Show location counts by status, today's geocoding and paused providers.
	 *
	 * ## EXAMPLES
	 *
	 *     wp vgtgmb status
	 *
	 * @return void
	 */
	public function status(): void {
		$counts = vgtgmb()->queue->get_counts();
		$rows   = [];

		foreach ( $counts as $status => $total ) {
			$rows[] = [
				'status' => $status,
				'total'  => $total,
			];
		}

		\WP_CLI\Utils\format_items( 'table', $rows, [ 'status', 'total' ] );

		$stats = vgtgmb()->geocoder->get_stats();
		\WP_CLI::log( sprintf( 'Geocoding requests today: %d', $stats['requests'] ) );

		foreach ( array_keys( vgtgmb()->geocoder->get_all_providers() ) as $id ) {
			if ( vgtgmb()->geocoder->is_paused( $id ) ) {
				\WP_CLI::warning( sprintf( '%s is paused.', $id ) );
			}
		}

		$index = vgtgmb()->index->counts();
		\WP_CLI::log( sprintf( 'Indexed: %d pins, %d cities, %d states/provinces', $index['point'] ?? 0, $index['city'] ?? 0, $index['region'] ?? 0 ) );
	}

	/**
	 * Queue locations for geocoding.
	 *
	 * ## OPTIONS
	 *
	 * [--status=<status>]
	 * : Comma-separated statuses to queue: unplaced, failed, area, geocoded, manual, none. Default: unplaced,failed.
	 *
	 * [--all]
	 * : Queue every location.
	 *
	 * [--expired]
	 * : Queue locations whose coordinates have expired.
	 *
	 * ## EXAMPLES
	 *
	 *     wp vgtgmb queue --status=failed
	 *     wp vgtgmb queue --all
	 *
	 * @param array $args       Positional args.
	 * @param array $assoc_args Assoc args.
	 *
	 * @return void
	 */
	public function queue( $args, $assoc_args ): void {
		if ( ! empty( $assoc_args['expired'] ) ) {
			$count = vgtgmb()->queue->refresh_expired();
		} elseif ( ! empty( $assoc_args['all'] ) ) {
			$count = vgtgmb()->queue->queue();
		} else {
			$statuses = array_filter( array_map( 'trim', explode( ',', $assoc_args['status'] ?? 'unplaced,failed' ) ) );
			$count    = vgtgmb()->queue->queue( $statuses );
		}

		\WP_CLI::success( sprintf( 'Queued %d locations.', $count ) );
	}

	/**
	 * Geocode queued locations now, until the queue is empty.
	 *
	 * ## OPTIONS
	 *
	 * [--batch=<size>]
	 * : Locations per batch. Default: the batch size setting.
	 *
	 * ## EXAMPLES
	 *
	 *     wp vgtgmb process
	 *
	 * @param array $args       Positional args.
	 * @param array $assoc_args Assoc args.
	 *
	 * @return void
	 */
	public function process( $args, $assoc_args ): void {
		$batch = isset( $assoc_args['batch'] ) ? max( 1, (int) $assoc_args['batch'] ) : null;
		$total = 0;

		do {
			$result = vgtgmb()->queue->process_batch( $batch );
			$total += $result['processed'];

			if ( $result['locked'] ) {
				\WP_CLI::error( 'Another batch is running. Try again in a few minutes.' );
			}

			\WP_CLI::log( sprintf( 'Placed %d (%d left)', $total, $result['remaining'] ) );

			if ( $result['deferred'] ) {
				\WP_CLI::warning( 'Geocoding is paused, rate limited or over the daily limit. The rest will run in the background.' );
				vgtgmb()->queue->schedule( Queue::RETRY_DELAY );
				return;
			}
		} while ( $result['remaining'] > 0 && $result['processed'] > 0 );

		\WP_CLI::success( sprintf( 'Placed %d locations.', $total ) );
	}

	/**
	 * Place one location now and show the result.
	 *
	 * ## OPTIONS
	 *
	 * <id>
	 * : Post ID.
	 *
	 * @param array $args Positional args.
	 *
	 * @return void
	 */
	public function place( $args ): void {
		$post_id = (int) $args[0];

		if ( ! get_post( $post_id ) ) {
			\WP_CLI::error( 'No such post.' );
		}

		$status = vgtgmb()->queue->place( $post_id );
		$geo    = Location::get_geo( $post_id );

		unset( $geo['polygon'] );

		\WP_CLI::log( (string) wp_json_encode( $geo, JSON_PRETTY_PRINT ) );
		\WP_CLI::success( $status );
	}

	/**
	 * Rebuild the spatial index from saved geocode details. No requests are made.
	 *
	 * ## EXAMPLES
	 *
	 *     wp vgtgmb reindex
	 *
	 * @return void
	 */
	public function reindex(): void {
		Index::install();
		vgtgmb()->index->prune();

		$ids = get_posts(
			[
				'post_type'        => Location::post_types(),
				'post_status'      => 'any',
				'posts_per_page'   => -1,
				'fields'           => 'ids',
				'suppress_filters' => true,
				'no_found_rows'    => true,
			]
		);

		$progress = \WP_CLI\Utils\make_progress_bar( 'Indexing', \count( $ids ) );
		$indexed  = 0;

		foreach ( $ids as $post_id ) {
			$indexed += vgtgmb()->index->sync( (int) $post_id ) ? 1 : 0;
			$progress->tick();
		}

		$progress->finish();
		vgtgmb()->index->bump();

		\WP_CLI::success( sprintf( 'Indexed %d of %d locations.', $indexed, \count( $ids ) ) );
	}

	/**
	 * Clear cached geocoding results and map data, and resume paused providers.
	 *
	 * @subcommand clear-cache
	 *
	 * @return void
	 */
	public function clear_cache(): void {
		vgtgmb()->geocoder->clear_cache();
		vgtgmb()->geocoder->resume();
		vgtgmb()->index->bump();

		\WP_CLI::success( 'Caches cleared.' );
	}
}
