<?php
/**
 * Tests for WpHttpClient.
 *
 * Loads namespace-scoped wp_remote_* shadows so the adapter can be exercised
 * without WordPress (or even global wp_remote_get stubs) being present.
 *
 * @package BlazingSun\Tests\Foundation
 */

declare(strict_types=1);

namespace BlazingSun\Tests\Foundation\Http;

use BlazingSun\Contracts\Http\HttpClient;
use BlazingSun\Contracts\Http\HttpResponse;
use BlazingSun\Infrastructure\Http\WpHttpClient;
use BlazingSun\Tests\HttpRecorder;
use PHPUnit\Framework\TestCase;
use WP_Error;

require_once __DIR__ . '/HttpRecorder.php';
require_once __DIR__ . '/wp-http-shadow-functions.php';

final class WpHttpClientTest extends TestCase {

	private WpHttpClient $client;

	protected function setUp(): void {
		parent::setUp();
		HttpRecorder::reset();
		$this->client = new WpHttpClient();
	}

	public function test_implements_contract(): void {
		$this->assertInstanceOf( HttpClient::class, $this->client );
	}

	public function test_get_dispatches_to_wp_remote_get(): void {
		HttpRecorder::$queue[] = array(
			'response' => array( 'code' => 200 ),
			'body'     => 'ok',
			'headers'  => array( 'X-A' => '1' ),
		);

		$res = $this->client->get( 'https://example.com', array( 'timeout' => 5 ) );

		$this->assertCount( 1, HttpRecorder::$calls );
		$this->assertSame( 'get', HttpRecorder::$calls[0]['method'] );
		$this->assertSame( 'https://example.com', HttpRecorder::$calls[0]['url'] );
		$this->assertSame( array( 'timeout' => 5 ), HttpRecorder::$calls[0]['options'] );

		$this->assertInstanceOf( HttpResponse::class, $res );
		$this->assertTrue( $res->is_success() );
		$this->assertSame( 200, $res->status_code );
		$this->assertSame( 'ok', $res->body );
		$this->assertSame( array( 'X-A' => '1' ), $res->headers );
		$this->assertNull( $res->error );
	}

	public function test_post_dispatches_to_wp_remote_post(): void {
		HttpRecorder::$queue[] = array(
			'response' => array( 'code' => 201 ),
			'body'     => '{"id":42}',
		);

		$res = $this->client->post( 'https://api.example.com/x', array( 'body' => 'payload' ) );

		$this->assertSame( 'post', HttpRecorder::$calls[0]['method'] );
		$this->assertSame( 201, $res->status_code );
		$this->assertSame( '{"id":42}', $res->body );
		$this->assertTrue( $res->is_success() );
	}

	public function test_wp_error_response_becomes_failed_http_response(): void {
		HttpRecorder::$queue[] = new WP_Error( 'http_request_failed', 'connection refused' );

		$res = $this->client->get( 'https://nope.example' );

		$this->assertSame( 0, $res->status_code );
		$this->assertSame( '', $res->body );
		$this->assertSame( 'connection refused', $res->error );
		$this->assertTrue( $res->failed() );
	}

	public function test_4xx_response_is_marked_failed(): void {
		HttpRecorder::$queue[] = array(
			'response' => array( 'code' => 404 ),
			'body'     => 'missing',
		);

		$res = $this->client->get( 'https://example.com/missing' );

		$this->assertSame( 404, $res->status_code );
		$this->assertTrue( $res->failed() );
	}

	public function test_default_options_passed_when_caller_omits(): void {
		HttpRecorder::$queue[] = array(
			'response' => array( 'code' => 200 ),
			'body'     => '',
		);
		$this->client->get( 'https://example.com' );
		$this->assertSame( array(), HttpRecorder::$calls[0]['options'] );
	}
}
