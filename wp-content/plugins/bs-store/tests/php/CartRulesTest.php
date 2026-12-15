<?php
/**
 * What may happen to a cart line: quantities after up / down / set, and the thirty bees rules that refuse a change.
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

namespace BlazingSun\Store\Tests;

use BlazingSun\Store\Service\CartRules;
use PHPUnit\Framework\TestCase;

final class CartRulesTest extends TestCase {

	/**
	 * Facts about a change that is allowed, changed by $changes.
	 *
	 * @param array<string,mixed> $changes Overrides.
	 * @return array<string,mixed>
	 */
	private function facts( array $changes = array() ): array {
		return $changes + array(
			'found'               => true,
			'active'              => true,
			'available_for_order' => true,
			'catalog_mode'        => false,
			'current'             => 0,
			'target'              => 1,
			'minimal_quantity'    => 1,
			'in_stock'            => true,
			'needs_customization' => false,
		);
	}

	public function test_target_quantity_for_each_operation(): void {
		$this->assertSame( 5, CartRules::target( 2, 3, CartRules::OP_UP ) );
		$this->assertSame( 0, CartRules::target( 2, 3, CartRules::OP_DOWN ) );
		$this->assertSame( 1, CartRules::target( 2, 1, CartRules::OP_DOWN ) );
		$this->assertSame( 7, CartRules::target( 2, 7, CartRules::OP_SET ) );
		$this->assertSame( 0, CartRules::target( 2, -4, CartRules::OP_SET ) );
		$this->assertSame( 2, CartRules::target( 2, 3, 'sideways' ) );
	}

	public function test_allowed_change_has_no_error(): void {
		$this->assertSame( '', CartRules::error( $this->facts() ) );
	}

	public function test_catalog_mode_blocks_adding_but_not_removing(): void {
		$this->assertSame( CartRules::ERROR_CATALOG_MODE, CartRules::error( $this->facts( array( 'catalog_mode' => true ) ) ) );
		$this->assertSame(
			'',
			CartRules::error(
				$this->facts(
					array(
						'catalog_mode' => true,
						'current'      => 3,
						'target'       => 0,
					)
				)
			)
		);
	}

	public function test_missing_disabled_or_not_orderable_products_cannot_be_added(): void {
		$this->assertSame( CartRules::ERROR_UNAVAILABLE, CartRules::error( $this->facts( array( 'found' => false ) ) ) );
		$this->assertSame( CartRules::ERROR_UNAVAILABLE, CartRules::error( $this->facts( array( 'active' => false ) ) ) );
		$this->assertSame( CartRules::ERROR_UNAVAILABLE, CartRules::error( $this->facts( array( 'available_for_order' => false ) ) ) );
	}

	public function test_minimal_quantity_applies_to_new_lines_and_to_lowering(): void {
		$this->assertSame(
			CartRules::ERROR_MINIMAL_QUANTITY,
			CartRules::error(
				$this->facts(
					array(
						'minimal_quantity' => 3,
						'target'           => 2,
					)
				)
			)
		);
		$this->assertSame(
			CartRules::ERROR_MINIMAL_QUANTITY,
			CartRules::error(
				$this->facts(
					array(
						'minimal_quantity' => 3,
						'current'          => 3,
						'target'           => 2,
					)
				)
			)
		);
		$this->assertSame(
			'',
			CartRules::error(
				$this->facts(
					array(
						'minimal_quantity' => 3,
						'current'          => 3,
						'target'           => 0,
					)
				)
			)
		);
	}

	public function test_stock_is_checked_only_when_the_quantity_grows(): void {
		$this->assertSame( CartRules::ERROR_OUT_OF_STOCK, CartRules::error( $this->facts( array( 'in_stock' => false ) ) ) );
		$this->assertSame(
			'',
			CartRules::error(
				$this->facts(
					array(
						'in_stock' => false,
						'current'  => 5,
						'target'   => 4,
					)
				)
			)
		);
	}

	public function test_required_customization_must_be_filled_before_adding(): void {
		$this->assertSame( CartRules::ERROR_CUSTOMIZATION, CartRules::error( $this->facts( array( 'needs_customization' => true ) ) ) );
	}

	public function test_unchanged_quantity_is_reported(): void {
		$this->assertSame(
			CartRules::ERROR_NOTHING,
			CartRules::error(
				$this->facts(
					array(
						'current' => 0,
						'target'  => 0,
					)
				)
			)
		);
	}

	public function test_cookie_is_parsed_strictly(): void {
		$key = str_repeat( 'a', 32 );

		$this->assertSame( array( 12, $key ), CartRules::parse_cookie( '12:' . $key ) );
		$this->assertNull( CartRules::parse_cookie( '12' ) );
		$this->assertNull( CartRules::parse_cookie( '0:' . $key ) );
		$this->assertNull( CartRules::parse_cookie( '12:short' ) );
		$this->assertNull( CartRules::parse_cookie( '12:' . str_repeat( '!', 32 ) ) );
		$this->assertNull( CartRules::parse_cookie( '-1:' . $key ) );
	}

	public function test_secure_key_is_compared_in_constant_time_and_never_matches_the_placeholder(): void {
		$key = str_repeat( 'b', 32 );

		$this->assertTrue( CartRules::key_matches( $key, $key ) );
		$this->assertFalse( CartRules::key_matches( $key, str_repeat( 'c', 32 ) ) );
		$this->assertFalse( CartRules::key_matches( '-1', '-1' ) );
	}

	public function test_line_key_round_trip(): void {
		$this->assertSame( '12-34', CartRules::line_key( 12, 34 ) );
		$this->assertSame( array( 12, 0 ), CartRules::parse_line_key( '12-0' ) );
		$this->assertNull( CartRules::parse_line_key( '0-3' ) );
		$this->assertNull( CartRules::parse_line_key( '12' ) );
		$this->assertNull( CartRules::parse_line_key( 'a-b' ) );
	}
}
