<?php
/**
 * Blazing Sun Theme → Add-ons → BS Marketplace: the on/off switch.
 *
 * Expects $bs_store_marketplace: enabled, store_enabled, store_url, sellers_url, saved.
 *
 * @package BlazingSun\StoreMarketplace
 */

use BlazingSun\StoreMarketplace\Controller\AddonController;

defined( 'ABSPATH' ) || exit;
?>
<div class="wrap bs-admin-page">
	<div class="bs-admin-header">
		<h1><?php esc_html_e( 'BS Marketplace', 'bs-store-marketplace' ); ?></h1>
	</div>
	<hr class="wp-header-end">
	<?php if ( $bs_store_marketplace['saved'] ) : ?>
		<div class="bs-admin-notice bs-admin-notice--success" role="status"><?php esc_html_e( 'Saved.', 'bs-store-marketplace' ); ?></div>
	<?php endif; ?>
	<?php if ( ! $bs_store_marketplace['store_enabled'] ) : ?>
		<div class="bs-admin-notice bs-admin-notice--error" role="status">
			<?php esc_html_e( 'The marketplace works inside the store. Switch the store on first:', 'bs-store-marketplace' ); ?>
			<a href="<?php echo esc_url( $bs_store_marketplace['store_url'] ); ?>"><?php esc_html_e( 'BS Store', 'bs-store-marketplace' ); ?></a>
		</div>
	<?php endif; ?>

	<div class="bs-admin-section">
		<h2><?php esc_html_e( 'Marketplace', 'bs-store-marketplace' ); ?></h2>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<input type="hidden" name="action" value="bs_store_marketplace_enable">
			<?php wp_nonce_field( AddonController::PAGE ); ?>
			<p>
				<span class="bs-store-switch-row"><?php echo \BlazingSun\Store\Admin\SwitchField::html( 'bs-store-marketplace-enabled', 'enabled', (bool) $bs_store_marketplace['enabled'] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in SwitchField. ?><label for="bs-store-marketplace-enabled"><?php esc_html_e( 'Enable the marketplace', 'bs-store-marketplace' ); ?></label></span>
			</p>
			<p class="description"><?php esc_html_e( 'Adds a Marketplace menu to the store: registered customers apply to open their own shop and sell their products through your catalogue, cart and payment methods; you keep a commission and record what you pay them. Sellers work from My shop in their account, never in wp-admin. Payouts are recorded by hand: no money is sent automatically. Switching it off hides the marketplace; no data is deleted.', 'bs-store-marketplace' ); ?></p>
			<p><button type="submit" class="button button-primary"><?php esc_html_e( 'Save', 'bs-store-marketplace' ); ?></button></p>
		</form>
		<?php if ( $bs_store_marketplace['enabled'] && $bs_store_marketplace['store_enabled'] ) : ?>
			<p><a class="button" href="<?php echo esc_url( $bs_store_marketplace['sellers_url'] ); ?>"><?php esc_html_e( 'Open the sellers', 'bs-store-marketplace' ); ?></a></p>
		<?php endif; ?>
	</div>
</div>
