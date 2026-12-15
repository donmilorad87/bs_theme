<?php
/**
 * Quantity discounts table.
 *
 * Override: copy to blazing-sun/bs-store/quantity-discounts.php in your theme. $args: quantity_discounts (quantity, price, saving),
 * discount_as_price (show the unit price, else the saving).
 *
 * @package BlazingSun\Store
 */

defined( 'ABSPATH' ) || exit;

$bs_store_as_price = ! empty( $args['discount_as_price'] );
?>
<table class="bs-store-table bs-store-discounts">
	<caption><?php esc_html_e( 'Buy more, pay less', 'bs-store' ); ?></caption>
	<thead>
		<tr>
			<th scope="col"><?php esc_html_e( 'Quantity', 'bs-store' ); ?></th>
			<?php if ( $bs_store_as_price ) : ?>
				<th scope="col"><?php esc_html_e( 'Price each', 'bs-store' ); ?></th>
			<?php else : ?>
				<th scope="col"><?php esc_html_e( 'You save', 'bs-store' ); ?></th>
			<?php endif; ?>
		</tr>
	</thead>
	<tbody>
		<?php foreach ( $args['quantity_discounts'] as $bs_store_step ) : ?>
			<tr>
				<td>
					<?php
					/* translators: %d: quantity from which the discount applies. */
					echo esc_html( sprintf( __( '%d or more', 'bs-store' ), (int) $bs_store_step['quantity'] ) );
					?>
				</td>
				<td><?php echo esc_html( $bs_store_as_price ? $bs_store_step['price'] : $bs_store_step['saving'] ); ?></td>
			</tr>
		<?php endforeach; ?>
	</tbody>
</table>
