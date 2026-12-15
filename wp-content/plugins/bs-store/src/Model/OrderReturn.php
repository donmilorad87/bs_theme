<?php
/**
 * Model of the bs_store_order_return table.
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

namespace BlazingSun\Store\Model;

/**
 * A merchandise return request.
 */
final class OrderReturn extends ObjectModel {

	/**
	 * Table description.
	 *
	 * @return array{table:string,primary:string,fields:array<string,array<string,mixed>>}
	 */
	public static function definition(): array {
		return array(
			'table'   => 'order_return',
			'primary' => 'id_order_return',
			'fields'  => array(
				'id_customer' => array(
					'type'     => self::TYPE_INT,
					'required' => true,
				),
				'id_order'    => array(
					'type'     => self::TYPE_INT,
					'required' => true,
				),
				'state'       => array(
					'type'    => self::TYPE_INT,
					'default' => 1,
				),
				'question'    => array( 'type' => self::TYPE_HTML ),
				'date_add'    => array( 'type' => self::TYPE_DATE ),
				'date_upd'    => array( 'type' => self::TYPE_DATE ),
			),
		);
	}
}
