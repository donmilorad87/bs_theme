<?php
/**
 * RobotsTxtAjaxController — save + load handlers for the robots.txt admin tab.
 *
 * @package BlazingSun\Seo\Admin
 */

declare(strict_types=1);

namespace BlazingSun\Seo\Admin;

use BlazingSun\Seo\RobotsTxt;

final class RobotsTxtAjaxController {

	public function __construct( private readonly AjaxRequestParser $parser ) {}

	public function save(): void {
		$this->parser->verify();
		$input = $this->parser->parse_input();

		$raw     = $input['content'] ?? '';
		$content = is_string( $raw ) ? wp_strip_all_tags( $raw ) : '';

		update_option( RobotsTxt::CONTENT_OPTION, $content, false ); // Read only by /robots.txt.

		wp_send_json_success( array( 'message' => __( 'Robots.txt saved.', 'blazing-sun' ) ) );
	}

	public function load(): void {
		$this->parser->verify();

		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- verify() already checked the nonce.
		$want_default = isset( $_POST['default'] ) && '1' === $_POST['default'];

		$content = $want_default ? RobotsTxt::get_default() : get_option( RobotsTxt::CONTENT_OPTION, '' );

		wp_send_json_success( array( 'content' => $content ) );
	}
}
