<?php
/**
 * Tests for the public contact form endpoint: per-IP rate limit and the
 * real (server-checked) type of uploaded files.
 *
 * @package BlazingSun\Tests\Auth
 */

namespace BlazingSun\Tests\Auth;

use BlazingSun\RestApi\Endpoints\ContactSubmit;

class ContactSubmitEndpointTest extends AuthTestCase {

	public function test_submissions_are_rate_limited_per_ip(): void {
		$endpoint = new ContactSubmit();
		$request  = $this->makeRequest( array( 'form_id' => 0 ) );

		for ( $i = 0; $i < ContactSubmit::MAX_SUBMISSIONS; $i++ ) {
			$this->assertSame( 400, $endpoint->handle( $request )->get_status() );
		}

		$this->assertSame( 429, $endpoint->handle( $request )->get_status() );
	}

	public function test_another_ip_is_not_limited(): void {
		$endpoint = new ContactSubmit();
		$request  = $this->makeRequest( array( 'form_id' => 0 ) );
		for ( $i = 0; $i <= ContactSubmit::MAX_SUBMISSIONS; $i++ ) {
			$endpoint->handle( $request );
		}

		$_SERVER['REMOTE_ADDR'] = '203.0.113.9';

		$this->assertSame( 400, $endpoint->handle( $request )->get_status() );
	}

	public function test_upload_type_comes_from_the_file_not_the_browser(): void {
		$file = $this->upload( 'x.svg', 'image/svg+xml' );

		$result = $this->call_upload( $file, 'image/*' );

		$this->assertInstanceOf( \WP_Error::class, $result );
		$this->assertSame( 'invalid_type', $result->get_error_code() );
	}

	public function test_a_lying_content_type_is_replaced_by_the_real_one(): void {
		$GLOBALS['bs_test_s3_requests'] = array();
		$file                           = $this->upload( 'x.png', 'text/html' );

		$result = $this->call_upload( $file, '.png' );

		$this->assertIsArray( $result );
		$this->assertSame( 'image/png', $result['type'] );
	}

	/**
	 * A temp file that looks like a PHP upload.
	 *
	 * @param string $name Client file name.
	 * @param string $type Client (browser) content type.
	 * @return array
	 */
	private function upload( string $name, string $type ): array {
		$tmp = tempnam( sys_get_temp_dir(), 'bs-up' );
		file_put_contents( $tmp, 'data' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- test fixture.
		return array(
			'name'     => $name,
			'type'     => $type,
			'tmp_name' => $tmp,
			'size'     => 4,
			'error'    => UPLOAD_ERR_OK,
		);
	}

	/**
	 * Run the private upload_file() with S3 storage (no WordPress media in the stubs).
	 *
	 * @param array  $file   File array.
	 * @param string $accept Field accept list.
	 * @return mixed
	 */
	private function call_upload( array $file, string $accept ) {
		$settings = array(
			'file_uploads' => array(
				'storage' => 's3',
				's3'      => array(
					'bucket'     => 'bucket.example.com',
					'access_key' => 'a',
					'secret_key' => 's',
				),
			),
		);
		$method   = new \ReflectionMethod( ContactSubmit::class, 'upload_file' );
		return $method->invoke( new ContactSubmit(), $file, $settings, 7, $accept );
	}
}
