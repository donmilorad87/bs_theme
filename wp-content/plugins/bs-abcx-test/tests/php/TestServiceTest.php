<?php
/**
 * Tests for the pure parts of TestService.
 *
 * @package BlazingSun\AbcxTest
 */

declare(strict_types=1);

namespace BlazingSun\AbcxTest\Tests;

use BlazingSun\AbcxTest\Model\Variant;
use BlazingSun\AbcxTest\Service\TestService;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class TestServiceTest extends TestCase {

	private TestService $service;

	protected function setUp(): void {
		$this->service = new TestService();
	}

	private static function variant( int $id, int $assigned, int $post_id = 0 ): Variant {
		return Variant::from_row(
			array(
				'id'             => $id,
				'post_id'        => $post_id > 0 ? $post_id : $id,
				'label'          => chr( 64 + $id ),
				'sort_order'     => $id - 1,
				'assigned_count' => $assigned,
			)
		);
	}

	public function testPicksThePageWithTheFewestVisitors(): void {
		$picked = $this->service->pick_variant( array( self::variant( 1, 5 ), self::variant( 2, 3 ), self::variant( 3, 4 ) ) );

		$this->assertSame( 2, $picked->get_id() );
	}

	public function testATieGoesToTheFirstPage(): void {
		$this->assertSame( 1, $this->service->pick_variant( array( self::variant( 1, 0 ), self::variant( 2, 0 ) ) )->get_id() );
	}

	public function testNothingToPickFromAnEmptyList(): void {
		$this->assertNull( $this->service->pick_variant( array() ) );
	}

	#[DataProvider( 'variantCounts' )]
	public function testVisitorsAreSplitEvenly( int $pages, int $visitors ): void {
		$variants = array();
		for ( $id = 1; $id <= $pages; $id++ ) {
			$variants[] = self::variant( $id, 0 );
		}
		for ( $visitor = 0; $visitor < $visitors; $visitor++ ) {
			$picked = $this->service->pick_variant( $variants );
			$picked->set_assigned_count( $picked->get_assigned_count() + 1 );
		}
		$counts = array_map( static fn( Variant $v ): int => $v->get_assigned_count(), $variants );

		$this->assertSame( $visitors, array_sum( $counts ) );
		$this->assertLessThanOrEqual( 1, max( $counts ) - min( $counts ), 'no page may be more than one visitor ahead' );
	}

	public static function variantCounts(): array {
		return array(
			'two pages, 50/50'          => array( 2, 1000 ),
			'ten pages, 10% each'       => array( 10, 1000 ),
			'three pages, odd total'    => array( 3, 100 ),
			'fewer visitors than pages' => array( 26, 5 ),
		);
	}

	public function testALateAddedPageCatchesUpFirst(): void {
		$variants = array( self::variant( 1, 10 ), self::variant( 2, 10 ), self::variant( 3, 0 ) );

		$this->assertSame( 3, $this->service->pick_variant( $variants )->get_id() );
	}

	public function testLabels(): void {
		$this->assertSame( array( 'A', 'B', 'Z' ), array( $this->service->label_for( 0 ), $this->service->label_for( 1 ), $this->service->label_for( 25 ) ) );
	}

	#[DataProvider( 'selectors' )]
	public function testSelectorValidation( string $selector, bool $valid ): void {
		$this->assertSame( $valid, $this->service->is_valid_selector( $selector ) );
	}

	public static function selectors(): array {
		return array(
			array( '#buy-now', true ),
			array( '.cta_button', true ),
			array( '.bs-btn--primary', true ),
			array( 'buy-now', false ),
			array( '#', false ),
			array( '#1abc', false ),
			array( '.a .b', false ),
			array( '.a,.b', false ),
			array( '#a"]{}', false ),
			array( '', false ),
			array( '#' . str_repeat( 'a', 190 ), false ),
		);
	}

	public function testOnlyASignedVisitorCookieIsTrusted(): void {
		$id     = $this->service->new_visitor_id();
		$cookie = $this->service->sign_visitor_id( $id );

		$this->assertSame( $id, $this->service->verified_visitor_id( $cookie ) );
		$this->assertNull( $this->service->verified_visitor_id( $id ), 'an unsigned (self-made) id is refused' );
		$this->assertNull( $this->service->verified_visitor_id( $this->service->new_visitor_id() . substr( $cookie, 32 ) ), 'a signature of another id is refused' );
		$this->assertNull( $this->service->verified_visitor_id( '' ) );
	}

	public function testVisitorIdValidation(): void {
		$this->assertTrue( $this->service->is_valid_visitor_id( str_repeat( 'a1', 16 ) ) );
		$this->assertFalse( $this->service->is_valid_visitor_id( str_repeat( 'a1', 15 ) ) );
		$this->assertFalse( $this->service->is_valid_visitor_id( str_repeat( 'G1', 16 ) ) );
		$this->assertFalse( $this->service->is_valid_visitor_id( "' OR 1=1 --" ) );
		$this->assertTrue( $this->service->is_valid_visitor_id( $this->service->new_visitor_id() ) );
		$this->assertNotSame( $this->service->new_visitor_id(), $this->service->new_visitor_id() );
	}

	private static function input( array $overrides = array() ): array {
		return array_merge(
			array(
				'name'     => ' Landing <b>test</b> ',
				'slug'     => '',
				'variants' => array(
					array(
						'post_id'  => '10',
						'selector' => ' #buy ',
					),
					array(
						'post_id'  => 20,
						'selector' => '.cta',
					),
				),
			),
			$overrides
		);
	}

	public function testInputIsCleanedAndSlugComesFromTheName(): void {
		$clean = $this->service->normalize_input( self::input() );

		$this->assertSame( 'Landing test', $clean['name'] );
		$this->assertSame( 'landing-test', $clean['slug'] );
		$this->assertSame(
			array(
				array(
					'post_id'  => 10,
					'selector' => '#buy',
				),
				array(
					'post_id'  => 20,
					'selector' => '.cta',
				),
			),
			$clean['variants']
		);
	}

	public function testAGivenSlugIsSanitised(): void {
		$this->assertSame( 'summer-sale', $this->service->normalize_input( self::input( array( 'slug' => 'Summer Sale!' ) ) )['slug'] );
	}

	public function testEmptyVariantRowsAreIgnored(): void {
		$input               = self::input();
		$input['variants'][] = array(
			'post_id'  => '',
			'selector' => '',
		);

		$this->assertCount( 2, $this->service->normalize_input( $input )['variants'] );
	}

	#[DataProvider( 'invalidInputs' )]
	public function testInvalidInputIsRejected( array $overrides, string $message ): void {
		$this->expectException( InvalidArgumentException::class );
		$this->expectExceptionMessageMatches( $message );
		$this->service->normalize_input( self::input( $overrides ) );
	}

	public static function invalidInputs(): array {
		$row  = static fn( $post_id, string $selector = '#buy' ): array => array(
			'post_id'  => $post_id,
			'selector' => $selector,
		);
		$many = array();
		for ( $post_id = 1; $post_id <= 27; $post_id++ ) {
			$many[] = $row( $post_id );
		}

		return array(
			'no name'            => array( array( 'name' => '  ' ), '/needs a name/' ),
			'one page only'      => array( array( 'variants' => array( $row( 10 ) ) ), '/at least two/' ),
			'variants not array' => array( array( 'variants' => 'x' ), '/at least two/' ),
			'too many pages'     => array( array( 'variants' => $many ), '/at most 26/' ),
			'same page twice'    => array( array( 'variants' => array( $row( 10 ), $row( 10 ) ) ), '/only once/' ),
			'draft page'         => array( array( 'variants' => array( $row( 10 ), $row( 150 ) ) ), '/published/' ),
			'missing page'       => array( array( 'variants' => array( $row( 10 ), $row( 999 ) ) ), '/published/' ),
			'bad selector'       => array( array( 'variants' => array( $row( 10 ), $row( 20, 'div > a' ) ) ), '/#id or \.class/' ),
			'empty selector'     => array( array( 'variants' => array( $row( 10 ), $row( 20, '' ) ) ), '/#id or \.class/' ),
			'slug of symbols'    => array(
				array(
					'name' => '!!!',
					'slug' => '???',
				),
				'/address/',
			),
		);
	}

	public function testSummaryPerPage(): void {
		$variants = array( self::variant( 1, 40 ), self::variant( 2, 40 ), self::variant( 3, 39 ) );
		$counts   = array(
			array(
				'variant_id'      => 1,
				'event_type'      => 'landing',
				'total'           => 50,
				'unique_visitors' => 40,
			),
			array(
				'variant_id'      => 1,
				'event_type'      => 'conversion',
				'total'           => 12,
				'unique_visitors' => 10,
			),
			array(
				'variant_id'      => 2,
				'event_type'      => 'landing',
				'total'           => 44,
				'unique_visitors' => 30,
			),
			array(
				'variant_id'      => 99,
				'event_type'      => 'landing',
				'total'           => 7,
				'unique_visitors' => 7,
			),
		);

		$rows = $this->service->summarize( $variants, $counts );

		$this->assertSame(
			array(
				'variant_id'         => 1,
				'label'              => 'A',
				'post_id'            => 1,
				'selector'           => '',
				'assigned'           => 40,
				'landings'           => 50,
				'unique_landings'    => 40,
				'conversions'        => 12,
				'unique_conversions' => 10,
				'rate'               => 25.0,
			),
			$rows[0]
		);
		$this->assertSame( array( 44, 30, 0, 0, 0.0 ), array( $rows[1]['landings'], $rows[1]['unique_landings'], $rows[1]['conversions'], $rows[1]['unique_conversions'], $rows[1]['rate'] ) );
		$this->assertSame( array( 0, 0, 0.0 ), array( $rows[2]['landings'], $rows[2]['unique_landings'], $rows[2]['rate'] ), 'no landings must not divide by zero' );
		$this->assertCount( 3, $rows );
	}

	public function testRateIsRoundedToOneDecimal(): void {
		$counts = array(
			array(
				'variant_id'      => 1,
				'event_type'      => 'landing',
				'total'           => 3,
				'unique_visitors' => 3,
			),
			array(
				'variant_id'      => 1,
				'event_type'      => 'conversion',
				'total'           => 1,
				'unique_visitors' => 1,
			),
		);

		$this->assertSame( 33.3, $this->service->summarize( array( self::variant( 1, 3 ) ), $counts )[0]['rate'] );
	}

	public function testTotals(): void {
		$rows = array(
			array(
				'assigned'           => 10,
				'unique_landings'    => 8,
				'unique_conversions' => 2,
				'rate'               => 25.0,
			),
			array(
				'assigned'           => 10,
				'unique_landings'    => 8,
				'unique_conversions' => 4,
				'rate'               => 50.0,
			),
		);

		$this->assertSame(
			array(
				'assigned'           => 20,
				'unique_landings'    => 16,
				'unique_conversions' => 6,
				'rate'               => 37.5,
				'best_rate'          => 50.0,
			),
			$this->service->totals( $rows )
		);
		$this->assertSame( array( 0, 0.0, 0.0 ), array( $this->service->totals( array() )['assigned'], $this->service->totals( array() )['rate'], $this->service->totals( array() )['best_rate'] ) );
	}
}
