<?php
/**
 * Contract for a place media files are uploaded to (an S3-style bucket).
 *
 * @package BlazingSun
 */

declare(strict_types=1);

namespace BlazingSun\Cdn;

interface ObjectStorage {

	/**
	 * Upload a local file under $key. False on failure (see last_error()).
	 */
	public function put( string $key, string $in_file_path, string $mime ): bool;

	/**
	 * Size and ETag of a stored object, or null when it is not there.
	 *
	 * @return array{size: int, etag: string}|null
	 */
	public function head( string $key ): ?array;

	public function delete( string $key ): bool;

	public function last_error(): string;
}
