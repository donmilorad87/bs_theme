<?php
/**
 * Store home: categories, featured products (the Home category) and new products.
 *
 * Override: copy to blazing-sun/bs-store/home.php in your theme. $args: title, categories, featured, latest.
 *
 * @package BlazingSun\Store
 */

defined( 'ABSPATH' ) || exit;
?>
<div class="bs-store-home">
	<h1 class="bs-store-title"><?php echo esc_html( $args['title'] ); ?></h1>
	<?php if ( array() !== $args['categories'] ) : ?>
		<?php
		bs_store_template_part(
			'category-tiles',
			array(
				'categories' => $args['categories'],
				'heading'    => __( 'Categories', 'bs-store' ),
			)
		);
		?>
	<?php endif; ?>
	<?php if ( array() !== $args['featured'] ) : ?>
		<section class="bs-store-section" aria-labelledby="bs-store-featured">
			<h2 class="bs-store-section__title" id="bs-store-featured"><?php esc_html_e( 'Featured products', 'bs-store' ); ?></h2>
			<?php bs_store_template_part( 'product-grid', array( 'products' => $args['featured'] ) ); ?>
		</section>
	<?php endif; ?>
	<?php if ( array() !== $args['latest'] ) : ?>
		<section class="bs-store-section" aria-labelledby="bs-store-latest">
			<h2 class="bs-store-section__title" id="bs-store-latest"><?php esc_html_e( 'New products', 'bs-store' ); ?></h2>
			<?php bs_store_template_part( 'product-grid', array( 'products' => $args['latest'] ) ); ?>
			<p><a class="bs-store-more" href="<?php echo esc_url( bs_store_links()->new_products() ); ?>"><?php esc_html_e( 'All new products', 'bs-store' ); ?></a></p>
		</section>
	<?php endif; ?>
	<?php if ( array() === $args['featured'] && array() === $args['latest'] && array() === $args['categories'] ) : ?>
		<p class="bs-store-empty"><?php esc_html_e( 'No products to show here yet.', 'bs-store' ); ?></p>
	<?php endif; ?>
	<nav class="bs-store-links" aria-label="<?php esc_attr_e( 'More of the shop', 'bs-store' ); ?>">
		<ul>
			<li><a href="<?php echo esc_url( bs_store_links()->prices_drop() ); ?>"><?php esc_html_e( 'Price drops', 'bs-store' ); ?></a></li>
			<li><a href="<?php echo esc_url( bs_store_links()->manufacturers() ); ?>"><?php esc_html_e( 'Brands', 'bs-store' ); ?></a></li>
			<li><a href="<?php echo esc_url( bs_store_links()->suppliers() ); ?>"><?php esc_html_e( 'Suppliers', 'bs-store' ); ?></a></li>
		</ul>
	</nav>
</div>
