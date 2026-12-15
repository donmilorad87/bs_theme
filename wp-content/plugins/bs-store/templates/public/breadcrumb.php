<?php
/**
 * Breadcrumb of a store page.
 *
 * Override: copy to blazing-sun/bs-store/breadcrumb.php in your theme. $args: breadcrumb (label / url pairs; the last is the page itself).
 *
 * @package BlazingSun\Store
 */

defined( 'ABSPATH' ) || exit;

$bs_store_crumbs = (array) ( $args['breadcrumb'] ?? array() );
if ( count( $bs_store_crumbs ) < 2 ) {
	return;
}
$bs_store_last = count( $bs_store_crumbs ) - 1;
?>
<nav class="bs-store-breadcrumb" aria-label="<?php esc_attr_e( 'Breadcrumb', 'bs-store' ); ?>">
	<ol class="bs-store-breadcrumb__list">
		<?php foreach ( $bs_store_crumbs as $bs_store_index => $bs_store_crumb ) : ?>
			<li class="bs-store-breadcrumb__item">
				<?php if ( $bs_store_index === $bs_store_last ) : ?>
					<span aria-current="page"><?php echo esc_html( wp_strip_all_tags( $bs_store_crumb['label'] ) ); ?></span>
				<?php else : ?>
					<a href="<?php echo esc_url( $bs_store_crumb['url'] ); ?>"><?php echo esc_html( wp_strip_all_tags( $bs_store_crumb['label'] ) ); ?></a>
				<?php endif; ?>
			</li>
		<?php endforeach; ?>
	</ol>
</nav>
