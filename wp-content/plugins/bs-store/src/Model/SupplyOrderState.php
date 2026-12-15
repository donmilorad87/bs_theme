<?php
/**
 * Model of the bs_store_supply_order_state table.
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

namespace BlazingSun\Store\Model;

/**
 * One row of bs_store_supply_order_state.
 */
final class SupplyOrderState extends ObjectModel {

	/**
	 * Table description.
	 *
	 * @return array{table:string,primary:string,fields:array<string,array<string,mixed>>}
	 */
	public static function definition(): array {
		return array(
			'table'   => 'supply_order_state',
			'primary' => 'id_supply_order_state',
			'fields'  => array(
				'delivery_note'   => array( 'type' => self::TYPE_BOOL ),
				'editable'        => array( 'type' => self::TYPE_BOOL ),
				'receipt_state'   => array( 'type' => self::TYPE_BOOL ),
				'pending_receipt' => array( 'type' => self::TYPE_BOOL ),
				'enclosed'        => array( 'type' => self::TYPE_BOOL ),
				'color'           => array(
					'type'     => self::TYPE_STRING,
					'size'     => 32,
					'validate' => 'color',
				),
				'name'            => array(
					'type'     => self::TYPE_STRING,
					'required' => true,
					'size'     => 128,
					'validate' => 'generic_name',
				),
			),
		);
	}
}
