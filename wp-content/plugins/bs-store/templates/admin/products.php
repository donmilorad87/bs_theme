<?php
/**
 * Product list.
 *
 * Expects $bs_store: table (prepared ProductListTable), notice, kpis.
 *
 * @package BlazingSun\Store
 */

use BlazingSun\Store\Admin\Pages\ProductPage;
use BlazingSun\Store\Admin\Ui\Badge;
use BlazingSun\Store\Admin\Ui\Kpi;
use BlazingSun\Store\Admin\Ui\Toolbar;

defined( 'ABSPATH' ) || exit;
?>
<div class="wrap bs-admin-page">
	<div class="bs-admin-header">
		<h1><?php esc_html_e( 'Products', 'bs-store' ); ?></h1>
		<div class="bs-admin-header__actions">
			<?php echo Toolbar::button( __( 'Add new product', 'bs-store' ), ProductPage::url( array( 'action' => 'new' ) ), 'plus-alt2', true ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in Toolbar. ?>
		</div>
	</div>
	<hr class="wp-header-end">
	<?php if ( null !== $bs_store['notice'] ) : ?>
		<div class="bs-admin-notice bs-admin-notice--<?php echo esc_attr( $bs_store['notice']['type'] ); ?>" role="status"><?php echo esc_html( $bs_store['notice']['text'] ); ?></div>
	<?php endif; ?>
	<?php echo Kpi::row( $bs_store['kpis'] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in Kpi. ?>

	<form method="get" class="bs-admin-section bs-store-list">
		<input type="hidden" name="page" value="<?php echo esc_attr( ProductPage::SLUG ); ?>">
		<h2 class="bs-store-list__title"><?php esc_html_e( 'Products', 'bs-store' ); ?> <?php echo Badge::count( (int) $bs_store['table']->get_pagination_arg( 'total_items' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in Badge. ?></h2>
		<?php
		$bs_store['table']->search_box( __( 'Search by name or reference', 'bs-store' ), 'bs-store-product-search' );
		$bs_store['table']->display();
		?>
	</form>
</div>
