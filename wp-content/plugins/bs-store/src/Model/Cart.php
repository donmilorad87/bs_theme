<?php
/**
 * Model of the bs_store_cart table.
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

namespace BlazingSun\Store\Model;

/**
 * One row of bs_store_cart. Its lines are in bs_store_cart_product (Model\CartProduct); secure_key is the random
 * token the visitor's cookie must carry besides the id.
 */
final class Cart extends ObjectModel {

	/**
	 * Table description.
	 *
	 * @return array{table:string,primary:string,fields:array<string,array<string,mixed>>}
	 */
	public static function definition(): array {
		return array(
			'table'   => 'cart',
			'primary' => 'id_cart',
			'fields'  => array(
				'id_shop_group'           => array(
					'type'    => self::TYPE_INT,
					'default' => 1,
				),
				'id_shop'                 => array(
					'type'    => self::TYPE_INT,
					'default' => 1,
				),
				'id_carrier'              => array( 'type' => self::TYPE_INT ),
				'delivery_option'         => array( 'type' => self::TYPE_STRING ),
				'id_address_delivery'     => array( 'type' => self::TYPE_INT ),
				'id_address_invoice'      => array( 'type' => self::TYPE_INT ),
				'id_currency'             => array( 'type' => self::TYPE_INT ),
				'id_customer'             => array( 'type' => self::TYPE_INT ),
				'id_guest'                => array( 'type' => self::TYPE_INT ),
				'secure_key'              => array(
					'type'    => self::TYPE_STRING,
					'size'    => 32,
					'default' => '-1',
				),
				'recyclable'              => array(
					'type'    => self::TYPE_BOOL,
					'default' => 1,
				),
				'gift'                    => array( 'type' => self::TYPE_BOOL ),
				'gift_message'            => array(
					'type' => self::TYPE_STRING,
					'size' => 255,
				),
				'mobile_theme'            => array( 'type' => self::TYPE_BOOL ),
				'allow_seperated_package' => array( 'type' => self::TYPE_BOOL ),
				'use_store_credit'        => array( 'type' => self::TYPE_BOOL ),
				'date_add'                => array( 'type' => self::TYPE_DATE ),
				'date_upd'                => array( 'type' => self::TYPE_DATE ),
			),
		);
	}
}
