<?php
/**
 * Tests for the multistore model rules: the default shop and a group with shops cannot be deleted.
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

namespace BlazingSun\Store\Tests;

use BlazingSun\Store\Model\Shop;
use BlazingSun\Store\Model\ShopGroup;
use BlazingSun\Store\Model\ShopUrl;
use PHPUnit\Framework\TestCase;
use wpdb;

final class MultistoreRulesTest extends TestCase {

	private wpdb $db;

	protected function setUp(): void {
		$this->db = new wpdb();
		// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- the models read the global; the test swaps in its in-memory stand-in.
		$GLOBALS['wpdb'] = $this->db;
	}

	public function testDefaultShopCannotBeDeleted(): void {
		$shop = new Shop(
			array(
				'id_shop' => Shop::DEFAULT_ID,
				'name'    => 'Default',
			)
		);

		$this->assertFalse( $shop->delete() );
		$this->assertSame( array(), $this->db->calls );
	}

	public function testOtherShopIsSoftDeleted(): void {
		$shop = new Shop(
			array(
				'id_shop' => 2,
				'name'    => 'Second',
			)
		);

		$this->assertTrue( $shop->delete() );
		$this->assertSame( 'update', $this->db->calls[0][0] );
		$this->assertSame( array( 'deleted' => 1 ), $this->db->calls[0][1][1] );
	}

	public function testGroupWithShopsCannotBeDeleted(): void {
		$this->db->results = array( 2, array() );
		$group             = new ShopGroup( array( 'id_shop_group' => 3 ) );

		$this->assertFalse( $group->delete() );
		$this->assertStringContainsString( '"id_shop_group",3', $this->db->calls[0][1] );
		$this->assertNotContains( 'update', array_column( $this->db->calls, 0 ) );
	}

	public function testEmptyGroupIsDeleted(): void {
		$this->db->results = array( 0, array() );
		$group             = new ShopGroup( array( 'id_shop_group' => 3 ) );

		$this->assertTrue( $group->delete() );
		$this->assertSame( 'update', $this->db->calls[2][0] );
	}

	public function testSharedOrdersNeedSharedCustomers(): void {
		$group = new ShopGroup(
			array(
				'name'        => 'EU',
				'share_order' => 1,
			)
		);
		$this->assertSame( array( 'share_order' => 'invalid' ), $group->validate() );

		$group->set( 'share_customer', 1 );
		$this->assertSame( array(), $group->validate() );
	}

	public function testSavingMainUrlClearsTheOtherMainUrlsOfTheShop(): void {
		$url = new ShopUrl(
			array(
				'id_shop' => 2,
				'domain'  => 'shop.example.com',
				'main'    => 1,
			)
		);

		$this->assertTrue( $url->save() );
		$this->assertSame( 'insert', $this->db->calls[0][0] );
		$this->assertSame( 'query', $this->db->calls[1][0] );
		$this->assertStringContainsString( 'SET main = 0', $this->db->calls[1][1] );
		$this->assertStringContainsString( '"wp_bs_store_shop_url",2,7', $this->db->calls[1][1] );
	}
}
