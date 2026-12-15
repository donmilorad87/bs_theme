<?php
/**
 * "My bookings": upcoming and past bookings of the signed-in customer, with cancelling where the shop allows it.
 *
 * Override: copy to blazing-sun/bs-store/booking-account.php in your theme.
 * $args: title, signed_in, login_url, account_url, groups (upcoming, past: rows with id_order, reference, product,
 * when, status, order_url, cancelable), notice (cancelled | refused | failed | '').
 *
 * @package BlazingSun\StoreBooking
 */

use BlazingSun\StoreBooking\Controller\OrderController;

defined( 'ABSPATH' ) || exit;

$bs_store_booking_notices  = array(
	'cancelled' => array( 'ok', __( 'Your order is cancelled and its times are free again.', 'bs-store-booking' ) ),
	'refused'   => array( 'bad', __( 'This order can no longer be cancelled here. Please contact us.', 'bs-store-booking' ) ),
	'failed'    => array( 'bad', __( 'The order could not be cancelled. Please try again or contact us.', 'bs-store-booking' ) ),
);
$bs_store_booking_statuses = array(
	'confirmed' => __( 'Booked', 'bs-store-booking' ),
	'completed' => __( 'Done', 'bs-store-booking' ),
	'cancelled' => __( 'Cancelled', 'bs-store-booking' ),
	'held'      => __( 'In a cart', 'bs-store-booking' ),
);
$bs_store_booking_titles   = array(
	'upcoming' => __( 'Upcoming', 'bs-store-booking' ),
	'past'     => __( 'Past', 'bs-store-booking' ),
);
?>
<div class="bs-store-booking-account">
	<h1 class="bs-store-title" tabindex="-1"><?php echo esc_html( $args['title'] ); ?></h1>
	<?php if ( isset( $bs_store_booking_notices[ $args['notice'] ] ) ) : ?>
		<p class="bs-store-notice bs-store-notice--<?php echo esc_attr( $bs_store_booking_notices[ $args['notice'] ][0] ); ?>" role="status"><?php echo esc_html( $bs_store_booking_notices[ $args['notice'] ][1] ); ?></p>
	<?php endif; ?>
	<?php if ( ! $args['signed_in'] ) : ?>
		<p class="bs-store-empty"><?php esc_html_e( 'Please sign in to see your bookings.', 'bs-store-booking' ); ?> <a href="<?php echo esc_url( $args['login_url'] ); ?>"><?php esc_html_e( 'Sign in', 'bs-store-booking' ); ?></a></p>
	<?php else : ?>
		<p><a href="<?php echo esc_url( $args['account_url'] ); ?>"><?php esc_html_e( 'Back to my account', 'bs-store-booking' ); ?></a></p>
		<?php foreach ( $bs_store_booking_titles as $bs_store_booking_key => $bs_store_booking_heading ) : ?>
			<section class="bs-store-booking-account__group" aria-labelledby="bs-store-booking-<?php echo esc_attr( $bs_store_booking_key ); ?>">
				<h2 id="bs-store-booking-<?php echo esc_attr( $bs_store_booking_key ); ?>"><?php echo esc_html( $bs_store_booking_heading ); ?></h2>
				<?php if ( array() === $args['groups'][ $bs_store_booking_key ] ) : ?>
					<p class="bs-store-empty"><?php esc_html_e( 'No bookings.', 'bs-store-booking' ); ?></p>
				<?php else : ?>
					<ul class="bs-store-booking-account__list">
						<?php foreach ( $args['groups'][ $bs_store_booking_key ] as $bs_store_booking_row ) : ?>
							<li class="bs-store-booking-account__item">
								<strong><?php echo esc_html( $bs_store_booking_row['product'] ); ?></strong>
								<span><?php echo esc_html( $bs_store_booking_row['when'] ); ?></span>
								<span class="bs-store-booking-account__status"><?php echo esc_html( $bs_store_booking_statuses[ $bs_store_booking_row['status'] ] ?? $bs_store_booking_row['status'] ); ?></span>
								<?php /* translators: %s: order reference. */ ?>
								<a href="<?php echo esc_url( $bs_store_booking_row['order_url'] ); ?>"><?php echo esc_html( sprintf( __( 'Order %s', 'bs-store-booking' ), $bs_store_booking_row['reference'] ) ); ?></a>
								<?php if ( $bs_store_booking_row['cancelable'] ) : ?>
									<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
										<input type="hidden" name="action" value="bs_store_booking_cancel">
										<input type="hidden" name="id_order" value="<?php echo esc_attr( (string) $bs_store_booking_row['id_order'] ); ?>">
										<?php wp_nonce_field( OrderController::CANCEL_NONCE . $bs_store_booking_row['id_order'] ); ?>
										<?php /* translators: %s: order reference. */ ?>
										<button class="bs-store-button bs-store-button--secondary" type="submit"><?php echo esc_html( sprintf( __( 'Cancel order %s', 'bs-store-booking' ), $bs_store_booking_row['reference'] ) ); ?></button>
									</form>
								<?php endif; ?>
							</li>
						<?php endforeach; ?>
					</ul>
				<?php endif; ?>
			</section>
		<?php endforeach; ?>
	<?php endif; ?>
</div>
