<?php
/**
 * Tests for the Url value object.
 *
 * @package BlazingSun\Tests\Foundation
 */

declare(strict_types=1);

namespace BlazingSun\Tests\Foundation\ValueObjects;

use BlazingSun\ValueObjects\Url;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

final class UrlTest extends TestCase {

	public function test_constructor_accepts_valid_https_url(): void {
		$url = new Url( 'https://example.com/path?q=1' );
		$this->assertSame( 'https://example.com/path?q=1', $url->value );
		$this->assertSame( 'https://example.com/path?q=1', (string) $url );
	}

	public function test_constructor_rejects_empty(): void {
		$this->expectException( InvalidArgumentException::class );
		new Url( '' );
	}

	public function test_constructor_rejects_garbage(): void {
		$this->expectException( InvalidArgumentException::class );
		new Url( 'not a url' );
	}

	public function test_host_returns_parsed_host(): void {
		$url = new Url( 'https://www.example.com/foo' );
		$this->assertSame( 'www.example.com', $url->host() );
	}

	public function test_path_returns_parsed_path(): void {
		$url = new Url( 'https://example.com/foo/bar' );
		$this->assertSame( '/foo/bar', $url->path() );
	}

	public function test_path_returns_empty_when_absent(): void {
		$url = new Url( 'https://example.com' );
		$this->assertSame( '', $url->path() );
	}

	public function test_try_from_valid(): void {
		$url = Url::try_from( 'https://example.com' );
		$this->assertNotNull( $url );
		$this->assertSame( 'https://example.com', $url->value );
	}

	public function test_try_from_invalid_returns_null(): void {
		$this->assertNull( Url::try_from( null ) );
		$this->assertNull( Url::try_from( '' ) );
		$this->assertNull( Url::try_from( 'nope' ) );
	}
}
