<?php
/**
 * The category list, drawn as a tree. Adding, editing, deleting and switching go through the shared
 * CrudScreen bs-store-category (hidden from the menu), so this page only reads.
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

namespace BlazingSun\Store\Admin\Pages;

use BlazingSun\Store\Admin\CrudScreen;
use BlazingSun\Store\Admin\CustomScreenInterface;
use BlazingSun\Store\Admin\Screens;
use BlazingSun\Store\Model\Category;
use BlazingSun\Store\Service\CategoryTree;
use BlazingSun\Store\Service\Configuration;

/**
 * Categories page.
 */
final class CategoriesPage implements CustomScreenInterface {

	/** Slug of the screen that edits one category. */
	public const FORM_SLUG = 'bs-store-category';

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
	 * Nothing of its own to handle: the shared save / delete / toggle handlers serve the form screen.
	 */
	public function register(): void {}

	/**
	 * Prints the tree.
	 */
	public function render(): void {
		$form = Screens::find( self::FORM_SLUG );
		if ( ! $form instanceof CrudScreen ) {
			return;
		}
		$rows     = array_column( Category::tree_rows(), null, 'id_category' );
		$bs_store = array(
			'title'  => __( 'Categories', 'bs-store' ),
			'form'   => $form,
			'tree'   => CategoryTree::compute( $rows ),
			'rows'   => $rows,
			'notice' => $this->notice(),
		);
		require dirname( $this->plugin_file ) . '/templates/admin/categories.php';
	}

	/**
	 * Notice for the code the shared handlers left in the address.
	 *
	 * @return array{type:string,text:string}|null
	 */
	private function notice(): ?array {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- only picks one of three fixed messages.
		$code = isset( $_GET['bs_store_notice'] ) ? sanitize_key( wp_unslash( $_GET['bs_store_notice'] ) ) : '';

		return match ( $code ) {
			'saved'   => array(
				'type' => 'success',
				'text' => __( 'Saved.', 'bs-store' ),
			),
			'deleted' => array(
				'type' => 'success',
				'text' => __( 'Deleted. Any subcategories it had moved up one level.', 'bs-store' ),
			),
			'failed'  => array(
				'type' => 'error',
				'text' => __( 'That did not work. The root and home categories cannot be deleted.', 'bs-store' ),
			),
			default   => null,
		};
	}
}
