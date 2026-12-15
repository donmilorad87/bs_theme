<?php
/**
 * Tests for WpDebugLogger.
 *
 * @package BlazingSun\Tests\Foundation
 */

declare(strict_types=1);

namespace BlazingSun\Tests\Foundation\Logger;

use BlazingSun\Contracts\Logger\Logger;
use BlazingSun\Infrastructure\Logger\WpDebugLogger;
use PHPUnit\Framework\TestCase;

final class WpDebugLoggerTest extends TestCase {

	public function test_implements_logger_contract(): void {
		$this->assertInstanceOf( Logger::class, new WpDebugLogger() );
	}

	/**
	 * In the test bootstrap WP_DEBUG is false, so every level should be a
	 * no-op and must not throw.
	 */
	public function test_all_levels_are_no_op_under_disabled_debug(): void {
		$logger = new WpDebugLogger();
		$logger->debug( 'd' );
		$logger->info( 'i' );
		$logger->warning( 'w' );
		$logger->error( 'e' );
		$this->assertTrue( true );
	}

	public function test_accepts_context_array(): void {
		$logger = new WpDebugLogger( 'TestPrefix' );
		$logger->info(
			'with context',
			array(
				'k' => 'v',
				'n' => 1,
			)
		);
		$this->assertTrue( true );
	}
}
