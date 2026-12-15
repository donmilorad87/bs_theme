<?php
/**
 * Model of the bs_store_message table.
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

namespace BlazingSun\Store\Model;

/**
 * Message the customer left with the order at checkout.
 */
final class Message extends ObjectModel {

	/**
	 * Table description.
	 *
	 * @return array{table:string,primary:string,fields:array<string,array<string,mixed>>}
	 */
	public static function definition(): array {
		return array(
			'table'   => 'message',
			'primary' => 'id_message',
			'fields'  => array(
				'id_cart'     => array( 'type' => self::TYPE_INT ),
				'id_customer' => array( 'type' => self::TYPE_INT ),
				'id_employee' => array( 'type' => self::TYPE_INT ),
				'id_order'    => array( 'type' => self::TYPE_INT ),
				'message'     => array(
					'type'     => self::TYPE_STRING,
					'required' => true,
					'size'     => 255,
				),
				'private'     => array(
					'type'    => self::TYPE_BOOL,
					'default' => 1,
				),
				'date_add'    => array( 'type' => self::TYPE_DATE ),
			),
		);
	}
}
