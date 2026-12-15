<?php
/**
 * Who is buying, where and how prices are shown: everything a price depends on besides the product.
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

namespace BlazingSun\Store\Service;

/**
 * Value object. PriceService builds one from the store settings; a caller that knows better (cart, order, admin preview) builds its own.
 */
final class PriceContext {

	public const DISPLAY_TAX_INCL = 0;
	public const DISPLAY_TAX_EXCL = 1;

	/**
	 * Constructor.
	 *
	 * @param int    $id_shop                     Shop.
	 * @param int    $id_currency                 Currency the price is wanted in.
	 * @param int    $default_currency            Default currency of the store: product prices are entered in it.
	 * @param float  $conversion_rate             Rate of $id_currency against the default currency.
	 * @param int    $id_country                  Country of the address taxes are worked out for.
	 * @param int    $id_state                    State of that address, 0 for none.
	 * @param string $postcode                    Postcode of that address.
	 * @param int    $id_group                    Customer group.
	 * @param float  $group_reduction             Discount of the group on every product, in percent.
	 * @param int    $price_display_method        DISPLAY_TAX_INCL or DISPLAY_TAX_EXCL (the group's setting).
	 * @param int    $id_customer                 Customer, 0 for a visitor.
	 * @param int    $id_cart                     Cart, 0 for none.
	 * @param int    $cart_quantity               Quantity of the product (all combinations together) already in the cart.
	 * @param bool   $qty_discount_on_combination BS_QTY_DISCOUNT_ON_COMBINATION: quantity discounts count each combination on its own.
	 * @param bool   $use_tax                     False when the store charges no tax at all.
	 * @param bool   $use_ecotax                  BS_USE_ECOTAX.
	 * @param string $priorities                  BS_SPECIFIC_PRICE_PRIORITIES, used for products without their own order.
	 * @param int    $precision                   Decimals the final prices are rounded to (the currency's).
	 * @param int    $round_mode                  BS_PRICE_ROUND_MODE, one of the Money::ROUND_* constants.
	 * @param string $now                         Current time, Y-m-d H:i:s; specific prices outside their dates are skipped.
	 */
	public function __construct(
		public readonly int $id_shop = 1,
		public readonly int $id_currency = 0,
		public readonly int $default_currency = 0,
		public readonly float $conversion_rate = 1.0,
		public readonly int $id_country = 0,
		public readonly int $id_state = 0,
		public readonly string $postcode = '',
		public readonly int $id_group = 0,
		public readonly float $group_reduction = 0.0,
		public readonly int $price_display_method = self::DISPLAY_TAX_INCL,
		public readonly int $id_customer = 0,
		public readonly int $id_cart = 0,
		public readonly int $cart_quantity = 0,
		public readonly bool $qty_discount_on_combination = false,
		public readonly bool $use_tax = true,
		public readonly bool $use_ecotax = false,
		public readonly string $priorities = SpecificPriceResolver::DEFAULT_PRIORITIES,
		public readonly int $precision = 2,
		public readonly int $round_mode = Money::ROUND_HALF_UP,
		public readonly string $now = ''
	) {}
}
