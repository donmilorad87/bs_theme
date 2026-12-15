<?php
/**
 * Model of the bs_store_order_payment table.
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

namespace BlazingSun\Store\Model;

/**
 * A payment received for an order (linked by the order reference).
 */
final class OrderPayment extends ObjectModel {

	/**
	 * Table description.
	 *
	 * @return array{table:string,primary:string,fields:array<string,array<string,mixed>>}
	 */
	public static function definition(): array {
		return array(
			'table'   => 'order_payment',
			'primary' => 'id_order_payment',
			'fields'  => array(
				'order_reference' => array(
					'type' => self::TYPE_STRING,
					'size' => 9,
				),
				'id_currency'     => array(
					'type'     => self::TYPE_INT,
					'required' => true,
				),
				'amount'          => array( 'type' => self::TYPE_FLOAT ),
				'payment_method'  => array(
					'type'     => self::TYPE_STRING,
					'size'     => 255,
					'validate' => 'generic_name',
				),
				'conversion_rate' => array(
					'type'    => self::TYPE_FLOAT,
					'default' => 1.000000,
				),
				'transaction_id'  => array(
					'type' => self::TYPE_STRING,
					'size' => 254,
				),
				'card_number'     => array(
					'type' => self::TYPE_STRING,
					'size' => 254,
				),
				'card_brand'      => array(
					'type' => self::TYPE_STRING,
					'size' => 254,
				),
				'card_expiration' => array(
					'type' => self::TYPE_STRING,
					'size' => 7,
				),
				'card_holder'     => array(
					'type' => self::TYPE_STRING,
					'size' => 254,
				),
				'date_add'        => array( 'type' => self::TYPE_DATE ),
			),
		);
	}
}
