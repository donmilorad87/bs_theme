<?php
/**
 * Booking form of a bookable product: date, start time and length instead of a quantity. Filled in the browser from
 * GET bs-store-front/v1/booking/<id>/availability; sent to POST bs-store-front/v1/booking/cart.
 *
 * Override: copy to blazing-sun/bs-store/booking-form.php in your theme. $args: id, show_price, can_buy.
 *
 * @package BlazingSun\StoreBooking
 */

defined( 'ABSPATH' ) || exit;

$bs_store_booking_id   = (int) $args['id'];
$bs_store_booking_base = 'bs-store-booking-' . $bs_store_booking_id;
$bs_store_booking_i18n = array(
	'loading'   => __( 'Loading free times…', 'bs-store-booking' ),
	'none'      => __( 'No free times in these days. Try later dates.', 'bs-store-booking' ),
	/* translators: %d: number of free start times on a date. */
	'times'     => __( '%d free', 'bs-store-booking' ),
	/* translators: %d: number of free dates found. */
	'found'     => __( 'Free times found on %d days.', 'bs-store-booking' ),
	'failed'    => __( 'The free times could not be loaded. Please try again.', 'bs-store-booking' ),
	'adding'    => __( 'Adding your booking to the cart…', 'bs-store-booking' ),
	'added'     => __( 'Your booking is in the cart.', 'bs-store-booking' ),
	/* translators: %d: minutes. */
	'minutes'   => __( '%d minutes', 'bs-store-booking' ),
	/* translators: 1: hours, 2: minutes. */
	'hours'     => __( '%1$d h %2$02d min', 'bs-store-booking' ),
	'chooseDay' => __( 'Choose a date first', 'bs-store-booking' ),
);
?>
<form class="bs-store-booking" method="post" action="#" data-bs-store-booking="<?php echo esc_attr( (string) $bs_store_booking_id ); ?>" novalidate>
	<fieldset class="bs-store-booking__fields">
		<legend class="bs-store-booking__legend"><?php esc_html_e( 'Book a time', 'bs-store-booking' ); ?></legend>
		<p class="bs-store-booking__field">
			<label for="<?php echo esc_attr( $bs_store_booking_base . '-date' ); ?>"><?php esc_html_e( 'Date', 'bs-store-booking' ); ?></label>
			<select id="<?php echo esc_attr( $bs_store_booking_base . '-date' ); ?>" data-bs-booking-date disabled></select>
		</p>
		<p class="bs-store-booking__field">
			<label for="<?php echo esc_attr( $bs_store_booking_base . '-time' ); ?>"><?php esc_html_e( 'Start time', 'bs-store-booking' ); ?></label>
			<select id="<?php echo esc_attr( $bs_store_booking_base . '-time' ); ?>" data-bs-booking-time disabled></select>
		</p>
		<p class="bs-store-booking__field">
			<label for="<?php echo esc_attr( $bs_store_booking_base . '-length' ); ?>"><?php esc_html_e( 'Length', 'bs-store-booking' ); ?></label>
			<select id="<?php echo esc_attr( $bs_store_booking_base . '-length' ); ?>" data-bs-booking-length disabled></select>
		</p>
	</fieldset>
	<p class="bs-store-booking__status" role="status" aria-live="polite" data-bs-booking-status><?php echo esc_html( $bs_store_booking_i18n['loading'] ); ?></p>
	<p class="bs-store-booking__actions">
		<button class="bs-store-button" type="submit" disabled data-bs-booking-submit><?php esc_html_e( 'Add to cart', 'bs-store-booking' ); ?></button>
		<button class="bs-store-button bs-store-button--secondary" type="button" data-bs-booking-later><?php esc_html_e( 'Later dates', 'bs-store-booking' ); ?></button>
	</p>
	<script type="application/json" data-bs-booking-i18n>
	<?php
	// JSON in a data block: the HEX flags turn < > & ' " into \u escapes, so it cannot close the script tag.
	echo wp_json_encode( $bs_store_booking_i18n, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- JSON data block, escaped by the HEX flags.
	?>
	</script>
</form>
