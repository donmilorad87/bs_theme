<?php
/**
 * Tests for the bs_store_product_tabs filter: store extensions add tabs to the product editor.
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

namespace BlazingSun\Store\Tests;

use BlazingSun\Store\Admin\Pages\ProductPage;
use BlazingSun\Store\Admin\Pages\ProductTabs\TabInterface;
use BlazingSun\Store\Model\Product;
use BlazingSun\Store\Service\Configuration;
use PHPUnit\Framework\TestCase;
use wpdb;

final class ProductTabsFilterTest extends TestCase {

	public function testAnExtensionTabIsAddedInPositionOrderAndOtherClassesAreIgnored(): void {
		$tab = new class( new Configuration( new wpdb() ) ) implements TabInterface {
			public function __construct( Configuration $config ) {}
			public function slug(): string {
				return 'booking';
			}
			public function title(): string {
				return 'Booking';
			}
			public function position(): int {
				return 1;
			}
			public function render( Product $product ): void {}
			public function save( Product $product, array $input ): array {
				return array();
			}
			public function after_save( Product $product, array $input ): array {
				return array();
			}
		};
		// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited, WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- the shared test filter registry.
		$GLOBALS['bs_test_filters']['bs_store_product_tabs'] = array(
			static fn( array $classes ): array => array_merge( $classes, array( $tab::class, \stdClass::class, 42 ) ),
		);
		try {
			$tabs  = ( new ProductPage( new Configuration( new wpdb() ), __FILE__ ) )->tabs();
			$slugs = array_map( static fn( TabInterface $t ): string => $t->slug(), $tabs );
			$this->assertSame( 'booking', $slugs[0], 'position 1 comes first' );
			$this->assertContains( 'information', $slugs );
			$this->assertCount( count( array_unique( $slugs ) ), $slugs );
		} finally {
			unset( $GLOBALS['bs_test_filters']['bs_store_product_tabs'] );
		}
	}
}
