<?php
/**
 * Page links of a product list (?pg=N, keeping the sort order and search words).
 *
 * Override: copy to blazing-sun/bs-store/pagination.php in your theme. $args: page, pages, order, order_default, canonical, term.
 *
 * @package BlazingSun\Store
 */

defined( 'ABSPATH' ) || exit;

$bs_store_pages = (int) $args['pages'];
if ( $bs_store_pages < 2 ) {
	return;
}
$bs_store_current = (int) $args['page'];
$bs_store_query   = array_filter(
	array(
		'orderby' => $args['order'] !== $args['order_default'] ? (string) $args['order'] : '',
		's'       => (string) ( $args['term'] ?? '' ),
	)
);
$bs_store_url     = static fn( int $number ): string => add_query_arg( $bs_store_query + ( $number > 1 ? array( 'pg' => $number ) : array() ), strtok( (string) $args['canonical'], '?#' ) );
?>
<nav class="bs-store-pagination" aria-label="<?php esc_attr_e( 'Pages', 'bs-store' ); ?>">
	<ul class="bs-store-pagination__list">
		<?php if ( $bs_store_current > 1 ) : ?>
			<li><a rel="prev" href="<?php echo esc_url( $bs_store_url( $bs_store_current - 1 ) ); ?>"><?php esc_html_e( 'Previous', 'bs-store' ); ?></a></li>
		<?php endif; ?>
		<?php for ( $bs_store_number = 1; $bs_store_number <= $bs_store_pages; $bs_store_number++ ) : ?>
			<?php if ( 1 === $bs_store_number || $bs_store_number === $bs_store_pages || abs( $bs_store_number - $bs_store_current ) <= 2 ) : ?>
				<li>
					<?php if ( $bs_store_number === $bs_store_current ) : ?>
						<span aria-current="page"><?php echo esc_html( (string) $bs_store_number ); ?></span>
					<?php else : ?>
						<a href="<?php echo esc_url( $bs_store_url( $bs_store_number ) ); ?>">
							<span class="screen-reader-text"><?php esc_html_e( 'Page', 'bs-store' ); ?></span> <?php echo esc_html( (string) $bs_store_number ); ?>
						</a>
					<?php endif; ?>
				</li>
			<?php elseif ( 3 === abs( $bs_store_number - $bs_store_current ) ) : ?>
				<li aria-hidden="true">…</li>
			<?php endif; ?>
		<?php endfor; ?>
		<?php if ( $bs_store_current < $bs_store_pages ) : ?>
			<li><a rel="next" href="<?php echo esc_url( $bs_store_url( $bs_store_current + 1 ) ); ?>"><?php esc_html_e( 'Next', 'bs-store' ); ?></a></li>
		<?php endif; ?>
	</ul>
</nav>
