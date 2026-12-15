<?php
/**
 * Who pays the difference and how much, plus a message: the fields of an offer and of a counter-offer.
 *
 * Override: copy to blazing-sun/bs-store/marketplace-exchange-offer-fields.php in your theme.
 * $args: prefix (id prefix), payer (me | them | none), amount, error.
 *
 * @package BlazingSun\StoreMarketplace
 */

defined( 'ABSPATH' ) || exit;

$bs_store_mp_p    = (string) $args['prefix'];
$bs_store_mp_opts = array(
	'me'   => __( 'I pay the other seller', 'bs-store-marketplace' ),
	'them' => __( 'The other seller pays me', 'bs-store-marketplace' ),
	'none' => __( 'Nobody pays: an even swap', 'bs-store-marketplace' ),
);
$bs_store_mp_err  = (string) ( $args['error'] ?? '' );
?>
<fieldset class="bs-mp-radios">
	<legend><?php esc_html_e( 'Price difference', 'bs-store-marketplace' ); ?></legend>
	<?php foreach ( $bs_store_mp_opts as $bs_store_mp_value => $bs_store_mp_label ) : ?>
		<label><input type="radio" name="payer" value="<?php echo esc_attr( $bs_store_mp_value ); ?>" <?php checked( $bs_store_mp_value, (string) ( $args['payer'] ?? 'me' ) ); ?>> <?php echo esc_html( $bs_store_mp_label ); ?></label>
	<?php endforeach; ?>
</fieldset>
<?php
bs_store_template_part(
	'field',
	array(
		'name'  => 'amount',
		'id'    => $bs_store_mp_p . '-amount',
		'label' => __( 'Amount of the difference', 'bs-store-marketplace' ),
		'value' => (string) ( $args['amount'] ?? '' ),
		'help'  => __( 'In the shop currency, 0 or more. Paid through the shop when the exchange is accepted.', 'bs-store-marketplace' ),
		'error' => $bs_store_mp_err,
		'attrs' => array( 'inputmode' => 'decimal' ),
	)
);
bs_store_template_part(
	'field',
	array(
		'name'  => 'message',
		'id'    => $bs_store_mp_p . '-message',
		'label' => __( 'Message to the other seller (optional)', 'bs-store-marketplace' ),
		'type'  => 'textarea',
	)
);
