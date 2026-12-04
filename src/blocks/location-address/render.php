<?php
/**
 * Location Address block. Renders inside a Location Template or Map Info Window.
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

if ( ! $vgtgmb_location['address'] ) {
	return;
}
?>
<address <?php echo get_block_wrapper_attributes( [ 'class' => 'vgtgmb-card__address' ] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped by core. ?>>
	<?php echo implode( '<br>', array_map( 'esc_html', $vgtgmb_location['address'] ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in map. ?>
</address>
