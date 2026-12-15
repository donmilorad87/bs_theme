<?php
/**
 * Heading of a store page: image (category) or logo (brand), title, description.
 *
 * Override: copy to blazing-sun/bs-store/store-heading.php in your theme.
 * $args: title, description (HTML, optional), category_image or brand_image (media-library ids, optional).
 *
 * @package BlazingSun\Store
 */

defined( 'ABSPATH' ) || exit;

$bs_store_title = wp_strip_all_tags( (string) $args['title'] );
?>
<header class="bs-store-intro">
	<?php if ( (int) ( $args['category_image'] ?? 0 ) > 0 ) : ?>
		<div class="bs-store-intro__image"><?php bs_store_image( (int) $args['category_image'], 'category', '', array( 'loading' => 'eager' ) ); ?></div>
	<?php elseif ( (int) ( $args['brand_image'] ?? 0 ) > 0 ) : ?>
		<div class="bs-store-intro__logo"><?php bs_store_image( (int) $args['brand_image'], 'medium', $bs_store_title ); ?></div>
	<?php endif; ?>
	<h1 class="bs-store-title"><?php echo esc_html( $bs_store_title ); ?></h1>
	<?php if ( '' !== trim( (string) ( $args['description'] ?? '' ) ) ) : ?>
		<div class="bs-store-intro__text"><?php echo wp_kses( wpautop( $args['description'] ), \BlazingSun\Store\Service\StoreHtml::allowed( true ) ); ?></div>
	<?php endif; ?>
</header>
