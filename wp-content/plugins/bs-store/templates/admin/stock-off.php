<?php
/**
 * Shown instead of a warehouse screen while advanced stock management is off.
 *
 * Expects $bs_store: title.
 *
 * @package BlazingSun\Store
 */

defined( 'ABSPATH' ) || exit;
?>
<div class="wrap bs-admin-page">
	<div class="bs-admin-header">
		<h1><?php echo esc_html( $bs_store['title'] ); ?></h1>
	</div>
	<hr class="wp-header-end">
	<div class="bs-admin-section">
		<p><?php esc_html_e( 'This screen works with warehouses: stock kept per warehouse, valued at purchase price, with supply orders and a history of every movement. Advanced stock management is off, so the store counts one quantity per product instead.', 'bs-store' ); ?></p>
		<p><a class="button button-primary" href="<?php echo esc_url( add_query_arg( 'page', 'bs-store-product-preferences', admin_url( 'admin.php' ) ) ); ?>"><?php esc_html_e( 'Switch it on under Preferences → Products', 'bs-store' ); ?></a></p>
	</div>
</div>
