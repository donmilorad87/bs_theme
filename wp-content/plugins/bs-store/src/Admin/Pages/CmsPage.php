<?php
/**
 * Preferences → CMS: thirty bees' content pages are WordPress pages here; this page says where each part lives.
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

namespace BlazingSun\Store\Admin\Pages;

use BlazingSun\Store\Admin\CustomScreenInterface;
use BlazingSun\Store\Service\Configuration;

/**
 * Read-only: nothing is saved here.
 */
final class CmsPage implements CustomScreenInterface {

	public const SLUG = 'bs-store-cms';

	/**
	 * Constructor.
	 *
	 * @param Configuration $config      Store settings.
	 * @param string        $plugin_file Absolute path of the main plugin file.
	 */
	public function __construct(
		private readonly Configuration $config,
		private readonly string $plugin_file
	) {}

	/**
	 * No handlers: the page only links.
	 */
	public function register(): void {}

	/**
	 * Prints the page.
	 */
	public function render(): void {
		$terms    = (int) $this->config->get( 'BS_CONDITIONS_CMS_ID', '0' );
		$bs_store = array(
			'terms' => $terms > 0 && 'page' === get_post_type( $terms ) ? $terms : 0,
			'links' => array(
				'pages'       => admin_url( 'edit.php?post_type=page' ),
				'new_page'    => admin_url( 'post-new.php?post_type=page' ),
				'menus'       => admin_url( 'nav-menus.php' ),
				'store_pages' => OrderAdmin::url( StorePagesPage::SLUG ),
				'orders'      => OrderAdmin::url( 'bs-store-order-preferences' ),
				'duplicates'  => OrderAdmin::url( DuplicateUrlsPage::SLUG ),
			),
		);
		require dirname( $this->plugin_file ) . '/templates/admin/cms.php';
	}
}
