<?php
/**
 * Tests for ShopContext: which shop answers a request, from rows passed in.
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

namespace BlazingSun\Store\Tests;

use BlazingSun\Store\Service\ShopContext;
use PHPUnit\Framework\TestCase;

final class ShopContextTest extends TestCase {

	private function url( int $id, int $shop, string $domain, string $virtual = '', int $main = 0, int $active = 1 ): array {
		return array(
			'id_shop_url'  => (string) $id,
			'id_shop'      => (string) $shop,
			'domain'       => $domain,
			'domain_ssl'   => $domain,
			'physical_uri' => '/',
			'virtual_uri'  => $virtual,
			'main'         => (string) $main,
			'active'       => (string) $active,
		);
	}

	private function shops(): array {
		return array(
			array(
				'id_shop'       => '1',
				'id_shop_group' => '1',
				'active'        => '1',
				'deleted'       => '0',
			),
			array(
				'id_shop'       => '2',
				'id_shop_group' => '2',
				'active'        => '1',
				'deleted'       => '0',
			),
			array(
				'id_shop'       => '3',
				'id_shop_group' => '2',
				'active'        => '1',
				'deleted'       => '0',
			),
			array(
				'id_shop'       => '4',
				'id_shop_group' => '2',
				'active'        => '0',
				'deleted'       => '0',
			),
		);
	}

	private function group_rows(): array {
		return array(
			array(
				'id_shop_group'  => '1',
				'share_customer' => '0',
				'share_order'    => '0',
				'share_stock'    => '0',
			),
			array(
				'id_shop_group'  => '2',
				'share_customer' => '1',
				'share_order'    => '0',
				'share_stock'    => '1',
			),
		);
	}

	private function resolve( array $urls, string $host, string $path ): ShopContext {
		return ShopContext::resolve( $urls, $this->shops(), $this->group_rows(), $host, $path );
	}

	public function testHostPicksItsShopAndGroupFlags(): void {
		$context = $this->resolve( array( $this->url( 1, 2, 'shop2.example.com', '', 1 ) ), 'Shop2.Example.com', '/products/' );

		$this->assertSame( 2, $context->shop_id() );
		$this->assertSame( 2, $context->shop_group_id() );
		$this->assertTrue( $context->share_customer() );
		$this->assertFalse( $context->share_order() );
		$this->assertTrue( $context->share_stock() );
	}

	public function testLongestFolderWinsOnTheSameDomain(): void {
		$urls = array(
			$this->url( 1, 2, 'example.com', '', 1 ),
			$this->url( 2, 3, 'example.com', 'en/', 1 ),
		);

		$this->assertSame( 3, $this->resolve( $urls, 'example.com', '/en/products' )->shop_id() );
		$this->assertSame( 3, $this->resolve( $urls, 'example.com', '/en' )->shop_id() );
		$this->assertSame( 2, $this->resolve( $urls, 'example.com', '/english' )->shop_id() );
	}

	public function testMainUrlWinsOverAnotherUrlForTheSameAddress(): void {
		$urls = array(
			$this->url( 1, 3, 'example.com' ),
			$this->url( 2, 2, 'example.com', '', 1 ),
		);

		$this->assertSame( 2, $this->resolve( $urls, 'example.com', '/' )->shop_id() );
	}

	public function testPortIsIgnoredUnlessTheDomainHasOne(): void {
		$this->assertSame( 2, $this->resolve( array( $this->url( 1, 2, 'example.com' ) ), 'example.com:8443', '/' )->shop_id() );
	}

	public function testUnknownHostInactiveUrlAndInactiveShopFallBackToTheDefaultShop(): void {
		$this->assertSame( 1, $this->resolve( array( $this->url( 1, 2, 'example.com' ) ), 'other.com', '/' )->shop_id() );
		$this->assertSame( 1, $this->resolve( array( $this->url( 1, 2, 'example.com', '', 1, 0 ) ), 'example.com', '/' )->shop_id() );
		$fallback = $this->resolve( array( $this->url( 1, 4, 'example.com' ) ), 'example.com', '/' );
		$this->assertSame( 1, $fallback->shop_id() );
		$this->assertSame( 1, $fallback->shop_group_id() );
		$this->assertFalse( $fallback->share_customer() );
	}

	public function testNoRowsAtAllGiveTheDefaultShop(): void {
		$context = ShopContext::resolve( array(), array(), array(), 'example.com', '/' );

		$this->assertSame( 1, $context->shop_id() );
		$this->assertSame( 1, $context->shop_group_id() );
	}
}
