<?php
/**
 * Works out a product price from data, in thirty bees' order (Product::priceCalculation).
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

namespace BlazingSun\Store\Service;

/**
 * Pure: no database. Order of the steps:
 * 1. base price, or the fixed price of the specific price;
 * 2. converted to the context currency (a fixed price set in that currency is not);
 * 3. combination price impact (not when the fixed price belongs to that combination);
 * 4. tax;
 * 5. specific-price discount: an amount (converted when set in the default currency; tax added or removed per its
 *    reduction_tax) or a fraction of the price (reduction 0.1 = 10 %);
 * 6. group discount: the product's category discount for the group when there is one, else the group's own discount;
 * 7. eco-tax, with the tax of BS_ECOTAX_TAX_RULES_GROUP_ID, when BS_USE_ECOTAX is on;
 * 8. rounding; never below 0.
 *
 * Product keys read: price, ecotax, unit_price_ratio, id_product, and the values PriceService adds: tax_rate,
 * ecotax_tax_rate, category_reduction (percent, missing or null when no category discount), specific_price_priority.
 * Combination keys: id_product_attribute, price, ecotax, unit_price_impact.
 */
final class PriceCalculator {

	/** Precision thirty bees keeps between steps (_TB_PRICE_DATABASE_PRECISION_). */
	private const INTERNAL_PRECISION = 6;

	/**
	 * Constructor.
	 *
	 * @param SpecificPriceResolver $resolver Picks the specific price.
	 */
	public function __construct( private readonly SpecificPriceResolver $resolver = new SpecificPriceResolver() ) {}

	/**
	 * Price of one unit.
	 *
	 * @param array<string,mixed>            $product        Product row plus tax_rate etc. (see the class description).
	 * @param array<string,mixed>|null       $combination    Combination row, null for a product without one.
	 * @param array<int,array<string,mixed>> $specific_prices Candidate specific prices of the product.
	 * @param int                            $quantity       Quantity being bought (for quantity discounts).
	 * @param PriceContext                   $context        Context.
	 */
	public function calculate( array $product, ?array $combination, array $specific_prices, int $quantity, PriceContext $context ): PriceResult {
		$specific = $this->resolver->resolve(
			$specific_prices,
			(int) ( $product['id_product'] ?? 0 ),
			(int) ( $combination['id_product_attribute'] ?? 0 ),
			max( 1, $quantity ),
			$context,
			(string) ( $product['specific_price_priority'] ?? '' )
		);
		$tax_rate = $context->use_tax ? (float) ( $product['tax_rate'] ?? 0 ) : 0.0;
		$excl     = $this->steps( $product, $combination, $specific, $context, array( $tax_rate, false ) );
		$incl     = $this->steps( $product, $combination, $specific, $context, array( $tax_rate, true ) );
		$ecotax   = $this->ecotax( $product, $combination, $context );
		$ratio    = (float) ( $product['unit_price_ratio'] ?? 0 );
		$impact   = $this->convert( (float) ( $combination['unit_price_impact'] ?? 0 ), $context );

		return new PriceResult(
			$this->final_price( $excl['price'], $context ),
			$this->final_price( $incl['price'], $context ),
			$this->final_price( $excl['without_reduction'], $context ),
			$this->final_price( $incl['without_reduction'], $context ),
			$this->final_price( $excl['reduction'], $context ),
			$this->final_price( $incl['reduction'], $context ),
			$specific,
			$this->final_price( $ecotax, $context ),
			$this->final_price( $ecotax * ( 1 + (float) ( $product['ecotax_tax_rate'] ?? 0 ) / 100 ), $context ),
			$ratio > 0 ? $this->final_price( $this->final_price( $excl['price'], $context ) / $ratio + $impact, $context ) : 0.0,
			$ratio > 0 ? $this->final_price( $this->final_price( $incl['price'], $context ) / $ratio + $impact * ( 1 + $tax_rate / 100 ), $context ) : 0.0,
			$tax_rate,
			$context->price_display_method
		);
	}

	/**
	 * Steps 1–7, for the price with or without tax.
	 *
	 * @param array<string,mixed>      $product     Product.
	 * @param array<string,mixed>|null $combination Combination.
	 * @param array<string,mixed>|null $specific    Specific price that applies.
	 * @param PriceContext             $context     Context.
	 * @param array{0:float,1:bool}    $tax         Product tax rate in percent; whether this price includes it.
	 * @return array{price:float,without_reduction:float,reduction:float}
	 */
	private function steps( array $product, ?array $combination, ?array $specific, PriceContext $context, array $tax ): array {
		list( $rate, $with_tax ) = $tax;
		$price                   = $this->base( $product, $combination, $specific, $context ) * ( $with_tax ? 1 + $rate / 100 : 1 );
		$reduction               = null === $specific ? 0.0 : $this->reduction( $specific, $price, $context, $tax );
		$ecotax                  = $this->ecotax( $product, $combination, $context ) * ( $with_tax ? 1 + (float) ( $product['ecotax_tax_rate'] ?? 0 ) / 100 : 1 );

		return array(
			'price'             => $this->group_discounted( $price - $reduction, $product, $context ) + $ecotax,
			'without_reduction' => $this->group_discounted( $price, $product, $context ) + $ecotax,
			'reduction'         => $reduction,
		);
	}

	/**
	 * Steps 1–3: price without tax in the context currency.
	 *
	 * @param array<string,mixed>      $product     Product.
	 * @param array<string,mixed>|null $combination Combination.
	 * @param array<string,mixed>|null $specific    Specific price that applies.
	 * @param PriceContext             $context     Context.
	 */
	private function base( array $product, ?array $combination, ?array $specific, PriceContext $context ): float {
		$fixed = null !== $specific && (float) $specific['price'] >= 0;
		$price = $fixed ? (float) $specific['price'] : (float) $product['price'];
		if ( ! $fixed || 0 === (int) $specific['id_currency'] ) {
			$price = $this->convert( $price, $context );
		}
		if ( null !== $combination && ( ! $fixed || 0 === (int) $specific['id_product_attribute'] ) ) {
			$price += $this->convert( (float) $combination['price'], $context );
		}

		return $price;
	}

	/**
	 * Step 5: discount of the specific price on a price at the given tax rate.
	 *
	 * @param array<string,mixed>   $specific Specific price.
	 * @param float                 $price    Price after steps 1–4.
	 * @param PriceContext          $context  Context.
	 * @param array{0:float,1:bool} $tax      Product tax rate in percent; whether $price includes it.
	 */
	private function reduction( array $specific, float $price, PriceContext $context, array $tax ): float {
		if ( 'amount' !== $specific['reduction_type'] ) {
			return round( $price * (float) $specific['reduction'], self::INTERNAL_PRECISION );
		}
		$amount = (float) $specific['reduction'];
		if ( 0 === (int) $specific['id_currency'] ) {
			$amount = $this->convert( $amount, $context );
		}
		list( $rate, $with_tax ) = $tax;
		$amount_has_tax          = 1 === (int) $specific['reduction_tax'];
		if ( $with_tax && ! $amount_has_tax ) {
			return $amount * ( 1 + $rate / 100 );
		}
		// shortcut: on a product without tax an amount "with tax" is taken as is (thirty bees divides it by TB_DEFAULT_SPECIFIC_PRICE_RULE_TAX); add that setting if a shop needs it.
		return ! $with_tax && $amount_has_tax ? $amount / ( 1 + $rate / 100 ) : $amount;
	}

	/**
	 * Step 6: group discount.
	 *
	 * @param float               $price   Price after the specific-price discount.
	 * @param array<string,mixed> $product Product.
	 * @param PriceContext        $context Context.
	 */
	private function group_discounted( float $price, array $product, PriceContext $context ): float {
		$percent = isset( $product['category_reduction'] ) ? (float) $product['category_reduction'] : $context->group_reduction;

		return $price - round( $price * $percent / 100, self::INTERNAL_PRECISION );
	}

	/**
	 * Eco-tax without its tax, in the context currency; 0 when eco-tax is off.
	 *
	 * @param array<string,mixed>      $product     Product.
	 * @param array<string,mixed>|null $combination Combination.
	 * @param PriceContext             $context     Context.
	 */
	private function ecotax( array $product, ?array $combination, PriceContext $context ): float {
		if ( ! $context->use_ecotax ) {
			return 0.0;
		}
		$own = (float) ( $combination['ecotax'] ?? 0 );

		return $this->convert( $own > 0 ? $own : (float) ( $product['ecotax'] ?? 0 ), $context );
	}

	/**
	 * Converts an amount of the default currency into the context currency (Tools::convertPrice).
	 *
	 * @param float        $amount  Amount.
	 * @param PriceContext $context Context.
	 */
	private function convert( float $amount, PriceContext $context ): float {
		if ( $context->id_currency !== $context->default_currency ) {
			$amount *= $context->conversion_rate;
		}

		return round( $amount, self::INTERNAL_PRECISION );
	}

	/**
	 * Step 8: rounded to the context precision, never below 0.
	 *
	 * @param float        $amount  Amount.
	 * @param PriceContext $context Context.
	 */
	private function final_price( float $amount, PriceContext $context ): float {
		return max( 0.0, Money::round( round( $amount, self::INTERNAL_PRECISION ), $context->precision, $context->round_mode ) );
	}
}
