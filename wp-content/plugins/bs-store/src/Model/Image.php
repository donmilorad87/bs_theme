<?php
/**
 * Model of the bs_store_image table.
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

namespace BlazingSun\Store\Model;

/**
 * One row of bs_store_image.
 */
final class Image extends ObjectModel {

	/**
	 * Table description.
	 *
	 * @return array{table:string,primary:string,fields:array<string,array<string,mixed>>}
	 */
	public static function definition(): array {
		return array(
			'table'   => 'image',
			'primary' => 'id_image',
			'fields'  => array(
				'id_product'    => array(
					'type'     => self::TYPE_INT,
					'required' => true,
				),
				'position'      => array( 'type' => self::TYPE_INT ),
				'cover'         => array( 'type' => self::TYPE_BOOL ),
				'legend'        => array(
					'type'     => self::TYPE_STRING,
					'size'     => 128,
					'validate' => 'generic_name',
				),
				'id_attachment' => array( 'type' => self::TYPE_INT ),
			),
		);
	}
}
