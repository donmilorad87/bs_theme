<?php
/**
 * Marketplace → Exchanges: the list, filtered by state and seller.
 *
 * Expects $bs_store_mp_view: rows (Exchange[]), total, paged, state, seller, states, sellers (id => shop name),
 * url (callable), notice.
 *
 * @package BlazingSun\StoreMarketplace
 */

use BlazingSun\StoreMarketplace\Exchange\ExchangeCatalog;
use BlazingSun\StoreMarketplace\Exchange\ExchangeRules;
use BlazingSun\StoreMarketplace\Exchange\ExchangeView;

defined( 'ABSPATH' ) || exit;

$bs_store_mp_url = $bs_store_mp_view['url'];
?>
<div class="wrap bs-admin-page">
	<div class="bs-admin-header">
		<h1><?php esc_html_e( 'Exchanges', 'bs-store-marketplace' ); ?></h1>
	</div>
	<hr class="wp-header-end">
	<?php if ( null !== $bs_store_mp_view['notice'] ) : ?>
		<div class="bs-admin-notice bs-admin-notice--<?php echo esc_attr( $bs_store_mp_view['notice']['type'] ); ?>" role="status"><?php echo esc_html( $bs_store_mp_view['notice']['text'] ); ?></div>
	<?php endif; ?>
	<form method="get" action="<?php echo esc_url( admin_url( 'admin.php' ) ); ?>" class="bs-admin-section">
		<input type="hidden" name="page" value="bs-store-mp-exchanges">
		<label for="bs-mp-x-state"><?php esc_html_e( 'Status', 'bs-store-marketplace' ); ?></label>
		<select id="bs-mp-x-state" name="state">
			<option value=""><?php esc_html_e( 'All', 'bs-store-marketplace' ); ?></option>
			<?php foreach ( $bs_store_mp_view['states'] as $bs_store_mp_key => $bs_store_mp_label ) : ?>
				<option value="<?php echo esc_attr( $bs_store_mp_key ); ?>" <?php selected( $bs_store_mp_key, $bs_store_mp_view['state'] ); ?>><?php echo esc_html( $bs_store_mp_label ); ?></option>
			<?php endforeach; ?>
		</select>
		<label for="bs-mp-x-seller"><?php esc_html_e( 'Seller', 'bs-store-marketplace' ); ?></label>
		<select id="bs-mp-x-seller" name="seller">
			<option value="0"><?php esc_html_e( 'All', 'bs-store-marketplace' ); ?></option>
			<?php foreach ( $bs_store_mp_view['sellers'] as $bs_store_mp_key => $bs_store_mp_label ) : ?>
				<option value="<?php echo esc_attr( (string) $bs_store_mp_key ); ?>" <?php selected( $bs_store_mp_key, $bs_store_mp_view['seller'] ); ?>><?php echo esc_html( $bs_store_mp_label ); ?></option>
			<?php endforeach; ?>
		</select>
		<button type="submit" class="button"><?php esc_html_e( 'Filter', 'bs-store-marketplace' ); ?></button>
	</form>
	<table class="widefat striped">
		<thead>
			<tr>
				<th scope="col"><?php esc_html_e( 'Exchange', 'bs-store-marketplace' ); ?></th>
				<th scope="col"><?php esc_html_e( 'Offered by', 'bs-store-marketplace' ); ?></th>
				<th scope="col"><?php esc_html_e( 'Asked of', 'bs-store-marketplace' ); ?></th>
				<th scope="col"><?php esc_html_e( 'Difference', 'bs-store-marketplace' ); ?></th>
				<th scope="col"><?php esc_html_e( 'Status', 'bs-store-marketplace' ); ?></th>
				<th scope="col"><?php esc_html_e( 'Last change', 'bs-store-marketplace' ); ?></th>
			</tr>
		</thead>
		<tbody>
			<?php if ( array() === $bs_store_mp_view['rows'] ) : ?>
				<tr><td colspan="6"><?php esc_html_e( 'No exchanges yet.', 'bs-store-marketplace' ); ?></td></tr>
			<?php endif; ?>
			<?php foreach ( $bs_store_mp_view['rows'] as $bs_store_mp_x ) : ?>
				<?php
				$bs_store_mp_payer = (string) $bs_store_mp_x->get( 'payer' );
				$bs_store_mp_due   = ExchangeRules::needs_payment( $bs_store_mp_payer, (float) $bs_store_mp_x->get( 'amount' ) );
				?>
				<tr>
					<td><strong><a href="<?php echo esc_url( $bs_store_mp_url( array( 'id' => $bs_store_mp_x->id() ) ) ); ?>">#<?php echo esc_html( (string) $bs_store_mp_x->id() ); ?></a></strong></td>
					<td><?php echo esc_html( $bs_store_mp_view['sellers'][ (int) $bs_store_mp_x->get( 'id_seller_a' ) ] ?? '' ); ?></td>
					<td><?php echo esc_html( $bs_store_mp_view['sellers'][ (int) $bs_store_mp_x->get( 'id_seller_b' ) ] ?? '' ); ?></td>
					<td>
						<?php
						echo esc_html(
							$bs_store_mp_due
								/* translators: 1: shop name, 2: amount. */
								? sprintf( __( '%1$s pays %2$s', 'bs-store-marketplace' ), $bs_store_mp_view['sellers'][ (int) $bs_store_mp_x->of( 'id_seller', $bs_store_mp_payer ) ] ?? '', ExchangeCatalog::money( (float) $bs_store_mp_x->get( 'amount' ), (int) $bs_store_mp_x->get( 'id_currency' ) ) )
								: __( 'No payment', 'bs-store-marketplace' )
						);
						?>
					</td>
					<td><?php echo esc_html( ExchangeView::states()[ (string) $bs_store_mp_x->get( 'state' ) ] ?? '' ); ?></td>
					<td><?php echo esc_html( mysql2date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), (string) $bs_store_mp_x->get( 'date_upd' ) ) ); ?></td>
				</tr>
			<?php endforeach; ?>
		</tbody>
	</table>
	<?php if ( $bs_store_mp_view['total'] > 50 * $bs_store_mp_view['paged'] ) : ?>
		<p><a class="button" href="
		<?php
		echo esc_url(
			$bs_store_mp_url(
				array(
					'state'  => $bs_store_mp_view['state'],
					'seller' => $bs_store_mp_view['seller'],
					'paged'  => $bs_store_mp_view['paged'] + 1,
				)
			)
		);
		?>
									"><?php esc_html_e( 'Next page', 'bs-store-marketplace' ); ?></a></p>
	<?php endif; ?>
</div>
