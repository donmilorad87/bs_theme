<?php
/**
 * Migrations admin partial: what has run, with up / down buttons.
 *
 * @package BlazingSun
 */

use BlazingSun\Database\Migrations\Migrator;
use BlazingSun\Theme\Admin\MigrationsAdminController;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$bs_migrations       = Migrator::for_theme()->all();
$bs_migration_notice = get_transient( MigrationsAdminController::notice_key() );
$bs_confirm_down     = __( 'Roll back? This runs down() and can delete data.', 'blazing-sun' );

/** Opens a POST form; the submit button the caller adds carries the operation (up, down, migrate, rollback). */
$bs_open_form = static function ( string $id = '' ): void {
	echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="bs-migrations__form">';
	echo '<input type="hidden" name="action" value="' . esc_attr( MigrationsAdminController::ACTION ) . '">';
	echo '<input type="hidden" name="migration" value="' . esc_attr( $id ) . '">';
	wp_nonce_field( MigrationsAdminController::ACTION );
};

if ( is_array( $bs_migration_notice ) ) {
	delete_transient( MigrationsAdminController::notice_key() );
	$bs_notice_class = 'error' === $bs_migration_notice['type'] ? 'notice-error' : 'notice-success';
	echo '<div class="notice ' . esc_attr( $bs_notice_class ) . '" role="status"><p>' . esc_html( (string) $bs_migration_notice['message'] ) . '</p></div>';
}
?>

<section class="bs-admin-section bs-migrations">
	<p class="description">
		<?php esc_html_e( 'Files in the theme folder migrations/tables, migrations/data and migrations/seeds. They run in that order, oldest file first.', 'blazing-sun' ); ?>
	</p>

	<?php $bs_open_form(); ?>
		<p>
			<button type="submit" name="operation" value="migrate" class="button button-primary"><?php esc_html_e( 'Run all pending', 'blazing-sun' ); ?></button>
			<button type="submit" name="operation" value="rollback" class="button" onclick="return confirm( <?php echo esc_attr( (string) wp_json_encode( $bs_confirm_down ) ); ?> );"><?php esc_html_e( 'Roll back last batch', 'blazing-sun' ); ?></button>
		</p>
	</form>

	<table class="wp-list-table widefat striped">
		<thead>
			<tr>
				<th scope="col"><?php esc_html_e( 'Migration', 'blazing-sun' ); ?></th>
				<th scope="col"><?php esc_html_e( 'Type', 'blazing-sun' ); ?></th>
				<th scope="col"><?php esc_html_e( 'Status', 'blazing-sun' ); ?></th>
				<th scope="col"><?php esc_html_e( 'Batch', 'blazing-sun' ); ?></th>
				<th scope="col"><?php esc_html_e( 'Ran at', 'blazing-sun' ); ?></th>
				<th scope="col"><?php esc_html_e( 'Action', 'blazing-sun' ); ?></th>
			</tr>
		</thead>
		<tbody>
			<?php if ( array() === $bs_migrations ) : ?>
				<tr><td colspan="6"><?php esc_html_e( 'No migration files yet.', 'blazing-sun' ); ?></td></tr>
			<?php endif; ?>
			<?php foreach ( $bs_migrations as $bs_migration ) : ?>
				<?php $bs_has_run = null !== $bs_migration['batch']; ?>
				<tr>
					<td><code><?php echo esc_html( basename( $bs_migration['id'] ) ); ?></code></td>
					<td><?php echo esc_html( $bs_migration['type'] ); ?></td>
					<td><?php echo $bs_has_run ? esc_html__( 'Ran', 'blazing-sun' ) : esc_html__( 'Pending', 'blazing-sun' ); ?></td>
					<td><?php echo $bs_has_run ? esc_html( (string) $bs_migration['batch'] ) : '—'; ?></td>
					<td><?php echo $bs_has_run ? esc_html( wp_date( 'Y-m-d H:i:s', (int) $bs_migration['ran_at'] ) ) : '—'; ?></td>
					<td>
						<?php $bs_open_form( $bs_migration['id'] ); ?>
							<?php if ( $bs_has_run ) : ?>
								<button type="submit" name="operation" value="down" class="button" onclick="return confirm( <?php echo esc_attr( (string) wp_json_encode( $bs_confirm_down ) ); ?> );"><?php esc_html_e( 'Down', 'blazing-sun' ); ?></button>
							<?php else : ?>
								<button type="submit" name="operation" value="up" class="button button-primary"><?php esc_html_e( 'Up', 'blazing-sun' ); ?></button>
							<?php endif; ?>
						</form>
					</td>
				</tr>
			<?php endforeach; ?>
		</tbody>
	</table>
</section>
