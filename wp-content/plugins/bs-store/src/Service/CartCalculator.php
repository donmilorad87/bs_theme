<?php
/**
 * Totals of a cart: products, discounts, shipping, gift wrapping, tax.
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

namespace BlazingSun\Store\Service;

/**
 * Pure: no database, no hooks. Amounts are in the cart's currency.
 *
 * Line: price PriceResult (unit price), quantity int, and optionally weight float, width / height / depth float,
 *   is_virtual bool, additional_shipping_cost float (extra shipping per unit, without tax).
 * Discount: name string, value_tax_excl float, value_tax_incl float, free_shipping bool.
 * Settings (all optional): precision int (2), round_mode Money::ROUND_* (half up), round_type ROUND_* (per line),
 *   display_tax_incl bool (true; the customer group's price display method), shipping_tax_rate float (percent),
 *   wrapping_price float (without tax), wrapping_tax_rate float (percent).
 *
 * Rounding follows the BS_ROUND_TYPE setting: per item rounds the unit price before multiplying, per line rounds each
 * line, on the total rounds only the sums. The variant the customer sees (with or without tax) is rounded; the other
 * one is derived from it, so both stay consistent.
 */
final class CartCalculator {

	public const ROUND_ITEM  = 1;
	public const ROUND_LINE  = 2;
	public const ROUND_TOTAL = 3;

	/**
	 * Constructor.
	 *
	 * @param array<string,mixed> $settings See the class description.
	 */
	public function __construct( private readonly array $settings = array() ) {}

	/**
	 * Every total of the cart.
	 *
	 * @param array<int,array<string,mixed>> $lines         Lines, see the class description.
	 * @param float                          $shipping_excl Cost of the chosen carrier without tax (ShippingCalculator::cost()).
	 * @param array<int,array<string,mixed>> $discounts     Discounts already worked out (cart rules).
	 * @param bool                           $gift          Whether the customer asked for gift wrapping.
	 * @return array{products_excl:float,products_incl:float,discounts_excl:float,discounts_incl:float,shipping_excl:float,shipping_incl:float,wrapping_excl:float,wrapping_incl:float,tax:float,paid_excl:float,paid_incl:float,weight:float,is_virtual:bool,free_shipping:bool}
	 */
	public function totals( array $lines, float $shipping_excl, array $discounts = array(), bool $gift = false ): array {
		$products   = $this->products_total( $lines );
		$is_virtual = array() !== $lines && array() === array_filter( $lines, static fn( array $line ): bool => empty( $line['is_virtual'] ) );
		$shipping   = array() === $lines || $is_virtual ? array( 0.0, 0.0 ) : $this->with_tax( max( 0.0, $shipping_excl ), (float) ( $this->settings['shipping_tax_rate'] ?? 0 ) );
		$wrapping   = $gift ? $this->with_tax( max( 0.0, (float) ( $this->settings['wrapping_price'] ?? 0 ) ), (float) ( $this->settings['wrapping_tax_rate'] ?? 0 ) ) : array( 0.0, 0.0 );

		$free_shipping = false;
		$off           = array( 0.0, 0.0 );
		foreach ( $discounts as $discount ) {
			$off[0]       += max( 0.0, (float) ( $discount['value_tax_excl'] ?? 0 ) );
			$off[1]       += max( 0.0, (float) ( $discount['value_tax_incl'] ?? 0 ) );
			$free_shipping = $free_shipping || ! empty( $discount['free_shipping'] );
		}
		// As thirty bees: a discount takes off at most the products; free shipping then takes off the shipping too.
		$off = array(
			$this->round( min( $off[0], $products[0] ) + ( $free_shipping ? $shipping[0] : 0.0 ) ),
			$this->round( min( $off[1], $products[1] ) + ( $free_shipping ? $shipping[1] : 0.0 ) ),
		);

		$paid_excl = max( 0.0, $this->round( $products[0] - $off[0] + $shipping[0] + $wrapping[0] ) );
		$paid_incl = max( 0.0, $this->round( $products[1] - $off[1] + $shipping[1] + $wrapping[1] ) );

		return array(
			'products_excl'  => $products[0],
			'products_incl'  => $products[1],
			'discounts_excl' => $off[0],
			'discounts_incl' => $off[1],
			'shipping_excl'  => $shipping[0],
			'shipping_incl'  => $shipping[1],
			'wrapping_excl'  => $wrapping[0],
			'wrapping_incl'  => $wrapping[1],
			'tax'            => max( 0.0, $this->round( $paid_incl - $paid_excl ) ),
			'paid_excl'      => $paid_excl,
			'paid_incl'      => $paid_incl,
			'weight'         => $this->weight( $lines ),
			'is_virtual'     => $is_virtual,
			'free_shipping'  => $free_shipping,
		);
	}

	/**
	 * Total of one line, rounded per the round type (not rounded at all for "on the total").
	 *
	 * @param PriceResult $price    Unit price.
	 * @param int         $quantity Quantity.
	 * @return array{excl:float,incl:float}
	 */
	public function line_total( PriceResult $price, int $quantity ): array {
		$quantity = max( 0, $quantity );
		$type     = (int) ( $this->settings['round_type'] ?? self::ROUND_LINE );
		$tax_incl = (bool) ( $this->settings['display_tax_incl'] ?? true );
		$shown    = $tax_incl ? $price->price_incl : $price->price_excl;
		$other    = $tax_incl ? $price->price_excl : $price->price_incl;
		$ratio    = 0.0 !== $shown ? $other / $shown : 0.0;
		if ( self::ROUND_ITEM === $type ) {
			$shown = $this->round( $shown );
		}
		$shown_total = $shown * $quantity;
		$other_total = 0.0 === $ratio ? $other * $quantity : $shown_total * $ratio;
		if ( self::ROUND_TOTAL !== $type ) {
			$shown_total = $this->round( $shown_total );
			$other_total = $this->round( $other_total );
		}

		return $tax_incl
			? array(
				'excl' => $other_total,
				'incl' => $shown_total,
			)
			: array(
				'excl' => $shown_total,
				'incl' => $other_total,
			);
	}

	/**
	 * The cart in the shape ShippingCalculator reads: weight, total of the shipped products before discounts (as
	 * thirty bees' getOrderTotal ONLY_PHYSICAL_PRODUCTS_WITHOUT_SHIPPING), their sizes, their extra shipping cost.
	 *
	 * @param array<int,array<string,mixed>> $lines Lines.
	 * @return array{weight:float,total:float,products:array<int,array<string,float>>,additional_shipping:float}
	 */
	public function shipping_input( array $lines ): array {
		$physical   = array_values( array_filter( $lines, static fn( array $line ): bool => empty( $line['is_virtual'] ) ) );
		$products   = $this->products_total( $physical );
		$tax_incl   = (bool) ( $this->settings['display_tax_incl'] ?? true );
		$sizes      = array();
		$additional = 0.0;
		foreach ( $lines as $line ) {
			if ( ! empty( $line['is_virtual'] ) ) {
				continue;
			}
			$sizes[]     = array(
				'width'  => (float) ( $line['width'] ?? 0 ),
				'height' => (float) ( $line['height'] ?? 0 ),
				'depth'  => (float) ( $line['depth'] ?? 0 ),
				'weight' => (float) ( $line['weight'] ?? 0 ),
			);
			$additional += (float) ( $line['additional_shipping_cost'] ?? 0 ) * (int) $line['quantity'];
		}

		return array(
			'weight'              => $this->weight( $lines ),
			'total'               => $this->round( $tax_incl ? $products[1] : $products[0] ),
			'products'            => $sizes,
			'additional_shipping' => $this->round( $additional ),
		);
	}

	/**
	 * Products total without and with tax.
	 *
	 * @param array<int,array<string,mixed>> $lines Lines.
	 * @return array{0:float,1:float}
	 */
	private function products_total( array $lines ): array {
		$excl = 0.0;
		$incl = 0.0;
		foreach ( $lines as $line ) {
			$total = $this->line_total( $line['price'], (int) $line['quantity'] );
			$excl += $total['excl'];
			$incl += $total['incl'];
		}

		return array( $this->round( $excl ), $this->round( $incl ) );
	}

	/**
	 * Total weight of the cart.
	 *
	 * @param array<int,array<string,mixed>> $lines Lines.
	 */
	private function weight( array $lines ): float {
		$weight = 0.0;
		foreach ( $lines as $line ) {
			$weight += (float) ( $line['weight'] ?? 0 ) * (int) $line['quantity'];
		}

		return round( $weight, 6 );
	}

	/**
	 * An amount without and with tax, both rounded.
	 *
	 * @param float $excl Amount without tax.
	 * @param float $rate Tax rate in percent.
	 * @return array{0:float,1:float}
	 */
	private function with_tax( float $excl, float $rate ): array {
		return array( $this->round( $excl ), $this->round( $excl * ( 1 + $rate / 100 ) ) );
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
