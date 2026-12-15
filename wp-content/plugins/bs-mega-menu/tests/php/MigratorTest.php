<?php
/**
 * Tests for Migrator (SQL preparation; running it needs a real database).
 *
 * @package BlazingSun\MegaMenu
 */

declare(strict_types=1);

namespace BlazingSun\MegaMenu\Tests;

use BlazingSun\MegaMenu\Database\Migrator;
use PHPUnit\Framework\TestCase;
use wpdb;

final class MigratorTest extends TestCase {

	public function testTableSqlIsReadyForDbDelta(): void {
		$migrator = new Migrator( new wpdb(), dirname( __DIR__, 2 ) . '/data' );
		$sql      = $migrator->prepare_sql( (string) file_get_contents( dirname( __DIR__, 2 ) . '/data/bs_mega_menu_items.sql' ) );

		$this->assertSame( array( 'wp_bs_mega_menu_items' ), $migrator->table_names() );
		$this->assertStringContainsString( 'CREATE TABLE wp_bs_mega_menu_items (', $sql );
		$this->assertStringContainsString( 'PRIMARY KEY  (id)', $sql );
		$this->assertStringNotContainsString( '{', $sql );
		$this->assertStringNotContainsString( '--', $sql, 'comments must be gone before dbDelta sees the SQL' );
		$this->assertSame( 1, substr_count( $sql, ';' ), 'a ";" inside a comment would split the statement' );
		$this->assertSame( array(), $migrator->statements( (string) file_get_contents( dirname( __DIR__, 2 ) . '/data/seed.sql' ) ) );
	}
}
