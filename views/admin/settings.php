<?php
/**
 * Settings page.
 *
 * @var array  $tabs     Tab id => label.
 * @var string $tab      Current tab.
 * @var array  $settings Current settings.
 *
 * @package Viget\GoogleMapsBlock
 */

use Viget\GoogleMapsBlock\Settings;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$option  = Settings::OPTION_NAME;
$is_core = in_array( $tab, [ 'general', 'features', 'geocoding' ], true );
?>
<div class="wrap">
	<h1><?php esc_html_e( 'Google Maps Settings', 'viget-google-maps-block' ); ?></h1>

	<nav class="nav-tab-wrapper" aria-label="<?php esc_attr_e( 'Settings sections', 'viget-google-maps-block' ); ?>">
		<?php foreach ( $tabs as $tab_id => $label ) : ?>
			<a
				href="<?php echo esc_url( add_query_arg( 'tab', $tab_id, admin_url( 'options-general.php?page=' . Settings::PAGE_SLUG ) ) ); ?>"
				class="nav-tab<?php echo $tab_id === $tab ? ' nav-tab-active' : ''; ?>"
				<?php echo $tab_id === $tab ? 'aria-current="page"' : ''; ?>
			><?php echo esc_html( $label ); ?></a>
		<?php endforeach; ?>
	</nav>

	<?php settings_errors(); ?>

	<?php if ( $is_core ) : ?>
		<form method="post" action="options.php">
			<?php settings_fields( Settings::PAGE_SLUG ); ?>
			<input type="hidden" name="<?php echo esc_attr( $option ); ?>[_tab]" value="<?php echo esc_attr( $tab ); ?>">
			<?php require VGTGMB_PLUGIN_PATH . 'views/admin/settings-' . $tab . '.php'; ?>
			<?php submit_button(); ?>
		</form>
	<?php else : ?>
		<?php
		/**
		 * Renders a custom settings tab added through vgtgmb_settings_tabs.
		 *
		 * @param array $settings Current plugin settings.
		 */
		do_action( 'vgtgmb_settings_tab_' . $tab, $settings );
		?>
	<?php endif; ?>
</div>
