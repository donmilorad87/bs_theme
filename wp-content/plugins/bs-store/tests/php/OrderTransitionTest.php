<?php
/**
 * Tests for what an order status change sets off (stock, invoice, delivery slip, payment, email).
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

namespace BlazingSun\Store\Tests;

use BlazingSun\Store\Service\OrderTransition;
use PHPUnit\Framework\TestCase;

final class OrderTransitionTest extends TestCase {

	private const CANCELED = 5;
	private const ERROR    = 7;

	/**
	 * A state with the given flags on.
	 *
	 * @param int      $id    State id.
	 * @param string[] $flags Flags that are on.
	 */
	private static function state( int $id, array $flags = array(), string $template = '' ): array {
		$state = array(
			'id'       => $id,
			'template' => $template,
		);
		foreach ( array( 'logable', 'invoice', 'delivery', 'paid', 'shipped', 'send_email' ) as $flag ) {
			$state[ $flag ] = in_array( $flag, $flags, true );
		}

		return $state;
	}

	private static function order( array $values = array() ): array {
		return $values + array(
			'stock_reserved'  => false,
			'stock_shipped'   => false,
			'invoice_number'  => 0,
			'delivery_number' => 0,
			'rest_to_pay'     => 0.0,
		);
	}

	private static function effects( ?array $old, array $next, array $order ): array {
		return OrderTransition::effects( $old, $next, $order, array( self::CANCELED, self::ERROR ) );
	}

	public function testNewOrderAwaitingPaymentReservesStockOnly(): void {
		$effects = self::effects( null, self::state( 9, array( 'send_email' ), 'bankwire' ), self::order() );

		$this->assertFalse( $effects['noop'] );
		$this->assertSame( -1, $effects['stock'] );
		$this->assertSame( '', $effects['warehouse'] );
		$this->assertFalse( $effects['invoice'] );
		$this->assertFalse( $effects['payment'] );
		$this->assertTrue( $effects['email'] );
		$this->assertSame( 0, $effects['valid'] );
	}

	public function testNewOrderInErrorStateKeepsStock(): void {
		$effects = self::effects( null, self::state( self::ERROR, array( 'send_email' ), 'payment_error' ), self::order() );

		$this->assertSame( 0, $effects['stock'] );
	}

	public function testPaymentAcceptedCreatesInvoiceAndPaymentForTheRest(): void {
		$effects = self::effects(
			self::state( 9 ),
			self::state( 1, array( 'logable', 'invoice', 'paid', 'send_email' ), 'payment' ),
			self::order(
				array(
					'stock_reserved' => true,
					'rest_to_pay'    => 24.5,
				)
			)
		);

		$this->assertSame( 0, $effects['stock'] );
		$this->assertTrue( $effects['invoice'] );
		$this->assertTrue( $effects['payment'] );
		$this->assertSame( 1, $effects['valid'] );
	}

	public function testPaidOrderWithoutRestAddsNoPayment(): void {
		$effects = self::effects( null, self::state( 1, array( 'logable', 'invoice', 'paid' ) ), self::order() );

		$this->assertFalse( $effects['payment'] );
	}

	public function testInvoiceIsNotCreatedTwice(): void {
		$effects = self::effects( self::state( 1, array( 'invoice' ) ), self::state( 2, array( 'invoice', 'delivery' ) ), self::order( array( 'invoice_number' => 12 ) ) );

		$this->assertFalse( $effects['invoice'] );
		$this->assertTrue( $effects['delivery_slip'] );
	}

	public function testDeliverySlipNeedsAnInvoice(): void {
		$without = self::effects( null, self::state( 3, array( 'delivery' ) ), self::order() );
		$with    = self::effects( null, self::state( 3, array( 'delivery', 'invoice' ) ), self::order() );
		$again   = self::effects(
			self::state( 2 ),
			self::state( 3, array( 'delivery' ) ),
			self::order(
				array(
					'invoice_number'  => 4,
					'delivery_number' => 2,
				)
			)
		);

		$this->assertFalse( $without['delivery_slip'] );
		$this->assertTrue( $with['delivery_slip'] );
		$this->assertFalse( $again['delivery_slip'] );
	}

	public function testShippingTakesWarehouseStockOnceAndUnshippingGivesItBack(): void {
		$shipped = self::effects( self::state( 2 ), self::state( 3, array( 'shipped', 'delivery' ) ), self::order( array( 'stock_reserved' => true ) ) );
		$still   = self::effects(
			self::state( 3, array( 'shipped' ) ),
			self::state( 4, array( 'shipped', 'delivery' ) ),
			self::order(
				array(
					'stock_reserved' => true,
					'stock_shipped'  => true,
				)
			)
		);
		$back    = self::effects(
			self::state( 4, array( 'shipped' ) ),
			self::state( 2 ),
			self::order(
				array(
					'stock_reserved' => true,
					'stock_shipped'  => true,
				)
			)
		);

		$this->assertSame( OrderTransition::WAREHOUSE_REMOVE, $shipped['warehouse'] );
		$this->assertTrue( $shipped['delivery_date'] );
		$this->assertSame( '', $still['warehouse'] );
		$this->assertSame( OrderTransition::WAREHOUSE_RESTORE, $back['warehouse'] );
	}

	public function testCancelGivesStockBackOnceAndReopeningTakesItAgain(): void {
		$cancel = self::effects( self::state( 1, array( 'logable' ) ), self::state( self::CANCELED, array( 'send_email' ), 'order_canceled' ), self::order( array( 'stock_reserved' => true ) ) );
		$error  = self::effects( self::state( self::CANCELED ), self::state( self::ERROR ), self::order( array( 'stock_reserved' => false ) ) );
		$reopen = self::effects( self::state( self::CANCELED ), self::state( 1, array( 'logable' ) ), self::order( array( 'stock_reserved' => false ) ) );

		$this->assertSame( 1, $cancel['stock'] );
		$this->assertSame( 0, $cancel['valid'] );
		$this->assertSame( 0, $error['stock'] );
		$this->assertSame( -1, $reopen['stock'] );
	}

	public function testSameStateAgainDoesNothing(): void {
		$effects = self::effects( self::state( 1, array( 'logable', 'paid' ) ), self::state( 1, array( 'logable', 'paid', 'send_email' ), 'payment' ), self::order( array( 'rest_to_pay' => 5.0 ) ) );

		$this->assertTrue( $effects['noop'] );
		$this->assertSame( 0, $effects['stock'] );
		$this->assertFalse( $effects['email'] );
		$this->assertFalse( $effects['payment'] );
	}

	public function testEmailNeedsATemplate(): void {
		$effects = self::effects( null, self::state( 4, array( 'send_email' ) ), self::order() );

		$this->assertFalse( $effects['email'] );
	}
}
