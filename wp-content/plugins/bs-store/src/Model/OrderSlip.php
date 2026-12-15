<?php
/**
 * Model of the bs_store_order_slip table.
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

namespace BlazingSun\Store\Model;

/**
 * A credit slip: money given back to the customer.
 */
final class OrderSlip extends ObjectModel {

	/**
	 * Table description.
	 *
	 * @return array{table:string,primary:string,fields:array<string,array<string,mixed>>}
	 */
	public static function definition(): array {
		return array(
			'table'   => 'order_slip',
			'primary' => 'id_order_slip',
			'fields'  => array(
				'conversion_rate'         => array(
					'type'    => self::TYPE_FLOAT,
					'default' => 1.000000,
				),
				'id_customer'             => array(
					'type'     => self::TYPE_INT,
					'required' => true,
				),
				'id_order'                => array(
					'type'     => self::TYPE_INT,
					'required' => true,
				),
				'total_products_tax_excl' => array( 'type' => self::TYPE_FLOAT ),
				'total_products_tax_incl' => array( 'type' => self::TYPE_FLOAT ),
				'total_shipping_tax_excl' => array( 'type' => self::TYPE_FLOAT ),
				'total_shipping_tax_incl' => array( 'type' => self::TYPE_FLOAT ),
				'shipping_cost'           => array( 'type' => self::TYPE_INT ),
				'amount'                  => array( 'type' => self::TYPE_FLOAT ),
				'shipping_cost_amount'    => array( 'type' => self::TYPE_FLOAT ),
				'partial'                 => array( 'type' => self::TYPE_INT ),
				'order_slip_type'         => array( 'type' => self::TYPE_INT ),
				'date_add'                => array( 'type' => self::TYPE_DATE ),
				'date_upd'                => array( 'type' => self::TYPE_DATE ),
			),
		);
	}
}
