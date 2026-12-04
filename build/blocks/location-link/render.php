<?php
/**
 * Location Link block. Renders inside a Location Template or Map Info Window.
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
$vgtgmb_type     = $attributes['type'];
$vgtgmb_text     = trim( wp_strip_all_tags( $attributes['text'] ) );
$vgtgmb_new      = in_array( $vgtgmb_type, [ 'website', 'directions' ], true );

switch ( $vgtgmb_type ) {
	case 'phone':
		$vgtgmb_value = (string) $vgtgmb_location['phone'];
		$vgtgmb_url   = 'tel:' . preg_replace( '/[^0-9+]/', '', $vgtgmb_value );
		$vgtgmb_label = $vgtgmb_value;
		$vgtgmb_sr    = __( 'Phone:', 'viget-google-maps-block' ) . ' ';
		break;
	case 'email':
		$vgtgmb_value = (string) $vgtgmb_location['email'];
		$vgtgmb_url   = 'mailto:' . $vgtgmb_value;
		$vgtgmb_label = $vgtgmb_value;
		$vgtgmb_sr    = __( 'Email:', 'viget-google-maps-block' ) . ' ';
		break;
	case 'directions':
		$vgtgmb_value = (string) $vgtgmb_location['directions'];
		$vgtgmb_url   = $vgtgmb_value;
		$vgtgmb_label = __( 'Directions', 'viget-google-maps-block' );
		/* translators: %s: location name. */
		$vgtgmb_sr = ' ' . sprintf( __( 'to %s (opens in a new tab)', 'viget-google-maps-block' ), $vgtgmb_location['title'] );
		break;
	default:
		$vgtgmb_value = (string) $vgtgmb_location['website'];
		$vgtgmb_url   = $vgtgmb_value;
		$vgtgmb_label = __( 'Website', 'viget-google-maps-block' );
		/* translators: %s: location name. */
		$vgtgmb_sr = ' ' . sprintf( __( 'for %s (opens in a new tab)', 'viget-google-maps-block' ), $vgtgmb_location['title'] );
}

if ( '' === $vgtgmb_value ) {
	return;
}

$vgtgmb_label = '' !== $vgtgmb_text ? $vgtgmb_text : $vgtgmb_label;
$vgtgmb_sr    = '<span class="screen-reader-text">' . esc_html( $vgtgmb_sr ) . '</span>';

printf(
	'<p %1$s><a href="%2$s"%3$s>%4$s</a></p>',
	get_block_wrapper_attributes( [ 'class' => 'vgtgmb-card__link vgtgmb-card__' . $vgtgmb_type ] ), // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped by core.
	esc_url( $vgtgmb_url ),
	$vgtgmb_new ? ' target="_blank" rel="noopener"' : '',
	$vgtgmb_new ? esc_html( $vgtgmb_label ) . $vgtgmb_sr : $vgtgmb_sr . esc_html( $vgtgmb_label ) // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped above.
);
