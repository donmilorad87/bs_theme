<?php
/**
 * Model of the bs_store_order_message table.
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

namespace BlazingSun\Store\Model;

/**
 * Predefined message the shop can send on an order.
 */
final class OrderMessage extends ObjectModel {

	/**
	 * Table description.
	 *
	 * @return array{table:string,primary:string,fields:array<string,array<string,mixed>>}
	 */
	public static function definition(): array {
		return array(
			'table'   => 'order_message',
			'primary' => 'id_order_message',
			'fields'  => array(
				'name'     => array(
					'type'     => self::TYPE_STRING,
					'required' => true,
					'size'     => 128,
					'validate' => 'generic_name',
				),
				// HTML type only to keep the line breaks of a multi-line message; sanitize_text_field would join the lines.
				'message'  => array(
					'type'     => self::TYPE_HTML,
					'required' => true,
					'size'     => 1200,
				),
				'date_add' => array( 'type' => self::TYPE_DATE ),
			),
		);
	}
}
