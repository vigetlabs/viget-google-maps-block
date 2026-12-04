<?php
/**
 * Uninstall routine for Viget Google Maps Block
 *
 * Removes settings, caches, the spatial index and scheduled events. Location posts and
 * their meta are content, so they're kept unless VGTGMB_UNINSTALL_DATA is true.
 *
 * @package Viget\GoogleMapsBlock
 */

if ( ! defined( 'ABSPATH' ) || ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

global $wpdb;

foreach ( [ 'vgtgmb_settings', 'vgtgmb_geocoder_stats', 'vgtgmb_geocoder_pauses', 'vgtgmb_geocoder_salt', 'vgtgmb_cache_version', 'vgtgmb_db_version', 'vgtgmb_log', 'vgtgmb_queue_lock', 'vgtgmb_server_key_hash', 'vgtgmb_card_templates' ] as $vgtgmb_option ) {
	delete_option( $vgtgmb_option );
}

// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Bulk transient cleanup.
$wpdb->query( "DELETE FROM {$wpdb->options} WHERE option_name LIKE '\\_transient\\_vgtgmb\\_%' OR option_name LIKE '\\_transient\\_timeout\\_vgtgmb\\_%' OR option_name LIKE '\\_site\\_transient\\_vgtgmb\\_%' OR option_name LIKE '\\_site\\_transient\\_timeout\\_vgtgmb\\_%'" );

// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange -- Plugin-owned table.
$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}vgtgmb_index" );

wp_clear_scheduled_hook( 'vgtgmb_process_queue' );
wp_clear_scheduled_hook( 'vgtgmb_refresh_expired' );

if ( defined( 'VGTGMB_UNINSTALL_DATA' ) && VGTGMB_UNINSTALL_DATA ) {
	// The plugin isn't loaded during uninstall.
	register_post_type( 'vgtgmb_location' );
	register_taxonomy( 'vgtgmb_location_type', 'vgtgmb_location' );

	$vgtgmb_posts = get_posts(
		[
			'post_type'      => 'vgtgmb_location',
			'post_status'    => 'any',
			'posts_per_page' => -1,
			'fields'         => 'ids',
		]
	);

	foreach ( $vgtgmb_posts as $vgtgmb_post_id ) {
		wp_delete_post( $vgtgmb_post_id, true );
	}

	// Address and geocode meta, including on other post types used as locations.
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Bulk meta cleanup.
	$wpdb->query( "DELETE FROM {$wpdb->postmeta} WHERE meta_key LIKE '\\_vgtgmb\\_%'" );

	$vgtgmb_terms = get_terms(
		[
			'taxonomy'   => 'vgtgmb_location_type',
			'hide_empty' => false,
			'fields'     => 'ids',
		]
	);

	foreach ( is_array( $vgtgmb_terms ) ? $vgtgmb_terms : [] as $vgtgmb_term_id ) {
		wp_delete_term( $vgtgmb_term_id, 'vgtgmb_location_type' );
	}
}
