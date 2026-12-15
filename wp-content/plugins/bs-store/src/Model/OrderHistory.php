<?php
/**
 * Model of the bs_store_order_history table.
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

namespace BlazingSun\Store\Model;

/**
 * One status change of an order.
 */
final class OrderHistory extends ObjectModel {

	/**
	 * Table description.
	 *
	 * @return array{table:string,primary:string,fields:array<string,array<string,mixed>>}
	 */
	public static function definition(): array {
		return array(
			'table'   => 'order_history',
			'primary' => 'id_order_history',
			'fields'  => array(
				'id_employee'    => array( 'type' => self::TYPE_INT ),
				'id_order'       => array(
					'type'     => self::TYPE_INT,
					'required' => true,
				),
				'id_order_state' => array(
					'type'     => self::TYPE_INT,
					'required' => true,
				),
				'date_add'       => array( 'type' => self::TYPE_DATE ),
			),
		);
	}
}
