<?php
/**
 * Category tiles (subcategories of a category, or the top categories on the store home).
 *
 * Override: copy to blazing-sun/bs-store/category-tiles.php in your theme. $args: categories (name, url, image), heading.
 *
 * @package BlazingSun\Store
 */

defined( 'ABSPATH' ) || exit;
?>
<section class="bs-store-section" aria-labelledby="bs-store-categories">
	<h2 class="bs-store-section__title" id="bs-store-categories"><?php echo esc_html( $args['heading'] ); ?></h2>
	<ul class="bs-store-tiles">
		<?php foreach ( (array) $args['categories'] as $bs_store_tile ) : ?>
			<li class="bs-store-tile">
				<a class="bs-store-tile__link" href="<?php echo esc_url( $bs_store_tile['url'] ); ?>">
					<?php bs_store_image( (int) $bs_store_tile['image'], 'medium', '' ); ?>
					<span class="bs-store-tile__name"><?php echo esc_html( wp_strip_all_tags( $bs_store_tile['name'] ) ); ?></span>
				</a>
			</li>
		<?php endforeach; ?>
	</ul>
</section>
