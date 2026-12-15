<?php
/**
 * Abandoned carts → Dashboard.
 *
 * Expects $bs_store_recovery: days, stats (Repository::stats()), money (fn), rate, period (fn), carts, channels,
 * texts, steps, last_run.
 *
 * @package BlazingSun\StoreRecovery
 */

use BlazingSun\Store\Admin\Ui\EmptyState;
use BlazingSun\Store\Admin\Ui\Kpi;
use BlazingSun\Store\Admin\Ui\Toolbar;

defined( 'ABSPATH' ) || exit;

$bs_store_recovery_s     = $bs_store_recovery['stats'];
$bs_store_recovery_money = $bs_store_recovery['money'];
/* translators: %d: number of days. */
$bs_store_recovery_sub = sprintf( _n( 'Last %d day', 'Last %d days', $bs_store_recovery['days'], 'bs-store-recovery' ), $bs_store_recovery['days'] );
$bs_store_recovery_ch  = array(
	'email'   => __( 'Email', 'bs-store-recovery' ),
	'direct'  => __( 'Came back without a link', 'bs-store-recovery' ),
	'link'    => __( 'Link from wp-admin', 'bs-store-recovery' ),
	'webpush' => __( 'Web Push', 'bs-store-recovery' ),
);
?>
<div class="wrap bs-admin-page bs-store-notify">
	<div class="bs-admin-header">
		<h1><?php esc_html_e( 'Abandoned carts', 'bs-store-recovery' ); ?></h1>
		<div class="bs-admin-header__actions">
			<?php echo Toolbar::button( __( 'Last 7 days', 'bs-store-recovery' ), ( $bs_store_recovery['period'] )( 7 ), 'calendar-alt', 7 === $bs_store_recovery['days'] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in Toolbar. ?>
			<?php echo Toolbar::button( __( 'Last 30 days', 'bs-store-recovery' ), ( $bs_store_recovery['period'] )( 30 ), 'calendar-alt', 30 === $bs_store_recovery['days'] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in Toolbar. ?>
		</div>
	</div>
	<hr class="wp-header-end">

	<?php
	$bs_store_recovery_tiles = array(
		array(
			'label' => __( 'Abandoned', 'bs-store-recovery' ),
			'value' => $bs_store_recovery_money( $bs_store_recovery_s['abandoned_value'] ),
			/* translators: 1: number of carts, 2: period. */
			'sub'   => sprintf( __( '%1$d carts · %2$s', 'bs-store-recovery' ), $bs_store_recovery_s['abandoned'], $bs_store_recovery_sub ),
			'icon'  => 'cart',
			'tone'  => 'red',
		),
		array(
			'label' => __( 'Recovered', 'bs-store-recovery' ),
			'value' => $bs_store_recovery_money( $bs_store_recovery_s['revenue'] ),
			/* translators: 1: number of orders, 2: period. */
			'sub'   => sprintf( __( '%1$d orders · %2$s', 'bs-store-recovery' ), $bs_store_recovery_s['recovered'], $bs_store_recovery_sub ),
			'icon'  => 'money-alt',
			'tone'  => 'green',
		),
		array(
			'label' => __( 'Recovery rate', 'bs-store-recovery' ),
			'value' => number_format_i18n( $bs_store_recovery['rate'], 1 ) . '%',
			'sub'   => __( 'Recovered carts out of abandoned ones', 'bs-store-recovery' ),
			'icon'  => 'chart-line',
			'tone'  => 'blue',
		),
		array(
			'label' => __( 'Reminders sent', 'bs-store-recovery' ),
			'value' => number_format_i18n( $bs_store_recovery_s['reminders'] ),
			'sub'   => $bs_store_recovery_sub,
			'icon'  => 'email-alt',
			'tone'  => 'violet',
		),
	);
	echo Kpi::row( $bs_store_recovery_tiles ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in Kpi.
	?>

	<div class="bs-admin-section">
		<h2><?php esc_html_e( 'Recovered revenue by channel', 'bs-store-recovery' ); ?></h2>
		<?php if ( array() === $bs_store_recovery_s['channels'] ) : ?>
			<?php echo EmptyState::html( __( 'No recovered orders in this period yet.', 'bs-store-recovery' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in EmptyState. ?>
		<?php else : ?>
			<table class="wp-list-table widefat striped">
				<thead><tr><th scope="col"><?php esc_html_e( 'Channel of the clicked reminder', 'bs-store-recovery' ); ?></th><th scope="col"><?php esc_html_e( 'Revenue', 'bs-store-recovery' ); ?></th></tr></thead>
				<tbody>
					<?php foreach ( $bs_store_recovery_s['channels'] as $bs_store_recovery_c => $bs_store_recovery_v ) : ?>
						<tr><td><?php echo esc_html( $bs_store_recovery_ch[ $bs_store_recovery_c ] ?? ucfirst( (string) $bs_store_recovery_c ) ); ?></td><td><?php echo esc_html( $bs_store_recovery_money( (float) $bs_store_recovery_v ) ); ?></td></tr>
					<?php endforeach; ?>
				</tbody>
			</table>
		<?php endif; ?>
	</div>

	<div class="bs-admin-section">
		<h2><?php esc_html_e( 'Set up', 'bs-store-recovery' ); ?></h2>
		<p class="bs-store-notify__actions">
			<?php echo Toolbar::button( __( 'Abandoned carts', 'bs-store-recovery' ), $bs_store_recovery['carts'], 'list-view', true ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in Toolbar. ?>
			<?php echo Toolbar::button( __( 'Reminder steps', 'bs-store-recovery' ), $bs_store_recovery['steps'], 'clock' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in Toolbar. ?>
			<?php echo Toolbar::button( __( 'Message texts', 'bs-store-recovery' ), $bs_store_recovery['texts'], 'edit' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in Toolbar. ?>
			<?php echo Toolbar::button( __( 'Email, SMS and push channels', 'bs-store-recovery' ), $bs_store_recovery['channels'], 'megaphone' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in Toolbar. ?>
		</p>
		<p class="description">
			<?php
			echo esc_html(
				0 === $bs_store_recovery['last_run']
					? __( 'The reminder check has not run yet. It runs every five minutes with WordPress\' cron; see the add-on page if this stays empty.', 'bs-store-recovery' )
					/* translators: %s: how long ago, for example "3 mins". */
					: sprintf( __( 'Last check: %s ago.', 'bs-store-recovery' ), human_time_diff( $bs_store_recovery['last_run'] ) )
			);
			?>
		</p>
	</div>
</div>
