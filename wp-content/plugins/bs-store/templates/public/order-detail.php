<?php
/**
 * One order: products, totals, addresses, delivery with tracking link, status history and messages.
 * Used by the order confirmation, the guest tracking page and "My account".
 *
 * $args: order (Service\OrderPresenter::present() plus history, messages, gift, custom = personalisation), heading_level (2 or 3).
 *
 * @package BlazingSun\Store
 */

defined( 'ABSPATH' ) || exit;

$bs_store_o = (array) $args['order'];
$bs_store_h = 3 === (int) ( $args['heading_level'] ?? 2 ) ? 'h3' : 'h2';
?>
<div class="bs-store-order">
	<dl class="bs-store-order__facts">
		<div><dt><?php esc_html_e( 'Order reference', 'bs-store' ); ?></dt><dd><?php echo esc_html( $bs_store_o['reference'] ); ?></dd></div>
		<div><dt><?php esc_html_e( 'Date', 'bs-store' ); ?></dt><dd><?php echo esc_html( $bs_store_o['date'] ); ?></dd></div>
		<div><dt><?php esc_html_e( 'Status', 'bs-store' ); ?></dt><dd><?php echo esc_html( $bs_store_o['state'] ); ?></dd></div>
		<div><dt><?php esc_html_e( 'Payment', 'bs-store' ); ?></dt><dd><?php echo esc_html( $bs_store_o['payment'] ); ?></dd></div>
		<?php if ( '' !== $bs_store_o['carrier'] ) : ?>
			<div><dt><?php esc_html_e( 'Delivery', 'bs-store' ); ?></dt><dd><?php echo esc_html( $bs_store_o['carrier'] ); ?></dd></div>
		<?php endif; ?>
		<?php if ( '' !== $bs_store_o['tracking_number'] ) : ?>
			<div>
				<dt><?php esc_html_e( 'Tracking number', 'bs-store' ); ?></dt>
				<dd>
					<?php if ( '' !== $bs_store_o['tracking_url'] ) : ?>
						<a href="<?php echo esc_url( $bs_store_o['tracking_url'] ); ?>" target="_blank" rel="noopener"><?php echo esc_html( $bs_store_o['tracking_number'] ); ?></a>
					<?php else : ?>
						<?php echo esc_html( $bs_store_o['tracking_number'] ); ?>
					<?php endif; ?>
				</dd>
			</div>
		<?php endif; ?>
	</dl>

	<table class="bs-store-table bs-store-summary">
		<caption><?php esc_html_e( 'Products', 'bs-store' ); ?></caption>
		<thead>
			<tr>
				<th scope="col"><?php esc_html_e( 'Product', 'bs-store' ); ?></th>
				<th scope="col"><?php esc_html_e( 'Quantity', 'bs-store' ); ?></th>
				<th scope="col"><?php esc_html_e( 'Price each', 'bs-store' ); ?></th>
				<th scope="col"><?php esc_html_e( 'Total', 'bs-store' ); ?></th>
			</tr>
		</thead>
		<tbody>
			<?php foreach ( $bs_store_o['lines'] as $bs_store_line ) : ?>
				<tr>
					<td><?php echo esc_html( $bs_store_line['name'] ); ?></td>
					<td><?php echo esc_html( $bs_store_line['quantity'] ); ?></td>
					<td><?php echo esc_html( $bs_store_line['unit'] ); ?></td>
					<td><?php echo esc_html( $bs_store_line['total'] ); ?></td>
				</tr>
			<?php endforeach; ?>
		</tbody>
	</table>
	<?php if ( array() !== (array) ( $bs_store_o['custom'] ?? array() ) ) : ?>
		<<?php echo esc_html( $bs_store_h ); ?>><?php esc_html_e( 'Personalisation', 'bs-store' ); ?></<?php echo esc_html( $bs_store_h ); ?>>
		<ul class="bs-store-order__custom">
			<?php foreach ( $bs_store_o['custom'] as $bs_store_custom ) : ?>
				<li><?php echo esc_html( $bs_store_custom['product'] . ' — ' . $bs_store_custom['name'] . ': ' . $bs_store_custom['value'] ); ?></li>
			<?php endforeach; ?>
		</ul>
	<?php endif; ?>
	<dl class="bs-store-totals">
		<?php foreach ( $bs_store_o['totals'] as $bs_store_label => $bs_store_amount ) : ?>
			<div><dt><?php echo esc_html( (string) $bs_store_label ); ?></dt><dd><?php echo esc_html( (string) $bs_store_amount ); ?></dd></div>
		<?php endforeach; ?>
	</dl>

	<div class="bs-store-order__addresses">
		<div>
			<<?php echo esc_html( $bs_store_h ); ?>><?php esc_html_e( 'Delivery address', 'bs-store' ); ?></<?php echo esc_html( $bs_store_h ); ?>>
			<address><?php echo wp_kses( implode( '<br>', array_map( 'esc_html', $bs_store_o['delivery_address'] ) ), array( 'br' => array() ) ); ?></address>
		</div>
		<div>
			<<?php echo esc_html( $bs_store_h ); ?>><?php esc_html_e( 'Invoice address', 'bs-store' ); ?></<?php echo esc_html( $bs_store_h ); ?>>
			<address><?php echo wp_kses( implode( '<br>', array_map( 'esc_html', $bs_store_o['invoice_address'] ) ), array( 'br' => array() ) ); ?></address>
		</div>
	</div>

	<?php if ( null !== ( $bs_store_o['gift'] ?? null ) ) : ?>
		<p><?php esc_html_e( 'Gift-wrapped.', 'bs-store' ); ?> <?php echo esc_html( (string) $bs_store_o['gift'] ); ?></p>
	<?php endif; ?>

	<?php if ( ! empty( $bs_store_o['history'] ) ) : ?>
		<<?php echo esc_html( $bs_store_h ); ?>><?php esc_html_e( 'Status history', 'bs-store' ); ?></<?php echo esc_html( $bs_store_h ); ?>>
		<ol class="bs-store-order__history">
			<?php foreach ( $bs_store_o['history'] as $bs_store_row ) : ?>
				<li><span><?php echo esc_html( $bs_store_row['date'] ); ?></span> <?php echo esc_html( $bs_store_row['state'] ); ?></li>
			<?php endforeach; ?>
		</ol>
	<?php endif; ?>

	<?php if ( ! empty( $bs_store_o['messages'] ) ) : ?>
		<<?php echo esc_html( $bs_store_h ); ?>><?php esc_html_e( 'Messages', 'bs-store' ); ?></<?php echo esc_html( $bs_store_h ); ?>>
		<ul class="bs-store-order__messages">
			<?php foreach ( $bs_store_o['messages'] as $bs_store_message ) : ?>
				<li class="<?php echo $bs_store_message['id_employee'] > 0 ? 'is-shop' : 'is-customer'; ?>">
					<strong><?php echo esc_html( $bs_store_message['id_employee'] > 0 ? __( 'The shop', 'bs-store' ) : __( 'You', 'bs-store' ) ); ?></strong>
					<span class="bs-store-order__date"><?php echo esc_html( mysql2date( (string) get_option( 'date_format', 'Y-m-d' ), $bs_store_message['date_add'] ) ); ?></span>
					<p><?php echo nl2br( esc_html( $bs_store_message['message'] ) ); ?></p>
				</li>
			<?php endforeach; ?>
		</ul>
	<?php endif; ?>
</div>
