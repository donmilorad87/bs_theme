<?php
/**
 * Preferences → CMS: where content pages live (WordPress pages).
 *
 * Expects $bs_store: terms (page id of the terms of service, 0 for none), links (pages, new_page, menus, store_pages, orders, duplicates).
 *
 * @package BlazingSun\Store
 */

defined( 'ABSPATH' ) || exit;
?>
<div class="wrap bs-admin-page">
	<div class="bs-admin-header">
		<h1><?php esc_html_e( 'CMS', 'bs-store' ); ?></h1>
	</div>
	<hr class="wp-header-end">

	<div class="bs-admin-section">
		<h2><?php esc_html_e( 'Content pages are WordPress pages', 'bs-store' ); ?></h2>
		<p><?php esc_html_e( 'Pages such as About us, Delivery, Legal notice or Terms of service are written in WordPress, with the block editor. Page categories are parent pages, and the menu decides where links to them appear.', 'bs-store' ); ?></p>
		<p>
			<a class="button button-primary" href="<?php echo esc_url( $bs_store['links']['pages'] ); ?>"><?php esc_html_e( 'All pages', 'bs-store' ); ?></a>
			<a class="button" href="<?php echo esc_url( $bs_store['links']['new_page'] ); ?>"><?php esc_html_e( 'Add a page', 'bs-store' ); ?></a>
			<a class="button" href="<?php echo esc_url( $bs_store['links']['menus'] ); ?>"><?php esc_html_e( 'Menus', 'bs-store' ); ?></a>
		</p>
	</div>

	<div class="bs-admin-section">
		<h2><?php esc_html_e( 'Pages the store uses', 'bs-store' ); ?></h2>
		<table class="form-table" role="presentation">
			<tr>
				<th scope="row"><?php esc_html_e( 'Terms of service', 'bs-store' ); ?></th>
				<td>
					<?php if ( $bs_store['terms'] > 0 ) : ?>
						<a href="<?php echo esc_url( (string) get_edit_post_link( $bs_store['terms'] ) ); ?>"><?php echo esc_html( get_the_title( $bs_store['terms'] ) ); ?></a>
					<?php else : ?>
						<?php esc_html_e( 'No page chosen.', 'bs-store' ); ?>
					<?php endif; ?>
					<p class="description"><a href="<?php echo esc_url( $bs_store['links']['orders'] ); ?>"><?php esc_html_e( 'Choose it in Preferences → Orders', 'bs-store' ); ?></a></p>
				</td>
			</tr>
			<tr>
				<th scope="row"><?php esc_html_e( 'Shop, cart, checkout and account', 'bs-store' ); ?></th>
				<td><a href="<?php echo esc_url( $bs_store['links']['store_pages'] ); ?>"><?php esc_html_e( 'Preferences → Store Pages', 'bs-store' ); ?></a></td>
			</tr>
			<tr>
				<th scope="row"><?php esc_html_e( 'Pages hidden by the store', 'bs-store' ); ?></th>
				<td>
					<?php esc_html_e( 'A page whose address starts with the store address (for example /shop/…) is never shown: the store answers there.', 'bs-store' ); ?>
					<a href="<?php echo esc_url( $bs_store['links']['duplicates'] ); ?>"><?php esc_html_e( 'Check in Duplicate URLs', 'bs-store' ); ?></a>
				</td>
			</tr>
		</table>
	</div>
</div>
