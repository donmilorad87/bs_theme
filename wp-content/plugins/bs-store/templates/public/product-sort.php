<?php
/**
 * Count of a product list and its sort order form.
 *
 * Override: copy to blazing-sun/bs-store/product-sort.php in your theme. $args: total, order, canonical, term (search only).
 *
 * @package BlazingSun\Store
 */

defined( 'ABSPATH' ) || exit;

$bs_store_labels = array(
	'position'      => __( 'Featured', 'bs-store' ),
	'name:asc'      => __( 'Name: A to Z', 'bs-store' ),
	'name:desc'     => __( 'Name: Z to A', 'bs-store' ),
	'price:asc'     => __( 'Price: lowest first', 'bs-store' ),
	'price:desc'    => __( 'Price: highest first', 'bs-store' ),
	'date_add:desc' => __( 'Newest first', 'bs-store' ),
);
$bs_store_base   = strtok( (string) $args['canonical'], '?#' );
?>
<div class="bs-store-products__bar">
	<h2 class="bs-store-products__count" id="bs-store-products-title">
		<?php
		/* translators: %d: number of products found. */
		echo esc_html( sprintf( _n( '%d product', '%d products', (int) $args['total'], 'bs-store' ), (int) $args['total'] ) );
		?>
	</h2>
	<?php if ( (int) $args['total'] > 1 ) : ?>
		<form class="bs-store-sort" method="get" action="<?php echo esc_url( $bs_store_base ); ?>">
			<?php if ( '' !== (string) ( $args['term'] ?? '' ) ) : ?>
				<input type="hidden" name="s" value="<?php echo esc_attr( $args['term'] ); ?>">
			<?php endif; ?>
			<label for="bs-store-sort"><?php esc_html_e( 'Sort by', 'bs-store' ); ?></label>
			<select id="bs-store-sort" name="orderby" data-bs-store-sort>
				<?php foreach ( $bs_store_labels as $bs_store_key => $bs_store_label ) : ?>
					<option value="<?php echo esc_attr( $bs_store_key ); ?>"<?php selected( $args['order'], $bs_store_key ); ?>><?php echo esc_html( $bs_store_label ); ?></option>
				<?php endforeach; ?>
			</select>
			<button class="bs-store-button bs-store-button--secondary" type="submit"><?php esc_html_e( 'Sort', 'bs-store' ); ?></button>
		</form>
	<?php endif; ?>
</div>
