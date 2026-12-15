<?php
/**
 * The single-use voucher a reminder step may carry: a store cart rule with a code, for that customer, for a few days.
 *
 * @package BlazingSun\StoreRecovery
 */

declare(strict_types=1);

namespace BlazingSun\StoreRecovery\Service;

use BlazingSun\Store\Model\CartRule;

/**
 * rule() is pure; create() saves it through the store's CartRule model (the store's voucher rules apply as for any
 * code: dates, quantity, minimum amount, customer).
 */
final class Vouchers {

	/** Characters of a code: no 0/O and 1/I, easy to read and type. */
	private const ALPHABET = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';

	/**
	 * Columns of the cart rule, null when the step carries no voucher.
	 *
	 * @param array<string,mixed> $step        Step (voucher, voucher_type, voucher_value, voucher_days, voucher_minimum).
	 * @param int                 $id_customer Customer the code is for (0 = whoever has the code).
	 * @param string              $code        Code.
	 * @param string              $now         Local time Y-m-d H:i:s (the store compares voucher dates in local time).
	 * @param int                 $id_currency Currency of the amounts.
	 * @param string              $name        Name shown to the customer and in the voucher list.
	 * @return array<string,mixed>|null
	 */
	public static function rule( array $step, int $id_customer, string $code, string $now, int $id_currency, string $name ): ?array {
		$value = (float) ( $step['voucher_value'] ?? 0 );
		if ( empty( $step['voucher'] ) || $value <= 0 ) {
			return null;
		}
		$percent = 'amount' !== ( $step['voucher_type'] ?? 'percent' );
		$days    = max( 1, (int) ( $step['voucher_days'] ?? 7 ) );

		return array(
			'name'                    => $name,
			'code'                    => $code,
			'id_customer'             => $id_customer,
			'description'             => $name,
			'date_from'               => $now,
			'date_to'                 => gmdate( 'Y-m-d H:i:s', (int) strtotime( $now . ' UTC' ) + $days * 86400 ),
			'quantity'                => 1,
			'quantity_per_user'       => 1,
			'partial_use'             => 0,
			'priority'                => 1,
			'minimum_amount'          => max( 0.0, (float) ( $step['voucher_minimum'] ?? 0 ) ),
			'minimum_amount_tax'      => 1,
			'minimum_amount_currency' => $id_currency,
			'reduction_percent'       => $percent ? min( 100.0, $value ) : 0.0,
			'reduction_amount'        => $percent ? 0.0 : $value,
			'reduction_tax'           => 1,
			'reduction_currency'      => $id_currency,
			'highlight'               => 0,
			'active'                  => 1,
		);
	}

	/**
	 * New code: BACK- and eight characters.
	 */
	public static function code(): string {
		$code = 'BACK-';
		for ( $i = 0; $i < 8; $i++ ) {
			$code .= self::ALPHABET[ random_int( 0, strlen( self::ALPHABET ) - 1 ) ];
		}

		return $code;
	}

	/**
	 * Value for {voucher_value}: "10%" or the formatted amount.
	 *
	 * @param array<string,mixed> $step   Step.
	 * @param string              $amount Amount formatted in the shop's currency.
	 */
	public static function value_text( array $step, string $amount ): string {
		return 'amount' === ( $step['voucher_type'] ?? 'percent' ) ? $amount : rtrim( rtrim( number_format( (float) $step['voucher_value'], 2, '.', '' ), '0' ), '.' ) . '%';
	}

	/**
	 * Saves the voucher.
	 *
	 * @param array<string,mixed> $rule rule().
	 * @return CartRule|null Null when it could not be saved.
	 */
	public static function create( array $rule ): ?CartRule {
		$voucher = new CartRule();
		foreach ( $rule as $field => $value ) {
			$voucher->set( $field, $value );
		}

		return $voucher->save() ? $voucher : null;
	}
}
