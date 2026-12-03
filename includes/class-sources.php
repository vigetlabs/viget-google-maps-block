<?php
/**
 * Sources class
 *
 * @package Viget\GoogleMapsBlock
 */

namespace Viget\GoogleMapsBlock;

use Viget\GoogleMapsBlock\Sources\Data_Source;

/**
 * Registry of data sources.
 */
class Sources {

	/**
	 * Sources keyed by ID.
	 *
	 * @var Data_Source[]|null
	 */
	private ?array $sources = null;

	/**
	 * All sources.
	 *
	 * @return Data_Source[]
	 */
	public function all(): array {
		if ( null === $this->sources ) {
			require_once VGTGMB_PLUGIN_PATH . 'includes/sources/interface-data-source.php';
			require_once VGTGMB_PLUGIN_PATH . 'includes/sources/class-post-type-source.php';

			/**
			 * Filters data sources. Add an object implementing Viget\GoogleMapsBlock\Sources\Data_Source.
			 *
			 * @param Data_Source[] $sources Sources.
			 */
			$sources = (array) apply_filters( 'vgtgmb_data_sources', [ new Sources\Post_Type_Source() ] );

			$this->sources = [];

			foreach ( $sources as $source ) {
				if ( $source instanceof Data_Source ) {
					$this->sources[ $source->get_id() ] = $source;
				}
			}
		}

		return $this->sources;
	}

	/**
	 * Get a source, falling back to the default setting, then post types.
	 *
	 * @param string $id Source ID.
	 *
	 * @return Data_Source
	 */
	public function get( string $id = '' ): Data_Source {
		$sources = $this->all();
		$id      = $id ? $id : (string) vgtgmb()->settings->get( 'source' );

		return $sources[ $id ] ?? $sources['post_type'] ?? reset( $sources );
	}
}
