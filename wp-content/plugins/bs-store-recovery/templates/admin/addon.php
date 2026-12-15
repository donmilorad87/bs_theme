<?php
/**
 * Blazing Sun Theme → Add-ons → BS Abandoned Carts: the on/off switch and the cron explanation.
 *
 * Expects $bs_store_recovery: enabled, store_enabled, store_url, dashboard_url, last_run, next_run, cron_off, saved.
 *
 * @package BlazingSun\StoreRecovery
 */

use BlazingSun\StoreRecovery\Controller\AddonController;

defined( 'ABSPATH' ) || exit;

$bs_store_recovery_late = $bs_store_recovery['enabled'] && ( 0 === $bs_store_recovery['last_run'] || $bs_store_recovery['last_run'] < time() - HOUR_IN_SECONDS );
?>
<div class="wrap bs-admin-page">
	<div class="bs-admin-header">
		<h1><?php esc_html_e( 'BS Abandoned Carts', 'bs-store-recovery' ); ?></h1>
	</div>
	<hr class="wp-header-end">
	<?php if ( $bs_store_recovery['saved'] ) : ?>
		<div class="bs-admin-notice bs-admin-notice--success" role="status"><?php esc_html_e( 'Saved.', 'bs-store-recovery' ); ?></div>
	<?php endif; ?>
	<?php if ( ! $bs_store_recovery['store_enabled'] ) : ?>
		<div class="bs-admin-notice bs-admin-notice--error" role="status">
			<?php esc_html_e( 'Abandoned-cart reminders work inside the store. Switch the store on first:', 'bs-store-recovery' ); ?>
			<a href="<?php echo esc_url( $bs_store_recovery['store_url'] ); ?>"><?php esc_html_e( 'BS Store', 'bs-store-recovery' ); ?></a>
		</div>
	<?php endif; ?>

	<div class="bs-admin-section">
		<h2><?php esc_html_e( 'Abandoned carts', 'bs-store-recovery' ); ?></h2>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<input type="hidden" name="action" value="bs_store_recovery_enable">
			<?php wp_nonce_field( AddonController::PAGE ); ?>
			<p>
				<span class="bs-store-switch-row"><?php echo \BlazingSun\Store\Admin\SwitchField::html( 'bs-store-recovery-enabled', 'enabled', (bool) $bs_store_recovery['enabled'] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in SwitchField. ?><label for="bs-store-recovery-enabled"><?php esc_html_e( 'Follow abandoned carts and send reminders', 'bs-store-recovery' ); ?></label></span>
			</p>
			<p class="description"><?php esc_html_e( 'Adds an "Abandoned carts" menu to the store: who left products in a cart or stopped at checkout, reminders by email, SMS or push (with a voucher if you want), and the orders they brought back. Switching it off stops the reminders; no data is deleted.', 'bs-store-recovery' ); ?></p>
			<p><button type="submit" class="button button-primary"><?php esc_html_e( 'Save', 'bs-store-recovery' ); ?></button></p>
		</form>
		<?php if ( $bs_store_recovery['enabled'] && $bs_store_recovery['store_enabled'] ) : ?>
			<p><a class="button" href="<?php echo esc_url( $bs_store_recovery['dashboard_url'] ); ?>"><?php esc_html_e( 'Open the abandoned carts', 'bs-store-recovery' ); ?></a></p>
		<?php endif; ?>
	</div>

	<div class="bs-admin-section">
		<h2><?php esc_html_e( 'When reminders go out', 'bs-store-recovery' ); ?></h2>
		<?php if ( $bs_store_recovery_late ) : ?>
			<div class="bs-admin-notice bs-admin-notice--error" role="status"><?php esc_html_e( 'The check has not run in the last hour. WordPress\' own cron only runs when someone visits the site; on a quiet site, or with DISABLE_WP_CRON set, add a real cron job as described below.', 'bs-store-recovery' ); ?></div>
		<?php endif; ?>
		<p>
			<?php
			echo esc_html(
				0 === $bs_store_recovery['last_run']
					? __( 'Last check: never.', 'bs-store-recovery' )
					/* translators: 1: date and time, 2: how long ago. */
					: sprintf( __( 'Last check: %1$s (%2$s ago).', 'bs-store-recovery' ), wp_date( 'Y-m-d H:i', $bs_store_recovery['last_run'] ), human_time_diff( $bs_store_recovery['last_run'] ) )
			);
			?>
			<?php if ( $bs_store_recovery['next_run'] > 0 ) : ?>
				<?php
				/* translators: %s: date and time. */
				echo esc_html( sprintf( __( 'Next check: %s.', 'bs-store-recovery' ), wp_date( 'Y-m-d H:i', $bs_store_recovery['next_run'] ) ) );
				?>
			<?php endif; ?>
		</p>
		<p><?php esc_html_e( 'Shared hosting: nothing to do. The check runs every five minutes through WordPress\' cron, which starts when someone opens a page; each run handles a small batch and never runs twice at once.', 'bs-store-recovery' ); ?></p>
		<p><?php esc_html_e( 'VPS or a busy site: let the server start it on time instead. Add DISABLE_WP_CRON to wp-config.php and one of these to the system crontab (crontab -e):', 'bs-store-recovery' ); ?></p>
		<pre class="bs-store-notify__code"><code>define( 'DISABLE_WP_CRON', true );
*/5 * * * * cd /path/to/wordpress &amp;&amp; wp cron event run --due-now --quiet
*/5 * * * * curl -s <?php echo esc_html( site_url( 'wp-cron.php?doing_wp_cron' ) ); ?> &gt; /dev/null</code></pre>
		<?php if ( $bs_store_recovery['cron_off'] ) : ?>
			<p><strong><?php esc_html_e( 'DISABLE_WP_CRON is set on this site: a system cron job must run the check.', 'bs-store-recovery' ); ?></strong></p>
		<?php endif; ?>
	</div>
</div>
