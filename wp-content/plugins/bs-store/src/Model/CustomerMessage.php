<?php
/**
 * Model of the bs_store_customer_message table.
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

namespace BlazingSun\Store\Model;

/**
 * One message of a thread. id_employee is the WordPress user who answered; 0 for a message from the customer.
 */
final class CustomerMessage extends ObjectModel {

	/**
	 * Table description.
	 *
	 * @return array{table:string,primary:string,fields:array<string,array<string,mixed>>}
	 */
	public static function definition(): array {
		return array(
			'table'   => 'customer_message',
			'primary' => 'id_customer_message',
			'fields'  => array(
				'id_customer_thread' => array(
					'type'     => self::TYPE_INT,
					'required' => true,
				),
				'id_employee'        => array( 'type' => self::TYPE_INT ),
				'message'            => array(
					'type'     => self::TYPE_HTML,
					'required' => true,
					'size'     => 16777215,
				),
				'file_name'          => array(
					'type' => self::TYPE_STRING,
					'size' => 18,
				),
				'ip_address'         => array(
					'type' => self::TYPE_STRING,
					'size' => 16,
				),
				'user_agent'         => array(
					'type' => self::TYPE_STRING,
					'size' => 250,
				),
				'private'            => array( 'type' => self::TYPE_INT ),
				'read'               => array( 'type' => self::TYPE_BOOL ),
				'date_add'           => array( 'type' => self::TYPE_DATE ),
				'date_upd'           => array( 'type' => self::TYPE_DATE ),
			),
		);
	}
}
