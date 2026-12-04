<?php
/**
 * Use My Location block.
 *
 * @var array $attributes Block attributes.
 *
 * @package Viget\GoogleMapsBlock
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$vgtgmb_text = trim( wp_strip_all_tags( $attributes['text'] ) );
?>
<div <?php echo get_block_wrapper_attributes( [ 'class' => 'vgtgmb-locate' ] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped by core. ?>>
	<button type="button" class="vgtgmb-locate__button wp-element-button" data-vgtgmb-locate hidden>
		<?php echo esc_html( '' !== $vgtgmb_text ? $vgtgmb_text : __( 'Use my location', 'viget-google-maps-block' ) ); ?>
	</button>
</div>
