<?php
/**
 * Model of the bs_store_product_download table.
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

namespace BlazingSun\Store\Model;

/**
 * One row of bs_store_product_download.
 */
final class ProductDownload extends ObjectModel {

	/**
	 * Table description.
	 *
	 * @return array{table:string,primary:string,fields:array<string,array<string,mixed>>}
	 */
	public static function definition(): array {
		return array(
			'table'   => 'product_download',
			'primary' => 'id_product_download',
			'fields'  => array(
				'id_product'         => array(
					'type'     => self::TYPE_INT,
					'required' => true,
				),
				'display_filename'   => array(
					'type'     => self::TYPE_STRING,
					'size'     => 255,
					'validate' => 'generic_name',
				),
				'filename'           => array(
					'type' => self::TYPE_STRING,
					'size' => 255,
				),
				'date_add'           => array( 'type' => self::TYPE_DATE ),
				'date_expiration'    => array( 'type' => self::TYPE_DATE ),
				'nb_days_accessible' => array( 'type' => self::TYPE_INT ),
				'nb_downloadable'    => array(
					'type'    => self::TYPE_INT,
					'default' => 1,
				),
				'active'             => array(
					'type'    => self::TYPE_BOOL,
					'default' => 1,
				),
				'is_shareable'       => array( 'type' => self::TYPE_BOOL ),
				'id_attachment'      => array( 'type' => self::TYPE_INT ),
			),
		);
	}
}
