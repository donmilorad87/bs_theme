<?php
/**
 * WpDebugLogger — Logger implementation backed by WordPress error_log.
 *
 * Gated by WP_DEBUG + WP_DEBUG_LOG; no-op in production builds.
 *
 * @package BlazingSun\Infrastructure\Logger
 */

declare(strict_types=1);

namespace BlazingSun\Infrastructure\Logger;

use BlazingSun\Contracts\Logger\Logger;

final class WpDebugLogger implements Logger {

	public function __construct( private readonly string $prefix = 'BlazingSun' ) {}

	public function debug( string $message, array $context = array() ): void {
		$this->emit( 'DEBUG', $message, $context );
	}

	public function info( string $message, array $context = array() ): void {
		$this->emit( 'INFO', $message, $context );
	}

	public function warning( string $message, array $context = array() ): void {
		$this->emit( 'WARN', $message, $context );
	}

	public function error( string $message, array $context = array() ): void {
		$this->emit( 'ERROR', $message, $context );
	}

	private function emit( string $level, string $message, array $context ): void {
		if ( ! ( defined( 'WP_DEBUG' ) && WP_DEBUG ) ) {
			return;
		}
		if ( ! ( defined( 'WP_DEBUG_LOG' ) && WP_DEBUG_LOG ) ) {
			return;
		}
		$ctx = empty( $context ) ? '' : ' ' . wp_json_encode( $context );
		bs_debug_log( '[' . $level . '] ' . $this->prefix . ': ' . $message . $ctx );
	}
}
