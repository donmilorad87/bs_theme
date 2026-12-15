<?php
/**
 * Blazing Sun Theme → Add-ons → BS Booking: the on/off switch.
 *
 * Expects $bs_store_booking: enabled, store_enabled, store_url, calendar_url, saved.
 *
 * @package BlazingSun\StoreBooking
 */

use BlazingSun\StoreBooking\Controller\AddonController;

defined( 'ABSPATH' ) || exit;
?>
<div class="wrap bs-admin-page">
	<div class="bs-admin-header">
		<h1><?php esc_html_e( 'BS Booking', 'bs-store-booking' ); ?></h1>
	</div>
	<hr class="wp-header-end">
	<?php if ( $bs_store_booking['saved'] ) : ?>
		<div class="bs-admin-notice bs-admin-notice--success" role="status"><?php esc_html_e( 'Saved.', 'bs-store-booking' ); ?></div>
	<?php endif; ?>
	<?php if ( ! $bs_store_booking['store_enabled'] ) : ?>
		<div class="bs-admin-notice bs-admin-notice--error" role="status">
			<?php esc_html_e( 'Booking works inside the store. Switch the store on first:', 'bs-store-booking' ); ?>
			<a href="<?php echo esc_url( $bs_store_booking['store_url'] ); ?>"><?php esc_html_e( 'BS Store', 'bs-store-booking' ); ?></a>
		</div>
	<?php endif; ?>

	<div class="bs-admin-section">
		<h2><?php esc_html_e( 'Booking', 'bs-store-booking' ); ?></h2>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<input type="hidden" name="action" value="bs_store_booking_enable">
			<?php wp_nonce_field( AddonController::PAGE ); ?>
			<p>
				<span class="bs-store-switch-row"><?php echo \BlazingSun\Store\Admin\SwitchField::html( 'bs-store-booking-enabled', 'enabled', (bool) $bs_store_booking['enabled'] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in SwitchField. ?><label for="bs-store-booking-enabled"><?php esc_html_e( 'Enable booking', 'bs-store-booking' ); ?></label></span>
			</p>
			<p class="description"><?php esc_html_e( 'Adds a Booking menu to the store: products sold as times (rooms, lessons, appointments), their calendar and settings. A product becomes bookable on the Booking tab of the product editor. Switching it off hides booking; no data is deleted.', 'bs-store-booking' ); ?></p>
			<p><button type="submit" class="button button-primary"><?php esc_html_e( 'Save', 'bs-store-booking' ); ?></button></p>
		</form>
		<?php if ( $bs_store_booking['enabled'] && $bs_store_booking['store_enabled'] ) : ?>
			<p><a class="button" href="<?php echo esc_url( $bs_store_booking['calendar_url'] ); ?>"><?php esc_html_e( 'Open the booking calendar', 'bs-store-booking' ); ?></a></p>
		<?php endif; ?>
	</div>
</div>
