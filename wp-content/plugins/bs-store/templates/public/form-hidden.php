<?php
/**
 * Start of every checkout and account form: which form it is, the nonce for the plain post, and the box for errors
 * that belong to the whole form (the store script also puts there any error without a field of its own).
 *
 * $args: action, form (the refused form of this request), general (error keys shown here; default form).
 *
 * @package BlazingSun\Store
 */

defined( 'ABSPATH' ) || exit;

$bs_store_refused = (array) ( $args['form'] ?? array() );
$bs_store_general = array();
if ( ( $bs_store_refused['action'] ?? '' ) === $args['action'] ) {
	$bs_store_general = array_intersect_key( (array) $bs_store_refused['errors'], array_flip( array_merge( array( 'form' ), (array) ( $args['general'] ?? array() ) ) ) );
}
?>
<input type="hidden" name="bs_store_action" value="<?php echo esc_attr( (string) $args['action'] ); ?>">
<input type="hidden" name="_bs_store_nonce" value="<?php echo esc_attr( wp_create_nonce( 'bs_store_form' ) ); ?>">
<div class="bs-store-form__errors" role="alert" tabindex="-1" data-bs-store-form-errors<?php echo array() === $bs_store_general ? ' hidden' : ''; ?>>
	<?php foreach ( $bs_store_general as $bs_store_message ) : ?>
		<p><?php echo esc_html( (string) $bs_store_message ); ?></p>
	<?php endforeach; ?>
</div>
