<?php
/**
 * HreflangAjaxController — table get/save + candidate picker.
 *
 * @package BlazingSun\Seo\Admin
 */

declare(strict_types=1);

namespace BlazingSun\Seo\Admin;

use BlazingSun\Seo\Hreflang\HreflangPostsRepository;
use BlazingSun\Seo\Hreflang\HreflangTableService;
use BlazingSun\Seo\Hreflang\LanguageResolver;
use WP_Post;

final class HreflangAjaxController {

	private const MAX_CANDIDATES = 1200;

	public function __construct(
		private readonly AjaxRequestParser $parser,
		private readonly LanguageResolver $languages,
		private readonly HreflangTableService $table,
		private readonly HreflangPostsRepository $posts,
	) {}

	public function get_table(): void {
		$this->parser->verify();

		if ( ! $this->languages_available() ) {
			wp_send_json_success(
				array(
					'languages' => array(),
					'rows'      => array(),
					'home_urls' => array(),
					'message'   => __( 'Languages are disabled.', 'blazing-sun' ),
				),
			);
		}

		$languages = $this->languages->enabled_languages();
		$iso2s     = $this->extract_iso2s( $languages );
		if ( empty( $iso2s ) ) {
			wp_send_json_success(
				array(
					'languages' => array(),
					'rows'      => array(),
					'home_urls' => array(),
					'message'   => __( 'No languages configured.', 'blazing-sun' ),
				),
			);
		}

		$default_iso = $this->languages->default_iso2();
		$rows        = $this->table->load( $iso2s );
		$rows        = empty( $rows )
			? $this->table->build_defaults( $iso2s, $default_iso )
			: $this->table->merge_with_posts( $rows, $iso2s, $default_iso );

		wp_send_json_success(
			array(
				'languages' => $languages,
				'rows'      => $this->table->decorate( $rows, $iso2s ),
				'home_urls' => $this->table->home_urls( $iso2s, $default_iso ),
			),
		);
	}

	public function save_table(): void {
		$this->parser->verify();

		$input = $this->parser->parse_input();
		$rows  = is_array( $input['rows'] ?? null ) ? $input['rows'] : array();

		$iso2s     = $this->extract_iso2s( $this->languages->enabled_languages() );
		$sanitized = $this->table->sanitize( $rows, $iso2s );

		update_option(
			'bs_seo_hreflang_table',
			wp_json_encode(
				array(
					'version' => 1,
					'rows'    => $sanitized,
				),
			),
		);

		wp_send_json_success( array( 'message' => __( 'Hreflang table saved.', 'blazing-sun' ) ) );
	}

	public function get_candidates(): void {
		$this->parser->verify();

		if ( ! $this->languages_available() ) {
			wp_send_json_success( array( 'items' => array() ) );
		}

		$languages   = $this->languages->enabled_languages();
		$iso2s       = $this->extract_iso2s( $languages );
		$default_iso = $this->languages->default_iso2();

		$items = array();
		$count = 0;
		foreach ( $this->posts->find( true ) as $post ) {
			if ( $count >= self::MAX_CANDIDATES ) {
				break;
			}
			++$count;
			if ( ! ( $post instanceof WP_Post ) ) {
				continue;
			}
			$url = get_permalink( $post );
			if ( ! $url ) {
				continue;
			}
			$items[] = array(
				'id'    => (int) $post->ID,
				'title' => $post->post_title ? $post->post_title : __( '(no title)', 'blazing-sun' ),
				'url'   => $url,
				'type'  => $post->post_type,
				'lang'  => $this->languages->resolve_post_language( $post, $iso2s, $default_iso ),
			);
		}

		wp_send_json_success( array( 'items' => $items ) );
	}

	private function languages_available(): bool {
		return function_exists( 'bs_languages_enabled' ) && bs_languages_enabled();
	}

	/**
	 * @param array<int, array<string, mixed>> $languages
	 * @return array<int, string>
	 */
	private function extract_iso2s( array $languages ): array {
		$iso2s = array();
		foreach ( $languages as $lang ) {
			if ( ! empty( $lang['iso2'] ) ) {
				$iso2s[] = $lang['iso2'];
			}
		}
		return $iso2s;
	}
}
