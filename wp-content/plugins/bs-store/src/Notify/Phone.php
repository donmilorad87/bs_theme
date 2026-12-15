<?php
/**
 * Phone numbers in E.164 (+<country code><number>), the form every SMS provider takes.
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

namespace BlazingSun\Store\Notify;

/**
 * Pure function, no WordPress.
 */
final class Phone {

	/**
	 * Normalises a typed number. A number with + or 00 keeps its own country code; a national number gets the calling
	 * code of the address country (call_prefix of bs_store_country), its leading trunk 0 dropped.
	 *
	 * @param string $raw          Number as typed.
	 * @param int    $calling_code Calling code of the address country (381 for Serbia), 0 when unknown.
	 * @return string E.164 number, '' when it cannot be one.
	 */
	public static function e164( string $raw, int $calling_code ): string {
		$raw = trim( $raw );
		if ( '' === $raw || 1 === preg_match( '/[^0-9+()\s.\/-]/', $raw ) ) {
			return '';
		}
		$international = str_starts_with( $raw, '+' );
		$digits        = (string) preg_replace( '/\D/', '', $raw );
		if ( ! $international && str_starts_with( $digits, '00' ) ) {
			$international = true;
			$digits        = substr( $digits, 2 );
		}
		if ( ! $international ) {
			$code = (string) $calling_code;
			if ( $calling_code <= 0 ) {
				return '';
			}
			if ( str_starts_with( $digits, '0' ) ) {
				$digits = $code . ltrim( $digits, '0' );
			} elseif ( ! ( str_starts_with( $digits, $code ) && strlen( $digits ) >= 10 ) ) {
				$digits = $code . $digits;
			}
		}

		return 1 === preg_match( '/^[1-9]\d{7,14}$/', $digits ) ? '+' . $digits : '';
	}

	/**
	 * Number with the middle digits hidden, for the log: +3816****567.
	 *
	 * @param string $e164 Number.
	 */
	public static function mask( string $e164 ): string {
		$length = strlen( $e164 );

		return $length < 8 ? str_repeat( '*', $length ) : substr( $e164, 0, 5 ) . str_repeat( '*', $length - 8 ) . substr( $e164, -3 );
	}
}
