<?php
/**
 * Carrier editor: four cards (general, locations and costs with the ranges × zones grid, limits and groups, summary).
 *
 * Expects $bs_store: id, cards, values, errors, zones, groups, from, to, fees, zone (id => name), group (id => name), unit, notice.
 *
 * @package BlazingSun\Store
 */

use BlazingSun\Store\Admin\SwitchField;
use BlazingSun\Store\Admin\Pages\CarrierPage;
use BlazingSun\Store\Admin\Screens;
use BlazingSun\Store\Service\ShippingCalculator;

defined( 'ABSPATH' ) || exit;

$bs_store_messages = array(
	'required'      => __( 'This field is required.', 'bs-store' ),
	'too_long'      => __( 'This value is too long.', 'bs-store' ),
	'invalid'       => __( 'This value is not valid.', 'bs-store' ),
	'range_missing' => __( 'Add at least one range, or switch on free shipping.', 'bs-store' ),
	'range_order'   => __( 'Each range must start at 0 or more and end above its start.', 'bs-store' ),
	'range_overlap' => __( 'Ranges must not overlap.', 'bs-store' ),
	'price_missing' => __( 'Enter a price of 0 or more for every ticked zone in every range.', 'bs-store' ),
);
$bs_store_columns  = max( 1, count( $bs_store['from'] ) );
?>
<div class="wrap bs-admin-page">
	<div class="bs-admin-header">
		<h1><?php echo esc_html( $bs_store['id'] > 0 ? __( 'Edit carrier', 'bs-store' ) : __( 'New carrier', 'bs-store' ) ); ?></h1>
		<div class="bs-admin-header__actions">
			<a class="button" href="<?php echo esc_url( CarrierPage::url() ); ?>"><?php esc_html_e( 'Back to list', 'bs-store' ); ?></a>
		</div>
	</div>
	<hr class="wp-header-end">
	<?php if ( null !== $bs_store['notice'] ) : ?>
		<div class="bs-admin-notice bs-admin-notice--<?php echo esc_attr( $bs_store['notice']['type'] ); ?>" role="status"><?php echo esc_html( $bs_store['notice']['text'] ); ?></div>
	<?php endif; ?>

	<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
		<input type="hidden" name="action" value="bs_store_carrier_save">
		<input type="hidden" name="id" value="<?php echo esc_attr( (string) $bs_store['id'] ); ?>">
		<?php wp_nonce_field( CarrierPage::SLUG ); ?>

		<?php foreach ( $bs_store['cards'] as $bs_store_card_key => $bs_store_card ) : ?>
			<div class="bs-admin-section">
				<h2><?php echo esc_html( $bs_store_card['title'] ); ?></h2>
				<table class="form-table" role="presentation">
					<?php foreach ( $bs_store_card['fields'] as $bs_store_field => $bs_store_spec ) : ?>
						<?php
						$bs_store_id    = 'bs-store-carrier-' . str_replace( '_', '-', $bs_store_field );
						$bs_store_value = (string) ( $bs_store['values'][ $bs_store_field ] ?? '' );
						$bs_store_error = $bs_store['errors'][ $bs_store_field ] ?? '';
						$bs_store_help  = '' !== $bs_store_error || isset( $bs_store_spec['help'] ) ? $bs_store_id . '-help' : '';
						$bs_store_attrs = ( '' !== $bs_store_help ? ' aria-describedby="' . esc_attr( $bs_store_help ) . '"' : '' ) . ( '' !== $bs_store_error ? ' aria-invalid="true"' : '' );
						?>
						<tr>
							<th scope="row"><label for="<?php echo esc_attr( $bs_store_id ); ?>"><?php echo esc_html( $bs_store_spec['label'] ); ?></label></th>
							<td>
								<?php if ( 'switch' === $bs_store_spec['type'] ) : ?>
									<?php echo SwitchField::html( $bs_store_id, $bs_store_field, '1' === (string) $bs_store_value, $bs_store_help ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in SwitchField. ?>
								<?php elseif ( 'select' === $bs_store_spec['type'] ) : ?>
									<select id="<?php echo esc_attr( $bs_store_id ); ?>" name="<?php echo esc_attr( $bs_store_field ); ?>"<?php echo $bs_store_attrs; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from esc_attr() above. ?>>
										<?php foreach ( Screens::options( $bs_store_spec ) as $bs_store_option => $bs_store_label ) : ?>
											<option value="<?php echo esc_attr( (string) $bs_store_option ); ?>" <?php selected( (string) $bs_store_option, $bs_store_value ); ?>><?php echo esc_html( $bs_store_label ); ?></option>
										<?php endforeach; ?>
									</select>
								<?php elseif ( 'media' === $bs_store_spec['type'] ) : ?>
									<span data-bs-store-media>
										<input type="hidden" id="<?php echo esc_attr( $bs_store_id ); ?>" name="<?php echo esc_attr( $bs_store_field ); ?>" value="<?php echo esc_attr( $bs_store_value ); ?>">
										<span data-bs-store-media-preview><?php echo wp_kses_post( (int) $bs_store_value > 0 ? wp_get_attachment_image( (int) $bs_store_value, 'thumbnail', true ) : '' ); ?></span>
										<button type="button" class="button" data-bs-store-media-choose><?php esc_html_e( 'Choose file', 'bs-store' ); ?></button>
										<button type="button" class="button button-link-delete" data-bs-store-media-remove><?php esc_html_e( 'Remove', 'bs-store' ); ?></button>
									</span>
								<?php else : ?>
									<input type="text" <?php echo 'number' === $bs_store_spec['type'] ? 'inputmode="decimal" class="small-text"' : 'class="regular-text"'; ?> id="<?php echo esc_attr( $bs_store_id ); ?>" name="<?php echo esc_attr( $bs_store_field ); ?>" value="<?php echo esc_attr( $bs_store_value ); ?>"<?php echo $bs_store_attrs; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from esc_attr() above. ?>>
								<?php endif; ?>
								<?php if ( '' !== $bs_store_help ) : ?>
									<p class="description" id="<?php echo esc_attr( $bs_store_help ); ?>">
										<?php if ( '' !== $bs_store_error ) : ?>
											<strong class="bs-admin-pill"><?php echo esc_html( $bs_store_messages[ $bs_store_error ] ?? $bs_store_messages['invalid'] ); ?></strong>
										<?php endif; ?>
										<?php echo esc_html( $bs_store_spec['help'] ?? '' ); ?>
									</p>
								<?php endif; ?>
							</td>
						</tr>
					<?php endforeach; ?>
				</table>

				<?php if ( 'costs' === $bs_store_card_key ) : ?>
					<h3 id="bs-store-carrier-grid-title"><?php esc_html_e( 'Zones and prices', 'bs-store' ); ?></h3>
					<p class="description" id="bs-store-carrier-grid-help">
						<?php if ( isset( $bs_store['errors']['grid'] ) ) : ?>
							<strong class="bs-admin-pill"><?php echo esc_html( $bs_store_messages[ $bs_store['errors']['grid'] ] ?? $bs_store_messages['invalid'] ); ?></strong>
						<?php endif; ?>
						<?php
						echo esc_html(
							sprintf(
								/* translators: %s: weight unit of the shop, e.g. kg. */
								__( 'Tick the zones this carrier delivers to. Each column is a range: from its first value (included) up to its second value (not included), in %s when billing by weight, or in the order total when billing by price. Prices are without tax.', 'bs-store' ),
								$bs_store['unit'][ ShippingCalculator::METHOD_WEIGHT ]
							)
						);
						?>
					</p>
					<div class="bs-store-carrier-grid" style="overflow-x: auto">
						<table class="widefat striped" aria-labelledby="bs-store-carrier-grid-title" aria-describedby="bs-store-carrier-grid-help" data-bs-store-ranges>
							<thead>
								<tr>
									<th scope="col"><?php esc_html_e( 'Zone', 'bs-store' ); ?></th>
									<?php for ( $bs_store_i = 0; $bs_store_i < $bs_store_columns; $bs_store_i++ ) : ?>
										<th scope="col" data-bs-store-range>
											<label><?php esc_html_e( 'From', 'bs-store' ); ?> <input type="text" inputmode="decimal" class="small-text" name="range_inf[]" value="<?php echo esc_attr( $bs_store['from'][ $bs_store_i ] ?? '' ); ?>"></label>
											<label><?php esc_html_e( 'to', 'bs-store' ); ?> <input type="text" inputmode="decimal" class="small-text" name="range_sup[]" value="<?php echo esc_attr( $bs_store['to'][ $bs_store_i ] ?? '' ); ?>"></label>
											<button type="button" class="button-link button-link-delete" data-bs-store-range-remove><?php esc_html_e( 'Remove range', 'bs-store' ); ?></button>
										</th>
									<?php endfor; ?>
								</tr>
							</thead>
							<tbody>
								<?php foreach ( $bs_store['zone'] as $bs_store_zone_id => $bs_store_zone_name ) : ?>
									<tr>
										<th scope="row"><label><input type="checkbox" name="zones[]" value="<?php echo esc_attr( (string) $bs_store_zone_id ); ?>" <?php checked( in_array( (int) $bs_store_zone_id, $bs_store['zones'], true ) ); ?>> <?php echo esc_html( $bs_store_zone_name ); ?></label></th>
										<?php for ( $bs_store_i = 0; $bs_store_i < $bs_store_columns; $bs_store_i++ ) : ?>
											<td data-bs-store-range><input type="text" inputmode="decimal" class="small-text" name="fees[<?php echo esc_attr( (string) $bs_store_zone_id ); ?>][]" value="<?php echo esc_attr( $bs_store['fees'][ $bs_store_zone_id ][ $bs_store_i ] ?? '' ); ?>" aria-label="<?php /* translators: %s: zone name. */ echo esc_attr( sprintf( __( 'Price for %s', 'bs-store' ), $bs_store_zone_name ) ); ?>"></td>
										<?php endfor; ?>
									</tr>
								<?php endforeach; ?>
							</tbody>
						</table>
					</div>
					<p><button type="button" class="button" data-bs-store-range-add><?php esc_html_e( 'Add range', 'bs-store' ); ?></button></p>
				<?php elseif ( 'limits' === $bs_store_card_key ) : ?>
					<fieldset>
						<legend><strong><?php esc_html_e( 'Customer groups that may choose this carrier', 'bs-store' ); ?></strong></legend>
						<?php foreach ( $bs_store['group'] as $bs_store_group_id => $bs_store_group_name ) : ?>
							<label><input type="checkbox" name="groups[]" value="<?php echo esc_attr( (string) $bs_store_group_id ); ?>" <?php checked( in_array( (int) $bs_store_group_id, $bs_store['groups'], true ) ); ?>> <?php echo esc_html( $bs_store_group_name ); ?></label><br>
						<?php endforeach; ?>
					</fieldset>
				<?php endif; ?>
			</div>
		<?php endforeach; ?>

		<p><button type="submit" class="button button-primary"><?php esc_html_e( 'Save', 'bs-store' ); ?></button></p>
	</form>
</div>
