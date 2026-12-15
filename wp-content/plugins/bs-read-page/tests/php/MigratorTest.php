<?php
/**
 * Tests for Migrator (SQL preparation; running it needs a real database).
 *
 * @package BlazingSun\ReadPage
 */

declare(strict_types=1);

namespace BlazingSun\ReadPage\Tests;

use BlazingSun\ReadPage\Database\Migrator;
use PHPUnit\Framework\TestCase;
use wpdb;

final class MigratorTest extends TestCase {

	private Migrator $migrator;

	protected function setUp(): void {
		$this->migrator = new Migrator( new wpdb(), dirname( __DIR__, 2 ) . '/data' );
	}

	public function testTableNamesComeFromTheDataFilesWithoutTheSeed(): void {
		$this->assertSame( array( 'wp_bs_read_page' ), $this->migrator->table_names() );
	}

	public function testPlaceholdersAreFilledIn(): void {
		$sql = $this->migrator->prepare_sql( (string) file_get_contents( dirname( __DIR__, 2 ) . '/data/bs_read_page.sql' ) );

		$this->assertStringContainsString( 'CREATE TABLE wp_bs_read_page (', $sql );
		$this->assertStringContainsString( ') DEFAULT CHARSET=utf8mb4;', $sql );
		$this->assertStringNotContainsString( '{', $sql );
		// dbDelta only understands the primary key with two spaces after it.
		$this->assertStringContainsString( 'PRIMARY KEY  (id)', $sql );
	}

	public function testShippedSeedFileHasNoStatements(): void {
		$this->assertSame( array(), $this->migrator->statements( (string) file_get_contents( dirname( __DIR__, 2 ) . '/data/seed.sql' ) ) );
	}

	public function testStatementsAreSplitAndCommentsDropped(): void {
		$sql = "-- comment\nINSERT IGNORE INTO t VALUES (1);\n\n  -- another\nINSERT IGNORE INTO t VALUES (2);\n";

		$this->assertSame(
			array( 'INSERT IGNORE INTO t VALUES (1)', 'INSERT IGNORE INTO t VALUES (2)' ),
			$this->migrator->statements( $sql )
		);
	}
}
