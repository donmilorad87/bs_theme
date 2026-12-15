<?php
/**
 * Tests for the category tree: depth, nested-set bounds, sibling order, descendant check and parent picker.
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

namespace BlazingSun\Store\Tests;

use BlazingSun\Store\Service\CategoryTree;
use PHPUnit\Framework\TestCase;

final class CategoryTreeTest extends TestCase {

	/**
	 * Root > Home > (Shoes at position 0 > Boots, Shirts at position 1).
	 *
	 * @return array<int,array<string,int|string>>
	 */
	private function rows(): array {
		return array(
			array(
				'id_category' => 1,
				'id_parent'   => 0,
				'position'    => 0,
				'name'        => 'Root',
			),
			array(
				'id_category' => 2,
				'id_parent'   => 1,
				'position'    => 0,
				'name'        => 'Home',
			),
			array(
				'id_category' => 3,
				'id_parent'   => 2,
				'position'    => 1,
				'name'        => 'Shirts',
			),
			array(
				'id_category' => 4,
				'id_parent'   => 2,
				'position'    => 0,
				'name'        => 'Shoes',
			),
			array(
				'id_category' => 5,
				'id_parent'   => 4,
				'position'    => 7,
				'name'        => 'Boots',
			),
		);
	}

	public function testComputeGivesDepthBoundsAndPositionInTreeOrder(): void {
		$tree = CategoryTree::compute( $this->rows() );

		$this->assertSame( array( 1, 2, 4, 5, 3 ), array_keys( $tree ) );
		$this->assertSame(
			array(
				'level_depth' => 0,
				'nleft'       => 1,
				'nright'      => 10,
				'position'    => 0,
			),
			$tree[1]
		);
		$this->assertSame( array( 2, 3, 6, 0 ), array_values( $tree[4] ) );
		$this->assertSame( array( 3, 4, 5, 0 ), array_values( $tree[5] ), 'a lone child gets position 0' );
		$this->assertSame( array( 2, 7, 8, 1 ), array_values( $tree[3] ) );
	}

	public function testSiblingsWithTheSamePositionAreOrderedById(): void {
		$rows   = $this->rows();
		$rows[] = array(
			'id_category' => 6,
			'id_parent'   => 2,
			'position'    => 0,
			'name'        => 'Hats',
		);
		$tree   = CategoryTree::compute( $rows );

		$this->assertSame( 0, $tree[4]['position'] );
		$this->assertSame( 1, $tree[6]['position'] );
		$this->assertSame( 2, $tree[3]['position'] );
	}

	public function testRowsOutsideTheTreeAreLeftOut(): void {
		$rows   = $this->rows();
		$rows[] = array(
			'id_category' => 8,
			'id_parent'   => 99,
			'position'    => 0,
			'name'        => 'Orphan',
		);
		$rows[] = array(
			'id_category' => 9,
			'id_parent'   => 10,
			'position'    => 0,
			'name'        => 'Loop A',
		);
		$rows[] = array(
			'id_category' => 10,
			'id_parent'   => 9,
			'position'    => 0,
			'name'        => 'Loop B',
		);

		$this->assertSame( array( 1, 2, 4, 5, 3 ), array_keys( CategoryTree::compute( $rows ) ) );
		$this->assertSame( array(), CategoryTree::compute( array() ) );
	}

	public function testIsDescendant(): void {
		$parents = array_column( $this->rows(), 'id_parent', 'id_category' );

		$this->assertTrue( CategoryTree::is_descendant( $parents, 2, 5 ) );
		$this->assertTrue( CategoryTree::is_descendant( $parents, 4, 4 ), 'a category is its own descendant' );
		$this->assertFalse( CategoryTree::is_descendant( $parents, 4, 3 ) );
		$this->assertFalse( CategoryTree::is_descendant( $parents, 4, 99 ) );
		$this->assertFalse(
			CategoryTree::is_descendant(
				array(
					9  => 10,
					10 => 9,
				),
				4,
				9
			),
			'a loop ends'
		);
	}

	public function testOptionsAreIndentedInTreeOrder(): void {
		$this->assertSame(
			array(
				1 => 'Root',
				2 => '— Home',
				4 => '— — Shoes',
				5 => '— — — Boots',
				3 => '— — Shirts',
			),
			CategoryTree::options( $this->rows() )
		);
	}
}
