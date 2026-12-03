<?php
/**
 * Blocks class
 *
 * @package Viget\GoogleMapsBlock
 */

namespace Viget\GoogleMapsBlock;

/**
 * Registers the map blocks.
 */
class Blocks {

	/**
	 * Block folder names under build/blocks.
	 */
	const BLOCKS = [ 'map', 'map-canvas', 'map-search', 'map-filters', 'map-results', 'map-results-count' ];

	/**
	 * Constructor.
	 */
	public function __construct() {
		add_action( 'init', [ $this, 'register' ] );
	}

	/**
	 * Register blocks and script translations.
	 *
	 * @return void
	 */
	public function register(): void {
		foreach ( self::BLOCKS as $block ) {
			$path = VGTGMB_PLUGIN_PATH . 'build/blocks/' . $block;

			if ( ! file_exists( $path . '/block.json' ) ) {
				continue;
			}

			$type = register_block_type( $path );

			if ( $type ) {
				foreach ( (array) $type->editor_script_handles as $handle ) {
					wp_set_script_translations( $handle, 'viget-google-maps-block', VGTGMB_PLUGIN_PATH . 'languages' );

					if ( 'map' === $block ) {
						wp_add_inline_script( $handle, 'window.vgtgmbBlockEditor = ' . wp_json_encode( $this->editor_settings() ) . ';', 'before' );
					}
				}
			}
		}
	}

	/**
	 * Settings the Map block's editor needs.
	 *
	 * @return array
	 */
	public function editor_settings(): array {
		$post_types = [];

		foreach ( Location::post_types() as $post_type ) {
			$object = get_post_type_object( $post_type );

			if ( $object ) {
				$post_types[] = [
					'slug'  => $post_type,
					'label' => $object->labels->name,
				];
			}
		}

		$features = Settings::feature_choices();

		unset( $features['autocomplete'], $features['debug_log'] );

		return [
			'postTypes'    => $post_types,
			'features'     => $features,
			'siteFeatures' => (array) vgtgmb()->settings->get( 'features' ),
			'facetwp'      => FacetWP::is_active(),
			'units'        => (string) vgtgmb()->settings->get( 'units' ),
		];
	}

	/**
	 * Map attributes for a child block, from the parent Map block's context.
	 *
	 * @param \WP_Block|null $block Block instance.
	 *
	 * @return array Normalized attributes.
	 */
	public static function context_attributes( $block ): array {
		$context    = $block instanceof \WP_Block ? (array) $block->context : [];
		$attributes = [];

		foreach ( $context as $key => $value ) {
			if ( str_starts_with( $key, 'viget-maps/' ) ) {
				$attributes[ substr( $key, 11 ) ] = $value;
			}
		}

		return Map::normalize_attributes( $attributes );
	}

	/**
	 * A unique ID for block markup.
	 *
	 * @param string $prefix Prefix.
	 *
	 * @return string
	 */
	public static function unique_id( string $prefix ): string {
		return wp_unique_id( 'vgtgmb-' . $prefix . '-' );
	}
}
