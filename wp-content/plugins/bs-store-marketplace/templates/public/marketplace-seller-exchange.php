<?php
/**
 * One exchange: both items, the offer, what the seller may do now, the other side's address once agreed, the history.
 *
 * Override: copy to blazing-sun/bs-store/marketplace-seller-exchange.php in your theme.
 * $args: see marketplace-seller.php, plus enabled, may_sell, states, exchange (ExchangeView::detail()).
 *
 * @package BlazingSun\StoreMarketplace
 */

use BlazingSun\StoreMarketplace\Controller\SellerFormsController;

defined( 'ABSPATH' ) || exit;

$bs_store_mp_x        = $args['exchange'];
$bs_store_mp_acts     = $bs_store_mp_x['actions'];
$bs_store_mp_errors   = (array) $args['form']['errors'];
$bs_store_mp_hidden   = static function ( string $action ) use ( $bs_store_mp_x ): void {
	echo '<input type="hidden" name="action" value="' . esc_attr( 'bs_store_mp_exchange_' . $action ) . '">';
	echo '<input type="hidden" name="id" value="' . esc_attr( (string) $bs_store_mp_x['id'] ) . '">';
	wp_nonce_field( SellerFormsController::NONCE );
};
$bs_store_mp_checkout = add_query_arg( 'id', $bs_store_mp_x['id'], bs_store_links()->page( 'seller/exchange/checkout' ) );
?>
<p><a href="<?php echo esc_url( bs_store_links()->page( 'seller/exchanges' ) ); ?>"><?php esc_html_e( 'Back to the exchanges', 'bs-store-marketplace' ); ?></a></p>
<h2>
	<?php
	/* translators: 1: exchange number, 2: status. */
	echo esc_html( sprintf( __( 'Exchange #%1$d: %2$s', 'bs-store-marketplace' ), $bs_store_mp_x['id'], $bs_store_mp_x['state_label'] ) );
	?>
</h2>
<?php bs_store_template_part( 'marketplace-exchange-items', $bs_store_mp_x ); ?>
<dl class="bs-mp-facts">
	<dt><?php esc_html_e( 'Difference', 'bs-store-marketplace' ); ?></dt><dd><strong><?php echo esc_html( $bs_store_mp_x['offer'] ); ?></strong></dd>
	<?php if ( '' !== $bs_store_mp_x['fee'] ) : ?>
		<dt><?php esc_html_e( 'Platform fee', 'bs-store-marketplace' ); ?></dt><dd><?php echo esc_html( $bs_store_mp_x['fee'] ); ?></dd>
		<dt><?php esc_html_e( 'Credited to your balance', 'bs-store-marketplace' ); ?></dt><dd><?php echo esc_html( $bs_store_mp_x['you_receive'] ); ?></dd>
	<?php endif; ?>
	<?php if ( '' !== $bs_store_mp_x['expires'] ) : ?>
		<dt><?php esc_html_e( 'Open until', 'bs-store-marketplace' ); ?></dt><dd><?php echo esc_html( mysql2date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $bs_store_mp_x['expires'] ) ); ?></dd>
	<?php endif; ?>
</dl>

<?php if ( isset( $bs_store_mp_errors['amount'] ) ) : ?>
	<p class="bs-store-notice bs-store-notice--bad" role="alert"><?php echo esc_html( $bs_store_mp_errors['amount'] ); ?></p>
<?php endif; ?>

<?php if ( array_intersect( array( 'accept', 'reject', 'withdraw' ), $bs_store_mp_acts ) ) : ?>
	<form method="post" class="bs-store-form bs-mp-form" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
		<?php $bs_store_mp_hidden( 'answer' ); ?>
		<?php
		bs_store_template_part(
			'field',
			array(
				'name'  => 'message',
				'id'    => 'bs-mp-answer-message',
				'label' => __( 'Message to the other seller (optional)', 'bs-store-marketplace' ),
				'type'  => 'textarea',
			)
		);
		?>
		<p class="bs-mp-actions">
			<?php if ( in_array( 'accept', $bs_store_mp_acts, true ) ) : ?>
				<button type="submit" class="bs-store-button" name="exchange_action" value="accept"><?php esc_html_e( 'Accept the exchange', 'bs-store-marketplace' ); ?></button>
			<?php endif; ?>
			<?php if ( in_array( 'reject', $bs_store_mp_acts, true ) ) : ?>
				<button type="submit" class="bs-store-button bs-store-button--secondary" name="exchange_action" value="reject"><?php esc_html_e( 'Refuse', 'bs-store-marketplace' ); ?></button>
			<?php endif; ?>
			<?php if ( in_array( 'withdraw', $bs_store_mp_acts, true ) ) : ?>
				<button type="submit" class="bs-store-button bs-store-button--secondary" name="exchange_action" value="withdraw"><?php esc_html_e( 'Withdraw the offer', 'bs-store-marketplace' ); ?></button>
			<?php endif; ?>
		</p>
		<?php if ( in_array( 'accept', $bs_store_mp_acts, true ) ) : ?>
			<p class="bs-store-field__help"><?php esc_html_e( 'Accepting holds both products: they are taken off sale until the exchange ends.', 'bs-store-marketplace' ); ?></p>
		<?php endif; ?>
	</form>
<?php endif; ?>

<?php if ( in_array( 'counter', $bs_store_mp_acts, true ) ) : ?>
	<form method="post" class="bs-store-form bs-mp-form" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
		<?php $bs_store_mp_hidden( 'answer' ); ?>
		<input type="hidden" name="exchange_action" value="counter">
		<fieldset class="bs-mp-form__group">
			<legend><?php esc_html_e( 'Make a counter-offer', 'bs-store-marketplace' ); ?></legend>
			<?php
			bs_store_template_part(
				'marketplace-exchange-offer-fields',
				array(
					'prefix' => 'bs-mp-counter',
					'payer'  => $bs_store_mp_x['payer'],
					'amount' => $bs_store_mp_x['amount'] > 0 ? (string) $bs_store_mp_x['amount'] : '',
				)
			);
			?>
			<p><button type="submit" class="bs-store-button"><?php esc_html_e( 'Send the counter-offer', 'bs-store-marketplace' ); ?></button></p>
		</fieldset>
	</form>
<?php endif; ?>

<?php if ( array_intersect( array( 'address', 'pay' ), $bs_store_mp_acts ) ) : ?>
	<p class="bs-mp-status">
		<?php echo esc_html( in_array( 'pay', $bs_store_mp_acts, true ) ? __( 'Next: choose where you want to receive the item and pay the difference.', 'bs-store-marketplace' ) : __( 'Next: choose where you want to receive the item.', 'bs-store-marketplace' ) ); ?>
		<a class="bs-store-button" href="<?php echo esc_url( $bs_store_mp_checkout ); ?>"><?php esc_html_e( 'Continue to the exchange checkout', 'bs-store-marketplace' ); ?></a>
	</p>
<?php elseif ( 'accepted' === $bs_store_mp_x['state'] ) : ?>
	<p class="bs-mp-status"><?php esc_html_e( 'Waiting for the other seller to give their address or pay the difference.', 'bs-store-marketplace' ); ?> <a href="<?php echo esc_url( $bs_store_mp_checkout ); ?>"><?php esc_html_e( 'See the exchange checkout', 'bs-store-marketplace' ); ?></a></p>
<?php endif; ?>

<?php if ( array() !== $bs_store_mp_x['their_address'] ) : ?>
	<div class="bs-mp-two">
		<section class="bs-mp-address" aria-labelledby="bs-mp-send-to">
			<h3 id="bs-mp-send-to"><?php esc_html_e( 'Send your item to', 'bs-store-marketplace' ); ?></h3>
			<address><?php echo wp_kses( implode( '<br>', array_map( 'esc_html', $bs_store_mp_x['their_address'] ) ), array( 'br' => array() ) ); ?></address>
			<?php if ( '' !== $bs_store_mp_x['my_shipped'] ) : ?>
				<?php /* translators: 1: date, 2: tracking number. */ ?>
				<p><?php echo esc_html( sprintf( __( 'Sent on %1$s. Tracking number: %2$s', 'bs-store-marketplace' ), mysql2date( get_option( 'date_format' ), $bs_store_mp_x['my_shipped'] ), '' !== $bs_store_mp_x['my_tracking'] ? $bs_store_mp_x['my_tracking'] : '–' ) ); ?></p>
			<?php endif; ?>
		</section>
		<section class="bs-mp-address" aria-labelledby="bs-mp-you-get">
			<h3 id="bs-mp-you-get"><?php esc_html_e( 'You receive at', 'bs-store-marketplace' ); ?></h3>
			<address><?php echo wp_kses( implode( '<br>', array_map( 'esc_html', $bs_store_mp_x['my_address'] ) ), array( 'br' => array() ) ); ?></address>
			<?php if ( '' !== $bs_store_mp_x['their_shipped'] ) : ?>
				<?php /* translators: 1: date, 2: tracking number. */ ?>
				<p><?php echo esc_html( sprintf( __( 'The other seller sent it on %1$s. Tracking number: %2$s', 'bs-store-marketplace' ), mysql2date( get_option( 'date_format' ), $bs_store_mp_x['their_shipped'] ), '' !== $bs_store_mp_x['their_tracking'] ? $bs_store_mp_x['their_tracking'] : '–' ) ); ?></p>
			<?php endif; ?>
		</section>
	</div>
<?php endif; ?>

<?php if ( in_array( 'ship', $bs_store_mp_acts, true ) ) : ?>
	<form method="post" class="bs-store-form bs-mp-form" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
		<?php $bs_store_mp_hidden( 'ship' ); ?>
		<?php
		bs_store_template_part(
			'field',
			array(
				'name'  => 'tracking',
				'id'    => 'bs-mp-exchange-tracking',
				'label' => __( 'Tracking number', 'bs-store-marketplace' ),
				'help'  => __( 'Optional. The other seller gets it by email.', 'bs-store-marketplace' ),
				'error' => (string) ( $bs_store_mp_errors['tracking'] ?? '' ),
			)
		);
		?>
		<p><button type="submit" class="bs-store-button"><?php esc_html_e( 'Mark my item as sent', 'bs-store-marketplace' ); ?></button></p>
	</form>
<?php endif; ?>

<?php if ( in_array( 'receive', $bs_store_mp_acts, true ) ) : ?>
	<form method="post" class="bs-store-form bs-mp-form" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
		<?php $bs_store_mp_hidden( 'receive' ); ?>
		<p><button type="submit" class="bs-store-button"><?php esc_html_e( 'I received the item', 'bs-store-marketplace' ); ?></button></p>
	</form>
<?php elseif ( 'agreed' === $bs_store_mp_x['state'] && '' !== $bs_store_mp_x['my_received'] ) : ?>
	<p class="bs-mp-status"><?php esc_html_e( 'You confirmed receipt. Waiting for the other seller to confirm theirs.', 'bs-store-marketplace' ); ?></p>
<?php endif; ?>

<h3><?php esc_html_e( 'History', 'bs-store-marketplace' ); ?></h3>
<ol class="bs-mp-list bs-mp-history">
	<?php foreach ( $bs_store_mp_x['history'] as $bs_store_mp_step ) : ?>
		<li>
			<strong><?php echo esc_html( $bs_store_mp_step['step'] ); ?></strong>
			<span><?php echo esc_html( $bs_store_mp_step['who'] ); ?> · <?php echo esc_html( mysql2date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $bs_store_mp_step['date'] ) ); ?></span>
			<?php if ( '' !== $bs_store_mp_step['offer'] ) : ?>
				<span><?php echo esc_html( $bs_store_mp_step['offer'] ); ?></span>
			<?php endif; ?>
			<?php if ( '' !== $bs_store_mp_step['message'] ) : ?>
				<q><?php echo esc_html( $bs_store_mp_step['message'] ); ?></q>
			<?php endif; ?>
		</li>
	<?php endforeach; ?>
</ol>
