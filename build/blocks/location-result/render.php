<?php
/**
 * Location Result block.
 *
 * @var array     $attributes Block attributes.
 * @var string    $content    Inner blocks.
 * @var \WP_Block $block      Block instance.
 *
 * @package Viget\GoogleMapsBlock
 */

use Viget\GoogleMapsBlock\Card_Template;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$vgtgmb_card = Card_Template::current();

if ( ! $vgtgmb_card ) {
	return;
}

$vgtgmb_context = $vgtgmb_card['context'];

/**
 * Filters a Location Result block's wrapper attributes.
 *
 * @param array  $attributes Wrapper attributes, such as class.
 * @param array  $location   Location data.
 * @param string $context    results or info-window.
 */
$vgtgmb_attributes = (array) apply_filters(
	'vgtgmb_location_result_attributes',
	[ 'class' => 'vgtgmb-result vgtgmb-result--' . $vgtgmb_context ],
	$vgtgmb_card['location'],
	$vgtgmb_context
);

printf(
	'<div %1$s>%2$s</div>',
	get_block_wrapper_attributes( $vgtgmb_attributes ), // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped by core.
	$content // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Rendered blocks.
);
