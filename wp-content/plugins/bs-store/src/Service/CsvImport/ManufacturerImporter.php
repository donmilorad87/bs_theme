<?php
/**
 * Imports manufacturers (brands).
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

namespace BlazingSun\Store\Service\CsvImport;

use BlazingSun\Store\Model\Manufacturer;

/**
 * Manufacturers.
 */
final class ManufacturerImporter extends BrandImporter {

	/**
	 * Model class.
	 */
	protected function model(): string {
		return Manufacturer::class;
	}

	/**
	 * Product column.
	 */
	protected function product_column(): string {
		return 'id_manufacturer';
	}
}
