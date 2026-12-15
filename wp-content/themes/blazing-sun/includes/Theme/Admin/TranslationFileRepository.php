<?php
/**
 * TranslationFileRepository — reads + writes the per-language JSON
 * translation files under `/translations/{iso2}.json`, plus the shared
 * `languages.json` manifest.
 *
 * All file IO routes through `bs_read_theme_file` / `bs_write_theme_file`
 * so the WP_Filesystem abstraction is honored.
 *
 * @package BlazingSun\Theme\Admin
 */

declare(strict_types=1);

namespace BlazingSun\Theme\Admin;

final class TranslationFileRepository {

	/**
	 * @return array<string, mixed>
	 */
	public function load( string $iso2 ): array {
		$safe_iso = sanitize_key( strtolower( $iso2 ) );
		if ( '' === $safe_iso ) {
			return array();
		}

		$file     = get_template_directory() . '/translations/' . $safe_iso . '.json';
		$contents = bs_read_theme_file( $file );
		if ( null === $contents ) {
			return array();
		}
		$decoded = json_decode( $contents, true );
		return is_array( $decoded ) ? $decoded : array();
	}

	/**
	 * @param array<string, mixed> $payload
	 */
	public function save( string $iso2, array $payload ): bool {
		$safe_iso = sanitize_key( strtolower( $iso2 ) );
		if ( '' === $safe_iso ) {
			return false;
		}

		$dir = get_template_directory() . '/translations';
		if ( ! is_dir( $dir ) ) {
			wp_mkdir_p( $dir );
		}

		$json = wp_json_encode( $payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE );
		return is_string( $json ) && bs_write_theme_file( $dir . '/' . $safe_iso . '.json', $json );
	}

	public function delete( string $iso2 ): void {
		$safe_iso = sanitize_key( strtolower( $iso2 ) );
		if ( '' === $safe_iso ) {
			return;
		}
		$file = get_template_directory() . '/translations/' . $safe_iso . '.json';
		if ( file_exists( $file ) ) {
			wp_delete_file( $file );
		}
	}

	/**
	 * @param array<int, array<string, mixed>> $languages
	 */
	public function save_manifest( array $languages ): bool {
		$manager = bs_get_language_manager();
		$path    = $manager->get_file_path();
		$dir     = dirname( $path );

		if ( ! is_dir( $dir ) ) {
			wp_mkdir_p( $dir );
		}

		$json = wp_json_encode( $languages, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE );
		return is_string( $json ) && bs_write_theme_file( $path, $json );
	}
}
