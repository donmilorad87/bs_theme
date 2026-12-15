<?php
/**
 * The price of one product for one context.
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

namespace BlazingSun\Store\Service;

/**
 * Value object made by PriceCalculator. Every amount is per unit, in the context's currency, rounded to its precision.
 */
final class PriceResult {

	/**
	 * Constructor.
	 *
	 * @param float                    $price_excl                    Final price without tax.
	 * @param float                    $price_incl                    Final price with tax.
	 * @param float                    $without_reduction_excl        Price before the specific-price discount, without tax.
	 * @param float                    $without_reduction_incl        Same, with tax.
	 * @param float                    $reduction_excl                Specific-price discount, without tax.
	 * @param float                    $reduction_incl                Specific-price discount, with tax.
	 * @param array<string,mixed>|null $specific_price                Specific price row that applied, null for none.
	 * @param float                    $ecotax_excl                   Eco-tax included in the price, without its tax.
	 * @param float                    $ecotax_incl                   Eco-tax with its tax.
	 * @param float                    $unit_price_excl               Price per unit of measure (per kg, per litre…) without tax; 0 when the product has none.
	 * @param float                    $unit_price_incl               Same, with tax.
	 * @param float                    $tax_rate                      Product tax rate in percent.
	 * @param int                      $price_display_method          PriceContext::DISPLAY_TAX_INCL or DISPLAY_TAX_EXCL.
	 */
	public function __construct(
		public readonly float $price_excl,
		public readonly float $price_incl,
		public readonly float $without_reduction_excl,
		public readonly float $without_reduction_incl,
		public readonly float $reduction_excl,
		public readonly float $reduction_incl,
		public readonly ?array $specific_price,
		public readonly float $ecotax_excl,
		public readonly float $ecotax_incl,
		public readonly float $unit_price_excl,
		public readonly float $unit_price_incl,
		public readonly float $tax_rate,
		public readonly int $price_display_method
	) {}

	/**
	 * Final price as the customer's group sees it (with or without tax).
	 */
	public function price(): float {
		return PriceContext::DISPLAY_TAX_EXCL === $this->price_display_method ? $this->price_excl : $this->price_incl;
	}
}
