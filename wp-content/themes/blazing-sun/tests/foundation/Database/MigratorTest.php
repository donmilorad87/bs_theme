<?php

declare(strict_types=1);

namespace BlazingSun\Tests\Foundation\Database;

use BlazingSun\Database\Migrations\Migrator;
use PHPUnit\Framework\TestCase;

final class MigratorTest extends TestCase {

	private string $dir;

	protected function setUp(): void {
		$this->dir = sys_get_temp_dir() . '/bs-migrations-' . uniqid();
		foreach ( Migrator::TYPES as $type ) {
			mkdir( $this->dir . '/' . $type, 0777, true );
		}
		$GLOBALS['bs_test_options']  = array();
		$GLOBALS['bs_migration_log'] = array();
	}

	protected function tearDown(): void {
		foreach ( Migrator::TYPES as $type ) {
			array_map( 'unlink', (array) glob( $this->dir . '/' . $type . '/*' ) );
			rmdir( $this->dir . '/' . $type );
		}
		rmdir( $this->dir );
	}

	private function add( string $id, string $up_body = '' ): void {
		$code = '<?php return new class extends \BlazingSun\Database\Migrations\Migration {'
			. 'public function up(): void { ' . $up_body . ' $GLOBALS["bs_migration_log"][] = "up ' . $id . '"; }'
			. 'public function down(): void { $GLOBALS["bs_migration_log"][] = "down ' . $id . '"; }'
			. '};';
		file_put_contents( $this->dir . '/' . $id . '.php', $code );
	}

	public function test_lists_tables_before_seeds_and_everything_starts_pending(): void {
		$this->add( 'seeds/2026_01_01_000000_first_seed' );
		$this->add( 'tables/2026_02_01_000000_create_things' );
		file_put_contents( $this->dir . '/tables/index.php', '<?php // Silence is golden.' );

		$all = ( new Migrator( $this->dir ) )->all();

		$this->assertSame(
			array( 'tables/2026_02_01_000000_create_things', 'seeds/2026_01_01_000000_first_seed' ),
			array_keys( $all )
		);
		$this->assertNull( $all['tables/2026_02_01_000000_create_things']['batch'] );
	}

	public function test_migrate_runs_pending_in_one_batch_and_rollback_reverses_it(): void {
		$this->add( 'tables/2026_01_01_000000_a' );
		$this->add( 'seeds/2026_01_01_000000_b' );
		$migrator = new Migrator( $this->dir );

		$this->assertSame( 2, $migrator->migrate() );
		$this->assertSame( 0, $migrator->migrate() );
		$this->assertSame( array( 1, 1 ), array_column( $migrator->all(), 'batch' ) );

		$this->assertSame( 2, $migrator->rollback() );
		$this->assertSame(
			array(
				'up tables/2026_01_01_000000_a',
				'up seeds/2026_01_01_000000_b',
				'down seeds/2026_01_01_000000_b',
				'down tables/2026_01_01_000000_a',
			),
			$GLOBALS['bs_migration_log']
		);
		$this->assertSame( array( null, null ), array_column( $migrator->all(), 'batch' ) );
	}

	public function test_rollback_only_touches_the_last_batch(): void {
		$this->add( 'tables/2026_01_01_000000_a' );
		$migrator = new Migrator( $this->dir );
		$migrator->migrate();
		$this->add( 'tables/2026_01_02_000000_b' );
		$migrator->up( 'tables/2026_01_02_000000_b' );

		$this->assertSame( 1, $migrator->rollback() );

		$all = $migrator->all();
		$this->assertSame( 1, $all['tables/2026_01_01_000000_a']['batch'] );
		$this->assertNull( $all['tables/2026_01_02_000000_b']['batch'] );
	}

	public function test_single_down_then_up_again(): void {
		$this->add( 'tables/2026_01_01_000000_a' );
		$migrator = new Migrator( $this->dir );
		$migrator->up( 'tables/2026_01_01_000000_a' );
		$migrator->down( 'tables/2026_01_01_000000_a' );
		$migrator->up( 'tables/2026_01_01_000000_a' );

		$this->assertCount( 3, $GLOBALS['bs_migration_log'] );
	}

	public function test_failed_migration_is_not_recorded_and_stops_the_run(): void {
		$this->add( 'tables/2026_01_01_000000_a', 'throw new \RuntimeException( "boom" );' );
		$this->add( 'tables/2026_01_02_000000_b' );
		$migrator = new Migrator( $this->dir );

		try {
			$migrator->migrate();
			$this->fail( 'Expected the failing migration to throw.' );
		} catch ( \RuntimeException $e ) {
			$this->assertSame( 'boom', $e->getMessage() );
		}

		$this->assertSame( array( null, null ), array_column( $migrator->all(), 'batch' ) );
	}

	public function test_wpdb_error_left_by_a_migration_counts_as_failure(): void {
		// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- a stand-in database object for this test; no WordPress is loaded.
		$GLOBALS['wpdb'] = (object) array( 'last_error' => '' );
		$this->add( 'tables/2026_01_01_000000_a', '$GLOBALS["wpdb"]->last_error = "Table exists";' );
		$migrator = new Migrator( $this->dir );

		try {
			$migrator->up( 'tables/2026_01_01_000000_a' );
			$this->fail( 'Expected a database error to fail the migration.' );
		} catch ( \RuntimeException $e ) {
			$this->assertStringContainsString( 'Table exists', $e->getMessage() );
		} finally {
			unset( $GLOBALS['wpdb'] );
		}
	}

	public function test_rejects_unknown_ids_wrong_state_and_bad_files(): void {
		$this->add( 'tables/2026_01_01_000000_a' );
		file_put_contents( $this->dir . '/tables/2026_01_02_000000_bad.php', '<?php return 1;' );
		$migrator = new Migrator( $this->dir );

		foreach (
			array(
				array( 'up', '../../wp-config' ),
				array( 'down', 'tables/2026_01_01_000000_a' ),
				array( 'up', 'tables/2026_01_02_000000_bad' ),
			) as list( $method, $id )
		) {
			try {
				$migrator->$method( $id );
				$this->fail( "Expected {$method}( {$id} ) to throw." );
			} catch ( \InvalidArgumentException | \RuntimeException $e ) {
				$this->addToAssertionCount( 1 );
			}
		}

		$migrator->up( 'tables/2026_01_01_000000_a' );
		$this->expectException( \RuntimeException::class );
		$migrator->up( 'tables/2026_01_01_000000_a' );
	}
}
