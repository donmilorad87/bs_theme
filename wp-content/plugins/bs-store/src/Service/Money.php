<?php
/**
 * Rounding, currency conversion and price formatting.
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

namespace BlazingSun\Store\Service;

/**
 * Pure helpers; the rounding mode numbers are the values of the BS_PRICE_ROUND_MODE setting.
 */
final class Money {

	public const ROUND_UP        = 0;
	public const ROUND_DOWN      = 1;
	public const ROUND_HALF_UP   = 2;
	public const ROUND_HALF_DOWN = 3;
	public const ROUND_HALF_EVEN = 4;
	public const ROUND_HALF_ODD  = 5;

	/** Thousands separator, decimal separator, symbol in front — per currency format 1–5. */
	private const FORMATS = array(
		1 => array( ',', '.', true ),
		2 => array( ' ', ',', false ),
		3 => array( '.', ',', true ),
		4 => array( ',', '.', false ),
		5 => array( "'", '.', true ),
	);

	/**
	 * Rounds an amount.
	 *
	 * @param float $amount    Amount.
	 * @param int   $precision Number of decimals.
	 * @param int   $mode      One of the ROUND_* constants.
	 */
	public static function round( float $amount, int $precision = 2, int $mode = self::ROUND_HALF_UP ): float {
		if ( self::ROUND_UP === $mode || self::ROUND_DOWN === $mode ) {
			$scale = 10 ** $precision;
			// Rounded first to drop float noise: 1.15 * 100 is 114.99999999999999.
			$scaled = round( $amount * $scale, 6 );

			return ( self::ROUND_UP === $mode ? ceil( $scaled ) : floor( $scaled ) ) / $scale;
		}

		return round(
			$amount,
			$precision,
			match ( $mode ) {
				self::ROUND_HALF_DOWN => PHP_ROUND_HALF_DOWN,
				self::ROUND_HALF_EVEN => PHP_ROUND_HALF_EVEN,
				self::ROUND_HALF_ODD  => PHP_ROUND_HALF_ODD,
				default               => PHP_ROUND_HALF_UP,
			}
		);
	}

	/**
	 * Converts an amount between two currencies. Rates are relative to the default currency.
	 *
	 * @param float $amount    Amount in the source currency.
	 * @param float $from_rate Conversion rate of the source currency.
	 * @param float $to_rate   Conversion rate of the target currency.
	 */
	public static function convert( float $amount, float $from_rate, float $to_rate ): float {
		if ( $from_rate <= 0.0 || $to_rate <= 0.0 ) {
			return $amount;
		}

		return $amount / $from_rate * $to_rate;
	}

	/**
	 * Formats a price for display.
	 *
	 * @param float               $amount   Amount, already in the currency.
	 * @param array<string,mixed> $currency Currency columns: format, sign, blank, decimals, decimal_places.
	 */
	public static function format( float $amount, array $currency ): string {
		list( $thousands, $decimal, $sign_first ) = self::FORMATS[ (int) $currency['format'] ] ?? self::FORMATS[2];

		$places = 1 === (int) $currency['decimals'] ? (int) $currency['decimal_places'] : 0;
		$number = number_format( $amount, $places, $decimal, $thousands );
		$blank  = 1 === (int) $currency['blank'] ? ' ' : '';

		return $sign_first ? $currency['sign'] . $blank . $number : $number . $blank . $currency['sign'];
	}
}
