<?php
/**
 * Model of the bs_store_currency table.
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

namespace BlazingSun\Store\Model;

/**
 * Currency; conversion_rate is relative to the default currency.
 */
final class Currency extends ObjectModel {

	/**
	 * Table description.
	 *
	 * @return array{table:string,primary:string,fields:array<string,array<string,mixed>>}
	 */
	public static function definition(): array {
		return array(
			'table'   => 'currency',
			'primary' => 'id_currency',
			'fields'  => array(
				'name'            => array(
					'type'     => self::TYPE_STRING,
					'required' => true,
					'size'     => 32,
					'validate' => 'generic_name',
				),
				'iso_code'        => array(
					'type'     => self::TYPE_STRING,
					'required' => true,
					'size'     => 3,
					'validate' => 'iso_code',
				),
				'iso_code_num'    => array(
					'type'     => self::TYPE_STRING,
					'size'     => 3,
					'validate' => 'numeric_iso',
				),
				'sign'            => array(
					'type'     => self::TYPE_STRING,
					'required' => true,
					'size'     => 8,
					'validate' => 'generic_name',
				),
				'blank'           => array( 'type' => self::TYPE_BOOL ),
				'format'          => array( 'type' => self::TYPE_INT ),
				'decimals'        => array(
					'type'    => self::TYPE_BOOL,
					'default' => 1,
				),
				'decimal_places'  => array(
					'type'    => self::TYPE_INT,
					'default' => 2,
				),
				'conversion_rate' => array(
					'type'     => self::TYPE_FLOAT,
					'required' => true,
					'default'  => 1,
					'validate' => 'unsigned',
				),
				'deleted'         => array( 'type' => self::TYPE_BOOL ),
				'active'          => array(
					'type'    => self::TYPE_BOOL,
					'default' => 1,
				),
			),
		);
	}
}
