<?php
/**
 * The exchange state machine: who may do what in which state, amounts, expiry, money and the dashboard lists.
 *
 * @package BlazingSun\StoreMarketplace
 */

declare(strict_types=1);

namespace BlazingSun\StoreMarketplace\Tests;

use BlazingSun\StoreMarketplace\Exchange\ExchangeRules as R;
use PHPUnit\Framework\TestCase;

final class ExchangeRulesTest extends TestCase {

	public function testOnlyTheOtherSideAnswersAnOffer(): void {
		foreach ( array( 'accept', 'reject', 'counter' ) as $action ) {
			$this->assertTrue( R::may( R::PROPOSED, R::B, R::A, $action ), $action );
			$this->assertFalse( R::may( R::PROPOSED, R::A, R::A, $action ), $action . ' of one\'s own offer' );
			$this->assertTrue( R::may( R::COUNTERED, R::A, R::B, $action ), $action . ' after a counter' );
			$this->assertFalse( R::may( R::COUNTERED, R::B, R::B, $action ), $action );
		}
	}

	public function testEitherSideWithdrawsOnlyBeforeAcceptance(): void {
		$this->assertTrue( R::may( R::PROPOSED, R::A, R::A, 'withdraw' ) );
		$this->assertTrue( R::may( R::COUNTERED, R::B, R::A, 'withdraw' ) );
		foreach ( array( R::ACCEPTED, R::AGREED, R::COMPLETED, R::REJECTED, R::EXPIRED ) as $state ) {
			$this->assertFalse( R::may( $state, R::A, R::B, 'withdraw' ), $state );
		}
	}

	public function testNothingButAnAdminActsOnAFinishedExchange(): void {
		foreach ( R::FINAL as $state ) {
			foreach ( array( 'accept', 'reject', 'counter', 'withdraw', 'address', 'ship', 'receive' ) as $action ) {
				$this->assertFalse( R::may( $state, R::A, R::B, $action ), $state . ' ' . $action );
				$this->assertFalse( R::may( $state, R::B, R::A, $action ), $state . ' ' . $action );
			}
			$this->assertFalse( R::admin_may( $state, 'cancel' ), $state );
			$this->assertFalse( R::admin_may( $state, 'complete' ), $state );
		}
		$this->assertTrue( R::admin_may( R::PROPOSED, 'cancel' ) );
		$this->assertTrue( R::admin_may( R::AGREED, 'cancel' ) );
		$this->assertTrue( R::admin_may( R::AGREED, 'complete' ) );
		$this->assertFalse( R::admin_may( R::ACCEPTED, 'complete' ), 'not before both sides agreed' );
	}

	public function testAddressesWhileAcceptedShippingAndReceivingWhileAgreed(): void {
		$this->assertTrue( R::may( R::ACCEPTED, R::A, R::B, 'address' ) );
		$this->assertTrue( R::may( R::ACCEPTED, R::B, R::B, 'address' ) );
		$this->assertFalse( R::may( R::AGREED, R::A, R::B, 'address' ), 'the other side may already have sent the item' );
		$this->assertTrue( R::may( R::AGREED, R::A, R::B, 'ship' ) );
		$this->assertFalse( R::may( R::ACCEPTED, R::A, R::B, 'ship' ) );
		$this->assertTrue( R::may( R::AGREED, R::B, R::B, 'receive' ) );
		$this->assertFalse( R::may( R::PROPOSED, R::B, R::A, 'receive' ) );
		$this->assertFalse( R::may( R::PROPOSED, R::B, R::A, 'fly' ) );
		$this->assertFalse( R::may( R::PROPOSED, 'c', R::A, 'accept' ), 'not a side' );
	}

	public function testNextStates(): void {
		$this->assertSame( R::COUNTERED, R::next( R::PROPOSED, 'counter' ) );
		$this->assertSame( R::COUNTERED, R::next( R::COUNTERED, 'counter' ) );
		$this->assertSame( R::ACCEPTED, R::next( R::COUNTERED, 'accept' ) );
		$this->assertSame( R::REJECTED, R::next( R::PROPOSED, 'reject' ) );
		$this->assertSame( R::WITHDRAWN, R::next( R::COUNTERED, 'withdraw' ) );
		$this->assertSame( R::CANCELLED, R::next( R::AGREED, 'cancel' ) );
		$this->assertSame( R::EXPIRED, R::next( R::ACCEPTED, 'expire' ) );
		$this->assertNull( R::next( R::COMPLETED, 'cancel' ) );
		$this->assertNull( R::next( R::ACCEPTED, 'counter' ) );
	}

	public function testOffersAreNormalised(): void {
		$this->assertSame( array( R::PAYER_A, 500.0 ), R::offer( R::PAYER_A, '500' ) );
		$this->assertSame( array( R::PAYER_B, 12.5 ), R::offer( R::PAYER_B, '12,50' ) );
		$this->assertSame( array( R::PAYER_NONE, 0.0 ), R::offer( R::PAYER_A, '0' ), 'nothing to pay means nobody pays' );
		$this->assertSame( array( R::PAYER_NONE, 0.0 ), R::offer( R::PAYER_NONE, '300' ), 'nobody pays means no amount' );
		$this->assertSame( array( R::PAYER_NONE, 0.0 ), R::offer( R::PAYER_NONE, '' ) );
		$this->assertNull( R::offer( R::PAYER_A, '-1' ) );
		$this->assertNull( R::offer( R::PAYER_A, '' ) );
		$this->assertNull( R::offer( R::PAYER_A, 'abc' ) );
		$this->assertNull( R::offer( R::PAYER_A, '1e3' ) );
		$this->assertNull( R::offer( R::PAYER_A, '10.123' ) );
		$this->assertNull( R::offer( R::PAYER_A, '10000000000' ) );
		$this->assertNull( R::offer( 'c', '10' ) );
	}

	public function testPaymentIsNeededOnlyWhenSomebodyPaysSomething(): void {
		$this->assertTrue( R::needs_payment( R::PAYER_A, 800.0 ) );
		$this->assertFalse( R::needs_payment( R::PAYER_NONE, 800.0 ) );
		$this->assertFalse( R::needs_payment( R::PAYER_B, 0.0 ) );
		$this->assertSame( R::B, R::payee( R::PAYER_A ) );
		$this->assertSame( R::A, R::payee( R::PAYER_B ) );
		$this->assertSame( '', R::payee( R::PAYER_NONE ) );
	}

	public function testAgreedOnceBothAddressesAreThereAndThePaymentIfOneIsDue(): void {
		$this->assertTrue( R::ready( R::ACCEPTED, 3, 4, false, false ) );
		$this->assertFalse( R::ready( R::ACCEPTED, 3, 0, false, false ) );
		$this->assertFalse( R::ready( R::ACCEPTED, 3, 4, true, false ) );
		$this->assertTrue( R::ready( R::ACCEPTED, 3, 4, true, true ) );
		$this->assertFalse( R::ready( R::PROPOSED, 3, 4, false, false ) );
	}

	public function testCompletedWhenBothReceived(): void {
		$this->assertTrue( R::completed( '2026-12-01 10:00:00', '2026-12-02 10:00:00' ) );
		$this->assertFalse( R::completed( '2026-12-01 10:00:00', '' ) );
		$this->assertFalse( R::completed( '0000-00-00 00:00:00', '2026-12-02 10:00:00' ) );
	}

	public function testExpiry(): void {
		$now = '2026-12-09 12:00:00';
		$this->assertTrue( R::expires( R::PROPOSED, '2026-12-09 11:59:59', 0, $now ) );
		$this->assertTrue( R::expires( R::ACCEPTED, '2026-12-09 12:00:00', 0, $now ) );
		$this->assertFalse( R::expires( R::ACCEPTED, '2026-12-01 12:00:00', 55, $now ), 'an order waits for its payment' );
		$this->assertFalse( R::expires( R::PROPOSED, '2026-12-10 12:00:00', 0, $now ) );
		$this->assertFalse( R::expires( R::AGREED, '2026-12-01 12:00:00', 0, $now ), 'agreed exchanges never expire' );
		$this->assertFalse( R::expires( R::PROPOSED, '', 0, $now ) );
		$this->assertSame( '2026-12-16 12:00:00', R::expiry( $now, 7 ) );
		$this->assertSame( '2026-12-10 12:00:00', R::expiry( $now, 0 ), 'at least one day' );
	}

	public function testOnlyAcceptedAndAgreedExchangesHoldStock(): void {
		$this->assertTrue( R::holds_stock( R::ACCEPTED ) );
		$this->assertTrue( R::holds_stock( R::AGREED ) );
		$this->assertFalse( R::holds_stock( R::PROPOSED ) );
		$this->assertFalse( R::holds_stock( R::CANCELLED ) );
	}

	public function testCommissionIsTakenFromWhatThePayeeGets(): void {
		$this->assertSame(
			array(
				'commission' => 80.0,
				'earning'    => 720.0,
			),
			R::money( 800.0, 10.0, 2 )
		);
		$this->assertSame(
			array(
				'commission' => 0.33,
				'earning'    => 2.0,
			),
			R::money( 2.33, 14.3, 2 )
		);
		$this->assertSame(
			array(
				'commission' => 0.0,
				'earning'    => 0.0,
			),
			R::money( 0.0, 10.0, 2 )
		);
		$this->assertSame( 12.5, R::rate( '12.5', '10' ) );
		$this->assertSame( 10.0, R::rate( '', '10' ), 'empty: the marketplace rate' );
		$this->assertSame( 0.0, R::rate( 'x', 'y' ) );
	}

	public function testSideOfASeller(): void {
		$this->assertSame( R::A, R::side_of( 4, 5, 4 ) );
		$this->assertSame( R::B, R::side_of( 4, 5, 5 ) );
		$this->assertNull( R::side_of( 4, 5, 6 ) );
		$this->assertNull( R::side_of( 4, 5, 0 ) );
		$this->assertSame( R::B, R::other( R::A ) );
	}

	public function testDashboardLists(): void {
		$this->assertSame( 'incoming', R::list_of( R::PROPOSED, R::A, R::B ) );
		$this->assertSame( 'outgoing', R::list_of( R::COUNTERED, R::A, R::A ) );
		$this->assertSame( 'active', R::list_of( R::ACCEPTED, R::A, R::A ) );
		$this->assertSame( 'active', R::list_of( R::AGREED, R::B, R::A ) );
		$this->assertSame( 'history', R::list_of( R::EXPIRED, R::B, R::A ) );
		$this->assertSame( array( R::PROPOSED, R::COUNTERED ), R::states_of( 'incoming' ) );
		$this->assertSame( R::FINAL, R::states_of( 'history' ) );
	}

	public function testWhoPaysIsTypedFromTheSideActing(): void {
		$this->assertSame( R::PAYER_A, R::payer_from( 'me', R::A ) );
		$this->assertSame( R::PAYER_B, R::payer_from( 'them', R::A ) );
		$this->assertSame( R::PAYER_B, R::payer_from( 'me', R::B ) );
		$this->assertSame( R::PAYER_A, R::payer_from( 'them', R::B ) );
		$this->assertSame( R::PAYER_NONE, R::payer_from( 'none', R::B ) );
		$this->assertSame( '', R::payer_from( 'a', R::B ), 'only me / them / none' );
		$this->assertSame( 'me', R::payer_for( R::PAYER_B, R::B ) );
		$this->assertSame( 'them', R::payer_for( R::PAYER_B, R::A ) );
		$this->assertSame( 'none', R::payer_for( R::PAYER_NONE, R::A ) );
	}
}
