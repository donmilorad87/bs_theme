<?php
/**
 * TranslationsAjaxController — the 6 AJAX handlers for the Translations
 * admin tab: list keys, save one translation, add key globally, delete
 * key globally, export all, import bundle.
 *
 * @package BlazingSun\Theme\Admin
 */

declare(strict_types=1);

namespace BlazingSun\Theme\Admin;

use BlazingSun\Multilang\Translator;
use BlazingSun\Seo\Admin\AjaxRequestParser;
use stdClass;

final class TranslationsAjaxController {

	private const NONCE_ACTION     = 'bs_lang_nonce';
	private const MAX_LANGUAGES    = 50;
	private const MAX_KEYS_SCANNED = 500;
	private const MAX_VALUE_FIELDS = 8;

	public function __construct(
		private readonly AjaxRequestParser $parser,
		private readonly TranslationFileRepository $files,
	) {}

	public function get_keys(): void {
		$this->parser->verify( self::NONCE_ACTION );
		$this->ensure_languages_enabled();

		$all_keys = array();
		$count    = 0;
		foreach ( bs_get_language_manager()->get_all() as $lang ) {
			if ( $count >= self::MAX_LANGUAGES ) {
				break;
			}
			++$count;
			$data = $this->files->load( (string) ( $lang['iso2'] ?? '' ) );

			$k = 0;
			foreach ( array_keys( $data ) as $key ) {
				if ( $k >= self::MAX_KEYS_SCANNED ) {
					break;
				}
				++$k;
				$all_keys[ $key ] = true;
			}
		}
		ksort( $all_keys );

		wp_send_json_success( array( 'keys' => array_keys( $all_keys ) ) );
	}

	public function save_translation(): void {
		$this->parser->verify( self::NONCE_ACTION );
		$this->ensure_languages_enabled();

		$decoded = $this->decode_raw_input();
		if ( empty( $decoded['key'] ) || empty( $decoded['iso2'] ) ) {
			wp_send_json_error( array( 'message' => __( 'Missing required fields.', 'blazing-sun' ) ) );
			return;
		}

		$key   = sanitize_text_field( (string) $decoded['key'] );
		$iso2  = sanitize_text_field( (string) $decoded['iso2'] );
		$value = $decoded['value'] ?? '';

		$data = $this->files->load( $iso2 );
		if ( is_array( $value ) ) {
			$sanitized = array();
			$field_i   = 0;
			foreach ( $value as $form => $text ) {
				if ( $field_i >= self::MAX_VALUE_FIELDS ) {
					break;
				}
				++$field_i;
				$sanitized[ sanitize_text_field( (string) $form ) ] = wp_kses_post( (string) $text );
			}
			$data[ $key ] = $sanitized;
		} else {
			$data[ $key ] = wp_kses_post( (string) $value );
		}

		if ( ! $this->files->save( $iso2, $data ) ) {
			wp_send_json_error( array( 'message' => __( 'Failed to save translation data.', 'blazing-sun' ) ) );
			return;
		}
		Translator::clear_cache();

		wp_send_json_success( array( 'message' => __( 'Translation saved.', 'blazing-sun' ) ) );
	}

	public function add_key(): void {
		$this->parser->verify( self::NONCE_ACTION );
		$this->ensure_languages_enabled();

		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- verify() checked nonce.
		$key = isset( $_POST['key'] ) ? sanitize_text_field( wp_unslash( $_POST['key'] ) ) : '';
		if ( '' === $key ) {
			wp_send_json_error( array( 'message' => __( 'Key is required.', 'blazing-sun' ) ) );
			return;
		}

		$count = 0;
		foreach ( bs_get_language_manager()->get_all() as $lang ) {
			if ( $count >= self::MAX_LANGUAGES ) {
				break;
			}
			++$count;
			$iso2 = (string) ( $lang['iso2'] ?? '' );
			if ( '' === $iso2 ) {
				continue;
			}
			$data = $this->files->load( $iso2 );
			if ( ! isset( $data[ $key ] ) ) {
				$data[ $key ] = '';
				$this->files->save( $iso2, $data );
			}
		}
		Translator::clear_cache();

		wp_send_json_success( array( 'message' => __( 'Key added to all languages.', 'blazing-sun' ) ) );
	}

	public function delete_key(): void {
		$this->parser->verify( self::NONCE_ACTION );
		$this->ensure_languages_enabled();

		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- verify() checked nonce.
		$key = isset( $_POST['key'] ) ? sanitize_text_field( wp_unslash( $_POST['key'] ) ) : '';
		if ( '' === $key ) {
			wp_send_json_error( array( 'message' => __( 'Key is required.', 'blazing-sun' ) ) );
			return;
		}

		$count = 0;
		foreach ( bs_get_language_manager()->get_all() as $lang ) {
			if ( $count >= self::MAX_LANGUAGES ) {
				break;
			}
			++$count;
			$iso2 = (string) ( $lang['iso2'] ?? '' );
			if ( '' === $iso2 ) {
				continue;
			}
			$data = $this->files->load( $iso2 );
			if ( isset( $data[ $key ] ) ) {
				unset( $data[ $key ] );
				$this->files->save( $iso2, $data );
			}
		}
		Translator::clear_cache();

		wp_send_json_success( array( 'message' => __( 'Key deleted from all languages.', 'blazing-sun' ) ) );
	}

	public function export(): void {
		$this->parser->verify( self::NONCE_ACTION );
		$this->ensure_languages_enabled();

		$languages = bs_get_language_manager()->get_all();
		$export    = array(
			'languages'    => $languages,
			'translations' => array(),
		);

		$count = 0;
		foreach ( $languages as $lang ) {
			if ( $count >= self::MAX_LANGUAGES ) {
				break;
			}
			++$count;
			$iso2                            = (string) ( $lang['iso2'] ?? '' );
			$data                            = $this->files->load( $iso2 );
			$export['translations'][ $iso2 ] = empty( $data ) ? new stdClass() : $data;
		}

		wp_send_json_success( $export );
	}

	public function import(): void {
		$this->parser->verify( self::NONCE_ACTION );
		$this->ensure_languages_enabled();

		$decoded = $this->decode_raw_input();
		if ( ! isset( $decoded['translations'] ) || ! is_array( $decoded['translations'] ) ) {
			wp_send_json_error( array( 'message' => __( 'Invalid import data.', 'blazing-sun' ) ) );
			return;
		}

		$count = 0;
		foreach ( $decoded['translations'] as $iso2 => $trans_data ) {
			if ( $count >= self::MAX_LANGUAGES ) {
				break;
			}
			++$count;
			$safe_iso = preg_replace( '/[^a-z_]/', '', strtolower( (string) $iso2 ) );
			if ( '' === $safe_iso ) {
				continue;
			}
			if ( is_array( $trans_data ) ) {
				$this->files->save( $safe_iso, $trans_data );
			}
		}

		if ( isset( $decoded['languages'] ) && is_array( $decoded['languages'] ) ) {
			$this->files->save_manifest( $decoded['languages'] );
		}

		Translator::clear_cache();

		wp_send_json_success( array( 'message' => __( 'Translations imported.', 'blazing-sun' ) ) );
	}

	private function ensure_languages_enabled(): void {
		if ( ! bs_normalize_boolean( get_theme_mod( 'bs_languages_enabled', true ) ) ) {
			wp_send_json_error(
				array(
					'message' => __( 'Languages are disabled.', 'blazing-sun' ),
					'type'    => 'error',
				),
				403,
			);
		}
	}

	/**
	 * @return array<string, mixed>
	 */
	private function decode_raw_input(): array {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- verify() checked nonce; JSON decoded below.
		$raw = isset( $_POST['input'] ) ? wp_unslash( $_POST['input'] ) : '';
		if ( ! is_string( $raw ) ) {
			return array();
		}
		$decoded = json_decode( $raw, true );
		return is_array( $decoded ) ? $decoded : array();
	}
}
