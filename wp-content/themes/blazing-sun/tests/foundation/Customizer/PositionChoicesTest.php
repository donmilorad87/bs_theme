<?php
/**
 * Tests for PositionChoices.
 *
 * @package BlazingSun\Tests\Foundation
 */

declare(strict_types=1);

namespace BlazingSun\Tests\Foundation\Customizer;

use BlazingSun\Customizer\Support\PositionChoices;
use PHPUnit\Framework\TestCase;

final class PositionChoicesTest extends TestCase {

	private PositionChoices $choices;

	protected function setUp(): void {
		parent::setUp();
		$this->choices = new PositionChoices();
	}

	public function test_all_contains_expected_keys(): void {
		$all = $this->choices->all();
		$this->assertArrayHasKey( 'top_header', $all );
		$this->assertArrayHasKey( 'header', $all );
		$this->assertArrayHasKey( 'footer', $all );
		$this->assertArrayHasKey( 'bottom_footer', $all );
		$this->assertArrayHasKey( 'floating_top_left', $all );
		$this->assertArrayHasKey( 'floating_top_right', $all );
		$this->assertArrayHasKey( 'floating_bottom_left', $all );
		$this->assertArrayHasKey( 'floating_bottom_right', $all );
	}

	public function test_all_has_exactly_eight_positions(): void {
		$this->assertCount( 8, $this->choices->all() );
	}

	public function test_contains_accepts_known_value(): void {
		$this->assertTrue( $this->choices->contains( 'header' ) );
	}

	public function test_contains_rejects_unknown_value(): void {
		$this->assertFalse( $this->choices->contains( 'nope' ) );
		$this->assertFalse( $this->choices->contains( '' ) );
	}
}
