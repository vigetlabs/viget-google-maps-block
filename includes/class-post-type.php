<?php
/**
 * Post_Type class
 *
 * @package Viget\GoogleMapsBlock
 */

namespace Viget\GoogleMapsBlock;

/**
 * Registers the built-in Locations post type and Location Type taxonomy.
 */
class Post_Type {

	/**
	 * Post type name.
	 */
	const POST_TYPE = 'vgtgmb_location';

	/**
	 * Taxonomy name.
	 */
	const TAXONOMY = 'vgtgmb_location_type';

	/**
	 * Constructor.
	 */
	public function __construct() {
		add_action( 'init', [ $this, 'register' ] );
		add_filter( 'rank_math/sitemap/exclude_post_type', [ $this, 'exclude_from_sitemap' ], 10, 2 );
		add_filter( 'wpseo_sitemap_exclude_post_type', [ $this, 'exclude_from_sitemap' ], 10, 2 );
	}

	/**
	 * Whether the built-in post type is enabled.
	 *
	 * @return bool
	 */
	public static function enabled(): bool {
		return (bool) vgtgmb()->settings->get( 'location_type' );
	}

	/**
	 * Register the post type and taxonomy.
	 *
	 * @return void
	 */
	public function register(): void {
		if ( ! self::enabled() ) {
			return;
		}

		$args = [
			'labels'              => [
				'name'               => __( 'Locations', 'viget-google-maps-block' ),
				'singular_name'      => __( 'Location', 'viget-google-maps-block' ),
				'add_new_item'       => __( 'Add New Location', 'viget-google-maps-block' ),
				'edit_item'          => __( 'Edit Location', 'viget-google-maps-block' ),
				'new_item'           => __( 'New Location', 'viget-google-maps-block' ),
				'view_item'          => __( 'View Location', 'viget-google-maps-block' ),
				'search_items'       => __( 'Search Locations', 'viget-google-maps-block' ),
				'not_found'          => __( 'No locations found.', 'viget-google-maps-block' ),
				'not_found_in_trash' => __( 'No locations found in Trash.', 'viget-google-maps-block' ),
				'all_items'          => __( 'All Locations', 'viget-google-maps-block' ),
				'menu_name'          => __( 'Locations', 'viget-google-maps-block' ),
			],
			'public'              => false,
			'publicly_queryable'  => false,
			'exclude_from_search' => true,
			'show_ui'             => true,
			'show_in_rest'        => true,
			'show_in_nav_menus'   => false,
			'menu_icon'           => 'dashicons-location-alt',
			'supports'            => [ 'title', 'editor', 'excerpt', 'thumbnail', 'custom-fields', 'revisions' ],
			'has_archive'         => false,
			'rewrite'             => false,
		];

		/**
		 * Filters the built-in Locations post type arguments.
		 *
		 * @param array $args register_post_type() arguments.
		 */
		register_post_type( self::POST_TYPE, apply_filters( 'vgtgmb_post_type_args', $args ) );

		$tax_args = [
			'labels'            => [
				'name'          => __( 'Location Types', 'viget-google-maps-block' ),
				'singular_name' => __( 'Location Type', 'viget-google-maps-block' ),
				'search_items'  => __( 'Search Location Types', 'viget-google-maps-block' ),
				'all_items'     => __( 'All Location Types', 'viget-google-maps-block' ),
				'edit_item'     => __( 'Edit Location Type', 'viget-google-maps-block' ),
				'add_new_item'  => __( 'Add New Location Type', 'viget-google-maps-block' ),
				'menu_name'     => __( 'Types', 'viget-google-maps-block' ),
			],
			'public'            => false,
			'show_ui'           => true,
			'show_in_rest'      => true,
			'show_admin_column' => true,
			'hierarchical'      => true,
			'rewrite'           => false,
		];

		/**
		 * Filters the built-in Location Type taxonomy arguments.
		 *
		 * @param array $args register_taxonomy() arguments.
		 */
		register_taxonomy( self::TAXONOMY, self::POST_TYPE, apply_filters( 'vgtgmb_taxonomy_args', $tax_args ) );
	}

	/**
	 * Keep the built-in post type out of SEO plugin sitemaps.
	 *
	 * @param bool   $exclude   Whether to exclude.
	 * @param string $post_type Post type.
	 *
	 * @return bool
	 */
	public function exclude_from_sitemap( $exclude, $post_type ) {
		return self::POST_TYPE === $post_type ? true : $exclude;
	}
}
