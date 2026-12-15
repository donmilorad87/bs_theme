<?php
/**
 * Checkout section: delivery method with prices and delays, gift wrapping and recyclable packaging when offered.
 *
 * $args: see Service\CheckoutPages::checkout().
 *
 * @package BlazingSun\Store
 */

defined( 'ABSPATH' ) || exit;

$bs_store_form    = (array) $args['form'];
$bs_store_errors  = 'shipping' === $bs_store_form['action'] ? (array) $bs_store_form['errors'] : array();
$bs_store_virtual = ! empty( $args['facts']['is_virtual'] );
?>
<h2 class="bs-store-section__title" id="bs-store-checkout-shipping-title"><?php esc_html_e( 'Delivery', 'bs-store' ); ?></h2>

<?php if ( ! $args['available']['shipping'] ) : ?>
	<p class="bs-store-empty"><?php esc_html_e( 'Please choose your addresses first.', 'bs-store' ); ?></p>
<?php else : ?>
	<form method="post" class="bs-store-form" data-bs-store-form="checkout/shipping" data-bs-store-autosave novalidate>
		<?php
		bs_store_template_part(
			'form-hidden',
			array(
				'action' => 'shipping',
				'form'   => $bs_store_form,
			)
		);
		?>
		<?php if ( $bs_store_virtual ) : ?>
			<p><?php esc_html_e( 'Nothing in your order needs to be delivered.', 'bs-store' ); ?></p>
		<?php else : ?>
			<fieldset class="bs-store-choice-list" aria-describedby="bs-store-carrier-error">
				<legend><?php esc_html_e( 'Choose a delivery method', 'bs-store' ); ?></legend>
				<?php if ( array() === $args['carriers'] ) : ?>
					<p><?php esc_html_e( 'No delivery method can deliver to this address. Please choose another address.', 'bs-store' ); ?></p>
				<?php endif; ?>
				<?php foreach ( $args['carriers'] as $bs_store_carrier ) : ?>
					<label class="bs-store-choice">
						<input type="radio" name="id_carrier" value="<?php echo esc_attr( (string) $bs_store_carrier['id_carrier'] ); ?>" <?php checked( ! empty( $bs_store_carrier['selected'] ) ); ?>>
						<span>
							<strong><?php echo esc_html( $bs_store_carrier['name'] ); ?></strong>
							<span><?php echo esc_html( $bs_store_carrier['price_formatted'] ); ?></span>
							<?php if ( '' !== $bs_store_carrier['delay'] ) : ?>
								<span class="bs-store-carrier__delay"><?php echo esc_html( $bs_store_carrier['delay'] ); ?></span>
							<?php endif; ?>
						</span>
					</label>
				<?php endforeach; ?>
				<p class="bs-store-field__error" id="bs-store-carrier-error" data-bs-store-error="id_carrier"<?php echo isset( $bs_store_errors['id_carrier'] ) ? '' : ' hidden'; ?>><?php echo esc_html( (string) ( $bs_store_errors['id_carrier'] ?? '' ) ); ?></p>
			</fieldset>
		<?php endif; ?>
		<?php if ( $args['recyclable']['offered'] ) : ?>
			<?php
			bs_store_template_part(
				'field',
				array(
					'name'    => 'recyclable',
					'id'      => 'bs-store-recyclable',
					'label'   => __( 'I would like recycled packaging', 'bs-store' ),
					'type'    => 'checkbox',
					'checked' => $args['recyclable']['checked'],
				)
			);
			?>
		<?php endif; ?>
		<?php if ( ! empty( $args['separate']['offered'] ) ) : ?>
			<?php
			bs_store_template_part(
				'field',
				array(
					'name'    => 'allow_seperated_package',
					'id'      => 'bs-store-separate',
					'label'   => __( 'Send the products in stock at once and the rest when it arrives', 'bs-store' ),
					'type'    => 'checkbox',
					'checked' => $args['separate']['checked'],
				)
			);
			?>
		<?php endif; ?>
		<?php if ( $args['gift']['offered'] ) : ?>
			<?php
			bs_store_template_part(
				'field',
				array(
					'name'    => 'gift',
					'id'      => 'bs-store-gift',
					'label'   => '' === $args['gift']['price'] ? __( 'Gift-wrap my order', 'bs-store' ) : sprintf(
						/* translators: %s: price of gift wrapping. */
						__( 'Gift-wrap my order (%s)', 'bs-store' ),
						$args['gift']['price']
					),
					'type'    => 'checkbox',
					'checked' => $args['gift']['checked'],
					'error'   => (string) ( $bs_store_errors['gift'] ?? '' ),
				)
			);
			bs_store_template_part(
				'field',
				array(
					'name'  => 'gift_message',
					'id'    => 'bs-store-gift-message',
					'label' => __( 'Message on the gift card', 'bs-store' ),
					'type'  => 'textarea',
					'value' => $args['gift']['message'],
					'attrs' => array( 'maxlength' => '255' ),
				)
			);
			?>
		<?php endif; ?>
		<button type="submit" class="bs-store-button"><?php echo esc_html( $args['one_page'] ? __( 'Save', 'bs-store' ) : __( 'Continue', 'bs-store' ) ); ?></button>
	</form>
<?php endif; ?>
