<?php
/**
 * LlmsAjaxController — save + regenerate handlers for the llms.txt admin tab.
 *
 * @package BlazingSun\Seo\Admin
 */

declare(strict_types=1);

namespace BlazingSun\Seo\Admin;

use BlazingSun\Seo\LlmsTxt;

final class LlmsAjaxController {

	public function __construct( private readonly AjaxRequestParser $parser ) {}

	public function save(): void {
		$this->parser->verify();
		$input = $this->parser->parse_input();

		$enabled = $this->parser->string( $input, 'llms_enabled' );
		if ( '' === $enabled ) {
			$enabled = 'on';
		}
		update_option( 'bs_seo_llms_enabled', $enabled );

		$raw     = $input['llms_content'] ?? '';
		$content = is_string( $raw ) ? wp_strip_all_tags( $raw ) : '';
		update_option( LlmsTxt::CONTENT_OPTION, $content, false ); // Read only by /llms.txt.

		wp_send_json_success( array( 'message' => __( 'LLMs.txt saved.', 'blazing-sun' ) ) );
	}

	public function regenerate(): void {
		$this->parser->verify();

		$content = LlmsTxt::generate();
		update_option( LlmsTxt::CONTENT_OPTION, $content, false ); // Read only by /llms.txt.

		wp_send_json_success(
			array(
				'message' => __( 'LLMs.txt generated.', 'blazing-sun' ),
				'content' => $content,
			),
		);
	}
}
