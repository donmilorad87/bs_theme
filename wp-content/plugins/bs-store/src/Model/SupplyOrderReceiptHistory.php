<?php
/**
 * Model of the bs_store_supply_order_receipt_history table.
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

namespace BlazingSun\Store\Model;

/**
 * One row of bs_store_supply_order_receipt_history.
 */
final class SupplyOrderReceiptHistory extends ObjectModel {

	/**
	 * Table description.
	 *
	 * @return array{table:string,primary:string,fields:array<string,array<string,mixed>>}
	 */
	public static function definition(): array {
		return array(
			'table'   => 'supply_order_receipt_history',
			'primary' => 'id_supply_order_receipt_history',
			'fields'  => array(
				'id_supply_order_detail' => array(
					'type'     => self::TYPE_INT,
					'required' => true,
				),
				'id_employee'            => array( 'type' => self::TYPE_INT ),
				'employee_lastname'      => array(
					'type' => self::TYPE_STRING,
					'size' => 32,
				),
				'employee_firstname'     => array(
					'type' => self::TYPE_STRING,
					'size' => 32,
				),
				'id_supply_order_state'  => array( 'type' => self::TYPE_INT ),
				'quantity'               => array( 'type' => self::TYPE_INT ),
				'date_add'               => array( 'type' => self::TYPE_DATE ),
			),
		);
	}
}
