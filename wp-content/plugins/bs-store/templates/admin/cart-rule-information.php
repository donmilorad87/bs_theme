<?php
/**
 * Cart rule editor, Information tab. Included by cart-rule.php, which defines the variables used here.
 *
 * @package BlazingSun\Store
 */

use BlazingSun\Store\Admin\Pages\ProductFields;

defined( 'ABSPATH' ) || exit;
?>
<table class="form-table" role="presentation">
	<?php
	ProductFields::text( __( 'Name', 'bs-store' ), 'name', $bs_store_values['name'], __( 'Customers see it in their cart and on their invoice.', 'bs-store' ) );
	?>
	<tr>
		<th scope="row"><label for="<?php echo esc_attr( ProductFields::id( 'description' ) ); ?>"><?php esc_html_e( 'Description', 'bs-store' ); ?></label></th>
		<td>
			<textarea class="large-text" rows="3" id="<?php echo esc_attr( ProductFields::id( 'description' ) ); ?>" name="description" aria-describedby="<?php echo esc_attr( ProductFields::id( 'description' ) ); ?>-help"><?php echo esc_textarea( $bs_store_values['description'] ); ?></textarea>
			<p class="description" id="<?php echo esc_attr( ProductFields::id( 'description' ) ); ?>-help"><?php esc_html_e( 'Only you see it.', 'bs-store' ); ?></p>
		</td>
	</tr>
	<tr>
		<th scope="row"><label for="<?php echo esc_attr( ProductFields::id( 'code' ) ); ?>"><?php esc_html_e( 'Code', 'bs-store' ); ?></label></th>
		<td>
			<span class="bs-store-addon">
				<input type="text" class="regular-text" id="<?php echo esc_attr( ProductFields::id( 'code' ) ); ?>" name="code" maxlength="254" value="<?php echo esc_attr( $bs_store_values['code'] ); ?>" aria-describedby="<?php echo esc_attr( ProductFields::id( 'code' ) ); ?>-help">
				<button type="button" class="button bs-store-tool" data-bs-store-generate-code="<?php echo esc_attr( ProductFields::id( 'code' ) ); ?>"><span class="dashicons dashicons-randomize" aria-hidden="true"></span><?php esc_html_e( 'Generate', 'bs-store' ); ?></button>
			</span>
			<p class="description" id="<?php echo esc_attr( ProductFields::id( 'code' ) ); ?>-help"><?php esc_html_e( 'The code customers type in their cart. Leave it empty to give the discount by itself to every cart that meets the conditions.', 'bs-store' ); ?></p>
		</td>
	</tr>
	<?php
	ProductFields::checkbox( __( 'Highlight', 'bs-store' ), 'highlight', $bs_store_values['highlight'], __( 'Suggest the voucher in the cart to customers who may use it, before they have typed its code.', 'bs-store' ) );
	ProductFields::checkbox( __( 'Partial use', 'bs-store' ), 'partial_use', $bs_store_values['partial_use'], __( 'When an order uses only part of a fixed amount, the customer gets a new voucher for the rest. Without it, the rest is lost.', 'bs-store' ) );
	ProductFields::text( __( 'Priority', 'bs-store' ), 'priority', $bs_store_values['priority'], __( 'Rules are applied from the lowest number to the highest. Between rules that cannot be combined, the lower number wins.', 'bs-store' ), 'small-text' );
	ProductFields::checkbox( __( 'Active', 'bs-store' ), 'active', $bs_store_values['active'] );
	?>
</table>
