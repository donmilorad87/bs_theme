<?php
/**
 * Model of the bs_store_contact table.
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

namespace BlazingSun\Store\Model;

/**
 * A department customers can write to (webmaster, customer service). Replies to a thread are sent from its address.
 */
final class Contact extends ObjectModel {

	/**
	 * Table description.
	 *
	 * @return array{table:string,primary:string,fields:array<string,array<string,mixed>>}
	 */
	public static function definition(): array {
		return array(
			'table'   => 'contact',
			'primary' => 'id_contact',
			'fields'  => array(
				'name'             => array(
					'type'     => self::TYPE_STRING,
					'required' => true,
					'size'     => 32,
					'validate' => 'generic_name',
				),
				'email'            => array(
					'type'     => self::TYPE_STRING,
					'size'     => 128,
					'validate' => 'email',
				),
				'customer_service' => array( 'type' => self::TYPE_BOOL ),
				'description'      => array( 'type' => self::TYPE_HTML ),
			),
		);
	}
}
