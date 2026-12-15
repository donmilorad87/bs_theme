<?php
/**
 * List of a store screen: key figures (when the screen has them), then the list in a card whose heading counts the
 * rows; the column filters are the second header row of the table (ListTable).
 *
 * Expects $bs_store: screen (CrudScreen), table (prepared ListTable), notice, parent, kpis (tiles, may be empty).
 *
 * @package BlazingSun\Store
 */

use BlazingSun\Store\Admin\Ui\Badge;
use BlazingSun\Store\Admin\Ui\Kpi;
use BlazingSun\Store\Admin\Ui\Toolbar;
use BlazingSun\Store\Controller\AdminController;

defined( 'ABSPATH' ) || exit;
?>
<div class="wrap bs-admin-page">
	<div class="bs-admin-header">
		<h1><?php echo esc_html( $bs_store['screen']->title ); ?></h1>
		<div class="bs-admin-header__actions">
			<?php echo Toolbar::button( __( 'Add new', 'bs-store' ), AdminController::screen_url( $bs_store['screen'], array( 'action' => 'new' ) ), 'plus-alt2', true ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in Toolbar. ?>
		</div>
	</div>
	<hr class="wp-header-end">
	<?php if ( null !== $bs_store['notice'] ) : ?>
		<div class="bs-admin-notice bs-admin-notice--<?php echo esc_attr( $bs_store['notice']['type'] ); ?>" role="status"><?php echo esc_html( $bs_store['notice']['text'] ); ?></div>
	<?php endif; ?>
	<?php echo Kpi::row( $bs_store['kpis'] ?? array() ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in Kpi. ?>

	<form method="get" class="bs-admin-section bs-store-list">
		<input type="hidden" name="page" value="<?php echo esc_attr( $bs_store['screen']->slug ); ?>">
		<h2 class="bs-store-list__title"><?php echo esc_html( $bs_store['screen']->title ); ?> <?php echo Badge::count( $bs_store['table']->total() ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in Badge. ?></h2>
		<?php $bs_store['table']->display(); ?>
	</form>
</div>
