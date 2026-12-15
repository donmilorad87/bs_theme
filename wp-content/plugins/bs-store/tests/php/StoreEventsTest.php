<?php
/**
 * The actions bs_store_cart_changed and bs_store_checkout_step (Service\StoreEvents) and where the store fires them.
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

namespace BlazingSun\Store\Tests;

use BlazingSun\Store\Model\Cart;
use BlazingSun\Store\Service\CartService;
use BlazingSun\Store\Service\StoreEvents;
use PHPUnit\Framework\TestCase;

final class StoreEventsTest extends TestCase {

	protected function setUp(): void {
		// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- in-memory database of the tests.
		$GLOBALS['wpdb'] = new \wpdb();
		// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- the shared test registry of the stubbed do_action().
		$GLOBALS['bs_test_actions'] = array();
	}

	protected function tearDown(): void {
		unset( $GLOBALS['bs_test_actions'] );
	}

	/** @return array<int,array{0:string,1:array<int,mixed>}> */
	private static function actions(): array {
		return $GLOBALS['bs_test_actions'];
	}

	public function test_cart_changed_names_the_cart(): void {
		$cart = new Cart( array( 'id_cart' => 12 ) );
		StoreEvents::cart_changed( $cart );
		$this->assertSame( array( array( 'bs_store_cart_changed', array( $cart, null ) ) ), self::actions() );
		StoreEvents::cart_changed( new Cart() );
		$this->assertCount( 1, self::actions(), 'an unsaved cart is not announced' );
	}

	public function test_checkout_step_needs_a_cart_and_a_step(): void {
		$cart = new Cart( array( 'id_cart' => 12 ) );
		StoreEvents::checkout_step( $cart, 'address' );
		StoreEvents::checkout_step( null, 'address' );
		StoreEvents::checkout_step( $cart, '' );
		$this->assertSame( array( array( 'bs_store_checkout_step', array( $cart, 'address' ) ) ), self::actions() );
	}

	public function test_checkout_view_sends_the_shown_step_and_returns_the_view(): void {
		$cart = new Cart( array( 'id_cart' => 4 ) );
		$view = array(
			'step'  => 'payment',
			'other' => 1,
		);
		$this->assertSame( $view, StoreEvents::checkout_view( $cart, $view ) );
		$this->assertSame( 'payment', self::actions()[0][1][1] );
		$this->assertSame( 'payment_started', StoreEvents::STEP_PAYMENT_STARTED );
	}

	public function test_every_saved_cart_change_fires_the_action(): void {
		$service = ( new \ReflectionClass( CartService::class ) )->newInstanceWithoutConstructor();
		$touch   = new \ReflectionMethod( CartService::class, 'touch' );
		$cart    = new Cart( array( 'id_cart' => 9 ) );
		$this->assertSame( array(), $touch->invoke( $service, $cart ) );
		$this->assertSame( 'bs_store_cart_changed', self::actions()[0][0] );
		$this->assertSame( 9, self::actions()[0][1][0]->id() );
		$this->assertSame( $service, self::actions()[0][1][1], 'the service of the change comes along' );
	}
}
