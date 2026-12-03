<?php
/**
 * Search form: place search and "use my location".
 *
 * Override: copy to {theme}/viget-google-maps-block/search.php.
 *
 * @version 1.0.0
 *
 * @var array $args {
 *     @type string $id          Unique ID prefix.
 *     @type string $label       Field label.
 *     @type string $placeholder Placeholder.
 *     @type string $button      Submit button text.
 *     @type bool   $show_label  Whether the label is visible.
 *     @type array  $features    Enabled features.
 * }
 *
 * @package Viget\GoogleMapsBlock
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$input_id = $args['id'] . '-input';
$error_id = $args['id'] . '-error';
?>
<form class="vgtgmb-search__form" role="search" data-vgtgmb-search>
	<label for="<?php echo esc_attr( $input_id ); ?>" class="vgtgmb-search__label<?php echo $args['show_label'] ? '' : ' screen-reader-text'; ?>">
		<?php echo esc_html( $args['label'] ); ?>
	</label>
	<div class="vgtgmb-search__controls">
		<input
			type="search"
			id="<?php echo esc_attr( $input_id ); ?>"
			class="vgtgmb-search__input"
			name="vgtgmb_search"
			autocomplete="postal-code"
			placeholder="<?php echo esc_attr( $args['placeholder'] ); ?>"
			aria-describedby="<?php echo esc_attr( $error_id ); ?>"
		>
		<button type="submit" class="vgtgmb-search__submit wp-element-button"><?php echo esc_html( $args['button'] ); ?></button>
		<?php if ( ! empty( $args['features']['geolocation'] ) ) : ?>
			<button type="button" class="vgtgmb-search__locate wp-element-button is-style-outline" data-vgtgmb-locate hidden>
				<?php esc_html_e( 'Use my location', 'viget-google-maps-block' ); ?>
			</button>
		<?php endif; ?>
		<button type="reset" class="vgtgmb-search__clear" data-vgtgmb-clear hidden>
			<?php esc_html_e( 'Clear search', 'viget-google-maps-block' ); ?>
		</button>
	</div>
	<p class="vgtgmb-search__error" id="<?php echo esc_attr( $error_id ); ?>" aria-live="assertive"></p>
</form>
