<?php
/**
 * Location Distance block. Renders inside a Location Template or Map Info Window.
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

if ( null === ( $vgtgmb_location['distance'] ?? null ) ) {
	return;
}
?>
<p <?php echo get_block_wrapper_attributes( [ 'class' => 'vgtgmb-card__distance' ] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped by core. ?>>
	<?php echo esc_html( Viget\GoogleMapsBlock\Map::format_distance( (float) $vgtgmb_location['distance'], $vgtgmb_card['units'] ) ); ?>
</p>
