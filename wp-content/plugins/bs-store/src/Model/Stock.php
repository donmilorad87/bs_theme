<?php
/**
 * Model of the bs_store_stock table.
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

namespace BlazingSun\Store\Model;

/**
 * One row of bs_store_stock.
 */
final class Stock extends ObjectModel {

	/**
	 * Table description.
	 *
	 * @return array{table:string,primary:string,fields:array<string,array<string,mixed>>}
	 */
	public static function definition(): array {
		return array(
			'table'   => 'stock',
			'primary' => 'id_stock',
			'fields'  => array(
				'id_warehouse'         => array(
					'type'     => self::TYPE_INT,
					'required' => true,
				),
				'id_product'           => array(
					'type'     => self::TYPE_INT,
					'required' => true,
				),
				'id_product_attribute' => array( 'type' => self::TYPE_INT ),
				'reference'            => array(
					'type' => self::TYPE_STRING,
					'size' => 32,
				),
				'ean13'                => array(
					'type' => self::TYPE_STRING,
					'size' => 13,
				),
				'upc'                  => array(
					'type' => self::TYPE_STRING,
					'size' => 12,
				),
				'physical_quantity'    => array( 'type' => self::TYPE_INT ),
				'usable_quantity'      => array( 'type' => self::TYPE_INT ),
				'price_te'             => array( 'type' => self::TYPE_FLOAT ),
			),
		);
	}
}
