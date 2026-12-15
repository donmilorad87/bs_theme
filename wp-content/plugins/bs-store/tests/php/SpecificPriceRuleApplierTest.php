<?php
/**
 * Tests for SpecificPriceRuleApplier: which products and combinations a catalog price rule reaches, the specific
 * price row it writes, and that a rule is written in bounded batches.
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

namespace BlazingSun\Store\Tests;

use BlazingSun\Store\Service\SpecificPriceRuleApplier;
use PHPUnit\Framework\TestCase;
use wpdb;

final class SpecificPriceRuleApplierTest extends TestCase {

	/**
	 * Product in categories 3 and 4, manufacturer 7, supplier 8, feature value 9, combinations 21 (attributes 1, 2) and 22 (attribute 1).
	 */
	private function product(): array {
		return array(
			'categories'      => array( 3, 4 ),
			'id_manufacturer' => 7,
			'suppliers'       => array( 8 ),
			'features'        => array( 9 ),
			'combinations'    => array(
				21 => array( 1, 2 ),
				22 => array( 1 ),
			),
		);
	}

	/**
	 * A condition.
	 *
	 * @param string $type  Condition type.
	 * @param int    $value Id.
	 */
	private function condition( string $type, int $value ): array {
		return array(
			'type'  => $type,
			'value' => $value,
		);
	}

	public function testRuleWithoutConditionsReachesEveryProductAsAWhole(): void {
		$this->assertSame( array( 0 ), SpecificPriceRuleApplier::affected( array(), $this->product() ) );
	}

	public function testEveryConditionOfAGroupMustMatch(): void {
		$match = array( array( $this->condition( 'category', 3 ), $this->condition( 'manufacturer', 7 ), $this->condition( 'supplier', 8 ), $this->condition( 'feature', 9 ) ) );
		$this->assertSame( array( 0 ), SpecificPriceRuleApplier::affected( $match, $this->product() ) );
		$this->assertSame( array(), SpecificPriceRuleApplier::affected( array( array( $this->condition( 'category', 3 ), $this->condition( 'category', 5 ) ) ), $this->product() ) );
		foreach ( array( 'category', 'manufacturer', 'supplier', 'feature', 'attribute' ) as $type ) {
			$this->assertSame( array(), SpecificPriceRuleApplier::affected( array( array( $this->condition( $type, 99 ) ) ), $this->product() ), $type );
		}
	}

	public function testOneMatchingGroupIsEnough(): void {
		$groups = array( array( $this->condition( 'category', 99 ) ), array( $this->condition( 'manufacturer', 7 ) ) );
		$this->assertSame( array( 0 ), SpecificPriceRuleApplier::affected( $groups, $this->product() ) );
	}

	public function testAttributeConditionsReachTheCombinationsThatHaveThemAll(): void {
		$this->assertSame( array( 21, 22 ), SpecificPriceRuleApplier::affected( array( array( $this->condition( 'attribute', 1 ) ) ), $this->product() ) );
		$this->assertSame( array( 21 ), SpecificPriceRuleApplier::affected( array( array( $this->condition( 'attribute', 1 ), $this->condition( 'attribute', 2 ) ) ), $this->product() ) );
		// Mixed with a group without attributes: the whole product and the combinations, each once.
		$groups = array( array( $this->condition( 'attribute', 2 ) ), array( $this->condition( 'category', 3 ) ), array( $this->condition( 'attribute', 2 ) ) );
		$this->assertSame( array( 0, 21 ), SpecificPriceRuleApplier::affected( $groups, $this->product() ) );
	}

	public function testUnknownConditionTypeMatchesNothing(): void {
		$this->assertSame( array(), SpecificPriceRuleApplier::affected( array( array( $this->condition( 'colour', 1 ) ) ), $this->product() ) );
	}

	public function testRowCopiesTheRuleAndTurnsPercentIntoAFraction(): void {
		$rule = array(
			'id_specific_price_rule' => 5,
			'id_shop'                => 1,
			'id_currency'            => 0,
			'id_country'             => 190,
			'id_group'               => 3,
			'from_quantity'          => 2,
			'price'                  => -1,
			'reduction'              => 12.5,
			'reduction_tax'          => 1,
			'reduction_type'         => 'percentage',
			'from'                   => '2026-12-01 00:00:00',
			'to'                     => '',
		);
		$row  = SpecificPriceRuleApplier::row( $rule, 10, 21 );
		$this->assertSame( 0.125, $row['reduction'] );
		$this->assertSame( -1.0, $row['price'] );
		$this->assertSame( 5, $row['id_specific_price_rule'] );
		$this->assertSame( 10, $row['id_product'] );
		$this->assertSame( 21, $row['id_product_attribute'] );
		$this->assertSame( 0, $row['id_customer'] );
		$this->assertSame( 190, $row['id_country'] );
		$this->assertSame( '2026-12-01 00:00:00', $row['from'] );
		$this->assertNull( $row['to'] );
		$this->assertSame(
			4.0,
			SpecificPriceRuleApplier::row(
				array(
					'reduction_type' => 'amount',
					'reduction'      => 4,
				) + $rule,
				10,
				0
			)['reduction']
		);
	}

	public function testApplyingARuleClearsItsRowsThenInsertsInBatches(): void {
		$db          = new wpdb();
		$db->results = array(
			array(
				'id_specific_price_rule' => 5,
				'reduction'              => 10,
				'reduction_type'         => 'percentage',
				'price'                  => -1,
			) + array_fill_keys( array( 'id_shop', 'id_currency', 'id_country', 'id_group', 'from_quantity', 'reduction_tax' ), 0 ) + array(
				'from' => null,
				'to'   => null,
			),
			array(),
			array_map( static fn( int $id ): array => array( 'id_product' => $id ), range( 1, SpecificPriceRuleApplier::CHUNK ) ),
			array( array( 'id_product' => SpecificPriceRuleApplier::CHUNK + 1 ) ),
			array(),
		);
		$this->assertTrue( ( new SpecificPriceRuleApplier( $db ) )->apply_rule( 5 ) );

		$queries = array_values( array_filter( $db->calls, static fn( array $call ): bool => 'query' === $call[0] ) );
		$this->assertStringStartsWith( 'DELETE FROM %i WHERE id_specific_price_rule = %d', $queries[0][1] );
		$inserts = array_values( array_filter( $queries, static fn( array $call ): bool => str_starts_with( $call[1], 'INSERT' ) ) );
		$this->assertCount( 2, $inserts );
		$this->assertSame( SpecificPriceRuleApplier::CHUNK, substr_count( $inserts[0][1], '(%d' ) );
		$this->assertSame( 1, substr_count( $inserts[1][1], '(%d' ) );
	}

	public function testMissingRuleIsNotApplied(): void {
		$db          = new wpdb();
		$db->results = array( null );
		$this->assertFalse( ( new SpecificPriceRuleApplier( $db ) )->apply_rule( 5 ) );
	}
}
