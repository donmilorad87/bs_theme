<?php
/**
 * Product editor: one form, one panel per tab.
 *
 * Expects $bs_store: product (Model\Product), tabs (TabInterface[] in order), errors (tab slug => field => message), notice.
 *
 * @package BlazingSun\Store
 */

use BlazingSun\Store\Admin\Pages\ProductPage;
use BlazingSun\Store\Admin\Ui\Toolbar;
use BlazingSun\Store\Service\StoreLinks;

defined( 'ABSPATH' ) || exit;

$bs_store_id  = $bs_store['product']->id();
$bs_store_new = 0 === $bs_store_id;
?>
<div class="wrap bs-admin-page bs-store-product">
	<div class="bs-admin-header">
		<h1><?php echo esc_html( $bs_store_new ? __( 'New product', 'bs-store' ) : (string) $bs_store['product']->get( 'name' ) ); ?></h1>
		<div class="bs-admin-header__actions">
			<?php
			$bs_store_tools = '';
			if ( ! $bs_store_new ) {
				$bs_store_view   = StoreLinks::current()->product( $bs_store_id );
				$bs_store_tools .= '' !== $bs_store_view ? Toolbar::button( __( 'View in shop', 'bs-store' ), $bs_store_view, 'visibility', false, array( 'target' => '_blank' ) ) : '';
				$bs_store_tools .= Toolbar::button( __( 'Duplicate', 'bs-store' ), ProductPage::action_url( 'duplicate', $bs_store_id ), 'admin-page' );
				$bs_store_tools .= Toolbar::button( __( 'Delete', 'bs-store' ), ProductPage::action_url( 'delete', $bs_store_id ), 'trash', false, array( 'data-bs-store-confirm' => __( 'Delete this product with its images, combinations and prices?', 'bs-store' ) ) );
			}
			$bs_store_tools .= Toolbar::button( __( 'Back to list', 'bs-store' ), ProductPage::url(), 'arrow-left-alt' );
			echo $bs_store_tools; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in Toolbar.
			?>
		</div>
	</div>
	<hr class="wp-header-end">
	<?php if ( null !== $bs_store['notice'] ) : ?>
		<div class="bs-admin-notice bs-admin-notice--<?php echo esc_attr( $bs_store['notice']['type'] ); ?>" role="status"><?php echo esc_html( $bs_store['notice']['text'] ); ?></div>
	<?php endif; ?>

	<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" data-bs-store-product-form>
		<input type="hidden" name="action" value="bs_store_product_save">
		<input type="hidden" name="id" value="<?php echo esc_attr( (string) $bs_store_id ); ?>">
		<input type="hidden" name="tab" value="<?php echo esc_attr( ProductPage::FIRST_TAB ); ?>" data-bs-store-current-tab>
		<?php wp_nonce_field( ProductPage::SLUG ); ?>

		<div class="bs-store-product__layout">
			<nav class="bs-store-product__tabs" aria-label="<?php esc_attr_e( 'Product tabs', 'bs-store' ); ?>">
				<ul role="tablist" aria-orientation="vertical">
					<?php foreach ( $bs_store['tabs'] as $bs_store_tab ) : ?>
						<?php
						$bs_store_slug     = $bs_store_tab->slug();
						$bs_store_disabled = $bs_store_new && ProductPage::FIRST_TAB !== $bs_store_slug;
						?>
						<li role="presentation">
							<a role="tab" id="bs-store-tab-<?php echo esc_attr( $bs_store_slug ); ?>" href="#<?php echo esc_attr( $bs_store_slug ); ?>" aria-controls="<?php echo esc_attr( $bs_store_slug ); ?>" data-bs-store-tab="<?php echo esc_attr( $bs_store_slug ); ?>"<?php echo $bs_store_disabled ? ' aria-disabled="true"' : ''; ?>>
								<?php echo esc_html( $bs_store_tab->title() ); ?>
								<?php if ( isset( $bs_store['errors'][ $bs_store_slug ] ) ) : ?>
									<span class="bs-admin-pill"><?php esc_html_e( 'Check', 'bs-store' ); ?></span>
								<?php endif; ?>
							</a>
						</li>
					<?php endforeach; ?>
				</ul>
			</nav>

			<div class="bs-store-product__panels">
				<?php foreach ( $bs_store['tabs'] as $bs_store_tab ) : ?>
					<?php
					$bs_store_slug   = $bs_store_tab->slug();
					$bs_store_errors = $bs_store['errors'][ $bs_store_slug ] ?? array();
					?>
					<section class="bs-admin-section" role="tabpanel" id="<?php echo esc_attr( $bs_store_slug ); ?>" aria-labelledby="bs-store-tab-<?php echo esc_attr( $bs_store_slug ); ?>" data-bs-store-panel data-bs-store-invalid="<?php echo esc_attr( (string) wp_json_encode( array_keys( $bs_store_errors ) ) ); ?>">
						<h2><?php echo esc_html( $bs_store_tab->title() ); ?></h2>
						<?php if ( array() !== $bs_store_errors ) : ?>
							<div class="bs-admin-notice bs-admin-notice--error" role="alert">
								<ul>
									<?php foreach ( $bs_store_errors as $bs_store_message ) : ?>
										<li><?php echo esc_html( $bs_store_message ); ?></li>
									<?php endforeach; ?>
								</ul>
							</div>
						<?php endif; ?>
						<?php if ( $bs_store_new && ProductPage::FIRST_TAB !== $bs_store_slug ) : ?>
							<p><?php esc_html_e( 'Save the product once (Save and stay) to fill in this tab.', 'bs-store' ); ?></p>
						<?php else : ?>
							<?php $bs_store_tab->render( $bs_store['product'] ); ?>
						<?php endif; ?>
					</section>
				<?php endforeach; ?>

				<div class="bs-store-form-footer">
					<button type="submit" name="stay" value="0" class="button button-primary"><?php esc_html_e( 'Save', 'bs-store' ); ?></button>
					<button type="submit" name="stay" value="1" class="button"><?php esc_html_e( 'Save and stay', 'bs-store' ); ?></button>
					<a class="button bs-store-form-footer__cancel" href="<?php echo esc_url( ProductPage::url() ); ?>"><?php esc_html_e( 'Cancel', 'bs-store' ); ?></a>
				</div>
			</div>
		</div>
	</form>
</div>
