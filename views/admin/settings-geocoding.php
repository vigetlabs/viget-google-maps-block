<?php
/**
 * Geocoding settings tab.
 *
 * @var array  $settings Current settings.
 * @var string $option   Option name.
 *
 * @package Viget\GoogleMapsBlock
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$numbers = [
	'daily_limit'      => [
		'label'       => __( 'Daily request limit', 'viget-google-maps-block' ),
		'description' => __( 'Across all providers. Visitor searches can use up to a fifth of it, so they can’t stall background geocoding. 0 for no limit.', 'viget-google-maps-block' ),
	],
	'batch_size'       => [
		'label'       => __( 'Batch size', 'viget-google-maps-block' ),
		'description' => __( 'Locations geocoded per background run.', 'viget-google-maps-block' ),
	],
	'geocode_ttl_days' => [
		'label'       => __( 'Refresh coordinates after (days)', 'viget-google-maps-block' ),
		'description' => __( 'How long coordinates from Google are kept before they’re looked up again. 0 never refreshes. Manual coordinates and OpenStreetMap boundaries never expire.', 'viget-google-maps-block' ),
		'note'        => sprintf(
			/* translators: %s: link to the Google Maps Platform service terms. */
			__( 'Google’s %s allow caching latitude/longitude for up to 30 consecutive days, after which it must be refreshed or deleted. Place IDs can be stored indefinitely. Longer than 30 days, or 0, is outside those terms.', 'viget-google-maps-block' ),
			'<a href="https://cloud.google.com/maps-platform/terms/maps-service-terms" target="_blank" rel="noopener noreferrer">' . esc_html__( 'Maps Platform service terms', 'viget-google-maps-block' ) . '</a>'
		),
	],
];
?>
<table class="form-table" role="presentation">
	<?php foreach ( $numbers as $key => $field ) : ?>
		<tr>
			<th scope="row"><label for="vgtgmb-<?php echo esc_attr( $key ); ?>"><?php echo esc_html( $field['label'] ); ?></label></th>
			<td>
				<input type="number" min="0" step="1" id="vgtgmb-<?php echo esc_attr( $key ); ?>" class="small-text" name="<?php echo esc_attr( $option ); ?>[<?php echo esc_attr( $key ); ?>]" value="<?php echo esc_attr( $settings[ $key ] ); ?>" aria-describedby="vgtgmb-<?php echo esc_attr( $key ); ?>-description">
				<p class="description" id="vgtgmb-<?php echo esc_attr( $key ); ?>-description"><?php echo esc_html( $field['description'] ); ?></p>
				<?php if ( ! empty( $field['note'] ) ) : ?>
					<p class="description">
						<?php if ( 'geocode_ttl_days' === $key && ( 0 === (int) $settings[ $key ] || (int) $settings[ $key ] > 30 ) ) : ?>
							<span class="dashicons dashicons-warning" aria-hidden="true"></span>
						<?php endif; ?>
						<?php
						echo wp_kses(
							$field['note'],
							[
								'a' => [
									'href'   => [],
									'target' => [],
									'rel'    => [],
								],
							]
						);
						?>
					</p>
				<?php endif; ?>
			</td>
		</tr>
	<?php endforeach; ?>
	<?php foreach ( $settings['provider_order'] as $provider ) : ?>
		<input type="hidden" name="<?php echo esc_attr( $option ); ?>[provider_order][]" value="<?php echo esc_attr( $provider ); ?>">
	<?php endforeach; ?>
</table>
