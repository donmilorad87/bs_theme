<?php
/**
 * Tests for HttpResponse value object.
 *
 * @package BlazingSun\Tests\Foundation
 */

declare(strict_types=1);

namespace BlazingSun\Tests\Foundation\Http;

use BlazingSun\Contracts\Http\HttpResponse;
use PHPUnit\Framework\TestCase;

final class HttpResponseTest extends TestCase {

	public function test_2xx_with_no_error_is_success(): void {
		$res = new HttpResponse( 200, 'ok' );
		$this->assertTrue( $res->is_success() );
		$this->assertFalse( $res->failed() );
	}

	public function test_299_is_success(): void {
		$this->assertTrue( ( new HttpResponse( 299, '' ) )->is_success() );
	}

	public function test_300_is_failure(): void {
		$this->assertFalse( ( new HttpResponse( 300, '' ) )->is_success() );
		$this->assertTrue( ( new HttpResponse( 300, '' ) )->failed() );
	}

	public function test_4xx_is_failure(): void {
		$this->assertTrue( ( new HttpResponse( 404, '' ) )->failed() );
	}

	public function test_5xx_is_failure(): void {
		$this->assertTrue( ( new HttpResponse( 500, '' ) )->failed() );
	}

	public function test_2xx_with_error_is_failure(): void {
		$res = new HttpResponse( 200, '', array(), 'transport error' );
		$this->assertTrue( $res->failed() );
		$this->assertSame( 'transport error', $res->error );
	}

	public function test_headers_default_to_empty_array(): void {
		$res = new HttpResponse( 200, 'body' );
		$this->assertSame( array(), $res->headers );
	}

	public function test_constructor_assigns_all_fields(): void {
		$res = new HttpResponse( 201, 'b', array( 'X-A' => '1' ), null );
		$this->assertSame( 201, $res->status_code );
		$this->assertSame( 'b', $res->body );
		$this->assertSame( array( 'X-A' => '1' ), $res->headers );
		$this->assertNull( $res->error );
	}
}
