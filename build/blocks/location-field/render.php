<?php
/**
 * Location Field block. Renders inside a Location Template or Map Info Window.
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
$vgtgmb_key      = sanitize_key( $attributes['key'] );
$vgtgmb_value    = $vgtgmb_location[ $vgtgmb_key ] ?? ( $vgtgmb_location['fields'][ $vgtgmb_key ] ?? '' );

if ( '' === $vgtgmb_key || ! is_scalar( $vgtgmb_value ) || '' === trim( (string) $vgtgmb_value ) ) {
	return;
}
?>
<p <?php echo get_block_wrapper_attributes( [ 'class' => 'vgtgmb-card__field vgtgmb-card__field--' . $vgtgmb_key ] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped by core. ?>>
	<?php echo esc_html( $attributes['prefix'] . $vgtgmb_value . $attributes['suffix'] ); ?>
</p>
