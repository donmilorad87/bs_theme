<?php
/**
 * Blazing Sun Theme → Add-ons → BS Media Cleanup.
 *
 * Expects $bs_media_cleanup: scan (CleanupService::last_scan()), shown (ID → bytes), bytes, kept, storage (mode, detail), notice.
 *
 * @package BlazingSun\MediaCleanup
 */

use BlazingSun\MediaCleanup\Controller\AdminController;
use BlazingSun\MediaCleanup\Service\CleanupService;

defined( 'ABSPATH' ) || exit;

$bs_media_cleanup_scan   = $bs_media_cleanup['scan'];
$bs_media_cleanup_notice = $bs_media_cleanup['notice'];
$bs_media_cleanup_post   = admin_url( 'admin-post.php' );
?>
<div class="wrap bs-admin-page">
	<div class="bs-admin-header">
		<h1><?php esc_html_e( 'BS Media Cleanup', 'bs-media-cleanup' ); ?></h1>
	</div>
	<hr class="wp-header-end">

	<?php if ( 'scan' === $bs_media_cleanup_notice['done'] ) : ?>
		<div class="notice notice-success"><p><?php esc_html_e( 'Scan finished.', 'bs-media-cleanup' ); ?></p></div>
	<?php elseif ( 'error' === $bs_media_cleanup_notice['done'] ) : ?>
		<div class="notice notice-error"><p><?php esc_html_e( 'The site could not be read completely, so nothing was listed or deleted. The reason is in the PHP error log.', 'bs-media-cleanup' ); ?></p></div>
	<?php elseif ( 'unconfirmed' === $bs_media_cleanup_notice['done'] ) : ?>
		<div class="notice notice-warning"><p><?php esc_html_e( 'Nothing was deleted: tick the confirmation box first.', 'bs-media-cleanup' ); ?></p></div>
	<?php elseif ( 'keep' === $bs_media_cleanup_notice['done'] ) : ?>
		<?php /* translators: %d: number of files. */ ?>
		<div class="notice notice-success"><p><?php echo esc_html( sprintf( _n( '%d file is kept and will not be listed again.', '%d files are kept and will not be listed again.', $bs_media_cleanup_notice['kept'], 'bs-media-cleanup' ), $bs_media_cleanup_notice['kept'] ) ); ?></p></div>
	<?php elseif ( 'reset' === $bs_media_cleanup_notice['done'] ) : ?>
		<div class="notice notice-success"><p><?php esc_html_e( 'The keep list is empty. Scan again to see those files.', 'bs-media-cleanup' ); ?></p></div>
	<?php elseif ( 'delete' === $bs_media_cleanup_notice['done'] ) : ?>
		<div class="notice <?php echo $bs_media_cleanup_notice['failed'] + $bs_media_cleanup_notice['cdn_failed'] > 0 ? 'notice-warning' : 'notice-success'; ?>">
			<?php /* translators: %d: number of files. */ ?>
			<p><?php echo esc_html( sprintf( _n( '%d file deleted.', '%d files deleted.', $bs_media_cleanup_notice['deleted'], 'bs-media-cleanup' ), $bs_media_cleanup_notice['deleted'] ) ); ?></p>
			<?php if ( $bs_media_cleanup_notice['in_use'] > 0 ) : ?>
				<?php /* translators: %d: number of files. */ ?>
				<p><?php echo esc_html( sprintf( _n( '%d file is in use since the scan and was left alone.', '%d files are in use since the scan and were left alone.', $bs_media_cleanup_notice['in_use'], 'bs-media-cleanup' ), $bs_media_cleanup_notice['in_use'] ) ); ?></p>
			<?php endif; ?>
			<?php if ( $bs_media_cleanup_notice['failed'] > 0 ) : ?>
				<?php /* translators: %d: number of files. */ ?>
				<p><?php echo esc_html( sprintf( _n( '%d file could not be deleted.', '%d files could not be deleted.', $bs_media_cleanup_notice['failed'], 'bs-media-cleanup' ), $bs_media_cleanup_notice['failed'] ) ); ?></p>
			<?php endif; ?>
			<?php if ( $bs_media_cleanup_notice['cdn_failed'] > 0 ) : ?>
				<?php /* translators: %d: number of files. */ ?>
				<p><?php echo esc_html( sprintf( _n( '%d file was deleted here but is still in the CDN bucket; the details are in the PHP error log.', '%d files were deleted here but are still in the CDN bucket; the details are in the PHP error log.', $bs_media_cleanup_notice['cdn_failed'], 'bs-media-cleanup' ), $bs_media_cleanup_notice['cdn_failed'] ) ); ?></p>
			<?php endif; ?>
			<?php if ( $bs_media_cleanup_notice['left'] > 0 ) : ?>
				<?php /* translators: %d: number of files. */ ?>
				<p><?php echo esc_html( sprintf( _n( 'Time ran out: %d ticked file is still listed. Delete again to continue.', 'Time ran out: %d ticked files are still listed. Delete again to continue.', $bs_media_cleanup_notice['left'], 'bs-media-cleanup' ), $bs_media_cleanup_notice['left'] ) ); ?></p>
			<?php endif; ?>
		</div>
	<?php endif; ?>

	<div class="bs-admin-section">
		<h2><?php esc_html_e( 'Where your media is', 'bs-media-cleanup' ); ?></h2>
		<?php if ( CleanupService::STORAGE_PUSH === $bs_media_cleanup['storage']['mode'] ) : ?>
			<?php /* translators: %s: CDN provider and bucket, e.g. "r2 / media". */ ?>
			<p><?php echo esc_html( sprintf( __( 'On this server, with a copy in the CDN bucket %s. A deleted file is removed from both, and the bucket is checked afterwards.', 'bs-media-cleanup' ), $bs_media_cleanup['storage']['detail'] ) ); ?></p>
		<?php elseif ( CleanupService::STORAGE_PULL === $bs_media_cleanup['storage']['mode'] ) : ?>
			<p><?php esc_html_e( 'On this server. Your CDN fetches files from here and keeps its own copy for a while: a deleted file is removed from this server at once and disappears from the CDN when that copy expires.', 'bs-media-cleanup' ); ?></p>
		<?php else : ?>
			<p><?php esc_html_e( 'On this server only (no CDN bucket is set up). A deleted file is removed from this server.', 'bs-media-cleanup' ); ?></p>
		<?php endif; ?>
	</div>

	<div class="bs-admin-section">
		<h2><?php esc_html_e( 'Scan', 'bs-media-cleanup' ); ?></h2>
		<p class="description"><?php esc_html_e( 'Looks through all content, custom fields, theme settings, widgets, menus, and user and category data for every Media Library file, by its number and by its file name in any size. A file found nowhere is listed below. Files uploaded in the last 24 hours are never listed. Nothing is deleted by a scan.', 'bs-media-cleanup' ); ?></p>
		<?php if ( $bs_media_cleanup_scan['time'] > 0 ) : ?>
			<p>
				<?php
				echo esc_html(
					sprintf(
						/* translators: 1: date and time, 2: number of files checked, 3: number of unused files, 4: size, e.g. "12 MB". */
						__( 'Last scan: %1$s. Files checked: %2$d. Not used anywhere: %3$d (%4$s).', 'bs-media-cleanup' ),
						wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $bs_media_cleanup_scan['time'] ),
						$bs_media_cleanup_scan['checked'],
						$bs_media_cleanup_scan['found'],
						size_format( $bs_media_cleanup['bytes'] )
					)
				);
				?>
			</p>
		<?php endif; ?>
		<form method="post" action="<?php echo esc_url( $bs_media_cleanup_post ); ?>">
			<input type="hidden" name="action" value="<?php echo esc_attr( AdminController::ACTION_SCAN ); ?>">
			<?php wp_nonce_field( AdminController::ACTION_SCAN ); ?>
			<button type="submit" class="button button-primary"><?php esc_html_e( 'Scan now', 'bs-media-cleanup' ); ?></button>
		</form>
	</div>

	<?php if ( array() !== $bs_media_cleanup['shown'] ) : ?>
		<form method="post" action="<?php echo esc_url( $bs_media_cleanup_post ); ?>" class="bs-admin-section">
			<h2><?php esc_html_e( 'Files not used anywhere', 'bs-media-cleanup' ); ?></h2>
			<input type="hidden" name="action" value="<?php echo esc_attr( AdminController::ACTION_APPLY ); ?>">
			<?php wp_nonce_field( AdminController::ACTION_APPLY ); ?>
			<?php if ( count( $bs_media_cleanup_scan['unused'] ) > count( $bs_media_cleanup['shown'] ) ) : ?>
				<?php /* translators: 1: number of files shown, 2: number of files found. */ ?>
				<p><?php echo esc_html( sprintf( __( 'Showing the first %1$d of %2$d. The next ones appear when these are deleted or kept.', 'bs-media-cleanup' ), count( $bs_media_cleanup['shown'] ), count( $bs_media_cleanup_scan['unused'] ) ) ); ?></p>
			<?php endif; ?>
			<div class="bs-admin-table-wrap">
				<table class="bs-admin-table">
					<thead>
						<tr>
							<th scope="col"><input type="checkbox" id="bs-media-cleanup-all" aria-label="<?php esc_attr_e( 'Tick all files', 'bs-media-cleanup' ); ?>"></th>
							<th scope="col"><?php esc_html_e( 'Preview', 'bs-media-cleanup' ); ?></th>
							<th scope="col"><?php esc_html_e( 'File', 'bs-media-cleanup' ); ?></th>
							<th scope="col"><?php esc_html_e( 'Type', 'bs-media-cleanup' ); ?></th>
							<th scope="col" class="bs-admin-num"><?php esc_html_e( 'Size', 'bs-media-cleanup' ); ?></th>
							<th scope="col"><?php esc_html_e( 'Uploaded', 'bs-media-cleanup' ); ?></th>
						</tr>
					</thead>
					<tbody>
						<?php foreach ( $bs_media_cleanup['shown'] as $bs_media_cleanup_id => $bs_media_cleanup_bytes ) : ?>
							<?php $bs_media_cleanup_name = basename( (string) get_post_meta( $bs_media_cleanup_id, '_wp_attached_file', true ) ); ?>
							<tr>
								<?php /* translators: %s: file name. */ ?>
								<td><input type="checkbox" class="bs-media-cleanup-id" name="ids[]" value="<?php echo esc_attr( (string) $bs_media_cleanup_id ); ?>" aria-label="<?php echo esc_attr( sprintf( __( 'Tick %s', 'bs-media-cleanup' ), $bs_media_cleanup_name ) ); ?>"></td>
								<td><?php echo wp_get_attachment_image( $bs_media_cleanup_id, array( 48, 48 ), true, array( 'alt' => '' ) ); ?></td>
								<th scope="row">
									<a href="<?php echo esc_url( (string) get_edit_post_link( $bs_media_cleanup_id ) ); ?>"><?php echo esc_html( $bs_media_cleanup_name ); ?></a>
								</th>
								<td><?php echo esc_html( (string) get_post_mime_type( $bs_media_cleanup_id ) ); ?></td>
								<td class="bs-admin-num"><?php echo esc_html( $bs_media_cleanup_bytes > 0 ? (string) size_format( $bs_media_cleanup_bytes ) : '—' ); ?></td>
								<td><?php echo esc_html( (string) get_the_date( '', $bs_media_cleanup_id ) ); ?></td>
							</tr>
						<?php endforeach; ?>
					</tbody>
				</table>
			</div>
			<p>
				<label>
					<input type="checkbox" name="confirm" value="1" required>
					<?php esc_html_e( 'I have a backup and understand that deleted files cannot be brought back.', 'bs-media-cleanup' ); ?>
				</label>
			</p>
			<p>
				<button type="submit" name="delete" value="1" class="button button-primary"><?php esc_html_e( 'Delete ticked files for good', 'bs-media-cleanup' ); ?></button>
				<button type="submit" name="keep" value="1" class="button" formnovalidate><?php esc_html_e( 'Keep ticked files (do not list them again)', 'bs-media-cleanup' ); ?></button>
			</p>
			<p class="description"><?php esc_html_e( 'Before deleting, every ticked file is checked against the site once more; a file that is in use by then is left alone.', 'bs-media-cleanup' ); ?></p>
		</form>
	<?php elseif ( $bs_media_cleanup_scan['time'] > 0 ) : ?>
		<div class="bs-admin-section">
			<h2><?php esc_html_e( 'Files not used anywhere', 'bs-media-cleanup' ); ?></h2>
			<p><?php esc_html_e( 'None. Every file in the Media Library is used, kept, or too new to judge.', 'bs-media-cleanup' ); ?></p>
		</div>
	<?php endif; ?>

	<?php if ( $bs_media_cleanup['kept'] > 0 ) : ?>
		<form method="post" action="<?php echo esc_url( $bs_media_cleanup_post ); ?>" class="bs-admin-section">
			<h2><?php esc_html_e( 'Kept files', 'bs-media-cleanup' ); ?></h2>
			<input type="hidden" name="action" value="<?php echo esc_attr( AdminController::ACTION_RESET ); ?>">
			<?php wp_nonce_field( AdminController::ACTION_RESET ); ?>
			<?php /* translators: %d: number of files. */ ?>
			<p><?php echo esc_html( sprintf( _n( '%d file is on the keep list and is skipped by every scan.', '%d files are on the keep list and are skipped by every scan.', $bs_media_cleanup['kept'], 'bs-media-cleanup' ), $bs_media_cleanup['kept'] ) ); ?></p>
			<button type="submit" class="button"><?php esc_html_e( 'Empty the keep list', 'bs-media-cleanup' ); ?></button>
		</form>
	<?php endif; ?>
</div>
