<?php
/**
 * Model of the bs_store_order_detail table.
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

namespace BlazingSun\Store\Model;

/**
 * One ordered line, copied from the cart when the order was placed.
 */
final class OrderDetail extends ObjectModel {

	/**
	 * Table description.
	 *
	 * @return array{table:string,primary:string,fields:array<string,array<string,mixed>>}
	 */
	public static function definition(): array {
		return array(
			'table'   => 'order_detail',
			'primary' => 'id_order_detail',
			'fields'  => array(
				'id_order'                      => array(
					'type'     => self::TYPE_INT,
					'required' => true,
				),
				'id_order_invoice'              => array( 'type' => self::TYPE_INT ),
				'id_warehouse'                  => array( 'type' => self::TYPE_INT ),
				'id_shop'                       => array( 'type' => self::TYPE_INT ),
				'product_id'                    => array(
					'type'     => self::TYPE_INT,
					'required' => true,
				),
				'product_attribute_id'          => array( 'type' => self::TYPE_INT ),
				'product_name'                  => array(
					'type'     => self::TYPE_STRING,
					'required' => true,
					'size'     => 255,
				),
				'product_quantity'              => array( 'type' => self::TYPE_INT ),
				'product_quantity_in_stock'     => array( 'type' => self::TYPE_INT ),
				'product_quantity_refunded'     => array( 'type' => self::TYPE_INT ),
				'product_quantity_return'       => array( 'type' => self::TYPE_INT ),
				'product_quantity_reinjected'   => array( 'type' => self::TYPE_INT ),
				'product_price'                 => array( 'type' => self::TYPE_FLOAT ),
				'reduction_percent'             => array(
					'type'    => self::TYPE_FLOAT,
					'default' => 0.00,
				),
				'reduction_amount'              => array( 'type' => self::TYPE_FLOAT ),
				'reduction_amount_tax_incl'     => array( 'type' => self::TYPE_FLOAT ),
				'reduction_amount_tax_excl'     => array( 'type' => self::TYPE_FLOAT ),
				'group_reduction'               => array(
					'type'    => self::TYPE_FLOAT,
					'default' => 0.00,
				),
				'product_quantity_discount'     => array( 'type' => self::TYPE_FLOAT ),
				'product_ean13'                 => array(
					'type' => self::TYPE_STRING,
					'size' => 13,
				),
				'product_upc'                   => array(
					'type' => self::TYPE_STRING,
					'size' => 12,
				),
				'product_reference'             => array(
					'type' => self::TYPE_STRING,
					'size' => 32,
				),
				'product_supplier_reference'    => array(
					'type' => self::TYPE_STRING,
					'size' => 32,
				),
				'product_weight'                => array( 'type' => self::TYPE_FLOAT ),
				'id_tax_rules_group'            => array( 'type' => self::TYPE_INT ),
				'tax_computation_method'        => array( 'type' => self::TYPE_INT ),
				'tax_name'                      => array(
					'type'     => self::TYPE_STRING,
					'size'     => 32,
					'validate' => 'generic_name',
				),
				'tax_rate'                      => array(
					'type'    => self::TYPE_FLOAT,
					'default' => 0.000,
				),
				'ecotax'                        => array( 'type' => self::TYPE_FLOAT ),
				'ecotax_tax_rate'               => array(
					'type'    => self::TYPE_FLOAT,
					'default' => 0.000,
				),
				'discount_quantity_applied'     => array( 'type' => self::TYPE_INT ),
				'download_hash'                 => array(
					'type'     => self::TYPE_STRING,
					'size'     => 255,
					'validate' => 'generic_name',
				),
				'download_nb'                   => array( 'type' => self::TYPE_INT ),
				'download_deadline'             => array( 'type' => self::TYPE_DATE ),
				'total_price_tax_incl'          => array( 'type' => self::TYPE_FLOAT ),
				'total_price_tax_excl'          => array( 'type' => self::TYPE_FLOAT ),
				'unit_price_tax_incl'           => array( 'type' => self::TYPE_FLOAT ),
				'unit_price_tax_excl'           => array( 'type' => self::TYPE_FLOAT ),
				'total_shipping_price_tax_incl' => array( 'type' => self::TYPE_FLOAT ),
				'total_shipping_price_tax_excl' => array( 'type' => self::TYPE_FLOAT ),
				'purchase_supplier_price'       => array( 'type' => self::TYPE_FLOAT ),
				'original_product_price'        => array( 'type' => self::TYPE_FLOAT ),
				'original_wholesale_price'      => array( 'type' => self::TYPE_FLOAT ),
			),
		);
	}
}
