<?php
/**
 * Model of the bs_store_gender table (titles such as Mr. and Mrs.).
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

namespace BlazingSun\Store\Model;

/**
 * Title of a customer. type: 0 male, 1 female, 2 neutral.
 */
final class Gender extends ObjectModel {

	/**
	 * Table description.
	 *
	 * @return array{table:string,primary:string,fields:array<string,array<string,mixed>>}
	 */
	public static function definition(): array {
		return array(
			'table'   => 'gender',
			'primary' => 'id_gender',
			'fields'  => array(
				'name' => array(
					'type'     => self::TYPE_STRING,
					'required' => true,
					'size'     => 20,
					'validate' => 'generic_name',
				),
				'type' => array( 'type' => self::TYPE_INT ),
			),
		);
	}
}
