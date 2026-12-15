<?php
/**
 * Model of the bs_store_tax_rule table.
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

namespace BlazingSun\Store\Model;

/**
 * Which tax applies for a country, state or postcode range inside a tax rules group.
 */
final class TaxRule extends ObjectModel {

	/**
	 * Table description.
	 *
	 * @return array{table:string,primary:string,fields:array<string,array<string,mixed>>}
	 */
	public static function definition(): array {
		return array(
			'table'   => 'tax_rule',
			'primary' => 'id_tax_rule',
			'fields'  => array(
				'id_tax_rules_group' => array(
					'type'     => self::TYPE_INT,
					'required' => true,
				),
				'id_country'         => array(
					'type'     => self::TYPE_INT,
					'required' => true,
				),
				'id_state'           => array( 'type' => self::TYPE_INT ),
				'zipcode_from'       => array(
					'type'     => self::TYPE_STRING,
					'size'     => 12,
					'validate' => 'post_code',
				),
				'zipcode_to'         => array(
					'type'     => self::TYPE_STRING,
					'size'     => 12,
					'validate' => 'post_code',
				),
				'id_tax'             => array(
					'type'     => self::TYPE_INT,
					'required' => true,
				),
				'behavior'           => array( 'type' => self::TYPE_INT ),
				'description'        => array(
					'type' => self::TYPE_STRING,
					'size' => 100,
				),
			),
		);
	}
}
