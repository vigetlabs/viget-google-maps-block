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
use Viget\GoogleMapsBlock\Card_Template;
use Viget\GoogleMapsBlock\FacetWP;
use Viget\GoogleMapsBlock\Map;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$vgtgmb_map     = Blocks::context_attributes( $block );
$vgtgmb_heading = 'h' . min( 6, max( 2, (int) $attributes['headingLevel'] ) );

// Without a Location Template inside, cards come from the location-card.php template.
$vgtgmb_template = Card_Template::store( $block->parsed_block['innerBlocks'] ?? [] );

if ( $vgtgmb_map['useFacetWP'] ) {
	$vgtgmb_html   = FacetWP::render_results( $vgtgmb_map, $vgtgmb_heading, $vgtgmb_template );
	$vgtgmb_status = '';
} else {
	$vgtgmb_results = Map::initial_results(
		$vgtgmb_map,
		[
			'heading'  => $vgtgmb_heading,
			'features' => $vgtgmb_map['features'],
			'units'    => $vgtgmb_map['units'],
			'template' => $vgtgmb_template,
		]
	);
	$vgtgmb_html    = $vgtgmb_results['html'];
	$vgtgmb_status  = $vgtgmb_results['status'];
}
?>
<div <?php echo get_block_wrapper_attributes( [ 'class' => $attributes['scroll'] ? 'vgtgmb-results is-scrollable' : 'vgtgmb-results' ] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped by core. ?> data-vgtgmb-heading="<?php echo esc_attr( $vgtgmb_heading ); ?>" data-vgtgmb-template="<?php echo esc_attr( $vgtgmb_template ); ?>">
	<p class="vgtgmb-results__status screen-reader-text" role="status" data-vgtgmb-status><?php echo esc_html( $vgtgmb_status ); ?></p>
	<div class="vgtgmb-results__items" data-vgtgmb-results>
		<?php echo $vgtgmb_html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Rendered by escaped templates. ?>
	</div>
</div>
