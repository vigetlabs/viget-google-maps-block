<?php
/**
 * Map canvas.
 *
 * Override: copy to {theme}/viget-google-maps-block/canvas.php.
 *
 * @version 1.0.0
 *
 * @var array $args {
 *     @type string $id       Unique ID prefix.
 *     @type string $label    Accessible name for the map.
 *     @type string $skip_to  ID of the element after the map, for the skip link.
 * }
 *
 * @package Viget\GoogleMapsBlock
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>
<a class="vgtgmb-canvas__skip screen-reader-text" href="#<?php echo esc_attr( $args['skip_to'] ); ?>"><?php esc_html_e( 'Skip the map', 'viget-google-maps-block' ); ?></a>
<div class="vgtgmb-canvas__map" role="region" aria-label="<?php echo esc_attr( $args['label'] ); ?>" data-vgtgmb-canvas></div>
<p class="vgtgmb-canvas__message" data-vgtgmb-message hidden></p>
<span id="<?php echo esc_attr( $args['skip_to'] ); ?>" tabindex="-1"></span>
