<?php
/**
 * Exchanges of the seller: waiting for my answer, waiting for the other seller, in progress, finished.
 *
 * Override: copy to blazing-sun/bs-store/marketplace-seller-exchanges.php in your theme.
 * $args: see marketplace-seller.php, plus enabled, may_sell, states, list (current), lists (list => ExchangeView::summary()[]).
 *
 * @package BlazingSun\StoreMarketplace
 */

defined( 'ABSPATH' ) || exit;

$bs_store_mp_tabs = array(
	'incoming' => __( 'Waiting for your answer', 'bs-store-marketplace' ),
	'outgoing' => __( 'Waiting for the other seller', 'bs-store-marketplace' ),
	'active'   => __( 'In progress', 'bs-store-marketplace' ),
	'history'  => __( 'Finished', 'bs-store-marketplace' ),
);
$bs_store_mp_rows = $args['lists'][ $args['list'] ] ?? array();
?>
<?php if ( ! $args['enabled'] ) : ?>
	<p class="bs-mp-status"><?php esc_html_e( 'Exchanges are switched off by the shop. You can still finish the exchanges in progress.', 'bs-store-marketplace' ); ?></p>
<?php endif; ?>
<p class="bs-store-field__help"><?php esc_html_e( 'To offer an exchange, open a product of another seller that is open to exchange and press "Offer an exchange". To receive offers, tick "Open to exchange" on your products.', 'bs-store-marketplace' ); ?></p>
<nav class="bs-mp-tabs" aria-label="<?php esc_attr_e( 'Exchanges', 'bs-store-marketplace' ); ?>">
	<ul>
		<?php foreach ( $bs_store_mp_tabs as $bs_store_mp_key => $bs_store_mp_label ) : ?>
			<li><a href="<?php echo esc_url( add_query_arg( 'list', $bs_store_mp_key, bs_store_links()->page( 'seller/exchanges' ) ) ); ?>"<?php echo $bs_store_mp_key === $args['list'] ? ' aria-current="page"' : ''; ?>><?php echo esc_html( $bs_store_mp_label ); ?> (<?php echo esc_html( (string) count( $args['lists'][ $bs_store_mp_key ] ?? array() ) ); ?>)</a></li>
		<?php endforeach; ?>
	</ul>
</nav>
<h2><?php echo esc_html( $bs_store_mp_tabs[ $args['list'] ] ?? '' ); ?></h2>
<?php if ( array() === $bs_store_mp_rows ) : ?>
	<p class="bs-store-empty"><?php esc_html_e( 'No exchanges here.', 'bs-store-marketplace' ); ?></p>
<?php else : ?>
	<div class="bs-mp-scroll">
		<table class="bs-store-table bs-mp-table">
			<thead>
				<tr>
					<th scope="col"><?php esc_html_e( 'Exchange', 'bs-store-marketplace' ); ?></th>
					<th scope="col"><?php esc_html_e( 'You give', 'bs-store-marketplace' ); ?></th>
					<th scope="col"><?php esc_html_e( 'You receive', 'bs-store-marketplace' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Difference', 'bs-store-marketplace' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Status', 'bs-store-marketplace' ); ?></th>
				</tr>
			</thead>
			<tbody>
				<?php foreach ( $bs_store_mp_rows as $bs_store_mp_row ) : ?>
					<tr>
						<td><a href="<?php echo esc_url( $bs_store_mp_row['url'] ); ?>">#<?php echo esc_html( (string) $bs_store_mp_row['id'] ); ?></a></td>
						<td><?php echo esc_html( $bs_store_mp_row['mine']['name'] ); ?></td>
						<td><?php echo esc_html( $bs_store_mp_row['theirs']['name'] ); ?><br><span class="bs-mp-tile__label"><?php echo esc_html( $bs_store_mp_row['other_shop'] ); ?></span></td>
						<td><?php echo esc_html( $bs_store_mp_row['offer'] ); ?></td>
						<td>
							<?php echo esc_html( $bs_store_mp_row['state_label'] ); ?>
							<?php if ( '' !== $bs_store_mp_row['expires'] ) : ?>
								<?php /* translators: %s: date. */ ?>
								<br><span class="bs-mp-tile__label"><?php echo esc_html( sprintf( __( 'Until %s', 'bs-store-marketplace' ), mysql2date( get_option( 'date_format' ), $bs_store_mp_row['expires'] ) ) ); ?></span>
							<?php endif; ?>
						</td>
					</tr>
				<?php endforeach; ?>
			</tbody>
		</table>
	</div>
<?php endif; ?>
