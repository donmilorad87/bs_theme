<?php
/**
 * Combination rules: attribute values one per group, no two identical combinations, one default, price impact sign.
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

namespace BlazingSun\Store\Tests;

use BlazingSun\Store\Service\CombinationService;
use PHPUnit\Framework\TestCase;

final class CombinationServiceTest extends TestCase {

	/** Attribute value => its group: 10, 11 are sizes (group 1), 20 is a colour (group 2). */
	private const GROUPS = array(
		10 => 1,
		11 => 1,
		20 => 2,
	);

	public function testAttributesNeedAtLeastOneKnownValueAndOnePerGroup(): void {
		$this->assertSame( '', CombinationService::attribute_problem( array( 10, 20 ), self::GROUPS ) );
		$this->assertSame( 'no_attributes', CombinationService::attribute_problem( array(), self::GROUPS ) );
		$this->assertSame( 'no_attributes', CombinationService::attribute_problem( array( 0 ), self::GROUPS ) );
		$this->assertSame( 'unknown_attribute', CombinationService::attribute_problem( array( 10, 99 ), self::GROUPS ) );
		$this->assertSame( 'one_per_group', CombinationService::attribute_problem( array( 10, 11 ), self::GROUPS ) );
	}

	public function testAnIdenticalCombinationIsFoundButNotItself(): void {
		$existing = array(
			3 => array( 20, 10 ),
			4 => array( 11 ),
		);

		$this->assertSame( 3, CombinationService::duplicate_of( array( 10, 20 ), $existing, 0 ) );
		$this->assertSame( 0, CombinationService::duplicate_of( array( 10, 20 ), $existing, 3 ), 'saving a combination unchanged' );
		$this->assertSame( 0, CombinationService::duplicate_of( array( 10 ), $existing, 0 ), 'a subset is a different combination' );
	}

	public function testTheDefaultIsTheWantedOneElseTheMarkedOneElseTheOldest(): void {
		$flags = array(
			5 => 0,
			7 => 1,
			9 => 0,
		);

		$this->assertSame( 9, CombinationService::next_default( $flags, 9 ) );
		$this->assertSame( 7, CombinationService::next_default( $flags, 0 ) );
		$this->assertSame( 7, CombinationService::next_default( $flags, 42 ), 'a combination of another product is ignored' );
		$this->assertSame(
			5,
			CombinationService::next_default(
				array(
					9 => 0,
					5 => 0,
				),
				0
			)
		);
		$this->assertSame(
			5,
			CombinationService::next_default(
				array(
					9 => 1,
					5 => 1,
				),
				0
			),
			'two marked: the oldest wins'
		);
		$this->assertSame( 0, CombinationService::next_default( array(), 3 ) );
	}

	public function testPriceImpactSign(): void {
		$this->assertSame( 2.5, CombinationService::price_impact( 'increase', 2.5 ) );
		$this->assertSame( -2.5, CombinationService::price_impact( 'reduction', 2.5 ) );
		$this->assertSame( -2.5, CombinationService::price_impact( 'reduction', -2.5 ), 'the sign comes from the type' );
		$this->assertSame( 0.0, CombinationService::price_impact( 'none', 9.0 ) );
		$this->assertSame( 0.0, CombinationService::price_impact( 'bogus', 9.0 ) );
	}

	public function testGeneratedReferencesCountOnFromTheHighestInUse(): void {
		$this->assertSame( array( 'TS_3', 'TS_4' ), CombinationService::references( 'TS', array( 'TS_2', 'TS_1', 'X_9' ), 2 ) );
		$this->assertSame( array( '', '' ), CombinationService::references( '', array(), 2 ) );
	}
}
