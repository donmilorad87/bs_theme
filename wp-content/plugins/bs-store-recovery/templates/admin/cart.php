<?php
/**
 * Abandoned carts → one cart: contact, products, timeline, messages, actions.
 *
 * Expects $bs_store_recovery: row, items, events, messages (LogRepository rows), customer (name, url, type) or null,
 * order (url or ''), link, statuses, steps, back, notice, money (fn).
 *
 * @package BlazingSun\StoreRecovery
 */

use BlazingSun\Store\Admin\Ui\Badge;
use BlazingSun\Store\Admin\Ui\Toolbar;

defined( 'ABSPATH' ) || exit;

$bs_store_recovery_row = $bs_store_recovery['row'];
$bs_store_recovery_st  = $bs_store_recovery['statuses'][ $bs_store_recovery_row['status'] ] ?? array( $bs_store_recovery_row['status'], '' );
$bs_store_recovery_why = array(
	'consent'        => __( 'no consent for this channel', 'bs-store-recovery' ),
	'no_address'     => __( 'no address for this channel', 'bs-store-recovery' ),
	'not_configured' => __( 'channel settings missing', 'bs-store-recovery' ),
);
$bs_store_recovery_ev  = array(
	'tracked'         => __( 'Cart started', 'bs-store-recovery' ),
	'contact'         => __( 'Contact saved', 'bs-store-recovery' ),
	'step'            => __( 'Checkout step reached', 'bs-store-recovery' ),
	'abandoned'       => __( 'Abandoned', 'bs-store-recovery' ),
	'returned'        => __( 'Visitor came back', 'bs-store-recovery' ),
	'reminder'        => __( 'Reminder sent', 'bs-store-recovery' ),
	'reminder_failed' => __( 'Reminder not delivered', 'bs-store-recovery' ),
	'clicked'         => __( 'Link clicked', 'bs-store-recovery' ),
	'merged'          => __( 'Products added to the visitor\'s current cart', 'bs-store-recovery' ),
	'recovered'       => __( 'Recovered: order placed', 'bs-store-recovery' ),
	'converted'       => __( 'Order placed', 'bs-store-recovery' ),
	'lost'            => __( 'Lost', 'bs-store-recovery' ),
);
?>
<div class="wrap bs-admin-page bs-store-notify">
	<div class="bs-admin-header">
		<h1>
			<?php
			/* translators: %d: store cart id. */
			echo esc_html( sprintf( __( 'Cart %d', 'bs-store-recovery' ), (int) $bs_store_recovery_row['id_cart'] ) );
			?>
			<?php echo Badge::status( $bs_store_recovery_st[0], $bs_store_recovery_st[1] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in Badge. ?>
		</h1>
		<div class="bs-admin-header__actions">
			<?php echo Toolbar::button( __( 'All carts', 'bs-store-recovery' ), $bs_store_recovery['back'], 'arrow-left-alt2' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in Toolbar. ?>
		</div>
	</div>
	<hr class="wp-header-end">
	<?php if ( null !== $bs_store_recovery['notice'] ) : ?>
		<div class="bs-admin-notice bs-admin-notice--<?php echo esc_attr( $bs_store_recovery['notice']['type'] ); ?>" role="status"><?php echo esc_html( $bs_store_recovery['notice']['text'] ); ?></div>
	<?php endif; ?>

	<div class="bs-store-notify__editor">
		<div>
			<div class="bs-admin-section">
				<h2><?php esc_html_e( 'Cart', 'bs-store-recovery' ); ?></h2>
				<table class="form-table" role="presentation">
					<tr><th scope="row"><?php esc_html_e( 'Customer', 'bs-store-recovery' ); ?></th><td>
						<?php if ( null !== $bs_store_recovery['customer'] ) : ?>
							<a href="<?php echo esc_url( $bs_store_recovery['customer']['url'] ); ?>"><?php echo esc_html( $bs_store_recovery['customer']['name'] ); ?></a> (<?php echo esc_html( $bs_store_recovery['customer']['type'] ); ?>)
						<?php else : ?>
							<?php esc_html_e( 'Visitor', 'bs-store-recovery' ); ?>
						<?php endif; ?>
					</td></tr>
					<tr><th scope="row"><?php esc_html_e( 'Email', 'bs-store-recovery' ); ?></th><td><?php echo esc_html( '' === $bs_store_recovery_row['email'] ? '—' : (string) $bs_store_recovery_row['email'] ); ?></td></tr>
					<tr><th scope="row"><?php esc_html_e( 'Mobile (SMS opt-in)', 'bs-store-recovery' ); ?></th><td><?php echo esc_html( '' === $bs_store_recovery_row['phone'] ? '—' : (string) $bs_store_recovery_row['phone'] ); ?></td></tr>
					<tr><th scope="row"><?php esc_html_e( 'Furthest step', 'bs-store-recovery' ); ?></th><td><?php echo esc_html( $bs_store_recovery['steps'][ $bs_store_recovery_row['step'] ] ?? (string) $bs_store_recovery_row['step'] ); ?></td></tr>
					<tr><th scope="row"><?php esc_html_e( 'Value', 'bs-store-recovery' ); ?></th><td><?php echo esc_html( (string) $bs_store_recovery_row['total_text'] ); ?></td></tr>
					<tr><th scope="row"><?php esc_html_e( 'Reminders sent', 'bs-store-recovery' ); ?></th><td><?php echo esc_html( (string) $bs_store_recovery_row['reminders'] ); ?></td></tr>
					<?php if ( '' !== $bs_store_recovery['order'] ) : ?>
						<tr><th scope="row"><?php esc_html_e( 'Order', 'bs-store-recovery' ); ?></th><td><a href="<?php echo esc_url( $bs_store_recovery['order'] ); ?>">#<?php echo esc_html( (string) $bs_store_recovery_row['id_order'] ); ?></a> · <?php echo esc_html( ( $bs_store_recovery['money'] )( (float) $bs_store_recovery_row['revenue'] ) ); ?></td></tr>
					<?php endif; ?>
				</table>
				<table class="wp-list-table widefat striped">
					<thead><tr><th scope="col"><?php esc_html_e( 'Product', 'bs-store-recovery' ); ?></th><th scope="col"><?php esc_html_e( 'Quantity', 'bs-store-recovery' ); ?></th><th scope="col"><?php esc_html_e( 'Total', 'bs-store-recovery' ); ?></th></tr></thead>
					<tbody>
						<?php foreach ( $bs_store_recovery['items'] as $bs_store_recovery_item ) : ?>
							<tr><td><?php echo esc_html( (string) ( $bs_store_recovery_item['name'] ?? '' ) ); ?></td><td><?php echo esc_html( (string) ( $bs_store_recovery_item['quantity'] ?? '' ) ); ?></td><td><?php echo esc_html( (string) ( $bs_store_recovery_item['total'] ?? '' ) ); ?></td></tr>
						<?php endforeach; ?>
					</tbody>
				</table>
			</div>

			<div class="bs-admin-section">
				<h2><?php esc_html_e( 'Actions', 'bs-store-recovery' ); ?></h2>
				<?php if ( 'abandoned' === $bs_store_recovery_row['status'] ) : ?>
					<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="bs-store-notify__inline">
						<input type="hidden" name="action" value="bs_store_recovery_send">
						<input type="hidden" name="id" value="<?php echo esc_attr( (string) $bs_store_recovery_row['id_recovery_cart'] ); ?>">
						<?php wp_nonce_field( 'bs_store_recovery_cart' ); ?>
						<button type="submit" class="button button-primary"><?php esc_html_e( 'Send next reminder now', 'bs-store-recovery' ); ?></button>
						<span class="description"><?php esc_html_e( 'Ignores the waiting time, quiet hours and the one-per-day limit; consent still applies.', 'bs-store-recovery' ); ?></span>
					</form>
				<?php endif; ?>
				<?php if ( in_array( $bs_store_recovery_row['status'], array( 'active', 'abandoned' ), true ) ) : ?>
					<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="bs-store-notify__inline">
						<input type="hidden" name="action" value="bs_store_recovery_lost">
						<input type="hidden" name="id" value="<?php echo esc_attr( (string) $bs_store_recovery_row['id_recovery_cart'] ); ?>">
						<?php wp_nonce_field( 'bs_store_recovery_cart' ); ?>
						<button type="submit" class="button" data-bs-store-confirm="<?php esc_attr_e( 'No more reminders for this cart?', 'bs-store-recovery' ); ?>"><?php esc_html_e( 'Mark as lost', 'bs-store-recovery' ); ?></button>
					</form>
				<?php endif; ?>
				<p>
					<label for="bs-store-recovery-link"><?php esc_html_e( 'Link that brings this cart back (to send by hand):', 'bs-store-recovery' ); ?></label>
					<input type="text" class="large-text code" id="bs-store-recovery-link" readonly value="<?php echo esc_attr( $bs_store_recovery['link'] ); ?>">
				</p>
			</div>
		</div>

		<div>
			<div class="bs-admin-section">
				<h2><?php esc_html_e( 'Timeline (UTC)', 'bs-store-recovery' ); ?></h2>
				<ol class="bs-store-notify__timeline">
					<?php foreach ( $bs_store_recovery['events'] as $bs_store_recovery_e ) : ?>
						<li>
							<time><?php echo esc_html( (string) $bs_store_recovery_e['date_add'] ); ?></time>
							<strong><?php echo esc_html( $bs_store_recovery_ev[ $bs_store_recovery_e['type'] ] ?? (string) $bs_store_recovery_e['type'] ); ?></strong>
							<?php
							$bs_store_recovery_bits = array_filter(
								array(
									(int) $bs_store_recovery_e['position'] > 0 ? sprintf( /* translators: %d: reminder step. */ __( 'step %d', 'bs-store-recovery' ), (int) $bs_store_recovery_e['position'] ) : '',
									(string) $bs_store_recovery_e['channel'],
									'step' === $bs_store_recovery_e['type'] ? ( $bs_store_recovery['steps'][ $bs_store_recovery_e['detail'] ] ?? (string) $bs_store_recovery_e['detail'] ) : (string) $bs_store_recovery_e['detail'],
									(int) $bs_store_recovery_e['id_cart_rule'] > 0 ? sprintf( /* translators: %d: voucher id. */ __( 'voucher #%d', 'bs-store-recovery' ), (int) $bs_store_recovery_e['id_cart_rule'] ) : '',
								)
							);
							?>
							<?php if ( array() !== $bs_store_recovery_bits ) : ?>
								<span><?php echo esc_html( implode( ' · ', $bs_store_recovery_bits ) ); ?></span>
							<?php endif; ?>
						</li>
					<?php endforeach; ?>
				</ol>
			</div>

			<div class="bs-admin-section">
				<h2><?php esc_html_e( 'Messages', 'bs-store-recovery' ); ?></h2>
				<?php if ( array() === $bs_store_recovery['messages'] ) : ?>
					<p><?php esc_html_e( 'No message sent for this cart yet.', 'bs-store-recovery' ); ?></p>
				<?php else : ?>
					<table class="wp-list-table widefat striped">
						<thead><tr><th scope="col"><?php esc_html_e( 'Date (UTC)', 'bs-store-recovery' ); ?></th><th scope="col"><?php esc_html_e( 'Channel', 'bs-store-recovery' ); ?></th><th scope="col"><?php esc_html_e( 'To', 'bs-store-recovery' ); ?></th><th scope="col"><?php esc_html_e( 'Status', 'bs-store-recovery' ); ?></th></tr></thead>
						<tbody>
							<?php foreach ( $bs_store_recovery['messages'] as $bs_store_recovery_m ) : ?>
								<tr>
									<td><?php echo esc_html( (string) $bs_store_recovery_m['date_add'] ); ?></td>
									<td><?php echo esc_html( (string) $bs_store_recovery_m['channel'] ); ?></td>
									<td><?php echo esc_html( (string) $bs_store_recovery_m['recipient'] ); ?></td>
									<td><?php echo esc_html( trim( $bs_store_recovery_m['status'] . ' ' . ( $bs_store_recovery_why[ (string) $bs_store_recovery_m['error'] ] ?? (string) $bs_store_recovery_m['error'] ) ) ); ?></td>
								</tr>
							<?php endforeach; ?>
						</tbody>
					</table>
				<?php endif; ?>
			</div>
		</div>
	</div>
</div>
