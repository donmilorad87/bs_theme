<?php
/**
 * Filesystem contract — single boundary for all file operations.
 *
 * @package BlazingSun\Contracts\Filesystem
 */

declare(strict_types=1);

namespace BlazingSun\Contracts\Filesystem;

interface Filesystem {

	public function exists( string $path ): bool;

	public function is_readable( string $path ): bool;

	/**
	 * @return string|null File contents, or null on failure / missing.
	 */
	public function read( string $path ): ?string;

	public function write( string $path, string $contents ): bool;

	public function delete( string $path ): bool;

	public function mkdir( string $path ): bool;

	public function rmdir( string $path ): bool;
}
