<?php
/**
 * Model of the bs_store_cart_rule table.
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

namespace BlazingSun\Store\Model;

/**
 * One row of bs_store_cart_rule: a voucher (with a code) or a discount the cart gets by itself (no code).
 * reduction_product: 0 = the order without shipping, > 0 = that product, -1 = the cheapest product of the selection,
 * -2 = the selected products. Restrictions live in the bs_store_cart_rule_* link tables (Service\CartRuleService).
 */
final class CartRule extends ObjectModel {

	public const APPLY_ORDER    = 0;
	public const APPLY_CHEAPEST = -1;
	public const APPLY_SELECTED = -2;

	/**
	 * Table description.
	 *
	 * @return array{table:string,primary:string,fields:array<string,array<string,mixed>>}
	 */
	public static function definition(): array {
		return array(
			'table'   => 'cart_rule',
			'primary' => 'id_cart_rule',
			'fields'  => array(
				'id_customer'                        => array( 'type' => self::TYPE_INT ),
				'date_from'                          => array( 'type' => self::TYPE_DATE ),
				'date_to'                            => array( 'type' => self::TYPE_DATE ),
				'description'                        => array( 'type' => self::TYPE_STRING ),
				'quantity'                           => array(
					'type'    => self::TYPE_INT,
					'default' => 1,
				),
				'quantity_per_user'                  => array(
					'type'    => self::TYPE_INT,
					'default' => 1,
				),
				'priority'                           => array(
					'type'    => self::TYPE_INT,
					'default' => 1,
				),
				'partial_use'                        => array(
					'type'    => self::TYPE_BOOL,
					'default' => 1,
				),
				'code'                               => array(
					'type' => self::TYPE_STRING,
					'size' => 254,
				),
				'minimum_amount'                     => array( 'type' => self::TYPE_FLOAT ),
				'minimum_amount_tax'                 => array( 'type' => self::TYPE_BOOL ),
				'minimum_amount_currency'            => array( 'type' => self::TYPE_INT ),
				'minimum_amount_shipping'            => array( 'type' => self::TYPE_BOOL ),
				'country_restriction'                => array( 'type' => self::TYPE_BOOL ),
				'carrier_restriction'                => array( 'type' => self::TYPE_BOOL ),
				'group_restriction'                  => array( 'type' => self::TYPE_BOOL ),
				'cart_rule_restriction'              => array( 'type' => self::TYPE_BOOL ),
				'product_restriction'                => array( 'type' => self::TYPE_BOOL ),
				'minimum_amount_product_restriction' => array( 'type' => self::TYPE_BOOL ),
				'shop_restriction'                   => array( 'type' => self::TYPE_BOOL ),
				'free_shipping'                      => array( 'type' => self::TYPE_BOOL ),
				'reduction_percent'                  => array( 'type' => self::TYPE_FLOAT ),
				'reduction_max'                      => array( 'type' => self::TYPE_FLOAT ),
				'reduction_max_tax'                  => array( 'type' => self::TYPE_BOOL ),
				'reduction_max_currency'             => array( 'type' => self::TYPE_INT ),
				'reduction_amount'                   => array( 'type' => self::TYPE_FLOAT ),
				'reduction_tax'                      => array( 'type' => self::TYPE_BOOL ),
				'reduction_currency'                 => array( 'type' => self::TYPE_INT ),
				'reduction_product'                  => array( 'type' => self::TYPE_INT ),
				'gift_product'                       => array( 'type' => self::TYPE_INT ),
				'gift_product_attribute'             => array( 'type' => self::TYPE_INT ),
				'highlight'                          => array( 'type' => self::TYPE_BOOL ),
				'active'                             => array(
					'type'    => self::TYPE_BOOL,
					'default' => 1,
				),
				'date_add'                           => array( 'type' => self::TYPE_DATE ),
				'date_upd'                           => array( 'type' => self::TYPE_DATE ),
				'name'                               => array(
					'type'     => self::TYPE_STRING,
					'required' => true,
					'size'     => 254,
				),
			),
		);
	}
}
