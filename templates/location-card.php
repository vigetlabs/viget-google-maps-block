<?php
/**
 * Location card, used in results and info windows.
 *
 * Override: copy to {theme}/viget-google-maps-block/location-card.php.
 *
 * @version 1.0.0
 *
 * @var array $args {
 *     @type array  $location Location data (see Location::get()), plus distance (km|null).
 *     @type array  $features Enabled features.
 *     @type string $units    mi or km.
 *     @type string $heading  Heading tag.
 * }
 *
 * @package Viget\GoogleMapsBlock
 */

use Viget\GoogleMapsBlock\Location;
use Viget\GoogleMapsBlock\Map;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$location = $args['location'];
$features = $args['features'];
$heading  = in_array( $args['heading'] ?? 'h3', [ 'h2', 'h3', 'h4', 'h5', 'h6' ], true ) ? $args['heading'] : 'h3';
$is_point = Location::PRECISION_POINT === $location['precision'];
$title_id = 'vgtgmb-card-title-' . $location['id'];
?>
<article class="vgtgmb-card<?php echo $is_point ? '' : ' is-area'; ?>" data-location-id="<?php echo esc_attr( $location['id'] ); ?>" aria-labelledby="<?php echo esc_attr( $title_id ); ?>">
	<<?php echo tag_escape( $heading ); ?> class="vgtgmb-card__title" id="<?php echo esc_attr( $title_id ); ?>">
		<?php if ( ! empty( $location['permalink'] ) ) : ?>
			<a href="<?php echo esc_url( $location['permalink'] ); ?>"><?php echo esc_html( $location['title'] ); ?></a>
		<?php else : ?>
			<?php echo esc_html( $location['title'] ); ?>
		<?php endif; ?>
	</<?php echo tag_escape( $heading ); ?>>

	<?php if ( ! empty( $features['distance'] ) && null !== ( $location['distance'] ?? null ) ) : ?>
		<p class="vgtgmb-card__distance"><?php echo esc_html( Map::format_distance( (float) $location['distance'], $args['units'] ) ); ?></p>
	<?php endif; ?>

	<?php if ( $location['address'] ) : ?>
		<address class="vgtgmb-card__address">
			<?php echo implode( '<br>', array_map( 'esc_html', $location['address'] ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in map. ?>
		</address>
	<?php endif; ?>

	<?php if ( $location['phone'] || $location['email'] || $location['website'] || ( ! empty( $features['directions'] ) && $location['directions'] ) ) : ?>
		<ul class="vgtgmb-card__links">
			<?php if ( $location['phone'] ) : ?>
				<li class="vgtgmb-card__phone">
					<a href="<?php echo esc_url( 'tel:' . preg_replace( '/[^0-9+]/', '', $location['phone'] ) ); ?>">
						<span class="screen-reader-text"><?php esc_html_e( 'Phone:', 'viget-google-maps-block' ); ?> </span><?php echo esc_html( $location['phone'] ); ?>
					</a>
				</li>
			<?php endif; ?>
			<?php if ( $location['email'] ) : ?>
				<li class="vgtgmb-card__email">
					<a href="<?php echo esc_url( 'mailto:' . $location['email'] ); ?>">
						<span class="screen-reader-text"><?php esc_html_e( 'Email:', 'viget-google-maps-block' ); ?> </span><?php echo esc_html( $location['email'] ); ?>
					</a>
				</li>
			<?php endif; ?>
			<?php if ( $location['website'] ) : ?>
				<li class="vgtgmb-card__website">
					<a href="<?php echo esc_url( $location['website'] ); ?>" target="_blank" rel="noopener">
						<?php esc_html_e( 'Website', 'viget-google-maps-block' ); ?><span class="screen-reader-text">
							<?php
							/* translators: %s: location name. */
							printf( esc_html__( 'for %s (opens in a new tab)', 'viget-google-maps-block' ), esc_html( $location['title'] ) );
							?>
						</span>
					</a>
				</li>
			<?php endif; ?>
			<?php if ( ! empty( $features['directions'] ) && $location['directions'] ) : ?>
				<li class="vgtgmb-card__directions">
					<a href="<?php echo esc_url( $location['directions'] ); ?>" target="_blank" rel="noopener">
						<?php esc_html_e( 'Directions', 'viget-google-maps-block' ); ?><span class="screen-reader-text">
							<?php
							/* translators: %s: location name. */
							printf( esc_html__( 'to %s (opens in a new tab)', 'viget-google-maps-block' ), esc_html( $location['title'] ) );
							?>
						</span>
					</a>
				</li>
			<?php endif; ?>
		</ul>
	<?php endif; ?>

	<?php if ( $is_point ) : ?>
		<button type="button" class="vgtgmb-card__show screen-reader-text" data-vgtgmb-show="<?php echo esc_attr( $location['id'] ); ?>">
			<?php
			/* translators: %s: location name. */
			printf( esc_html__( 'Show %s on the map', 'viget-google-maps-block' ), esc_html( $location['title'] ) );
			?>
		</button>
	<?php endif; ?>
</article>
