<?php
/**
 * Exchange parts that touch the store: stock held and given back, ownership of an exchange, the payee's credit and the
 * payment methods an exchange surcharge may use.
 *
 * @package BlazingSun\StoreMarketplace
 */

declare(strict_types=1);

namespace BlazingSun\StoreMarketplace\Tests;

use BlazingSun\Store\Service\Configuration;
use BlazingSun\Store\Service\ShopContext;
use BlazingSun\Store\Service\StockService;
use BlazingSun\StoreMarketplace\Exchange\Exchange;
use BlazingSun\StoreMarketplace\Exchange\ExchangeLedger;
use BlazingSun\StoreMarketplace\Exchange\ExchangePayment;
use BlazingSun\StoreMarketplace\Exchange\ExchangeRules;
use BlazingSun\StoreMarketplace\Exchange\ExchangeService;
use BlazingSun\StoreMarketplace\Exchange\ExchangeStock;
use BlazingSun\StoreMarketplace\Model\Seller;
use PHPUnit\Framework\TestCase;

final class ExchangeStoreTest extends TestCase {

	private \wpdb $db;

	protected function setUp(): void {
		$this->db = new \wpdb();
		// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- the in-memory wpdb of the tests.
		$GLOBALS['wpdb'] = $this->db;
	}

	private function stock(): ExchangeStock {
		return new ExchangeStock( $this->db, new StockService( $this->db, new Configuration( new \wpdb() ), ShopContext::resolve( array(), array(), array(), 'example.com', '/' ) ), true );
	}

	private static function exchange( array $values = array() ): Exchange {
		return new Exchange(
			$values + array(
				'id_exchange'            => 12,
				'id_seller_a'            => 4,
				'id_product_a'           => 40,
				'id_product_attribute_a' => 0,
				'id_seller_b'            => 5,
				'id_product_b'           => 50,
				'id_product_attribute_b' => 0,
				'payer'                  => 'a',
				'amount'                 => 800,
				'state'                  => 'accepted',
			)
		);
	}

	/** Queries that changed a quantity, with the change. */
	private function stock_changes(): array {
		$changes = array();
		foreach ( $this->db->calls as $call ) {
			if ( 'query' === $call[0] && str_contains( (string) $call[1], 'ON DUPLICATE KEY UPDATE quantity = quantity +' ) ) {
				$args      = json_decode( substr( (string) $call[1], strpos( (string) $call[1], ' | ' ) + 3 ), true );
				$changes[] = array( $args[1], $args[7] );
			}
		}

		return $changes;
	}

	public function testReservingTakesOneOfEachAfterLockingTheRows(): void {
		$this->db->results = array( array(), '2', '1' );
		$exchange          = self::exchange();
		$this->assertSame( '', $this->stock()->reserve( $exchange ) );
		$this->assertStringContainsString( 'FOR UPDATE', (string) $this->db->calls[0][1] );
		$this->assertSame( array( array( 40, -1 ), array( 50, -1 ) ), $this->stock_changes() );
		$this->assertSame( 1, $exchange->get( 'reserved' ) );
	}

	public function testReservingRefusesAnItemNoLongerInStockAndChangesNothing(): void {
		$this->db->results = array( array(), '2', '0' );
		$exchange          = self::exchange();
		$this->assertSame( ExchangeRules::B, $this->stock()->reserve( $exchange ) );
		$this->assertSame( array(), $this->stock_changes() );
		$this->assertSame( 0, $exchange->get( 'reserved' ) );
	}

	public function testReleasingGivesBothBackOnce(): void {
		$exchange = self::exchange( array( 'reserved' => 1 ) );
		$this->assertTrue( $this->stock()->release( $exchange ) );
		$this->assertSame( array( array( 40, 1 ), array( 50, 1 ) ), $this->stock_changes() );
		$this->assertSame( 0, $exchange->get( 'reserved' ) );
		$this->db->calls = array();
		$this->assertTrue( $this->stock()->release( $exchange ), 'nothing held: nothing to give back' );
		$this->assertSame( array(), $this->stock_changes() );
	}

	public function testOnlyThePartiesReachAnExchange(): void {
		$row = array(
			'id_exchange' => 12,
			'id_seller_a' => 4,
			'id_seller_b' => 5,
			'state'       => 'proposed',
		);
		foreach ( array(
			4 => ExchangeRules::A,
			5 => ExchangeRules::B,
		) as $id_seller => $side ) {
			$this->db->results = array( $row );
			$found             = ExchangeService::find_for( new Seller( array( 'id_seller' => $id_seller ) ), 12 );
			$this->assertSame( $side, $found[1] ?? null );
		}
		$this->db->results = array( $row );
		$this->assertNull( ExchangeService::find_for( new Seller( array( 'id_seller' => 6 ) ), 12 ), 'a third seller' );
		$this->db->results = array( null );
		$this->assertNull( ExchangeService::find_for( new Seller( array( 'id_seller' => 4 ) ), 13 ), 'missing' );
		$this->db->calls = array();
		$this->assertNull( ExchangeService::find_for( new Seller( array( 'id_seller' => 4 ) ), 0 ) );
		$this->assertNull( ExchangeService::find_for( new Seller(), 12 ), 'no seller' );
		$this->assertSame( array(), $this->db->calls );
	}

	public function testThePayeeIsCreditedTheDifferenceLessTheCommission(): void {
		$this->db->results = array( '0', array() );
		$exchange          = self::exchange(
			array(
				'id_order'    => 30,
				'id_currency' => 3,
				'rate'        => 10,
				'commission'  => 80,
				'earning'     => 720,
				'date_paid'   => '2026-12-09 10:00:00',
			)
		);
		$this->assertTrue( ( new ExchangeLedger() )->credit( $exchange, 77, '2026-12-10 10:00:00' ) );
		$inserts = array_values( array_filter( $this->db->calls, static fn( array $c ): bool => 'insert' === $c[0] ) );
		$this->assertCount( 2, $inserts );
		$part = $inserts[0][1][1];
		$this->assertSame( 30, $part['id_order'] );
		$this->assertSame( 5, $part['id_seller'], 'A paid, so B is credited' );
		$this->assertSame( 800.0, $part['products_tax_incl'] );
		$this->assertSame( 80.0, $part['commission'] );
		$this->assertSame( 720.0, $part['earning'] );
		$this->assertSame( 'delivered', $part['status'] );
		$this->assertSame( '2026-12-10 10:00:00', $part['date_settle'], 'available as soon as the exchange is completed' );
		$this->assertSame( 77, $inserts[1][1][1]['id_order_detail'] );
	}

	public function testNothingIsCreditedWithoutAPaymentOrTwice(): void {
		$this->assertTrue( ( new ExchangeLedger() )->credit( self::exchange( array( 'payer' => 'none' ) ), 0, '2026-12-10 10:00:00' ) );
		$this->assertTrue( ( new ExchangeLedger() )->credit( self::exchange( array( 'id_order' => 30 ) ), 77, '2026-12-10 10:00:00' ), 'not paid' );
		$this->assertSame( array(), $this->db->calls );
		$this->db->results = array(
			'1',
			array(
				array(
					'id_mp_order' => 3,
					'id_order'    => 30,
					'id_seller'   => 5,
				),
			),
		);
		$this->assertTrue(
			( new ExchangeLedger() )->credit(
				self::exchange(
					array(
						'id_order'  => 30,
						'date_paid' => '2026-12-09 10:00:00',
					)
				),
				77,
				'2026-12-10 10:00:00'
			)
		);
		$this->assertSame( array(), array_filter( $this->db->calls, static fn( array $c ): bool => 'insert' === $c[0] ) );
	}

	public function testASurchargeIsNeverPaidOnDeliveryOrInTheShop(): void {
		$this->assertSame(
			array( 'bankwire', 'stripe', 'paypal' ),
			array_keys(
				ExchangePayment::allowed(
					array(
						'cashondelivery' => 1,
						'storepayment'   => 1,
						'bankwire'       => 1,
						'stripe'         => 1,
						'paypal'         => 1,
					)
				)
			)
		);
	}
}
