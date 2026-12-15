<?php
/**
 * Model of the bs_store_stock_mvt table.
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

namespace BlazingSun\Store\Model;

/**
 * One row of bs_store_stock_mvt.
 */
final class StockMvt extends ObjectModel {

	/**
	 * Table description.
	 *
	 * @return array{table:string,primary:string,fields:array<string,array<string,mixed>>}
	 */
	public static function definition(): array {
		return array(
			'table'   => 'stock_mvt',
			'primary' => 'id_stock_mvt',
			'fields'  => array(
				'id_stock'            => array(
					'type'     => self::TYPE_INT,
					'required' => true,
				),
				'id_order'            => array( 'type' => self::TYPE_INT ),
				'id_supply_order'     => array( 'type' => self::TYPE_INT ),
				'id_stock_mvt_reason' => array(
					'type'     => self::TYPE_INT,
					'required' => true,
				),
				'id_employee'         => array( 'type' => self::TYPE_INT ),
				'employee_lastname'   => array(
					'type' => self::TYPE_STRING,
					'size' => 32,
				),
				'employee_firstname'  => array(
					'type' => self::TYPE_STRING,
					'size' => 32,
				),
				'physical_quantity'   => array( 'type' => self::TYPE_INT ),
				'date_add'            => array( 'type' => self::TYPE_DATE ),
				'sign'                => array(
					'type'    => self::TYPE_INT,
					'default' => 1,
				),
				'price_te'            => array( 'type' => self::TYPE_FLOAT ),
				'last_wa'             => array( 'type' => self::TYPE_FLOAT ),
				'current_wa'          => array( 'type' => self::TYPE_FLOAT ),
				'referer'             => array( 'type' => self::TYPE_INT ),
			),
		);
	}
}
