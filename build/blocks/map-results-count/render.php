<?php
/**
 * Map Results Count block.
 *
 * @var array     $attributes Block attributes.
 * @var \WP_Block $block      Block instance.
 *
 * @package Viget\GoogleMapsBlock
 */

use Viget\GoogleMapsBlock\Blocks;
use Viget\GoogleMapsBlock\Map;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$vgtgmb_map       = Blocks::context_attributes( $block );
$vgtgmb_templates = Map::count_templates( $attributes );

// FacetWP fills the count after its first refresh.
$vgtgmb_text = $vgtgmb_map['useFacetWP'] ? '' : Map::count_text( $vgtgmb_templates, Map::initial_results( $vgtgmb_map ) );
?>
<p <?php echo get_block_wrapper_attributes( [ 'class' => 'vgtgmb-count' ] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped by core. ?> data-vgtgmb-count="<?php echo esc_attr( wp_json_encode( $vgtgmb_templates ) ); ?>"><?php echo esc_html( $vgtgmb_text ); ?></p>
