<?php
/**
 * Results list and pagination. Replaced in place when the map, search or filters change.
 *
 * Override: copy to {theme}/viget-google-maps-block/results.php.
 *
 * @version 1.1.0
 *
 * @var array $args {
 *     @type array[] $locations Locations on this page.
 *     @type int     $total     Total matches.
 *     @type int     $points    Matches with a pin.
 *     @type int     $areas     Matches placed by city or state.
 *     @type int     $page      Current page.
 *     @type int     $pages     Page count.
 *     @type bool    $has_query Whether results were narrowed.
 *     @type array   $features  Enabled features.
 *     @type string  $units     mi or km.
 *     @type string  $heading   Card heading tag.
 *     @type callable $render_card  Optional. Renders a card from the block template.
 *     @type callable $render_empty Optional. Renders the No Results block.
 * }
 *
 * @package Viget\GoogleMapsBlock
 */

use Viget\GoogleMapsBlock\Location;
use Viget\GoogleMapsBlock\Map;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$groups = [
	'points' => array_filter( $args['locations'], static fn( $location ) => Location::PRECISION_POINT === $location['precision'] ),
	'areas'  => array_filter( $args['locations'], static fn( $location ) => Location::PRECISION_POINT !== $location['precision'] ),
];
$empty  = ! $args['locations'] && isset( $args['render_empty'] ) ? $args['render_empty']() : '';
?>
<?php $areas_label = wp_unique_id( 'vgtgmb-areas-label-' ); ?>
<?php if ( $args['locations'] ) : ?>
	<?php foreach ( $groups as $group => $locations ) : ?>
		<?php if ( ! $locations ) : ?>
			<?php continue; ?>
		<?php endif; ?>
		<?php if ( 'areas' === $group && $args['has_query'] ) : ?>
			<p class="vgtgmb-results__group-label" id="<?php echo esc_attr( $areas_label ); ?>"><?php esc_html_e( 'Also serving this area', 'viget-google-maps-block' ); ?></p>
		<?php endif; ?>
		<ul class="vgtgmb-results__list vgtgmb-results__list--<?php echo esc_attr( $group ); ?>"<?php echo 'areas' === $group && $args['has_query'] ? ' aria-labelledby="' . esc_attr( $areas_label ) . '"' : ''; ?>>
			<?php foreach ( $locations as $location ) : ?>
				<li class="vgtgmb-results__item" data-location-id="<?php echo esc_attr( $location['id'] ); ?>">
					<?php
					if ( isset( $args['render_card'] ) ) {
						echo $args['render_card']( $location ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Rendered blocks.
					} else {
						vgtgmb()->templates->render(
							'location-card',
							[
								'location' => $location,
								'features' => $args['features'],
								'units'    => $args['units'],
								'heading'  => $args['heading'],
							]
						);
					}
					?>
				</li>
			<?php endforeach; ?>
		</ul>
	<?php endforeach; ?>
<?php elseif ( '' !== $empty ) : ?>
	<div class="vgtgmb-results__empty"><?php echo $empty; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Rendered blocks. ?></div>
<?php else : ?>
	<p class="vgtgmb-results__empty"><?php echo esc_html( Map::status_text( 0, $args['has_query'] ) ); ?></p>
<?php endif; ?>

<?php if ( $args['pages'] > 1 ) : ?>
	<nav class="vgtgmb-results__pagination" aria-label="<?php esc_attr_e( 'Results pages', 'viget-google-maps-block' ); ?>">
		<button type="button" class="vgtgmb-results__prev wp-element-button" data-vgtgmb-page="<?php echo esc_attr( $args['page'] - 1 ); ?>" <?php disabled( $args['page'] <= 1 ); ?>>
			<?php esc_html_e( 'Previous', 'viget-google-maps-block' ); ?>
		</button>
		<span class="vgtgmb-results__page">
			<?php
			/* translators: 1: current page, 2: page count. */
			printf( esc_html__( 'Page %1$s of %2$s', 'viget-google-maps-block' ), esc_html( number_format_i18n( $args['page'] ) ), esc_html( number_format_i18n( $args['pages'] ) ) );
			?>
		</span>
		<button type="button" class="vgtgmb-results__next wp-element-button" data-vgtgmb-page="<?php echo esc_attr( $args['page'] + 1 ); ?>" <?php disabled( $args['page'] >= $args['pages'] ); ?>>
			<?php esc_html_e( 'Next', 'viget-google-maps-block' ); ?>
		</button>
	</nav>
<?php endif; ?>
