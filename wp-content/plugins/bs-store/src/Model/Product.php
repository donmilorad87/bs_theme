<?php
/**
 * Model of the bs_store_product table.
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

namespace BlazingSun\Store\Model;

/**
 * One row of bs_store_product.
 */
final class Product extends ObjectModel {

	/**
	 * Table description.
	 *
	 * @return array{table:string,primary:string,fields:array<string,array<string,mixed>>}
	 */
	public static function definition(): array {
		return array(
			'table'   => 'product',
			'primary' => 'id_product',
			'fields'  => array(
				'id_supplier'               => array( 'type' => self::TYPE_INT ),
				'id_manufacturer'           => array( 'type' => self::TYPE_INT ),
				'id_category_default'       => array( 'type' => self::TYPE_INT ),
				'id_shop_default'           => array(
					'type'    => self::TYPE_INT,
					'default' => 1,
				),
				'id_tax_rules_group'        => array( 'type' => self::TYPE_INT ),
				'on_sale'                   => array( 'type' => self::TYPE_BOOL ),
				'online_only'               => array( 'type' => self::TYPE_BOOL ),
				'ean13'                     => array(
					'type' => self::TYPE_STRING,
					'size' => 13,
				),
				'upc'                       => array(
					'type' => self::TYPE_STRING,
					'size' => 12,
				),
				'ecotax'                    => array( 'type' => self::TYPE_FLOAT ),
				'quantity'                  => array( 'type' => self::TYPE_INT ),
				'minimal_quantity'          => array(
					'type'    => self::TYPE_INT,
					'default' => 1,
				),
				'price'                     => array( 'type' => self::TYPE_FLOAT ),
				'wholesale_price'           => array( 'type' => self::TYPE_FLOAT ),
				'unity'                     => array(
					'type' => self::TYPE_STRING,
					'size' => 255,
				),
				'unit_price_ratio'          => array( 'type' => self::TYPE_FLOAT ),
				'additional_shipping_cost'  => array( 'type' => self::TYPE_FLOAT ),
				'reference'                 => array(
					'type' => self::TYPE_STRING,
					'size' => 32,
				),
				'supplier_reference'        => array(
					'type' => self::TYPE_STRING,
					'size' => 32,
				),
				'location'                  => array(
					'type' => self::TYPE_STRING,
					'size' => 32,
				),
				'width'                     => array( 'type' => self::TYPE_FLOAT ),
				'height'                    => array( 'type' => self::TYPE_FLOAT ),
				'depth'                     => array( 'type' => self::TYPE_FLOAT ),
				'weight'                    => array( 'type' => self::TYPE_FLOAT ),
				'out_of_stock'              => array(
					'type'    => self::TYPE_INT,
					'default' => 2,
				),
				'quantity_discount'         => array( 'type' => self::TYPE_BOOL ),
				'customizable'              => array( 'type' => self::TYPE_INT ),
				'uploadable_files'          => array( 'type' => self::TYPE_INT ),
				'text_fields'               => array( 'type' => self::TYPE_INT ),
				'active'                    => array( 'type' => self::TYPE_BOOL ),
				'redirect_type'             => array(
					'type' => self::TYPE_STRING,
					'size' => 255,
				),
				'id_product_redirected'     => array( 'type' => self::TYPE_INT ),
				'available_for_order'       => array(
					'type'    => self::TYPE_BOOL,
					'default' => 1,
				),
				'available_date'            => array( 'type' => self::TYPE_DATE ),
				'condition'                 => array(
					'type'     => self::TYPE_STRING,
					'size'     => 255,
					'validate' => 'generic_name',
					'default'  => 'new',
				),
				'show_price'                => array(
					'type'    => self::TYPE_BOOL,
					'default' => 1,
				),
				'indexed'                   => array( 'type' => self::TYPE_BOOL ),
				'visibility'                => array(
					'type'    => self::TYPE_STRING,
					'size'    => 255,
					'default' => 'both',
				),
				'cache_is_pack'             => array( 'type' => self::TYPE_BOOL ),
				'cache_has_attachments'     => array( 'type' => self::TYPE_BOOL ),
				'is_virtual'                => array( 'type' => self::TYPE_BOOL ),
				'cache_default_attribute'   => array( 'type' => self::TYPE_INT ),
				'date_add'                  => array( 'type' => self::TYPE_DATE ),
				'date_upd'                  => array( 'type' => self::TYPE_DATE ),
				'advanced_stock_management' => array( 'type' => self::TYPE_BOOL ),
				'pack_stock_type'           => array(
					'type'    => self::TYPE_INT,
					'default' => 3,
				),
				'pack_type'                 => array( 'type' => self::TYPE_INT ),
				'pack_dynamic'              => array( 'type' => self::TYPE_BOOL ),
				'hs_code'                   => array(
					'type' => self::TYPE_STRING,
					'size' => 12,
				),
				'country_of_origin'         => array( 'type' => self::TYPE_INT ),
				'age_verification'          => array( 'type' => self::TYPE_BOOL ),
				'dangerous_goods'           => array( 'type' => self::TYPE_BOOL ),
				'un_number'                 => array(
					'type' => self::TYPE_STRING,
					'size' => 4,
				),
				'hazard_class'              => array(
					'type' => self::TYPE_STRING,
					'size' => 8,
				),
				'packing_group'             => array(
					'type' => self::TYPE_STRING,
					'size' => 255,
				),
				'description'               => array( 'type' => self::TYPE_HTML ),
				'description_short'         => array( 'type' => self::TYPE_HTML ),
				'link_rewrite'              => array(
					'type'     => self::TYPE_STRING,
					'required' => true,
					'size'     => 128,
					'validate' => 'link_rewrite',
				),
				'meta_description'          => array(
					'type'     => self::TYPE_STRING,
					'size'     => 255,
					'validate' => 'generic_name',
				),
				'meta_keywords'             => array(
					'type'     => self::TYPE_STRING,
					'size'     => 255,
					'validate' => 'generic_name',
				),
				'meta_title'                => array(
					'type'     => self::TYPE_STRING,
					'size'     => 128,
					'validate' => 'generic_name',
				),
				'name'                      => array(
					'type'     => self::TYPE_STRING,
					'required' => true,
					'size'     => 128,
					'validate' => 'catalog_name',
				),
				'available_now'             => array(
					'type'     => self::TYPE_STRING,
					'size'     => 255,
					'validate' => 'generic_name',
				),
				'available_later'           => array(
					'type' => self::TYPE_STRING,
					'size' => 255,
				),
			),
		);
	}

	/**
	 * Tables holding rows of one product: table => column with the product id.
	 */
	public const LINK_TABLES = array(
		'category_product'           => 'id_product',
		'feature_product'            => 'id_product',
		'image'                      => 'id_product',
		'product_attribute'          => 'id_product',
		'accessory'                  => 'id_product_1',
		'pack'                       => 'id_product_pack',
		'product_carrier'            => 'id_product',
		'specific_price'             => 'id_product',
		'specific_price_priority'    => 'id_product',
		'product_supplier'           => 'id_product',
		'customization_field'        => 'id_product',
		'product_download'           => 'id_product',
		'stock_available'            => 'id_product',
		'product_tag'                => 'id_product',
		'product_attachment'         => 'id_product',
		'warehouse_product_location' => 'id_product',
	);

	/**
	 * Deletes the product and every row attached to it; other products drop it from their accessories and packs.
	 * The media-library files of its images stay in the media library.
	 */
	public function delete(): bool {
		global $wpdb;
		$id = $this->id();
		if ( 0 === $id ) {
			return false;
		}
		$t = static fn( string $table ): string => $wpdb->prefix . 'bs_store_' . $table;
		// Rows hanging off the product's combinations, images and typed feature values go first, while the joins still find them.
		$queries = array(
			$wpdb->prepare( 'DELETE l FROM %i l JOIN %i pa ON pa.id_product_attribute = l.id_product_attribute WHERE pa.id_product = %d', $t( 'product_attribute_combination' ), $t( 'product_attribute' ), $id ),
			$wpdb->prepare( 'DELETE l FROM %i l JOIN %i pa ON pa.id_product_attribute = l.id_product_attribute WHERE pa.id_product = %d', $t( 'product_attribute_image' ), $t( 'product_attribute' ), $id ),
			$wpdb->prepare( 'DELETE fv FROM %i fv JOIN %i fp ON fp.id_feature_value = fv.id_feature_value WHERE fp.id_product = %d AND fv.custom = 1', $t( 'feature_value' ), $t( 'feature_product' ), $id ),
			$wpdb->prepare( 'DELETE FROM %i WHERE id_product_2 = %d', $t( 'accessory' ), $id ),
			$wpdb->prepare( 'DELETE FROM %i WHERE id_product_item = %d', $t( 'pack' ), $id ),
		);
		foreach ( self::LINK_TABLES as $table => $column ) {
			$queries[] = $wpdb->prepare( 'DELETE FROM %i WHERE %i = %d', $t( $table ), $column, $id );
		}
		$done = true;
		foreach ( $queries as $query ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared -- custom tables; every query is prepared above.
			$done = false !== $wpdb->query( $query ) && $done;
		}
		if ( ! $done ) {
			// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- a failed write must leave a trace.
			error_log( '[bs-store] Deleting the rows of product ' . $id . ' failed: ' . $wpdb->last_error );
		}

		return parent::delete() && $done;
	}
}
