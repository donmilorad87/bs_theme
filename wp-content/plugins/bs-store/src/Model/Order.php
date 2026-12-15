<?php
/**
 * Model of the bs_store_orders table.
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

namespace BlazingSun\Store\Model;

/**
 * An order: totals, addresses, carrier, payment and current status. Lines are OrderDetail rows; status changes go through Service\OrderStateService.
 */
final class Order extends ObjectModel {

	/**
	 * Table description.
	 *
	 * @return array{table:string,primary:string,fields:array<string,array<string,mixed>>}
	 */
	public static function definition(): array {
		return array(
			'table'   => 'orders',
			'primary' => 'id_order',
			'fields'  => array(
				'reference'                => array(
					'type' => self::TYPE_STRING,
					'size' => 9,
				),
				'id_shop_group'            => array(
					'type'    => self::TYPE_INT,
					'default' => 1,
				),
				'id_shop'                  => array(
					'type'    => self::TYPE_INT,
					'default' => 1,
				),
				'id_carrier'               => array( 'type' => self::TYPE_INT ),
				'id_customer'              => array(
					'type'     => self::TYPE_INT,
					'required' => true,
				),
				'id_cart'                  => array(
					'type'     => self::TYPE_INT,
					'required' => true,
				),
				'id_currency'              => array(
					'type'     => self::TYPE_INT,
					'required' => true,
				),
				'id_address_delivery'      => array( 'type' => self::TYPE_INT ),
				'id_address_invoice'       => array( 'type' => self::TYPE_INT ),
				'current_state'            => array( 'type' => self::TYPE_INT ),
				'secure_key'               => array(
					'type'    => self::TYPE_STRING,
					'size'    => 32,
					'default' => '-1',
				),
				'payment'                  => array(
					'type'     => self::TYPE_STRING,
					'required' => true,
					'size'     => 255,
					'validate' => 'generic_name',
				),
				'conversion_rate'          => array(
					'type'    => self::TYPE_FLOAT,
					'default' => 1.000000,
				),
				'module'                   => array(
					'type'     => self::TYPE_STRING,
					'required' => true,
					'size'     => 64,
				),
				'recyclable'               => array( 'type' => self::TYPE_BOOL ),
				'gift'                     => array( 'type' => self::TYPE_BOOL ),
				'gift_message'             => array(
					'type' => self::TYPE_STRING,
					'size' => 255,
				),
				'mobile_theme'             => array( 'type' => self::TYPE_BOOL ),
				'shipping_number'          => array(
					'type' => self::TYPE_STRING,
					'size' => 64,
				),
				'total_discounts'          => array( 'type' => self::TYPE_FLOAT ),
				'total_discounts_tax_incl' => array( 'type' => self::TYPE_FLOAT ),
				'total_discounts_tax_excl' => array( 'type' => self::TYPE_FLOAT ),
				'total_paid'               => array( 'type' => self::TYPE_FLOAT ),
				'total_paid_tax_incl'      => array( 'type' => self::TYPE_FLOAT ),
				'total_paid_tax_excl'      => array( 'type' => self::TYPE_FLOAT ),
				'total_paid_real'          => array( 'type' => self::TYPE_FLOAT ),
				'total_products'           => array( 'type' => self::TYPE_FLOAT ),
				'total_products_wt'        => array( 'type' => self::TYPE_FLOAT ),
				'total_shipping'           => array( 'type' => self::TYPE_FLOAT ),
				'total_shipping_tax_incl'  => array( 'type' => self::TYPE_FLOAT ),
				'total_shipping_tax_excl'  => array( 'type' => self::TYPE_FLOAT ),
				'carrier_tax_rate'         => array(
					'type'    => self::TYPE_FLOAT,
					'default' => 0.000,
				),
				'total_wrapping'           => array( 'type' => self::TYPE_FLOAT ),
				'total_wrapping_tax_incl'  => array( 'type' => self::TYPE_FLOAT ),
				'total_wrapping_tax_excl'  => array( 'type' => self::TYPE_FLOAT ),
				'round_mode'               => array(
					'type'    => self::TYPE_INT,
					'default' => 2,
				),
				'round_type'               => array(
					'type'    => self::TYPE_INT,
					'default' => 1,
				),
				'invoice_number'           => array( 'type' => self::TYPE_INT ),
				'delivery_number'          => array( 'type' => self::TYPE_INT ),
				'invoice_date'             => array( 'type' => self::TYPE_DATE ),
				'delivery_date'            => array( 'type' => self::TYPE_DATE ),
				'valid'                    => array( 'type' => self::TYPE_BOOL ),
				'date_add'                 => array( 'type' => self::TYPE_DATE ),
				'date_upd'                 => array( 'type' => self::TYPE_DATE ),
				'stock_reserved'           => array( 'type' => self::TYPE_BOOL ),
				'stock_shipped'            => array( 'type' => self::TYPE_BOOL ),
				'payment_fee'              => array( 'type' => self::TYPE_FLOAT ),
			),
		);
	}
}
