<?php
/**
 * Mega Menu builder page. The tree itself is drawn by assets/js/admin/classes/Builder.js.
 *
 * @var array{tree:array,icons:array<string,string>,ajax_url:string,nonce:string,max_items:int,strings:array<string,string>} $bs_mega_menu Set by AdminController::render_page().
 *
 * @package BlazingSun\MegaMenu
 */

defined( 'ABSPATH' ) || exit;
?>
<div class="wrap bs-admin-page bs-mega-menu-admin">
	<div class="bs-admin-header">
		<h1><?php esc_html_e( 'BS Mega Menu', 'bs-mega-menu' ); ?></h1>
	</div>
	<hr class="wp-header-end">

	<p class="description">
		<?php esc_html_e( 'A category is a top-level entry. It can hold groups (sub-headings) and links; a group holds links. Add the "BS Mega Menu" block where the menu should appear.', 'bs-mega-menu' ); ?>
	</p>

	<noscript><p class="bs-admin-notice bs-admin-notice--error"><?php esc_html_e( 'The menu builder needs JavaScript.', 'bs-mega-menu' ); ?></p></noscript>

	<div class="bs-admin-section bs-mega-menu-builder"
		data-tree="<?php echo esc_attr( (string) wp_json_encode( $bs_mega_menu['tree'] ) ); ?>"
		data-icons="<?php echo esc_attr( (string) wp_json_encode( $bs_mega_menu['icons'] ) ); ?>"
		data-strings="<?php echo esc_attr( (string) wp_json_encode( $bs_mega_menu['strings'] ) ); ?>"
		data-max-items="<?php echo esc_attr( (string) $bs_mega_menu['max_items'] ); ?>"
		data-ajax-url="<?php echo esc_url( $bs_mega_menu['ajax_url'] ); ?>"
		data-nonce="<?php echo esc_attr( $bs_mega_menu['nonce'] ); ?>">

		<h2><?php esc_html_e( 'Menu structure', 'bs-mega-menu' ); ?></h2>
		<p class="bs-mega-menu-builder__toolbar">
			<button type="button" class="button bs-mega-menu-builder__add-category"><?php esc_html_e( 'Add category', 'bs-mega-menu' ); ?></button>
			<button type="button" class="button button-primary bs-mega-menu-builder__save"><?php esc_html_e( 'Save menu', 'bs-mega-menu' ); ?></button>
			<span class="bs-mega-menu-builder__status" role="status" aria-live="polite"></span>
		</p>

		<ul class="bs-mega-menu-builder__tree"></ul>
		<p class="bs-mega-menu-builder__empty" hidden><?php esc_html_e( 'No menu items yet. Start with "Add category".', 'bs-mega-menu' ); ?></p>

		<datalist id="bs-mega-menu-suggestions"></datalist>
	</div>
</div>
