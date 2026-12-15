<?php
/**
 * Tests for Migrator (SQL preparation; running it needs a real database).
 *
 * @package BlazingSun\AbcxTest
 */

declare(strict_types=1);

namespace BlazingSun\AbcxTest\Tests;

use BlazingSun\AbcxTest\Database\Migrator;
use PHPUnit\Framework\TestCase;
use wpdb;

final class MigratorTest extends TestCase {

	public function testEveryTableFileIsReadyForDbDelta(): void {
		$data_dir = dirname( __DIR__, 2 ) . '/data';
		$migrator = new Migrator( new wpdb(), $data_dir );

		$this->assertSame( array( 'wp_bs_abcx_events', 'wp_bs_abcx_tests', 'wp_bs_abcx_variants' ), $migrator->table_names() );
		foreach ( $migrator->table_names() as $table ) {
			$sql = $migrator->prepare_sql( (string) file_get_contents( $data_dir . '/' . substr( $table, 3 ) . '.sql' ) );

			$this->assertStringContainsString( 'CREATE TABLE ' . $table . ' (', $sql );
			$this->assertStringContainsString( 'PRIMARY KEY  (id)', $sql );
			$this->assertStringNotContainsString( '{', $sql );
			$this->assertStringNotContainsString( '--', $sql );
			$this->assertSame( 1, substr_count( $sql, ';' ), $table );
		}
		$this->assertSame( array(), $migrator->statements( (string) file_get_contents( $data_dir . '/seed.sql' ) ) );
	}
}
