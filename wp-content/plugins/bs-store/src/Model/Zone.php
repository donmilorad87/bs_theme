<?php
/**
 * Model of the bs_store_zone table.
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

namespace BlazingSun\Store\Model;

/**
 * Shipping and tax zone.
 */
final class Zone extends ObjectModel {

	/**
	 * Table description.
	 *
	 * @return array{table:string,primary:string,fields:array<string,array<string,mixed>>}
	 */
	public static function definition(): array {
		return array(
			'table'   => 'zone',
			'primary' => 'id_zone',
			'fields'  => array(
				'name'   => array(
					'type'     => self::TYPE_STRING,
					'required' => true,
					'size'     => 64,
					'validate' => 'generic_name',
				),
				'active' => array( 'type' => self::TYPE_BOOL ),
			),
		);
	}
}
