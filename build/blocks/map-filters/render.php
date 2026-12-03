<?php
/**
 * Map Filters block.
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

$vgtgmb_map   = Blocks::context_attributes( $block );
$vgtgmb_query = Map::get_query_args( $vgtgmb_map );

if ( $vgtgmb_map['useFacetWP'] || ! $vgtgmb_query['filter_taxonomies'] ) {
	return;
}

$vgtgmb_filters = [];

foreach ( $vgtgmb_query['filter_taxonomies'] as $vgtgmb_taxonomy ) {
	$vgtgmb_tax_object = get_taxonomy( $vgtgmb_taxonomy );
	$vgtgmb_terms      = get_terms(
		[
			'taxonomy'   => $vgtgmb_taxonomy,
			'hide_empty' => true,
			'include'    => $vgtgmb_query['tax'][ $vgtgmb_taxonomy ] ?? [],
		]
	);

	if ( ! $vgtgmb_tax_object || is_wp_error( $vgtgmb_terms ) || count( $vgtgmb_terms ) < 2 ) {
		continue;
	}

	$vgtgmb_filters[] = [
		'taxonomy' => $vgtgmb_taxonomy,
		'label'    => $vgtgmb_tax_object->labels->singular_name,
		/* translators: %s: taxonomy name, plural. */
		'all'      => sprintf( __( 'All %s', 'viget-google-maps-block' ), $vgtgmb_tax_object->labels->name ),
		'terms'    => $vgtgmb_terms,
	];
}

if ( ! $vgtgmb_filters ) {
	return;
}
?>
<div <?php echo get_block_wrapper_attributes( [ 'class' => 'vgtgmb-filters' ] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped by core. ?>>
	<?php
	vgtgmb()->templates->render(
		'filters',
		[
			'id'      => Blocks::unique_id( 'filters' ),
			'filters' => $vgtgmb_filters,
			'reset'   => (bool) $attributes['showReset'],
		]
	);
	?>
</div>
