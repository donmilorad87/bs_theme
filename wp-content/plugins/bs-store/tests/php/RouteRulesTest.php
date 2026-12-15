<?php
/**
 * Tests for the URL patterns of store pages.
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

namespace BlazingSun\Store\Tests;

use BlazingSun\Store\Service\RouteRules;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

final class RouteRulesTest extends TestCase {

	public function testDefaultPatternsAreValid(): void {
		$this->assertTrue( RouteRules::is_valid( 'product', '{categories:/}{rewrite}' ) );
		$this->assertTrue( RouteRules::is_valid( 'category', '{rewrite}' ) );
		$this->assertTrue( RouteRules::is_valid( 'manufacturer', 'brand/{rewrite}' ) );
		$this->assertTrue( RouteRules::is_valid( 'supplier', '{id}__{rewrite}' ) );
		$this->assertTrue( RouteRules::is_valid( 'product', 'p/{id}' ) );
	}

	public function testPatternWithoutIdOrRewriteIsRefused(): void {
		$this->assertFalse( RouteRules::is_valid( 'product', '{categories:/}' ) );
		$this->assertFalse( RouteRules::is_valid( 'category', 'all' ) );
		$this->assertFalse( RouteRules::is_valid( 'category', '' ) );
	}

	public function testUnknownRouteKeywordOrCharacterIsRefused(): void {
		$this->assertFalse( RouteRules::is_valid( 'cms', '{rewrite}' ), 'unknown route' );
		$this->assertFalse( RouteRules::is_valid( 'category', '{reference}-{rewrite}' ), 'product-only keyword' );
		$this->assertFalse( RouteRules::is_valid( 'product', '{rewrite}/{rewrite}' ), 'keyword twice' );
		$this->assertFalse( RouteRules::is_valid( 'product', '{rewrite}?x=1' ), 'query string' );
		$this->assertFalse( RouteRules::is_valid( 'product', '{rewrite' ), 'open brace' );
	}

	public function testRegexMatchesUrlsAndCapturesValues(): void {
		$regex = RouteRules::regex( 'product', '{categories:/}{rewrite}' );

		$this->assertSame( 1, preg_match( $regex, 'shoes/men/red-boot', $m ) );
		$this->assertSame( 'shoes/men', $m['categories'] );
		$this->assertSame( 'red-boot', $m['rewrite'] );
		$this->assertSame( 1, preg_match( $regex, 'red-boot', $m ) );
		$this->assertSame( 'red-boot', $m['rewrite'] );

		$regex = RouteRules::regex( 'product', 'p/{id}-{rewrite}.html' );
		$this->assertSame( 1, preg_match( $regex, 'p/12-red-boot.html', $m ) );
		$this->assertSame( '12', $m['id'] );
		$this->assertSame( 0, preg_match( $regex, 'p/x-red-boot.html' ) );
		$this->assertSame( 0, preg_match( $regex, 'p/12-red-boot.htm' ), 'dot is literal and the end is anchored' );
	}

	public function testRegexOfInvalidPatternThrows(): void {
		$this->expectException( InvalidArgumentException::class );
		RouteRules::regex( 'category', 'all' );
	}

	public function testBuildFillsKeywordsAndDropsEmptyOnes(): void {
		$this->assertSame(
			'shoes/men/red-boot',
			RouteRules::build(
				'{categories:/}{rewrite}',
				array(
					'categories' => 'shoes/men',
					'rewrite'    => 'red-boot',
				)
			)
		);
		$this->assertSame( 'red-boot', RouteRules::build( '{categories:/}{rewrite}', array( 'rewrite' => 'red-boot' ) ) );
		$this->assertSame(
			'p/12-a%20b',
			RouteRules::build(
				'p/{id}-{rewrite}',
				array(
					'id'      => 12,
					'rewrite' => 'a b',
				)
			)
		);
	}

	public function testBaseSlug(): void {
		$this->assertTrue( RouteRules::is_valid_slug( 'shop' ) );
		$this->assertTrue( RouteRules::is_valid_slug( 'online-store' ) );
		$this->assertFalse( RouteRules::is_valid_slug( '' ) );
		$this->assertFalse( RouteRules::is_valid_slug( 'shop/x' ) );
		$this->assertFalse( RouteRules::is_valid_slug( 'Shop' ) );
	}
}
