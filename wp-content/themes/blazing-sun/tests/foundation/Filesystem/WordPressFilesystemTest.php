<?php
/**
 * Tests for WordPressFilesystem.
 *
 * Exercises the adapter against the real PHP filesystem via a temp dir.
 * In PHPUnit context `bs_get_wp_filesystem()` returns null, so the adapter
 * uses its native-fs fallback path — that's exactly what gets verified here.
 *
 * @package BlazingSun\Tests\Foundation
 */

declare(strict_types=1);

namespace BlazingSun\Tests\Foundation\Filesystem;

use BlazingSun\Contracts\Filesystem\Filesystem;
use BlazingSun\Infrastructure\Filesystem\WordPressFilesystem;
use PHPUnit\Framework\TestCase;

final class WordPressFilesystemTest extends TestCase {

	private WordPressFilesystem $fs;
	private string $tmp;

	protected function setUp(): void {
		parent::setUp();
		$this->fs  = new WordPressFilesystem();
		$this->tmp = sys_get_temp_dir() . '/bs-fs-test-' . bin2hex( random_bytes( 6 ) );
		mkdir( $this->tmp, 0755, true );
	}

	protected function tearDown(): void {
		$this->purge( $this->tmp );
		parent::tearDown();
	}

	public function test_implements_contract(): void {
		$this->assertInstanceOf( Filesystem::class, $this->fs );
	}

	public function test_exists_true_for_present_file(): void {
		$path = $this->tmp . '/a.txt';
		file_put_contents( $path, 'x' );
		$this->assertTrue( $this->fs->exists( $path ) );
	}

	public function test_exists_false_for_missing_file(): void {
		$this->assertFalse( $this->fs->exists( $this->tmp . '/never.txt' ) );
	}

	public function test_is_readable_true_for_present_file(): void {
		$path = $this->tmp . '/r.txt';
		file_put_contents( $path, 'x' );
		$this->assertTrue( $this->fs->is_readable( $path ) );
	}

	public function test_write_and_read_roundtrip(): void {
		$path = $this->tmp . '/rw.txt';
		$this->assertTrue( $this->fs->write( $path, 'hello' ) );
		$this->assertSame( 'hello', $this->fs->read( $path ) );
	}

	public function test_read_returns_null_for_missing_file(): void {
		$this->assertNull( $this->fs->read( $this->tmp . '/missing.txt' ) );
	}

	public function test_write_creates_intermediate_directories(): void {
		$path = $this->tmp . '/sub/deep/file.txt';
		$this->assertTrue( $this->fs->write( $path, 'nested' ) );
		$this->assertSame( 'nested', $this->fs->read( $path ) );
	}

	public function test_delete_removes_file(): void {
		$path = $this->tmp . '/del.txt';
		file_put_contents( $path, 'x' );
		$this->assertTrue( $this->fs->delete( $path ) );
		$this->assertFalse( $this->fs->exists( $path ) );
	}

	public function test_delete_returns_false_for_missing_file(): void {
		$this->assertFalse( $this->fs->delete( $this->tmp . '/never.txt' ) );
	}

	public function test_mkdir_creates_directory(): void {
		$path = $this->tmp . '/new-dir';
		$this->assertTrue( $this->fs->mkdir( $path ) );
		$this->assertDirectoryExists( $path );
	}

	public function test_mkdir_idempotent_when_exists(): void {
		$path = $this->tmp . '/exists';
		mkdir( $path );
		$this->assertTrue( $this->fs->mkdir( $path ) );
	}

	public function test_rmdir_removes_empty_directory(): void {
		$path = $this->tmp . '/to-remove';
		mkdir( $path );
		$this->assertTrue( $this->fs->rmdir( $path ) );
		$this->assertDirectoryDoesNotExist( $path );
	}

	public function test_rmdir_returns_false_for_missing_directory(): void {
		$this->assertFalse( $this->fs->rmdir( $this->tmp . '/never' ) );
	}

	private function purge( string $dir ): void {
		if ( ! is_dir( $dir ) ) {
			return;
		}
		$entries = scandir( $dir );
		if ( false === $entries ) {
			return;
		}
		$max   = 1000;
		$count = 0;
		foreach ( $entries as $entry ) {
			if ( $count >= $max ) {
				break;
			}
			++$count;
			if ( '.' === $entry || '..' === $entry ) {
				continue;
			}
			$full = $dir . '/' . $entry;
			if ( is_dir( $full ) ) {
				$this->purge( $full );
			} else {
				unlink( $full );
			}
		}
		rmdir( $dir );
	}
}
