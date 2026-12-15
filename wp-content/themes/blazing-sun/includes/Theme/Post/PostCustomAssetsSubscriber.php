<?php
/**
 * PostCustomAssetsSubscriber — per-page/post Custom CSS + JS.
 *
 * Registers the `_bs_post_custom_css` / `_bs_post_custom_js` post meta
 * (REST-enabled so the block-editor PluginSidebar can read/write them) and
 * emits the saved code on the front-end at very high priority so it runs
 * after the AssetOptimizer's combined bundle, guaranteeing override
 * semantics for same-specificity CSS rules and late script execution.
 *
 * The UI lives in `includes/Blocks/shared/custom-assets-sidebar-panel.js`
 * as a PluginSidebar registered next to the SEO sidebar icon.
 *
 * @package BlazingSun\Theme\Post
 */

declare(strict_types=1);

namespace BlazingSun\Theme\Post;

use BlazingSun\Hooks\HookSubscriberInterface;
use WP_Post;

final class PostCustomAssetsSubscriber implements HookSubscriberInterface {

	public const META_CSS = '_bs_post_custom_css';
	public const META_JS  = '_bs_post_custom_js';

	/** @var string[] */
	private const SUPPORTED_POST_TYPES = array( 'page', 'post' );

	public function get_subscribed_hooks(): array {
		return array(
			'init'      => 'register_meta',
			'wp_head'   => array( 'output_css', 9999 ),
			'wp_footer' => array( 'output_js', 99999 ),
		);
	}

	public function register_meta(): void {
		$auth_cb = static fn (): bool => current_user_can( 'manage_options' );

		foreach ( self::SUPPORTED_POST_TYPES as $post_type ) {
			register_post_meta(
				$post_type,
				self::META_CSS,
				array(
					'type'              => 'string',
					'default'           => '',
					'single'            => true,
					'show_in_rest'      => true,
					'sanitize_callback' => array( $this, 'sanitize_css' ),
					'auth_callback'     => $auth_cb,
				),
			);

			register_post_meta(
				$post_type,
				self::META_JS,
				array(
					'type'              => 'string',
					'default'           => '',
					'single'            => true,
					'show_in_rest'      => true,
					'sanitize_callback' => array( $this, 'sanitize_js' ),
					'auth_callback'     => $auth_cb,
				),
			);
		}
	}

	public function sanitize_css( mixed $value ): string {
		if ( ! is_string( $value ) ) {
			return '';
		}
		/* Strip any inline HTML tags; legitimate CSS never needs them. */
		return wp_strip_all_tags( $value );
	}

	public function sanitize_js( mixed $value ): string {
		if ( ! is_string( $value ) ) {
			return '';
		}
		/* Drop `</script>` sequences that would escape the inline block. */
		return (string) preg_replace( '~</script\s*>~i', '', $value );
	}

	public function output_css(): void {
		$css = $this->get_current_post_css();
		if ( '' === $css ) {
			return;
		}

		echo '<style id="bs-post-custom-css">';
		bs_emit_inline_code( $css );
		echo '</style>';
	}

	public function output_js(): void {
		$js = $this->get_current_post_js();
		if ( '' === $js ) {
			return;
		}

		echo '<script id="bs-post-custom-js" defer>';
		bs_emit_inline_code( $js );
		echo '</script>';
	}

	private function get_current_post_css(): string {
		$post_id = $this->resolve_singular_post_id();
		if ( $post_id <= 0 ) {
			return '';
		}
		return (string) get_post_meta( $post_id, self::META_CSS, true );
	}

	private function get_current_post_js(): string {
		$post_id = $this->resolve_singular_post_id();
		if ( $post_id <= 0 ) {
			return '';
		}
		return (string) get_post_meta( $post_id, self::META_JS, true );
	}

	private function resolve_singular_post_id(): int {
		if ( ! is_singular( self::SUPPORTED_POST_TYPES ) ) {
			return 0;
		}
		$post = get_post();
		return $post instanceof WP_Post ? (int) $post->ID : 0;
	}
}
