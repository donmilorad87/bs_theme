<?php
/**
 * Cart rule editor, Conditions tab. Included by cart-rule.php, which defines the variables used here.
 *
 * @package BlazingSun\Store
 */

use BlazingSun\Store\Admin\Pages\CartRulesPage;
use BlazingSun\Store\Admin\Pages\ProductFields;

defined( 'ABSPATH' ) || exit;

$bs_store_options    = $bs_store['options'];
$bs_store_conditions = $bs_store['conditions'];
$bs_store_customer   = ProductFields::id( 'id_customer' );
/**
 * Prints one chosen customer of the customer picker.
 *
 * @param array{id:int,name:string,reference:string} $customer Customer.
 */
$bs_store_customer_item = static function ( array $customer ): void {
	printf(
		'<li data-bs-store-picker-item><input type="hidden" name="id_customer[]" value="%1$s"><span data-bs-store-picker-label>%2$s</span> <button type="button" class="button-link button-link-delete" data-bs-store-picker-remove>%3$s</button></li>',
		esc_attr( 0 === $customer['id'] ? '' : (string) $customer['id'] ),
		esc_html( '' === $customer['reference'] ? $customer['name'] : $customer['name'] . ' (' . $customer['reference'] . ')' ),
		esc_html__( 'Remove', 'bs-store' )
	);
};
?>
<table class="form-table" role="presentation">
	<tr>
		<th scope="row"><label for="<?php echo esc_attr( $bs_store_customer ); ?>"><?php esc_html_e( 'Limit to a single customer', 'bs-store' ); ?></label></th>
		<td>
			<div <?php echo CartRulesPage::customer_picker_attributes(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped inside customer_picker_attributes(). ?>>
				<input type="search" class="regular-text" id="<?php echo esc_attr( $bs_store_customer ); ?>" autocomplete="off" role="combobox" aria-autocomplete="list" aria-expanded="false" aria-controls="<?php echo esc_attr( $bs_store_customer ); ?>-results" placeholder="<?php esc_attr_e( 'Type a name or e-mail address', 'bs-store' ); ?>" aria-describedby="<?php echo esc_attr( $bs_store_customer ); ?>-help" data-bs-store-picker-search>
				<ul class="bs-store-picker__results" id="<?php echo esc_attr( $bs_store_customer ); ?>-results" role="listbox" data-bs-store-picker-results hidden></ul>
				<ul class="bs-store-picker__chosen" data-bs-store-picker-chosen>
					<?php array_map( $bs_store_customer_item, $bs_store['labels']['customer'] ); ?>
				</ul>
				<template data-bs-store-picker-template>
					<?php
					$bs_store_customer_item(
						array(
							'id'        => 0,
							'name'      => '',
							'reference' => '',
						)
					);
					?>
				</template>
			</div>
			<p class="description" id="<?php echo esc_attr( $bs_store_customer ); ?>-help"><?php esc_html_e( 'Only this customer can use the rule. Leave empty for every customer.', 'bs-store' ); ?></p>
		</td>
	</tr>
	<?php
	$bs_store_datetime( __( 'Valid from', 'bs-store' ), 'date_from', $bs_store_values['date_from'] );
	$bs_store_datetime( __( 'Valid until', 'bs-store' ), 'date_to', $bs_store_values['date_to'] );
	?>
	<tr>
		<th scope="row"><label for="<?php echo esc_attr( ProductFields::id( 'minimum_amount' ) ); ?>"><?php esc_html_e( 'Minimum amount', 'bs-store' ); ?></label></th>
		<td>
			<input type="text" inputmode="decimal" class="small-text" id="<?php echo esc_attr( ProductFields::id( 'minimum_amount' ) ); ?>" name="minimum_amount" value="<?php echo esc_attr( (string) (float) $bs_store_values['minimum_amount'] ); ?>" aria-describedby="<?php echo esc_attr( ProductFields::id( 'minimum_amount' ) ); ?>-help">
			<label class="screen-reader-text" for="<?php echo esc_attr( ProductFields::id( 'minimum_amount_currency' ) ); ?>"><?php esc_html_e( 'Currency of the minimum amount', 'bs-store' ); ?></label>
			<select id="<?php echo esc_attr( ProductFields::id( 'minimum_amount_currency' ) ); ?>" name="minimum_amount_currency">
				<?php foreach ( $bs_store_options['currencies'] as $bs_store_value => $bs_store_label ) : ?>
					<option value="<?php echo esc_attr( (string) $bs_store_value ); ?>" <?php selected( (string) $bs_store_value, $bs_store_values['minimum_amount_currency'] ); ?>><?php echo esc_html( $bs_store_label ); ?></option>
				<?php endforeach; ?>
			</select>
			<label class="screen-reader-text" for="<?php echo esc_attr( ProductFields::id( 'minimum_amount_tax' ) ); ?>"><?php esc_html_e( 'Tax of the minimum amount', 'bs-store' ); ?></label>
			<select id="<?php echo esc_attr( ProductFields::id( 'minimum_amount_tax' ) ); ?>" name="minimum_amount_tax">
				<?php foreach ( $bs_store_yes_no as $bs_store_value => $bs_store_label ) : ?>
					<option value="<?php echo esc_attr( (string) $bs_store_value ); ?>" <?php selected( (string) $bs_store_value, $bs_store_values['minimum_amount_tax'] ); ?>><?php echo esc_html( $bs_store_label ); ?></option>
				<?php endforeach; ?>
			</select>
			<label class="screen-reader-text" for="<?php echo esc_attr( ProductFields::id( 'minimum_amount_shipping' ) ); ?>"><?php esc_html_e( 'Shipping in the minimum amount', 'bs-store' ); ?></label>
			<select id="<?php echo esc_attr( ProductFields::id( 'minimum_amount_shipping' ) ); ?>" name="minimum_amount_shipping">
				<option value="0" <?php selected( '0', $bs_store_values['minimum_amount_shipping'] ); ?>><?php esc_html_e( 'Shipping excluded', 'bs-store' ); ?></option>
				<option value="1" <?php selected( '1', $bs_store_values['minimum_amount_shipping'] ); ?>><?php esc_html_e( 'Shipping included', 'bs-store' ); ?></option>
			</select>
			<p class="description" id="<?php echo esc_attr( ProductFields::id( 'minimum_amount' ) ); ?>-help"><?php esc_html_e( 'The products in the cart must add up to at least this much. 0 for no minimum.', 'bs-store' ); ?></p>
		</td>
	</tr>
	<?php
	ProductFields::checkbox( __( 'Minimum on the selected products only', 'bs-store' ), 'minimum_amount_product_restriction', $bs_store_values['minimum_amount_product_restriction'], __( 'Only the products picked in the product selection below count towards the minimum amount (shipping never does then).', 'bs-store' ) );
	ProductFields::text( __( 'Total available', 'bs-store' ), 'quantity', $bs_store_values['quantity'], __( 'How many times the rule can be used in all, by all customers. Goes down by one with each order.', 'bs-store' ), 'small-text' );
	ProductFields::text( __( 'Total available for each customer', 'bs-store' ), 'quantity_per_user', $bs_store_values['quantity_per_user'], __( 'How many times one customer can use it.', 'bs-store' ), 'small-text' );
	$bs_store_multi( __( 'Countries', 'bs-store' ), 'countries', $bs_store_options['countries'], $bs_store_conditions['countries'], __( 'Only for deliveries to these countries. Choose none for every country.', 'bs-store' ) );
	$bs_store_multi( __( 'Carriers', 'bs-store' ), 'carriers', $bs_store_options['carriers'], $bs_store_conditions['carriers'], __( 'Only with these carriers. Choose none for every carrier.', 'bs-store' ) );
	$bs_store_multi( __( 'Customer groups', 'bs-store' ), 'groups', $bs_store_options['groups'], $bs_store_conditions['groups'], __( 'Only for customers in one of these groups. Choose none for everyone.', 'bs-store' ) );
	if ( array() !== $bs_store_options['shops'] ) {
		$bs_store_multi( __( 'Shops', 'bs-store' ), 'shops', $bs_store_options['shops'], $bs_store_conditions['shops'], __( 'Only in these shops. Choose none for every shop.', 'bs-store' ) );
	}
	ProductFields::checkbox( __( 'Limit combinations', 'bs-store' ), 'cart_rule_restriction', $bs_store_values['cart_rule_restriction'], __( 'Tick to allow this rule together only with the cart rules chosen below (and with rules that do not limit their combinations). Without it, it combines with every rule.', 'bs-store' ) );
	$bs_store_multi( __( 'Can be combined with', 'bs-store' ), 'combinable', $bs_store_options['cart_rules'], $bs_store_conditions['combinable'], __( 'Used only when "Limit combinations" is ticked.', 'bs-store' ) );
	?>
</table>

<h3><?php esc_html_e( 'Product selection', 'bs-store' ); ?></h3>
<p class="description"><?php esc_html_e( 'The cart must hold, for every group, at least the quantity given of products matching all of the group\'s choices. Without groups the rule works with any product. The products picked here are also the "selected products" the Actions tab can discount.', 'bs-store' ); ?></p>
<?php
foreach ( array_merge(
	$bs_store_conditions['product_groups'],
	array(
		array(
			'quantity' => 1,
			'rules'    => array(),
		),
	)
) as $bs_store_index => $bs_store_group ) :
	?>
	<?php
	$bs_store_prefix = 'product_groups[' . $bs_store_index . ']';
	$bs_store_chosen = array();
	foreach ( $bs_store_group['rules'] as $bs_store_rule ) {
		$bs_store_chosen[ $bs_store_rule['type'] ] = $bs_store_rule['values'];
	}
	?>
	<fieldset class="bs-admin-section">
		<legend><strong>
			<?php
			echo esc_html(
				array() === $bs_store_group['rules'] ? __( 'New product group', 'bs-store' ) : sprintf(
					/* translators: %d: number of the product group. */
					__( 'Product group %d', 'bs-store' ),
					$bs_store_index + 1
				)
			);
			?>
		</strong></legend>
		<table class="form-table" role="presentation">
			<?php
			ProductFields::text( __( 'Quantity needed', 'bs-store' ), $bs_store_prefix . '[quantity]', (string) $bs_store_group['quantity'], __( 'How many matching products the cart must hold.', 'bs-store' ), 'small-text' );
			ProductFields::picker( __( 'Products', 'bs-store' ), $bs_store_prefix . '[products]', $bs_store['labels']['group_products'][ $bs_store_index ] ?? array() );
			foreach ( $bs_store_options['product_types'] as $bs_store_type => $bs_store_choice ) {
				$bs_store_multi( $bs_store_choice['label'], $bs_store_prefix . '[' . $bs_store_type . ']', $bs_store_choice['options'], $bs_store_chosen[ $bs_store_type ] ?? array(), '' );
			}
			if ( array() !== $bs_store_group['rules'] ) {
				ProductFields::checkbox( __( 'Remove this group', 'bs-store' ), $bs_store_prefix . '[remove]', '0' );
			}
			?>
		</table>
	</fieldset>
<?php endforeach; ?>
