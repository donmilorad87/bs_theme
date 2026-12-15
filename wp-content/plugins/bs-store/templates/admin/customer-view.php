<?php
/**
 * The page of one customer.
 *
 * Expects $bs_store: customer, notice, b2b, gender, groups, orders, states, colors, totals, carts, addresses, vouchers, threads.
 *
 * @package BlazingSun\Store
 */

use BlazingSun\Store\Admin\Pages\CartRulesPage;
use BlazingSun\Store\Admin\Pages\CustomerThreadsPage;
use BlazingSun\Store\Admin\Pages\CustomerViewPage;
use BlazingSun\Store\Admin\Pages\OrderAdmin;
use BlazingSun\Store\Service\OrderPresenter;

defined( 'ABSPATH' ) || exit;

$bs_store_customer = $bs_store['customer'];
$bs_store_yes_no   = static fn( $value ): string => 1 === (int) $value ? __( 'Yes', 'bs-store' ) : __( 'No', 'bs-store' );
$bs_store_details  = array(
	__( 'Title', 'bs-store' )                  => $bs_store['gender'],
	__( 'Email', 'bs-store' )                  => (string) $bs_store_customer->get( 'email' ),
	__( 'Birthday', 'bs-store' )               => (string) $bs_store_customer->get( 'birthday' ),
	__( 'Registered', 'bs-store' )             => (string) $bs_store_customer->get( 'date_add' ),
	__( 'Newsletter', 'bs-store' )             => $bs_store_yes_no( $bs_store_customer->get( 'newsletter' ) ),
	__( 'Accepts partner offers', 'bs-store' ) => $bs_store_yes_no( $bs_store_customer->get( 'optin' ) ),
	__( 'Enabled', 'bs-store' )                => $bs_store_yes_no( $bs_store_customer->get( 'active' ) ),
	__( 'Groups', 'bs-store' )                 => implode( ', ', $bs_store['groups'] ),
);
if ( $bs_store['b2b'] ) {
	$bs_store_details[ __( 'Company', 'bs-store' ) ]                     = (string) $bs_store_customer->get( 'company' );
	$bs_store_details[ __( 'Company registration number', 'bs-store' ) ] = (string) $bs_store_customer->get( 'siret' );
	$bs_store_details[ __( 'Allowed unpaid amount', 'bs-store' ) ]       = (string) $bs_store_customer->get( 'outstanding_allow_amount' );
}
?>
<div class="wrap bs-admin-page">
	<div class="bs-admin-header">
		<h1><?php echo esc_html( trim( $bs_store_customer->get( 'firstname' ) . ' ' . $bs_store_customer->get( 'lastname' ) ) ); ?></h1>
		<div class="bs-admin-header__actions">
			<a class="button" href="
			<?php
			echo esc_url(
				OrderAdmin::url(
					'bs-store-customers',
					array(
						'action' => 'edit',
						'id'     => $bs_store_customer->id(),
					)
				)
			);
			?>
			"><?php esc_html_e( 'Edit', 'bs-store' ); ?></a>
			<a class="button" href="<?php echo esc_url( OrderAdmin::url( 'bs-store-customers' ) ); ?>"><?php esc_html_e( 'Back to list', 'bs-store' ); ?></a>
		</div>
	</div>
	<hr class="wp-header-end">
	<?php if ( null !== $bs_store['notice'] ) : ?>
		<div class="bs-admin-notice bs-admin-notice--<?php echo esc_attr( $bs_store['notice']['type'] ); ?>" role="status"><?php echo esc_html( $bs_store['notice']['text'] ); ?></div>
	<?php endif; ?>

	<div class="bs-admin-section">
		<h2><?php esc_html_e( 'Personal data', 'bs-store' ); ?></h2>
		<table class="form-table" role="presentation">
			<?php foreach ( $bs_store_details as $bs_store_label => $bs_store_value ) : ?>
				<tr><th scope="row"><?php echo esc_html( $bs_store_label ); ?></th><td><?php echo esc_html( '' === $bs_store_value ? '—' : $bs_store_value ); ?></td></tr>
			<?php endforeach; ?>
		</table>
	</div>

	<div class="bs-admin-section">
		<h2><?php esc_html_e( 'Orders', 'bs-store' ); ?></h2>
		<p>
			<?php
			/* translators: 1: number of valid orders, 2: amount spent. */
			echo esc_html( sprintf( __( 'Valid orders: %1$d, for %2$s.', 'bs-store' ), $bs_store['totals']['valid_count'], $bs_store['totals']['valid_total'] ) );
			echo ' ';
			/* translators: 1: number of other orders, 2: their amount. */
			echo esc_html( sprintf( __( 'Other orders: %1$d, for %2$s.', 'bs-store' ), $bs_store['totals']['other_count'], $bs_store['totals']['other_total'] ) );
			?>
		</p>
		<table class="wp-list-table widefat fixed striped">
			<thead><tr>
				<th scope="col"><?php esc_html_e( 'Reference', 'bs-store' ); ?></th>
				<th scope="col"><?php esc_html_e( 'Date', 'bs-store' ); ?></th>
				<th scope="col"><?php esc_html_e( 'Payment', 'bs-store' ); ?></th>
				<th scope="col"><?php esc_html_e( 'Status', 'bs-store' ); ?></th>
				<th scope="col"><?php esc_html_e( 'Total', 'bs-store' ); ?></th>
			</tr></thead>
			<tbody>
				<?php if ( array() === $bs_store['orders'] ) : ?>
					<tr><td colspan="5"><?php esc_html_e( 'No orders yet.', 'bs-store' ); ?></td></tr>
				<?php endif; ?>
				<?php foreach ( $bs_store['orders'] as $bs_store_order ) : ?>
					<?php $bs_store_state = (int) $bs_store_order->get( 'current_state' ); ?>
					<tr>
						<td><a href="<?php echo esc_url( OrderAdmin::order_url( $bs_store_order->id() ) ); ?>"><?php echo esc_html( (string) $bs_store_order->get( 'reference' ) ); ?></a></td>
						<td><?php echo esc_html( (string) $bs_store_order->get( 'date_add' ) ); ?></td>
						<td><?php echo esc_html( (string) $bs_store_order->get( 'payment' ) ); ?></td>
						<td><span class="bs-store-status" style="border-left: 4px solid <?php echo esc_attr( (string) sanitize_hex_color( $bs_store['colors'][ $bs_store_state ] ?? '' ) ); ?>; padding-left: 6px;"><?php echo esc_html( $bs_store['states'][ $bs_store_state ] ?? '—' ); ?></span></td>
						<td><?php echo esc_html( OrderPresenter::money( (float) $bs_store_order->get( 'total_paid_tax_incl' ), (int) $bs_store_order->get( 'id_currency' ) ) ); ?></td>
					</tr>
				<?php endforeach; ?>
			</tbody>
		</table>
	</div>

	<div class="bs-admin-section">
		<h2><?php esc_html_e( 'Carts', 'bs-store' ); ?></h2>
		<?php if ( array() === $bs_store['carts'] ) : ?>
			<p><?php esc_html_e( 'No carts.', 'bs-store' ); ?></p>
		<?php else : ?>
			<ul>
				<?php foreach ( $bs_store['carts'] as $bs_store_cart ) : ?>
					<li><a href="<?php echo esc_url( OrderAdmin::url( 'bs-store-carts', array( 'id' => $bs_store_cart->id() ) ) ); ?>">
						<?php
						/* translators: 1: cart number, 2: date. */
						echo esc_html( sprintf( __( 'Cart #%1$d of %2$s', 'bs-store' ), $bs_store_cart->id(), (string) $bs_store_cart->get( 'date_upd' ) ) );
						?>
					</a></li>
				<?php endforeach; ?>
			</ul>
		<?php endif; ?>
	</div>

	<div class="bs-admin-section">
		<h2><?php esc_html_e( 'Addresses', 'bs-store' ); ?></h2>
		<?php if ( array() === $bs_store['addresses'] ) : ?>
			<p><?php esc_html_e( 'No addresses.', 'bs-store' ); ?></p>
		<?php endif; ?>
		<?php foreach ( $bs_store['addresses'] as $bs_store_address ) : ?>
			<p>
				<strong><?php echo esc_html( (string) $bs_store_address->get( 'alias' ) ); ?></strong>
				(<a href="
				<?php
				echo esc_url(
					OrderAdmin::url(
						'bs-store-addresses',
						array(
							'action' => 'edit',
							'id'     => $bs_store_address->id(),
						)
					)
				);
				?>
							"><?php esc_html_e( 'Edit', 'bs-store' ); ?></a>)<br>
				<?php echo esc_html( implode( ', ', OrderPresenter::address_lines( $bs_store_address ) ) ); ?>
			</p>
		<?php endforeach; ?>
	</div>

	<div class="bs-admin-section">
		<h2><?php esc_html_e( 'Vouchers', 'bs-store' ); ?></h2>
		<?php if ( array() === $bs_store['vouchers'] ) : ?>
			<p><?php esc_html_e( 'No vouchers for this customer only.', 'bs-store' ); ?></p>
		<?php else : ?>
			<ul>
				<?php foreach ( $bs_store['vouchers'] as $bs_store_voucher ) : ?>
					<li>
						<a href="
						<?php
						echo esc_url(
							CartRulesPage::url(
								array(
									'action' => 'edit',
									'id'     => $bs_store_voucher->id(),
								)
							)
						);
						?>
									"><?php echo esc_html( (string) $bs_store_voucher->get( 'name' ) ); ?></a>
						<?php echo esc_html( '' === (string) $bs_store_voucher->get( 'code' ) ? '' : '(' . $bs_store_voucher->get( 'code' ) . ')' ); ?>
						— <?php echo esc_html( 1 === (int) $bs_store_voucher->get( 'active' ) ? __( 'Enabled', 'bs-store' ) : __( 'Disabled', 'bs-store' ) ); ?>
					</li>
				<?php endforeach; ?>
			</ul>
		<?php endif; ?>
	</div>

	<div class="bs-admin-section">
		<h2><?php esc_html_e( 'Messages', 'bs-store' ); ?></h2>
		<?php if ( array() === $bs_store['threads'] ) : ?>
			<p><?php esc_html_e( 'No messages.', 'bs-store' ); ?></p>
		<?php else : ?>
			<ul>
				<?php foreach ( $bs_store['threads'] as $bs_store_thread ) : ?>
					<li><a href="<?php echo esc_url( OrderAdmin::url( CustomerThreadsPage::SLUG, array( 'id' => $bs_store_thread->id() ) ) ); ?>">
						<?php
						/* translators: 1: conversation number, 2: status, 3: date of the last change. */
						echo esc_html( sprintf( __( 'Conversation #%1$d (%2$s), %3$s', 'bs-store' ), $bs_store_thread->id(), CustomerThreadsPage::statuses()[ $bs_store_thread->get( 'status' ) ] ?? (string) $bs_store_thread->get( 'status' ), (string) $bs_store_thread->get( 'date_upd' ) ) );
						?>
					</a></li>
				<?php endforeach; ?>
			</ul>
		<?php endif; ?>
	</div>

	<div class="bs-admin-section">
		<h2><label for="bs-store-customer-note"><?php esc_html_e( 'Private note', 'bs-store' ); ?></label></h2>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<input type="hidden" name="action" value="bs_store_customer_note">
			<input type="hidden" name="id" value="<?php echo esc_attr( (string) $bs_store_customer->id() ); ?>">
			<?php wp_nonce_field( CustomerViewPage::SLUG . '-' . $bs_store_customer->id() ); ?>
			<textarea id="bs-store-customer-note" name="note" class="large-text" rows="4" aria-describedby="bs-store-customer-note-help"><?php echo esc_textarea( (string) $bs_store_customer->get( 'note' ) ); ?></textarea>
			<p class="description" id="bs-store-customer-note-help"><?php esc_html_e( 'Only shop staff see this.', 'bs-store' ); ?></p>
			<p><button type="submit" class="button"><?php esc_html_e( 'Save note', 'bs-store' ); ?></button></p>
		</form>
	</div>
</div>
