<?php
/**
 * Model of the bs_store_customization_field table.
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

namespace BlazingSun\Store\Model;

/**
 * One row of bs_store_customization_field.
 */
final class CustomizationField extends ObjectModel {

	/**
	 * Table description.
	 *
	 * @return array{table:string,primary:string,fields:array<string,array<string,mixed>>}
	 */
	public static function definition(): array {
		return array(
			'table'   => 'customization_field',
			'primary' => 'id_customization_field',
			'fields'  => array(
				'id_product' => array(
					'type'     => self::TYPE_INT,
					'required' => true,
				),
				'type'       => array( 'type' => self::TYPE_INT ),
				'required'   => array( 'type' => self::TYPE_BOOL ),
				'name'       => array(
					'type'     => self::TYPE_STRING,
					'required' => true,
					'size'     => 255,
				),
			),
		);
	}
}
