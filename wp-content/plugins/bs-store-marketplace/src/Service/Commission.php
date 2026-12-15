<?php
/**
 * Pure money arithmetic of the marketplace: a store order split into the sellers' parts, and refunds.
 *
 * @package BlazingSun\StoreMarketplace
 */

declare(strict_types=1);

namespace BlazingSun\StoreMarketplace\Service;

/**
 * Rules (owner's defaults):
 * - discounts of the order are shared over every line by its price (tax excluded for the tax-excluded discount, tax
 *   included for the other), the shop's own lines included;
 * - the commission is a percentage of the line tax excluded, after its share of the discounts, never below 0;
 * - the seller earns the line with tax, less its share of the discounts, less the commission (the seller is the one
 *   who sells, so the tax collected is theirs to declare);
 * - shipping (with tax) goes to whoever ships: shared by each seller's (and the shop's) part of the products;
 * - shares are rounded so they add up exactly to the order's amounts (largest remainder).
 */
final class Commission {

	/**
	 * Parts of an order, one per seller (the shop's own lines, seller 0, only take their shares).
	 *
	 * @param array<int,array{id_order_detail:int,id_seller:int,excl:float,incl:float,rate:float}> $lines     Order lines.
	 * @param array{discount_excl:float,discount_incl:float,shipping_incl:float}                   $totals    Order amounts.
	 * @param int                                                                                    $precision Decimals of the currency.
	 * @return array<int,array<string,mixed>> Seller id => products_excl, products_incl, discount_excl, discount_incl,
	 *         shipping_incl, commission, earning, lines (id_order_detail => line amounts).
	 */
	public static function split( array $lines, array $totals, int $precision ): array {
		if ( array() === $lines ) {
			return array();
		}
		$lines     = array_values( $lines );
		$d_excl    = self::allocate( $totals['discount_excl'], array_column( $lines, 'excl' ), $precision );
		$d_incl    = self::allocate( $totals['discount_incl'], array_column( $lines, 'incl' ), $precision );
		$by_seller = array();
		foreach ( $lines as $line ) {
			$by_seller[ $line['id_seller'] ] = ( $by_seller[ $line['id_seller'] ] ?? 0.0 ) + $line['excl'];
		}
		$shipping = array_combine( array_keys( $by_seller ), self::allocate( $totals['shipping_incl'], array_values( $by_seller ), $precision ) );
		$parts    = array();
		foreach ( $lines as $index => $line ) {
			if ( $line['id_seller'] <= 0 ) {
				continue;
			}
			$amounts = self::line( $line, $d_excl[ $index ], $d_incl[ $index ], $precision );
			$part    = $parts[ $line['id_seller'] ] ?? self::empty_part( $shipping[ $line['id_seller'] ] );
			foreach ( array(
				'products_excl' => 'excl',
				'products_incl' => 'incl',
				'discount_excl' => 'discount_excl',
				'discount_incl' => 'discount_incl',
				'commission'    => 'commission',
				'earning'       => 'earning',
			) as $total => $key ) {
				$part[ $total ] = round( $part[ $total ] + $amounts[ $key ], $precision );
			}
			$part['lines'][ $line['id_order_detail'] ] = $amounts;
			$parts[ $line['id_seller'] ]               = $part;
		}

		return $parts;
	}

	/**
	 * What one refund takes back from a seller's line: the commission on the refunded amount (tax excluded) goes back
	 * to the seller, the rest of the refunded amount (tax included) comes off the earning. Never more than the line holds.
	 *
	 * @param array{rate:float,commission:float,earning:float} $line      Line as recorded.
	 * @param float                                             $excl      Refunded, tax excluded.
	 * @param float                                             $incl      Refunded, tax included.
	 * @param int                                               $precision Decimals of the currency.
	 * @return array{commission:float,earning:float} Amounts to subtract.
	 */
	public static function refund( array $line, float $excl, float $incl, int $precision ): array {
		$commission = min( $line['commission'], round( max( 0.0, $excl ) * $line['rate'] / 100, $precision ) );

		return array(
			'commission' => $commission,
			'earning'    => min( $line['earning'], round( max( 0.0, $incl - $commission ), $precision ) ),
		);
	}

	/**
	 * A seller's part of refunded shipping: in proportion to their share of the order's shipping.
	 *
	 * @param float $refunded       Shipping refunded on the slip, tax included.
	 * @param float $seller_share   Seller's shipping share.
	 * @param float $order_shipping Shipping of the order, tax included.
	 * @param int   $precision      Decimals of the currency.
	 */
	public static function shipping_refund( float $refunded, float $seller_share, float $order_shipping, int $precision ): float {
		return $order_shipping > 0 ? round( min( $seller_share, $refunded * $seller_share / $order_shipping ), $precision ) : 0.0;
	}

	/**
	 * Amounts of one line.
	 *
	 * @param array{excl:float,incl:float,rate:float} $line      Line.
	 * @param float                                   $d_excl    Its discount share, tax excluded.
	 * @param float                                   $d_incl    Its discount share, tax included.
	 * @param int                                     $precision Decimals.
	 * @return array<string,float>
	 */
	private static function line( array $line, float $d_excl, float $d_incl, int $precision ): array {
		$commission = round( max( 0.0, $line['excl'] - $d_excl ) * $line['rate'] / 100, $precision );

		return array(
			'excl'          => $line['excl'],
			'incl'          => $line['incl'],
			'discount_excl' => $d_excl,
			'discount_incl' => $d_incl,
			'rate'          => $line['rate'],
			'commission'    => $commission,
			'earning'       => round( max( 0.0, $line['incl'] - $d_incl - $commission ), $precision ),
		);
	}

	/**
	 * A seller's part before its lines are added.
	 *
	 * @param float $shipping Shipping share.
	 * @return array<string,mixed>
	 */
	private static function empty_part( float $shipping ): array {
		return array(
			'products_excl' => 0.0,
			'products_incl' => 0.0,
			'discount_excl' => 0.0,
			'discount_incl' => 0.0,
			'shipping_incl' => $shipping,
			'commission'    => 0.0,
			'earning'       => $shipping,
			'lines'         => array(),
		);
	}

	/**
	 * Shares of an amount by weight, rounded to the currency so they add up to the rounded amount exactly.
	 *
	 * @param float   $amount    Amount to share.
	 * @param float[] $weights   Weights (prices).
	 * @param int     $precision Decimals.
	 * @return float[] Shares in the order of the weights.
	 */
	public static function allocate( float $amount, array $weights, int $precision ): array {
		$sum   = array_sum( $weights );
		$unit  = 10 ** $precision;
		$total = (int) round( $amount * $unit );
		if ( $sum <= 0 || 0 === $total ) {
			return array_fill( 0, count( $weights ), 0.0 );
		}
		$raw    = array_map( static fn( float $w ): float => $total * $w / $sum, array_values( $weights ) );
		$shares = array_map( static fn( float $r ): int => (int) floor( $r ), $raw );
		$left   = $total - array_sum( $shares );
		$rest   = array_map( static fn( float $r, int $s ): float => $r - $s, $raw, $shares );
		arsort( $rest );
		foreach ( array_slice( array_keys( $rest ), 0, max( 0, $left ) ) as $index ) {
			++$shares[ $index ];
		}

		return array_map( static fn( int $s ): float => round( $s / $unit, $precision ), $shares );
	}
}
