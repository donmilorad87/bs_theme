<?php
/**
 * What the orders need from the vouchers (cart rules).
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

namespace BlazingSun\Store\Service;

use BlazingSun\Store\Model\CartRule;

/**
 * Implemented by CartRuleSource, which hands the calls to Service\CartRuleService; tests use a fake.
 */
interface CartRuleSourceInterface {

	/**
	 * Vouchers of a cart with the amount each takes off.
	 *
	 * @param int $id_cart Cart.
	 * @return array<int,array{id_cart_rule:int,name:string,code:string,value_tax_excl:float,value_tax_incl:float,free_shipping:bool}>
	 */
	public function discounts_for_cart( int $id_cart ): array;

	/**
	 * Counts a voucher as used by an order.
	 *
	 * @param int   $id_cart_rule   Voucher.
	 * @param int   $id_customer    Customer.
	 * @param int   $id_order       Order.
	 * @param float $value_tax_incl Amount it took off.
	 * @return CartRule|null The new voucher for the rest of a partly used one, null for none.
	 */
	public function mark_used( int $id_cart_rule, int $id_customer, int $id_order, float $value_tax_incl ): ?CartRule;
}
