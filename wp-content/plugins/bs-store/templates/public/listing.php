<?php
/**
 * New products, price drops and search results.
 *
 * Override: copy to blazing-sun/bs-store/listing.php in your theme. $args: route, title, term, and the product list keys.
 *
 * @package BlazingSun\Store
 */

defined( 'ABSPATH' ) || exit;
?>
<div class="bs-store-listing bs-store-listing--<?php echo esc_attr( $args['route'] ); ?>">
	<h1 class="bs-store-title"><?php echo esc_html( $args['title'] ); ?></h1>
	<?php if ( 'search' === $args['route'] && '' === $args['term'] ) : ?>
		<p class="bs-store-empty"><?php esc_html_e( 'Type what you are looking for in the search box above.', 'bs-store' ); ?></p>
	<?php else : ?>
		<?php bs_store_template_part( 'product-list', $args ); ?>
	<?php endif; ?>
</div>
