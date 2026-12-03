<?php
/**
 * Map Canvas block.
 *
 * @var array     $attributes Block attributes.
 * @var \WP_Block $block      Block instance.
 *
 * @package Viget\GoogleMapsBlock
 */

use Viget\GoogleMapsBlock\Blocks;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$vgtgmb_height = preg_match( '/^\d+(\.\d+)?(px|rem|em|vh|svh|dvh|%)$/', (string) $attributes['height'] ) ? $attributes['height'] : '560px';
$vgtgmb_id     = Blocks::unique_id( 'canvas' );
?>
<?php
$vgtgmb_wrapper = get_block_wrapper_attributes(
	[
		'class' => 'vgtgmb-canvas',
		'style' => '--vgtgmb-map-height:' . esc_attr( $vgtgmb_height ),
	]
);
?>
<div <?php echo $vgtgmb_wrapper; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped by core. ?>>
	<?php
	vgtgmb()->templates->render(
		'canvas',
		[
			'id'      => $vgtgmb_id,
			'label'   => '' !== $attributes['label'] ? $attributes['label'] : __( 'Map of locations', 'viget-google-maps-block' ),
			'skip_to' => $vgtgmb_id . '-after',
		]
	);
	?>
</div>
