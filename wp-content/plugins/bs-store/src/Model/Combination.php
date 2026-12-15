<?php
/**
 * Model of the bs_store_product_attribute table.
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

namespace BlazingSun\Store\Model;

/**
 * One row of bs_store_product_attribute.
 */
final class Combination extends ObjectModel {

	/**
	 * Table description.
	 *
	 * @return array{table:string,primary:string,fields:array<string,array<string,mixed>>}
	 */
	public static function definition(): array {
		return array(
			'table'   => 'product_attribute',
			'primary' => 'id_product_attribute',
			'fields'  => array(
				'id_product'         => array(
					'type'     => self::TYPE_INT,
					'required' => true,
				),
				'reference'          => array(
					'type' => self::TYPE_STRING,
					'size' => 32,
				),
				'supplier_reference' => array(
					'type' => self::TYPE_STRING,
					'size' => 32,
				),
				'location'           => array(
					'type'     => self::TYPE_STRING,
					'size'     => 64,
					'validate' => 'generic_name',
				),
				'ean13'              => array(
					'type' => self::TYPE_STRING,
					'size' => 13,
				),
				'upc'                => array(
					'type' => self::TYPE_STRING,
					'size' => 12,
				),
				'wholesale_price'    => array( 'type' => self::TYPE_FLOAT ),
				'price'              => array( 'type' => self::TYPE_FLOAT ),
				'ecotax'             => array( 'type' => self::TYPE_FLOAT ),
				'quantity'           => array( 'type' => self::TYPE_INT ),
				'weight'             => array( 'type' => self::TYPE_FLOAT ),
				'width'              => array( 'type' => self::TYPE_FLOAT ),
				'height'             => array( 'type' => self::TYPE_FLOAT ),
				'depth'              => array( 'type' => self::TYPE_FLOAT ),
				'unit_price_impact'  => array( 'type' => self::TYPE_FLOAT ),
				'default_on'         => array( 'type' => self::TYPE_BOOL ),
				'minimal_quantity'   => array(
					'type'    => self::TYPE_INT,
					'default' => 1,
				),
				'available_date'     => array( 'type' => self::TYPE_DATE ),
			),
		);
	}
}
