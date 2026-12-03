<?php
/**
 * Map Search block.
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

$vgtgmb_map = Blocks::context_attributes( $block );

if ( empty( $vgtgmb_map['features']['search'] ) && empty( $vgtgmb_map['features']['geolocation'] ) ) {
	return;
}
?>
<div <?php echo get_block_wrapper_attributes( [ 'class' => 'vgtgmb-search' ] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped by core. ?>>
	<?php
	vgtgmb()->templates->render(
		'search',
		[
			'id'          => Blocks::unique_id( 'search' ),
			'label'       => '' !== $attributes['label'] ? $attributes['label'] : __( 'Find locations near', 'viget-google-maps-block' ),
			'placeholder' => '' !== $attributes['placeholder'] ? $attributes['placeholder'] : __( 'City, address or postal code', 'viget-google-maps-block' ),
			'button'      => '' !== $attributes['buttonText'] ? $attributes['buttonText'] : __( 'Search', 'viget-google-maps-block' ),
			'show_label'  => (bool) $attributes['showLabel'],
			'features'    => $vgtgmb_map['features'],
		]
	);
	?>
</div>
