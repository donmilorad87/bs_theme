<?php
/**
 * Exchange checkout: both items, the shipping rule, the delivery address of this seller, and — for the side who pays
 * the difference — the store's payment methods. When nothing is to be paid it only confirms the address.
 *
 * Override: copy to blazing-sun/bs-store/marketplace-seller-exchange-checkout.php in your theme.
 * $args: see marketplace-seller.php, plus exchange (ExchangeCheckout::data(): ExchangeView::detail() plus addresses,
 * methods, shipping_rule, add_address).
 *
 * @package BlazingSun\StoreMarketplace
 */

use BlazingSun\StoreMarketplace\Controller\SellerFormsController;

defined( 'ABSPATH' ) || exit;

$bs_store_mp_x      = $args['exchange'];
$bs_store_mp_errors = (array) $args['form']['errors'];
$bs_store_mp_pay    = in_array( 'pay', $bs_store_mp_x['actions'], true );
$bs_store_mp_addr   = in_array( 'address', $bs_store_mp_x['actions'], true );
$bs_store_mp_lines  = static fn( array $lines ): string => wp_kses( implode( '<br>', array_map( 'esc_html', $lines ) ), array( 'br' => array() ) );
?>
<p><a href="<?php echo esc_url( $bs_store_mp_x['url'] ); ?>"><?php esc_html_e( 'Back to the exchange', 'bs-store-marketplace' ); ?></a></p>
<?php /* translators: %d: exchange number. */ ?>
<h2><?php echo esc_html( sprintf( __( 'Exchange #%d', 'bs-store-marketplace' ), $bs_store_mp_x['id'] ) ); ?></h2>
<?php bs_store_template_part( 'marketplace-exchange-items', $bs_store_mp_x ); ?>
<dl class="bs-mp-facts">
	<dt><?php esc_html_e( 'Difference', 'bs-store-marketplace' ); ?></dt><dd><strong><?php echo esc_html( $bs_store_mp_x['offer'] ); ?></strong></dd>
	<?php if ( '' !== $bs_store_mp_x['fee'] ) : ?>
		<dt><?php esc_html_e( 'Platform fee', 'bs-store-marketplace' ); ?></dt><dd><?php echo esc_html( $bs_store_mp_x['fee'] ); ?></dd>
		<dt><?php esc_html_e( 'Credited to your balance when the exchange is completed', 'bs-store-marketplace' ); ?></dt><dd><?php echo esc_html( $bs_store_mp_x['you_receive'] ); ?></dd>
	<?php endif; ?>
	<dt><?php esc_html_e( 'Shipping', 'bs-store-marketplace' ); ?></dt><dd><?php echo esc_html( $bs_store_mp_x['shipping_rule'] ); ?></dd>
	<?php if ( $bs_store_mp_x['needs_payment'] ) : ?>
		<dt><?php esc_html_e( 'Payment', 'bs-store-marketplace' ); ?></dt>
		<dd><?php echo esc_html( $bs_store_mp_x['paid'] ? __( 'Paid', 'bs-store-marketplace' ) : ( $bs_store_mp_x['id_order'] > 0 ? __( 'Order placed, waiting for the payment to arrive', 'bs-store-marketplace' ) : __( 'Not paid yet', 'bs-store-marketplace' ) ) ); ?></dd>
	<?php endif; ?>
</dl>

<?php if ( 'accepted' !== $bs_store_mp_x['state'] ) : ?>
	<p class="bs-mp-status"><?php echo esc_html( $bs_store_mp_x['state_label'] ); ?></p>
<?php elseif ( array() === $bs_store_mp_x['addresses'] ) : ?>
	<p class="bs-store-empty"><?php esc_html_e( 'Add an address to your account first: the other seller sends your item there.', 'bs-store-marketplace' ); ?> <a href="<?php echo esc_url( $bs_store_mp_x['add_address'] ); ?>"><?php esc_html_e( 'Add an address', 'bs-store-marketplace' ); ?></a></p>
<?php elseif ( $bs_store_mp_pay || $bs_store_mp_addr ) : ?>
	<form method="post" class="bs-store-form bs-mp-form" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
		<input type="hidden" name="action" value="<?php echo esc_attr( $bs_store_mp_pay ? 'bs_store_mp_exchange_pay' : 'bs_store_mp_exchange_address' ); ?>">
		<input type="hidden" name="id" value="<?php echo esc_attr( (string) $bs_store_mp_x['id'] ); ?>">
		<?php wp_nonce_field( SellerFormsController::NONCE ); ?>
		<fieldset class="bs-mp-form__group bs-mp-radios">
			<legend><?php esc_html_e( 'Where do you want to receive the item?', 'bs-store-marketplace' ); ?></legend>
			<?php if ( isset( $bs_store_mp_errors['id_address'] ) ) : ?>
				<p class="bs-store-field__error" role="alert"><?php echo esc_html( $bs_store_mp_errors['id_address'] ); ?></p>
			<?php endif; ?>
			<?php foreach ( $bs_store_mp_x['addresses'] as $bs_store_mp_id => $bs_store_mp_lines_of ) : ?>
				<label class="bs-mp-choice"><input type="radio" name="id_address" value="<?php echo esc_attr( (string) $bs_store_mp_id ); ?>" <?php checked( $bs_store_mp_id, $bs_store_mp_x['my_address_id'] > 0 ? $bs_store_mp_x['my_address_id'] : array_key_first( $bs_store_mp_x['addresses'] ) ); ?>> <span><?php echo $bs_store_mp_lines( $bs_store_mp_lines_of ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped line by line, only <br> joins them. ?></span></label>
			<?php endforeach; ?>
			<p class="bs-store-field__help"><a href="<?php echo esc_url( $bs_store_mp_x['add_address'] ); ?>"><?php esc_html_e( 'Add another address', 'bs-store-marketplace' ); ?></a></p>
		</fieldset>
		<?php if ( $bs_store_mp_pay ) : ?>
			<fieldset class="bs-mp-form__group bs-mp-radios">
				<legend><?php esc_html_e( 'Payment method', 'bs-store-marketplace' ); ?></legend>
				<?php if ( isset( $bs_store_mp_errors['payment_method'] ) ) : ?>
					<p class="bs-store-field__error" role="alert"><?php echo esc_html( $bs_store_mp_errors['payment_method'] ); ?></p>
				<?php endif; ?>
				<?php if ( array() === $bs_store_mp_x['methods'] ) : ?>
					<p class="bs-store-empty"><?php esc_html_e( 'No payment method can be used for this payment. Please contact us.', 'bs-store-marketplace' ); ?></p>
				<?php endif; ?>
				<?php foreach ( $bs_store_mp_x['methods'] as $bs_store_mp_id => $bs_store_mp_method ) : ?>
					<label class="bs-mp-choice"><input type="radio" name="payment_method" value="<?php echo esc_attr( $bs_store_mp_id ); ?>" <?php checked( $bs_store_mp_id, array_key_first( $bs_store_mp_x['methods'] ) ); ?>> <span><strong><?php echo esc_html( $bs_store_mp_method['title'] ); ?></strong><br><?php echo esc_html( $bs_store_mp_method['description'] ); ?></span></label>
				<?php endforeach; ?>
			</fieldset>
			<?php /* translators: %s: amount with currency. */ ?>
			<p><button type="submit" class="bs-store-button bs-store-button--large"<?php disabled( array() === $bs_store_mp_x['methods'] ); ?>><?php echo esc_html( sprintf( __( 'Pay %s', 'bs-store-marketplace' ), $bs_store_mp_x['amount_formatted'] ) ); ?></button></p>
		<?php else : ?>
			<p><button type="submit" class="bs-store-button"><?php esc_html_e( 'Confirm my address', 'bs-store-marketplace' ); ?></button></p>
		<?php endif; ?>
	</form>
<?php endif; ?>
<?php if ( 'accepted' === $bs_store_mp_x['state'] && ! $bs_store_mp_pay && $bs_store_mp_x['my_address_id'] > 0 ) : ?>
	<p class="bs-mp-status" role="status"><?php esc_html_e( 'Your address is saved. The exchange is agreed as soon as the other seller has given theirs and the difference, if any, is paid.', 'bs-store-marketplace' ); ?></p>
<?php endif; ?>
