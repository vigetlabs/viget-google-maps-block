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

// Address fields live in the block editor, so only REST-enabled types qualify.
$post_types = array_filter(
	get_post_types(
		[
			'show_ui'      => true,
			'show_in_rest' => true,
		],
		'objects'
	),
	static fn( $post_type ) => 'attachment' !== $post_type->name && ! str_starts_with( $post_type->name, 'wp_' )
);
$selected   = $settings['post_types'] ? $settings['post_types'] : [ '' ];
$field_name = $option . '[post_types][]';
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
					spellcheck="false"
					data-lpignore="true"
					data-1p-ignore
					data-bwignore
					data-form-type="other"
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
		<th scope="row"><?php esc_html_e( 'Allowed Post Types', 'viget-google-maps-block' ); ?></th>
		<td>
			<fieldset class="vgtgmb-post-types">
				<legend class="screen-reader-text"><?php esc_html_e( 'Allowed Post Types', 'viget-google-maps-block' ); ?></legend>
				<div data-vgtgmb-post-types>
					<?php foreach ( $selected as $index => $current ) : ?>
						<p data-vgtgmb-post-type>
							<select name="<?php echo esc_attr( $field_name ); ?>" aria-label="<?php echo esc_attr( sprintf( /* translators: %d: row number. */ __( 'Post type %d', 'viget-google-maps-block' ), $index + 1 ) ); ?>">
								<option value=""><?php esc_html_e( 'Select a post type', 'viget-google-maps-block' ); ?></option>
								<?php foreach ( $post_types as $post_type ) : ?>
									<option value="<?php echo esc_attr( $post_type->name ); ?>" <?php selected( $current, $post_type->name ); ?>><?php echo esc_html( $post_type->labels->name ); ?></option>
								<?php endforeach; ?>
							</select>
							<button type="button" class="button button-small" data-vgtgmb-remove-post-type aria-label="<?php esc_attr_e( 'Remove post type', 'viget-google-maps-block' ); ?>">&minus;</button>
						</p>
					<?php endforeach; ?>
				</div>
				<p><button type="button" class="button" data-vgtgmb-add-post-type><?php esc_html_e( 'Add Post Type', 'viget-google-maps-block' ); ?></button></p>
				<p class="description"><?php esc_html_e( 'These post types get address fields and are geocoded in the background.', 'viget-google-maps-block' ); ?></p>
			</fieldset>
			<script>
				( () => {
					const list = document.querySelector( '[data-vgtgmb-post-types]' );

					const renumber = () => list.querySelectorAll( 'select' ).forEach( ( select, index ) => {
						select.setAttribute( 'aria-label', select.getAttribute( 'aria-label' ).replace( /\d+$/, index + 1 ) );
					} );

					document.querySelector( '[data-vgtgmb-add-post-type]' ).addEventListener( 'click', () => {
						const row = list.lastElementChild.cloneNode( true );
						row.querySelector( 'select' ).value = '';
						list.append( row );
						renumber();
						row.querySelector( 'select' ).focus();
					} );

					list.addEventListener( 'click', ( event ) => {
						const button = event.target.closest( '[data-vgtgmb-remove-post-type]' );

						if ( ! button ) {
							return;
						}

						const row = button.closest( '[data-vgtgmb-post-type]' );

						// Keep one row so the field still submits.
						if ( list.children.length > 1 ) {
							row.remove();
						} else {
							row.querySelector( 'select' ).value = '';
						}

						renumber();
						document.querySelector( '[data-vgtgmb-add-post-type]' ).focus();
					} );
				} )();
			</script>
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
