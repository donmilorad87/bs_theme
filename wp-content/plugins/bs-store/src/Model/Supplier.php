<?php
/**
 * Model of the bs_store_supplier table.
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

namespace BlazingSun\Store\Model;

/**
 * Supplier the shop buys products from. id_image is the media-library id of its logo.
 */
final class Supplier extends ObjectModel {

	/**
	 * Table description.
	 *
	 * @return array{table:string,primary:string,fields:array<string,array<string,mixed>>}
	 */
	public static function definition(): array {
		$meta = array(
			'type'     => self::TYPE_STRING,
			'size'     => 255,
			'validate' => 'generic_name',
		);

		return array(
			'table'   => 'supplier',
			'primary' => 'id_supplier',
			'fields'  => array(
				'name'             => array(
					'type'     => self::TYPE_STRING,
					'required' => true,
					'size'     => 64,
					'validate' => 'catalog_name',
				),
				'description'      => array( 'type' => self::TYPE_HTML ),
				'id_image'         => array( 'type' => self::TYPE_INT ),
				'meta_title'       => array( 'size' => 128 ) + $meta,
				'meta_keywords'    => $meta,
				'meta_description' => $meta,
				'active'           => array( 'type' => self::TYPE_BOOL ),
				'date_add'         => array( 'type' => self::TYPE_DATE ),
				'date_upd'         => array( 'type' => self::TYPE_DATE ),
			),
		);
	}
}
