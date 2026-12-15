<?php
/**
 * WordPressFilesystem — Filesystem adapter backed by WP_Filesystem.
 *
 * Falls back to direct PHP filesystem calls when WP_Filesystem is
 * unavailable (PHPUnit/CLI context).
 *
 * @package BlazingSun\Infrastructure\Filesystem
 */

declare(strict_types=1);

namespace BlazingSun\Infrastructure\Filesystem;

use BlazingSun\Contracts\Filesystem\Filesystem;

final class WordPressFilesystem implements Filesystem {

	public function exists( string $path ): bool {
		$fs = bs_get_wp_filesystem();
		return null === $fs ? file_exists( $path ) : (bool) $fs->exists( $path );
	}

	public function is_readable( string $path ): bool {
		$fs = bs_get_wp_filesystem();
		return null === $fs ? is_readable( $path ) : (bool) $fs->is_readable( $path );
	}

	public function read( string $path ): ?string {
		return bs_read_theme_file( $path );
	}

	public function write( string $path, string $contents ): bool {
		return bs_write_theme_file( $path, $contents );
	}

	public function delete( string $path ): bool {
		if ( ! file_exists( $path ) ) {
			return false;
		}
		wp_delete_file( $path );
		return ! file_exists( $path );
	}

	public function mkdir( string $path ): bool {
		if ( is_dir( $path ) ) {
			return true;
		}
		return (bool) wp_mkdir_p( $path );
	}

	public function rmdir( string $path ): bool {
		return bs_remove_dir( $path );
	}
}
