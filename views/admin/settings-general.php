<?php
/**
 * General settings tab.
 *
 * @var array  $settings Current settings.
 * @var string $option   Option name.
 *
 * @package Viget\GoogleMapsBlock
 */

use Viget\GoogleMapsBlock\Settings;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$fields = [
	'browser_key' => [
		'label'       => __( 'Browser API key', 'viget-google-maps-block' ),
		'description' => __( 'Maps JavaScript API. Restrict it to your site’s domains.', 'viget-google-maps-block' ),
	],
	'server_key'  => [
		'label'       => __( 'Server API key', 'viget-google-maps-block' ),
		'description' => __( 'Geocoding API. Used only on the server and never shown on the site.', 'viget-google-maps-block' ),
	],
	'map_id'      => [
		'label'       => __( 'Map ID', 'viget-google-maps-block' ),
		'description' => __( 'Applies your cloud-based map style. Required for Advanced Markers.', 'viget-google-maps-block' ),
	],
];

$post_types = get_post_types( [ 'show_ui' => true ], 'objects' );
?>
<h2><?php esc_html_e( 'Google Maps Platform', 'viget-google-maps-block' ); ?></h2>
<table class="form-table" role="presentation">
	<?php foreach ( $fields as $key => $field ) : ?>
		<?php $locked = Settings::is_locked( $key ); ?>
		<tr>
			<th scope="row"><label for="vgtgmb-<?php echo esc_attr( $key ); ?>"><?php echo esc_html( $field['label'] ); ?></label></th>
			<td>
				<input
					type="<?php echo 'map_id' === $key ? 'text' : 'password'; ?>"
					id="vgtgmb-<?php echo esc_attr( $key ); ?>"
					class="regular-text code"
					name="<?php echo esc_attr( $option ); ?>[<?php echo esc_attr( $key ); ?>]"
					value="<?php echo $locked ? '' : esc_attr( $settings[ $key ] ); ?>"
					autocomplete="off"
					aria-describedby="vgtgmb-<?php echo esc_attr( $key ); ?>-description"
					<?php disabled( $locked ); ?>
				>
				<p class="description" id="vgtgmb-<?php echo esc_attr( $key ); ?>-description">
					<?php echo esc_html( $field['description'] ); ?>
					<?php if ( $locked ) : ?>
						<br>
						<?php
						/* translators: %s: constant name. */
						printf( esc_html__( 'Set by %s.', 'viget-google-maps-block' ), '<code>' . esc_html( Settings::CONSTANTS[ $key ] ) . '</code>' );
						?>
					<?php endif; ?>
				</p>
			</td>
		</tr>
	<?php endforeach; ?>
</table>

<h2><?php esc_html_e( 'Locations', 'viget-google-maps-block' ); ?></h2>
<table class="form-table" role="presentation">
	<tr>
		<th scope="row"><?php esc_html_e( 'Location post type', 'viget-google-maps-block' ); ?></th>
		<td>
			<label>
				<input type="checkbox" name="<?php echo esc_attr( $option ); ?>[location_type]" value="1" <?php checked( ! empty( $settings['location_type'] ) ); ?>>
				<?php esc_html_e( 'Register the built-in Locations post type', 'viget-google-maps-block' ); ?>
			</label>
		</td>
	</tr>
	<tr>
		<th scope="row"><?php esc_html_e( 'Post types on maps', 'viget-google-maps-block' ); ?></th>
		<td>
			<fieldset>
				<legend class="screen-reader-text"><?php esc_html_e( 'Post types on maps', 'viget-google-maps-block' ); ?></legend>
				<?php foreach ( $post_types as $post_type ) : ?>
					<label>
						<input type="checkbox" name="<?php echo esc_attr( $option ); ?>[post_types][]" value="<?php echo esc_attr( $post_type->name ); ?>" <?php checked( in_array( $post_type->name, $settings['post_types'], true ) ); ?>>
						<?php echo esc_html( $post_type->labels->name ); ?>
					</label><br>
				<?php endforeach; ?>
				<p class="description"><?php esc_html_e( 'These post types get address fields and are geocoded in the background.', 'viget-google-maps-block' ); ?></p>
			</fieldset>
		</td>
	</tr>
	<tr>
		<th scope="row"><label for="vgtgmb-units"><?php esc_html_e( 'Distance units', 'viget-google-maps-block' ); ?></label></th>
		<td>
			<select id="vgtgmb-units" name="<?php echo esc_attr( $option ); ?>[units]">
				<option value="mi" <?php selected( 'mi', $settings['units'] ); ?>><?php esc_html_e( 'Miles', 'viget-google-maps-block' ); ?></option>
				<option value="km" <?php selected( 'km', $settings['units'] ); ?>><?php esc_html_e( 'Kilometers', 'viget-google-maps-block' ); ?></option>
			</select>
		</td>
	</tr>
</table>
<input type="hidden" name="<?php echo esc_attr( $option ); ?>[source]" value="<?php echo esc_attr( $settings['source'] ); ?>">
