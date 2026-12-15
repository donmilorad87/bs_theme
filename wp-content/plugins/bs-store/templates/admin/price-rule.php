<?php
/**
 * Catalog price rule editor: who it is for, the price or discount, and the condition groups.
 *
 * Expects $bs_store: id, fields (column => spec), values, errors, groups (list of condition lists), choices (type => label, options), notice.
 *
 * @package BlazingSun\Store
 */

use BlazingSun\Store\Admin\SwitchField;
use BlazingSun\Store\Admin\Pages\CatalogPriceRulesPage;
use BlazingSun\Store\Admin\Screens;

defined( 'ABSPATH' ) || exit;

$bs_store_messages = array(
	'required' => __( 'This field is required.', 'bs-store' ),
	'too_long' => __( 'This value is too long.', 'bs-store' ),
	'invalid'  => __( 'This value is not valid.', 'bs-store' ),
);
$bs_store_cards    = array(
	__( 'Who the rule is for', 'bs-store' ) => array( 'name', 'id_shop', 'id_currency', 'id_country', 'id_group', 'from_quantity', 'from', 'to' ),
	__( 'Price and discount', 'bs-store' )  => array( 'price', 'reduction_type', 'reduction', 'reduction_tax' ),
);
$bs_store_keep     = (float) $bs_store['values']['price'] < 0;
/**
 * Prints the options of a condition select.
 *
 * @param array<string,array{label:string,options:array<int,string>}> $choices Choices by type.
 */
$bs_store_options = static function ( array $choices ): void {
	echo '<option value="">' . esc_html__( 'Add a condition…', 'bs-store' ) . '</option>';
	foreach ( $choices as $type => $choice ) {
		echo '<optgroup label="' . esc_attr( $choice['label'] ) . '">';
		foreach ( $choice['options'] as $value => $label ) {
			echo '<option value="' . esc_attr( $type . ':' . $value ) . '">' . esc_html( $label ) . '</option>';
		}
		echo '</optgroup>';
	}
};
?>
<div class="wrap bs-admin-page">
	<div class="bs-admin-header">
		<h1><?php echo esc_html( $bs_store['id'] > 0 ? __( 'Edit catalog price rule', 'bs-store' ) : __( 'New catalog price rule', 'bs-store' ) ); ?></h1>
		<div class="bs-admin-header__actions">
			<a class="button" href="<?php echo esc_url( CatalogPriceRulesPage::url() ); ?>"><?php esc_html_e( 'Back to list', 'bs-store' ); ?></a>
		</div>
	</div>
	<hr class="wp-header-end">
	<?php if ( null !== $bs_store['notice'] ) : ?>
		<div class="bs-admin-notice bs-admin-notice--<?php echo esc_attr( $bs_store['notice']['type'] ); ?>" role="status"><?php echo esc_html( $bs_store['notice']['text'] ); ?></div>
	<?php endif; ?>

	<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
		<input type="hidden" name="action" value="bs_store_price_rule_save">
		<input type="hidden" name="id" value="<?php echo esc_attr( (string) $bs_store['id'] ); ?>">
		<?php wp_nonce_field( CatalogPriceRulesPage::SLUG ); ?>

		<?php foreach ( $bs_store_cards as $bs_store_title => $bs_store_card ) : ?>
			<div class="bs-admin-section">
				<h2><?php echo esc_html( $bs_store_title ); ?></h2>
				<table class="form-table" role="presentation">
					<?php foreach ( $bs_store_card as $bs_store_field ) : ?>
						<?php
						$bs_store_spec  = $bs_store['fields'][ $bs_store_field ];
						$bs_store_id    = 'bs-store-price-rule-' . str_replace( '_', '-', $bs_store_field );
						$bs_store_value = (string) ( $bs_store['values'][ $bs_store_field ] ?? '' );
						$bs_store_error = $bs_store['errors'][ $bs_store_field ] ?? '';
						$bs_store_help  = $bs_store_id . '-help';
						$bs_store_attrs = ' aria-describedby="' . esc_attr( $bs_store_help ) . '"' . ( '' !== $bs_store_error ? ' aria-invalid="true"' : '' );
						if ( 'datetime' === $bs_store_spec['type'] ) {
							$bs_store_value = '' === $bs_store_value || str_starts_with( $bs_store_value, '0000' ) ? '' : str_replace( ' ', 'T', substr( $bs_store_value, 0, 16 ) );
						}
						if ( 'price' === $bs_store_field && $bs_store_keep ) {
							$bs_store_value = '';
						}
						?>
						<tr>
							<th scope="row"><label for="<?php echo esc_attr( $bs_store_id ); ?>"><?php echo esc_html( $bs_store_spec['label'] ); ?></label></th>
							<td>
								<?php if ( 'select' === $bs_store_spec['type'] ) : ?>
									<select id="<?php echo esc_attr( $bs_store_id ); ?>" name="<?php echo esc_attr( $bs_store_field ); ?>"<?php echo $bs_store_attrs; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from esc_attr() above. ?>>
										<?php foreach ( Screens::options( $bs_store_spec ) as $bs_store_option => $bs_store_label ) : ?>
											<option value="<?php echo esc_attr( (string) $bs_store_option ); ?>" <?php selected( (string) $bs_store_option, $bs_store_value ); ?>><?php echo esc_html( $bs_store_label ); ?></option>
										<?php endforeach; ?>
									</select>
								<?php else : ?>
									<input type="<?php echo 'datetime' === $bs_store_spec['type'] ? 'datetime-local' : 'text'; ?>" <?php echo 'number' === $bs_store_spec['type'] ? 'inputmode="decimal" class="small-text"' : 'class="regular-text"'; ?> id="<?php echo esc_attr( $bs_store_id ); ?>" name="<?php echo esc_attr( $bs_store_field ); ?>" value="<?php echo esc_attr( $bs_store_value ); ?>"<?php echo $bs_store_attrs; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from esc_attr() above. ?>>
								<?php endif; ?>
								<?php if ( 'price' === $bs_store_field ) : ?>
									<span class="bs-store-switch-row"><?php echo SwitchField::html( 'bs-store-leave-base-price', 'leave_base_price', (bool) $bs_store_keep ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in SwitchField. ?><label for="bs-store-leave-base-price"><?php esc_html_e( 'Keep the product price', 'bs-store' ); ?></label></span>
								<?php endif; ?>
								<p class="description" id="<?php echo esc_attr( $bs_store_help ); ?>">
									<?php if ( '' !== $bs_store_error ) : ?>
										<strong class="bs-admin-pill"><?php echo esc_html( $bs_store_messages[ $bs_store_error ] ?? $bs_store_messages['invalid'] ); ?></strong>
									<?php endif; ?>
									<?php echo esc_html( $bs_store_spec['help'] ?? '' ); ?>
								</p>
							</td>
						</tr>
					<?php endforeach; ?>
				</table>
			</div>
		<?php endforeach; ?>

		<div class="bs-admin-section">
			<h2><?php esc_html_e( 'Conditions', 'bs-store' ); ?></h2>
			<p class="description"><?php esc_html_e( 'Without conditions the rule applies to every product. A product gets the rule when it matches every condition of at least one group. Untick a condition to remove it; save to add the chosen one.', 'bs-store' ); ?></p>
			<?php foreach ( array_merge( $bs_store['groups'], array( array() ) ) as $bs_store_index => $bs_store_group ) : ?>
				<fieldset class="bs-admin-section">
					<legend><strong>
						<?php
						echo esc_html(
							array() === $bs_store_group ? __( 'New condition group', 'bs-store' ) : sprintf(
								/* translators: %d: number of the condition group. */
								__( 'Condition group %d', 'bs-store' ),
								$bs_store_index + 1
							)
						);
						?>
					</strong></legend>
					<?php foreach ( $bs_store_group as $bs_store_condition ) : ?>
						<?php
						$bs_store_choice = $bs_store['choices'][ $bs_store_condition['type'] ] ?? array(
							'label'   => $bs_store_condition['type'],
							'options' => array(),
						);
						?>
						<label>
							<input type="checkbox" name="conditions[<?php echo esc_attr( (string) $bs_store_index ); ?>][]" value="<?php echo esc_attr( $bs_store_condition['type'] . ':' . $bs_store_condition['value'] ); ?>" checked>
							<?php echo esc_html( $bs_store_choice['label'] . ': ' . ( $bs_store_choice['options'][ $bs_store_condition['value'] ] ?? '#' . $bs_store_condition['value'] ) ); ?>
						</label><br>
					<?php endforeach; ?>
					<label class="screen-reader-text" for="bs-store-price-rule-add-<?php echo esc_attr( (string) $bs_store_index ); ?>"><?php esc_html_e( 'Add a condition', 'bs-store' ); ?></label>
					<select id="bs-store-price-rule-add-<?php echo esc_attr( (string) $bs_store_index ); ?>" name="conditions[<?php echo esc_attr( (string) $bs_store_index ); ?>][]">
						<?php $bs_store_options( $bs_store['choices'] ); ?>
					</select>
				</fieldset>
			<?php endforeach; ?>
		</div>

		<p><button type="submit" class="button button-primary"><?php esc_html_e( 'Save', 'bs-store' ); ?></button></p>
	</form>
</div>
