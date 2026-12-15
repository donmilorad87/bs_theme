<?php
/**
 * Model of the bs_store_supply_order_detail table.
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

namespace BlazingSun\Store\Model;

/**
 * One row of bs_store_supply_order_detail.
 */
final class SupplyOrderDetail extends ObjectModel {

	/**
	 * Table description.
	 *
	 * @return array{table:string,primary:string,fields:array<string,array<string,mixed>>}
	 */
	public static function definition(): array {
		return array(
			'table'   => 'supply_order_detail',
			'primary' => 'id_supply_order_detail',
			'fields'  => array(
				'id_supply_order'               => array(
					'type'     => self::TYPE_INT,
					'required' => true,
				),
				'id_currency'                   => array( 'type' => self::TYPE_INT ),
				'id_product'                    => array(
					'type'     => self::TYPE_INT,
					'required' => true,
				),
				'id_product_attribute'          => array( 'type' => self::TYPE_INT ),
				'reference'                     => array(
					'type' => self::TYPE_STRING,
					'size' => 32,
				),
				'supplier_reference'            => array(
					'type' => self::TYPE_STRING,
					'size' => 32,
				),
				'name'                          => array(
					'type'     => self::TYPE_STRING,
					'required' => true,
					'size'     => 128,
					'validate' => 'generic_name',
				),
				'ean13'                         => array(
					'type' => self::TYPE_STRING,
					'size' => 13,
				),
				'upc'                           => array(
					'type' => self::TYPE_STRING,
					'size' => 12,
				),
				'exchange_rate'                 => array( 'type' => self::TYPE_FLOAT ),
				'unit_price_te'                 => array( 'type' => self::TYPE_FLOAT ),
				'quantity_expected'             => array( 'type' => self::TYPE_INT ),
				'quantity_received'             => array( 'type' => self::TYPE_INT ),
				'price_te'                      => array( 'type' => self::TYPE_FLOAT ),
				'discount_rate'                 => array( 'type' => self::TYPE_FLOAT ),
				'discount_value_te'             => array( 'type' => self::TYPE_FLOAT ),
				'price_with_discount_te'        => array( 'type' => self::TYPE_FLOAT ),
				'tax_rate'                      => array( 'type' => self::TYPE_FLOAT ),
				'tax_value'                     => array( 'type' => self::TYPE_FLOAT ),
				'price_ti'                      => array( 'type' => self::TYPE_FLOAT ),
				'tax_value_with_order_discount' => array( 'type' => self::TYPE_FLOAT ),
				'price_with_order_discount_te'  => array( 'type' => self::TYPE_FLOAT ),
			),
		);
	}
}
