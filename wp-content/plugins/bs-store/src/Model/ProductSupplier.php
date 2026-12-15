<?php
/**
 * Model of the bs_store_product_supplier table.
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

namespace BlazingSun\Store\Model;

/**
 * One row of bs_store_product_supplier.
 */
final class ProductSupplier extends ObjectModel {

	/**
	 * Table description.
	 *
	 * @return array{table:string,primary:string,fields:array<string,array<string,mixed>>}
	 */
	public static function definition(): array {
		return array(
			'table'   => 'product_supplier',
			'primary' => 'id_product_supplier',
			'fields'  => array(
				'id_product'                 => array(
					'type'     => self::TYPE_INT,
					'required' => true,
				),
				'id_product_attribute'       => array( 'type' => self::TYPE_INT ),
				'id_supplier'                => array( 'type' => self::TYPE_INT ),
				'product_supplier_name'      => array(
					'type'     => self::TYPE_STRING,
					'size'     => 128,
					'validate' => 'catalog_name',
				),
				'product_supplier_reference' => array(
					'type' => self::TYPE_STRING,
					'size' => 32,
				),
				'product_supplier_price_te'  => array( 'type' => self::TYPE_FLOAT ),
				'product_supplier_comment'   => array(
					'type' => self::TYPE_STRING,
					'size' => 250,
				),
				'id_currency'                => array( 'type' => self::TYPE_INT ),
			),
		);
	}
}
