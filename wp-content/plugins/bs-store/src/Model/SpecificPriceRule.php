<?php
/**
 * Model of the bs_store_specific_price_rule table.
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

namespace BlazingSun\Store\Model;

/**
 * One row of bs_store_specific_price_rule.
 */
final class SpecificPriceRule extends ObjectModel {

	/**
	 * Table description.
	 *
	 * @return array{table:string,primary:string,fields:array<string,array<string,mixed>>}
	 */
	public static function definition(): array {
		return array(
			'table'   => 'specific_price_rule',
			'primary' => 'id_specific_price_rule',
			'fields'  => array(
				'name'           => array(
					'type'     => self::TYPE_STRING,
					'required' => true,
					'size'     => 255,
					'validate' => 'generic_name',
				),
				'id_shop'        => array(
					'type'    => self::TYPE_INT,
					'default' => 1,
				),
				'id_currency'    => array( 'type' => self::TYPE_INT ),
				'id_country'     => array( 'type' => self::TYPE_INT ),
				'id_group'       => array( 'type' => self::TYPE_INT ),
				'from_quantity'  => array( 'type' => self::TYPE_INT ),
				'price'          => array( 'type' => self::TYPE_FLOAT ),
				'reduction'      => array( 'type' => self::TYPE_FLOAT ),
				'reduction_tax'  => array(
					'type'    => self::TYPE_INT,
					'default' => 1,
				),
				'reduction_type' => array(
					'type'     => self::TYPE_STRING,
					'required' => true,
					'size'     => 255,
				),
				'from'           => array( 'type' => self::TYPE_DATE ),
				'to'             => array( 'type' => self::TYPE_DATE ),
			),
		);
	}
}
