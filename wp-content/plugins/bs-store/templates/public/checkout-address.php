<?php
/**
 * Checkout section: delivery and invoice addresses. A customer with saved addresses chooses among them (and adds or
 * changes them in "My account", which returns here); a guest or a customer without addresses fills in the form.
 *
 * $args: see Service\CheckoutPages::checkout().
 *
 * @package BlazingSun\Store
 */

defined( 'ABSPATH' ) || exit;

$bs_store_form   = (array) $args['form'];
$bs_store_errors = in_array( $bs_store_form['action'], array( 'address', 'addresses' ), true ) ? (array) $bs_store_form['errors'] : array();
$bs_store_saved  = (array) $args['saved_addresses'];
$bs_store_fields = array(
	'choices'        => $args['choices'],
	'b2b'            => $args['b2b'],
	'phone_required' => $args['phone_required'],
	'errors'         => $bs_store_errors,
);
?>
<h2 class="bs-store-section__title" id="bs-store-checkout-address-title"><?php esc_html_e( 'Addresses', 'bs-store' ); ?></h2>

<?php if ( ! $args['available']['address'] ) : ?>
	<p class="bs-store-empty"><?php esc_html_e( 'Please sign in or enter your details first.', 'bs-store' ); ?></p>
<?php elseif ( array() !== $bs_store_saved ) : ?>
	<form method="post" class="bs-store-form" data-bs-store-form="checkout/addresses" novalidate>
		<?php
		bs_store_template_part(
			'form-hidden',
			array(
				'action'  => 'addresses',
				'form'    => $bs_store_form,
				'general' => array( 'address' ),
			)
		);
		?>
		<fieldset class="bs-store-choice-list">
			<legend><?php esc_html_e( 'Deliver to', 'bs-store' ); ?></legend>
			<?php foreach ( $bs_store_saved as $bs_store_id => $bs_store_address ) : ?>
				<label class="bs-store-choice">
					<input type="radio" name="id_address_delivery" value="<?php echo esc_attr( (string) $bs_store_id ); ?>" <?php checked( (int) $args['id_delivery'], (int) $bs_store_id ); ?>>
					<span>
						<strong><?php echo esc_html( $bs_store_address['alias'] ); ?></strong>
						<span class="bs-store-choice__text"><?php echo esc_html( implode( ', ', $bs_store_address['lines'] ) ); ?></span>
						<a href="<?php echo esc_url( $bs_store_address['edit'] ); ?>"><?php esc_html_e( 'Change', 'bs-store' ); ?><span class="screen-reader-text"> <?php echo esc_html( $bs_store_address['alias'] ); ?></span></a>
					</span>
				</label>
			<?php endforeach; ?>
		</fieldset>
		<?php
		bs_store_template_part(
			'field',
			array(
				'name'    => 'same_address',
				'id'      => 'bs-store-same-address',
				'label'   => __( 'Use the same address for the invoice', 'bs-store' ),
				'type'    => 'checkbox',
				'checked' => $args['same_address'],
				'attrs'   => array( 'data-bs-store-same' => '' ),
			)
		);
		?>
		<fieldset class="bs-store-choice-list" data-bs-store-invoice>
			<legend><?php esc_html_e( 'Invoice address', 'bs-store' ); ?></legend>
			<?php foreach ( $bs_store_saved as $bs_store_id => $bs_store_address ) : ?>
				<label class="bs-store-choice">
					<input type="radio" name="id_address_invoice" value="<?php echo esc_attr( (string) $bs_store_id ); ?>" <?php checked( (int) ( $args['id_invoice'] > 0 ? $args['id_invoice'] : $args['id_delivery'] ), (int) $bs_store_id ); ?>>
					<span><strong><?php echo esc_html( $bs_store_address['alias'] ); ?></strong> <span class="bs-store-choice__text"><?php echo esc_html( implode( ', ', $bs_store_address['lines'] ) ); ?></span></span>
				</label>
			<?php endforeach; ?>
		</fieldset>
		<p><a href="<?php echo esc_url( $args['new_address'] ); ?>"><?php esc_html_e( 'Add a new address', 'bs-store' ); ?></a></p>
		<button type="submit" class="bs-store-button"><?php esc_html_e( 'Continue', 'bs-store' ); ?></button>
	</form>
<?php else : ?>
	<form method="post" class="bs-store-form" data-bs-store-form="checkout/address" novalidate>
		<?php
		bs_store_template_part(
			'form-hidden',
			array(
				'action'  => 'address',
				'form'    => $bs_store_form,
				'general' => array( 'address' ),
			)
		);
		?>
		<fieldset>
			<legend><?php esc_html_e( 'Delivery address', 'bs-store' ); ?></legend>
			<?php
			bs_store_template_part(
				'address-fields',
				$bs_store_fields + array(
					'prefix' => 'delivery',
					'values' => $args['delivery'],
				)
			);
			?>
		</fieldset>
		<?php
		bs_store_template_part(
			'field',
			array(
				'name'    => 'same_address',
				'id'      => 'bs-store-same-address',
				'label'   => __( 'Use the same address for the invoice', 'bs-store' ),
				'type'    => 'checkbox',
				'checked' => $args['same_address'],
				'attrs'   => array( 'data-bs-store-same' => '' ),
			)
		);
		?>
		<fieldset data-bs-store-invoice>
			<legend><?php esc_html_e( 'Invoice address', 'bs-store' ); ?></legend>
			<p class="bs-store-field__help"><?php esc_html_e( 'Only needed when the box above is not ticked.', 'bs-store' ); ?></p>
			<?php
			bs_store_template_part(
				'address-fields',
				$bs_store_fields + array(
					'prefix' => 'invoice',
					'values' => $args['invoice'],
				)
			);
			?>
		</fieldset>
		<button type="submit" class="bs-store-button"><?php esc_html_e( 'Save and continue', 'bs-store' ); ?></button>
	</form>
<?php endif; ?>
