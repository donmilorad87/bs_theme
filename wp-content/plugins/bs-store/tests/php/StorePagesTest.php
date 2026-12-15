<?php
/**
 * Tests of StorePages: which owner-built page a store view is printed with, and creating the default pages only once.
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

namespace BlazingSun\Store\Tests;

use BlazingSun\Store\Service\Configuration;
use BlazingSun\Store\Service\StorePages;
use PHPUnit\Framework\TestCase;
use wpdb;

final class StorePagesTest extends TestCase {

	/** @var array<int,string> page id => post status */
	private array $statuses = array();

	/** @var array<int,array<string,mixed>> posts handed to the insert callback */
	private array $inserted = array();

	private function pages( array $settings ): StorePages {
		$db   = new wpdb();
		$rows = array();
		foreach ( $settings as $name => $value ) {
			$rows[] = array(
				'name'          => $name,
				'value'         => (string) $value,
				'id_shop_group' => '0',
				'id_shop'       => '0',
			);
		}
		$db->results[] = $rows;

		return new StorePages(
			new Configuration( $db ),
			fn( int $id ): string => $this->statuses[ $id ] ?? '',
			function ( array $post ): int {
				$id                    = 100 + count( $this->inserted );
				$this->inserted[]      = $post;
				$this->statuses[ $id ] = (string) $post['post_status'];
				return $id;
			}
		);
	}

	public function test_each_view_template_uses_its_page(): void {
		$this->statuses = array(
			11 => 'publish',
			12 => 'publish',
			15 => 'private',
			16 => 'private',
		);
		$pages          = $this->pages(
			array(
				'BS_PAGE_STORE'    => 11,
				'BS_PAGE_CART'     => 12,
				'BS_PAGE_CATEGORY' => 15,
				'BS_PAGE_PRODUCT'  => 16,
			)
		);

		$this->assertSame( 11, $pages->page_for( 'home' ) );
		$this->assertSame( 12, $pages->page_for( 'cart' ) );
		$this->assertSame( 16, $pages->page_for( 'product' ) );
		$this->assertSame( 15, $pages->page_for( 'category' ) );
		$this->assertSame( 15, $pages->page_for( 'brand' ), 'brand lists share the category template' );
		$this->assertSame( 15, $pages->page_for( 'listing' ), 'new, price drop and search lists share it too' );
	}

	public function test_no_page_falls_back_to_the_php_template(): void {
		$this->statuses = array(
			12 => 'trash',
			13 => 'draft',
		);
		$pages          = $this->pages(
			array(
				'BS_PAGE_CART'     => 12,
				'BS_PAGE_CHECKOUT' => 13,
			)
		);

		$this->assertSame( 0, $pages->page_for( 'cart' ), 'a page in the bin is not used' );
		$this->assertSame( 0, $pages->page_for( 'checkout' ), 'a draft is not used' );
		$this->assertSame( 0, $pages->page_for( 'account' ), 'never chosen' );
		$this->assertSame( 0, $pages->page_for( 'product' ), 'deleted for good: no status' );
		$this->assertSame( 0, $pages->page_for( 'order-confirmation' ), 'pages without a block page keep their template' );
		$this->assertSame( 0, $pages->page_for( 'maintenance' ) );
	}

	public function test_create_missing_makes_only_what_is_gone_and_is_idempotent(): void {
		$this->statuses = array( 12 => 'publish' );
		$pages          = $this->pages( array( 'BS_PAGE_CART' => 12 ) );

		$created = $pages->create_missing( static fn( string $key ): string => '<!-- wp:bs-store/' . $key . ' /-->' );
		$this->assertSame( array( 'store', 'checkout', 'account', 'category', 'product' ), $created );
		$this->assertSame( 'publish', $this->inserted[0]['post_status'] );
		$this->assertSame( 'page', $this->inserted[0]['post_type'] );
		$this->assertSame( '<!-- wp:bs-store/store /-->', $this->inserted[0]['post_content'] );
		$this->assertSame( 'private', $this->inserted[3]['post_status'], 'the category template is not a public page' );
		$this->assertSame( 'noindex', $this->inserted[0]['meta_input']['bs_seo_robots_index'], 'kept out of the theme sitemap' );
		$this->assertSame( 100, $pages->page_for( 'home' ) );

		$this->assertSame( array(), $pages->create_missing( static fn(): string => '' ), 'a second run creates nothing' );
		$this->assertCount( 5, $this->inserted );
	}

	public function test_a_failed_insert_is_not_saved(): void {
		$db            = new wpdb();
		$db->results[] = array();
		$pages         = new StorePages( new Configuration( $db ), static fn(): string => '', static fn(): int => 0 );

		$this->assertSame( array(), $pages->create_missing( static fn(): string => '' ) );
		$this->assertSame( 0, $pages->page_for( 'home' ) );
	}

	public function test_first_run_is_detected_by_the_missing_setting(): void {
		$this->assertTrue( $this->pages( array() )->never_created() );
		$this->assertFalse( $this->pages( array( 'BS_PAGE_STORE' => 0 ) )->never_created(), 'a cleared choice is a choice' );
	}

	public function test_page_ids_list_only_live_pages(): void {
		$this->statuses = array(
			11 => 'publish',
			16 => 'private',
		);
		$pages          = $this->pages(
			array(
				'BS_PAGE_STORE'   => 11,
				'BS_PAGE_CART'    => 99,
				'BS_PAGE_PRODUCT' => 16,
			)
		);

		$this->assertSame(
			array(
				'store'   => 11,
				'product' => 16,
			),
			$pages->ids()
		);
	}
}
