<?php
/**
 * Model of the bs_store_stock_available table.
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

namespace BlazingSun\Store\Model;

/**
 * One row of bs_store_stock_available.
 */
final class StockAvailable extends ObjectModel {

	/**
	 * Table description.
	 *
	 * @return array{table:string,primary:string,fields:array<string,array<string,mixed>>}
	 */
	public static function definition(): array {
		return array(
			'table'   => 'stock_available',
			'primary' => 'id_stock_available',
			'fields'  => array(
				'id_product'           => array(
					'type'     => self::TYPE_INT,
					'required' => true,
				),
				'id_product_attribute' => array( 'type' => self::TYPE_INT ),
				'id_shop'              => array( 'type' => self::TYPE_INT ),
				'id_shop_group'        => array( 'type' => self::TYPE_INT ),
				'quantity'             => array( 'type' => self::TYPE_INT ),
				'depends_on_stock'     => array( 'type' => self::TYPE_BOOL ),
				'out_of_stock'         => array( 'type' => self::TYPE_INT ),
			),
		);
	}
}
