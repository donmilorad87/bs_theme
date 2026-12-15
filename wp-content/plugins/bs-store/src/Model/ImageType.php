<?php
/**
 * Model of the bs_store_image_type table.
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

namespace BlazingSun\Store\Model;

/**
 * Image type: a box (width × height) and the entities whose images are made in that size. Registered as the
 * WordPress image size bs-store-<name> (Service\Images\ImageSizes).
 */
final class ImageType extends ObjectModel {

	/**
	 * Table description.
	 *
	 * @return array{table:string,primary:string,fields:array<string,array<string,mixed>>}
	 */
	public static function definition(): array {
		$side = array(
			'type'     => self::TYPE_INT,
			'required' => true,
			'validate' => 'unsigned',
		);

		return array(
			'table'   => 'image_type',
			'primary' => 'id_image_type',
			'fields'  => array(
				'name'                 => array(
					'type'     => self::TYPE_STRING,
					'required' => true,
					'size'     => 64,
					'validate' => 'link_rewrite',
				),
				'width'                => $side,
				'height'               => $side,
				'products'             => array( 'type' => self::TYPE_BOOL ),
				'categories'           => array( 'type' => self::TYPE_BOOL ),
				'manufacturers'        => array( 'type' => self::TYPE_BOOL ),
				'suppliers'            => array( 'type' => self::TYPE_BOOL ),
				'stores'               => array( 'type' => self::TYPE_BOOL ),
				'id_image_type_parent' => array( 'type' => self::TYPE_INT ),
			),
		);
	}

	/**
	 * Every type as plain rows, for Service\Images\ImageSizes.
	 *
	 * @return array<int,array<string,mixed>>
	 */
	public static function rows(): array {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- a handful of rows, read once per request by StoreImages.
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i ORDER BY id_image_type', self::table() ), ARRAY_A );

		return is_array( $rows ) ? $rows : array();
	}
}
