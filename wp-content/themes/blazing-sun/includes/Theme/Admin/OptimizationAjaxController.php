<?php
/**
 * OptimizationAjaxController — optimization settings + static cache
 * + cache prewarm admin handlers.
 *
 * @package BlazingSun\Theme\Admin
 */

declare(strict_types=1);

namespace BlazingSun\Theme\Admin;

use BlazingSun\Contracts\Filesystem\Filesystem;
use BlazingSun\Optimization\AssetOptimizer;
use BlazingSun\Optimization\StaticCacheGenerator;
use BlazingSun\Optimization\StaticCacheInstaller;
use BlazingSun\Seo\Admin\AjaxRequestParser;

final class OptimizationAjaxController {

	private const MAX_SEQUENTIAL = 50;
	private const MAX_DELAY      = 300;
	private const MIN_QUALITY    = 1;
	private const MAX_QUALITY    = 100;

	public function __construct(
		private readonly AjaxRequestParser $parser,
		private readonly Filesystem $filesystem,
	) {}

	public function save_settings(): void {
		$this->parser->verify( 'bs_admin_save_optimization_settings_nonce' );
		$decoded = $this->decode_raw_input();

		$flags = array(
			'combine_js'        => 'bs_optimize_combine_js',
			'combine_css'       => 'bs_optimize_combine_css',
			'inline_js'         => 'bs_optimize_inline_js',
			'inline_css'        => 'bs_optimize_inline_css',
			'image_autoconvert' => 'bs_image_autoconvert_enabled',
			'debug_monitor'     => 'bs_optimize_debug_monitor',
		);
		foreach ( $flags as $input_key => $option_key ) {
			update_option( $option_key, ! empty( $decoded[ $input_key ] ) ? '1' : '0' );
		}

		update_option( 'bs_optimize_exclude_scripts', isset( $decoded['exclude_scripts'] ) ? sanitize_text_field( (string) $decoded['exclude_scripts'] ) : '' );
		update_option( 'bs_optimize_exclude_styles', isset( $decoded['exclude_styles'] ) ? sanitize_text_field( (string) $decoded['exclude_styles'] ) : '' );
		update_option( 'bs_optimize_sequential_scripts', wp_json_encode( $this->sanitize_sequential( $decoded['sequential_scripts'] ?? null ) ) );
		update_option( 'bs_image_webp_quality', (string) $this->clamp_quality( $decoded['webp_quality'] ?? 82 ) );
		update_option( 'bs_image_avif_quality', (string) $this->clamp_quality( $decoded['avif_quality'] ?? 60 ) );

		$this->handle_apcu_toggle( $decoded );
		$this->handle_static_cache_toggle( $decoded );

		AssetOptimizer::clear_cache();

		wp_send_json_success( array( 'message' => __( 'Optimization settings saved.', 'blazing-sun' ) ) );
	}

	public function generate_static_cache(): void {
		$this->parser->verify( 'bs_admin_static_cache_nonce' );
		$stats = StaticCacheGenerator::generate();
		wp_send_json_success(
			array(
				/* translators: %1$d cached pages, %2$d total, %3$d errors */
				'message' => sprintf( __( 'Static cache generated: %1$d / %2$d pages cached (%3$d errors).', 'blazing-sun' ), $stats['cached'], $stats['total'], $stats['errors'] ),
				'cached'  => $stats['cached'],
				'total'   => $stats['total'],
				'errors'  => $stats['errors'],
			),
		);
	}

	public function purge_static_cache(): void {
		$this->parser->verify( 'bs_admin_static_cache_nonce' );
		$deleted = StaticCacheGenerator::purge();
		wp_send_json_success(
			array(
				/* translators: %d: number of files deleted */
				'message' => sprintf( __( 'Static cache purged: %d files deleted.', 'blazing-sun' ), $deleted ),
				'deleted' => $deleted,
			),
		);
	}

	public function prewarm_cache(): void {
		$this->parser->verify( 'bs_admin_prewarm_cache_nonce' );
		$visited = AssetOptimizer::prewarm_all_pages();
		wp_send_json_success(
			array(
				/* translators: %d: number of pages visited */
				'message' => sprintf( __( 'Cache prewarmed: %d pages visited.', 'blazing-sun' ), $visited ),
				'count'   => $visited,
			),
		);
	}

	/**
	 * @return array<string, mixed>
	 */
	private function decode_raw_input(): array {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- verify() already checked nonce; JSON decoded + sanitized below.
		$raw = isset( $_POST['input'] ) ? wp_unslash( $_POST['input'] ) : '{}';
		if ( ! is_string( $raw ) ) {
			return array();
		}
		$decoded = json_decode( $raw, true );
		return is_array( $decoded ) ? $decoded : array();
	}

	private function clamp_quality( mixed $raw ): int {
		$value = (int) $raw;
		return max( self::MIN_QUALITY, min( self::MAX_QUALITY, $value ) );
	}

	/**
	 * @return array<int, array{handle:string, delay_seconds:int}>
	 */
	private function sanitize_sequential( mixed $raw ): array {
		if ( ! is_array( $raw ) ) {
			return array();
		}
		$out   = array();
		$count = 0;
		foreach ( $raw as $item ) {
			if ( $count >= self::MAX_SEQUENTIAL ) {
				break;
			}
			if ( ! is_array( $item ) || ! isset( $item['handle'], $item['delay_seconds'] ) ) {
				continue;
			}
			$handle = sanitize_key( (string) $item['handle'] );
			if ( '' === $handle ) {
				continue;
			}
			$out[] = array(
				'handle'        => $handle,
				'delay_seconds' => min( self::MAX_DELAY, absint( $item['delay_seconds'] ) ),
			);
			++$count;
		}
		return $out;
	}

	/**
	 * @param array<string, mixed> $decoded
	 */
	private function handle_apcu_toggle( array $decoded ): void {
		$apcu_object_cache      = ! empty( $decoded['apcu_object_cache'] ) ? '1' : '0';
		$apcu_enabled           = ! empty( $decoded['apcu_enabled'] ) ? '1' : '0';
		$prev_apcu_object_cache = get_option( 'bs_optimize_apcu_object_cache', '1' );
		$prev_apcu_enabled      = get_option( 'bs_optimize_apcu_enabled', '0' );

		update_option( 'bs_optimize_apcu_object_cache', $apcu_object_cache );
		update_option( 'bs_optimize_apcu_enabled', $apcu_enabled );

		$marker = WP_CONTENT_DIR . '/.apcu-disabled';
		if ( '0' === $apcu_object_cache && $prev_apcu_object_cache !== $apcu_object_cache ) {
			$this->filesystem->write( $marker, '' );
			if ( function_exists( 'apcu_clear_cache' ) ) {
				apcu_clear_cache();
			}
		} elseif ( '1' === $apcu_object_cache && $prev_apcu_object_cache !== $apcu_object_cache ) {
			if ( $this->filesystem->exists( $marker ) ) {
				$this->filesystem->delete( $marker );
			}
		}

		if ( $prev_apcu_enabled !== $apcu_enabled ) {
			AssetOptimizer::apply_opcache_mode( '1' === $apcu_enabled );
		}
	}

	/**
	 * @param array<string, mixed> $decoded
	 */
	private function handle_static_cache_toggle( array $decoded ): void {
		$enabled = ! empty( $decoded['static_cache_enabled'] ) ? '1' : '0';
		$prev    = get_option( 'bs_static_cache_enabled', '0' );
		update_option( 'bs_static_cache_enabled', $enabled );
		if ( '0' === $enabled && '1' === $prev ) {
			StaticCacheGenerator::purge();
			StaticCacheInstaller::uninstall();
		} elseif ( '1' === $enabled ) {
			/* Also on a repeat save: repairs the server rules if something removed them. */
			StaticCacheInstaller::install();
		}
	}
}
