<?php
/**
 * Availability text ("In stock", "Out of stock", …).
 *
 * Override: copy to blazing-sun/bs-store/availability.php in your theme. $args: availability (state, text).
 *
 * @package BlazingSun\Store
 */

defined( 'ABSPATH' ) || exit;

$bs_store_state = (array) $args['availability'];
$bs_store_extra = 'last_items' === $bs_store_state['state'] ? __( 'Last items in stock!', 'bs-store' ) : '';
?>
<p class="bs-store-availability bs-store-availability--<?php echo esc_attr( $bs_store_state['state'] ); ?>" data-bs-store-availability<?php echo '' === $bs_store_state['text'] && '' === $bs_store_extra ? ' hidden' : ''; ?>>
	<?php echo esc_html( trim( $bs_store_state['text'] . ' ' . $bs_store_extra ) ); ?>
</p>
