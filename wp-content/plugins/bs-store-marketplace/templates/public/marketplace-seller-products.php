<?php
/**
 * The seller's products.
 *
 * Override: copy to blazing-sun/bs-store/marketplace-seller-products.php in your theme.
 * $args: see marketplace-seller.php, plus rows (SellerProducts::view()).
 *
 * @package BlazingSun\StoreMarketplace
 */

defined( 'ABSPATH' ) || exit;

$bs_store_mp_approval = array(
	'approved' => __( 'Approved', 'bs-store-marketplace' ),
	'pending'  => __( 'Waiting for approval', 'bs-store-marketplace' ),
	'rejected' => __( 'Not accepted', 'bs-store-marketplace' ),
);
?>
<?php if ( $args['seller']->is_active() ) : ?>
	<p><a class="bs-store-button" href="<?php echo esc_url( bs_store_links()->page( 'seller/product' ) ); ?>"><?php esc_html_e( 'Add a product', 'bs-store-marketplace' ); ?></a></p>
<?php endif; ?>
<?php if ( array() === $args['rows'] ) : ?>
	<p class="bs-store-empty"><?php esc_html_e( 'You have no products yet.', 'bs-store-marketplace' ); ?></p>
<?php else : ?>
	<div class="bs-mp-scroll">
		<table class="bs-store-table bs-mp-table">
			<thead>
				<tr>
					<th scope="col"><?php esc_html_e( 'Product', 'bs-store-marketplace' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Price without tax', 'bs-store-marketplace' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Quantity', 'bs-store-marketplace' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Approval', 'bs-store-marketplace' ); ?></th>
					<th scope="col"><?php esc_html_e( 'In the shop', 'bs-store-marketplace' ); ?></th>
				</tr>
			</thead>
			<tbody>
				<?php foreach ( $args['rows'] as $bs_store_mp_row ) : ?>
					<tr>
						<td>
							<?php if ( isset( $bs_store_mp_row['images'][0] ) && '' !== $bs_store_mp_row['images'][0]['url'] ) : ?>
								<img src="<?php echo esc_url( $bs_store_mp_row['images'][0]['url'] ); ?>" alt="" width="48" height="48" loading="lazy" class="bs-mp-thumb">
							<?php endif; ?>
							<a href="<?php echo esc_url( add_query_arg( 'id', $bs_store_mp_row['id'], bs_store_links()->page( 'seller/product' ) ) ); ?>"><?php echo esc_html( wp_strip_all_tags( $bs_store_mp_row['name'] ) ); ?></a>
						</td>
						<td><?php echo esc_html( ( $args['money'] )( (float) $bs_store_mp_row['price'] ) ); ?></td>
						<td><?php echo esc_html( (string) ( array() === $bs_store_mp_row['combinations'] ? $bs_store_mp_row['quantity'] : array_sum( array_column( $bs_store_mp_row['combinations'], 'quantity' ) ) ) ); ?></td>
						<td><?php echo esc_html( $bs_store_mp_approval[ $bs_store_mp_row['status'] ] ?? '' ); ?></td>
						<td>
							<?php if ( $bs_store_mp_row['live'] ) : ?>
								<a href="<?php echo esc_url( $bs_store_mp_row['url'] ); ?>"><?php esc_html_e( 'Shown', 'bs-store-marketplace' ); ?></a>
							<?php else : ?>
								<?php esc_html_e( 'Hidden', 'bs-store-marketplace' ); ?>
							<?php endif; ?>
						</td>
					</tr>
				<?php endforeach; ?>
			</tbody>
		</table>
	</div>
<?php endif; ?>
