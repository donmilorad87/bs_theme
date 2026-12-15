<?php
/**
 * Model of the bs_store_alias table.
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

namespace BlazingSun\Store\Model;

/**
 * Search alias: when a visitor searches the alias (a common misspelling), the store searches "search" instead.
 */
final class Alias extends ObjectModel {

	/**
	 * Table description.
	 *
	 * @return array{table:string,primary:string,fields:array<string,array<string,mixed>>}
	 */
	public static function definition(): array {
		return array(
			'table'   => 'alias',
			'primary' => 'id_alias',
			'fields'  => array(
				'alias'  => array(
					'type'     => self::TYPE_STRING,
					'required' => true,
					'size'     => 64,
					'validate' => 'generic_name',
				),
				'search' => array(
					'type'     => self::TYPE_STRING,
					'required' => true,
					'size'     => 255,
					'validate' => 'generic_name',
				),
				'active' => array(
					'type'    => self::TYPE_BOOL,
					'default' => 1,
				),
			),
		);
	}
}
