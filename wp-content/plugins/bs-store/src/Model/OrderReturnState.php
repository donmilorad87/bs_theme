<?php
/**
 * Model of the bs_store_order_return_state table.
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

namespace BlazingSun\Store\Model;

/**
 * Status of a merchandise return.
 */
final class OrderReturnState extends ObjectModel {

	/**
	 * Table description.
	 *
	 * @return array{table:string,primary:string,fields:array<string,array<string,mixed>>}
	 */
	public static function definition(): array {
		return array(
			'table'   => 'order_return_state',
			'primary' => 'id_order_return_state',
			'fields'  => array(
				'color'  => array(
					'type' => self::TYPE_STRING,
					'size' => 32,
				),
				'active' => array(
					'type'    => self::TYPE_BOOL,
					'default' => 1,
				),
				'name'   => array(
					'type'     => self::TYPE_STRING,
					'required' => true,
					'size'     => 64,
					'validate' => 'generic_name',
				),
			),
		);
	}
}
