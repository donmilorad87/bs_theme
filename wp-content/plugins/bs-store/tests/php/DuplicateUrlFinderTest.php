<?php
/**
 * Duplicate URL report: which store pages (and WordPress pages under the store base) share one address.
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

namespace BlazingSun\Store\Tests;

use BlazingSun\Store\Service\DuplicateUrlFinder;
use PHPUnit\Framework\TestCase;

final class DuplicateUrlFinderTest extends TestCase {

	private const RULES = array(
		'product'      => '{categories:/}{rewrite}',
		'category'     => '{rewrite}',
		'manufacturer' => '{rewrite}',
		'supplier'     => '{rewrite}',
	);

	/**
	 * Catalogue with a few clashes.
	 *
	 * @return array<string,mixed>
	 */
	private static function data(): array {
		return array(
			'categories'   => array(
				array(
					'id_category'  => 1,
					'id_parent'    => 0,
					'level_depth'  => 0,
					'name'         => 'Root',
					'link_rewrite' => 'root',
				),
				array(
					'id_category'  => 2,
					'id_parent'    => 1,
					'level_depth'  => 1,
					'name'         => 'Home',
					'link_rewrite' => 'home',
				),
				array(
					'id_category'  => 3,
					'id_parent'    => 2,
					'level_depth'  => 2,
					'name'         => 'Shoes',
					'link_rewrite' => 'shoes',
				),
				array(
					'id_category'  => 4,
					'id_parent'    => 3,
					'level_depth'  => 3,
					'name'         => 'Boots',
					'link_rewrite' => 'boots',
				),
				array(
					'id_category'  => 5,
					'id_parent'    => 2,
					'level_depth'  => 2,
					'name'         => 'Cart',
					'link_rewrite' => 'cart',
				),
			),
			'products'     => array(
				array(
					'id_product'          => 10,
					'name'                => 'Red boot',
					'link_rewrite'        => 'red-boot',
					'id_category_default' => 4,
					'reference'           => 'RB',
					'ean13'               => '',
					'id_manufacturer'     => 0,
					'id_supplier'         => 0,
				),
				array(
					'id_product'          => 11,
					'name'                => 'Red boot copy',
					'link_rewrite'        => 'Red-Boot',
					'id_category_default' => 4,
					'reference'           => 'RB2',
					'ean13'               => '',
					'id_manufacturer'     => 0,
					'id_supplier'         => 0,
				),
				array(
					'id_product'          => 12,
					'name'                => 'Gift',
					'link_rewrite'        => 'nike',
					'id_category_default' => 2,
					'reference'           => '',
					'ean13'               => '',
					'id_manufacturer'     => 0,
					'id_supplier'         => 0,
				),
				array(
					'id_product'          => 13,
					'name'                => 'Sock',
					'link_rewrite'        => 'sock',
					'id_category_default' => 3,
					'reference'           => '',
					'ean13'               => '',
					'id_manufacturer'     => 0,
					'id_supplier'         => 0,
				),
			),
			'manufacturer' => array(
				array(
					'id'   => 7,
					'name' => 'Nike',
				),
			),
			'supplier'     => array(
				array(
					'id'   => 8,
					'name' => 'Socks Ltd',
				),
			),
			'pages'        => array(
				'cart'   => 'cart',
				'search' => 'search',
			),
			'wp_pages'     => array(
				array(
					'id'   => 99,
					'name' => 'About the shop',
					'path' => 'shoes/sock',
				),
			),
		);
	}

	public function test_groups_pages_that_share_an_address(): void {
		$groups = DuplicateUrlFinder::find( self::data(), self::RULES );
		$paths  = array_map( static fn( array $group ): string => $group[0]['path'], $groups );
		sort( $paths );

		$this->assertSame( array( 'cart', 'nike', 'shoes/boots/red-boot', 'shoes/sock' ), $paths );
	}

	public function test_first_entry_is_the_page_visitors_see(): void {
		$by_path = array();
		foreach ( DuplicateUrlFinder::find( self::data(), self::RULES ) as $group ) {
			$by_path[ $group[0]['path'] ] = array_map( static fn( array $page ): string => $page['entity'] . ':' . $page['id'], $group );
		}

		$this->assertSame( array( 'page:0', 'category:5' ), $by_path['cart'], 'a fixed page wins over a category' );
		$this->assertSame( array( 'product:12', 'manufacturer:7' ), $by_path['nike'], 'a product wins over a brand' );
		$this->assertSame( array( 'product:10', 'product:11' ), $by_path['shoes/boots/red-boot'], 'same route: lower id first, case does not matter' );
		$this->assertSame( array( 'product:13', 'wp_page:99' ), $by_path['shoes/sock'], 'the store hides WordPress pages under its base' );
	}

	public function test_patterns_decide_the_address(): void {
		$rules            = self::RULES;
		$rules['product'] = '{id}-{rewrite}.html';
		$groups           = DuplicateUrlFinder::find( self::data(), $rules );
		$paths            = array_map( static fn( array $group ): string => $group[0]['path'], $groups );

		$this->assertNotContains( 'shoes/boots/red-boot', $paths, 'the id keeps two products apart' );
		$this->assertNotContains( 'nike', $paths );
		$this->assertContains( 'cart', $paths );
	}

	public function test_invalid_pattern_falls_back_and_empty_catalogue_has_no_groups(): void {
		$this->assertSame( array(), DuplicateUrlFinder::find( array(), self::RULES ) );
		$rules             = self::RULES;
		$rules['category'] = 'no-keyword';
		$paths             = array_map( static fn( array $group ): string => $group[0]['path'], DuplicateUrlFinder::find( self::data(), $rules ) );
		$this->assertContains( 'cart', $paths, 'the seeded {rewrite} pattern is used' );
	}

	public function test_category_loop_does_not_hang(): void {
		$data               = self::data();
		$data['categories'] = array(
			array(
				'id_category'  => 3,
				'id_parent'    => 4,
				'level_depth'  => 2,
				'name'         => 'A',
				'link_rewrite' => 'a',
			),
			array(
				'id_category'  => 4,
				'id_parent'    => 3,
				'level_depth'  => 2,
				'name'         => 'B',
				'link_rewrite' => 'b',
			),
		);
		$this->assertIsArray( DuplicateUrlFinder::find( $data, self::RULES ) );
	}
}
