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
		'description' => __( 'Google’s terms allow caching coordinates for 30 days. 0 never refreshes. Manual coordinates are never refreshed.', 'viget-google-maps-block' ),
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
			</td>
		</tr>
	<?php endforeach; ?>
	<?php foreach ( $settings['provider_order'] as $provider ) : ?>
		<input type="hidden" name="<?php echo esc_attr( $option ); ?>[provider_order][]" value="<?php echo esc_attr( $provider ); ?>">
	<?php endforeach; ?>
</table>
