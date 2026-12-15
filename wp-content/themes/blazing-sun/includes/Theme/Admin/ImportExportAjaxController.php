<?php
/**
 * ImportExportAjaxController — thin orchestrator for the theme's
 * export + import admin tabs.
 *
 * Export: emits the full bundle (theme_mods + options + widgets +
 * nav_menus + block_content) as a JSON payload.
 *
 * Import: validates the uploaded bundle's `theme` marker, then walks
 * the ImportProcessor's five-step apply sequence with a menu-widget
 * term-id fixup in between.
 *
 * @package BlazingSun\Theme\Admin
 */

declare(strict_types=1);

namespace BlazingSun\Theme\Admin;

use BlazingSun\Seo\Admin\AjaxRequestParser;

final class ImportExportAjaxController {

	public function __construct(
		private readonly AjaxRequestParser $parser,
		private readonly ExportCollector $exporter,
		private readonly ImportProcessor $importer,
	) {}

	public function export(): void {
		$this->parser->verify( 'bs_admin_export_settings_nonce' );

		wp_send_json_success(
			array(
				'version'       => '2.0.0',
				'theme'         => 'blazing-sun',
				'timestamp'     => current_time( 'mysql' ),
				'theme_mods'    => $this->exporter->theme_mods(),
				'options'       => $this->exporter->options(),
				'widgets'       => $this->exporter->widgets(),
				'nav_menus'     => $this->exporter->nav_menus(),
				'block_content' => $this->exporter->block_content(),
			),
		);
	}

	public function import(): void {
		$this->parser->verify( 'bs_admin_import_settings_nonce' );

		// phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- verify() checked nonce; JSON decoded + whitelisted below.
		$raw = isset( $_POST['input'] ) ? wp_unslash( $_POST['input'] ) : '';
		if ( ! is_string( $raw ) || '' === $raw ) {
			wp_send_json_error( array( 'message' => __( 'No import data provided.', 'blazing-sun' ) ) );
			return;
		}
		$data = json_decode( $raw, true );
		if ( JSON_ERROR_NONE !== json_last_error() || ! is_array( $data ) ) {
			wp_send_json_error( array( 'message' => __( 'Invalid JSON format.', 'blazing-sun' ) ) );
			return;
		}
		if ( ! isset( $data['theme'] ) || 'blazing-sun' !== $data['theme'] ) {
			wp_send_json_error( array( 'message' => __( 'This export file is not from the Blazing Sun theme.', 'blazing-sun' ) ) );
			return;
		}

		$this->importer->theme_mods( $data );
		$this->importer->options( $data );
		$this->importer->widgets( $data );
		$this->importer->nav_menus( $data );
		$this->importer->fixup_menu_widget_term_ids();
		$this->importer->block_content( $data );

		wp_send_json_success( array( 'message' => __( 'Settings imported successfully.', 'blazing-sun' ) ) );
	}
}
