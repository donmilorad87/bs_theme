<?php
/**
 * Model of the bs_store_attribute table.
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

namespace BlazingSun\Store\Model;

/**
 * One value of an attribute group (S, M, L; Red, Blue…).
 */
final class Attribute extends ObjectModel {

	/**
	 * Table description.
	 *
	 * @return array{table:string,primary:string,fields:array<string,array<string,mixed>>}
	 */
	public static function definition(): array {
		return array(
			'table'   => 'attribute',
			'primary' => 'id_attribute',
			'fields'  => array(
				'id_attribute_group' => array(
					'type'     => self::TYPE_INT,
					'required' => true,
				),
				'name'               => array(
					'type'     => self::TYPE_STRING,
					'required' => true,
					'size'     => 128,
					'validate' => 'generic_name',
				),
				'color'              => array(
					'type'     => self::TYPE_STRING,
					'size'     => 32,
					'validate' => 'color',
				),
				'position'           => array( 'type' => self::TYPE_INT ),
			),
		);
	}
}
