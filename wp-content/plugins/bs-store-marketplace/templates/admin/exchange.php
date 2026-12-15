<?php
/**
 * Marketplace → Exchanges → one exchange: both sides, the money, the payment order, the history, the shop's actions.
 *
 * Expects $bs_store_mp_view: exchange, sides (a|b => shop, seller, item, address, shipped, tracking, received), state,
 * offer (history), money (callable), payer, order, cancel, complete, back, notice.
 *
 * @package BlazingSun\StoreMarketplace
 */

defined( 'ABSPATH' ) || exit;

$bs_store_mp_x     = $bs_store_mp_view['exchange'];
$bs_store_mp_money = $bs_store_mp_view['money'];
$bs_store_mp_date  = static fn( string $date ): string => preg_match( '/^[1-9]/', $date ) ? mysql2date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $date ) : '–';
$bs_store_mp_roles = array(
	'a' => __( 'Offered by', 'bs-store-marketplace' ),
	'b' => __( 'Asked of', 'bs-store-marketplace' ),
);
?>
<div class="wrap bs-admin-page">
	<div class="bs-admin-header">
		<?php /* translators: 1: exchange number, 2: status. */ ?>
		<h1><?php echo esc_html( sprintf( __( 'Exchange #%1$d: %2$s', 'bs-store-marketplace' ), $bs_store_mp_x->id(), $bs_store_mp_view['state'] ) ); ?></h1>
		<div class="bs-admin-header__actions">
			<a class="button" href="<?php echo esc_url( $bs_store_mp_view['back'] ); ?>"><?php esc_html_e( 'All exchanges', 'bs-store-marketplace' ); ?></a>
		</div>
	</div>
	<hr class="wp-header-end">
	<?php if ( null !== $bs_store_mp_view['notice'] ) : ?>
		<div class="bs-admin-notice bs-admin-notice--<?php echo esc_attr( $bs_store_mp_view['notice']['type'] ); ?>" role="status"><?php echo esc_html( $bs_store_mp_view['notice']['text'] ); ?></div>
	<?php endif; ?>

	<?php foreach ( $bs_store_mp_view['sides'] as $bs_store_mp_side => $bs_store_mp_s ) : ?>
		<div class="bs-admin-section">
			<h2><?php echo esc_html( $bs_store_mp_roles[ $bs_store_mp_side ] . ': ' . $bs_store_mp_s['shop'] ); ?></h2>
			<table class="form-table" role="presentation">
				<tr><th scope="row"><?php esc_html_e( 'Gives', 'bs-store-marketplace' ); ?></th><td><a href="<?php echo esc_url( $bs_store_mp_s['item']['url'] ); ?>"><?php echo esc_html( trim( $bs_store_mp_s['item']['name'] . ' ' . $bs_store_mp_s['item']['variant'] ) ); ?></a> (<?php echo esc_html( $bs_store_mp_s['item']['price_formatted'] ); ?>)</td></tr>
				<tr><th scope="row"><?php esc_html_e( 'Receives at', 'bs-store-marketplace' ); ?></th><td><?php echo esc_html( array() === $bs_store_mp_s['address'] ? '–' : implode( ', ', $bs_store_mp_s['address'] ) ); ?></td></tr>
				<tr><th scope="row"><?php esc_html_e( 'Sent', 'bs-store-marketplace' ); ?></th><td><?php echo esc_html( $bs_store_mp_date( $bs_store_mp_s['shipped'] ) . ( '' !== $bs_store_mp_s['tracking'] ? ' · ' . $bs_store_mp_s['tracking'] : '' ) ); ?></td></tr>
				<tr><th scope="row"><?php esc_html_e( 'Received the other item', 'bs-store-marketplace' ); ?></th><td><?php echo esc_html( $bs_store_mp_date( $bs_store_mp_s['received'] ) ); ?></td></tr>
			</table>
			<p><a href="<?php echo esc_url( $bs_store_mp_s['seller'] ); ?>"><?php esc_html_e( 'Seller', 'bs-store-marketplace' ); ?></a></p>
		</div>
	<?php endforeach; ?>

	<div class="bs-admin-section">
		<h2><?php esc_html_e( 'Money', 'bs-store-marketplace' ); ?></h2>
		<table class="form-table" role="presentation">
			<tr><th scope="row"><?php esc_html_e( 'Difference', 'bs-store-marketplace' ); ?></th><td><?php echo esc_html( '' === $bs_store_mp_view['payer'] ? __( 'No payment', 'bs-store-marketplace' ) : $bs_store_mp_view['payer'] . ': ' . $bs_store_mp_money( 'amount' ) ); ?></td></tr>
			<?php if ( '' !== $bs_store_mp_view['payer'] ) : ?>
				<tr><th scope="row"><?php esc_html_e( 'Commission', 'bs-store-marketplace' ); ?></th><td><?php echo esc_html( $bs_store_mp_money( 'commission' ) . ' (' . (float) $bs_store_mp_x->get( 'rate' ) . ' %)' ); ?></td></tr>
				<tr><th scope="row"><?php esc_html_e( 'Credited to the other seller', 'bs-store-marketplace' ); ?></th><td><?php echo esc_html( $bs_store_mp_money( 'earning' ) ); ?></td></tr>
				<tr><th scope="row"><?php esc_html_e( 'Paid', 'bs-store-marketplace' ); ?></th><td><?php echo esc_html( $bs_store_mp_date( (string) $bs_store_mp_x->get( 'date_paid' ) ) ); ?></td></tr>
				<tr><th scope="row"><?php esc_html_e( 'Payment order', 'bs-store-marketplace' ); ?></th><td>
				<?php
				if ( '' !== $bs_store_mp_view['order'] ) :
					?>
					<a href="<?php echo esc_url( $bs_store_mp_view['order'] ); ?>">#<?php echo esc_html( (string) $bs_store_mp_x->get( 'id_order' ) ); ?></a>
					<?php
else :
	?>
					–<?php endif; ?></td></tr>
			<?php endif; ?>
			<tr><th scope="row"><?php esc_html_e( 'Products held', 'bs-store-marketplace' ); ?></th><td><?php echo esc_html( 1 === (int) $bs_store_mp_x->get( 'reserved' ) ? __( 'Yes, one of each is taken off sale', 'bs-store-marketplace' ) : __( 'No', 'bs-store-marketplace' ) ); ?></td></tr>
			<tr><th scope="row"><?php esc_html_e( 'Runs out', 'bs-store-marketplace' ); ?></th><td><?php echo esc_html( $bs_store_mp_date( (string) $bs_store_mp_x->get( 'date_expires' ) ) ); ?></td></tr>
		</table>
	</div>

	<div class="bs-admin-section">
		<h2><?php esc_html_e( 'History', 'bs-store-marketplace' ); ?></h2>
		<table class="widefat striped">
			<thead><tr><th scope="col"><?php esc_html_e( 'When', 'bs-store-marketplace' ); ?></th><th scope="col"><?php esc_html_e( 'Who', 'bs-store-marketplace' ); ?></th><th scope="col"><?php esc_html_e( 'Step', 'bs-store-marketplace' ); ?></th><th scope="col"><?php esc_html_e( 'Offer', 'bs-store-marketplace' ); ?></th><th scope="col"><?php esc_html_e( 'Message', 'bs-store-marketplace' ); ?></th></tr></thead>
			<tbody>
				<?php foreach ( $bs_store_mp_view['offer'] as $bs_store_mp_step ) : ?>
					<tr><td><?php echo esc_html( $bs_store_mp_date( $bs_store_mp_step['date'] ) ); ?></td><td><?php echo esc_html( $bs_store_mp_step['who'] ); ?></td><td><?php echo esc_html( $bs_store_mp_step['step'] ); ?></td><td><?php echo esc_html( $bs_store_mp_step['offer'] ); ?></td><td><?php echo esc_html( $bs_store_mp_step['message'] ); ?></td></tr>
				<?php endforeach; ?>
			</tbody>
		</table>
	</div>

	<?php if ( $bs_store_mp_view['cancel'] || $bs_store_mp_view['complete'] ) : ?>
		<div class="bs-admin-section">
			<h2><?php esc_html_e( 'Resolve', 'bs-store-marketplace' ); ?></h2>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="bs_store_mp_exchange_admin">
				<input type="hidden" name="id" value="<?php echo esc_attr( (string) $bs_store_mp_x->id() ); ?>">
				<?php wp_nonce_field( 'bs_store_mp_exchange_' . $bs_store_mp_x->id() ); ?>
				<fieldset>
					<legend class="screen-reader-text"><?php esc_html_e( 'Action', 'bs-store-marketplace' ); ?></legend>
					<?php if ( $bs_store_mp_view['cancel'] ) : ?>
						<p><label><input type="radio" name="exchange_action" value="cancel" checked> <?php esc_html_e( 'Cancel the exchange: the held products go back on sale; a paid difference gets the Refunded status on its order (return the money the way that payment method is refunded)', 'bs-store-marketplace' ); ?></label></p>
					<?php endif; ?>
					<?php if ( $bs_store_mp_view['complete'] ) : ?>
						<p><label><input type="radio" name="exchange_action" value="complete" <?php checked( ! $bs_store_mp_view['cancel'] ); ?>> <?php esc_html_e( 'Mark completed: both items arrived; the difference less the commission is credited to the seller who is paid', 'bs-store-marketplace' ); ?></label></p>
					<?php endif; ?>
				</fieldset>
				<p>
					<label for="bs-mp-x-reason"><?php esc_html_e( 'Reason (emailed to both sellers)', 'bs-store-marketplace' ); ?></label><br>
					<textarea id="bs-mp-x-reason" name="reason" rows="3" class="large-text"></textarea>
				</p>
				<p><button type="submit" class="button button-primary"><?php esc_html_e( 'Apply', 'bs-store-marketplace' ); ?></button></p>
			</form>
		</div>
	<?php endif; ?>
</div>
