<?php
/**
 * Runs and reverts the migration files in migrations/{tables,data,seeds}/.
 *
 * Works like Laravel's migrator: every run gets a batch number, and
 * rollback() reverts the newest batch in reverse order. What has run is
 * kept in the bs_migrations option as id => [ batch, ran_at ].
 *
 * @package BlazingSun\Database\Migrations
 */

declare(strict_types=1);

namespace BlazingSun\Database\Migrations;

use InvalidArgumentException;
use RuntimeException;

final class Migrator {

	/** Sub-folders, in the order they run: schema, then data changes, then seeds. */
	public const TYPES = array( 'tables', 'data', 'seeds' );

	private const STATE_OPTION = 'bs_migrations';

	public function __construct( private string $base_dir ) {}

	public static function for_theme(): self {
		return new self( get_template_directory() . '/migrations' );
	}

	/**
	 * Every migration file, in run order.
	 *
	 * @return array<string, array{id: string, type: string, file: string, batch: int|null, ran_at: int|null}>
	 */
	public function all(): array {
		$state = $this->state();
		$all   = array();

		foreach ( self::TYPES as $type ) {
			$files = glob( $this->base_dir . '/' . $type . '/*.php' );
			foreach ( false === $files ? array() : $files as $file ) {
				$name = basename( $file, '.php' );
				if ( 'index' === $name ) {
					continue;
				}
				$id         = $type . '/' . $name;
				$all[ $id ] = array(
					'id'     => $id,
					'type'   => $type,
					'file'   => $file,
					'batch'  => isset( $state[ $id ] ) ? (int) $state[ $id ]['batch'] : null,
					'ran_at' => isset( $state[ $id ] ) ? (int) $state[ $id ]['ran_at'] : null,
				);
			}
		}

		return $all;
	}

	public function up( string $id ): void {
		$entry = $this->find( $id );
		if ( null !== $entry['batch'] ) {
			throw new RuntimeException( esc_html( "Migration {$id} has already run." ) );
		}
		$this->apply( $entry, $this->next_batch() );
	}

	public function down( string $id ): void {
		$entry = $this->find( $id );
		if ( null === $entry['batch'] ) {
			throw new RuntimeException( esc_html( "Migration {$id} has not run." ) );
		}
		$this->revert( $entry );
	}

	/** Runs every pending migration as one batch; stops at the first failure. */
	public function migrate(): int {
		$batch = $this->next_batch();
		$count = 0;

		foreach ( $this->all() as $entry ) {
			if ( null === $entry['batch'] ) {
				$this->apply( $entry, $batch );
				++$count;
			}
		}

		return $count;
	}

	/** Reverts the newest batch, last migration first; stops at the first failure. */
	public function rollback(): int {
		$all = $this->all();
		// Taken from files that still exist, so a deleted migration cannot block rollback.
		$last_batch = max( array( 0, ...array_map( 'intval', array_column( $all, 'batch' ) ) ) );
		$count      = 0;

		foreach ( array_reverse( $all ) as $entry ) {
			if ( $last_batch > 0 && $last_batch === $entry['batch'] ) {
				$this->revert( $entry );
				++$count;
			}
		}

		return $count;
	}

	/**
	 * @param array{id: string, file: string} $entry
	 */
	private function apply( array $entry, int $batch ): void {
		$this->run( $entry['file'], 'up' );

		$state                 = $this->state();
		$state[ $entry['id'] ] = array(
			'batch'  => $batch,
			'ran_at' => time(),
		);
		update_option( self::STATE_OPTION, $state, false );
	}

	/**
	 * @param array{id: string, file: string} $entry
	 */
	private function revert( array $entry ): void {
		$this->run( $entry['file'], 'down' );

		$state = $this->state();
		unset( $state[ $entry['id'] ] );
		update_option( self::STATE_OPTION, $state, false );
	}

	private function run( string $file, string $direction ): void {
		global $wpdb;

		// The path comes from glob() over the theme's own migrations folder, never from request input.
		$migration = require $file; // phpcs:ignore WordPressVIPMinimum.Files.IncludingFile.UsingVariable
		if ( ! $migration instanceof Migration ) {
			throw new RuntimeException( esc_html( basename( $file ) . ' must return a Migration instance.' ) );
		}

		if ( is_object( $wpdb ) ) {
			$wpdb->last_error = '';
		}

		if ( 'up' === $direction ) {
			$migration->up();
		} else {
			$migration->down();
		}

		// shortcut: $wpdb does not throw and keeps only the last query's error, so a failed query followed by a good one goes unnoticed; migrations should throw on their own failures.
		if ( is_object( $wpdb ) && '' !== (string) $wpdb->last_error ) {
			throw new RuntimeException( esc_html( 'Database error: ' . $wpdb->last_error ) );
		}
	}

	/**
	 * @return array{id: string, type: string, file: string, batch: int|null, ran_at: int|null}
	 */
	private function find( string $id ): array {
		$all = $this->all();
		if ( ! isset( $all[ $id ] ) ) {
			throw new InvalidArgumentException( esc_html( "Unknown migration: {$id}" ) );
		}

		return $all[ $id ];
	}

	private function next_batch(): int {
		return 1 + max( array( 0, ...array_map( 'intval', array_column( $this->state(), 'batch' ) ) ) );
	}

	/**
	 * @return array<string, array{batch: int, ran_at: int}>
	 */
	private function state(): array {
		$state = get_option( self::STATE_OPTION, array() );

		return is_array( $state ) ? $state : array();
	}
}
