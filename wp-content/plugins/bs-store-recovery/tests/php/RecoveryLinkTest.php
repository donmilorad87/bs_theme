<?php
/**
 * Tests of Service\RecoveryLink: signed, expiring links that name the followed cart and the reminder that was clicked.
 *
 * @package BlazingSun\StoreRecovery
 */

declare(strict_types=1);

namespace BlazingSun\StoreRecovery\Tests;

use BlazingSun\StoreRecovery\Service\RecoveryLink;
use PHPUnit\Framework\TestCase;

final class RecoveryLinkTest extends TestCase {

	public function test_a_link_names_the_cart_and_the_reminder(): void {
		$token = RecoveryLink::token( 12, 40, 5000, 'key' );
		$this->assertSame(
			array(
				'id_recovery_cart' => 12,
				'id_event'         => 40,
			),
			RecoveryLink::parse( $token, 4999, 'key' )
		);
	}

	public function test_expired_forged_or_foreign_tokens_are_refused(): void {
		$token = RecoveryLink::token( 12, 40, 5000, 'key' );
		$this->assertNull( RecoveryLink::parse( $token, 5001, 'key' ) );
		$this->assertNull( RecoveryLink::parse( $token, 10, 'other key' ) );
		$this->assertNull( RecoveryLink::parse( \BlazingSun\Store\Notify\Token::sign( array( 'email', 'a@b.c' ), 0, 'key' ), 10, 'key' ), 'an unsubscribe token is not a cart link' );
		$this->assertNull( RecoveryLink::parse( \BlazingSun\Store\Notify\Token::sign( array( 'r', '0', '1' ), 0, 'key' ), 10, 'key' ) );
	}

	public function test_target_is_the_cart_or_the_checkout_step_left(): void {
		$this->assertSame( 'cart', RecoveryLink::target( 'cart', '' ) );
		$this->assertSame( 'cart', RecoveryLink::target( 'checkout', 'summary' ) );
		$this->assertSame( 'address', RecoveryLink::target( 'checkout', 'address' ) );
		$this->assertSame( 'payment', RecoveryLink::target( 'checkout', 'payment_started' ) );
		$this->assertSame( 'cart', RecoveryLink::target( 'checkout', 'login' ), 'the login step is shown by the checkout itself' );
	}
}
