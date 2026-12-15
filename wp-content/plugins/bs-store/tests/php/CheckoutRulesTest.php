<?php
/**
 * Tests for the checkout decisions: steps, what stops an order, guests, ownership.
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

namespace BlazingSun\Store\Tests;

use BlazingSun\Store\Service\CheckoutRules as R;
use PHPUnit\Framework\TestCase;

final class CheckoutRulesTest extends TestCase {

	/**
	 * Facts of a cart that can be ordered.
	 *
	 * @return array<string,mixed>
	 */
	private static function ready(): array {
		return array(
			'has_items'     => true,
			'stock_errors'  => 0,
			'below_minimum' => false,
			'has_customer'  => true,
			'addresses_ok'  => true,
			'is_virtual'    => false,
			'carrier_ok'    => true,
			'tos_required'  => true,
			'tos_accepted'  => true,
		);
	}

	public function testReadyCartHasEveryStepButPaymentComplete(): void {
		$done = R::completed( self::ready() );
		$this->assertSame( array( true, true, true, true, false ), array_values( $done ) );
		$this->assertSame( R::STEP_PAYMENT, R::current_step( '', $done ) );
		$this->assertSame( '', R::place_refusal( self::ready() ) );
	}

	public function testVisitorStopsAtLoginAndCannotJumpAhead(): void {
		$done = R::completed( array( 'has_customer' => false ) + self::ready() );
		$this->assertSame( R::STEP_LOGIN, R::current_step( R::STEP_PAYMENT, $done ) );
		$this->assertSame( R::STEP_SUMMARY, R::current_step( R::STEP_SUMMARY, $done ), 'earlier steps stay reachable' );
		$this->assertFalse( R::available( R::STEP_ADDRESS, $done ) );
		$this->assertSame( 'customer', R::place_refusal( array( 'has_customer' => false ) + self::ready() ) );
	}

	public function testUnknownStepFallsBackToFirstIncomplete(): void {
		$done = R::completed( array( 'carrier_ok' => false ) + self::ready() );
		$this->assertSame( R::STEP_SHIPPING, R::current_step( 'nonsense', $done ) );
	}

	public function testVirtualCartNeedsNoCarrier(): void {
		$facts = array(
			'is_virtual' => true,
			'carrier_ok' => false,
		) + self::ready();
		$this->assertTrue( R::completed( $facts )[ R::STEP_SHIPPING ] );
		$this->assertSame( '', R::place_refusal( $facts ) );
	}

	public function testStockProblemsAndMinimumBlockTheSummary(): void {
		$this->assertFalse( R::completed( array( 'stock_errors' => 1 ) + self::ready() )[ R::STEP_SUMMARY ] );
		$this->assertFalse( R::completed( array( 'below_minimum' => true ) + self::ready() )[ R::STEP_SUMMARY ] );
		$this->assertSame( 'stock', R::place_refusal( array( 'stock_errors' => 2 ) + self::ready() ) );
		$this->assertSame( 'minimum', R::place_refusal( array( 'below_minimum' => true ) + self::ready() ) );
	}

	public function testPlaceOrderRefusalsInOrder(): void {
		$this->assertSame( 'empty', R::place_refusal( array( 'has_items' => false ) + self::ready() ) );
		$this->assertSame( 'address', R::place_refusal( array( 'addresses_ok' => false ) + self::ready() ) );
		$this->assertSame( 'carrier', R::place_refusal( array( 'carrier_ok' => false ) + self::ready() ) );
		$this->assertSame( 'tos', R::place_refusal( array( 'tos_accepted' => false ) + self::ready() ) );
		$this->assertSame(
			'',
			R::place_refusal(
				array(
					'tos_required' => false,
					'tos_accepted' => false,
				) + self::ready()
			),
			'terms switched off'
		);
		$this->assertSame( 'empty', R::place_refusal( array() ), 'nothing known: refused' );
	}

	public function testMinimumPurchase(): void {
		$this->assertFalse( R::below_minimum( 10.0, 0.0 ), 'no minimum' );
		$this->assertTrue( R::below_minimum( 49.99, 50.0 ) );
		$this->assertFalse( R::below_minimum( 50.0, 50.0 ) );
	}

	public function testGuestEmailRules(): void {
		$this->assertSame( R::GUEST_CREATE, R::guest_action( false, null ) );
		$this->assertSame( R::GUEST_REUSE, R::guest_action( true, true ) );
		$this->assertSame( R::GUEST_SIGN_IN, R::guest_action( true, false ), 'registered customer' );
		$this->assertSame( R::GUEST_SIGN_IN, R::guest_action( true, null ), 'WordPress user who is not a customer' );
	}

	public function testOwnership(): void {
		$this->assertTrue( R::owns( 5, 5 ) );
		$this->assertFalse( R::owns( 5, 6 ), 'another customer' );
		$this->assertFalse( R::owns( 0, 0 ), 'nobody owns rows without a customer' );
		$this->assertFalse( R::owns( 5, 5, 1 ), 'deleted' );
	}

	public function testPhoneRule(): void {
		$this->assertTrue( R::phone_missing( true, ' ', '' ) );
		$this->assertFalse( R::phone_missing( true, '', '061' ) );
		$this->assertFalse( R::phone_missing( false, '', '' ) );
	}
}
