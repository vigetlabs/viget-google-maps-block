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
	const BLOCKS = [
		'map',
		'map-canvas',
		'map-search',
		'map-locate',
		'map-filters',
		'map-results',
		'map-results-count',
		'map-no-results',
		'map-info-window',
		'location-template',
		'location-result',
		'location-title',
		'location-address',
		'location-distance',
		'location-link',
		'location-field',
	];

	/**
	 * Constructor.
	 */
	public function __construct() {
		add_action( 'init', [ $this, 'register' ] );
		add_action( 'enqueue_block_editor_assets', [ $this, 'editor_assets' ] );
	}

	/**
	 * Settings for the block editor scripts.
	 *
	 * @return void
	 */
	public function editor_assets(): void {
		wp_add_inline_script( generate_block_asset_handle( 'viget-maps/map', 'editorScript' ), 'window.vgtgmbBlockEditor = ' . wp_json_encode( $this->editor_settings() ) . ';', 'before' );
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
		$samples  = $this->editor_samples();

		unset( $features['autocomplete'], $features['debug_log'] );

		return [
			'postTypes'    => $post_types,
			'features'     => $features,
			'siteFeatures' => (array) vgtgmb()->settings->get( 'features' ),
			'facetwp'      => FacetWP::is_active(),
			'units'        => (string) vgtgmb()->settings->get( 'units' ),
			'samples'      => $samples,
			'fields'       => self::field_choices( $samples ),
			'browserKey'   => Map::browser_key(),
			'mapId'        => Map::map_id(),
		];
	}

	/**
	 * Keys offered by the Location Field block, from the sample locations.
	 *
	 * @param array $samples Sample locations.
	 *
	 * @return array[] Each: key, label.
	 */
	public static function field_choices( array $samples ): array {
		$skip    = [ 'id', 'title', 'address', 'precision', 'lat', 'lng', 'place_id', 'directions', 'distance', 'permalink', 'post', 'fields' ];
		$choices = [];

		foreach ( $samples as $sample ) {
			$values = array_diff_key( $sample, array_flip( $skip ) ) + (array) ( $sample['fields'] ?? [] );

			foreach ( $values as $key => $value ) {
				if ( is_scalar( $value ) || null === $value ) {
					$choices[ $key ] = ucfirst( str_replace( [ '_', '-' ], ' ', (string) $key ) );
				}
			}
		}

		/**
		 * Filters the keys offered by the Location Field block.
		 *
		 * @param array $choices Key => label.
		 */
		$choices = (array) apply_filters( 'vgtgmb_location_field_choices', $choices );

		asort( $choices );

		return array_map(
			static fn( $key, $label ) => [
				'key'   => (string) $key,
				'label' => (string) $label,
			],
			array_keys( $choices ),
			$choices
		);
	}

	/**
	 * Locations shown in the editor's card previews: recent posts with an address, or demo data.
	 *
	 * @return array
	 */
	public function editor_samples(): array {
		$samples  = [];
		$post_ids = Location::post_types() ? get_posts(
			[
				'post_type'      => Location::post_types(),
				'post_status'    => 'publish',
				'posts_per_page' => 3,
				'fields'         => 'ids',
				'no_found_rows'  => true,
			]
		) : [];

		foreach ( $post_ids as $index => $post_id ) {
			$location = Location::get( (int) $post_id );

			unset( $location['post'] );

			$samples[] = $location + [ 'distance' => [ 1.9, 5.6, 13.4 ][ $index ] ];
		}

		if ( $samples ) {
			return $samples;
		}

		$demo = [
			[ __( 'Downtown Office', 'viget-google-maps-block' ), '123 Main Street', 'Springfield, IL 62701', '(555) 555-0100', 1.9 ],
			[ __( 'Riverside Office', 'viget-google-maps-block' ), '45 River Road', 'Springfield, IL 62702', '(555) 555-0123', 5.6 ],
			[ __( 'Lakeview Office', 'viget-google-maps-block' ), '900 Lake Avenue', 'Chatham, IL 62629', '(555) 555-0188', 13.4 ],
		];

		foreach ( $demo as $index => [ $title, $street, $locality, $phone, $distance ] ) {
			$samples[] = [
				'id'         => -1 - $index,
				'title'      => $title,
				'address'    => [ $street, $locality ],
				'phone'      => $phone,
				'email'      => 'hello@example.com',
				'website'    => 'https://example.com',
				'directions' => 'https://www.google.com/maps/dir/',
				'distance'   => $distance,
				'fields'     => [],
			];
		}

		return $samples;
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
