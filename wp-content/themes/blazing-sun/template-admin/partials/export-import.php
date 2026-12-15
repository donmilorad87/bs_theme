<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>

<div class="bs-admin-section">

	<h3><?php esc_html_e( 'Export Settings', 'blazing-sun' ); ?></h3>
	<p class="description"><?php esc_html_e( 'Download all theme customizer settings and admin options as a JSON file.', 'blazing-sun' ); ?></p>

	<form id="bs_export_settings_form">
		<?php wp_nonce_field( 'bs_admin_export_settings_nonce', 'bs_admin_export_settings_nonce' ); ?>
		<button type="button" id="bs_export_settings_btn" class="button button-primary">
			<?php esc_html_e( 'Export Settings', 'blazing-sun' ); ?>
		</button>
	</form>

	<hr>

	<h3><?php esc_html_e( 'Import Settings', 'blazing-sun' ); ?></h3>
	<p class="description"><?php esc_html_e( 'Upload a previously exported JSON file to restore settings. This will overwrite current values.', 'blazing-sun' ); ?></p>

	<form id="bs_import_settings_form">
		<?php wp_nonce_field( 'bs_admin_import_settings_nonce', 'bs_admin_import_settings_nonce' ); ?>

		<div class="bs-admin-field-row">
			<input type="file" id="bs_import_settings_file" accept=".json" class="bs-admin-file-input">
		</div>

		<div id="bs_import_file_info" class="bs-admin-file-info" style="display:none;">
			<span id="bs_import_file_name"></span>
		</div>

		<button type="button" id="bs_import_settings_btn" class="button button-primary" disabled>
			<?php esc_html_e( 'Import Settings', 'blazing-sun' ); ?>
		</button>
	</form>

</div>
