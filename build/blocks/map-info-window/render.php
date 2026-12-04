<?php
/**
 * Map Info Window block. The card renders over REST when a marker is selected.
 *
 * @var array     $attributes Block attributes.
 * @var \WP_Block $block      Block instance.
 *
 * @package Viget\GoogleMapsBlock
 */

use Viget\GoogleMapsBlock\Card_Template;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>
<div hidden data-vgtgmb-info-window="<?php echo esc_attr( Card_Template::store_card( $block->parsed_block['innerBlocks'] ?? [] ) ); ?>"></div>
