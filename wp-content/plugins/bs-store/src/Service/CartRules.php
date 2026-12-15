<?php
/**
 * What may happen to a cart line, decided from facts the cart service gathers.
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

namespace BlazingSun\Store\Service;

/**
 * Pure: no database, no hooks. Reproduces the checks thirty bees makes before it changes a cart line.
 */
final class CartRules {

	public const OP_UP   = 'up';
	public const OP_DOWN = 'down';
	public const OP_SET  = 'set';

	public const ERROR_NOTHING          = 'nothing';
	public const ERROR_CATALOG_MODE     = 'catalog_mode';
	public const ERROR_UNAVAILABLE      = 'unavailable';
	public const ERROR_CUSTOMIZATION    = 'customization';
	public const ERROR_MINIMAL_QUANTITY = 'minimal_quantity';
	public const ERROR_OUT_OF_STOCK     = 'out_of_stock';

	/** Length of a cart's secure key. */
	public const KEY_LENGTH = 32;

	/**
	 * Quantity of the line after the change; 0 means the line goes.
	 *
	 * @param int    $current  Quantity in the cart now.
	 * @param int    $quantity Quantity of the change.
	 * @param string $op       OP_UP, OP_DOWN or OP_SET; anything else changes nothing.
	 */
	public static function target( int $current, int $quantity, string $op ): int {
		$target = match ( $op ) {
			self::OP_UP   => $current + $quantity,
			self::OP_DOWN => $current - $quantity,
			self::OP_SET  => $quantity,
			default       => $current,
		};

		return max( 0, $target );
	}

	/**
	 * Why a change is refused, '' when it is allowed. Lowering or removing a line is always allowed (except below the
	 * minimal quantity); raising it needs an orderable product in stock.
	 *
	 * @param array{found:bool,active:bool,available_for_order:bool,catalog_mode:bool,current:int,target:int,minimal_quantity:int,in_stock:bool,needs_customization:bool} $facts Facts.
	 */
	public static function error( array $facts ): string {
		$current = (int) $facts['current'];
		$target  = (int) $facts['target'];
		if ( $current === $target ) {
			return self::ERROR_NOTHING;
		}
		if ( 0 === $target ) {
			return '';
		}
		if ( $target > $current ) {
			if ( $facts['catalog_mode'] ) {
				return self::ERROR_CATALOG_MODE;
			}
			if ( ! $facts['found'] || ! $facts['active'] || ! $facts['available_for_order'] ) {
				return self::ERROR_UNAVAILABLE;
			}
			if ( 0 === $current && $facts['needs_customization'] ) {
				return self::ERROR_CUSTOMIZATION;
			}
		}
		if ( $target < max( 1, (int) $facts['minimal_quantity'] ) ) {
			return self::ERROR_MINIMAL_QUANTITY;
		}

		return $target > $current && ! $facts['in_stock'] ? self::ERROR_OUT_OF_STOCK : '';
	}

	/**
	 * Cart id and secure key from the cookie value "<id>:<key>"; null for anything else.
	 *
	 * @param string $value Cookie value.
	 * @return array{0:int,1:string}|null
	 */
	public static function parse_cookie( string $value ): ?array {
		if ( 1 !== preg_match( '/^([1-9][0-9]{0,9}):([A-Za-z0-9]{' . self::KEY_LENGTH . '})$/', $value, $match ) ) {
			return null;
		}

		return array( (int) $match[1], $match[2] );
	}

	/**
	 * Whether the key from the cookie is the cart's key. A cart without a real key never matches.
	 *
	 * @param string $cart_key   Key stored on the cart.
	 * @param string $cookie_key Key from the cookie.
	 */
	public static function key_matches( string $cart_key, string $cookie_key ): bool {
		return self::KEY_LENGTH === strlen( $cart_key ) && hash_equals( $cart_key, $cookie_key );
	}

	/**
	 * Key of a line in the API: "<id_product>-<id_product_attribute>".
	 *
	 * @param int $id_product           Product.
	 * @param int $id_product_attribute Combination.
	 */
	public static function line_key( int $id_product, int $id_product_attribute ): string {
		return $id_product . '-' . $id_product_attribute;
	}

	/**
	 * Product and combination from a line key; null when it is not one.
	 *
	 * @param string $key Line key.
	 * @return array{0:int,1:int}|null
	 */
	public static function parse_line_key( string $key ): ?array {
		if ( 1 !== preg_match( '/^([1-9][0-9]{0,9})-([0-9]{1,10})$/', $key, $match ) ) {
			return null;
		}

		return array( (int) $match[1], (int) $match[2] );
	}
}
