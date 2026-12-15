<?php
/**
 * What cart rules take off a cart, without and with tax.
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

namespace BlazingSun\Store\Service;

use BlazingSun\Store\Model\CartRule;

/**
 * Pure: no database, no hooks. Amounts are in the cart's currency.
 *
 * Rule: the cart_rule columns plus id_cart_rule and product_groups (see CartRuleValidator).
 * Line: id_product, id_product_attribute, quantity, price_excl / price_incl (unit), total_excl / total_incl, and the
 *   facts CartRuleValidator::selected_products() reads.
 * Cart: id_currency, rates (id_currency => conversion rate).
 * Settings (optional): precision int (2), round_mode Money::ROUND_* (half up), round_type CartCalculator::ROUND_* (per line).
 *
 * Each rule is valued as thirty bees' CartRule::getContextualValue() does, once without and once with tax:
 * - a percentage on the order is taken on the products total less the free gifts in the cart, whatever other rules
 *   take off; on one product, on the cheapest selected product (one unit) or on the selected products likewise;
 * - an amount is converted to the cart's currency; with the tax treatment asked for it is capped at the products
 *   total, otherwise it is converted with the average tax rate of the products (with the product's own rate for a
 *   specific product); then it is capped at what the amounts of the rules before it (priority order) left;
 * - the maximum discount caps the discount; a free gift is worth one unit of its product.
 * Values are rounded to 6 decimals, the discount to the currency's precision with the round type "per line" (thirty
 * bees). The sum of all values is capped at the products total by CartCalculator (thirty bees' Cart::getOrderTotal());
 * free shipping has no value here: CartCalculator takes the shipping off when a discount carries free_shipping.
 */
final class CartRuleCalculator {

	/** thirty bees' database precision for amounts. */
	private const PRECISION = 6;

	/**
	 * Constructor.
	 *
	 * @param array<string,int> $settings See the class description.
	 */
	public function __construct( private readonly array $settings = array() ) {}

	/**
	 * Value of each rule, in priority order.
	 *
	 * @param array<int,array<string,mixed>> $rules Rules in the cart.
	 * @param array<int,array<string,mixed>> $lines Cart lines.
	 * @param array<string,mixed>            $cart  Cart currency and rates.
	 * @return array<int,array{id_cart_rule:int,value_tax_excl:float,value_tax_incl:float,free_shipping:bool}>
	 */
	public function values( array $rules, array $lines, array $cart ): array {
		usort( $rules, static fn( array $a, array $b ): int => array( (int) $a['priority'], (int) $a['id_cart_rule'] ) <=> array( (int) $b['priority'], (int) $b['id_cart_rule'] ) );
		$context = array(
			'rules'    => $rules,
			'lines'    => $lines,
			'cart'     => $cart,
			'products' => array( $this->sum( $lines, 'total_excl' ), $this->sum( $lines, 'total_incl' ) ),
		);
		$values  = array();
		foreach ( $rules as $rule ) {
			$values[] = array(
				'id_cart_rule'   => (int) $rule['id_cart_rule'],
				'value_tax_excl' => $this->value( $rule, false, $context ),
				'value_tax_incl' => $this->value( $rule, true, $context ),
				'free_shipping'  => ! empty( $rule['free_shipping'] ),
			);
		}

		return $values;
	}

	/**
	 * What is left of a fixed-amount voucher after an order (partial use), as thirty bees works it out: the vouchers
	 * before it plus its full value, less the products of the order; free shipping is part of the value and taken
	 * back out when the rest covers it. All amounts in the voucher's tax treatment and the order's currency.
	 *
	 * @param float $amount        Voucher amount.
	 * @param float $previous      Value of the order's vouchers before this one.
	 * @param float $products      Products total of the order.
	 * @param float $shipping      Shipping of the order.
	 * @param bool  $free_shipping Whether the voucher gives free shipping.
	 */
	public function remainder( float $amount, float $previous, float $products, float $shipping, bool $free_shipping ): float {
		$rest = $previous + $amount + ( $free_shipping ? $shipping : 0.0 ) - $products;
		if ( $free_shipping && $rest >= $shipping ) {
			$rest -= $shipping;
		}

		return max( 0.0, $this->round( $rest ) );
	}

	/**
	 * Value of one rule, without or with tax.
	 *
	 * @param array<string,mixed> $rule    Rule.
	 * @param bool                $tax     With tax.
	 * @param array<string,mixed> $context Rules, lines, cart, products totals.
	 */
	private function value( array $rule, bool $tax, array $context ): float {
		$reduction = 0.0;
		if ( (float) $rule['reduction_percent'] > 0.0 || (float) $rule['reduction_amount'] > 0.0 ) {
			$reduction = $this->percentage( $rule, $tax, $context );
			if ( (float) $rule['reduction_amount'] > 0.0 ) {
				$reduction = min( $reduction + $this->amount( $rule, $tax, $context ), $this->left_by_amounts_before( $rule, $tax, $context ) );
			}
			$maximum = (float) ( $rule['reduction_max'] ?? 0 );
			if ( $maximum > 0.0 ) {
				$maximum   = $this->with_tax_as( $this->converted( $maximum, (int) ( $rule['reduction_max_currency'] ?? 0 ), $context['cart'] ), ! empty( $rule['reduction_max_tax'] ), $tax, $context );
				$reduction = min( $reduction, $maximum );
			}
			if ( CartCalculator::ROUND_LINE === (int) ( $this->settings['round_type'] ?? CartCalculator::ROUND_LINE ) ) {
				$reduction = $this->round( $reduction );
			}
		}

		return round( $reduction + $this->gift( $rule, $context['lines'], $tax ), self::PRECISION );
	}

	/**
	 * The percentage part of a rule.
	 *
	 * @param array<string,mixed> $rule    Rule.
	 * @param bool                $tax     With tax.
	 * @param array<string,mixed> $context Context.
	 */
	private function percentage( array $rule, bool $tax, array $context ): float {
		$percent = (float) $rule['reduction_percent'];
		if ( $percent <= 0.0 ) {
			return 0.0;
		}
		$target = (int) $rule['reduction_product'];
		$total  = $tax ? 'total_incl' : 'total_excl';
		if ( $target > 0 ) {
			$value = 0.0;
			foreach ( $this->lines_of( $context['lines'], $target ) as $line ) {
				$value += round( (float) $line[ $total ] * $percent / 100, self::PRECISION );
			}

			return $value;
		}
		$base = match ( $target ) {
			CartRule::APPLY_CHEAPEST => $this->cheapest( $rule, $context['lines'], $tax ),
			CartRule::APPLY_SELECTED => $this->sum( $this->selected( $rule, $context['lines'] ), $total ),
			default                  => $context['products'][ $tax ? 1 : 0 ] - $this->gifts( $tax, $context ),
		};

		return round( $base * $percent / 100, self::PRECISION );
	}

	/**
	 * The amount part of a rule, before the cap of the rules before it.
	 *
	 * @param array<string,mixed> $rule    Rule.
	 * @param bool                $tax     With tax.
	 * @param array<string,mixed> $context Context.
	 */
	private function amount( array $rule, bool $tax, array $context ): float {
		$amount   = $this->converted( (float) $rule['reduction_amount'], (int) $rule['reduction_currency'], $context['cart'] );
		$with_tax = ! empty( $rule['reduction_tax'] );
		$target   = (int) $rule['reduction_product'];
		if ( $with_tax === $tax ) {
			return min( $amount, $context['products'][ $tax ? 1 : 0 ] );
		}
		if ( $target > 0 ) {
			$value = 0.0;
			foreach ( $this->lines_of( $context['lines'], $target ) as $line ) {
				$rate   = (float) $line['price_excl'] > 0.0 ? ( (float) $line['price_incl'] - (float) $line['price_excl'] ) / (float) $line['price_excl'] : 0.0;
				$value += round( $with_tax ? $amount / ( 1 + $rate ) : $amount * ( 1 + $rate ), self::PRECISION );
			}

			return $value;
		}
		// thirty bees gives nothing here for the cheapest / selected products (its back office does not offer it).
		return CartRule::APPLY_ORDER === $target ? $this->with_tax_as( min( $amount, $context['products'][ $with_tax ? 1 : 0 ] ), $with_tax, $tax, $context ) : 0.0;
	}

	/**
	 * What the products total leaves after the amounts of the rules before this one (priority order). Their raw
	 * amount counts, as in thirty bees (no currency conversion).
	 *
	 * @param array<string,mixed> $rule    Rule.
	 * @param bool                $tax     With tax.
	 * @param array<string,mixed> $context Context.
	 */
	private function left_by_amounts_before( array $rule, bool $tax, array $context ): float {
		$left = $context['products'][ $tax ? 1 : 0 ];
		foreach ( $context['rules'] as $before ) {
			if ( (int) $before['id_cart_rule'] === (int) $rule['id_cart_rule'] ) {
				break;
			}
			$left = max( 0.0, $left - $this->with_tax_as( (float) $before['reduction_amount'], ! empty( $before['reduction_tax'] ), $tax, $context ) );
		}

		return $left;
	}

	/**
	 * An amount given with or without tax, turned into the wanted treatment with the products' average tax rate.
	 *
	 * @param float               $amount   Amount.
	 * @param bool                $with_tax Whether the amount includes tax.
	 * @param bool                $tax      Whether the result must include tax.
	 * @param array<string,mixed> $context  Context.
	 */
	private function with_tax_as( float $amount, bool $with_tax, bool $tax, array $context ): float {
		if ( $with_tax === $tax ) {
			return $amount;
		}
		[ $excl, $incl ] = $context['products'];
		$rate            = $excl > 0.0 && $incl !== $excl ? ( $incl - $excl ) / $excl : 0.0;

		return round( $with_tax ? $amount / ( 1 + $rate ) : $amount * ( 1 + $rate ), self::PRECISION );
	}

	/**
	 * An amount in a currency, converted to the cart's.
	 *
	 * @param float               $amount      Amount.
	 * @param int                 $id_currency Its currency.
	 * @param array<string,mixed> $cart        Cart.
	 */
	private function converted( float $amount, int $id_currency, array $cart ): float {
		$rates = (array) ( $cart['rates'] ?? array() );

		return Money::convert( $amount, (float) ( $rates[ $id_currency ] ?? 1.0 ), (float) ( $rates[ (int) ( $cart['id_currency'] ?? 0 ) ] ?? 1.0 ) );
	}

	/**
	 * Value of the free gifts of every rule in the cart (left out of a percentage on the order).
	 *
	 * @param bool                $tax     With tax.
	 * @param array<string,mixed> $context Context.
	 */
	private function gifts( bool $tax, array $context ): float {
		$value = 0.0;
		foreach ( $context['rules'] as $rule ) {
			$gift   = $this->gift( $rule, $context['lines'], $tax );
			$value += CartCalculator::ROUND_ITEM === (int) ( $this->settings['round_type'] ?? CartCalculator::ROUND_LINE ) ? $this->round( $gift ) : $gift;
		}

		return $value;
	}

	/**
	 * Value of a rule's free gift: one unit of its product when the cart holds it.
	 *
	 * @param array<string,mixed>            $rule  Rule.
	 * @param array<int,array<string,mixed>> $lines Lines.
	 * @param bool                           $tax   With tax.
	 */
	private function gift( array $rule, array $lines, bool $tax ): float {
		$product   = (int) ( $rule['gift_product'] ?? 0 );
		$attribute = (int) ( $rule['gift_product_attribute'] ?? 0 );
		foreach ( $product > 0 ? $lines : array() as $line ) {
			if ( (int) $line['id_product'] === $product && ( 0 === $attribute || (int) $line['id_product_attribute'] === $attribute ) ) {
				return (float) $line[ $tax ? 'price_incl' : 'price_excl' ];
			}
		}

		return 0.0;
	}

	/**
	 * Unit price of the cheapest selected product, chosen with or without tax as thirty bees does.
	 *
	 * @param array<string,mixed>            $rule  Rule.
	 * @param array<int,array<string,mixed>> $lines Lines.
	 * @param bool                           $tax   With tax.
	 */
	private function cheapest( array $rule, array $lines, bool $tax ): float {
		$found = 0.0;
		foreach ( $this->selected( $rule, $lines ) as $line ) {
			$price = (float) $line[ $tax ? 'price_incl' : 'price_excl' ];
			if ( $price > 0.0 && ( 0.0 === $found || $price < $found ) ) {
				$found = $price;
			}
		}

		return $found;
	}

	/**
	 * Lines picked by the rule's product selection.
	 *
	 * @param array<string,mixed>            $rule  Rule.
	 * @param array<int,array<string,mixed>> $lines Lines.
	 * @return array<int,array<string,mixed>>
	 */
	private function selected( array $rule, array $lines ): array {
		$keys = CartRuleValidator::selected_products( $rule, $lines ) ?? array();

		return array_values( array_filter( $lines, static fn( array $line ): bool => in_array( (int) $line['id_product'] . '-' . (int) $line['id_product_attribute'], $keys, true ) ) );
	}

	/**
	 * Lines of one product.
	 *
	 * @param array<int,array<string,mixed>> $lines      Lines.
	 * @param int                            $id_product Product.
	 * @return array<int,array<string,mixed>>
	 */
	private function lines_of( array $lines, int $id_product ): array {
		return array_values( array_filter( $lines, static fn( array $line ): bool => (int) $line['id_product'] === $id_product ) );
	}

	/**
	 * Rounded sum of one column of the lines.
	 *
	 * @param array<int,array<string,mixed>> $lines  Lines.
	 * @param string                         $column Column.
	 */
	private function sum( array $lines, string $column ): float {
		return $this->round( (float) array_sum( array_map( 'floatval', array_column( $lines, $column ) ) ) );
	}

	/**
	 * Rounds to the currency's precision with the shop's rounding mode.
	 *
	 * @param float $amount Amount.
	 */
	private function round( float $amount ): float {
		return Money::round( $amount, (int) ( $this->settings['precision'] ?? 2 ), (int) ( $this->settings['round_mode'] ?? Money::ROUND_HALF_UP ) );
	}
}
