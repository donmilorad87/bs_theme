<?php
/**
 * Model of the bs_store_warehouse_product_location table.
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

namespace BlazingSun\Store\Model;

/**
 * One row of bs_store_warehouse_product_location.
 */
final class WarehouseProductLocation extends ObjectModel {

	/**
	 * Table description.
	 *
	 * @return array{table:string,primary:string,fields:array<string,array<string,mixed>>}
	 */
	public static function definition(): array {
		return array(
			'table'   => 'warehouse_product_location',
			'primary' => 'id_warehouse_product_location',
			'fields'  => array(
				'id_product'           => array(
					'type'     => self::TYPE_INT,
					'required' => true,
				),
				'id_product_attribute' => array( 'type' => self::TYPE_INT ),
				'id_warehouse'         => array(
					'type'     => self::TYPE_INT,
					'required' => true,
				),
				'location'             => array(
					'type' => self::TYPE_STRING,
					'size' => 64,
				),
			),
		);
	}
}
