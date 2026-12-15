<?php
/**
 * Checkout section: payment methods with their descriptions, terms of service, note to the shop, "Place order".
 *
 * $args: see Service\CheckoutPages::checkout().
 *
 * @package BlazingSun\Store
 */

defined( 'ABSPATH' ) || exit;

$bs_store_form   = (array) $args['form'];
$bs_store_errors = 'order' === $bs_store_form['action'] ? (array) $bs_store_form['errors'] : array();
$bs_store_typed  = 'order' === $bs_store_form['action'] ? (array) $bs_store_form['input'] : array();
$bs_store_chosen = is_scalar( $bs_store_typed['payment_method'] ?? null ) ? (string) $bs_store_typed['payment_method'] : (string) array_key_first( (array) $args['methods'] );
$bs_store_totals = (array) $args['summary']['totals'];
?>
<h2 class="bs-store-section__title" id="bs-store-checkout-payment-title"><?php esc_html_e( 'Payment', 'bs-store' ); ?></h2>

<?php if ( ! $args['available']['payment'] ) : ?>
	<p class="bs-store-empty"><?php esc_html_e( 'Please complete the steps above first.', 'bs-store' ); ?></p>
<?php elseif ( array() === $args['methods'] ) : ?>
	<p class="bs-store-notice bs-store-notice--bad"><?php esc_html_e( 'No payment method is available for this order. Please contact us.', 'bs-store' ); ?></p>
<?php else : ?>
	<form method="post" class="bs-store-form" data-bs-store-form="checkout/order" novalidate>
		<?php
		bs_store_template_part(
			'form-hidden',
			array(
				'action'  => 'order',
				'form'    => $bs_store_form,
				'general' => array( 'order' ),
			)
		);
		?>
		<fieldset class="bs-store-choice-list" aria-describedby="bs-store-payment-error">
			<legend><?php esc_html_e( 'How would you like to pay?', 'bs-store' ); ?></legend>
			<?php foreach ( $args['methods'] as $bs_store_id => $bs_store_method ) : ?>
				<label class="bs-store-choice">
					<input type="radio" name="payment_method" value="<?php echo esc_attr( (string) $bs_store_id ); ?>" <?php checked( $bs_store_chosen, (string) $bs_store_id ); ?>>
					<span>
						<strong><?php echo esc_html( $bs_store_method['title'] ); ?></strong>
						<span class="bs-store-choice__text"><?php echo esc_html( $bs_store_method['description'] ); ?></span>
					</span>
				</label>
			<?php endforeach; ?>
			<p class="bs-store-field__error" id="bs-store-payment-error" data-bs-store-error="payment_method"<?php echo isset( $bs_store_errors['payment_method'] ) ? '' : ' hidden'; ?>><?php echo esc_html( (string) ( $bs_store_errors['payment_method'] ?? '' ) ); ?></p>
		</fieldset>
		<?php
		bs_store_template_part(
			'field',
			array(
				'name'  => 'message',
				'id'    => 'bs-store-order-message',
				'label' => __( 'A note about your order (optional)', 'bs-store' ),
				'type'  => 'textarea',
				'value' => is_scalar( $bs_store_typed['message'] ?? null ) ? (string) $bs_store_typed['message'] : $args['note'],
				'attrs' => array( 'maxlength' => '255' ),
			)
		);
		?>
		<?php if ( $args['tos']['required'] ) : ?>
			<div class="bs-store-field bs-store-field--check">
				<input type="checkbox" name="tos" value="1" id="bs-store-tos" aria-describedby="bs-store-tos-error"<?php echo isset( $bs_store_errors['tos'] ) ? ' aria-invalid="true"' : ''; ?>>
				<label class="bs-store-field__label" for="bs-store-tos">
					<?php esc_html_e( 'I agree to the terms of service.', 'bs-store' ); ?>
				</label>
				<?php if ( '' !== $args['tos']['url'] ) : ?>
					<a href="<?php echo esc_url( $args['tos']['url'] ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Read the terms of service (opens in a new tab)', 'bs-store' ); ?></a>
				<?php endif; ?>
				<p class="bs-store-field__error" id="bs-store-tos-error" data-bs-store-error="tos"<?php echo isset( $bs_store_errors['tos'] ) ? '' : ' hidden'; ?>><?php echo esc_html( (string) ( $bs_store_errors['tos'] ?? '' ) ); ?></p>
			</div>
		<?php endif; ?>
		<p class="bs-store-checkout__total">
			<?php
			/* translators: %s: order total. */
			echo esc_html( sprintf( __( 'Total to pay: %s', 'bs-store' ), (string) $bs_store_totals['total_formatted'] ) );
			?>
		</p>
		<button type="submit" class="bs-store-button bs-store-button--large"><?php esc_html_e( 'Place order', 'bs-store' ); ?></button>
		<p class="bs-store-field__help"><?php esc_html_e( 'By placing the order you commit to paying for it.', 'bs-store' ); ?></p>
	</form>
<?php endif; ?>
