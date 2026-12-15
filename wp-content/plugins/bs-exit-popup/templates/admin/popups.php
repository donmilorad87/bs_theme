<?php
/**
 * BS Exit Popup page, Popups tab (required by page.php): every popup, with links to add, edit, preview and delete.
 *
 * Expects $bs_exit_popup: popups (WP_Post[], drafts included), settings.
 *
 * @package BlazingSun\ExitPopup
 */

use BlazingSun\ExitPopup\Controller\SettingsController;
use BlazingSun\ExitPopup\Service\PopupService;

defined( 'ABSPATH' ) || exit;
?>
<div class="bs-admin-section">
	<h2><?php esc_html_e( 'Exit popups', 'bs-exit-popup' ); ?></h2>
	<p class="description"><?php esc_html_e( 'A popup is built in the block editor, like a page. It opens when a visitor moves the mouse out of the page towards the tabs or the address bar; on phones, when they scroll back up after reading. Choose the popup every page shows on the Settings tab.', 'bs-exit-popup' ); ?></p>
	<p><a class="button button-primary" href="<?php echo esc_url( admin_url( 'post-new.php?post_type=' . PopupService::POST_TYPE ) ); ?>"><?php esc_html_e( 'Add popup', 'bs-exit-popup' ); ?></a></p>

	<?php if ( array() === $bs_exit_popup['popups'] ) : ?>
		<p><?php esc_html_e( 'No popups yet.', 'bs-exit-popup' ); ?></p>
	<?php else : ?>
		<div class="bs-admin-table-wrap">
			<table class="bs-admin-table">
				<thead>
					<tr>
						<th scope="col"><?php esc_html_e( 'Popup', 'bs-exit-popup' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Status', 'bs-exit-popup' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Actions', 'bs-exit-popup' ); ?></th>
					</tr>
				</thead>
				<tbody>
					<?php foreach ( $bs_exit_popup['popups'] as $bs_exit_popup_post ) : ?>
						<?php
						$bs_exit_popup_id    = (int) $bs_exit_popup_post->ID;
						$bs_exit_popup_title = '' === $bs_exit_popup_post->post_title ? __( '(no title)', 'bs-exit-popup' ) : $bs_exit_popup_post->post_title;
						?>
						<tr>
							<th scope="row"><a href="<?php echo esc_url( (string) get_edit_post_link( $bs_exit_popup_id ) ); ?>"><?php echo esc_html( $bs_exit_popup_title ); ?></a></th>
							<td>
								<?php
								if ( 'publish' !== $bs_exit_popup_post->post_status ) {
									esc_html_e( 'Not published', 'bs-exit-popup' );
								} elseif ( $bs_exit_popup['settings']['default_popup'] === $bs_exit_popup_id ) {
									esc_html_e( 'Published — the default popup', 'bs-exit-popup' );
								} else {
									esc_html_e( 'Published', 'bs-exit-popup' );
								}
								?>
							</td>
							<td>
								<a href="<?php echo esc_url( (string) get_edit_post_link( $bs_exit_popup_id ) ); ?>"><?php esc_html_e( 'Edit', 'bs-exit-popup' ); ?></a>
								· <a href="<?php echo esc_url( add_query_arg( SettingsController::PREVIEW_ARG, $bs_exit_popup_id, home_url( '/' ) ) ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Preview', 'bs-exit-popup' ); ?></a>
								<?php /* translators: %s: popup title. */ ?>
								· <a href="<?php echo esc_url( (string) get_delete_post_link( $bs_exit_popup_id ) ); ?>" aria-label="<?php echo esc_attr( sprintf( __( 'Move %s to the trash', 'bs-exit-popup' ), $bs_exit_popup_title ) ); ?>"><?php esc_html_e( 'Trash', 'bs-exit-popup' ); ?></a>
							</td>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>
		</div>
	<?php endif; ?>
</div>
