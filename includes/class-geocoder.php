<?php
/**
 * Geocoder class
 *
 * @package Viget\GoogleMapsBlock
 */

namespace Viget\GoogleMapsBlock;

use Viget\GoogleMapsBlock\Providers\Provider;

/**
 * Runs geocoding providers in order with caching, rate limits, pauses and a shared daily limit.
 */
class Geocoder {

	/**
	 * Stats option.
	 */
	const STATS_OPTION = 'vgtgmb_geocoder_stats';

	/**
	 * Paused providers option.
	 */
	const PAUSES_OPTION = 'vgtgmb_geocoder_pauses';

	/**
	 * Cache salt option, rotated to clear the cache.
	 */
	const SALT_OPTION = 'vgtgmb_geocoder_salt';

	/**
	 * Error: the request was put off (rate limit, pause or daily limit).
	 */
	const ERROR_DEFERRED = 'deferred';

	/**
	 * Longest wait for a rate limit, in seconds.
	 */
	const MAX_WAIT = 2.0;

	/**
	 * Provider instances.
	 *
	 * @var Provider[]|null
	 */
	private ?array $providers = null;

	/**
	 * All registered providers, keyed by ID.
	 *
	 * @return Provider[]
	 */
	public function get_all_providers(): array {
		if ( null === $this->providers ) {
			require_once VGTGMB_PLUGIN_PATH . 'includes/providers/interface-provider.php';
			require_once VGTGMB_PLUGIN_PATH . 'includes/providers/class-google.php';
			require_once VGTGMB_PLUGIN_PATH . 'includes/providers/class-nominatim.php';

			$providers = [ new Providers\Google(), new Providers\Nominatim() ];

			/**
			 * Filters geocoding providers. Add an object implementing Viget\GoogleMapsBlock\Providers\Provider.
			 *
			 * @param Provider[] $providers Providers.
			 */
			$providers = (array) apply_filters( 'vgtgmb_geocoding_providers', $providers );

			$this->providers = [];

			foreach ( $providers as $provider ) {
				if ( $provider instanceof Provider ) {
					$this->providers[ $provider->get_id() ] = $provider;
				}
			}
		}

		return $this->providers;
	}

	/**
	 * Providers for a job, in order.
	 *
	 * @param string $purpose point (addresses and searches) or boundary (city/state bounds).
	 *
	 * @return Provider[]
	 */
	public function get_providers( string $purpose = 'point' ): array {
		$all   = $this->get_all_providers();
		$order = 'boundary' === $purpose ? [ 'nominatim' ] : (array) vgtgmb()->settings->get( 'provider_order' );

		/**
		 * Filters the provider order for a job.
		 *
		 * @param string[] $order   Provider IDs.
		 * @param string   $purpose point or boundary.
		 */
		$order = (array) apply_filters( 'vgtgmb_provider_order', $order, $purpose );

		foreach ( array_keys( $all ) as $id ) {
			if ( 'point' === $purpose && ! \in_array( $id, $order, true ) && ! \in_array( $id, [ 'google', 'nominatim' ], true ) ) {
				$order[] = $id;
			}
		}

		$providers = [];

		foreach ( $order as $id ) {
			if ( isset( $all[ $id ] ) && $all[ $id ]->is_configured() ) {
				$providers[ $id ] = $all[ $id ];
			}
		}

		return $providers;
	}

	/**
	 * Geocode, trying each provider until one answers.
	 *
	 * @param string $address Address.
	 * @param array  $context {
	 *     Provider context (see Provider::geocode()), plus these.
	 *
	 *     @type string $purpose point or boundary.
	 *     @type bool   $search  Whether this is a visitor search. Searches use their own daily budget.
	 *     @type bool   $wait    Whether to wait out a short rate limit. Default true.
	 * }
	 *
	 * @return array|\WP_Error Result with a provider key added.
	 */
	public function geocode( string $address, array $context = [] ): array|\WP_Error {
		$address = trim( $address );

		if ( '' === $address ) {
			return new \WP_Error( 'invalid', __( 'Empty address.', 'viget-google-maps-block' ) );
		}

		$purpose = $context['purpose'] ?? 'point';
		$search  = ! empty( $context['search'] );
		$wait    = $context['wait'] ?? true;
		$last    = new \WP_Error( 'not_found', __( 'No provider found this address.', 'viget-google-maps-block' ) );

		foreach ( $this->get_providers( $purpose ) as $id => $provider ) {
			$cache_key = $this->cache_key( $id, $address, $context );
			$cached    = get_transient( $cache_key );

			if ( \is_array( $cached ) ) {
				return $cached;
			}

			if ( 'not_found' === $cached ) {
				continue;
			}

			// Retry later rather than falling back to a less precise provider.
			if ( $this->is_paused( $id ) || $this->limit_reached( $search ) || ! $this->wait_for( $provider, $wait ) ) {
				return $this->deferred();
			}

			$result = $provider->geocode( $address, $context );

			$this->record( $id, $result, $search );

			if ( is_wp_error( $result ) ) {
				$code = $result->get_error_code();

				Log::add( 'geocode_error', $provider->get_label() . ': ' . $result->get_error_message(), [ 'code' => $code ] );

				if ( 'not_found' === $code ) {
					set_transient( $cache_key, 'not_found', 7 * DAY_IN_SECONDS );
				} elseif ( \in_array( $code, [ 'quota', 'denied' ], true ) ) {
					$this->pause( $id, $code );
				}

				// Only a definite miss moves on to the next provider; quota, access and HTTP errors retry later.
				if ( ! \in_array( $code, [ 'not_found', 'invalid' ], true ) ) {
					return $this->deferred();
				}

				$last = $result;
				continue;
			}

			$result['provider'] = $id;
			$result['fetched']  = time();

			set_transient( $cache_key, $result, ! empty( $result['expires'] ) ? $this->expiring_cache_days() * DAY_IN_SECONDS : YEAR_IN_SECONDS );

			return $result;
		}

		return $last;
	}

	/**
	 * The error for a lookup that was put off.
	 *
	 * @return \WP_Error
	 */
	private function deferred(): \WP_Error {
		return new \WP_Error( self::ERROR_DEFERRED, __( 'Geocoding is paused or rate limited. It will try again.', 'viget-google-maps-block' ) );
	}

	/**
	 * Days to cache coordinates whose terms limit storage: the refresh setting, at most 30.
	 *
	 * @return int
	 */
	private function expiring_cache_days(): int {
		$ttl = (int) vgtgmb()->settings->get( 'geocode_ttl_days' );

		// Google's terms allow caching coordinates for 30 days.
		return $ttl > 0 ? min( $ttl, 30 ) : 30;
	}

	/**
	 * Cache key for a lookup.
	 *
	 * @param string $provider Provider ID.
	 * @param string $address  Address.
	 * @param array  $context  Context.
	 *
	 * @return string
	 */
	private function cache_key( string $provider, string $address, array $context ): string {
		$salt = (string) get_option( self::SALT_OPTION, '' );
		$key  = implode( '|', [ $salt, $provider, $context['purpose'] ?? 'point', $context['precision'] ?? '', $context['country'] ?? '', strtolower( $address ) ] );

		return 'vgtgmb_geo_' . md5( $key );
	}

	/**
	 * Clear cached lookups.
	 *
	 * @return void
	 */
	public function clear_cache(): void {
		update_option( self::SALT_OPTION, wp_generate_password( 8, false ), false );
	}

	/**
	 * Wait out a provider's minimum interval, or report that it's too soon.
	 *
	 * @param Provider $provider Provider.
	 * @param bool     $wait     Whether waiting is allowed.
	 *
	 * @return bool Whether a request can go now.
	 */
	private function wait_for( Provider $provider, bool $wait ): bool {
		$id = $provider->get_id();

		/**
		 * Filters the minimum seconds between requests to a provider.
		 *
		 * @param float  $interval Seconds.
		 * @param string $id       Provider ID.
		 */
		$interval = (float) apply_filters( 'vgtgmb_geocoder_min_interval', $provider->get_min_interval(), $id );
		$last     = (float) get_transient( 'vgtgmb_geo_last_' . $id );
		$delay    = $last + $interval - microtime( true );

		if ( $delay > 0 ) {
			if ( ! $wait || $delay > self::MAX_WAIT ) {
				return false;
			}

			usleep( (int) ( $delay * 1000000 ) );
		}

		set_transient( 'vgtgmb_geo_last_' . $id, (string) microtime( true ), MINUTE_IN_SECONDS );

		return true;
	}

	/**
	 * Whether a provider is paused after a quota or access error.
	 *
	 * @param string $id Provider ID.
	 *
	 * @return bool
	 */
	public function is_paused( string $id ): bool {
		$pauses = (array) get_option( self::PAUSES_OPTION, [] );

		return isset( $pauses[ $id ] ) && $pauses[ $id ]['until'] > time();
	}

	/**
	 * Pause a provider.
	 *
	 * @param string $id     Provider ID.
	 * @param string $reason Error code.
	 *
	 * @return void
	 */
	public function pause( string $id, string $reason ): void {
		/**
		 * Filters how long a provider pauses after a quota or access error.
		 *
		 * @param int    $seconds Seconds. Default one hour.
		 * @param string $id      Provider ID.
		 * @param string $reason  quota or denied.
		 */
		$seconds = (int) apply_filters( 'vgtgmb_geocoder_pause_duration', HOUR_IN_SECONDS, $id, $reason );

		$pauses        = (array) get_option( self::PAUSES_OPTION, [] );
		$pauses[ $id ] = [
			'until'  => time() + $seconds,
			'reason' => $reason,
		];

		update_option( self::PAUSES_OPTION, $pauses, false );
	}

	/**
	 * Resume all providers.
	 *
	 * @return void
	 */
	public function resume(): void {
		delete_option( self::PAUSES_OPTION );
	}

	/**
	 * Today's stats.
	 *
	 * @return array
	 */
	public function get_stats(): array {
		$stats = get_option( self::STATS_OPTION, [] );
		$today = wp_date( 'Y-m-d' );

		if ( ! \is_array( $stats ) || ( $stats['date'] ?? '' ) !== $today ) {
			$stats = [
				'date'      => $today,
				'requests'  => 0,
				'providers' => [],
			];
		}

		$stats['searches'] = (int) ( $stats['searches'] ?? 0 );

		return $stats;
	}

	/**
	 * Daily request budgets. Visitor searches get a share of the daily limit so they can't stall the queue.
	 *
	 * @return array { background: int, search: int } 0 means no limit.
	 */
	public function get_limits(): array {
		$limit = max( 0, (int) vgtgmb()->settings->get( 'daily_limit' ) );

		/**
		 * Filters how many of the daily geocoding requests visitor searches may use.
		 *
		 * @param int $search_limit Default 20% of the daily limit, or 0 (no limit) when the daily limit is 0.
		 * @param int $daily_limit  Daily limit.
		 */
		$search = max( 0, (int) apply_filters( 'vgtgmb_search_daily_limit', (int) round( $limit * 0.2 ), $limit ) );

		return [
			'background' => $limit > 0 ? max( 1, $limit - $search ) : 0,
			'search'     => $search,
		];
	}

	/**
	 * Whether today's request budget is used up.
	 *
	 * @param bool $search Check the visitor search budget.
	 *
	 * @return bool
	 */
	public function limit_reached( bool $search = false ): bool {
		$limit = $this->get_limits()[ $search ? 'search' : 'background' ];
		$stats = $this->get_stats();

		return $limit > 0 && ( $search ? $stats['searches'] : $stats['requests'] - $stats['searches'] ) >= $limit;
	}

	/**
	 * Record a request.
	 *
	 * @param string          $id     Provider ID.
	 * @param array|\WP_Error $result Result.
	 * @param bool            $search Whether this was a visitor search.
	 *
	 * @return void
	 */
	private function record( string $id, array|\WP_Error $result, bool $search = false ): void {
		$stats = $this->get_stats();
		$key   = is_wp_error( $result ) ? ( 'not_found' === $result->get_error_code() ? 'not_found' : 'error' ) : 'success';

		++$stats['requests'];
		$stats['searches']                += $search ? 1 : 0;
		$stats['providers'][ $id ][ $key ] = ( $stats['providers'][ $id ][ $key ] ?? 0 ) + 1;

		update_option( self::STATS_OPTION, $stats, false );
	}

	/**
	 * Clear stats.
	 *
	 * @return void
	 */
	public function reset_stats(): void {
		delete_option( self::STATS_OPTION );
	}
}
