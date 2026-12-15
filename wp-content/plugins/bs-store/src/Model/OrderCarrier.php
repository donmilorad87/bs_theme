<?php
/**
 * Model of the bs_store_order_carrier table.
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

namespace BlazingSun\Store\Model;

/**
 * Carrier of an order, with the shipping cost and tracking number.
 */
final class OrderCarrier extends ObjectModel {

	/**
	 * Table description.
	 *
	 * @return array{table:string,primary:string,fields:array<string,array<string,mixed>>}
	 */
	public static function definition(): array {
		return array(
			'table'   => 'order_carrier',
			'primary' => 'id_order_carrier',
			'fields'  => array(
				'id_order'               => array(
					'type'     => self::TYPE_INT,
					'required' => true,
				),
				'id_carrier'             => array( 'type' => self::TYPE_INT ),
				'id_order_invoice'       => array( 'type' => self::TYPE_INT ),
				'weight'                 => array( 'type' => self::TYPE_FLOAT ),
				'shipping_cost_tax_excl' => array( 'type' => self::TYPE_FLOAT ),
				'shipping_cost_tax_incl' => array( 'type' => self::TYPE_FLOAT ),
				'tracking_number'        => array(
					'type' => self::TYPE_STRING,
					'size' => 64,
				),
				'date_add'               => array( 'type' => self::TYPE_DATE ),
			),
		);
	}
}
