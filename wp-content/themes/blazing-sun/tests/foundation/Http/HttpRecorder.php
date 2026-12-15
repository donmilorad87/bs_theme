<?php
/**
 * Recorder for the namespace-scoped wp_remote_* shadows.
 *
 * The shadow functions in `wp-http-shadow-functions.php` route every call
 * to this recorder so the test can both inspect the captured arguments and
 * pre-stage canned responses.
 *
 * @package BlazingSun\Tests\Foundation
 */

declare(strict_types=1);

namespace BlazingSun\Tests;

final class HttpRecorder {

	/** @var array<int, array{method:string,url:string,options:array}> */
	public static array $calls = array();

	/** @var array<int, mixed> Pre-queued responses (WP_Error or array). */
	public static array $queue = array();

	public static function reset(): void {
		self::$calls = array();
		self::$queue = array();
	}

	public static function record( string $method, string $url, array $options ): mixed {
		self::$calls[] = array(
			'method'  => $method,
			'url'     => $url,
			'options' => $options,
		);
		return array_shift( self::$queue ) ?? array(
			'response' => array( 'code' => 200 ),
			'body'     => '',
			'headers'  => array(),
		);
	}
}
