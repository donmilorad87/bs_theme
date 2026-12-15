<?php
/**
 * Cart rule editor, Actions tab. Included by cart-rule.php, which defines the variables used here.
 *
 * @package BlazingSun\Store
 */

use BlazingSun\Store\Admin\Pages\ProductFields;

defined( 'ABSPATH' ) || exit;

$bs_store_gift = (int) $bs_store_values['gift_product'] > 0 ? '1' : '0';
?>
<table class="form-table" role="presentation">
	<?php
	ProductFields::checkbox( __( 'Free shipping', 'bs-store' ), 'free_shipping', $bs_store_values['free_shipping'], __( 'The customer pays no shipping (only with the carriers chosen on the Conditions tab, when some are).', 'bs-store' ) );
	$bs_store_radios(
		__( 'Apply a discount', 'bs-store' ),
		'apply_discount',
		array(
			'percent' => __( 'Percentage (%)', 'bs-store' ),
			'amount'  => __( 'Amount', 'bs-store' ),
			'off'     => __( 'None', 'bs-store' ),
		),
		$bs_store_discount
	);
	ProductFields::text( __( 'Percentage', 'bs-store' ), 'reduction_percent', (string) (float) $bs_store_values['reduction_percent'], __( 'For "Percentage": 10 takes 10 % off.', 'bs-store' ), 'small-text' );
	?>
	<tr>
		<th scope="row"><label for="<?php echo esc_attr( ProductFields::id( 'reduction_amount' ) ); ?>"><?php esc_html_e( 'Amount', 'bs-store' ); ?></label></th>
		<td>
			<input type="text" inputmode="decimal" class="small-text" id="<?php echo esc_attr( ProductFields::id( 'reduction_amount' ) ); ?>" name="reduction_amount" value="<?php echo esc_attr( (string) (float) $bs_store_values['reduction_amount'] ); ?>" aria-describedby="<?php echo esc_attr( ProductFields::id( 'reduction_amount' ) ); ?>-help">
			<label class="screen-reader-text" for="<?php echo esc_attr( ProductFields::id( 'reduction_currency' ) ); ?>"><?php esc_html_e( 'Currency of the amount', 'bs-store' ); ?></label>
			<select id="<?php echo esc_attr( ProductFields::id( 'reduction_currency' ) ); ?>" name="reduction_currency">
				<?php foreach ( $bs_store['options']['currencies'] as $bs_store_value => $bs_store_label ) : ?>
					<option value="<?php echo esc_attr( (string) $bs_store_value ); ?>" <?php selected( (string) $bs_store_value, $bs_store_values['reduction_currency'] ); ?>><?php echo esc_html( $bs_store_label ); ?></option>
				<?php endforeach; ?>
			</select>
			<label class="screen-reader-text" for="<?php echo esc_attr( ProductFields::id( 'reduction_tax' ) ); ?>"><?php esc_html_e( 'Tax of the amount', 'bs-store' ); ?></label>
			<select id="<?php echo esc_attr( ProductFields::id( 'reduction_tax' ) ); ?>" name="reduction_tax">
				<?php foreach ( $bs_store_yes_no as $bs_store_value => $bs_store_label ) : ?>
					<option value="<?php echo esc_attr( (string) $bs_store_value ); ?>" <?php selected( (string) $bs_store_value, $bs_store_values['reduction_tax'] ); ?>><?php echo esc_html( $bs_store_label ); ?></option>
				<?php endforeach; ?>
			</select>
			<p class="description" id="<?php echo esc_attr( ProductFields::id( 'reduction_amount' ) ); ?>-help"><?php esc_html_e( 'For "Amount": never more than what it applies to.', 'bs-store' ); ?></p>
		</td>
	</tr>
	<tr>
		<th scope="row"><label for="<?php echo esc_attr( ProductFields::id( 'reduction_max' ) ); ?>"><?php esc_html_e( 'Maximum discount', 'bs-store' ); ?></label></th>
		<td>
			<input type="text" inputmode="decimal" class="small-text" id="<?php echo esc_attr( ProductFields::id( 'reduction_max' ) ); ?>" name="reduction_max" value="<?php echo esc_attr( (string) (float) $bs_store_values['reduction_max'] ); ?>" aria-describedby="<?php echo esc_attr( ProductFields::id( 'reduction_max' ) ); ?>-help">
			<label class="screen-reader-text" for="<?php echo esc_attr( ProductFields::id( 'reduction_max_currency' ) ); ?>"><?php esc_html_e( 'Currency of the maximum discount', 'bs-store' ); ?></label>
			<select id="<?php echo esc_attr( ProductFields::id( 'reduction_max_currency' ) ); ?>" name="reduction_max_currency">
				<?php foreach ( $bs_store['options']['currencies'] as $bs_store_value => $bs_store_label ) : ?>
					<option value="<?php echo esc_attr( (string) $bs_store_value ); ?>" <?php selected( (string) $bs_store_value, $bs_store_values['reduction_max_currency'] ); ?>><?php echo esc_html( $bs_store_label ); ?></option>
				<?php endforeach; ?>
			</select>
			<label class="screen-reader-text" for="<?php echo esc_attr( ProductFields::id( 'reduction_max_tax' ) ); ?>"><?php esc_html_e( 'Tax of the maximum discount', 'bs-store' ); ?></label>
			<select id="<?php echo esc_attr( ProductFields::id( 'reduction_max_tax' ) ); ?>" name="reduction_max_tax">
				<?php foreach ( $bs_store_yes_no as $bs_store_value => $bs_store_label ) : ?>
					<option value="<?php echo esc_attr( (string) $bs_store_value ); ?>" <?php selected( (string) $bs_store_value, $bs_store_values['reduction_max_tax'] ); ?>><?php echo esc_html( $bs_store_label ); ?></option>
				<?php endforeach; ?>
			</select>
			<p class="description" id="<?php echo esc_attr( ProductFields::id( 'reduction_max' ) ); ?>-help"><?php esc_html_e( 'The discount never takes off more than this. 0 for no maximum.', 'bs-store' ); ?></p>
		</td>
	</tr>
	<?php
	$bs_store_radios(
		__( 'Apply the discount to', 'bs-store' ),
		'apply_to',
		array(
			'order'    => __( 'The order (without shipping)', 'bs-store' ),
			'product'  => __( 'A specific product', 'bs-store' ),
			'cheapest' => __( 'The cheapest product of the product selection (percentage only)', 'bs-store' ),
			'selected' => __( 'The products of the product selection (percentage only)', 'bs-store' ),
		),
		$bs_store_apply_to
	);
	ProductFields::picker(
		__( 'Specific product', 'bs-store' ),
		'reduction_product',
		$bs_store['labels']['product'],
		array(
			'single' => true,
			'help'   => __( 'Used with "A specific product".', 'bs-store' ),
		)
	);
	ProductFields::checkbox( __( 'Send a free gift', 'bs-store' ), 'send_gift', $bs_store_gift, __( 'One unit of the product below is added to the cart for free while the rule is in it.', 'bs-store' ) );
	?>
</table>
<div data-bs-store-gift data-bs-store-gift-url="<?php echo esc_url( admin_url( 'admin-ajax.php?action=bs_store_cart_rule_combinations' ) ); ?>" data-bs-store-gift-nonce="<?php echo esc_attr( wp_create_nonce( \BlazingSun\Store\Admin\Pages\CartRulesPage::SEARCH_NONCE ) ); ?>">
	<table class="form-table" role="presentation">
		<?php ProductFields::picker( __( 'Gift product', 'bs-store' ), 'gift_product', $bs_store['labels']['gift'], array( 'single' => true ) ); ?>
		<tr>
			<th scope="row"><label for="<?php echo esc_attr( ProductFields::id( 'gift_product_attribute' ) ); ?>"><?php esc_html_e( 'Combination', 'bs-store' ); ?></label></th>
			<td>
				<select id="<?php echo esc_attr( ProductFields::id( 'gift_product_attribute' ) ); ?>" name="gift_product_attribute" data-bs-store-gift-combinations>
					<option value="0"><?php esc_html_e( 'None', 'bs-store' ); ?></option>
					<?php foreach ( $bs_store['labels']['combinations'] as $bs_store_value => $bs_store_label ) : ?>
						<option value="<?php echo esc_attr( (string) $bs_store_value ); ?>" <?php selected( (string) $bs_store_value, $bs_store_values['gift_product_attribute'] ); ?>><?php echo esc_html( $bs_store_label ); ?></option>
					<?php endforeach; ?>
				</select>
			</td>
		</tr>
	</table>
</div>
