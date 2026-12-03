<?php
/**
 * Map Results block.
 *
 * @var array     $attributes Block attributes.
 * @var \WP_Block $block      Block instance.
 *
 * @package Viget\GoogleMapsBlock
 */

use Viget\GoogleMapsBlock\Blocks;
use Viget\GoogleMapsBlock\FacetWP;
use Viget\GoogleMapsBlock\Geometry;
use Viget\GoogleMapsBlock\Map;
use Viget\GoogleMapsBlock\URL_State;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$vgtgmb_map     = Blocks::context_attributes( $block );
$vgtgmb_heading = 'h' . min( 6, max( 2, (int) $attributes['headingLevel'] ) );

if ( $vgtgmb_map['useFacetWP'] ) {
	$vgtgmb_html   = FacetWP::render_results( $vgtgmb_map, $vgtgmb_heading );
	$vgtgmb_status = '';
} else {
	$vgtgmb_state   = URL_State::from_request();
	$vgtgmb_results = Map::get_results(
		Map::get_query_args( $vgtgmb_map ) + [
			'page'   => 1,
			'bounds' => Geometry::parse_bounds( $vgtgmb_state['bounds'] ),
			'origin' => Geometry::parse_point( $vgtgmb_state['origin'] ),
		],
		[
			'heading'  => $vgtgmb_heading,
			'features' => $vgtgmb_map['features'],
			'units'    => $vgtgmb_map['units'],
		]
	);
	$vgtgmb_html    = $vgtgmb_results['html'];
	$vgtgmb_status  = $vgtgmb_results['status'];
}
?>
<div <?php echo get_block_wrapper_attributes( [ 'class' => 'vgtgmb-results' ] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped by core. ?> data-vgtgmb-heading="<?php echo esc_attr( $vgtgmb_heading ); ?>">
	<p class="vgtgmb-results__status<?php echo $attributes['showCount'] ? '' : ' screen-reader-text'; ?>" role="status" data-vgtgmb-status><?php echo esc_html( $vgtgmb_status ); ?></p>
	<div class="vgtgmb-results__items" data-vgtgmb-results>
		<?php echo $vgtgmb_html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Rendered by escaped templates. ?>
	</div>
</div>
