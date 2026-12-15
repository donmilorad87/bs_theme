<?php
/**
 * Model of the bs_store_order_cart_rule table.
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

namespace BlazingSun\Store\Model;

/**
 * A voucher used on an order.
 */
final class OrderCartRule extends ObjectModel {

	/**
	 * Table description.
	 *
	 * @return array{table:string,primary:string,fields:array<string,array<string,mixed>>}
	 */
	public static function definition(): array {
		return array(
			'table'   => 'order_cart_rule',
			'primary' => 'id_order_cart_rule',
			'fields'  => array(
				'id_order'         => array(
					'type'     => self::TYPE_INT,
					'required' => true,
				),
				'id_cart_rule'     => array( 'type' => self::TYPE_INT ),
				'id_order_invoice' => array( 'type' => self::TYPE_INT ),
				'name'             => array(
					'type'     => self::TYPE_STRING,
					'required' => true,
					'size'     => 254,
				),
				'value'            => array( 'type' => self::TYPE_FLOAT ),
				'value_tax_excl'   => array( 'type' => self::TYPE_FLOAT ),
				'free_shipping'    => array( 'type' => self::TYPE_BOOL ),
			),
		);
	}
}
