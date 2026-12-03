<?php
/**
 * Log class
 *
 * @package Viget\GoogleMapsBlock
 */

namespace Viget\GoogleMapsBlock;

/**
 * Small debug log kept in an option. Keys and addresses from visitor searches are never logged.
 */
class Log {

	/**
	 * Option name.
	 */
	const OPTION = 'vgtgmb_log';

	/**
	 * Entries kept.
	 */
	const MAX_ENTRIES = 200;

	/**
	 * Add an entry. Errors are always kept; everything else only when the detailed log is on.
	 *
	 * @param string $event   Event name.
	 * @param string $message Message.
	 * @param array  $context Extra data.
	 *
	 * @return void
	 */
	public static function add( string $event, string $message, array $context = [] ): void {
		$enabled = str_ends_with( $event, '_error' ) || vgtgmb()->settings->feature( 'debug_log' );

		/**
		 * Filters whether an event is logged.
		 *
		 * @param bool   $enabled True for errors, or when the detailed log is on.
		 * @param string $event   Event name.
		 */
		if ( ! apply_filters( 'vgtgmb_log_enabled', $enabled, $event ) ) {
			return;
		}

		$log   = self::get();
		$log[] = [
			'time'    => time(),
			'event'   => $event,
			'message' => $message,
			'context' => $context,
		];

		update_option( self::OPTION, \array_slice( $log, -self::MAX_ENTRIES ), false );
	}

	/**
	 * All entries, oldest first.
	 *
	 * @return array
	 */
	public static function get(): array {
		$log = get_option( self::OPTION, [] );

		return \is_array( $log ) ? $log : [];
	}

	/**
	 * Clear the log.
	 *
	 * @return void
	 */
	public static function clear(): void {
		delete_option( self::OPTION );
	}
}
