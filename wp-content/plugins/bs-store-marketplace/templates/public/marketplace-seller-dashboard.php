<?php
/**
 * Seller dashboard: balance, products, orders to ship.
 *
 * Override: copy to blazing-sun/bs-store/marketplace-seller-dashboard.php in your theme.
 * $args: see marketplace-seller.php, plus balance (pending, available, paid, earned), products, to_ship, sales.
 *
 * @package BlazingSun\StoreMarketplace
 */

defined( 'ABSPATH' ) || exit;

$bs_store_mp_money = $args['money'];
$bs_store_mp_tiles = array(
	__( 'Waiting', 'bs-store-marketplace' )     => $bs_store_mp_money( (float) $args['balance']['pending'] ),
	__( 'Available', 'bs-store-marketplace' )   => $bs_store_mp_money( (float) $args['balance']['available'] ),
	__( 'Paid to you', 'bs-store-marketplace' ) => $bs_store_mp_money( (float) $args['balance']['paid'] ),
	__( 'Sales', 'bs-store-marketplace' )       => (string) $args['sales'],
	__( 'Products', 'bs-store-marketplace' )    => (string) $args['products'],
);
?>
<?php if ( $args['seller']->is_active() ) : ?>
	<p><a href="<?php echo esc_url( $args['shop_url'] ); ?>"><?php esc_html_e( 'See your shop page', 'bs-store-marketplace' ); ?></a></p>
<?php endif; ?>
<ul class="bs-mp-tiles">
	<?php foreach ( $bs_store_mp_tiles as $bs_store_mp_label => $bs_store_mp_value ) : ?>
		<li class="bs-mp-tile"><span class="bs-mp-tile__label"><?php echo esc_html( $bs_store_mp_label ); ?></span> <strong class="bs-mp-tile__value"><?php echo esc_html( $bs_store_mp_value ); ?></strong></li>
	<?php endforeach; ?>
</ul>
<p class="bs-store-field__help"><?php esc_html_e( 'Waiting: sales of orders not delivered yet, or still within the waiting days. Available: what we will pay you next.', 'bs-store-marketplace' ); ?></p>
<h2><?php esc_html_e( 'Orders to ship', 'bs-store-marketplace' ); ?></h2>
<?php if ( array() === $args['to_ship'] ) : ?>
	<p class="bs-store-empty"><?php esc_html_e( 'Nothing to ship.', 'bs-store-marketplace' ); ?></p>
<?php else : ?>
	<ul class="bs-mp-list">
		<?php foreach ( $args['to_ship'] as $bs_store_mp_order ) : ?>
			<li>
				<a href="<?php echo esc_url( add_query_arg( 'id', $bs_store_mp_order['id_order'], bs_store_links()->page( 'seller/order' ) ) ); ?>"><?php echo esc_html( $bs_store_mp_order['reference'] ); ?></a>
				<span><?php echo esc_html( mysql2date( get_option( 'date_format' ), $bs_store_mp_order['date'] ) ); ?> · <?php echo esc_html( $bs_store_mp_order['buyer'] ); ?></span>
			</li>
		<?php endforeach; ?>
	</ul>
<?php endif; ?>
