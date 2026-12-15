<?php
/**
 * Preferences → Regenerate and check images.
 *
 * Expects $bs_store: slug, state (run or null), types (id => name), problems (null = not checked), formats, notice.
 *
 * @package BlazingSun\Store
 */

use BlazingSun\Store\Admin\SwitchField;
use BlazingSun\Store\Admin\Ui\Badge;
use BlazingSun\Store\Admin\Ui\EmptyState;
use BlazingSun\Store\Admin\Ui\Toolbar;
use BlazingSun\Store\Service\Images\Regeneration;

defined( 'ABSPATH' ) || exit;

$bs_store_entities = array(
	'all'           => __( 'All images', 'bs-store' ),
	'products'      => __( 'Product images', 'bs-store' ),
	'categories'    => __( 'Category images', 'bs-store' ),
	'manufacturers' => __( 'Brand logos', 'bs-store' ),
	'suppliers'     => __( 'Supplier logos', 'bs-store' ),
	'stores'        => __( 'Store pictures', 'bs-store' ),
);
$bs_store_problems = array(
	'deleted' => __( 'Deleted from the media library', 'bs-store' ),
	'missing' => __( 'File missing on the server', 'bs-store' ),
	'format'  => __( 'This server cannot resize this format', 'bs-store' ),
	'sizes'   => __( 'Store sizes not made yet', 'bs-store' ),
);
$bs_store_state    = $bs_store['state'];
$bs_store_running  = null !== $bs_store_state && empty( $bs_store_state['finished'] );
$bs_store_page_url = add_query_arg( 'page', $bs_store['slug'], admin_url( 'admin.php' ) );
$bs_store_notice   = $bs_store['notice'];
// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- only picks one of the fixed messages.
$bs_store_code = isset( $_GET['bs_store_notice'] ) ? sanitize_key( wp_unslash( $_GET['bs_store_notice'] ) ) : '';
if ( 'regenerated' === $bs_store_code ) {
	$bs_store_notice = array(
		'type' => 'success',
		'text' => __( 'Thumbnails regenerated.', 'bs-store' ),
	);
}
?>
<div class="wrap bs-admin-page">
	<div class="bs-admin-header">
		<h1><?php esc_html_e( 'Regenerate and check images', 'bs-store' ); ?></h1>
		<div class="bs-admin-header__actions">
			<?php echo Toolbar::button( __( 'Image settings', 'bs-store' ), add_query_arg( 'page', 'bs-store-image-settings', admin_url( 'admin.php' ) ), 'admin-settings' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in Toolbar. ?>
			<?php echo Toolbar::button( __( 'Image types', 'bs-store' ), add_query_arg( 'page', 'bs-store-image-types', admin_url( 'admin.php' ) ), 'format-image' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in Toolbar. ?>
		</div>
	</div>
	<hr class="wp-header-end">
	<?php if ( null !== $bs_store_notice && 'running' !== $bs_store_code ) : ?>
		<div class="bs-admin-notice bs-admin-notice--<?php echo esc_attr( $bs_store_notice['type'] ); ?>" role="status"><?php echo esc_html( $bs_store_notice['text'] ); ?></div>
	<?php endif; ?>

	<div class="bs-admin-section">
		<h2><?php esc_html_e( 'Regenerate thumbnails', 'bs-store' ); ?></h2>
		<p><?php esc_html_e( 'Makes the store sizes of the images again, after you changed an image type, the format or the quality. It works in short steps, so it also finishes on small hosting plans; you can leave the page and continue later.', 'bs-store' ); ?></p>
		<?php if ( null !== $bs_store_state ) : ?>
			<?php $bs_store_total = max( 1, (int) $bs_store_state['total'] ); ?>
			<p>
				<progress max="<?php echo esc_attr( (string) $bs_store_total ); ?>" value="<?php echo esc_attr( (string) min( $bs_store_total, (int) $bs_store_state['done'] ) ); ?>" aria-labelledby="bs-store-images-progress"></progress>
				<span id="bs-store-images-progress" role="status">
					<?php
					/* translators: 1: images done, 2: images in all. */
					echo esc_html( sprintf( __( '%1$d of %2$d images', 'bs-store' ), (int) $bs_store_state['done'], (int) $bs_store_state['total'] ) );
					?>
				</span>
			</p>
			<?php if ( array() !== $bs_store_state['errors'] ) : ?>
				<div class="bs-admin-notice bs-admin-notice--warning">
					<p><?php esc_html_e( 'These images could not be made:', 'bs-store' ); ?></p>
					<ul>
						<?php foreach ( $bs_store_state['errors'] as $bs_store_error ) : ?>
							<li><?php echo esc_html( $bs_store_entities[ $bs_store_error[0] ] . ' #' . $bs_store_error[1] . ' (' . __( 'media', 'bs-store' ) . ' ' . $bs_store_error[2] . '): ' . $bs_store_error[3] ); ?></li>
						<?php endforeach; ?>
					</ul>
				</div>
			<?php endif; ?>
			<div class="bs-store-inline-forms">
				<?php if ( $bs_store_running ) : ?>
					<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>"<?php echo 'running' === $bs_store_code ? ' data-bs-store-continue' : ''; ?>>
						<input type="hidden" name="action" value="bs_store_images_step">
						<?php wp_nonce_field( $bs_store['slug'] ); ?>
						<button type="submit" class="button button-primary"><?php esc_html_e( 'Continue', 'bs-store' ); ?></button>
					</form>
				<?php endif; ?>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
					<input type="hidden" name="action" value="bs_store_images_stop">
					<?php wp_nonce_field( $bs_store['slug'] ); ?>
					<button type="submit" class="button"><?php echo esc_html( $bs_store_running ? __( 'Stop', 'bs-store' ) : __( 'Clear', 'bs-store' ) ); ?></button>
				</form>
			</div>
		<?php endif; ?>
		<?php if ( ! $bs_store_running ) : ?>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="bs_store_images_regenerate">
				<?php wp_nonce_field( $bs_store['slug'] ); ?>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><label for="bs-store-images-entity"><?php esc_html_e( 'Images', 'bs-store' ); ?></label></th>
						<td><select id="bs-store-images-entity" name="entity">
							<?php foreach ( $bs_store_entities as $bs_store_key => $bs_store_label ) : ?>
								<option value="<?php echo esc_attr( $bs_store_key ); ?>"><?php echo esc_html( $bs_store_label ); ?></option>
							<?php endforeach; ?>
						</select></td>
					</tr>
					<tr>
						<th scope="row"><label for="bs-store-images-type"><?php esc_html_e( 'Image type', 'bs-store' ); ?></label></th>
						<td><select id="bs-store-images-type" name="type">
							<option value="0"><?php esc_html_e( 'All types', 'bs-store' ); ?></option>
							<?php foreach ( $bs_store['types'] as $bs_store_id => $bs_store_name ) : ?>
								<option value="<?php echo esc_attr( (string) $bs_store_id ); ?>"><?php echo esc_html( $bs_store_name ); ?></option>
							<?php endforeach; ?>
						</select></td>
					</tr>
					<tr>
						<th scope="row"><label for="bs-store-images-erase"><?php esc_html_e( 'Erase previous images', 'bs-store' ); ?></label></th>
						<td>
							<?php echo SwitchField::html( 'bs-store-images-erase', 'erase', false, 'bs-store-images-erase-help' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in SwitchField. ?>
							<p class="description" id="bs-store-images-erase-help"><?php esc_html_e( 'Deletes the store sizes first and makes them again (needed after changing the format or quality). Off: only missing sizes are made. Originals are never touched.', 'bs-store' ); ?></p>
						</td>
					</tr>
				</table>
				<p><button type="submit" class="button button-primary"><?php esc_html_e( 'Regenerate thumbnails', 'bs-store' ); ?></button></p>
			</form>
		<?php endif; ?>
	</div>

	<div class="bs-admin-section">
		<h2>
			<?php esc_html_e( 'Check images', 'bs-store' ); ?>
			<?php echo null === $bs_store['problems'] ? '' : Badge::count( count( $bs_store['problems'] ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in Badge. ?>
		</h2>
		<p><?php esc_html_e( 'Lists store images that were deleted, whose file is missing on the server, whose format this server cannot resize, or whose store sizes are not made yet. Visitors see a neutral picture instead of a missing image.', 'bs-store' ); ?></p>
		<p>
			<?php
			/* translators: %s: list of image formats, e.g. "JPEG, PNG, WebP". */
			echo esc_html( sprintf( __( 'This server can write: %s.', 'bs-store' ), implode( ', ', $bs_store['formats'] ) ) );
			?>
		</p>
		<p><a class="button" href="<?php echo esc_url( add_query_arg( 'check', '1', $bs_store_page_url ) ); ?>"><?php esc_html_e( 'Check now', 'bs-store' ); ?></a></p>
		<?php if ( null !== $bs_store['problems'] ) : ?>
			<?php if ( array() === $bs_store['problems'] ) : ?>
				<?php echo EmptyState::html( __( 'Every store image is in order.', 'bs-store' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in EmptyState. ?>
			<?php else : ?>
				<div class="bs-store-scroll">
					<table class="widefat striped">
						<thead><tr>
							<th scope="col"><?php esc_html_e( 'Used by', 'bs-store' ); ?></th>
							<th scope="col"><?php esc_html_e( 'File', 'bs-store' ); ?></th>
							<th scope="col"><?php esc_html_e( 'Problem', 'bs-store' ); ?></th>
						</tr></thead>
						<tbody>
							<?php foreach ( $bs_store['problems'] as $bs_store_problem ) : ?>
								<tr>
									<td><a href="
									<?php
									echo esc_url(
										add_query_arg(
											array(
												'page'   => $bs_store_problem['edit'],
												'action' => 'edit',
												'id'     => $bs_store_problem['id'],
											),
											admin_url( 'admin.php' )
										)
									);
									?>
									"><?php echo esc_html( $bs_store_entities[ $bs_store_problem['entity'] ] . ' #' . $bs_store_problem['id'] ); ?></a></td>
									<td><?php echo esc_html( '' !== $bs_store_problem['file'] ? $bs_store_problem['file'] : '#' . $bs_store_problem['attachment'] ); ?></td>
									<td><?php echo esc_html( $bs_store_problems[ $bs_store_problem['problem'] ] ); ?></td>
								</tr>
							<?php endforeach; ?>
						</tbody>
					</table>
				</div>
			<?php endif; ?>
		<?php endif; ?>
	</div>
</div>
