<?php
/**
 * Model of the bs_store_tax_rules_group table.
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

namespace BlazingSun\Store\Model;

/**
 * Named set of tax rules; products and carriers point at one.
 */
final class TaxRulesGroup extends ObjectModel {

	/**
	 * Table description.
	 *
	 * @return array{table:string,primary:string,fields:array<string,array<string,mixed>>}
	 */
	public static function definition(): array {
		return array(
			'table'   => 'tax_rules_group',
			'primary' => 'id_tax_rules_group',
			'fields'  => array(
				'name'     => array(
					'type'     => self::TYPE_STRING,
					'required' => true,
					'size'     => 50,
					'validate' => 'generic_name',
				),
				'active'   => array(
					'type'    => self::TYPE_BOOL,
					'default' => 1,
				),
				'deleted'  => array( 'type' => self::TYPE_BOOL ),
				'date_add' => array( 'type' => self::TYPE_DATE ),
				'date_upd' => array( 'type' => self::TYPE_DATE ),
			),
		);
	}
}
