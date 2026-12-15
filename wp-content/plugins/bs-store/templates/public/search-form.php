<?php
/**
 * Search box of the shop.
 *
 * Override: copy to blazing-sun/bs-store/search-form.php in your theme. $args: none.
 *
 * @package BlazingSun\Store
 */

defined( 'ABSPATH' ) || exit;
?>
<form class="bs-store-search" role="search" method="get" action="<?php echo esc_url( bs_store_links()->search() ); ?>">
	<label class="screen-reader-text" for="bs-store-search-input"><?php esc_html_e( 'Search the shop', 'bs-store' ); ?></label>
	<input id="bs-store-search-input" class="bs-store-search__input" type="search" name="s" maxlength="128" placeholder="<?php esc_attr_e( 'Search products', 'bs-store' ); ?>">
	<button class="bs-store-button bs-store-button--secondary" type="submit"><?php esc_html_e( 'Search', 'bs-store' ); ?></button>
</form>
