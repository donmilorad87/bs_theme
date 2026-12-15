<?php
/**
 * Imports suppliers.
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

namespace BlazingSun\Store\Service\CsvImport;

use BlazingSun\Store\Model\Supplier;

/**
 * Suppliers.
 */
final class SupplierImporter extends BrandImporter {

	/**
	 * Model class.
	 */
	protected function model(): string {
		return Supplier::class;
	}

	/**
	 * Product column.
	 */
	protected function product_column(): string {
		return 'id_supplier';
	}

	/**
	 * Deletes every supplier, clears it from the products and drops the products' supplier references.
	 */
	public function delete_all(): bool {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- custom table; one statement instead of a model call per row.
		$done = false !== $wpdb->query( $wpdb->prepare( 'DELETE FROM %i', $wpdb->prefix . 'bs_store_product_supplier' ) );

		return parent::delete_all() && $done;
	}
}
