<?php
/**
 * Logs page.
 *
 * Expects $bs_store: rows (Log[]), total, pages, paged, severities (level => name), notice.
 *
 * @package BlazingSun\Store
 */

defined( 'ABSPATH' ) || exit;
?>
<div class="wrap bs-admin-page">
	<div class="bs-admin-header">
		<h1><?php esc_html_e( 'Logs', 'bs-store' ); ?></h1>
		<?php if ( $bs_store['total'] > 0 ) : ?>
			<div class="bs-admin-header__actions">
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
					<input type="hidden" name="action" value="bs_store_logs_clear">
					<?php wp_nonce_field( 'bs_store_logs_clear' ); ?>
					<button type="submit" class="button" data-bs-store-confirm="<?php esc_attr_e( 'Delete every log entry?', 'bs-store' ); ?>"><?php esc_html_e( 'Delete all logs', 'bs-store' ); ?></button>
				</form>
			</div>
		<?php endif; ?>
	</div>
	<hr class="wp-header-end">
	<?php if ( null !== $bs_store['notice'] ) : ?>
		<div class="bs-admin-notice bs-admin-notice--<?php echo esc_attr( $bs_store['notice']['type'] ); ?>" role="status"><?php echo esc_html( $bs_store['notice']['text'] ); ?></div>
	<?php endif; ?>

	<p class="description">
		<?php
		/* translators: %d: number of log entries. */
		echo esc_html( sprintf( _n( '%d entry, newest first.', '%d entries, newest first.', $bs_store['total'], 'bs-store' ), $bs_store['total'] ) );
		?>
		<a href="<?php echo esc_url( add_query_arg( 'page', 'bs-store-advanced-settings', admin_url( 'admin.php' ) ) ); ?>"><?php esc_html_e( 'Choose which entries are e-mailed to you', 'bs-store' ); ?></a>
	</p>

	<table class="wp-list-table widefat striped">
		<thead>
			<tr>
				<th scope="col"><?php esc_html_e( 'ID', 'bs-store' ); ?></th>
				<th scope="col"><?php esc_html_e( 'Severity', 'bs-store' ); ?></th>
				<th scope="col"><?php esc_html_e( 'Message', 'bs-store' ); ?></th>
				<th scope="col"><?php esc_html_e( 'Concerns', 'bs-store' ); ?></th>
				<th scope="col"><?php esc_html_e( 'Error code', 'bs-store' ); ?></th>
				<th scope="col"><?php esc_html_e( 'User', 'bs-store' ); ?></th>
				<th scope="col"><?php esc_html_e( 'Date', 'bs-store' ); ?></th>
			</tr>
		</thead>
		<tbody>
			<?php if ( array() === $bs_store['rows'] ) : ?>
				<tr><td colspan="7"><?php esc_html_e( 'Nothing here yet.', 'bs-store' ); ?></td></tr>
			<?php endif; ?>
			<?php foreach ( $bs_store['rows'] as $bs_store_row ) : ?>
				<?php $bs_store_user = (int) $bs_store_row->get( 'id_employee' ) > 0 ? get_userdata( (int) $bs_store_row->get( 'id_employee' ) ) : false; ?>
				<tr>
					<td><?php echo esc_html( (string) $bs_store_row->id() ); ?></td>
					<td><?php echo esc_html( $bs_store['severities'][ (int) $bs_store_row->get( 'severity' ) ] ?? (string) $bs_store_row->get( 'severity' ) ); ?></td>
					<td><?php echo esc_html( (string) $bs_store_row->get( 'message' ) ); ?></td>
					<td><?php echo esc_html( trim( $bs_store_row->get( 'object_type' ) . ' ' . ( $bs_store_row->get( 'object_id' ) ? $bs_store_row->get( 'object_id' ) : '' ) ) ); ?></td>
					<td><?php echo esc_html( $bs_store_row->get( 'error_code' ) ? (string) $bs_store_row->get( 'error_code' ) : '' ); ?></td>
					<td><?php echo esc_html( false !== $bs_store_user ? $bs_store_user->display_name : '—' ); ?></td>
					<td><?php echo esc_html( (string) $bs_store_row->get( 'date_add' ) ); ?></td>
				</tr>
			<?php endforeach; ?>
		</tbody>
	</table>

	<?php if ( $bs_store['pages'] > 1 ) : ?>
		<div class="tablenav bottom">
			<div class="tablenav-pages">
				<?php
				echo wp_kses_post(
					(string) paginate_links(
						array(
							'base'    => add_query_arg( 'paged', '%#%' ),
							'format'  => '',
							'current' => $bs_store['paged'],
							'total'   => $bs_store['pages'],
						)
					)
				);
				?>
			</div>
		</div>
	<?php endif; ?>
</div>
