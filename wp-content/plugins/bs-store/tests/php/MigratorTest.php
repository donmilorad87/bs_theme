<?php
/**
 * Tests for Migrator (SQL preparation and seed bookkeeping; creating tables needs a real database).
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

namespace BlazingSun\Store\Tests;

use BlazingSun\Store\Database\Migrator;
use PHPUnit\Framework\TestCase;
use wpdb;

final class MigratorTest extends TestCase {

	private const DATA = __DIR__ . '/../../data';

	public function testEveryTableFileCreatesTheTableItIsNamedAfter(): void {
		$migrator = new Migrator( new wpdb(), self::DATA );
		$names    = $migrator->table_names();

		$this->assertContains( 'wp_bs_store_configuration', $names );
		foreach ( glob( self::DATA . '/*.sql' ) as $file ) {
			$sql = $migrator->prepare_sql( (string) file_get_contents( $file ) );
			$this->assertStringContainsString( 'CREATE TABLE wp_' . basename( $file, '.sql' ) . ' (', $sql );
			$this->assertStringContainsString( 'PRIMARY KEY  (', $sql, 'dbDelta needs two spaces after PRIMARY KEY' );
			$this->assertStringNotContainsString( '{', $sql );
		}
	}

	public function testSeedFilesRunOnceAndInNameOrder(): void {
		$db       = new wpdb();
		$migrator = new Migrator( $db, self::DATA );

		$pending = $migrator->pending_seeds( array() );
		$this->assertSame( '001_localization.sql', $pending[0] );
		$this->assertSame( array(), $migrator->pending_seeds( $pending ) );

		$applied = $migrator->seed( array() );
		$this->assertSame( $pending, $applied );
		$this->assertStringStartsWith( 'INSERT IGNORE INTO wp_bs_store_shop_group', $db->calls[0][1] );

		$db->calls = array();
		$this->assertSame( $applied, $migrator->seed( $applied ) );
		$this->assertSame( array(), $db->calls );
	}

	public function testStatementsAreSplitAndCommentsDropped(): void {
		$migrator = new Migrator( new wpdb(), self::DATA );

		$this->assertSame(
			array( 'INSERT INTO wp_t VALUES (1)', 'INSERT INTO wp_t VALUES (2)' ),
			$migrator->statements( "-- comment\nINSERT INTO {prefix}t VALUES (1);\n\n  -- another\nINSERT INTO {prefix}t VALUES (2);\n" )
		);
	}
}
