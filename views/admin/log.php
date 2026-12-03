<?php
/**
 * Log tab.
 *
 * @var array[] $log Entries, newest first.
 *
 * @package Viget\GoogleMapsBlock
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>
<?php if ( ! $log ) : ?>
	<p><?php esc_html_e( 'Nothing logged yet.', 'viget-google-maps-block' ); ?></p>
<?php else : ?>
	<table class="widefat striped">
		<thead>
			<tr>
				<th scope="col"><?php esc_html_e( 'Time', 'viget-google-maps-block' ); ?></th>
				<th scope="col"><?php esc_html_e( 'Event', 'viget-google-maps-block' ); ?></th>
				<th scope="col"><?php esc_html_e( 'Message', 'viget-google-maps-block' ); ?></th>
			</tr>
		</thead>
		<tbody>
			<?php foreach ( $log as $entry ) : ?>
				<tr>
					<td><?php echo esc_html( wp_date( 'Y-m-d H:i:s', $entry['time'] ) ); ?></td>
					<td><code><?php echo esc_html( $entry['event'] ); ?></code></td>
					<td>
						<?php echo esc_html( $entry['message'] ); ?>
						<?php if ( ! empty( $entry['context'] ) ) : ?>
							<br><small><code><?php echo esc_html( (string) wp_json_encode( $entry['context'] ) ); ?></code></small>
						<?php endif; ?>
					</td>
				</tr>
			<?php endforeach; ?>
		</tbody>
	</table>
<?php endif; ?>
