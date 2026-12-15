<?php
/**
 * Order numbers and order money rules.
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

namespace BlazingSun\Store\Service;

use Closure;
use InvalidArgumentException;

/**
 * Pure: no database, no hooks.
 */
final class OrderMath {

	/** Length of an order reference. */
	public const REFERENCE_LENGTH = 9;

	/**
	 * A new order reference: nine capital letters, as in thirty bees.
	 *
	 * @param Closure|null $pick fn( int $min, int $max ): int; random_int by default.
	 */
	public static function reference( ?Closure $pick = null ): string {
		$pick      = $pick ?? static fn( int $min, int $max ): int => random_int( $min, $max );
		$reference = '';
		for ( $i = 0; $i < self::REFERENCE_LENGTH; $i++ ) {
			$reference .= chr( ord( 'A' ) + $pick( 0, 25 ) );
		}

		return $reference;
	}

	/**
	 * Next invoice or delivery slip number.
	 *
	 * @param int $max_used Highest number already given.
	 * @param int $start    Number to start from (BS_INVOICE_START_NUMBER), 0 for none.
	 */
	public static function next_number( int $max_used, int $start ): int {
		return max( $max_used + 1, $start, 1 );
	}

	/**
	 * Number as printed on a document: the prefix and at least six digits.
	 *
	 * @param string $prefix Prefix (BS_INVOICE_PREFIX, BS_DELIVERY_PREFIX).
	 * @param int    $number Number.
	 */
	public static function document_number( string $prefix, int $number ): string {
		return $prefix . sprintf( '%06d', $number );
	}

	/**
	 * Whether the amount paid is the order total, at the currency's precision.
	 *
	 * @param float $paid      Amount paid.
	 * @param float $total     Order total.
	 * @param int   $precision Decimals of the currency.
	 */
	public static function payment_matches( float $paid, float $total, int $precision ): bool {
		return round( $paid, $precision ) === round( $total, $precision );
	}

	/**
	 * What is still to pay.
	 *
	 * @param float $total     Order total.
	 * @param float $paid      Payments received.
	 * @param int   $precision Decimals of the currency.
	 */
	public static function rest_to_pay( float $total, float $paid, int $precision ): float {
		return max( 0.0, round( $total - $paid, $precision ) );
	}

	/**
	 * An amount with tax split into the amount without tax and with tax.
	 *
	 * @param float $incl      Amount with tax.
	 * @param float $rate      Tax rate in percent.
	 * @param int   $precision Decimals.
	 * @return array{excl:float,incl:float}
	 */
	public static function split_tax( float $incl, float $rate, int $precision ): array {
		return array(
			'excl' => round( $incl / ( 1 + max( 0.0, $rate ) / 100 ), $precision ),
			'incl' => round( $incl, $precision ),
		);
	}

	/**
	 * Amount in the smallest unit of the currency (cents), as payment gateways want it.
	 *
	 * @param float $amount    Amount.
	 * @param int   $precision Decimals of the currency.
	 */
	public static function minor_units( float $amount, int $precision ): int {
		return (int) round( round( $amount, $precision ) * ( 10 ** $precision ) );
	}

	/**
	 * Amount from the smallest unit of the currency.
	 *
	 * @param int $minor     Amount in cents.
	 * @param int $precision Decimals of the currency.
	 */
	public static function from_minor_units( int $minor, int $precision ): float {
		return round( $minor / ( 10 ** $precision ), $precision );
	}

	/**
	 * Amounts of a credit slip.
	 *
	 * @param array<int,array<string,mixed>> $lines         Order lines by id_order_detail: unit_price_tax_excl, unit_price_tax_incl, product_quantity, product_quantity_refunded.
	 * @param array<int,int>                 $quantities    id_order_detail => quantity given back.
	 * @param float                          $shipping_incl Shipping given back, with tax.
	 * @param float                          $shipping_rate Tax rate of the shipping, in percent.
	 * @param float                          $max_shipping  Shipping that can still be given back, with tax.
	 * @param int                            $precision     Decimals.
	 * @return array{lines:array<int,array{quantity:int,unit_excl:float,unit_incl:float,total_excl:float,total_incl:float}>,products_excl:float,products_incl:float,shipping_excl:float,shipping_incl:float,amount:float}
	 * @throws InvalidArgumentException For an unknown line, a quantity not left to refund, too much shipping or an empty slip.
	 */
	public static function slip_amounts( array $lines, array $quantities, float $shipping_incl, float $shipping_rate, float $max_shipping, int $precision ): array {
		$slip = array(
			'lines'         => array(),
			'products_excl' => 0.0,
			'products_incl' => 0.0,
		);
		foreach ( $quantities as $id => $quantity ) {
			$quantity = (int) $quantity;
			if ( $quantity <= 0 ) {
				continue;
			}
			if ( ! isset( $lines[ $id ] ) || $quantity > (int) $lines[ $id ]['product_quantity'] - (int) $lines[ $id ]['product_quantity_refunded'] ) {
				throw new InvalidArgumentException( 'Quantity not left to refund on line ' . (int) $id );
			}
			$line                   = array(
				'quantity'   => $quantity,
				'unit_excl'  => (float) $lines[ $id ]['unit_price_tax_excl'],
				'unit_incl'  => (float) $lines[ $id ]['unit_price_tax_incl'],
				'total_excl' => round( (float) $lines[ $id ]['unit_price_tax_excl'] * $quantity, $precision ),
				'total_incl' => round( (float) $lines[ $id ]['unit_price_tax_incl'] * $quantity, $precision ),
			);
			$slip['lines'][ $id ]   = $line;
			$slip['products_excl'] += $line['total_excl'];
			$slip['products_incl'] += $line['total_incl'];
		}
		if ( $shipping_incl < 0.0 || round( $shipping_incl, $precision ) > round( $max_shipping, $precision ) ) {
			throw new InvalidArgumentException( 'Shipping refund above what was paid' );
		}
		if ( array() === $slip['lines'] && $shipping_incl <= 0.0 ) {
			throw new InvalidArgumentException( 'Nothing to refund' );
		}
		$shipping = self::split_tax( $shipping_incl, $shipping_rate, $precision );

		return array(
			'lines'         => $slip['lines'],
			'products_excl' => round( $slip['products_excl'], $precision ),
			'products_incl' => round( $slip['products_incl'], $precision ),
			'shipping_excl' => $shipping['excl'],
			'shipping_incl' => $shipping['incl'],
			'amount'        => round( $slip['products_incl'] + $shipping['incl'], $precision ),
		);
	}

	/**
	 * Amounts of an order line edited in the back office: the unit price with tax, then the line totals.
	 *
	 * @param float $unit_excl Unit price without tax.
	 * @param float $tax_rate  Tax rate of the line, in percent.
	 * @param int   $quantity  Quantity, 1 or more.
	 * @param int   $precision Decimals of the currency.
	 * @return array{unit_excl:float,unit_incl:float,total_excl:float,total_incl:float}
	 * @throws InvalidArgumentException For a quantity below 1 or a negative price.
	 */
	public static function line_amounts( float $unit_excl, float $tax_rate, int $quantity, int $precision ): array {
		if ( $quantity < 1 || $unit_excl < 0.0 ) {
			throw new InvalidArgumentException( 'A line needs a quantity of 1 or more and a price of 0 or more' );
		}
		$excl = round( $unit_excl, $precision );
		$incl = round( $excl * ( 1 + max( 0.0, $tax_rate ) / 100 ), $precision );

		return array(
			'unit_excl'  => $excl,
			'unit_incl'  => $incl,
			'total_excl' => round( $excl * $quantity, $precision ),
			'total_incl' => round( $incl * $quantity, $precision ),
		);
	}

	/**
	 * Amounts of a discount added to a placed order. As thirty bees, a percent is taken of what the order costs now
	 * (products, shipping and wrapping, after earlier discounts) and is then a fixed amount: later line changes do not
	 * change it.
	 *
	 * @param string                       $type      percent (of the order total) | amount (with tax).
	 * @param float                        $value     Percent (over 0, up to 100) or amount with tax (over 0).
	 * @param array{excl:float,incl:float} $products  Products of the order without and with tax.
	 * @param array{excl:float,incl:float} $paid      Order total without and with tax.
	 * @param int                          $precision Decimals of the currency.
	 * @return array{excl:float,incl:float}
	 * @throws InvalidArgumentException For an unknown type or a value out of range.
	 */
	public static function discount_amounts( string $type, float $value, array $products, array $paid, int $precision ): array {
		if ( 'percent' === $type && $value > 0.0 && $value <= 100.0 ) {
			return array(
				'excl' => round( $paid['excl'] * $value / 100, $precision ),
				'incl' => round( $paid['incl'] * $value / 100, $precision ),
			);
		}
		if ( 'amount' !== $type || $value <= 0.0 ) {
			throw new InvalidArgumentException( 'A discount is a percent between 0 and 100 or an amount over 0' );
		}
		$incl = min( $value, $products['incl'] );

		return array(
			'excl' => $products['incl'] > 0.0 ? round( $incl * $products['excl'] / $products['incl'], $precision ) : 0.0,
			'incl' => round( $incl, $precision ),
		);
	}

	/**
	 * Totals of an order from its lines, shipping, gift wrapping and discounts; discounts never take it below 0.
	 *
	 * @param array<int,array{total_excl:float,total_incl:float}> $lines     Order lines.
	 * @param array{excl:float,incl:float}                        $shipping  Shipping (with the payment charge).
	 * @param array{excl:float,incl:float}                        $wrapping  Gift wrapping.
	 * @param array<int,array{excl:float,incl:float}>             $discounts Vouchers on the order.
	 * @param int                                                 $precision Decimals of the currency.
	 * @return array{products_excl:float,products_incl:float,discounts_excl:float,discounts_incl:float,paid_excl:float,paid_incl:float}
	 */
	public static function order_totals( array $lines, array $shipping, array $wrapping, array $discounts, int $precision ): array {
		$products_excl = round( array_sum( array_column( $lines, 'total_excl' ) ), $precision );
		$products_incl = round( array_sum( array_column( $lines, 'total_incl' ) ), $precision );
		$before_excl   = $products_excl + $shipping['excl'] + $wrapping['excl'];
		$before_incl   = $products_incl + $shipping['incl'] + $wrapping['incl'];
		$off_excl      = round( min( array_sum( array_column( $discounts, 'excl' ) ), $before_excl ), $precision );
		$off_incl      = round( min( array_sum( array_column( $discounts, 'incl' ) ), $before_incl ), $precision );

		return array(
			'products_excl'  => $products_excl,
			'products_incl'  => $products_incl,
			'discounts_excl' => $off_excl,
			'discounts_incl' => $off_incl,
			'paid_excl'      => max( 0.0, round( $before_excl - $off_excl, $precision ) ),
			'paid_incl'      => max( 0.0, round( $before_incl - $off_incl, $precision ) ),
		);
	}

	/**
	 * Whether a customer may still ask to return an order.
	 *
	 * @param bool   $enabled       BS_ORDER_RETURN.
	 * @param string $delivery_date Date the order got a delivery status; empty or zero when it has none.
	 * @param string $now           Current time, Y-m-d H:i:s.
	 * @param int    $nb_days       BS_ORDER_RETURN_NB_DAYS.
	 */
	public static function return_window_open( bool $enabled, string $delivery_date, string $now, int $nb_days ): bool {
		if ( ! $enabled || ! self::is_date( $delivery_date ) ) {
			return false;
		}

		return strtotime( $now ) - strtotime( $delivery_date ) <= $nb_days * 86400;
	}

	/**
	 * Quantity of an order line the customer may still send back.
	 *
	 * @param int $ordered  Quantity ordered.
	 * @param int $refunded Quantity already refunded.
	 * @param int $returned Quantity in return requests that were not denied.
	 */
	public static function returnable_quantity( int $ordered, int $refunded, int $returned ): int {
		return max( 0, $ordered - $refunded - $returned );
	}

	/**
	 * Last moment a virtual product may be downloaded, '' for no limit.
	 *
	 * @param string $expiration Expiration date of the file, empty or zero for none.
	 * @param int    $nb_days    Days the file stays available after the order, 0 for no limit.
	 * @param string $now        Current time, Y-m-d H:i:s.
	 */
	public static function download_deadline( string $expiration, int $nb_days, string $now ): string {
		if ( self::is_date( $expiration ) ) {
			return $expiration;
		}

		return $nb_days > 0 ? gmdate( 'Y-m-d H:i:s', strtotime( $now . ' UTC' ) + $nb_days * 86400 ) : '';
	}

	/**
	 * Whether a date column holds a real date (not empty, NULL or MySQL's zero date).
	 *
	 * @param string $date Value.
	 */
	public static function is_date( string $date ): bool {
		return '' !== $date && ! str_starts_with( $date, '0000-00-00' );
	}
}
