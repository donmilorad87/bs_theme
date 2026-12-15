<?php
/**
 * Tests of Service\StoreRouter: which store page a URL path is.
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

namespace BlazingSun\Store\Tests;

use BlazingSun\Store\Service\StoreRouter;
use PHPUnit\Framework\TestCase;

final class StoreRouterTest extends TestCase {

	/** The seeded patterns: every route uses {rewrite}. */
	private const RULES = array(
		'product'      => '{categories:/}{rewrite}',
		'category'     => '{rewrite}',
		'manufacturer' => '{rewrite}',
		'supplier'     => '{rewrite}',
	);

	/**
	 * Router whose lookups know a few slugs.
	 *
	 * @param array<string,array<string,int>> $known Route => slug => id.
	 * @param array<string,string>            $rules Patterns.
	 */
	private function router( array $known, array $rules = self::RULES ): StoreRouter {
		$lookups = array();
		foreach ( array( 'product', 'category', 'manufacturer', 'supplier' ) as $route ) {
			$lookups[ $route ] = static function ( array $vars ) use ( $known, $route ): int {
				if ( isset( $vars['id'] ) && '' !== $vars['id'] ) {
					return in_array( (int) $vars['id'], $known[ $route ] ?? array(), true ) ? (int) $vars['id'] : 0;
				}
				return $known[ $route ][ $vars['rewrite'] ?? '' ] ?? 0;
			};
		}

		return new StoreRouter( $rules, $lookups );
	}

	public function test_fixed_pages(): void {
		$router = $this->router( array() );
		$this->assertSame(
			array(
				'route' => 'home',
				'id'    => 0,
			),
			$router->resolve( '' )
		);
		$this->assertSame(
			array(
				'route' => 'cart',
				'id'    => 0,
			),
			$router->resolve( '/cart/' )
		);
		$this->assertSame(
			array(
				'route' => 'search',
				'id'    => 0,
			),
			$router->resolve( 'search' )
		);
		$this->assertSame(
			array(
				'route' => 'new_products',
				'id'    => 0,
			),
			$router->resolve( 'new-products' )
		);
		$this->assertSame(
			array(
				'route' => 'prices_drop',
				'id'    => 0,
			),
			$router->resolve( 'prices-drop' )
		);
		$this->assertSame(
			array(
				'route' => 'manufacturers',
				'id'    => 0,
			),
			$router->resolve( 'manufacturers' )
		);
		$this->assertSame(
			array(
				'route' => 'suppliers',
				'id'    => 0,
			),
			$router->resolve( 'suppliers' )
		);
	}

	public function test_fixed_page_wins_over_a_slug(): void {
		$router = $this->router( array( 'category' => array( 'cart' => 5 ) ) );
		$this->assertSame( 'cart', $router->resolve( 'cart' )['route'] );
	}

	public function test_extra_pages_can_be_added(): void {
		$router = new StoreRouter( self::RULES, array(), array( 'checkout' => 'checkout' ) );
		$this->assertSame(
			array(
				'route' => 'checkout',
				'id'    => 0,
			),
			$router->resolve( 'checkout' )
		);
	}

	public function test_category_is_tried_before_product(): void {
		$router = $this->router(
			array(
				'category' => array( 'boots' => 3 ),
				'product'  => array( 'boots' => 9 ),
			)
		);
		$this->assertSame(
			array(
				'route' => 'category',
				'id'    => 3,
			),
			$router->resolve( 'boots' )
		);
	}

	public function test_product_when_no_category_has_the_slug(): void {
		$router = $this->router( array( 'product' => array( 'red-boot' => 9 ) ) );
		$this->assertSame(
			array(
				'route' => 'product',
				'id'    => 9,
			),
			$router->resolve( 'red-boot' )
		);
	}

	public function test_product_below_a_category_path(): void {
		$router = $this->router(
			array(
				'category' => array( 'red-boot' => 4 ),
				'product'  => array( 'red-boot' => 9 ),
			)
		);
		// A slash rules out the category pattern {rewrite}.
		$this->assertSame(
			array(
				'route' => 'product',
				'id'    => 9,
			),
			$router->resolve( 'shoes/boots/red-boot/' )
		);
	}

	public function test_manufacturer_then_supplier(): void {
		$router = $this->router(
			array(
				'manufacturer' => array( 'acme' => 2 ),
				'supplier'     => array(
					'acme'   => 7,
					'globex' => 8,
				),
			)
		);
		$this->assertSame(
			array(
				'route' => 'manufacturer',
				'id'    => 2,
			),
			$router->resolve( 'acme' )
		);
		$this->assertSame(
			array(
				'route' => 'supplier',
				'id'    => 8,
			),
			$router->resolve( 'globex' )
		);
	}

	public function test_unknown_slug(): void {
		$this->assertNull( $this->router( array() )->resolve( 'nothing-here' ) );
		$this->assertNull( $this->router( array() )->resolve( 'a/b/c' ) );
	}

	public function test_id_patterns(): void {
		$rules  = array(
			'product'  => 'p/{id}-{rewrite}.html',
			'category' => 'c/{id}-{rewrite}',
		);
		$router = $this->router(
			array(
				'product'  => array( 12 ),
				'category' => array( 3 ),
			),
			$rules
		);
		$this->assertSame(
			array(
				'route' => 'product',
				'id'    => 12,
			),
			$router->resolve( 'p/12-t-shirt.html' )
		);
		$this->assertSame(
			array(
				'route' => 'category',
				'id'    => 3,
			),
			$router->resolve( 'c/3-anything' )
		);
		$this->assertNull( $router->resolve( 'p/13-t-shirt.html' ) );
	}

	public function test_invalid_rule_is_skipped(): void {
		$rules             = self::RULES;
		$rules['category'] = '{nonsense}';
		$router            = $this->router( array( 'category' => array( 'boots' => 3 ) ), $rules );
		$this->assertNull( $router->resolve( 'boots' ) );
	}

	public function test_rewrite_rules_cover_every_language_prefix(): void {
		$this->assertSame(
			array(
				'^shop/?$'          => 'index.php?bs_store_path=/',
				'^shop/(.+?)/?$'    => 'index.php?bs_store_path=$matches[1]',
				'^en/shop/?$'       => 'index.php?bs_store_path=/&bs_lang=en',
				'^en/shop/(.+?)/?$' => 'index.php?bs_store_path=$matches[1]&bs_lang=en',
			),
			StoreRouter::rewrite_rules( 'shop', 'bs_store_path', array( 'en', 'e"n' ) )
		);
	}
}
