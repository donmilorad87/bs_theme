<?php
/**
 * Page of one order: status, customer, payments, shipping, documents, addresses, products, discounts, totals,
 * refunds and messages. Every form posts to admin-post.php with the order's nonce (bs-store-order-<id>).
 *
 * Expects $bs_store from OrdersPage::order_data() plus notice.
 *
 * @package BlazingSun\Store
 */

use BlazingSun\Store\Admin\Pages\OrderAdmin;
use BlazingSun\Store\Admin\Pages\OrdersPage;
use BlazingSun\Store\Admin\Ui\Badge;
use BlazingSun\Store\Admin\Ui\EmptyState;
use BlazingSun\Store\Admin\Ui\Kpi;
use BlazingSun\Store\Admin\Ui\Toolbar;
use BlazingSun\Store\Controller\PdfController;
use BlazingSun\Store\Service\OrderPresenter;

defined( 'ABSPATH' ) || exit;

$bs_store_order    = $bs_store['order'];
$bs_store_id       = $bs_store_order->id();
$bs_store_currency = (int) $bs_store_order->get( 'id_currency' );
$bs_store_money    = static fn( float $amount ): string => OrderPresenter::money( $amount, $bs_store_currency );
$bs_store_form     = static function ( string $action ) use ( $bs_store_id ): void {
	printf( '<input type="hidden" name="action" value="%1$s"><input type="hidden" name="id_order" value="%2$d">', esc_attr( $action ), (int) $bs_store_id );
	wp_nonce_field( 'bs-store-order-' . $bs_store_id );
};
$bs_store_post     = admin_url( 'admin-post.php' );
$bs_store_current  = $bs_store['states'][ (int) $bs_store_order->get( 'current_state' ) ] ?? array(
	'name'  => '—',
	'color' => '',
);
?>
<div class="wrap bs-admin-page">
	<div class="bs-admin-header">
		<h1 class="bs-store-order-title">
			<?php
			/* translators: 1: order number, 2: order reference. */
			echo esc_html( sprintf( __( 'Order #%1$d — %2$s', 'bs-store' ), $bs_store_id, (string) $bs_store_order->get( 'reference' ) ) );
			echo ' ' . Badge::status( $bs_store_current['name'], $bs_store_current['color'] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in Badge.
			?>
		</h1>
		<div class="bs-admin-header__actions">
			<?php if ( (int) $bs_store_order->get( 'invoice_number' ) > 0 ) : ?>
				<?php echo Toolbar::button( __( 'Invoice PDF', 'bs-store' ), PdfController::url( 'invoice', $bs_store_id ), 'media-document' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in Toolbar. ?>
			<?php endif; ?>
			<?php if ( (int) $bs_store_order->get( 'delivery_number' ) > 0 ) : ?>
				<?php echo Toolbar::button( __( 'Delivery slip PDF', 'bs-store' ), PdfController::url( 'delivery_slip', $bs_store_id ), 'car' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in Toolbar. ?>
			<?php endif; ?>
			<?php echo Toolbar::button( __( 'Back to list', 'bs-store' ), OrderAdmin::url( OrdersPage::SLUG ), 'arrow-left-alt' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in Toolbar. ?>
			<span class="bs-store-pager">
				<?php
				foreach ( array(
					'previous' => array( __( 'Previous order', 'bs-store' ), 'arrow-left-alt2' ),
					'next'     => array( __( 'Next order', 'bs-store' ), 'arrow-right-alt2' ),
				) as $bs_store_way => $bs_store_pager ) :
					?>
					<?php if ( $bs_store['neighbours'][ $bs_store_way ] > 0 ) : ?>
						<a class="button" href="<?php echo esc_url( OrderAdmin::order_url( $bs_store['neighbours'][ $bs_store_way ] ) ); ?>" title="<?php echo esc_attr( $bs_store_pager[0] ); ?>"><span class="dashicons dashicons-<?php echo esc_attr( $bs_store_pager[1] ); ?>" aria-hidden="true"></span><span class="screen-reader-text"><?php echo esc_html( $bs_store_pager[0] ); ?></span></a>
					<?php else : ?>
						<span class="button" aria-disabled="true" title="<?php echo esc_attr( $bs_store_pager[0] ); ?>"><span class="dashicons dashicons-<?php echo esc_attr( $bs_store_pager[1] ); ?>" aria-hidden="true"></span></span>
					<?php endif; ?>
				<?php endforeach; ?>
			</span>
		</div>
	</div>
	<hr class="wp-header-end">
	<?php if ( null !== $bs_store['notice'] ) : ?>
		<div class="bs-admin-notice bs-admin-notice--<?php echo esc_attr( $bs_store['notice']['type'] ); ?>" role="status"><?php echo esc_html( $bs_store['notice']['text'] ); ?></div>
	<?php endif; ?>
	<?php
	$bs_store_kpis = Kpi::row(
		array(
			array(
				'label' => __( 'Date', 'bs-store' ),
				'value' => mysql2date( (string) get_option( 'date_format', 'Y-m-d' ), (string) $bs_store_order->get( 'date_add' ) ),
				'icon'  => 'calendar-alt',
				'tone'  => 'violet',
			),
			array(
				'label' => __( 'Total', 'bs-store' ),
				'value' => $bs_store_money( (float) $bs_store_order->get( 'total_paid_tax_incl' ) ),
				'icon'  => 'money-alt',
				'tone'  => 'green',
			),
			array(
				'label' => __( 'Messages', 'bs-store' ),
				'value' => (string) count( $bs_store['messages'] ),
				'icon'  => 'format-chat',
				'tone'  => 'red',
			),
			array(
				'label' => __( 'Products', 'bs-store' ),
				'value' => (string) count( $bs_store['lines'] ),
				'icon'  => 'products',
				'tone'  => 'blue',
			),
		)
	);
	echo $bs_store_kpis; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in Kpi.
	?>

	<div class="bs-store-order-grid">
		<div>
			<section class="bs-admin-section" aria-labelledby="bs-store-order-status">
				<h2 id="bs-store-order-status"><?php esc_html_e( 'Status', 'bs-store' ); ?></h2>
				<form method="post" action="<?php echo esc_url( $bs_store_post ); ?>" class="bs-store-fieldgrid">
					<?php $bs_store_form( 'bs_store_order_state' ); ?>
					<p><label for="bs-store-order-new-state"><?php esc_html_e( 'New status', 'bs-store' ); ?></label>
					<select id="bs-store-order-new-state" name="id_order_state">
						<?php foreach ( $bs_store['states'] as $bs_store_key => $bs_store_state ) : ?>
							<option value="<?php echo esc_attr( (string) $bs_store_key ); ?>" <?php selected( $bs_store_key, (int) $bs_store_order->get( 'current_state' ) ); ?>><?php echo esc_html( $bs_store_state['name'] ); ?></option>
						<?php endforeach; ?>
					</select></p>
					<p class="bs-store-fieldgrid__actions"><button type="submit" class="button button-primary"><?php esc_html_e( 'Change status', 'bs-store' ); ?></button></p>
				</form>
				<table class="widefat striped">
					<caption class="screen-reader-text"><?php esc_html_e( 'Status history', 'bs-store' ); ?></caption>
					<thead><tr><th scope="col"><?php esc_html_e( 'Status', 'bs-store' ); ?></th><th scope="col"><?php esc_html_e( 'Changed by', 'bs-store' ); ?></th><th scope="col"><?php esc_html_e( 'Date', 'bs-store' ); ?></th></tr></thead>
					<tbody>
						<?php foreach ( $bs_store['history'] as $bs_store_row ) : ?>
							<?php
							$bs_store_state = $bs_store['states'][ $bs_store_row['state'] ] ?? array(
								'name'  => '—',
								'color' => '',
							);
							?>
							<tr>
								<td><?php echo Badge::status( $bs_store_state['name'], $bs_store_state['color'] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in Badge. ?></td>
								<td><?php echo esc_html( '' !== $bs_store_row['who'] ? $bs_store_row['who'] : __( 'The store', 'bs-store' ) ); ?></td>
								<td><?php echo esc_html( $bs_store_row['date'] ); ?></td>
							</tr>
						<?php endforeach; ?>
					</tbody>
				</table>
			</section>

			<section class="bs-admin-section" aria-labelledby="bs-store-order-payment">
				<h2 id="bs-store-order-payment"><?php esc_html_e( 'Payment', 'bs-store' ); ?></h2>
				<p>
					<?php
					/* translators: 1: payment method, 2: amount still to pay. */
					echo esc_html( sprintf( __( 'Method: %1$s. Still to pay: %2$s.', 'bs-store' ), (string) $bs_store_order->get( 'payment' ), $bs_store_money( $bs_store['rest'] ) ) );
					?>
				</p>
				<table class="widefat striped">
					<thead><tr><th scope="col"><?php esc_html_e( 'Date', 'bs-store' ); ?></th><th scope="col"><?php esc_html_e( 'Method', 'bs-store' ); ?></th><th scope="col"><?php esc_html_e( 'Transaction ID', 'bs-store' ); ?></th><th scope="col"><?php esc_html_e( 'Amount', 'bs-store' ); ?></th></tr></thead>
					<tbody>
						<?php if ( array() === $bs_store['payments'] ) : ?>
							<tr><td colspan="4"><?php echo EmptyState::html( __( 'No payment recorded yet.', 'bs-store' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in EmptyState. ?></td></tr>
						<?php endif; ?>
						<?php foreach ( $bs_store['payments'] as $bs_store_payment ) : ?>
							<tr>
								<td><?php echo esc_html( (string) $bs_store_payment->get( 'date_add' ) ); ?></td>
								<td><?php echo esc_html( (string) $bs_store_payment->get( 'payment_method' ) ); ?></td>
								<td><?php echo esc_html( (string) $bs_store_payment->get( 'transaction_id' ) ); ?></td>
								<td><?php echo esc_html( $bs_store_money( (float) $bs_store_payment->get( 'amount' ) ) ); ?></td>
							</tr>
						<?php endforeach; ?>
					</tbody>
				</table>
				<form method="post" action="<?php echo esc_url( $bs_store_post ); ?>">
					<?php $bs_store_form( 'bs_store_order_payment' ); ?>
					<h3><?php esc_html_e( 'Add a payment', 'bs-store' ); ?></h3>
					<div class="bs-store-fieldgrid">
						<p><label for="bs-store-payment-method"><?php esc_html_e( 'Method', 'bs-store' ); ?></label>
						<input type="text" id="bs-store-payment-method" name="payment_method" value="<?php echo esc_attr( (string) $bs_store_order->get( 'payment' ) ); ?>" required></p>
						<p><label for="bs-store-payment-tx"><?php esc_html_e( 'Transaction ID', 'bs-store' ); ?></label>
						<input type="text" id="bs-store-payment-tx" name="transaction_id"></p>
						<p><label for="bs-store-payment-amount"><?php esc_html_e( 'Amount', 'bs-store' ); ?></label>
						<input type="text" inputmode="decimal" id="bs-store-payment-amount" name="amount" value="<?php echo esc_attr( (string) $bs_store['rest'] ); ?>" required aria-describedby="bs-store-payment-help"></p>
						<p class="bs-store-fieldgrid__actions"><button type="submit" class="button"><?php esc_html_e( 'Add', 'bs-store' ); ?></button></p>
					</div>
					<p class="description" id="bs-store-payment-help"><?php esc_html_e( 'A negative amount records money paid back to the customer.', 'bs-store' ); ?></p>
				</form>
			</section>
		</div>

		<div>
			<?php require __DIR__ . '/order-boxes.php'; ?>
		</div>
	</div>

	<?php require __DIR__ . '/order-products.php'; ?>
</div>
