<?php
/**
 * Model of the bs_store_tax table.
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

namespace BlazingSun\Store\Model;

/**
 * Tax rate in percent.
 */
final class Tax extends ObjectModel {

	/**
	 * Table description.
	 *
	 * @return array{table:string,primary:string,fields:array<string,array<string,mixed>>}
	 */
	public static function definition(): array {
		return array(
			'table'   => 'tax',
			'primary' => 'id_tax',
			'fields'  => array(
				'name'    => array(
					'type'     => self::TYPE_STRING,
					'required' => true,
					'size'     => 32,
					'validate' => 'generic_name',
				),
				'rate'    => array(
					'type'     => self::TYPE_FLOAT,
					'required' => true,
					'validate' => 'unsigned',
				),
				'active'  => array(
					'type'    => self::TYPE_BOOL,
					'default' => 1,
				),
				'deleted' => array( 'type' => self::TYPE_BOOL ),
			),
		);
	}
}
