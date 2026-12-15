<?php
/**
 * Logger contract — single sink for all theme logging.
 *
 * @package BlazingSun\Contracts\Logger
 */

declare(strict_types=1);

namespace BlazingSun\Contracts\Logger;

interface Logger {

	public function debug( string $message, array $context = array() ): void;

	public function info( string $message, array $context = array() ): void;

	public function warning( string $message, array $context = array() ): void;

	public function error( string $message, array $context = array() ): void;
}
