<?php
/**
 * RedirectsAjaxController — save / delete / import / load handlers for the
 * Redirects admin tab.
 *
 * @package BlazingSun\Seo\Admin
 */

declare(strict_types=1);

namespace BlazingSun\Seo\Admin;

use BlazingSun\Seo\SeoSettings;

final class RedirectsAjaxController {

	private const MAX_REDIRECTS = 500;

	public function __construct( private readonly AjaxRequestParser $parser ) {}

	public function save(): void {
		$this->parser->verify();
		$input = $this->parser->parse_input();

		$action_type = isset( $input['action_type'] ) ? sanitize_text_field( (string) $input['action_type'] ) : 'add';

		$redirects = SeoSettings::get_redirects();

		match ( $action_type ) {
			'import' => $this->handle_import( $input ),
			'delete' => $this->handle_delete( $input, $redirects ),
			default  => $this->handle_add( $input, $redirects ),
		};
	}

	public function load(): void {
		$this->parser->verify();
		wp_send_json_success( array( 'redirects' => SeoSettings::get_redirects() ) );
	}

	/**
	 * @param array<string, mixed> $input
	 */
	private function handle_import( array $input ): void {
		$raw     = $input['data'] ?? '';
		$decoded = null;
		if ( is_string( $raw ) ) {
			$decoded = json_decode( $raw, true );
		} elseif ( is_array( $raw ) ) {
			$decoded = $raw;
		}

		$imported = array();
		if ( is_array( $decoded ) ) {
			$count = 0;
			foreach ( $decoded as $item ) {
				if ( $count >= self::MAX_REDIRECTS ) {
					break;
				}
				++$count;
				if ( ! is_array( $item ) || ! isset( $item['from'], $item['to'] ) ) {
					continue;
				}
				$imported[] = array(
					'from' => sanitize_text_field( (string) $item['from'] ),
					'to'   => esc_url_raw( (string) $item['to'] ),
					'type' => isset( $item['type'] ) ? (int) $item['type'] : 301,
					'hits' => isset( $item['hits'] ) ? (int) $item['hits'] : 0,
				);
			}
		}

		update_option( 'bs_seo_redirects', wp_json_encode( $imported ) );
		wp_send_json_success(
			array(
				'message'   => __( 'Redirects imported.', 'blazing-sun' ),
				'redirects' => $imported,
			),
		);
	}

	/**
	 * @param array<string, mixed>     $input
	 * @param array<int, array<string, mixed>> $redirects
	 */
	private function handle_delete( array $input, array $redirects ): void {
		$from = isset( $input['from'] ) ? sanitize_text_field( (string) $input['from'] ) : '';
		if ( '' === $from ) {
			wp_send_json_error( array( 'message' => __( 'Source URL is required.', 'blazing-sun' ) ) );
		}

		$redirects = SeoSettings::remove_redirect( $redirects, $from );
		update_option( 'bs_seo_redirects', wp_json_encode( $redirects ) );

		wp_send_json_success(
			array(
				'message'   => __( 'Redirect deleted.', 'blazing-sun' ),
				'redirects' => $redirects,
			),
		);
	}

	/**
	 * @param array<string, mixed>     $input
	 * @param array<int, array<string, mixed>> $redirects
	 */
	private function handle_add( array $input, array $redirects ): void {
		$from = isset( $input['from'] ) ? sanitize_text_field( (string) $input['from'] ) : '';
		$to   = isset( $input['to'] ) ? esc_url_raw( (string) $input['to'] ) : '';
		$type = isset( $input['type'] ) ? (int) $input['type'] : 301;

		if ( '' === $from ) {
			wp_send_json_error( array( 'message' => __( 'Source URL is required.', 'blazing-sun' ) ) );
		}
		if ( '' === $to ) {
			wp_send_json_error( array( 'message' => __( 'Target URL is required.', 'blazing-sun' ) ) );
		}
		if ( ! in_array( $type, array( 301, 302 ), true ) ) {
			$type = 301;
		}
		if ( count( $redirects ) >= self::MAX_REDIRECTS ) {
			wp_send_json_error( array( 'message' => __( 'Maximum redirect limit reached.', 'blazing-sun' ) ) );
		}

		$redirects   = SeoSettings::remove_redirect( $redirects, $from );
		$redirects[] = array(
			'from' => $from,
			'to'   => $to,
			'type' => $type,
			'hits' => 0,
		);

		update_option( 'bs_seo_redirects', wp_json_encode( $redirects ) );

		wp_send_json_success(
			array(
				'message'   => __( 'Redirect saved.', 'blazing-sun' ),
				'redirects' => $redirects,
			),
		);
	}
}
