<?php
/**
 * Vouchers for the orders, through Service\CartRuleService when the store has it.
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

namespace BlazingSun\Store\Service;

use BlazingSun\Store\Model\CartRule;

/**
 * Without a voucher service (null) orders simply have no vouchers.
 */
final class CartRuleSource implements CartRuleSourceInterface {

	/**
	 * Constructor.
	 *
	 * @param object|null $service A CartRuleService (discounts_for_cart(), mark_used()), null for none.
	 */
	public function __construct( private readonly ?object $service ) {}

	/**
	 * Vouchers of a cart.
	 *
	 * @param int $id_cart Cart.
	 * @return array<int,array{id_cart_rule:int,name:string,code:string,value_tax_excl:float,value_tax_incl:float,free_shipping:bool}>
	 */
	public function discounts_for_cart( int $id_cart ): array {
		if ( null === $this->service || ! method_exists( $this->service, 'discounts_for_cart' ) ) {
			return array();
		}
		$discounts = $this->service->discounts_for_cart( $id_cart );

		return is_array( $discounts ) ? array_values( $discounts ) : array();
	}

	/**
	 * Counts a voucher as used.
	 *
	 * @param int   $id_cart_rule   Voucher.
	 * @param int   $id_customer    Customer.
	 * @param int   $id_order       Order.
	 * @param float $value_tax_incl Amount it took off.
	 * @return CartRule|null The voucher for the rest of a partly used one, null for none.
	 */
	public function mark_used( int $id_cart_rule, int $id_customer, int $id_order, float $value_tax_incl ): ?CartRule {
		if ( null === $this->service || ! method_exists( $this->service, 'mark_used' ) ) {
			return null;
		}
		$remainder = $this->service->mark_used( $id_cart_rule, $id_customer, $id_order, $value_tax_incl );

		return $remainder instanceof CartRule ? $remainder : null;
	}
}
