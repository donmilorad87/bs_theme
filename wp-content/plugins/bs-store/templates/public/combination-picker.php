<?php
/**
 * Combination selectors: a drop-down, radio buttons or colour swatches per attribute group, as set on the group.
 * The picker script finds the combination of the chosen values in the product's JSON block and updates the page.
 *
 * Override: copy to blazing-sun/bs-store/combination-picker.php in your theme. $args: groups, picker (default, combinations).
 *
 * @package BlazingSun\Store
 */

defined( 'ABSPATH' ) || exit;

$bs_store_selected = array();
foreach ( $args['picker']['combinations'] as $bs_store_combination ) {
	if ( $bs_store_combination['id'] === $args['picker']['default'] ) {
		$bs_store_selected = $bs_store_combination['attributes'];
	}
}
?>
<div class="bs-store-picker" data-bs-store-picker-form>
	<?php foreach ( $args['groups'] as $bs_store_group ) : ?>
		<?php $bs_store_field = 'bs-store-group-' . (int) $bs_store_group['id']; ?>
		<?php if ( 'select' === $bs_store_group['type'] ) : ?>
			<p class="bs-store-picker__group">
				<label class="bs-store-picker__label" for="<?php echo esc_attr( $bs_store_field ); ?>"><?php echo esc_html( wp_strip_all_tags( $bs_store_group['name'] ) ); ?></label>
				<select id="<?php echo esc_attr( $bs_store_field ); ?>" data-bs-store-group="<?php echo esc_attr( (string) (int) $bs_store_group['id'] ); ?>">
					<?php foreach ( $bs_store_group['values'] as $bs_store_value ) : ?>
						<option value="<?php echo esc_attr( (string) (int) $bs_store_value['id'] ); ?>"<?php selected( in_array( $bs_store_value['id'], $bs_store_selected, true ) ); ?>><?php echo esc_html( wp_strip_all_tags( $bs_store_value['name'] ) ); ?></option>
					<?php endforeach; ?>
				</select>
			</p>
		<?php else : ?>
			<fieldset class="bs-store-picker__group bs-store-picker__group--<?php echo esc_attr( $bs_store_group['type'] ); ?>">
				<legend class="bs-store-picker__label"><?php echo esc_html( wp_strip_all_tags( $bs_store_group['name'] ) ); ?></legend>
				<?php foreach ( $bs_store_group['values'] as $bs_store_value ) : ?>
					<label class="bs-store-option">
						<input class="bs-store-option__input" type="radio" name="<?php echo esc_attr( $bs_store_field ); ?>" value="<?php echo esc_attr( (string) (int) $bs_store_value['id'] ); ?>" data-bs-store-group="<?php echo esc_attr( (string) (int) $bs_store_group['id'] ); ?>"<?php checked( in_array( $bs_store_value['id'], $bs_store_selected, true ) ); ?>>
						<?php if ( 'color' === $bs_store_group['type'] && '' !== $bs_store_value['color'] ) : ?>
							<?php // The swatch colour is shop data, passed as a custom property (validated #hex in ProductPage). ?>
							<span class="bs-store-option__swatch" style="--bs-store-swatch: <?php echo esc_attr( $bs_store_value['color'] ); ?>" aria-hidden="true"></span>
							<span class="screen-reader-text"><?php echo esc_html( wp_strip_all_tags( $bs_store_value['name'] ) ); ?></span>
						<?php else : ?>
							<span class="bs-store-option__text"><?php echo esc_html( wp_strip_all_tags( $bs_store_value['name'] ) ); ?></span>
						<?php endif; ?>
					</label>
				<?php endforeach; ?>
			</fieldset>
		<?php endif; ?>
	<?php endforeach; ?>
</div>
