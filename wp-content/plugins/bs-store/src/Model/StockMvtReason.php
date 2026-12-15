<?php
/**
 * Model of the bs_store_stock_mvt_reason table.
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

namespace BlazingSun\Store\Model;

/**
 * One row of bs_store_stock_mvt_reason.
 */
final class StockMvtReason extends ObjectModel {

	/**
	 * Table description.
	 *
	 * @return array{table:string,primary:string,fields:array<string,array<string,mixed>>}
	 */
	public static function definition(): array {
		return array(
			'table'   => 'stock_mvt_reason',
			'primary' => 'id_stock_mvt_reason',
			'fields'  => array(
				'sign'     => array(
					'type'    => self::TYPE_INT,
					'default' => 1,
				),
				'date_add' => array( 'type' => self::TYPE_DATE ),
				'date_upd' => array( 'type' => self::TYPE_DATE ),
				'deleted'  => array( 'type' => self::TYPE_BOOL ),
				'name'     => array(
					'type'     => self::TYPE_STRING,
					'required' => true,
					'size'     => 255,
					'validate' => 'generic_name',
				),
			),
		);
	}
}
