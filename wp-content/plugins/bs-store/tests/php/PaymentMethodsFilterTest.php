<?php
/**
 * The bs_store_payment_methods filter: an extension may take methods away from a cart, never add one.
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

namespace BlazingSun\Store\Tests;

use BlazingSun\Store\Model\Cart;
use BlazingSun\Store\Service\PaymentService;
use PHPUnit\Framework\TestCase;

final class PaymentMethodsFilterTest extends TestCase {

	protected function tearDown(): void {
		unset( $GLOBALS['bs_test_filters']['bs_store_payment_methods'] );
	}

	/** @return array<string,string> */
	private static function methods(): array {
		return array(
			'cashondelivery' => 'cod',
			'bankwire'       => 'wire',
			'stripe'         => 'card',
		);
	}

	public function testWithoutAFilterEveryMethodStays(): void {
		$this->assertSame( self::methods(), PaymentService::narrowed( self::methods(), new Cart( array( 'id_cart' => 3 ) ), array() ) );
	}

	public function testAFilterTakesMethodsAwayAndSeesTheCart(): void {
		$seen = 0;
		// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited, WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- the shared test filter registry.
		$GLOBALS['bs_test_filters']['bs_store_payment_methods'] = array(
			static function ( array $methods, Cart $cart ) use ( &$seen ): array {
				$seen = $cart->id();
				unset( $methods['cashondelivery'] );
				return $methods;
			},
		);
		$this->assertSame( array( 'bankwire', 'stripe' ), array_keys( PaymentService::narrowed( self::methods(), new Cart( array( 'id_cart' => 3 ) ), array() ) ) );
		$this->assertSame( 3, $seen );
	}

	public function testAFilterCannotAddAMethodOrBreakTheList(): void {
		// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited, WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- the shared test filter registry.
		$GLOBALS['bs_test_filters']['bs_store_payment_methods'] = array( static fn( array $methods ): array => $methods + array( 'storepayment' => 'shop' ) );
		$this->assertSame( self::methods(), PaymentService::narrowed( self::methods(), new Cart(), array() ) );
		// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited, WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- the shared test filter registry.
		$GLOBALS['bs_test_filters']['bs_store_payment_methods'] = array( static fn(): string => 'broken' );
		$this->assertSame( self::methods(), PaymentService::narrowed( self::methods(), new Cart(), array() ) );
	}
}
