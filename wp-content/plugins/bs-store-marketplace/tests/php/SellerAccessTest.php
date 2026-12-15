<?php
/**
 * A seller reaches only their own products and order parts.
 *
 * @package BlazingSun\StoreMarketplace
 */

declare(strict_types=1);

namespace BlazingSun\StoreMarketplace\Tests;

use BlazingSun\StoreMarketplace\Model\Seller;
use BlazingSun\StoreMarketplace\Service\SellerAccess;
use PHPUnit\Framework\TestCase;

final class SellerAccessTest extends TestCase {

	private \wpdb $db;

	protected function setUp(): void {
		$this->db = new \wpdb();
		// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- the in-memory wpdb of the tests.
		$GLOBALS['wpdb'] = $this->db;
	}

	private static function seller( int $id, string $status = 'active' ): Seller {
		return new Seller(
			array(
				'id_seller' => $id,
				'status'    => $status,
			)
		);
	}

	/** Scripts one paginate() answer: the count, then the rows. */
	private function answer( array $rows ): void {
		$this->db->results[] = (string) count( $rows );
		$this->db->results[] = $rows;
	}

	public function testOwnProductIsFound(): void {
		$this->answer(
			array(
				array(
					'id_mp_product' => 1,
					'id_product'    => 50,
					'id_seller'     => 4,
				),
			)
		);
		$this->assertNotNull( SellerAccess::product( self::seller( 4 ), 50 ) );
	}

	public function testAnotherSellersProductIsNot(): void {
		$this->answer(
			array(
				array(
					'id_mp_product' => 1,
					'id_product'    => 50,
					'id_seller'     => 5,
				),
			)
		);
		$this->assertNull( SellerAccess::product( self::seller( 4 ), 50 ) );
	}

	public function testTheShopsOwnProductIsNot(): void {
		$this->answer( array() );
		$this->assertNull( SellerAccess::product( self::seller( 4 ), 51 ) );
	}

	public function testNoIdNoQuery(): void {
		$this->assertNull( SellerAccess::product( self::seller( 4 ), 0 ) );
		$this->assertNull( SellerAccess::order( self::seller( 4 ), 0 ) );
		$this->assertSame( array(), $this->db->calls );
	}

	public function testOrderPartOfAnotherSellerIsNotFound(): void {
		$this->answer(
			array(
				array(
					'id_mp_order' => 9,
					'id_order'    => 30,
					'id_seller'   => 5,
				),
			)
		);
		$this->assertNull( SellerAccess::order( self::seller( 4 ), 30 ) );
	}

	public function testOwnOrderPartIsFound(): void {
		$this->answer(
			array(
				array(
					'id_mp_order' => 9,
					'id_order'    => 30,
					'id_seller'   => 5,
				),
				array(
					'id_mp_order' => 10,
					'id_order'    => 30,
					'id_seller'   => 4,
				),
			)
		);
		$this->assertSame( 10, SellerAccess::order( self::seller( 4 ), 30 )?->id() );
	}

	public function testOnlyActiveSellersMayChangeTheirShop(): void {
		$this->assertTrue( SellerAccess::may_sell( self::seller( 4 ) ) );
		$this->assertFalse( SellerAccess::may_sell( self::seller( 4, 'suspended' ) ) );
		$this->assertFalse( SellerAccess::may_sell( self::seller( 4, 'pending' ) ) );
		$this->assertFalse( SellerAccess::may_sell( null ) );
	}
}
