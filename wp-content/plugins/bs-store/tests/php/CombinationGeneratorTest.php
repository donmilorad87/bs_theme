<?php
/**
 * Combinations generator: the cartesian product of chosen values, existing combinations skipped, a hard limit per run.
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

namespace BlazingSun\Store\Tests;

use BlazingSun\Store\Service\CombinationGenerator;
use PHPUnit\Framework\TestCase;

final class CombinationGeneratorTest extends TestCase {

	public function testTheKeyIgnoresOrderAndRepeats(): void {
		$this->assertSame( '2-5-9', CombinationGenerator::key( array( 9, 2, 5, 2 ) ) );
		$this->assertSame( CombinationGenerator::key( array( 1, 3 ) ), CombinationGenerator::key( array( 3, 1 ) ) );
		$this->assertSame( '', CombinationGenerator::key( array() ) );
	}

	public function testEveryValueOfOneGroupMeetsEveryValueOfTheOther(): void {
		$result = CombinationGenerator::generate(
			array(
				1 => array( 10, 11 ),
				2 => array( 20, 21, 22 ),
			),
			array()
		);

		$this->assertFalse( $result['truncated'] );
		$this->assertSame(
			array( array( 10, 20 ), array( 10, 21 ), array( 10, 22 ), array( 11, 20 ), array( 11, 21 ), array( 11, 22 ) ),
			$result['sets']
		);
	}

	public function testOneGroupGivesOneCombinationPerValue(): void {
		$this->assertSame( array( array( 4 ), array( 5 ) ), CombinationGenerator::generate( array( 7 => array( 4, 5, 5 ) ), array() )['sets'] );
	}

	public function testEmptyGroupsAreLeftOut(): void {
		$this->assertSame(
			array( array( 4 ) ),
			CombinationGenerator::generate(
				array(
					1 => array(),
					2 => array( 4 ),
				),
				array()
			)['sets']
		);
		$this->assertSame( array(), CombinationGenerator::generate( array(), array() )['sets'] );
		$this->assertSame( array(), CombinationGenerator::generate( array( 3 => array( 0 ) ), array() )['sets'], 'id 0 is no value' );
	}

	public function testCombinationsThatExistAreSkippedWhateverTheirOrder(): void {
		$result = CombinationGenerator::generate(
			array(
				1 => array( 10, 11 ),
				2 => array( 20 ),
			),
			array( 55 => array( 20, 10 ) )
		);

		$this->assertSame( array( array( 11, 20 ) ), $result['sets'] );
	}

	public function testTheLimitStopsTheRunAndSaysSo(): void {
		$result = CombinationGenerator::generate(
			array(
				1 => array( 1, 2, 3 ),
				2 => array( 4, 5, 6 ),
			),
			array( 9 => array( 1, 4 ) ),
			4
		);

		$this->assertTrue( $result['truncated'] );
		$this->assertSame( array( array( 1, 5 ), array( 1, 6 ), array( 2, 4 ), array( 2, 5 ) ), $result['sets'] );
	}

	public function testExactlyTheLimitIsNotTruncated(): void {
		$result = CombinationGenerator::generate( array( 1 => array( 1, 2 ) ), array(), 2 );

		$this->assertFalse( $result['truncated'] );
		$this->assertCount( 2, $result['sets'] );
	}

	public function testAHugeProductDoesNotRunAway(): void {
		$values = range( 1, 100 );
		$result = CombinationGenerator::generate(
			array(
				1 => $values,
				2 => range( 101, 200 ),
				3 => range( 201, 300 ),
				4 => range( 301, 400 ),
			),
			array()
		);

		$this->assertTrue( $result['truncated'] );
		$this->assertCount( CombinationGenerator::MAX_PER_RUN, $result['sets'] );
	}
}
