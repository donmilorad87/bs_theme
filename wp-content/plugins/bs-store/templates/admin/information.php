<?php
/**
 * Configuration Information page.
 *
 * Expects $bs_store: versions (label => value), extensions (name => loaded), uploads (path, writable), tables (expected, found, missing).
 *
 * @package BlazingSun\Store
 */

defined( 'ABSPATH' ) || exit;

$bs_store_yes = '<span class="dashicons dashicons-yes-alt" aria-hidden="true"></span> ';
$bs_store_no  = '<span class="dashicons dashicons-warning" aria-hidden="true"></span> ';
?>
<div class="wrap bs-admin-page">
	<div class="bs-admin-header">
		<h1><?php esc_html_e( 'Configuration Information', 'bs-store' ); ?></h1>
	</div>
	<hr class="wp-header-end">

	<div class="bs-admin-section">
		<h2><?php esc_html_e( 'Versions and limits', 'bs-store' ); ?></h2>
		<table class="form-table" role="presentation">
			<?php foreach ( $bs_store['versions'] as $bs_store_label => $bs_store_value ) : ?>
				<tr>
					<th scope="row"><?php echo esc_html( $bs_store_label ); ?></th>
					<td><?php echo esc_html( $bs_store_value ); ?></td>
				</tr>
			<?php endforeach; ?>
		</table>
	</div>

	<div class="bs-admin-section">
		<h2><?php esc_html_e( 'Checks', 'bs-store' ); ?></h2>
		<table class="form-table" role="presentation">
			<tr>
				<th scope="row"><?php esc_html_e( 'Store tables', 'bs-store' ); ?></th>
				<td>
					<?php
					echo $bs_store['tables']['found'] === $bs_store['tables']['expected'] ? $bs_store_yes : $bs_store_no; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- fixed markup above.
					/* translators: 1: tables found, 2: tables expected. */
					echo esc_html( sprintf( __( '%1$d of %2$d found', 'bs-store' ), $bs_store['tables']['found'], $bs_store['tables']['expected'] ) );
					?>
					<?php if ( array() !== $bs_store['tables']['missing'] ) : ?>
						<p class="description">
							<?php
							/* translators: %s: comma-separated table names. */
							echo esc_html( sprintf( __( 'Missing: %s. Deactivate and activate the BS Store plugin to create them.', 'bs-store' ), implode( ', ', $bs_store['tables']['missing'] ) ) );
							?>
						</p>
					<?php endif; ?>
				</td>
			</tr>
			<tr>
				<th scope="row"><?php esc_html_e( 'Uploads folder', 'bs-store' ); ?></th>
				<td>
					<?php
					echo $bs_store['uploads']['writable'] ? $bs_store_yes : $bs_store_no; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- fixed markup above.
					echo esc_html( $bs_store['uploads']['writable'] ? __( 'Writable', 'bs-store' ) : __( 'Not writable: product images cannot be uploaded', 'bs-store' ) );
					?>
					<p class="description"><code><?php echo esc_html( $bs_store['uploads']['path'] ); ?></code></p>
				</td>
			</tr>
			<tr>
				<th scope="row"><?php esc_html_e( 'PHP extensions', 'bs-store' ); ?></th>
				<td>
					<ul>
						<?php foreach ( $bs_store['extensions'] as $bs_store_name => $bs_store_loaded ) : ?>
							<li>
								<?php
								echo $bs_store_loaded ? $bs_store_yes : $bs_store_no; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- fixed markup above.
								echo esc_html( $bs_store_name . ' — ' . ( $bs_store_loaded ? __( 'present', 'bs-store' ) : __( 'missing', 'bs-store' ) ) );
								?>
							</li>
						<?php endforeach; ?>
					</ul>
				</td>
			</tr>
		</table>
	</div>
</div>
