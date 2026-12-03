<?php
/**
 * Features settings tab.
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
?>
<table class="form-table" role="presentation">
	<tr>
		<th scope="row"><?php esc_html_e( 'Enabled features', 'viget-google-maps-block' ); ?></th>
		<td>
			<fieldset>
				<legend class="screen-reader-text"><?php esc_html_e( 'Enabled features', 'viget-google-maps-block' ); ?></legend>
				<?php foreach ( Settings::feature_choices() as $feature => $label ) : ?>
					<input type="hidden" name="<?php echo esc_attr( $option ); ?>[features][<?php echo esc_attr( $feature ); ?>]" value="0">
					<label>
						<input type="checkbox" name="<?php echo esc_attr( $option ); ?>[features][<?php echo esc_attr( $feature ); ?>]" value="1" <?php checked( ! empty( $settings['features'][ $feature ] ) ); ?>>
						<?php echo esc_html( $label ); ?>
					</label><br>
				<?php endforeach; ?>
				<p class="description"><?php esc_html_e( 'Map blocks can turn these off again for a single map.', 'viget-google-maps-block' ); ?></p>
			</fieldset>
		</td>
	</tr>
</table>
