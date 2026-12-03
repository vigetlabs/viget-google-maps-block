<?php
/**
 * Status & Tools tab.
 *
 * @var array    $counts   Status => count.
 * @var array    $stats    Today's geocoding stats.
 * @var array    $labels   Status => label.
 * @var array    $tools    Tool => label.
 * @var object   $geocoder Geocoder.
 * @var array[]  $outdated Outdated template overrides.
 *
 * @package Viget\GoogleMapsBlock
 */

use Viget\GoogleMapsBlock\Admin;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>
<h2><?php esc_html_e( 'Locations', 'viget-google-maps-block' ); ?></h2>
<table class="widefat striped" style="max-width:40rem">
	<tbody>
		<?php foreach ( $labels as $status => $label ) : ?>
			<tr>
				<th scope="row"><?php echo esc_html( $label ); ?></th>
				<td><?php echo esc_html( number_format_i18n( $counts[ $status ] ?? 0 ) ); ?></td>
			</tr>
		<?php endforeach; ?>
	</tbody>
</table>

<h2><?php esc_html_e( 'Geocoding today', 'viget-google-maps-block' ); ?></h2>
<table class="widefat striped" style="max-width:40rem">
	<thead>
		<tr>
			<th scope="col"><?php esc_html_e( 'Provider', 'viget-google-maps-block' ); ?></th>
			<th scope="col"><?php esc_html_e( 'Found', 'viget-google-maps-block' ); ?></th>
			<th scope="col"><?php esc_html_e( 'Not found', 'viget-google-maps-block' ); ?></th>
			<th scope="col"><?php esc_html_e( 'Errors', 'viget-google-maps-block' ); ?></th>
			<th scope="col"><?php esc_html_e( 'Status', 'viget-google-maps-block' ); ?></th>
		</tr>
	</thead>
	<tbody>
		<?php foreach ( $geocoder->get_all_providers() as $provider_id => $provider ) : ?>
			<?php $provider_stats = $stats['providers'][ $provider_id ] ?? []; ?>
			<tr>
				<th scope="row"><?php echo esc_html( $provider->get_label() ); ?></th>
				<td><?php echo esc_html( number_format_i18n( $provider_stats['success'] ?? 0 ) ); ?></td>
				<td><?php echo esc_html( number_format_i18n( $provider_stats['not_found'] ?? 0 ) ); ?></td>
				<td><?php echo esc_html( number_format_i18n( $provider_stats['error'] ?? 0 ) ); ?></td>
				<td>
					<?php
					if ( ! $provider->is_configured() ) {
						esc_html_e( 'Not set up', 'viget-google-maps-block' );
					} elseif ( $geocoder->is_paused( $provider_id ) ) {
						esc_html_e( 'Paused', 'viget-google-maps-block' );
					} else {
						esc_html_e( 'Ready', 'viget-google-maps-block' );
					}
					?>
				</td>
			</tr>
		<?php endforeach; ?>
	</tbody>
</table>
<p>
	<?php
	printf(
		/* translators: 1: number of requests, 2: number of those from visitor searches. */
		esc_html__( '%1$s requests today, %2$s from visitor searches.', 'viget-google-maps-block' ),
		esc_html( number_format_i18n( $stats['requests'] ) ),
		esc_html( number_format_i18n( $stats['searches'] ) )
	);
	?>
	<?php esc_html_e( 'City and state boundaries © OpenStreetMap contributors.', 'viget-google-maps-block' ); ?>
</p>

<?php if ( $outdated ) : ?>
	<div class="notice notice-warning inline">
		<p><?php esc_html_e( 'These theme templates are older than the plugin’s. Compare and update them:', 'viget-google-maps-block' ); ?></p>
		<ul>
			<?php foreach ( $outdated as $template ) : ?>
				<li><code><?php echo esc_html( str_replace( ABSPATH, '', $template['path'] ) ); ?></code></li>
			<?php endforeach; ?>
		</ul>
	</div>
<?php endif; ?>

<h2><?php esc_html_e( 'Tools', 'viget-google-maps-block' ); ?></h2>
<?php foreach ( $tools as $tool => $label ) : ?>
	<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="display:inline-block;margin:0 .5rem .5rem 0">
		<?php wp_nonce_field( Admin::TOOL_ACTION ); ?>
		<input type="hidden" name="action" value="<?php echo esc_attr( Admin::TOOL_ACTION ); ?>">
		<input type="hidden" name="tool" value="<?php echo esc_attr( $tool ); ?>">
		<?php submit_button( $label, 'secondary', 'submit', false ); ?>
	</form>
<?php endforeach; ?>
