<?php
/**
 * Abandoned carts → list.
 *
 * Expects $bs_store_recovery: rows, total, pages, paged, filters, statuses, steps, view (fn), notice.
 *
 * @package BlazingSun\StoreRecovery
 */

use BlazingSun\Store\Admin\Ui\Badge;
use BlazingSun\Store\Admin\Ui\EmptyState;

defined( 'ABSPATH' ) || exit;

$bs_store_recovery_f = $bs_store_recovery['filters'];
?>
<div class="wrap bs-admin-page bs-store-notify">
	<div class="bs-admin-header">
		<h1><?php esc_html_e( 'Abandoned carts', 'bs-store-recovery' ); ?></h1>
	</div>
	<hr class="wp-header-end">
	<?php if ( null !== $bs_store_recovery['notice'] ) : ?>
		<div class="bs-admin-notice bs-admin-notice--<?php echo esc_attr( $bs_store_recovery['notice']['type'] ); ?>" role="status"><?php echo esc_html( $bs_store_recovery['notice']['text'] ); ?></div>
	<?php endif; ?>

	<div class="bs-admin-section">
		<h2 class="bs-store-list__title"><?php esc_html_e( 'Carts', 'bs-store-recovery' ); ?> <?php echo Badge::count( $bs_store_recovery['total'] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in Badge. ?></h2>
		<form method="get" class="bs-store-notify__filters">
			<input type="hidden" name="page" value="bs-store-recovery-carts">
			<label><span><?php esc_html_e( 'Status', 'bs-store-recovery' ); ?></span>
				<select name="status">
					<option value=""><?php esc_html_e( 'All', 'bs-store-recovery' ); ?></option>
					<?php foreach ( $bs_store_recovery['statuses'] as $bs_store_recovery_k => $bs_store_recovery_s ) : ?>
						<option value="<?php echo esc_attr( $bs_store_recovery_k ); ?>" <?php selected( $bs_store_recovery_f['status'], $bs_store_recovery_k ); ?>><?php echo esc_html( $bs_store_recovery_s[0] ); ?></option>
					<?php endforeach; ?>
				</select>
			</label>
			<label><span><?php esc_html_e( 'Kind', 'bs-store-recovery' ); ?></span>
				<select name="kind">
					<option value=""><?php esc_html_e( 'All', 'bs-store-recovery' ); ?></option>
					<option value="cart" <?php selected( $bs_store_recovery_f['kind'], 'cart' ); ?>><?php esc_html_e( 'Abandoned cart', 'bs-store-recovery' ); ?></option>
					<option value="checkout" <?php selected( $bs_store_recovery_f['kind'], 'checkout' ); ?>><?php esc_html_e( 'Abandoned checkout', 'bs-store-recovery' ); ?></option>
				</select>
			</label>
			<label><span><?php esc_html_e( 'Email or phone', 'bs-store-recovery' ); ?></span> <input type="search" name="contact" value="<?php echo esc_attr( $bs_store_recovery_f['contact'] ); ?>"></label>
			<label><span><?php esc_html_e( 'From', 'bs-store-recovery' ); ?></span> <input type="date" name="from" value="<?php echo esc_attr( $bs_store_recovery_f['from'] ); ?>"></label>
			<label><span><?php esc_html_e( 'To', 'bs-store-recovery' ); ?></span> <input type="date" name="to" value="<?php echo esc_attr( $bs_store_recovery_f['to'] ); ?>"></label>
			<button type="submit" class="button"><?php esc_html_e( 'Filter', 'bs-store-recovery' ); ?></button>
		</form>

		<?php if ( array() === $bs_store_recovery['rows'] ) : ?>
			<?php echo EmptyState::html( __( 'No carts here yet. Carts appear as soon as visitors add products.', 'bs-store-recovery' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in EmptyState. ?>
		<?php else : ?>
			<div class="bs-store-notify__scroll">
				<table class="wp-list-table widefat striped">
					<thead>
						<tr>
							<th scope="col"><?php esc_html_e( 'Last activity (UTC)', 'bs-store-recovery' ); ?></th>
							<th scope="col"><?php esc_html_e( 'Contact', 'bs-store-recovery' ); ?></th>
							<th scope="col"><?php esc_html_e( 'Products', 'bs-store-recovery' ); ?></th>
							<th scope="col"><?php esc_html_e( 'Value', 'bs-store-recovery' ); ?></th>
							<th scope="col"><?php esc_html_e( 'Furthest step', 'bs-store-recovery' ); ?></th>
							<th scope="col"><?php esc_html_e( 'Reminders', 'bs-store-recovery' ); ?></th>
							<th scope="col"><?php esc_html_e( 'Status', 'bs-store-recovery' ); ?></th>
						</tr>
					</thead>
					<tbody>
						<?php foreach ( $bs_store_recovery['rows'] as $bs_store_recovery_row ) : ?>
							<?php
							$bs_store_recovery_st      = $bs_store_recovery['statuses'][ $bs_store_recovery_row['status'] ] ?? array( $bs_store_recovery_row['status'], '' );
							$bs_store_recovery_contact = trim( $bs_store_recovery_row['email'] . ' ' . $bs_store_recovery_row['phone'] );
							?>
							<tr>
								<td><a href="<?php echo esc_url( ( $bs_store_recovery['view'] )( (int) $bs_store_recovery_row['id_recovery_cart'] ) ); ?>"><?php echo esc_html( (string) $bs_store_recovery_row['date_activity'] ); ?></a></td>
								<td><?php echo esc_html( '' === $bs_store_recovery_contact ? __( 'No contact', 'bs-store-recovery' ) : $bs_store_recovery_contact ); ?></td>
								<td><?php echo esc_html( (string) $bs_store_recovery_row['products'] ); ?></td>
								<td><?php echo esc_html( (string) $bs_store_recovery_row['total_text'] ); ?></td>
								<td><?php echo esc_html( $bs_store_recovery['steps'][ $bs_store_recovery_row['step'] ] ?? (string) $bs_store_recovery_row['step'] ); ?></td>
								<td><?php echo esc_html( (string) $bs_store_recovery_row['reminders'] ); ?></td>
								<td><?php echo Badge::status( $bs_store_recovery_st[0], $bs_store_recovery_st[1] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in Badge. ?></td>
							</tr>
						<?php endforeach; ?>
					</tbody>
				</table>
			</div>
		<?php endif; ?>

		<?php if ( $bs_store_recovery['pages'] > 1 ) : ?>
			<div class="tablenav bottom">
				<div class="tablenav-pages">
					<?php
					echo wp_kses_post(
						(string) paginate_links(
							array(
								'base'    => add_query_arg( 'paged', '%#%' ),
								'format'  => '',
								'current' => $bs_store_recovery['paged'],
								'total'   => $bs_store_recovery['pages'],
							)
						)
					);
					?>
				</div>
			</div>
		<?php endif; ?>
	</div>
</div>
