<?php
/**
 * Tests for CalculatorService.
 *
 * @package BlazingSun\BlackjackCalculator
 */

declare(strict_types=1);

namespace BlazingSun\BlackjackCalculator\Tests;

use BlazingSun\BlackjackCalculator\Service\CalculatorService;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class CalculatorServiceTest extends TestCase {

	private CalculatorService $service;

	protected function setUp(): void {
		$this->service = new CalculatorService();
	}

	public function testDefaults(): void {
		$this->assertSame(
			array(
				'decks'            => 6,
				'surrender'        => false,
				'dealerHitsSoft17' => true,
			),
			$this->service->normalize_attributes( array() )
		);
	}

	public function testBlockAttributes(): void {
		$rules = $this->service->normalize_attributes(
			array(
				'decks'            => 2,
				'surrender'        => true,
				'dealerHitsSoft17' => false,
			)
		);
		$this->assertSame( 2, $rules['decks'] );
		$this->assertTrue( $rules['surrender'] );
		$this->assertFalse( $rules['dealerHitsSoft17'] );
	}

	public function testShortcodeAttributesArriveAsStrings(): void {
		$rules = $this->service->normalize_attributes(
			array(
				'decks'               => '8',
				'surrender'           => 'true',
				'dealer_hits_soft_17' => 'false',
			)
		);
		$this->assertSame( 8, $rules['decks'] );
		$this->assertTrue( $rules['surrender'] );
		$this->assertFalse( $rules['dealerHitsSoft17'] );
	}

	#[DataProvider( 'invalidDecks' )]
	public function testInvalidDeckCountFallsBackToDefault( mixed $decks ): void {
		$this->assertSame( 6, $this->service->normalize_attributes( array( 'decks' => $decks ) )['decks'] );
	}

	public static function invalidDecks(): array {
		return array( array( 3 ), array( 0 ), array( -1 ), array( '99' ), array( 'abc' ), array( '"><script>' ), array( null ) );
	}

	public function testUnreadableBooleansFallBackToDefaults(): void {
		$rules = $this->service->normalize_attributes(
			array(
				'surrender'        => 'maybe',
				'dealerHitsSoft17' => array( 'x' ),
			)
		);
		$this->assertFalse( $rules['surrender'] );
		$this->assertTrue( $rules['dealerHitsSoft17'] );
	}

	public function testInitialContextStartsWithAnEmptyTable(): void {
		$context = $this->service->initial_context( array( 'decks' => 4 ) );
		$this->assertSame( 4, $context['deckCount'] );
		$this->assertSame( array(), $context['dealerCards'] );
		$this->assertSame( 'dealer', $context['activeSlot'] );
		$this->assertNull( $context['result'] );
	}

	public function testInitialViewMatchesTheFixtureSharedWithJavascript(): void {
		$fixture = json_decode( (string) file_get_contents( dirname( __DIR__ ) . '/fixtures/initial-view.json' ), true );
		$this->assertSame( $fixture, $this->service->initial_view() );
	}

	public function testEveryOutcomeAndReasonHasAString(): void {
		$strings = $this->service->script_strings();
		foreach ( array( 'stand', 'hit', 'double', 'split', 'surrender', 'bust', 'blackjack' ) as $outcome ) {
			$this->assertNotSame( '', $strings['outcomes'][ $outcome ] );
		}
		// Every reason key engine.js or view.js can produce.
		$engine = (string) file_get_contents( dirname( __DIR__, 2 ) . '/blocks/blackjack-calculator/engine.js' );
		preg_match_all( "/reason: '([a-zA-Z]+)'/", $engine, $matches );
		$this->assertGreaterThan( 10, count( $matches[1] ) );
		foreach ( array_merge( $matches[1], array( 'busted', 'congratulations' ) ) as $reason ) {
			$this->assertArrayHasKey( $reason, $strings['reasons'] );
		}
	}
}
