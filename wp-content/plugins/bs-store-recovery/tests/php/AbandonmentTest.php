<?php
/**
 * Tests of Service\Abandonment: furthest step, kind, when a cart counts as abandoned, recovered or lost.
 *
 * @package BlazingSun\StoreRecovery
 */

declare(strict_types=1);

namespace BlazingSun\StoreRecovery\Tests;

use BlazingSun\StoreRecovery\Service\Abandonment;
use PHPUnit\Framework\TestCase;

final class AbandonmentTest extends TestCase {

	private const NOW = 1_800_000_000;

	private static function row( array $more = array() ): array {
		return $more + array(
			'status'        => 'active',
			'products'      => 2,
			'date_activity' => self::NOW - 30 * 60,
			'reminders'     => 0,
			'clicks'        => 0,
		);
	}

	public function test_the_furthest_step_wins(): void {
		$this->assertSame( 'address', Abandonment::furthest( '', 'address' ) );
		$this->assertSame( 'payment', Abandonment::furthest( 'payment', 'address' ), 'going back does not lower it' );
		$this->assertSame( 'payment_started', Abandonment::furthest( 'payment', 'payment_started' ) );
		$this->assertSame( 'shipping', Abandonment::furthest( 'shipping', 'bogus' ), 'unknown steps are ignored' );
	}

	public function test_a_cart_becomes_a_checkout_once_a_step_is_reached(): void {
		$this->assertSame( 'cart', Abandonment::kind( '' ) );
		$this->assertSame( 'checkout', Abandonment::kind( 'summary' ) );
		$this->assertSame( 'checkout', Abandonment::kind( 'payment_started' ) );
	}

	public function test_idle_carts_with_products_are_abandoned_after_the_delay(): void {
		$this->assertSame( 'active', Abandonment::after_idle( self::row(), self::NOW, 60, 30 ), '30 minutes idle' );
		$this->assertSame( 'abandoned', Abandonment::after_idle( self::row( array( 'date_activity' => self::NOW - 3600 ) ), self::NOW, 60, 30 ), 'exactly 60 minutes' );
		$this->assertSame(
			'active',
			Abandonment::after_idle(
				self::row(
					array(
						'date_activity' => self::NOW - 7200,
						'products'      => 0,
					)
				),
				self::NOW,
				60,
				30
			),
			'an empty cart is never abandoned'
		);
	}

	public function test_old_carts_are_lost_and_closed_carts_stay_closed(): void {
		$old = self::NOW - 31 * 86400;
		$this->assertSame( 'lost', Abandonment::after_idle( self::row( array( 'date_activity' => $old ) ), self::NOW, 60, 30 ) );
		$this->assertSame(
			'lost',
			Abandonment::after_idle(
				self::row(
					array(
						'date_activity' => $old,
						'status'        => 'abandoned',
					)
				),
				self::NOW,
				60,
				30
			)
		);
		$this->assertSame(
			'recovered',
			Abandonment::after_idle(
				self::row(
					array(
						'date_activity' => $old,
						'status'        => 'recovered',
					)
				),
				self::NOW,
				60,
				30
			)
		);
		$this->assertSame( 'converted', Abandonment::after_idle( self::row( array( 'status' => 'converted' ) ), self::NOW, 60, 30 ) );
	}

	public function test_activity_reopens_an_abandoned_cart_but_not_a_closed_one(): void {
		$this->assertSame( 'active', Abandonment::after_activity( 'abandoned' ) );
		$this->assertSame( 'active', Abandonment::after_activity( 'lost' ), 'a lost cart the visitor fills again is followed again' );
		$this->assertSame( 'recovered', Abandonment::after_activity( 'recovered' ) );
		$this->assertSame( 'converted', Abandonment::after_activity( 'converted' ) );
	}

	public function test_an_order_recovers_an_abandoned_or_reminded_cart_else_it_is_a_plain_sale(): void {
		$this->assertSame( 'recovered', Abandonment::after_order( self::row( array( 'status' => 'abandoned' ) ) ) );
		$this->assertSame( 'recovered', Abandonment::after_order( self::row( array( 'reminders' => 1 ) ) ), 'came back and bought before the next run' );
		$this->assertSame( 'recovered', Abandonment::after_order( self::row( array( 'clicks' => 1 ) ) ) );
		$this->assertSame( 'converted', Abandonment::after_order( self::row() ) );
	}

	public function test_emptying_an_abandoned_cart_loses_it_and_an_active_one_is_forgotten(): void {
		$this->assertSame( 'lost', Abandonment::after_empty( 'abandoned' ) );
		$this->assertSame( 'forget', Abandonment::after_empty( 'active' ) );
		$this->assertSame( 'recovered', Abandonment::after_empty( 'recovered' ) );
	}
}
