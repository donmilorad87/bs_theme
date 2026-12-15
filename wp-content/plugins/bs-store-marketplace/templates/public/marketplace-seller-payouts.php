<?php
/**
 * Earnings and payouts of the seller.
 *
 * Override: copy to blazing-sun/bs-store/marketplace-seller-payouts.php in your theme.
 * $args: see marketplace-seller.php, plus balance, payouts (Payout[]).
 *
 * @package BlazingSun\StoreMarketplace
 */

defined( 'ABSPATH' ) || exit;

$bs_store_mp_money = $args['money'];
?>
<ul class="bs-mp-tiles">
	<li class="bs-mp-tile"><span class="bs-mp-tile__label"><?php esc_html_e( 'Earned in total', 'bs-store-marketplace' ); ?></span> <strong class="bs-mp-tile__value"><?php echo esc_html( $bs_store_mp_money( (float) $args['balance']['earned'] ) ); ?></strong></li>
	<li class="bs-mp-tile"><span class="bs-mp-tile__label"><?php esc_html_e( 'Waiting', 'bs-store-marketplace' ); ?></span> <strong class="bs-mp-tile__value"><?php echo esc_html( $bs_store_mp_money( (float) $args['balance']['pending'] ) ); ?></strong></li>
	<li class="bs-mp-tile"><span class="bs-mp-tile__label"><?php esc_html_e( 'Available', 'bs-store-marketplace' ); ?></span> <strong class="bs-mp-tile__value"><?php echo esc_html( $bs_store_mp_money( (float) $args['balance']['available'] ) ); ?></strong></li>
	<li class="bs-mp-tile"><span class="bs-mp-tile__label"><?php esc_html_e( 'Paid to you', 'bs-store-marketplace' ); ?></span> <strong class="bs-mp-tile__value"><?php echo esc_html( $bs_store_mp_money( (float) $args['balance']['paid'] ) ); ?></strong></li>
</ul>
<h2><?php esc_html_e( 'Payments to you', 'bs-store-marketplace' ); ?></h2>
<?php if ( array() === $args['payouts'] ) : ?>
	<p class="bs-store-empty"><?php esc_html_e( 'No payments yet.', 'bs-store-marketplace' ); ?></p>
<?php else : ?>
	<div class="bs-mp-scroll">
		<table class="bs-store-table bs-mp-table">
			<thead><tr><th scope="col"><?php esc_html_e( 'Date', 'bs-store-marketplace' ); ?></th><th scope="col"><?php esc_html_e( 'Amount', 'bs-store-marketplace' ); ?></th><th scope="col"><?php esc_html_e( 'Reference', 'bs-store-marketplace' ); ?></th></tr></thead>
			<tbody>
				<?php foreach ( $args['payouts'] as $bs_store_mp_payout ) : ?>
					<tr>
						<td><?php echo esc_html( mysql2date( get_option( 'date_format' ), (string) $bs_store_mp_payout->get( 'date_payout' ) ) ); ?></td>
						<td><?php echo esc_html( $bs_store_mp_money( (float) $bs_store_mp_payout->get( 'amount' ) ) ); ?></td>
						<td><?php echo esc_html( (string) $bs_store_mp_payout->get( 'reference' ) ); ?></td>
					</tr>
				<?php endforeach; ?>
			</tbody>
		</table>
	</div>
<?php endif; ?>
