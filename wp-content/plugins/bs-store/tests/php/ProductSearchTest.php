<?php
/**
 * Tests for ProductSearch against the in-memory wpdb: candidates, ranking, close-match fallback, in-stock filter.
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

namespace BlazingSun\Store\Tests;

use BlazingSun\Store\Service\Configuration;
use BlazingSun\Store\Service\ProductSearch;
use PHPUnit\Framework\TestCase;

final class ProductSearchTest extends TestCase {

	/**
	 * Configuration rows as the settings table returns them.
	 *
	 * @param array<string,string> $values Setting => value.
	 * @return array<int,array<string,mixed>>
	 */
	private function settings( array $values ): array {
		$rows = array();
		foreach ( $values as $name => $value ) {
			$rows[] = array(
				'name'          => $name,
				'value'         => $value,
				'id_shop_group' => 0,
				'id_shop'       => 0,
			);
		}

		return $rows;
	}

	/**
	 * Runs a search; $results are what the database answers, in order, after the settings.
	 *
	 * @param \wpdb                $db       Database double.
	 * @param array<string,string> $settings Settings.
	 * @param array<int,mixed>     $results  Aliases, candidates, product rows, linked rows….
	 * @param string               $query    Query.
	 * @return int[]
	 */
	private function search( \wpdb $db, array $settings, array $results, string $query ): array {
		$db->results = array_merge( array( $this->settings( $settings ) ), $results );

		return ( new ProductSearch( $db, new Configuration( $db ) ) )->ids( $query );
	}

	public function testRanksCandidatesByScoreAndDropsNonMatches(): void {
		$db  = new \wpdb();
		$ids = $this->search(
			$db,
			array( 'BS_SEARCH_WEIGHT_DESC' => '0' ),
			array(
				array(),
				array( array( 'id_product' => 7 ), array( 'id_product' => 5 ), array( 'id_product' => 2 ) ),
				array(
					array(
						'id_product'        => 7,
						'name'              => 'Mug',
						'reference'         => 'demo_7',
						'description_short' => 'For a frame of mind',
					),
					array(
						'id_product' => 5,
						'name'       => 'Picture frame',
						'reference'  => 'demo_5',
					),
					array(
						'id_product' => 2,
						'name'       => 'Soap',
					),
				),
			),
			'Frame'
		);
		$this->assertSame( array( 5, 7 ), $ids, 'name (6) ranks above summary (1); soap does not contain the word' );
		$candidates = $db->calls[2][1];
		$this->assertStringContainsString( "p.visibility IN ('both', 'search')", $candidates );
		$this->assertStringContainsString( '%frame%', $candidates );
		$this->assertStringNotContainsString( 'p.description LIKE', $candidates, 'weight 0: the description is not searched' );
		$this->assertStringNotContainsString( 'sa.quantity', $candidates );
	}

	public function testNothingToSearchRunsNoProductQuery(): void {
		$db = new \wpdb();
		$this->assertSame( array(), $this->search( $db, array( 'BS_SEARCH_BLACKLIST' => 'the' ), array( array() ), 'the a' ) );
		$this->assertCount( 2, $db->calls, 'settings and aliases only' );
	}

	public function testAliasAndCloseMatchFallback(): void {
		$db       = new \wpdb();
		$product  = array(
			array(
				'id_product' => 6,
				'name'       => 'Mug',
			),
		);
		$settings = array( 'BS_SEARCH_SIMILAR' => '1' );
		$this->assertSame(
			array( 6 ),
			$this->search(
				$db,
				$settings,
				array(
					array(
						array(
							'alias'  => 'cup',
							'search' => 'mug',
						),
					),
					array( array( 'id_product' => 6 ) ),
					$product,
				),
				'cup'
			)
		);

		$db    = new \wpdb();
		$exact = array( array( 'id_product' => 6 ) );
		$this->assertSame( array( 6 ), $this->search( $db, $settings, array( array(), $exact, $product, array(), array(), array(), array(), array(), array(), $exact, $product ), 'mugg' ), 'one letter off' );

		$db = new \wpdb();
		$this->assertSame( array(), $this->search( $db, array(), array( array(), $exact, $product ), 'mugg' ), 'close matches off' );
	}

	public function testInStockOnlyFollowsTheStockRules(): void {
		$db = new \wpdb();
		$this->search( $db, array( 'BS_SEARCH_INSTOCK' => '1' ), array( array(), array() ), 'mug' );
		$this->assertStringContainsString( 'sa.quantity > 0', $db->calls[2][1] );
		$this->assertStringNotContainsString( 'NOT EXISTS', $db->calls[2][1] );

		$db = new \wpdb();
		$this->search(
			$db,
			array(
				'BS_SEARCH_INSTOCK'     => '1',
				'BS_ORDER_OUT_OF_STOCK' => '1',
			),
			array( array(), array() ),
			'mug'
		);
		$this->assertStringContainsString( 'NOT EXISTS', $db->calls[2][1], 'store default allows orders: products without a stock row stay' );

		$db = new \wpdb();
		$this->search(
			$db,
			array(
				'BS_SEARCH_INSTOCK'   => '1',
				'BS_STOCK_MANAGEMENT' => '0',
			),
			array( array(), array() ),
			'mug'
		);
		$this->assertStringNotContainsString( 'sa.quantity', $db->calls[2][1], 'without stock management everything can be ordered' );
	}
}
