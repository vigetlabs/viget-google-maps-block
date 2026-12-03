<?php
/**
 * Map block.
 *
 * @var array     $attributes Block attributes.
 * @var string    $content    Inner blocks.
 * @var \WP_Block $block      Block instance.
 *
 * @package Viget\GoogleMapsBlock
 */

use Viget\GoogleMapsBlock\Map;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$vgtgmb_attributes = Map::normalize_attributes( $attributes );
$vgtgmb_config     = Map::get_config( $vgtgmb_attributes );
$vgtgmb_classes    = [ 'vgtgmb-map' ];

if ( '' === $vgtgmb_config['apiKey'] ) {
	$vgtgmb_classes[] = 'is-map-unavailable';
}

if ( $vgtgmb_config['facetwp'] ) {
	$vgtgmb_classes[] = 'is-facetwp';
}

$vgtgmb_wrapper = get_block_wrapper_attributes(
	[
		'class'           => implode( ' ', $vgtgmb_classes ),
		'data-vgtgmb-map' => wp_json_encode( $vgtgmb_config ),
	]
);
?>
<div <?php echo $vgtgmb_wrapper; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped by core. ?>>
	<?php echo $content; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Rendered inner blocks. ?>
</div>
