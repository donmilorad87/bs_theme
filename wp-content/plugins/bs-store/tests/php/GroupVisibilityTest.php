<?php
/**
 * Category visibility per customer group (category_group), as in thirty bees: a category and the products in it are
 * shown only to the groups linked to the category.
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

namespace BlazingSun\Store\Tests;

use BlazingSun\Store\Service\CatalogRepository;
use BlazingSun\Store\Service\ProductRepository;
use PHPUnit\Framework\TestCase;

final class GroupVisibilityTest extends TestCase {

	private \wpdb $db;

	protected function setUp(): void {
		$this->db = new \wpdb();
	}

	public function test_categories_are_visible_to_their_groups_only(): void {
		$catalog = new CatalogRepository( $this->db );
		$this->assertTrue( $catalog->visible( 9 ), 'no limit: everything is visible' );
		$catalog->limit_to_groups( array( 1 ) );
		$this->db->results = array(
			array(
				array(
					'id_category' => '2',
					'id_group'    => '1',
				),
				array(
					'id_category' => '3',
					'id_group'    => '3',
				),
			),
		);
		$this->assertTrue( $catalog->visible( 2 ) );
		$this->assertFalse( $catalog->visible( 3 ) );
		$this->assertFalse( $catalog->visible( 4 ) );
	}

	public function test_children_skip_hidden_categories(): void {
		$catalog = new CatalogRepository( $this->db );
		$catalog->limit_to_groups( array( 1 ) );
		$row               = static fn( int $id ): array => array(
			'id_category'  => $id,
			'id_parent'    => 2,
			'active'       => 1,
			'position'     => $id,
			'level_depth'  => 2,
			'link_rewrite' => 'c' . $id,
		);
		$this->db->results = array(
			array( $row( 5 ), $row( 6 ) ),
			array(
				array(
					'id_category' => '6',
					'id_group'    => '1',
				),
			),
		);
		$this->assertSame( array( 6 ), array_column( $catalog->children( 2 ), 'id_category' ) );
		$this->assertSame( 0, $catalog->category_id_by_rewrite( 'c5' ) );
		$this->assertSame( 6, $catalog->category_id_by_rewrite( 'c6' ) );
	}

	public function test_product_lists_carry_the_group_condition_only_when_limited(): void {
		$products          = new ProductRepository( $this->db );
		$this->db->results = array( 0, array() );
		$products->by_category( 2, 1, 10 );
		$this->assertStringNotContainsString( 'category_group', $this->db->calls[0][1] );

		$products->limit_to_groups( array( 1, 3 ) );
		$this->db->calls = array();
		// The search first reads its settings, aliases and candidates (ProductSearch), then lists with the group condition.
		$this->db->results = array(
			0,
			array(),
			array(),
			array(),
			array( array( 'id_product' => 9 ) ),
			array(
				array(
					'id_product' => 9,
					'name'       => 'Boots',
				),
			),
			array(),
			array(),
			array(),
			array(),
			array(),
			array(),
			0,
			array(),
		);
		$products->by_category( 2, 1, 10 );
		$products->listing( array( 'search' => 'boot' ), 1, 10 );
		$lists = array_filter( $this->db->calls, static fn( array $call ): bool => str_starts_with( $call[1], 'SELECT COUNT(*)' ) || str_starts_with( $call[1], 'SELECT p.*' ) );
		$this->assertCount( 4, $lists );
		foreach ( $lists as $call ) {
			$this->assertStringContainsString( 'wp_bs_store_category_group', $call[1] );
			$this->assertStringContainsString( '"wp_bs_store_category_product","wp_bs_store_category_group",1,3', $call[1] );
		}
	}

	public function test_an_empty_group_list_shows_nothing(): void {
		$products = new ProductRepository( $this->db );
		$products->limit_to_groups( array() );
		$this->db->results = array( 0 );
		$this->assertFalse( $products->visible( 4 ) );
		$this->assertStringContainsString( ',0', $this->db->calls[0][1] );
	}
}
