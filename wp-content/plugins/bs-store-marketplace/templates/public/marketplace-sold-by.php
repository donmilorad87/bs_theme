<?php
/**
 * "Sold by <shop>" on the page of a seller's product.
 *
 * Override: copy to blazing-sun/bs-store/marketplace-sold-by.php in your theme. $args: name, url.
 *
 * @package BlazingSun\StoreMarketplace
 */

defined( 'ABSPATH' ) || exit;
?>
<p class="bs-mp-sold-by">
	<?php esc_html_e( 'Sold by', 'bs-store-marketplace' ); ?>
	<a href="<?php echo esc_url( $args['url'] ); ?>"><?php echo esc_html( $args['name'] ); ?></a>
</p>
