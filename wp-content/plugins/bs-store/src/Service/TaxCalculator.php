<?php
/**
 * Works out the tax rate of a tax rules group for an address, and adds or removes tax.
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

namespace BlazingSun\Store\Service;

/**
 * Pure calculations. A rule row is: id_country, id_state (0 = all), zipcode_from, zipcode_to, behavior, rate (percent of its tax).
 */
final class TaxCalculator {

	public const BEHAVIOR_THIS_TAX_ONLY     = 0;
	public const BEHAVIOR_COMBINE           = 1;
	public const BEHAVIOR_ONE_AFTER_ANOTHER = 2;

	/**
	 * Tax rate in percent for an address.
	 *
	 * The most specific matching rule comes first (postcode range, then single postcode, then state, then whole country).
	 * Its behaviour decides: "this tax only" stops there; "combine" adds the rates of the following matches;
	 * "one after another" applies them on top of each other.
	 *
	 * @param array<int,array<string,mixed>> $rules      Rules of one tax rules group.
	 * @param int                            $country_id Country of the address.
	 * @param int                            $state_id   State of the address, 0 for none.
	 * @param string                         $postcode   Postcode of the address.
	 */
	public function rate( array $rules, int $country_id, int $state_id, string $postcode ): float {
		$matches = array_values(
			array_filter(
				$rules,
				static fn( array $rule ): bool => (int) $rule['id_country'] === $country_id
					&& in_array( (int) $rule['id_state'], array( 0, $state_id ), true )
					&& self::postcode_matches( (string) $rule['zipcode_from'], (string) $rule['zipcode_to'], $postcode )
			)
		);
		usort( $matches, static fn( array $a, array $b ): int => self::specificity( $b ) <=> self::specificity( $a ) );

		$rates = array();
		$mode  = self::BEHAVIOR_THIS_TAX_ONLY;
		foreach ( $matches as $index => $rule ) {
			if ( 0 === $index ) {
				$mode = (int) $rule['behavior'];
			}
			$rates[] = (float) $rule['rate'];
			if ( self::BEHAVIOR_THIS_TAX_ONLY === (int) $rule['behavior'] ) {
				break;
			}
		}

		if ( self::BEHAVIOR_ONE_AFTER_ANOTHER !== $mode ) {
			return (float) array_sum( $rates );
		}
		$factor = 1.0;
		foreach ( $rates as $rate ) {
			$factor *= 1 + $rate / 100;
		}

		return ( $factor - 1 ) * 100;
	}

	/**
	 * Price with tax.
	 *
	 * @param float $price_excl Price without tax.
	 * @param float $rate       Tax rate in percent.
	 */
	public function add( float $price_excl, float $rate ): float {
		return $price_excl * ( 1 + $rate / 100 );
	}

	/**
	 * Price without tax.
	 *
	 * @param float $price_incl Price with tax.
	 * @param float $rate       Tax rate in percent.
	 */
	public function remove( float $price_incl, float $rate ): float {
		return $price_incl / ( 1 + $rate / 100 );
	}

	/**
	 * Whether a rule's postcode fields cover a postcode. Both empty = whole country; only "from" = that one postcode.
	 *
	 * @param string $from     Rule's first postcode.
	 * @param string $to       Rule's last postcode.
	 * @param string $postcode Postcode of the address.
	 */
	private static function postcode_matches( string $from, string $to, string $postcode ): bool {
		$from = '0' === $from ? '' : $from;
		$to   = '0' === $to ? '' : $to;
		if ( '' === $from && '' === $to ) {
			return true;
		}
		if ( '' === $to ) {
			return 0 === strcasecmp( $from, $postcode );
		}
		if ( is_numeric( $from ) && is_numeric( $to ) && is_numeric( $postcode ) ) {
			return (float) $postcode >= (float) $from && (float) $postcode <= (float) $to;
		}

		return strcasecmp( $postcode, $from ) >= 0 && strcasecmp( $postcode, $to ) <= 0;
	}

	/**
	 * Sort weight of a rule: a postcode rule beats a state rule, which beats a country rule.
	 *
	 * @param array<string,mixed> $rule Rule row.
	 */
	private static function specificity( array $rule ): int {
		$has_from = ! in_array( (string) $rule['zipcode_from'], array( '', '0' ), true );
		$has_to   = ! in_array( (string) $rule['zipcode_to'], array( '', '0' ), true );

		return ( $has_from ? 4 : 0 ) + ( $has_to ? 2 : 0 ) + ( (int) $rule['id_state'] > 0 ? 1 : 0 );
	}
}
