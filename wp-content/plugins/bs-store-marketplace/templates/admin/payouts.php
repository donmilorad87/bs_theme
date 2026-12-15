<?php
/**
 * Marketplace → Payouts: balances, the form to record a payout, the history.
 *
 * Expects $bs_store_mp_view: balances (seller, money, details), history (Payout[]), names, chosen, money (callable),
 * notice, flash, sellers (callable: id => seller page).
 *
 * @package BlazingSun\StoreMarketplace
 */

defined( 'ABSPATH' ) || exit;

$bs_store_mp_money = $bs_store_mp_view['money'];
?>
<div class="wrap bs-admin-page">
	<div class="bs-admin-header">
		<h1><?php esc_html_e( 'Payouts', 'bs-store-marketplace' ); ?></h1>
	</div>
	<hr class="wp-header-end">
	<?php if ( '' !== $bs_store_mp_view['flash'] ) : ?>
		<div class="bs-admin-notice bs-admin-notice--error" role="alert"><?php echo esc_html( $bs_store_mp_view['flash'] ); ?></div>
	<?php elseif ( null !== $bs_store_mp_view['notice'] ) : ?>
		<div class="bs-admin-notice bs-admin-notice--<?php echo esc_attr( $bs_store_mp_view['notice']['type'] ); ?>" role="status"><?php echo esc_html( $bs_store_mp_view['notice']['text'] ); ?></div>
	<?php endif; ?>

	<div class="bs-admin-section">
		<h2><?php esc_html_e( 'What sellers are owed', 'bs-store-marketplace' ); ?></h2>
		<p class="description"><?php esc_html_e( 'Customers pay the site; the site owes each seller their sales less the commission. Money becomes available once an order reaches the settle status and the waiting days are over (Marketplace → Settings). Send the money yourself (bank or PayPal), then record it below: nothing is transferred from here.', 'bs-store-marketplace' ); ?></p>
		<table class="widefat striped">
			<thead>
				<tr>
					<th scope="col"><?php esc_html_e( 'Seller', 'bs-store-marketplace' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Waiting', 'bs-store-marketplace' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Available', 'bs-store-marketplace' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Paid', 'bs-store-marketplace' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Pay to', 'bs-store-marketplace' ); ?></th>
				</tr>
			</thead>
			<tbody>
				<?php if ( array() === $bs_store_mp_view['balances'] ) : ?>
					<tr><td colspan="5"><?php esc_html_e( 'No seller has earned anything yet.', 'bs-store-marketplace' ); ?></td></tr>
				<?php endif; ?>
				<?php foreach ( $bs_store_mp_view['balances'] as $bs_store_mp_row ) : ?>
					<tr>
						<td><a href="<?php echo esc_url( ( $bs_store_mp_view['sellers'] )( $bs_store_mp_row['seller']->id() ) ); ?>"><?php echo esc_html( (string) $bs_store_mp_row['seller']->get( 'shop_name' ) ); ?></a></td>
						<td><?php echo esc_html( $bs_store_mp_row['money']['pending'] ); ?></td>
						<td><strong><?php echo esc_html( $bs_store_mp_row['money']['available'] ); ?></strong></td>
						<td><?php echo esc_html( $bs_store_mp_row['money']['paid'] ); ?></td>
						<td><?php echo nl2br( esc_html( $bs_store_mp_row['details'] ) ); ?></td>
					</tr>
				<?php endforeach; ?>
			</tbody>
		</table>
	</div>

	<div class="bs-admin-section">
		<h2><?php esc_html_e( 'Record a payout', 'bs-store-marketplace' ); ?></h2>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<input type="hidden" name="action" value="bs_store_mp_payout">
			<?php wp_nonce_field( 'bs_store_mp_payout' ); ?>
			<table class="form-table" role="presentation">
				<tr>
					<th scope="row"><label for="bs-mp-payout-seller"><?php esc_html_e( 'Seller', 'bs-store-marketplace' ); ?></label></th>
					<td>
						<select id="bs-mp-payout-seller" name="id_seller" required>
							<option value=""><?php esc_html_e( 'Choose a seller', 'bs-store-marketplace' ); ?></option>
							<?php foreach ( $bs_store_mp_view['names'] as $bs_store_mp_id => $bs_store_mp_name ) : ?>
								<option value="<?php echo esc_attr( (string) $bs_store_mp_id ); ?>" <?php selected( $bs_store_mp_view['chosen'], $bs_store_mp_id ); ?>><?php echo esc_html( $bs_store_mp_name ); ?></option>
							<?php endforeach; ?>
						</select>
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="bs-mp-payout-amount"><?php esc_html_e( 'Amount', 'bs-store-marketplace' ); ?></label></th>
					<td><input type="text" inputmode="decimal" id="bs-mp-payout-amount" name="amount" class="small-text" required><p class="description"><?php esc_html_e( 'Not more than the seller\'s available balance.', 'bs-store-marketplace' ); ?></p></td>
				</tr>
				<tr>
					<th scope="row"><label for="bs-mp-payout-date"><?php esc_html_e( 'Date paid', 'bs-store-marketplace' ); ?></label></th>
					<td><input type="date" id="bs-mp-payout-date" name="date" value="<?php echo esc_attr( wp_date( 'Y-m-d' ) ); ?>" required></td>
				</tr>
				<tr>
					<th scope="row"><label for="bs-mp-payout-reference"><?php esc_html_e( 'Reference', 'bs-store-marketplace' ); ?></label></th>
					<td><input type="text" id="bs-mp-payout-reference" name="reference" class="regular-text" maxlength="64"><p class="description"><?php esc_html_e( 'For example the bank transfer or PayPal transaction number.', 'bs-store-marketplace' ); ?></p></td>
				</tr>
				<tr>
					<th scope="row"><label for="bs-mp-payout-note"><?php esc_html_e( 'Note', 'bs-store-marketplace' ); ?></label></th>
					<td><input type="text" id="bs-mp-payout-note" name="note" class="large-text" maxlength="255"></td>
				</tr>
			</table>
			<p><button type="submit" class="button button-primary"><?php esc_html_e( 'Record the payout', 'bs-store-marketplace' ); ?></button></p>
		</form>
	</div>

	<div class="bs-admin-section">
		<h2><?php esc_html_e( 'Payouts recorded', 'bs-store-marketplace' ); ?></h2>
		<table class="widefat striped">
			<thead>
				<tr>
					<th scope="col"><?php esc_html_e( 'Date', 'bs-store-marketplace' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Seller', 'bs-store-marketplace' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Amount', 'bs-store-marketplace' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Reference', 'bs-store-marketplace' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Note', 'bs-store-marketplace' ); ?></th>
				</tr>
			</thead>
			<tbody>
				<?php if ( array() === $bs_store_mp_view['history'] ) : ?>
					<tr><td colspan="5"><?php esc_html_e( 'No payouts yet.', 'bs-store-marketplace' ); ?></td></tr>
				<?php endif; ?>
				<?php foreach ( $bs_store_mp_view['history'] as $bs_store_mp_payout ) : ?>
					<tr>
						<td><?php echo esc_html( (string) $bs_store_mp_payout->get( 'date_payout' ) ); ?></td>
						<td><?php echo esc_html( $bs_store_mp_view['names'][ (int) $bs_store_mp_payout->get( 'id_seller' ) ] ?? '' ); ?></td>
						<td><?php echo esc_html( $bs_store_mp_money( (float) $bs_store_mp_payout->get( 'amount' ) ) ); ?></td>
						<td><?php echo esc_html( (string) $bs_store_mp_payout->get( 'reference' ) ); ?></td>
						<td><?php echo esc_html( (string) $bs_store_mp_payout->get( 'note' ) ); ?></td>
					</tr>
				<?php endforeach; ?>
			</tbody>
		</table>
	</div>
</div>
