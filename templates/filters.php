<?php
/**
 * Taxonomy filters.
 *
 * Override: copy to {theme}/viget-google-maps-block/filters.php.
 *
 * @version 1.0.0
 *
 * @var array $args {
 *     @type string $id      Unique ID prefix.
 *     @type array  $filters Each: taxonomy, label, all (text for "any"), terms (WP_Term[]).
 *     @type bool   $reset   Whether to show a reset button.
 * }
 *
 * @package Viget\GoogleMapsBlock
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! $args['filters'] ) {
	return;
}
?>
<form class="vgtgmb-filters__form" data-vgtgmb-filters>
	<?php foreach ( $args['filters'] as $filter ) : ?>
		<?php $select_id = $args['id'] . '-' . $filter['taxonomy']; ?>
		<div class="vgtgmb-filters__field">
			<label for="<?php echo esc_attr( $select_id ); ?>" class="vgtgmb-filters__label"><?php echo esc_html( $filter['label'] ); ?></label>
			<select id="<?php echo esc_attr( $select_id ); ?>" class="vgtgmb-filters__select" name="<?php echo esc_attr( $filter['taxonomy'] ); ?>" data-vgtgmb-filter="<?php echo esc_attr( $filter['taxonomy'] ); ?>">
				<option value=""><?php echo esc_html( $filter['all'] ); ?></option>
				<?php foreach ( $filter['terms'] as $term ) : ?>
					<option value="<?php echo esc_attr( $term->term_id ); ?>"><?php echo esc_html( $term->name ); ?></option>
				<?php endforeach; ?>
			</select>
		</div>
	<?php endforeach; ?>
	<?php if ( $args['reset'] ) : ?>
		<button type="reset" class="vgtgmb-filters__reset wp-element-button is-style-outline"><?php esc_html_e( 'Clear filters', 'viget-google-maps-block' ); ?></button>
	<?php endif; ?>
</form>
