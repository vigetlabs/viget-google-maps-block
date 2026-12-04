<?php
/**
 * Location Title block. Renders inside a Location Template or Map Info Window.
 *
 * @var array $attributes Block attributes.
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

$vgtgmb_location = $vgtgmb_card['location'];
$vgtgmb_level    = (int) $attributes['level'];
$vgtgmb_tag      = $vgtgmb_level >= 2 && $vgtgmb_level <= 6 ? 'h' . $vgtgmb_level : $vgtgmb_card['heading'];
$vgtgmb_tag      = in_array( $vgtgmb_tag, [ 'h2', 'h3', 'h4', 'h5', 'h6' ], true ) ? $vgtgmb_tag : 'h3';
$vgtgmb_title    = esc_html( $vgtgmb_location['title'] );

if ( $attributes['isLink'] && ! empty( $vgtgmb_location['permalink'] ) ) {
	$vgtgmb_title = '<a href="' . esc_url( $vgtgmb_location['permalink'] ) . '">' . $vgtgmb_title . '</a>';
}

printf(
	'<%1$s %2$s>%3$s</%1$s>',
	tag_escape( $vgtgmb_tag ),
	get_block_wrapper_attributes( // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped by core.
		[
			'class' => 'vgtgmb-card__title',
			'id'    => Card_Template::title_id( $vgtgmb_location ),
		]
	),
	$vgtgmb_title // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped above.
);
