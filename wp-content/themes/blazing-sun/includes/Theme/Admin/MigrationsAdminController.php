<?php
/**
 * Handles the buttons on the Migrations admin page (admin-post.php).
 *
 * @package BlazingSun\Theme\Admin
 */

declare(strict_types=1);

namespace BlazingSun\Theme\Admin;

use BlazingSun\Database\Migrations\Migrator;
use Throwable;

final class MigrationsAdminController {

	public const ACTION = 'bs_admin_migration';

	/** Per-user transient holding the result shown after the redirect. */
	public static function notice_key(): string {
		return 'bs_migration_notice_' . get_current_user_id();
	}

	public function handle(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to run migrations.', 'blazing-sun' ), 403 );
		}
		check_admin_referer( self::ACTION );

		$operation = isset( $_POST['operation'] ) ? sanitize_key( wp_unslash( $_POST['operation'] ) ) : '';
		// Only compared against the ids Migrator finds on disk, never used as a path.
		$id = isset( $_POST['migration'] ) ? sanitize_text_field( wp_unslash( $_POST['migration'] ) ) : '';

		try {
			$notice = array(
				'type'    => 'success',
				'message' => $this->run( Migrator::for_theme(), $operation, $id ),
			);
		} catch ( Throwable $e ) {
			// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- a failed migration must leave a trace.
			error_log( '[bs-migrations] ' . $operation . ' ' . $id . ' failed: ' . $e->getMessage() );
			$notice = array(
				'type'    => 'error',
				'message' => $e->getMessage(),
			);
		}

		set_transient( self::notice_key(), $notice, MINUTE_IN_SECONDS );
		wp_safe_redirect( admin_url( 'admin.php?page=bs-migrations' ) );
		exit;
	}

	private function run( Migrator $migrator, string $operation, string $id ): string {
		switch ( $operation ) {
			case 'up':
				$migrator->up( $id );
				/* translators: %s: migration id */
				return sprintf( __( 'Migrated: %s', 'blazing-sun' ), $id );
			case 'down':
				$migrator->down( $id );
				/* translators: %s: migration id */
				return sprintf( __( 'Rolled back: %s', 'blazing-sun' ), $id );
			case 'migrate':
				/* translators: %d: number of migrations */
				return sprintf( __( 'Migrations run: %d', 'blazing-sun' ), $migrator->migrate() );
			case 'rollback':
				/* translators: %d: number of migrations */
				return sprintf( __( 'Migrations rolled back: %d', 'blazing-sun' ), $migrator->rollback() );
		}

		throw new \InvalidArgumentException( esc_html( "Unknown operation: {$operation}" ) );
	}
}
