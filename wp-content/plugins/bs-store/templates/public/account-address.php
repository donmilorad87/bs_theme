<?php
/**
 * "My account" address form (new or edit). back=checkout returns to the checkout after saving.
 *
 * $args: see Service\AccountPages::view() (id_address, values, choices, b2b, phone_required, back, cancel, form).
 *
 * @package BlazingSun\Store
 */

defined( 'ABSPATH' ) || exit;

$bs_store_form = (array) $args['form'];
?>
<form method="post" class="bs-store-form" data-bs-store-form="account/address_save" novalidate>
	<?php
	bs_store_template_part(
		'form-hidden',
		array(
			'action'  => 'address_save',
			'form'    => $bs_store_form,
			'general' => array( 'address' ),
		)
	);
	?>
	<input type="hidden" name="id_address" value="<?php echo esc_attr( (string) $args['id_address'] ); ?>">
	<input type="hidden" name="back" value="<?php echo esc_attr( $args['back'] ); ?>">
	<?php
	bs_store_template_part(
		'address-fields',
		array(
			'prefix'         => '',
			'values'         => $args['values'],
			'errors'         => 'address_save' === $bs_store_form['action'] ? (array) $bs_store_form['errors'] : array(),
			'choices'        => $args['choices'],
			'b2b'            => $args['b2b'],
			'phone_required' => $args['phone_required'],
			'show_alias'     => true,
		)
	);
	?>
	<p class="bs-store-account__actions">
		<button type="submit" class="bs-store-button"><?php esc_html_e( 'Save the address', 'bs-store' ); ?></button>
		<a href="<?php echo esc_url( $args['cancel'] ); ?>"><?php esc_html_e( 'Cancel', 'bs-store' ); ?></a>
	</p>
</form>
