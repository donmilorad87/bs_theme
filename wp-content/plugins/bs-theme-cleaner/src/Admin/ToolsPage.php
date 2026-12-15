<?php
/**
 * Blazing Sun Theme → Add-ons → BS Theme Cleanup admin page (under Tools without the theme).
 *
 * @package BlazingSun\Cleaner
 */

declare(strict_types=1);

namespace BlazingSun\Cleaner\Admin;

use BlazingSun\Cleaner\CleanupCoordinator;
use BlazingSun\Cleaner\CleanupResult;

final class ToolsPage {

	private const MENU_SLUG = 'bs-theme-cleaner';

	private const NONCE_ACTION = 'bs_theme_cleaner_nonce';

	private const CAPABILITY = 'manage_options';

	public function __construct(
		private readonly CleanupCoordinator $coordinator,
	) {}

	public function register(): void {
		// Priority 20: after the Blazing Sun theme has added its menu.
		add_action( 'admin_menu', array( $this, 'register_menu' ), 20 );
	}

	public function register_menu(): void {
		// In the Blazing Sun Theme menu (listed under Add-ons); under Tools when the Blazing Sun theme is not active.
		$parent = isset( $GLOBALS['admin_page_hooks']['blazing-sun-settings'] ) ? 'blazing-sun-settings' : 'tools.php';
		add_submenu_page(
			$parent,
			__( 'BS Theme Cleanup', 'blazing-sun' ),
			__( 'BS Theme Cleanup', 'blazing-sun' ),
			self::CAPABILITY,
			self::MENU_SLUG,
			array( $this, 'render' )
		);
	}

	public function render(): void {
		if ( ! current_user_can( self::CAPABILITY ) ) {
			return;
		}

		$result = $this->maybe_run_cleanup();

		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'BS Theme Cleanup', 'blazing-sun' ); ?></h1>
			<p>
				<?php esc_html_e( 'This will remove Blazing Sun database tables and stored theme traces (options, theme mods, contact CPT data, imported media).', 'blazing-sun' ); ?>
			</p>
			<form method="post">
				<?php wp_nonce_field( self::NONCE_ACTION ); ?>
				<p>
					<button type="submit" class="button button-primary" name="bs_theme_cleaner_run" value="1">
						<?php esc_html_e( 'Run Cleanup', 'blazing-sun' ); ?>
					</button>
				</p>
			</form>

			<?php if ( null !== $result ) : ?>
				<h2><?php esc_html_e( 'Cleanup Result', 'blazing-sun' ); ?></h2>
				<ul>
					<li>
					<?php
						/* translators: %d: number of media items removed. */
						printf( esc_html__( 'Removed media: %d', 'blazing-sun' ), (int) $result->removed_media );
					?>
					</li>
					<li>
					<?php
						/* translators: %d: number of database tables dropped. */
						printf( esc_html__( 'Dropped tables: %d', 'blazing-sun' ), (int) $result->dropped_tables );
					?>
					</li>
					<li>
					<?php
						/* translators: %d: number of options/theme-mod rows deleted. */
						printf( esc_html__( 'Removed options: %d', 'blazing-sun' ), (int) $result->removed_options );
					?>
					</li>
					<li>
					<?php
						/* translators: %d: number of CPT posts deleted. */
						printf( esc_html__( 'Removed posts: %d', 'blazing-sun' ), (int) $result->removed_posts );
					?>
					</li>
				</ul>
			<?php endif; ?>
		</div>
		<?php
	}

	private function maybe_run_cleanup(): ?CleanupResult {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce verified by check_admin_referer() below before any side-effect.
		if ( ! isset( $_POST['bs_theme_cleaner_run'] ) ) {
			return null;
		}
		check_admin_referer( self::NONCE_ACTION );
		return $this->coordinator->run();
	}
}
