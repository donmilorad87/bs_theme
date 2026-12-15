<?php
/**
 * Tests for the catalog models' own rules: category tree upkeep, attribute group type, attachment file details.
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

namespace BlazingSun\Store\Tests;

use BlazingSun\Store\Model\Attachment;
use BlazingSun\Store\Model\Attribute;
use BlazingSun\Store\Model\AttributeGroup;
use BlazingSun\Store\Model\Category;
use BlazingSun\Store\Model\Manufacturer;
use PHPUnit\Framework\TestCase;
use wpdb;

final class CatalogModelsTest extends TestCase {

	private wpdb $db;

	protected function setUp(): void {
		$this->db = new wpdb();
		// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- the models read the global; the test swaps in its in-memory stand-in.
		$GLOBALS['wpdb'] = $this->db;
	}

	/**
	 * Stored tree: Root(1) > Home(2) > Shoes(4) > Boots(5).
	 *
	 * @return array<int,array<string,string>>
	 */
	private function stored(): array {
		$rows = array();
		foreach ( array( array( 1, 0, 0, 1, 8 ), array( 2, 1, 1, 2, 7 ), array( 4, 2, 2, 3, 6 ), array( 5, 4, 3, 4, 5 ) ) as $row ) {
			$rows[] = array(
				'id_category'      => (string) $row[0],
				'id_parent'        => (string) $row[1],
				'position'         => '0',
				'level_depth'      => (string) $row[2],
				'nleft'            => (string) $row[3],
				'nright'           => (string) $row[4],
				'name'             => 'C' . $row[0],
				'is_root_category' => 2 === $row[0] ? '1' : '0',
			);
		}

		return $rows;
	}

	/**
	 * Calls of one kind made to the database.
	 *
	 * @param string $method insert | update | delete.
	 * @return array<int,mixed>
	 */
	private function calls( string $method ): array {
		return array_values( array_column( array_filter( $this->db->calls, static fn( array $call ): bool => $method === $call[0] ), 1 ) );
	}

	public function testNewCategoryGetsAddressFromNameAndGoesLastAmongItsSiblings(): void {
		$category          = new Category(
			array(
				'id_parent' => 2,
				'name'      => 'Summer Shoes',
				'active'    => 1,
			)
		);
		$stored            = $this->stored();
		$new               = $stored;
		$new[]             = array(
			'id_category' => '7',
			'id_parent'   => '2',
			'position'    => '4',
			'name'        => 'Summer Shoes',
		) + $stored[2];
		$this->db->results = array( $stored, $stored, $new );

		$this->assertTrue( $category->save() );
		$this->assertSame( 'summer-shoes', $category->get( 'link_rewrite' ) );
		$this->assertSame( 4, $this->calls( 'insert' )[0][1]['position'] );
		// The tree is rebuilt: Root and Home widen to hold the new category, which lands after Shoes at position 1.
		$updates = $this->calls( 'update' );
		$this->assertCount( 3, $updates, 'Shoes and Boots are unchanged and not written' );
		$this->assertSame( array( 'id_category' => 1 ), $updates[0][2] );
		$this->assertSame( 10, $updates[0][1]['nright'] );
		$this->assertSame( array( 'id_category' => 7 ), $updates[2][2] );
		$this->assertSame(
			array(
				'level_depth' => 2,
				'nleft'       => 7,
				'nright'      => 8,
				'position'    => 1,
			),
			$updates[2][1]
		);
	}

	public function testCategoryCannotMoveBelowItself(): void {
		$this->db->results = array( $this->stored() );
		$shoes             = new Category(
			array(
				'id_category' => 4,
				'id_parent'   => 5,
				'name'        => 'Shoes',
			)
		);

		$this->assertSame( 'invalid', $shoes->validate()['id_parent'] ?? '' );
	}

	public function testOnlyTheRootMayHaveNoParent(): void {
		$this->db->results = array( $this->stored(), $this->stored() );

		$this->assertSame( 'required', ( new Category( array( 'name' => 'Loose' ) ) )->validate()['id_parent'] ?? '' );
		$this->assertArrayNotHasKey(
			'id_parent',
			( new Category(
				array(
					'id_category'  => 1,
					'name'         => 'Root',
					'link_rewrite' => 'root',
				)
			) )->validate()
		);
	}

	public function testAddressMustBeUrlSafe(): void {
		$this->db->results = array( $this->stored() );
		$category          = new Category(
			array(
				'id_parent'    => 2,
				'name'         => 'Shoes',
				'link_rewrite' => 'red shoes?',
			)
		);

		$this->assertSame( 'invalid', $category->validate()['link_rewrite'] ?? '' );
		$this->assertSame( 'invalid', ( new Manufacturer( array( 'name' => 'Acme; Inc' ) ) )->validate()['name'] ?? '' );
	}

	public function testRootAndHomeCannotBeDeleted(): void {
		$this->assertFalse( ( new Category( $this->stored()[0] ) )->delete() );
		$this->assertFalse( ( new Category( $this->stored()[1] ) )->delete() );
		$this->assertSame( array(), $this->db->calls );
	}

	public function testDeletedCategoryHandsItsChildrenToItsParent(): void {
		$this->assertTrue( ( new Category( $this->stored()[2] ) )->delete() );

		$this->assertSame(
			array(
				'wp_bs_store_category',
				array( 'id_parent' => 2 ),
				array( 'id_parent' => 4 ),
			),
			$this->calls( 'update' )[0]
		);
		$deleted = $this->calls( 'delete' );
		$this->assertContains( array( 'wp_bs_store_category_group', array( 'id_category' => 4 ) ), $deleted );
		$this->assertContains( array( 'wp_bs_store_category', array( 'id_category' => 4 ) ), $deleted );
	}

	public function testColourGroupFlagFollowsTheGroupType(): void {
		$group = new AttributeGroup(
			array(
				'name'        => 'Colour',
				'public_name' => 'Colour',
				'group_type'  => 'color',
			)
		);
		$this->assertTrue( $group->save() );
		$this->assertSame( 1, $group->get( 'is_color_group' ) );

		$group->set( 'group_type', 'dropdown' );
		$this->assertSame( 'invalid', $group->validate()['group_type'] ?? '' );
	}

	public function testDeletedAttributeGroupTakesItsValuesAlong(): void {
		$this->assertTrue( ( new AttributeGroup( array( 'id_attribute_group' => 3 ) ) )->delete() );

		$this->assertContains( array( 'wp_bs_store_attribute', array( 'id_attribute_group' => 3 ) ), $this->calls( 'delete' ) );
	}

	public function testAttributeColourIsHexOrAName(): void {
		$value = new Attribute(
			array(
				'id_attribute_group' => 1,
				'name'               => 'Red',
				'color'              => '#E84C3D',
			)
		);
		$this->assertSame( array(), $value->validate() );

		$value->set( 'color', 'rgb(1,2,3)' );
		$this->assertSame( 'invalid', $value->validate()['color'] ?? '' );
	}

	public function testAttachmentTakesTypeAndSizeFromTheMediaFile(): void {
		$GLOBALS['bs_store_test_attachments'] = array(
			12 => array(
				'mime'     => 'application/pdf',
				'filesize' => 2048,
			),
		);
		$attachment                           = new Attachment(
			array(
				'file' => 12,
				'name' => 'Manual',
			)
		);

		$this->assertTrue( $attachment->save() );
		$this->assertSame( 'application/pdf', $attachment->get( 'mime' ) );
		$this->assertSame( 2048, $attachment->get( 'file_size' ) );

		$attachment->set( 'file', 13 );
		$this->assertSame( 'invalid', $attachment->validate()['file'] ?? '' );
	}
}
