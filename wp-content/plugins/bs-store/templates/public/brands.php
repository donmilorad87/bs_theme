<?php
/**
 * List of brands or suppliers.
 *
 * Override: copy to blazing-sun/bs-store/brands.php in your theme. $args: kind (manufacturer | supplier), title, items (name, url, image, description).
 *
 * @package BlazingSun\Store
 */

defined( 'ABSPATH' ) || exit;
?>
<div class="bs-store-brands">
	<h1 class="bs-store-title"><?php echo esc_html( $args['title'] ); ?></h1>
	<?php if ( array() === $args['items'] ) : ?>
		<p class="bs-store-empty"><?php esc_html_e( 'Nothing to show here yet.', 'bs-store' ); ?></p>
	<?php else : ?>
		<?php bs_store_template_part( 'brand-tiles', $args ); ?>
	<?php endif; ?>
</div>
