<?php
/**
 * Blazing Sun Theme → Add-ons → BS Store: the on/off switch. The store's menu bar is printed above it by AdminController.
 *
 * Expects $bs_store: enabled, notice.
 *
 * @package BlazingSun\Store
 */

use BlazingSun\Store\Controller\AdminController;

defined( 'ABSPATH' ) || exit;
?>
<div class="wrap bs-admin-page">
	<div class="bs-admin-header">
		<h1><?php esc_html_e( 'BS Store', 'bs-store' ); ?></h1>
	</div>
	<hr class="wp-header-end">
	<?php if ( null !== $bs_store['notice'] ) : ?>
		<div class="bs-admin-notice bs-admin-notice--<?php echo esc_attr( $bs_store['notice']['type'] ); ?>" role="status"><?php echo esc_html( $bs_store['notice']['text'] ); ?></div>
	<?php endif; ?>

	<div class="bs-admin-section">
		<h2><?php esc_html_e( 'Store', 'bs-store' ); ?></h2>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<input type="hidden" name="action" value="bs_store_enable">
			<?php wp_nonce_field( AdminController::ADDON_PAGE ); ?>
			<p>
				<span class="bs-store-switch-row"><?php echo \BlazingSun\Store\Admin\SwitchField::html( 'bs-store-enabled', 'enabled', (bool) $bs_store['enabled'] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in SwitchField. ?><label for="bs-store-enabled"><?php esc_html_e( 'Enable the store', 'bs-store' ); ?></label></span>
			</p>
			<p class="description"><?php esc_html_e( 'Shows the store with its own menu bar on this page. Switching it off hides the store; no data is deleted.', 'bs-store' ); ?></p>
			<p><button type="submit" class="button button-primary"><?php esc_html_e( 'Save', 'bs-store' ); ?></button></p>
		</form>
	</div>

</div>
