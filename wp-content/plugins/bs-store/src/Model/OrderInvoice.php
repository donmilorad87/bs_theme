<?php
/**
 * Model of the bs_store_order_invoice table.
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

namespace BlazingSun\Store\Model;

/**
 * An invoice of an order (number, totals, delivery slip number).
 */
final class OrderInvoice extends ObjectModel {

	/**
	 * Table description.
	 *
	 * @return array{table:string,primary:string,fields:array<string,array<string,mixed>>}
	 */
	public static function definition(): array {
		return array(
			'table'   => 'order_invoice',
			'primary' => 'id_order_invoice',
			'fields'  => array(
				'id_order'                        => array(
					'type'     => self::TYPE_INT,
					'required' => true,
				),
				'number'                          => array( 'type' => self::TYPE_INT ),
				'delivery_number'                 => array( 'type' => self::TYPE_INT ),
				'delivery_date'                   => array( 'type' => self::TYPE_DATE ),
				'total_discount_tax_excl'         => array( 'type' => self::TYPE_FLOAT ),
				'total_discount_tax_incl'         => array( 'type' => self::TYPE_FLOAT ),
				'total_paid_tax_excl'             => array( 'type' => self::TYPE_FLOAT ),
				'total_paid_tax_incl'             => array( 'type' => self::TYPE_FLOAT ),
				'total_products'                  => array( 'type' => self::TYPE_FLOAT ),
				'total_products_wt'               => array( 'type' => self::TYPE_FLOAT ),
				'total_shipping_tax_excl'         => array( 'type' => self::TYPE_FLOAT ),
				'total_shipping_tax_incl'         => array( 'type' => self::TYPE_FLOAT ),
				'shipping_tax_computation_method' => array( 'type' => self::TYPE_INT ),
				'total_wrapping_tax_excl'         => array( 'type' => self::TYPE_FLOAT ),
				'total_wrapping_tax_incl'         => array( 'type' => self::TYPE_FLOAT ),
				'shop_address'                    => array( 'type' => self::TYPE_HTML ),
				'invoice_address'                 => array( 'type' => self::TYPE_HTML ),
				'delivery_address'                => array( 'type' => self::TYPE_HTML ),
				'note'                            => array(
					'type' => self::TYPE_STRING,
					'size' => 255,
				),
				'date_add'                        => array( 'type' => self::TYPE_DATE ),
			),
		);
	}
}
