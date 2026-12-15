<?php
/**
 * Model of the bs_store_specific_price table.
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

namespace BlazingSun\Store\Model;

/**
 * One row of bs_store_specific_price.
 */
final class SpecificPrice extends ObjectModel {

	/**
	 * Table description.
	 *
	 * @return array{table:string,primary:string,fields:array<string,array<string,mixed>>}
	 */
	public static function definition(): array {
		return array(
			'table'   => 'specific_price',
			'primary' => 'id_specific_price',
			'fields'  => array(
				'id_specific_price_rule' => array( 'type' => self::TYPE_INT ),
				'id_cart'                => array( 'type' => self::TYPE_INT ),
				'id_product'             => array(
					'type'     => self::TYPE_INT,
					'required' => true,
				),
				'id_shop'                => array(
					'type'    => self::TYPE_INT,
					'default' => 1,
				),
				'id_shop_group'          => array( 'type' => self::TYPE_INT ),
				'id_currency'            => array( 'type' => self::TYPE_INT ),
				'id_country'             => array( 'type' => self::TYPE_INT ),
				'id_group'               => array( 'type' => self::TYPE_INT ),
				'id_customer'            => array( 'type' => self::TYPE_INT ),
				'id_product_attribute'   => array( 'type' => self::TYPE_INT ),
				'price'                  => array( 'type' => self::TYPE_FLOAT ),
				'from_quantity'          => array( 'type' => self::TYPE_INT ),
				'reduction'              => array( 'type' => self::TYPE_FLOAT ),
				'reduction_tax'          => array(
					'type'    => self::TYPE_INT,
					'default' => 1,
				),
				'reduction_type'         => array(
					'type'     => self::TYPE_STRING,
					'required' => true,
					'size'     => 255,
				),
				'from'                   => array( 'type' => self::TYPE_DATE ),
				'to'                     => array( 'type' => self::TYPE_DATE ),
			),
		);
	}
}
