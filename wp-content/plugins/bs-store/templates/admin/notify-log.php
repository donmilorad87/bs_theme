<?php
/**
 * Notifications → Message log.
 *
 * Expects $bs_store: rows (LogRepository rows), total, pages, paged, filters, channels (id => name), statuses, colors, notice.
 *
 * @package BlazingSun\Store
 */

use BlazingSun\Store\Admin\Ui\Badge;
use BlazingSun\Store\Admin\Ui\EmptyState;

defined( 'ABSPATH' ) || exit;

$bs_store_reasons = array(
	'consent'        => __( 'no consent for this channel', 'bs-store' ),
	'no_address'     => __( 'no address for this channel', 'bs-store' ),
	'not_configured' => __( 'channel settings missing', 'bs-store' ),
	'no_channel'     => __( 'no channel switched on', 'bs-store' ),
);
?>
<div class="wrap bs-admin-page bs-store-notify">
	<div class="bs-admin-header">
		<h1><?php esc_html_e( 'Message log', 'bs-store' ); ?></h1>
	</div>
	<hr class="wp-header-end">
	<?php if ( null !== $bs_store['notice'] ) : ?>
		<div class="bs-admin-notice bs-admin-notice--<?php echo esc_attr( $bs_store['notice']['type'] ); ?>" role="status"><?php echo esc_html( $bs_store['notice']['text'] ); ?></div>
	<?php endif; ?>

	<div class="bs-admin-section">
		<h2 class="bs-store-list__title"><?php esc_html_e( 'Messages', 'bs-store' ); ?> <?php echo Badge::count( $bs_store['total'] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in Badge. ?></h2>
		<form method="get" class="bs-store-notify__filters">
			<input type="hidden" name="page" value="bs-store-notify-log">
			<label><span><?php esc_html_e( 'Channel', 'bs-store' ); ?></span>
				<select name="channel">
					<option value=""><?php esc_html_e( 'All', 'bs-store' ); ?></option>
					<?php foreach ( $bs_store['channels'] as $bs_store_id => $bs_store_name ) : ?>
						<option value="<?php echo esc_attr( $bs_store_id ); ?>" <?php selected( $bs_store['filters']['channel'], $bs_store_id ); ?>><?php echo esc_html( $bs_store_name ); ?></option>
					<?php endforeach; ?>
				</select>
			</label>
			<label><span><?php esc_html_e( 'Status', 'bs-store' ); ?></span>
				<select name="status">
					<option value=""><?php esc_html_e( 'All', 'bs-store' ); ?></option>
					<?php foreach ( $bs_store['statuses'] as $bs_store_id => $bs_store_name ) : ?>
						<option value="<?php echo esc_attr( $bs_store_id ); ?>" <?php selected( $bs_store['filters']['status'], $bs_store_id ); ?>><?php echo esc_html( $bs_store_name ); ?></option>
					<?php endforeach; ?>
				</select>
			</label>
			<label><span><?php esc_html_e( 'From', 'bs-store' ); ?></span> <input type="date" name="from" value="<?php echo esc_attr( $bs_store['filters']['from'] ); ?>"></label>
			<label><span><?php esc_html_e( 'To', 'bs-store' ); ?></span> <input type="date" name="to" value="<?php echo esc_attr( $bs_store['filters']['to'] ); ?>"></label>
			<button type="submit" class="button"><?php esc_html_e( 'Filter', 'bs-store' ); ?></button>
		</form>

		<?php if ( array() === $bs_store['rows'] ) : ?>
			<?php echo EmptyState::html( __( 'No messages yet. Test a channel on the Channels page to see the first one here.', 'bs-store' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in EmptyState. ?>
		<?php else : ?>
			<div class="bs-store-notify__scroll">
				<table class="wp-list-table widefat striped">
					<thead>
						<tr>
							<th scope="col"><?php esc_html_e( 'Date (UTC)', 'bs-store' ); ?></th>
							<th scope="col"><?php esc_html_e( 'Channel', 'bs-store' ); ?></th>
							<th scope="col"><?php esc_html_e( 'To', 'bs-store' ); ?></th>
							<th scope="col"><?php esc_html_e( 'Message', 'bs-store' ); ?></th>
							<th scope="col"><?php esc_html_e( 'Status', 'bs-store' ); ?></th>
							<th scope="col"><?php esc_html_e( 'Details', 'bs-store' ); ?></th>
							<th scope="col"><span class="screen-reader-text"><?php esc_html_e( 'Actions', 'bs-store' ); ?></span></th>
						</tr>
					</thead>
					<tbody>
						<?php foreach ( $bs_store['rows'] as $bs_store_row ) : ?>
							<?php $bs_store_status = (string) $bs_store_row['status']; ?>
							<tr>
								<td><?php echo esc_html( (string) $bs_store_row['date_add'] ); ?></td>
								<td><?php echo esc_html( $bs_store['channels'][ $bs_store_row['channel'] ] ?? (string) $bs_store_row['channel'] ); ?></td>
								<td><?php echo esc_html( (string) $bs_store_row['recipient'] ); ?></td>
								<td><code><?php echo esc_html( (string) $bs_store_row['template'] ); ?></code><?php echo '' === (string) $bs_store_row['object_type'] ? '' : '<br>' . esc_html( $bs_store_row['object_type'] . ' #' . $bs_store_row['object_id'] ); ?></td>
								<td><?php echo Badge::status( $bs_store['statuses'][ $bs_store_status ] ?? $bs_store_status, $bs_store['colors'][ $bs_store_status ] ?? '' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in Badge. ?></td>
								<td>
									<?php echo esc_html( $bs_store_reasons[ (string) $bs_store_row['error'] ] ?? (string) $bs_store_row['error'] ); ?>
									<?php if ( '' !== (string) $bs_store_row['provider_id'] ) : ?>
										<br><small><?php esc_html_e( 'Id:', 'bs-store' ); ?> <?php echo esc_html( (string) $bs_store_row['provider_id'] ); ?></small>
									<?php endif; ?>
									<?php if ( (int) $bs_store_row['attempts'] > 1 ) : ?>
										<br><small>
											<?php
											/* translators: %d: number of attempts. */
											echo esc_html( sprintf( __( '%d attempts', 'bs-store' ), (int) $bs_store_row['attempts'] ) );
											?>
										</small>
									<?php endif; ?>
								</td>
								<td>
									<?php if ( null !== $bs_store_row['payload'] ) : ?>
										<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
											<input type="hidden" name="action" value="bs_store_notify_resend">
											<input type="hidden" name="id" value="<?php echo esc_attr( (string) $bs_store_row['id'] ); ?>">
											<?php wp_nonce_field( 'bs_store_notify_resend' ); ?>
											<button type="submit" class="button button-small"><?php esc_html_e( 'Send again', 'bs-store' ); ?></button>
										</form>
									<?php endif; ?>
								</td>
							</tr>
						<?php endforeach; ?>
					</tbody>
				</table>
			</div>
		<?php endif; ?>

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
</div>
